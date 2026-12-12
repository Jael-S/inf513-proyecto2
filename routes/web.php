<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LeadAssignmentController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\UsuarioController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CsvImportController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\LeadInterestController;
use App\Http\Controllers\CoordinatorVersionController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\OrigenLeadController;
use App\Http\Controllers\MotivoPerdidaController;
use App\Http\Controllers\DescuentoController;
use App\Http\Controllers\BitacoraController;
use App\Http\Controllers\RecordatorioController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PublicRegistrationController;
use App\Http\Controllers\LeadEstadoController;

// Paso 6: Landing Page Corporativa FICCT en Raíz (/) y Captación Libre
Route::get('/', [PublicRegistrationController::class, 'landing'])->name('landing');
Route::get('/registro', [PublicRegistrationController::class, 'showForm'])->name('registro.form');
Route::post('/registro', [PublicRegistrationController::class, 'register'])
    ->middleware('throttle:public-register')
    ->name('registro.submit');

// Seguimiento público del postulante mediante token (sin credenciales)
Route::get('/estado/{token}', [LeadEstadoController::class, 'show'])->name('lead.estado');

// Rutas Públicas (Auth)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

    // Paso 4: Recuperación de Contraseñas (Brevo SMTP / Signed URLs)
    Route::get('/recuperar-password', [PasswordResetController::class, 'showForgotPasswordForm'])->name('password.request');
    Route::post('/recuperar-password', [PasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:password-reset')
        ->name('password.email');
    Route::get('/reset-password/{id}', [PasswordResetController::class, 'showResetPasswordForm'])->name('password.reset');
    Route::post('/reset-password/{id}', [PasswordResetController::class, 'resetPassword'])->name('password.update');
});

