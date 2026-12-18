<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PlanesController;
use App\Http\Controllers\Api\PortalEntregaController;
use App\Http\Controllers\Api\SolicitudController;
use App\Http\Controllers\Api\SoporteTicketController;
use Illuminate\Support\Facades\Route;

// Autenticación
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

// Portal público de entrega (Proyectos 1:1 y Servicios 1:N)
Route::prefix('portal/{slug}')->group(function () {
    Route::post('/iniciar', [PortalEntregaController::class, 'iniciarEnvio']);
    Route::post('/upload-url', [PortalEntregaController::class, 'presignedUploadUrl']);
    Route::post('/respuestas', [PortalEntregaController::class, 'guardarRespuesta']);
    Route::post('/confirmar', [PortalEntregaController::class, 'confirmarEnvioFinal']);
    Route::get('/{token?}', [PortalEntregaController::class, 'show']);
});

// Rutas privadas del workspace (Sanctum)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Solicitudes (Proyectos y Servicios)
    Route::get('/solicitudes', [SolicitudController::class, 'index']);
    Route::post('/solicitudes', [SolicitudController::class, 'store']);
    Route::get('/solicitudes/{solicitud}', [SolicitudController::class, 'show']);
    Route::patch('/solicitudes/{solicitud}', [SolicitudController::class, 'update']);

    // Gestión de requisitos
    Route::post('/solicitudes/{solicitud}/requisitos', [SolicitudController::class, 'storeRequisito']);
    Route::patch('/requisitos/{requisito}', [SolicitudController::class, 'updateRequisito']);
    Route::delete('/requisitos/{requisito}', [SolicitudController::class, 'destroyRequisito']);

    // Revisión de entregas
    Route::patch('/entregas/{entrega}/revisar', [SolicitudController::class, 'revisarEntrega']);

    // Soporte SaaS
    Route::get('/soporte', [SoporteTicketController::class, 'index']);
    Route::post('/soporte', [SoporteTicketController::class, 'store']);

    // Ruta para Planes

    Route::get('/planes', [PlanesController::class, 'index']);
});
