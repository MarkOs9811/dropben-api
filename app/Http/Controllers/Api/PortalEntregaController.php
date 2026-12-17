<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entrega;
use App\Models\Envio;
use App\Models\Solicitud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PortalEntregaController extends Controller
{
    public function show(Request $request, string $slug, ?string $token = null)
    {
        $token = $token ?? $request->query('token');

        $solicitud = Solicitud::with([
            'workspace:id,nombre',
            'requisitos' => fn($q) => $q->orderBy('orden'),
        ])->where('slug', $slug)->firstOrFail();

        // Caso 1: Proyecto (1 a 1) -> carga directo su único envío
        if ($solicitud->tipo === 'proyecto') {
            $envio = $solicitud->envios()->first();

            if (!$envio) {
                $envio = $solicitud->envios()->create([
                    'token' => Str::random(24),
                    'cliente_nombre' => $solicitud->cliente_nombre ?? 'Cliente',
                    'cliente_email' => $solicitud->cliente_email ?? '',
                    'estado' => 'en_progreso',
                ]);
            }

            $envio->load('entregas');
            $this->adjuntarUrlsDescarga($envio);

            return response()->json([
                'solicitud' => $solicitud,
                'envio' => $envio,
                'requiere_inicio' => false,
            ]);
        }

        // Caso 2: Servicio (1 a N) sin token -> solicita datos iniciales
        if (!$token) {
            return response()->json([
                'solicitud' => $solicitud,
                'envio' => null,
                'requiere_inicio' => true,
            ]);
        }

        // Caso 3: Servicio (1 a N) con token personal -> retoma su progreso aislado
        $envio = $solicitud->envios()
            ->where('token', $token)
            ->with('entregas')
            ->firstOrFail();

        $this->adjuntarUrlsDescarga($envio);

        return response()->json([
            'solicitud' => $solicitud,
            'envio' => $envio,
            'requiere_inicio' => false,
        ]);
    }

    public function iniciarEnvio(Request $request, string $slug)
    {
        $solicitud = Solicitud::with([
            'workspace:id,nombre',
            'requisitos' => fn($q) => $q->orderBy('orden'),
        ])->where('slug', $slug)->firstOrFail();

        $data = $request->validate([
            'cliente_nombre' => ['required', 'string', 'max:150'],
            'cliente_email' => ['required', 'email', 'max:255'],
        ]);

        if ($solicitud->tipo === 'proyecto') {
            $envio = $solicitud->envios()->firstOrFail()->load('entregas');
            $this->adjuntarUrlsDescarga($envio);

            return response()->json([
                'solicitud' => $solicitud,
                'envio' => $envio,
                'token' => $envio->token,
                'requiere_inicio' => false,
            ]);
        }

        $envio = $solicitud->envios()->create([
            'token' => Str::random(24),
            'cliente_nombre' => $data['cliente_nombre'],
            'cliente_email' => $data['cliente_email'],
            'estado' => 'en_progreso',
        ]);

        return response()->json([
            'solicitud' => $solicitud,
            'envio' => $envio->load('entregas'),
            'token' => $envio->token,
            'requiere_inicio' => false,
        ], 201);
    }

    public function presignedUploadUrl(Request $request, string $slug)
    {
        $data = $request->validate([
            'token' => ['nullable', 'string'],
            'requisito_id' => ['required', 'integer'],
            'filename' => ['required', 'string', 'max:255'],
            'content_type' => ['nullable', 'string', 'max:120'],
            'size' => ['nullable', 'integer', 'min:1'],
        ]);

        $solicitud = Solicitud::where('slug', $slug)->firstOrFail();
        $envio = $this->resolverEnvio($request, $solicitud, $data['token'] ?? null);

        abort_if($envio->estado === 'aprobado', 422, 'Este envío ya fue aprobado y no admite cambios.');

        $requisito = $solicitud->requisitos()
            ->where('id', $data['requisito_id'])
            ->firstOrFail();

        $config = $requisito->configuracion ?? [];
        $extension = strtolower(pathinfo($data['filename'], PATHINFO_EXTENSION));

        if (!empty($config['extensiones']) && is_array($config['extensiones'])) {
            $permitidas = array_map(
                fn($ext) => strtolower(ltrim((string) $ext, '.')),
                $config['extensiones']
            );

            if ($extension && !in_array($extension, $permitidas, true)) {
                return response()->json([
                    'message' => 'Formato no permitido. Extensiones aceptadas: ' . implode(', ', $config['extensiones']),
                ], 422);
            }
        }

        if (!empty($config['max_mb']) && !empty($data['size'])) {
            $maxBytes = ((int) $config['max_mb']) * 1024 * 1024;
            if ($data['size'] > $maxBytes) {
                return response()->json([
                    'message' => "El archivo supera el límite máximo de {$config['max_mb']} MB.",
                ], 422);
            }
        }

        $nombreLimpio = Str::slug(pathinfo($data['filename'], PATHINFO_FILENAME)) ?: 'archivo';
        $archivoKey = sprintf(
            'workspaces/%d/solicitudes/%d/envios/%d/%s_%s%s',
            $solicitud->workspace_id,
            $solicitud->id,
            $envio->id,
            Str::uuid(),
            $nombreLimpio,
            $extension ? ".{$extension}" : ''
        );

        $contentType = $data['content_type'] ?: 'application/octet-stream';

        /** @var \Illuminate\Filesystem\AwsS3V3Adapter $disk */
        $disk = Storage::disk('r2');
        $presigned = $disk->temporaryUploadUrl(
            $archivoKey,
            now()->addMinutes(15),
            ['ContentType' => $contentType]
        );

        $rawHeaders = $presigned['headers'] ?? [];
        $headers = ['Content-Type' => $contentType];

        foreach ($rawHeaders as $name => $value) {
            if (in_array(strtolower($name), ['host', 'content-type'], true)) {
                continue;
            }
            $headers[$name] = is_array($value) ? implode(', ', $value) : (string) $value;
        }

        return response()->json([
            'upload_url' => $presigned['url'],
            'url' => $presigned['url'],
            'headers' => $headers,
            'archivo_key' => $archivoKey,
            'key' => $archivoKey,
            'requisito_id' => $requisito->id,
        ]);
    }

    public function guardarRespuesta(Request $request, string $slug)
    {
        $data = $request->validate([
            'token' => ['nullable', 'string'],
            'requisito_id' => ['required', 'integer'],
            'valor_texto' => ['nullable', 'string'],
            'archivo_key' => ['nullable', 'string', 'max:500'],
            'archivo_nombre' => ['nullable', 'string', 'max:255'],
            'archivo_peso' => ['nullable', 'integer'],
        ]);

        $solicitud = Solicitud::where('slug', $slug)->firstOrFail();
        $envio = $this->resolverEnvio($request, $solicitud, $data['token'] ?? null);

        abort_if($envio->estado === 'aprobado', 422, 'Este envío ya fue aprobado y no admite cambios.');

        $requisito = $solicitud->requisitos()
            ->where('id', $data['requisito_id'])
            ->firstOrFail();

        if (!empty($data['archivo_key'])) {
            $prefijoEsperado = "workspaces/{$solicitud->workspace_id}/solicitudes/{$solicitud->id}/envios/{$envio->id}/";
            abort_unless(
                str_starts_with($data['archivo_key'], $prefijoEsperado) && !str_contains($data['archivo_key'], '..'),
                403,
                'La ruta del archivo no corresponde a este envío.'
            );
        }

        $entregaPrevia = $envio->entregas()
            ->where('requisito_id', $requisito->id)
            ->first();

        if (
            $entregaPrevia?->archivo_key &&
            !empty($data['archivo_key']) &&
            $entregaPrevia->archivo_key !== $data['archivo_key']
        ) {
            try {
                Storage::disk('r2')->delete($entregaPrevia->archivo_key);
            } catch (\Throwable) {
                // Ignorar si el archivo anterior ya no existía en R2
            }
        }

        $entrega = $envio->entregas()->updateOrCreate(
            ['requisito_id' => $requisito->id],
            [
                'valor_texto' => $data['valor_texto'] ?? null,
                'archivo_key' => $data['archivo_key'] ?? null,
                'archivo_nombre' => $data['archivo_nombre'] ?? null,
                'archivo_peso' => $data['archivo_peso'] ?? null,
                'estado_revision' => 'pendiente',
                'comentario_correccion' => null,
            ]
        );

        if ($envio->estado === 'observado') {
            $envio->update(['estado' => 'en_progreso']);
        }

        $this->adjuntarUrlDescargaEntrega($entrega);

        return response()->json([
            'entrega' => $entrega,
            'envio' => $envio->fresh(),
        ]);
    }

    public function confirmarEnvioFinal(Request $request, string $slug)
    {
        $solicitud = Solicitud::where('slug', $slug)->firstOrFail();
        $envio = $this->resolverEnvio($request, $solicitud, $request->input('token'));

        $faltantes = $solicitud->requisitos()
            ->where('obligatorio', true)
            ->whereDoesntHave('entregas', function ($q) use ($envio) {
                $q->where('envio_id', $envio->id)
                    ->where(function ($sub) {
                        $sub->whereNotNull('archivo_key')
                            ->orWhere(function ($texto) {
                                $texto->whereNotNull('valor_texto')
                                    ->where('valor_texto', '!=', '')
                                    ->where('valor_texto', '!=', 'false');
                            });
                    });
            })
            ->pluck('titulo');

        if ($faltantes->isNotEmpty()) {
            return response()->json([
                'message' => 'Faltan requisitos obligatorios por completar.',
                'faltantes' => $faltantes,
            ], 422);
        }

        $envio->update([
            'estado' => 'enviado',
            'confirmado_at' => now(),
        ]);

        if ($solicitud->tipo === 'proyecto') {
            $solicitud->update(['estado' => 'en_revision']);
        }

        return response()->json([
            'message' => 'Envío confirmado correctamente.',
            'envio' => $envio->fresh(),
        ]);
    }

    private function resolverEnvio(Request $request, Solicitud $solicitud, ?string $token = null): Envio
    {
        $token = $token ?? $request->query('token') ?? $request->input('token');

        if ($solicitud->tipo === 'proyecto') {
            return $token
                ? $solicitud->envios()->where('token', $token)->firstOrFail()
                : $solicitud->envios()->firstOrFail();
        }

        abort_if(!$token, 422, 'Se requiere el token individual del envío para este servicio.');

        return $solicitud->envios()->where('token', $token)->firstOrFail();
    }

    private function adjuntarUrlsDescarga(Envio $envio): void
    {
        $envio->entregas->each(fn(Entrega $entrega) => $this->adjuntarUrlDescargaEntrega($entrega));
    }

    private function adjuntarUrlDescargaEntrega(Entrega $entrega): void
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
}
