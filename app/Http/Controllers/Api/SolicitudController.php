<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entrega;
use App\Models\Requisito;
use App\Models\Solicitud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SolicitudController extends Controller
{
    public function index(Request $request)
    {
        $workspace = $request->user()->workspaces()->firstOrFail();

        $solicitudes = $workspace->solicitudes()
            ->withCount($this->conteosSolicitud())
            ->latest()
            ->get();

        return response()->json(['solicitudes' => $solicitudes]);
    }

    public function store(Request $request)
    {
        $tipo = $request->input('tipo', 'proyecto');

        $data = $request->validate([
            'tipo' => ['required', 'in:proyecto,servicio'],
            'titulo' => ['required', 'string', 'max:200'],
            'descripcion' => ['nullable', 'string'],
            'cliente_nombre' => [
                Rule::requiredIf($tipo === 'proyecto'),
                'nullable',
                'string',
                'max:150',
            ],
            'cliente_email' => ['nullable', 'email', 'max:255'],
            'fecha_limite' => ['nullable', 'date'],
            'requisitos' => ['required', 'array', 'min:1'],
            'requisitos.*.titulo' => ['required', 'string', 'max:200'],
            'requisitos.*.instrucciones' => ['nullable', 'string'],
            'requisitos.*.tipo' => ['required', 'in:archivo,texto,opcion,confirmacion'],
            'requisitos.*.obligatorio' => ['boolean'],
            'requisitos.*.configuracion' => ['nullable', 'array'],
        ]);

        $workspace = $request->user()->workspaces()->firstOrFail();

        $solicitud = DB::transaction(function () use ($workspace, $data) {
            $esProyecto = $data['tipo'] === 'proyecto';

            $solicitud = $workspace->solicitudes()->create([
                'tipo' => $data['tipo'],
                'titulo' => $data['titulo'],
                'descripcion' => $data['descripcion'] ?? null,
                'cliente_nombre' => $esProyecto ? $data['cliente_nombre'] : null,
                'cliente_email' => $esProyecto ? ($data['cliente_email'] ?? null) : null,
                'slug' => $this->generarSlugUnico(),
                'estado' => 'pendiente',
                'fecha_limite' => $data['fecha_limite'] ?? null,
            ]);

            foreach ($data['requisitos'] as $index => $req) {
                $solicitud->requisitos()->create([
                    'titulo' => $req['titulo'],
                    'instrucciones' => $req['instrucciones'] ?? null,
                    'tipo' => $req['tipo'],
                    'obligatorio' => $req['obligatorio'] ?? true,
                    'configuracion' => $req['configuracion'] ?? null,
                    'orden' => $index,
                ]);
            }

            // Si es Proyecto (1 a 1), nace con su único envío y token personal asociado
            if ($esProyecto) {
                $solicitud->envios()->create([
                    'token' => Str::random(24),
                    'cliente_nombre' => $data['cliente_nombre'],
                    'cliente_email' => $data['cliente_email'] ?? '',
                    'estado' => 'en_progreso',
                ]);
            }

            return $solicitud->load(['requisitos', 'envios']);
        });

        return response()->json(['solicitud' => $solicitud], 201);
    }

    public function show(Request $request, Solicitud $solicitud)
    {
        $workspace = $request->user()->workspaces()->firstOrFail();
        abort_if($solicitud->workspace_id !== $workspace->id, 403);

        $solicitud->load([
            'requisitos' => fn($q) => $q->orderBy('orden'),
            'requisitos.entregas' => fn($q) => $q->orderBy('id'),
            'requisitos.entregas.envio',
            'envios' => fn($q) => $q->latest(),
            'envios.entregas' => fn($q) => $q->orderBy('id'),
            'envios.entregas.requisito',
        ]);

        $solicitud->loadCount($this->conteosSolicitud());

        // Caché por archivo_key para no firmar dos veces el mismo objeto de R2
        $urlCache = [];

        $solicitud->envios->each(function ($envio) use (&$urlCache) {
            $envio->entregas->each(function ($entrega) use (&$urlCache) {
                $this->attachDownloadUrl($entrega, $urlCache);
            });
        });

        $solicitud->requisitos->each(function ($requisito) use (&$urlCache) {
            $requisito->entregas->each(function ($entrega) use (&$urlCache) {
                $this->attachDownloadUrl($entrega, $urlCache);
            });
        });

        return response()->json(['solicitud' => $solicitud]);
    }

    public function revisarEntrega(Request $request, Entrega $entrega)
    {
        $data = $request->validate([
            'estado_revision' => ['required', 'in:aprobado,correccion'],
            'comentario_correccion' => ['nullable', 'string', 'required_if:estado_revision,correccion'],
        ]);

        $comentario = $data['estado_revision'] === 'correccion'
            ? trim((string) ($data['comentario_correccion'] ?? ''))
            : null;

        if ($data['estado_revision'] === 'correccion' && $comentario === '') {
            return response()->json([
                'message' => 'Escribe una observación para solicitar una corrección.',
                'errors' => [
                    'comentario_correccion' => ['Escribe una observación para solicitar una corrección.'],
                ],
            ], 422);
        }

        $workspace = $request->user()->workspaces()->firstOrFail();
        $envio = $entrega->envio;
        $solicitud = $envio?->solicitud ?? $entrega->requisito?->solicitud;

        abort_if(!$solicitud, 404, 'No se encontró la solicitud asociada a esta entrega.');
        abort_if($solicitud->workspace_id !== $workspace->id, 403);

        DB::transaction(function () use ($entrega, $envio, $solicitud, $data, $comentario) {
            $entrega->update([
                'estado_revision' => $data['estado_revision'],
                'comentario_correccion' => $comentario,
            ]);

            if (!$envio) {
                return;
            }

            // Evaluar primero si queda cualquier corrección pendiente (obligatoria u opcional)
            $tieneCorrecciones = $envio->entregas()
                ->where('estado_revision', 'correccion')
                ->exists();

            $pendientesObligatorios = $solicitud->requisitos()
                ->where('obligatorio', true)
                ->whereDoesntHave('entregas', function ($q) use ($envio) {
                    $q->where('envio_id', $envio->id)
                        ->where('estado_revision', 'aprobado');
                })
                ->count();

            if ($tieneCorrecciones) {
                $envio->update(['estado' => 'observado']);

                if ($solicitud->tipo === 'proyecto') {
                    $solicitud->update(['estado' => 'pendiente']);
                }
            } elseif ($pendientesObligatorios === 0) {
                $envio->update(['estado' => 'aprobado']);

                if ($solicitud->tipo === 'proyecto') {
                    $solicitud->update(['estado' => 'completado']);
                }
            } else {
                $envio->update(['estado' => 'en_revision']);

                if ($solicitud->tipo === 'proyecto') {
                    $solicitud->update(['estado' => 'en_revision']);
                }
            }
        });

        return response()->json([
            'entrega' => $entrega->fresh(),
            'envio' => $envio?->fresh(),
            'solicitud_estado' => $solicitud->fresh()->estado,
        ]);
    }

    public function update(Request $request, Solicitud $solicitud)
    {
        $workspace = $request->user()->workspaces()->firstOrFail();
        abort_if($solicitud->workspace_id !== $workspace->id, 403);

        $data = $request->validate([
            'titulo' => ['sometimes', 'required', 'string', 'max:200'],
            'descripcion' => ['nullable', 'string'],
            'cliente_nombre' => [
                Rule::requiredIf($solicitud->tipo === 'proyecto' && $request->has('cliente_nombre')),
                'nullable',
                'string',
                'max:150',
            ],
            'cliente_email' => ['nullable', 'email', 'max:255'],
            'fecha_limite' => ['nullable', 'date'],
            'estado' => ['sometimes', 'in:borrador,pendiente,en_revision,completado'],
        ]);

        if ($solicitud->tipo === 'servicio') {
            unset($data['cliente_nombre'], $data['cliente_email']);
        }

        DB::transaction(function () use ($solicitud, $data) {
            $solicitud->update($data);

            // Si es Proyecto (1:1), mantener sincronizados los datos del cliente en su envío único
            if (
                $solicitud->tipo === 'proyecto' &&
                (array_key_exists('cliente_nombre', $data) || array_key_exists('cliente_email', $data))
            ) {
                $solicitud->envios()->first()?->update([
                    'cliente_nombre' => $solicitud->cliente_nombre ?? 'Cliente',
                    'cliente_email' => $solicitud->cliente_email ?? '',
                ]);
            }
        });

        return response()->json(['solicitud' => $solicitud->fresh()]);
    }

    public function storeRequisito(Request $request, Solicitud $solicitud)
    {
        $workspace = $request->user()->workspaces()->firstOrFail();
        abort_if($solicitud->workspace_id !== $workspace->id, 403);

        $data = $request->validate([
            'titulo' => ['required', 'string', 'max:200'],
            'instrucciones' => ['nullable', 'string'],
            'tipo' => ['required', 'in:archivo,texto,opcion,confirmacion'],
            'obligatorio' => ['boolean'],
            'configuracion' => ['nullable', 'array'],
        ]);

        $siguienteOrden = ($solicitud->requisitos()->max('orden') ?? -1) + 1;

        $requisito = $solicitud->requisitos()->create([
            'titulo' => $data['titulo'],
            'instrucciones' => $data['instrucciones'] ?? null,
            'tipo' => $data['tipo'],
            'obligatorio' => $data['obligatorio'] ?? true,
            'configuracion' => $data['configuracion'] ?? null,
            'orden' => $siguienteOrden,
        ]);

        return response()->json(['requisito' => $requisito], 201);
    }

    public function updateRequisito(Request $request, Requisito $requisito)
    {
        $workspace = $request->user()->workspaces()->firstOrFail();
        $solicitud = $requisito->solicitud;
        abort_if(!$solicitud, 404);
        abort_if($solicitud->workspace_id !== $workspace->id, 403);

        $data = $request->validate([
            'titulo' => ['sometimes', 'required', 'string', 'max:200'],
            'instrucciones' => ['nullable', 'string'],
            'tipo' => ['sometimes', 'required', 'in:archivo,texto,opcion,confirmacion'],
            'obligatorio' => ['boolean'],
            'configuracion' => ['nullable', 'array'],
            'orden' => ['sometimes', 'integer', 'min:0'],
        ]);

        if (
            isset($data['tipo']) &&
            $data['tipo'] !== $requisito->tipo &&
            $requisito->entregas()->exists()
        ) {
            return response()->json([
                'message' => 'No se puede cambiar el tipo de un requisito que ya tiene entregas registradas.',
            ], 422);
        }

        $requisito->update($data);

        return response()->json(['requisito' => $requisito->fresh()]);
    }

    public function destroyRequisito(Request $request, Requisito $requisito)
    {
        $workspace = $request->user()->workspaces()->firstOrFail();
        $solicitud = $requisito->solicitud;
        abort_if(!$solicitud, 404);
        abort_if($solicitud->workspace_id !== $workspace->id, 403);

        if ($requisito->entregas()->exists()) {
            return response()->json([
                'message' => 'No se puede eliminar este requisito porque ya tiene entregas registradas.',
            ], 422);
        }

        if ($solicitud->requisitos()->count() <= 1) {
            return response()->json([
                'message' => 'La solicitud debe conservar al menos un requisito.',
            ], 422);
        }

        $requisito->delete();

        return response()->json(['message' => 'Requisito eliminado correctamente.']);
    }

    private function conteosSolicitud(): array
    {
        return [
            'requisitos',
            'envios',
            'envios as envios_completados_count' => function ($query) {
                $query->whereIn('estado', ['enviado', 'aprobado']);
            },
            'requisitos as requisitos_entregados_count' => function ($query) {
                $query->whereHas('entregas', function ($q) {
                    $q->where(function ($sub) {
                        $sub->whereNotNull('archivo_key')
                            ->orWhere(function ($texto) {
                                $texto->whereNotNull('valor_texto')
                                    ->where('valor_texto', '!=', '')
                                    ->where('valor_texto', '!=', 'false');
                            });
                    });
                });
            },
        ];
    }

    private function generarSlugUnico(): string
    {
        do {
            $slug = Str::lower(Str::random(10));
        } while (Solicitud::where('slug', $slug)->exists());

        return $slug;
    }

    private function attachDownloadUrl(Entrega $entrega, array &$urlCache = []): void
    {
        if (!$entrega->archivo_key) {
            return;
        }

        if (array_key_exists($entrega->archivo_key, $urlCache)) {
            $entrega->download_url = $urlCache[$entrega->archivo_key];
            return;
        }

        try {
            /** @var \Illuminate\Filesystem\AwsS3V3Adapter $disk */
            $disk = Storage::disk('r2');
            $url = $disk->temporaryUrl(
                $entrega->archivo_key,
                now()->addMinutes(30)
            );
        } catch (\Throwable $e) {
            report($e);
            $url = null;
        }

        $urlCache[$entrega->archivo_key] = $url;
        $entrega->download_url = $url;
    }
}
