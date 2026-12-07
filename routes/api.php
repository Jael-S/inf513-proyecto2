<?php

use App\Http\Controllers\Api\ExternalEnrollmentController;
use App\Http\Controllers\LookupController;
use Illuminate\Support\Facades\Route;

// Rutas de Lookups publicas (Fase 1)
Route::prefix('v1/lookups')->group(function () {
    Route::get('/origenes', [LookupController::class, 'origenes']);
    Route::get('/etapas', [LookupController::class, 'etapas']);
    Route::get('/motivos-perdida', [LookupController::class, 'motivosPerdida']);
});

// Integracion bidireccional con Grupo 06: receptor de matriculas directas
Route::post('/v1/matriculas-externas', [ExternalEnrollmentController::class, 'store'])
    ->middleware(['webhook.token', 'throttle:webhook-matriculas']);