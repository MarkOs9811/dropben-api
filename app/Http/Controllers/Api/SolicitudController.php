<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entrega;
use App\Models\Solicitud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SolicitudController extends Controller
{
    public function index(Request $request)
    {
        $workspace = $request->user()->workspaces()->firstOrFail();

        $solicitudes = $workspace->solicitudes()
            ->withCount([
                'requisitos',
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
        $data = $request->validate([
            'titulo' => ['required', 'string', 'max:200'],
            'descripcion' => ['nullable', 'string'],
            'cliente_nombre' => ['required', 'string', 'max:150'],
            'cliente_email' => ['nullable', 'email'],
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
            $solicitud = $workspace->solicitudes()->create([
                'titulo' => $data['titulo'],
                'descripcion' => $data['descripcion'] ?? null,
                'cliente_nombre' => $data['cliente_nombre'],
                'cliente_email' => $data['cliente_email'] ?? null,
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

            return $solicitud->load('requisitos');
        });

        return response()->json(['solicitud' => $solicitud], 201);
    }

    public function show(Request $request, Solicitud $solicitud)
    {
        $workspace = $request->user()->workspaces()->firstOrFail();
        abort_if($solicitud->workspace_id !== $workspace->id, 403);

        $solicitud->load(['requisitos.entregas']);

        // Generar URLs temporales de lectura para descargar archivos desde R2
        $solicitud->requisitos->each(function ($requisito) {
            $requisito->entregas->each(function ($entrega) {
                if ($entrega->archivo_key) {
                    /** @var \Illuminate\Filesystem\AwsS3V3Adapter $disk */
                    $disk = Storage::disk('r2');
                    $entrega->download_url = $disk->temporaryUrl(
                        $entrega->archivo_key,
                        now()->addMinutes(30)
                    );
                }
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

        $workspace = $request->user()->workspaces()->firstOrFail();
        $solicitud = $entrega->requisito->solicitud;
        abort_if($solicitud->workspace_id !== $workspace->id, 403);

        $entrega->update([
            'estado_revision' => $data['estado_revision'],
            'comentario_correccion' => $data['estado_revision'] === 'correccion'
                ? $data['comentario_correccion']
                : null,
        ]);

        // Si todos los requisitos obligatorios tienen entrega aprobada, marcar solicitud completada
        $pendientes = $solicitud->requisitos()
            ->where('obligatorio', true)
            ->whereDoesntHave('entregas', fn($q) => $q->where('estado_revision', 'aprobado'))
            ->count();

        if ($pendientes === 0) {
            $solicitud->update(['estado' => 'completado']);
        } elseif ($data['estado_revision'] === 'correccion') {
            $solicitud->update(['estado' => 'pendiente']);
        }

        return response()->json(['entrega' => $entrega]);
    }
}
