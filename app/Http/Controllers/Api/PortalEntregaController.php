<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entrega;
use App\Models\Requisito;
use App\Models\Solicitud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PortalEntregaController extends Controller
{
    public function show(string $slug)
    {
        $solicitud = Solicitud::where('slug', $slug)
            ->with(['workspace:id,nombre,logo_path,color_marca', 'requisitos.entregas'])
            ->firstOrFail();

        return response()->json(['solicitud' => $solicitud]);
    }

    public function presignedUploadUrl(Request $request, string $slug)
    {
        $solicitud = Solicitud::where('slug', $slug)->firstOrFail();

        $data = $request->validate([
            'requisito_id' => ['required', 'integer'],
            'filename' => ['required', 'string', 'max:255'],
            'content_type' => ['required', 'string', 'max:120'],
        ]);

        $requisito = $solicitud->requisitos()->findOrFail($data['requisito_id']);
        $extension = pathinfo($data['filename'], PATHINFO_EXTENSION);
        $key = "workspaces/{$solicitud->workspace_id}/solicitudes/{$solicitud->id}/req_{$requisito->id}_" . Str::uuid() . ($extension ? ".{$extension}" : '');
        /** @var \Illuminate\Filesystem\AwsS3V3Adapter $disk */
        $disk = Storage::disk('r2');

        ['url' => $uploadUrl, 'headers' => $headers] = $disk->temporaryUploadUrl(
            $key,
            now()->addMinutes(15),
            ['ContentType' => $data['content_type']]
        );

        return response()->json([
            'upload_url' => $uploadUrl,
            'headers' => $headers,
            'archivo_key' => $key,
        ]);
    }

    public function guardarRespuesta(Request $request, string $slug)
    {
        $solicitud = Solicitud::where('slug', $slug)->firstOrFail();

        $data = $request->validate([
            'requisito_id' => ['required', 'integer'],
            'valor_texto' => ['nullable', 'string'],
            'archivo_key' => ['nullable', 'string'],
            'archivo_nombre' => ['nullable', 'string'],
            'archivo_peso' => ['nullable', 'integer'],
        ]);

        /** @var Requisito $requisito */
        $requisito = $solicitud->requisitos()->findOrFail($data['requisito_id']);

        $entrega = Entrega::updateOrCreate(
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

        return response()->json(['entrega' => $entrega]);
    }

    public function confirmarEnvioFinal(string $slug)
    {
        $solicitud = Solicitud::where('slug', $slug)->with('requisitos.entregas')->firstOrFail();

        $faltantes = $solicitud->requisitos
            ->where('obligatorio', true)
            ->filter(fn($req) => $req->entregas->isEmpty())
            ->count();

        if ($faltantes > 0) {
            return response()->json([
                'message' => "Aún faltan {$faltantes} requisitos obligatorios por completar.",
            ], 422);
        }

        $solicitud->update(['estado' => 'en_revision']);

        return response()->json([
            'message' => 'Entrega enviada correctamente.',
            'solicitud' => $solicitud,
        ]);
    }
}
