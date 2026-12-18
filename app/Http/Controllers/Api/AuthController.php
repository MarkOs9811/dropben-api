<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Suscripcion;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'workspace_nombre' => ['required', 'string', 'max:120'],
        ]);

        return DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
            ]);

            $workspace = Workspace::create([
                'user_id' => $user->id,
                'nombre' => $data['workspace_nombre'],
                'slug' => Str::slug($data['workspace_nombre']) . '-' . Str::lower(Str::random(4)),
            ]);

            // Registrar al creador como owner en workspace_user y asignarlo como workspace activo
            $workspace->miembros()->syncWithoutDetaching([
                $user->id => ['rol' => 'owner'],
            ]);
            $user->update(['current_workspace_id' => $workspace->id]);

            // Suscripción inicial gratuita
            $planInicial = Plan::query()->where('slug', 'dropb')->first();
            if ($planInicial) {
                Suscripcion::create([
                    'workspace_id' => $workspace->id,
                    'plan_id' => $planInicial->id,
                    'estado' => 'activa',
                    'ciclo' => 'mensual',
                    'proveedor' => 'manual',
                    'inicia_en' => now(),
                ]);
            }

            $token = $user->createToken('briefdrop-web')->plainTextToken;

            return response()->json([
                'token' => $token,
                'workspace' => $workspace, // compatibilidad si registro-page lo lee
                ...$this->buildAuthPayload($user->fresh()),
            ], 201);
        });
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Las credenciales ingresadas no son correctas.'],
            ]);
        }

        $token = $user->createToken('briefdrop-web')->plainTextToken;

        return response()->json([
            'token' => $token,
            ...$this->buildAuthPayload($user),
        ]);
    }

    public function me(Request $request)
    {
        return response()->json($this->buildAuthPayload($request->user()));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada']);
    }

    private function buildAuthPayload(User $user): array
    {
        $ownedWorkspaces = $user->workspaces()->get();
        $memberWorkspaces = $user->workspacesMiembro()->get();

        $modelsById = [];
        $workspacesList = [];

        foreach ($ownedWorkspaces as $ws) {
            $modelsById[$ws->id] = $ws;
            $workspacesList[$ws->id] = [
                'id' => $ws->id,
                'nombre' => $ws->nombre,
                'slug' => $ws->slug,
                'logo_path' => $ws->logo_path,
                'color_marca' => $ws->color_marca,
                'rol' => 'owner',
            ];
        }

        foreach ($memberWorkspaces as $ws) {
            if (! isset($modelsById[$ws->id])) {
                $modelsById[$ws->id] = $ws;
                $workspacesList[$ws->id] = [
                    'id' => $ws->id,
                    'nombre' => $ws->nombre,
                    'slug' => $ws->slug,
                    'logo_path' => $ws->logo_path,
                    'color_marca' => $ws->color_marca,
                    'rol' => $ws->pivot->rol ?? 'miembro',
                ];
            }
        }

        $activeEntry = ($user->current_workspace_id && isset($workspacesList[$user->current_workspace_id]))
            ? $workspacesList[$user->current_workspace_id]
            : (count($workspacesList) ? reset($workspacesList) : null);

        $workspace = $activeEntry ? $modelsById[$activeEntry['id']] : null;
        $suscripcion = null;
        $plan = null;

        if ($workspace) {
            $workspace->load('suscripcionActiva.plan');
            $suscripcion = $workspace->suscripcionActiva;
            $plan = $suscripcion?->plan;
        }

        if (! $plan) {
            $plan = Plan::query()->where('slug', 'dropb')->first();
        }

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $user->avatar,
                'current_workspace_id' => $workspace?->id,
            ],
            'workspace_actual' => $activeEntry,
            'workspaces' => array_values($workspacesList),
            'rol_actual' => $activeEntry['rol'] ?? null,
            'suscripcion' => $suscripcion ? [
                'estado' => $suscripcion->estado,
                'ciclo' => $suscripcion->ciclo,
                'proveedor' => $suscripcion->proveedor,
                'inicia_en' => $suscripcion->inicia_en?->toISOString(),
                'prueba_termina_en' => $suscripcion->prueba_termina_en?->toISOString(),
                'termina_en' => $suscripcion->termina_en?->toISOString(),
                'cancelada_en' => $suscripcion->cancelada_en?->toISOString(),
            ] : null,
            'plan_actual' => $plan ? [
                'id' => $plan->id,
                'slug' => $plan->slug,
                'nombre' => $plan->nombre,
                'precio_mensual_centavos' => $plan->precio_mensual_centavos,
                'precio_anual_centavos' => $plan->precio_anual_centavos,
                'moneda' => $plan->moneda,
                'max_solicitudes_activas' => $plan->max_solicitudes_activas,
                'max_miembros' => $plan->max_miembros,
                'max_mb_archivo' => $plan->max_mb_archivo,
                'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
                'features' => $plan->features ?? [],
                'activo' => $plan->activo,
            ] : null,
        ];
    }
}