// Rutas Protegidas por Autenticación
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Dashboard (todos los roles autenticados)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Búsqueda Global Predictiva en Header (Requisito Evans)
    Route::get('/busqueda-global', [LeadController::class, 'globalSearch'])->name('busqueda.global');

    // Módulo 1: Gestión de Usuarios (Exclusivo Administrador)
    Route::middleware('checkRole:Administrador')->group(function () {
        Route::get('/usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
        Route::post('/usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');
        Route::put('/usuarios/{id}', [UsuarioController::class, 'update'])->name('usuarios.update');
        Route::patch('/usuarios/{id}/status', [UsuarioController::class, 'toggleStatus'])->name('usuarios.toggle-status');
        Route::patch('/usuarios/{id}/round-robin', [UsuarioController::class, 'toggleRoundRobin'])->name('usuarios.toggle-round-robin');

        Route::get('/lookups', [LookupController::class, 'index'])->name('lookups.index');
    });

    // Bolsa Común (Administrador y Vendedor) - Definido antes de {id} para evitar colisión
    Route::middleware('checkRole:Administrador,Vendedor')->group(function () {
        Route::get('/leads/bolsa-comun', [LeadController::class, 'pool'])->name('leads.pool');
    });

    // Importación CSV (Admin/Coordinador) — antes de /leads/{id}
    Route::middleware('checkRole:Administrador,Coordinador')->group(function () {
        Route::get('/leads/import', [CsvImportController::class, 'index'])->name('importar.csv');
        Route::get('/leads/import/history', [CsvImportController::class, 'history'])->name('importar.csv.history');
        Route::post('/leads/import', [CsvImportController::class, 'store'])->name('importar.csv.store');
    });

    // Asignación masiva automática Round-Robin (Exclusivo Administrador)
    Route::middleware('checkRole:Administrador')->group(function () {
        Route::post('/leads/asignar-automatico', [LeadAssignmentController::class, 'roundRobin'])->name('leads.round-robin');
    });

    // Módulo 2: Gestión de Prospectos (Leads) - Acceso según rol
    Route::middleware('checkRole:Administrador,Coordinador,Vendedor')->group(function () {
        Route::get('/leads', [LeadController::class, 'index'])->name('leads.index');
        Route::get('/alumnos', [LeadController::class, 'convertidos'])->name('leads.convertidos');
        Route::get('/leads/perdidos', [LeadController::class, 'perdidos'])->name('leads.perdidos');
        Route::get('/leads/create', [LeadController::class, 'create'])->name('leads.create');
        Route::post('/leads', [LeadController::class, 'store'])->name('leads.store');
        Route::get('/leads/{id}', [LeadController::class, 'show'])->whereNumber('id')->name('leads.show');
        Route::get('/leads/{id}/edit', [LeadController::class, 'edit'])->whereNumber('id')->name('leads.edit');
        Route::put('/leads/{id}', [LeadController::class, 'update'])->whereNumber('id')->name('leads.update');

        // Pipeline Kanban (Administrador, Coordinador y Vendedor)
        Route::get('/pipeline', [PipelineController::class, 'board'])->name('pipeline.board');
        Route::patch('/leads/{id}/etapa', [PipelineController::class, 'changeStage'])->whereNumber('id')->name('leads.etapa');
    });

    // Reactivación de Leads Perdidos (Exclusivo Administrador)
    Route::middleware('checkRole:Administrador')->group(function () {
        Route::post('/leads/{id}/reactivar', [LeadController::class, 'reactivar'])->whereNumber('id')->name('leads.reactivar');
    });

    // Canales de Origen (Administrador y Coordinador)
    Route::middleware('checkRole:Administrador,Coordinador')->group(function () {
        Route::get('/origenes', [OrigenLeadController::class, 'index'])->name('origenes.index');
        Route::post('/origenes', [OrigenLeadController::class, 'store'])->name('origenes.store');
        Route::put('/origenes/{id}', [OrigenLeadController::class, 'update'])->whereNumber('id')->name('origenes.update');
        Route::delete('/origenes/{id}', [OrigenLeadController::class, 'destroy'])->whereNumber('id')->name('origenes.destroy');
    });

    // Motivos de Pérdida (Administrador y Coordinador)
    Route::middleware('checkRole:Administrador,Coordinador')->group(function () {
        Route::get('/motivos-perdida', [MotivoPerdidaController::class, 'index'])->name('motivos-perdida.index');
        Route::post('/motivos-perdida', [MotivoPerdidaController::class, 'store'])->name('motivos-perdida.store');
        Route::put('/motivos-perdida/{id}', [MotivoPerdidaController::class, 'update'])->whereNumber('id')->name('motivos-perdida.update');
        Route::delete('/motivos-perdida/{id}', [MotivoPerdidaController::class, 'destroy'])->whereNumber('id')->name('motivos-perdida.destroy');
    });

    // Asignación manual (Admin/Coordinador y Vendedor para bolsa común) y Transferencias (Admin/Coordinador)
    Route::middleware('checkRole:Administrador,Coordinador,Vendedor')->group(function () {
        Route::post('/leads/{id}/asignar', [LeadAssignmentController::class, 'assign'])->whereNumber('id')->name('leads.assign');
    });

    Route::middleware('checkRole:Administrador,Coordinador')->group(function () {
        Route::post('/leads/{id}/transferir', [LeadAssignmentController::class, 'transfer'])->whereNumber('id')->name('leads.transfer');
    });

    // Lookups API endpoints para uso interno
    Route::get('/lookups/origenes', [LookupController::class, 'origenes']);
    Route::get('/lookups/etapas', [LookupController::class, 'etapas']);
    Route::get('/lookups/motivos-perdida', [LookupController::class, 'motivosPerdida']);
    // Catálogo Externo (Proyecto 2) - visible para Administrador y Coordinador
    Route::middleware('checkRole:Administrador,Coordinador')->group(function () {
        Route::get('/catalogo', [CatalogController::class, 'index'])->name('catalogo.index');
        Route::get('/reportes', [ReportController::class, 'index'])->name('reportes.index');
    });

    // Mantiene disponible el enlace anterior mientras se migra al nuevo path.
    Route::redirect('/catalogo-externo', '/catalogo')->name('catalogo.legacy');
    //Lead Interests (Intereses de Prospectos) - Acceso según rol
    Route::middleware('checkRole:Administrador,Coordinador,Vendedor')->group(function () {
    Route::get('/leads/{id}/intereses', [LeadInterestController::class, 'index'])->name('leads.intereses.index');
    Route::post('/leads/{id}/intereses', [LeadInterestController::class, 'store'])->name('leads.intereses.store');
    Route::delete('/leads/{id}/intereses/{interesId}', [LeadInterestController::class, 'destroy'])->name('leads.intereses.destroy');
    });
    // Control de versiones de coordinadores (Administrador)
    Route::middleware('checkRole:Administrador')->group(function () {
        Route::get('/coordinadores/versiones', [CoordinatorVersionController::class, 'assignmentIndex'])->name('coordinadores.versiones.assignment');
        Route::get('/coordinadores/{id}/versiones', [CoordinatorVersionController::class, 'index'])->name('coordinadores.versiones.index');
        Route::post('/coordinadores/{id}/versiones', [CoordinatorVersionController::class, 'store'])->name('coordinadores.versiones.store');
        Route::delete('/coordinadores/{id}/versiones/{version}', [CoordinatorVersionController::class, 'destroy'])->name('coordinadores.versiones.destroy');
        Route::put('/coordinadores/{id}/versiones', [CoordinatorVersionController::class, 'update'])->name('coordinadores.versiones.update');

        // Módulo Descuentos (Administrador)
        Route::get('/descuentos', [DescuentoController::class, 'index'])->name('descuentos.index');
        Route::post('/descuentos', [DescuentoController::class, 'store'])->name('descuentos.store');
        Route::put('/descuentos/{id}', [DescuentoController::class, 'update'])->whereNumber('id')->name('descuentos.update');
        Route::patch('/descuentos/{id}/toggle', [DescuentoController::class, 'toggle'])->whereNumber('id')->name('descuentos.toggle');

        // Acciones de Aprobación/Rechazo de Pagos (Solo Administrador)
        Route::post('/pagos/{id}/aprobar', [PaymentController::class, 'approve'])->whereNumber('id')->name('pagos.approve');
        Route::post('/pagos/{id}/rechazar', [PaymentController::class, 'reject'])->whereNumber('id')->name('pagos.reject');
        Route::post('/pagos/envios/{id}/reintentar', [PaymentController::class, 'retryEnrollment'])->whereNumber('id')->name('pagos.envios.reintentar');
    });

    // Revisión y Seguimiento de Pagos (Administrador y Vendedor)
    Route::middleware('checkRole:Administrador,Vendedor')->group(function () {
        Route::get('/pagos/revision', [PaymentController::class, 'reviewQueue'])->name('pagos.review');
    });

    // Módulo Bitácora, Recordatorios y Pagos (Auth general o por rol)
    Route::middleware('checkRole:Administrador,Coordinador,Vendedor')->group(function () {
        // Bitácora y Notas
        Route::get('/leads/{id}/bitacora', [BitacoraController::class, 'timeline'])->whereNumber('id')->name('leads.bitacora');
        Route::post('/leads/{id}/notas', [BitacoraController::class, 'addNote'])->whereNumber('id')->name('leads.notas.store');

        // Recordatorios
        Route::get('/recordatorios', [RecordatorioController::class, 'index'])->name('recordatorios.index');
        Route::post('/leads/{id}/recordatorios', [RecordatorioController::class, 'store'])->whereNumber('id')->name('leads.recordatorios.store');
        Route::patch('/recordatorios/{id}/completar', [RecordatorioController::class, 'completar'])->whereNumber('id')->name('recordatorios.completar');

        // Subir Comprobante de Pago y Descarga Autenticada
        Route::post('/leads/{id}/comprobantes', [PaymentController::class, 'store'])->whereNumber('id')->name('leads.comprobantes.store');
        Route::get('/pagos/{id}/archivo', [PaymentController::class, 'archivo'])->whereNumber('id')->name('pagos.archivo');

        // Enviar instrucciones de pago al prospecto (WhatsApp / Correo)
        Route::post('/leads/{id}/enviar-instrucciones-pago', [LeadEstadoController::class, 'enviarInstruccionesPago'])->whereNumber('id')->name('leads.enviar-instrucciones');
    });
});

