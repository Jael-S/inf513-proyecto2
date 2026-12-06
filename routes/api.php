<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LookupController;

// Rutas de Lookups publicas (Fase 1)
Route::prefix('v1/lookups')->group(function () {
    Route::get('/origenes', [LookupController::class, 'origenes']);
    Route::get('/etapas', [LookupController::class, 'etapas']);
    Route::get('/motivos-perdida', [LookupController::class, 'motivosPerdida']);
});