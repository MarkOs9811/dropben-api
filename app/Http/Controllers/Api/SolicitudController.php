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
            ->withCount([
                'requisitos',
                'envios',
                'envios as envios_completados_count' => function ($query) {
                    $query->whereIn('estado', ['enviado', 'aprobado']);
                },
                'requisitos as requisitos_entregados_count' => function ($query) {
                    $query->whereHas('entregas');
                },
            ])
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
                'slug' => Str::lower(Str::random(10)),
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
            'requisitos.entregas.envio',
            'envios' => fn($q) => $q->latest(),
            'envios.entregas.requisito',
        ]);

        // Adjuntar URLs temporales de R2 tanto en la vista agrupada por envío (Servicio)
        // como en la vista por requisito (Proyecto)
        $solicitud->envios->each(function ($envio) {
            $envio->entregas->each(fn($entrega) => $this->attachDownloadUrl($entrega));
        });

        $solicitud->requisitos->each(function ($requisito) {
            $requisito->entregas->each(fn($entrega) => $this->attachDownloadUrl($entrega));
        });

        return response()->json(['solicitud' => $solicitud]);
    }

    public function revisarEntrega(Request $request, Entrega $entrega)
    {
        $data = $request->validate([
            'estado_revision' => ['required', 'in:aprobado,correccion'],
            'comentario_correccion' => ['nullable', 'string', 'required_if:estado_revision,correccion'],
        ]);

        $workspace = $request->user()->workspaces()->firstOrFail();
        $envio = $entrega->envio;
        $solicitud = $envio ? $envio->solicitud : $entrega->requisito->solicitud;

        abort_if($solicitud->workspace_id !== $workspace->id, 403);

        $entrega->update([
            'estado_revision' => $data['estado_revision'],
            'comentario_correccion' => $data['estado_revision'] === 'correccion'
                ? $data['comentario_correccion']
                : null,
        ]);

        if ($envio) {
            // Evaluar pendientes únicamente dentro del envío de ESTE cliente/postulante
            $pendientesEnEnvio = $solicitud->requisitos()
                ->where('obligatorio', true)
                ->whereDoesntHave('entregas', function ($q) use ($envio) {
                    $q->where('envio_id', $envio->id)
                        ->where('estado_revision', 'aprobado');
                })
                ->count();

            if ($pendientesEnEnvio === 0) {
                $envio->update(['estado' => 'aprobado']);
            } elseif ($data['estado_revision'] === 'correccion') {
                $envio->update(['estado' => 'observado']);
            } else {
                $envio->update(['estado' => 'en_revision']);
            }

            // Si es Proyecto (1 a 1), sincronizar el estado general de la solicitud
            if ($solicitud->tipo === 'proyecto') {
                if ($pendientesEnEnvio === 0) {
                    $solicitud->update(['estado' => 'completado']);
                } elseif ($data['estado_revision'] === 'correccion') {
                    $solicitud->update(['estado' => 'pendiente']);
                }
            }
        }

        return response()->json([
            'entrega' => $entrega,
            'envio' => $envio?->fresh(),
        ]);
    }

    private function attachDownloadUrl(Entrega $entrega): void
    {
        if ($entrega->archivo_key) {
            /** @var \Illuminate\Filesystem\AwsS3V3Adapter $disk */
            $disk = Storage::disk('r2');
            $entrega->download_url = $disk->temporaryUrl(
                $entrega->archivo_key,
                now()->addMinutes(30)
            );
        }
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

        $solicitud->update($data);

        // Si es Proyecto (1:1), mantener sincronizados los datos del cliente en su envío único
        if ($solicitud->tipo === 'proyecto' && (array_key_exists('cliente_nombre', $data) || array_key_exists('cliente_email', $data))) {
            $solicitud->envios()->first()?->update([
                'cliente_nombre' => $solicitud->cliente_nombre ?? 'Cliente',
                'cliente_email' => $solicitud->cliente_email ?? '',
            ]);
        }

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
        abort_if($requisito->solicitud->workspace_id !== $workspace->id, 403);

        $data = $request->validate([
            'titulo' => ['sometimes', 'required', 'string', 'max:200'],
            'instrucciones' => ['nullable', 'string'],
            'tipo' => ['sometimes', 'required', 'in:archivo,texto,opcion,confirmacion'],
            'obligatorio' => ['boolean'],
            'configuracion' => ['nullable', 'array'],
            'orden' => ['sometimes', 'integer', 'min:0'],
        ]);

        $requisito->update($data);

        return response()->json(['requisito' => $requisito->fresh()]);
    }

    public function destroyRequisito(Request $request, Requisito $requisito)
    {
        $workspace = $request->user()->workspaces()->firstOrFail();
        $solicitud = $requisito->solicitud;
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
}