// Fallback seguro de acceso a storage publico no sensible (prohibe comprobantes y path traversal)
Route::get('/storage/{path}', function (string $path) {
    $cleanPath = ltrim(str_replace('\\', '/', $path), '/');

    if (
        $cleanPath === ''
        || str_contains($cleanPath, '..')
        || str_starts_with(strtolower($cleanPath), 'comprobantes/')
        || str_contains(strtolower($cleanPath), 'comprobantes')
    ) {
        abort(403, 'Acceso restringido. Los comprobantes requieren sesion autenticada.');
    }

    foreach ([storage_path('app/public'), public_path('storage')] as $baseDir) {
        $realBase = realpath($baseDir);
        if ($realBase === false) {
            continue;
        }

        $candidate = realpath($realBase . DIRECTORY_SEPARATOR . $cleanPath);
        if (
            $candidate !== false
            && str_starts_with($candidate, $realBase . DIRECTORY_SEPARATOR)
            && is_file($candidate)
        ) {
            return response()->file($candidate, [
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }
    }

    abort(404);
})->where('path', '.*')->name('storage.fallback');

// Telemetría cliente: captura errores del navegador (imágenes 404, fallos de rutas o peticiones) y los inyecta en laravel.log
Route::post('/api/telemetria/cliente', function (\Illuminate\Http\Request $request) {
    $sanitizar = static function ($valor, int $maxLen = 250): string {
        $limpio = preg_replace('/[\r\n\t\x00-\x1F\x7F]+/u', ' ', (string) $valor);
        return mb_substr(trim((string) $limpio), 0, $maxLen);
    };

    $tipo = $sanitizar($request->input('tipo', 'ERROR_CLIENTE'), 60);
    $url = $sanitizar($request->input('url', 'N/A'), 250);
    $mensaje = $sanitizar($request->input('mensaje', 'Error en navegador'), 300);
    $vista = $sanitizar($request->input('vista', 'N/A'), 120);

    if ($tipo === 'IMAGEN_NO_CARGADA_404') {
        \Illuminate\Support\Facades\Log::error("[IMAGEN_NO_CARGADA_404] Recurso multimedia no encontrado en el servidor: {$url} | En vista: {$vista}");
    } elseif ($tipo === 'PETICION_FETCH_FALLIDA_404') {
        \Illuminate\Support\Facades\Log::error("[PETICION_FALLIDA_404] Peticion fallida desde navegador: {$url} | En vista: {$vista} | Detalle: {$mensaje}");
    } else {
        \Illuminate\Support\Facades\Log::warning("[TELEMETRIA_NAVEGADOR_{$tipo}] {$mensaje} | URL: {$url} | En vista: {$vista}");
    }

    return response()->json(['ok' => true]);
})->middleware('throttle:telemetria');
