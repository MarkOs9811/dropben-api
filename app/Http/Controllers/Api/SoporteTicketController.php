<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SoporteTicket;
use Illuminate\Http\Request;

class SoporteTicketController extends Controller
{
    public function index(Request $request)
    {
        $workspace = $request->user()->workspaces()->firstOrFail();

        $tickets = SoporteTicket::where('workspace_id', $workspace->id)
            ->latest()
            ->get();

        return response()->json(['tickets' => $tickets]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'tipo' => ['nullable', 'in:bug,mejora,consulta'],
            'asunto' => ['required', 'string', 'max:200'],
            'mensaje' => ['required', 'string', 'max:3000'],
            'ruta' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $workspace = $user->workspaces()->firstOrFail();

        $ticket = SoporteTicket::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'tipo' => $data['tipo'] ?? 'consulta',
            'asunto' => $data['asunto'],
            'mensaje' => $data['mensaje'],
            'ruta' => $data['ruta'] ?? null,
            'estado' => 'abierto',
        ]);

        return response()->json([
            'message' => 'Ticket registrado correctamente.',
            'ticket' => $ticket,
        ], 201);
    }
}
