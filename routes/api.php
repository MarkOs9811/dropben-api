<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PortalEntregaController;
use App\Http\Controllers\Api\SolicitudController;
use Illuminate\Support\Facades\Route;

// Autenticación
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

// Portal público de entrega del cliente (sin registro)
Route::prefix('portal/{slug}')->group(function () {
    Route::get('/', [PortalEntregaController::class, 'show']);
    Route::post('/upload-url', [PortalEntregaController::class, 'presignedUploadUrl']);
    Route::post('/respuestas', [PortalEntregaController::class, 'guardarRespuesta']);
    Route::post('/confirmar', [PortalEntregaController::class, 'confirmarEnvioFinal']);
});

// Rutas privadas del negocio (Sanctum)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/solicitudes', [SolicitudController::class, 'index']);
    Route::post('/solicitudes', [SolicitudController::class, 'store']);
    Route::get('/solicitudes/{solicitud}', [SolicitudController::class, 'show']);
    Route::patch('/entregas/{entrega}/revisar', [SolicitudController::class, 'revisarEntrega']);
});
