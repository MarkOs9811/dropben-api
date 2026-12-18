<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlanesController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $planes = Plan::query()
            ->where('activo', true)
            ->orderBy('precio_mensual_centavos')
            ->get([
                'id',
                'slug',
                'nombre',
                'precio_mensual_centavos',
                'precio_anual_centavos',
                'moneda',
                'max_solicitudes_activas',
                'max_miembros',
                'max_mb_archivo',
                'max_almacenamiento_mb',
                'features',
                'activo',
            ]);

        $workspace = $user->currentWorkspace
            ?? $user->workspaces()->first()
            ?? $user->workspacesMiembro()->first();

        if (! $workspace) {
            return response()->json([
                'plan_actual' => 'dropb',
                'rol_actual' => null,
                'suscripcion' => null,
                'planes' => $planes,
            ]);
        }

        $workspace->loadMissing('suscripcionActiva.plan');
        $suscripcion = $workspace->suscripcionActiva;

        $rolActual = $workspace->miembros()
            ->whereKey($user->id)
            ->first()?->pivot?->rol
            ?? ((int) $workspace->user_id === (int) $user->id ? 'owner' : null);

        return response()->json([
            'plan_actual' => $suscripcion?->plan?->slug ?? 'dropb',
            'rol_actual' => $rolActual,
            'suscripcion' => $suscripcion ? [
                'estado' => $suscripcion->estado,
                'ciclo' => $suscripcion->ciclo,
                'termina_en' => $suscripcion->termina_en?->toISOString(),
            ] : null,
            'planes' => $planes,
        ]);
    }
}
