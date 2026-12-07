<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(\App\Http\Middleware\SecurityHeadersMiddleware::class);

        $middleware->web(append: [
            \App\Http\Middleware\TelemetriaAccionesMiddleware::class,
            \App\Http\Middleware\ContadorVisitas::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'checkRole' => \App\Http\Middleware\CheckRole::class,
            'webhook.token' => \App\Http\Middleware\VerifyWebhookToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Manejo resiliente de caídas y timeouts de Base de Datos para defensas
        $dbHandler = function (\Throwable $e, Request $request) {
            $errLower = strtolower($e->getMessage());
            $isTimeout = str_contains($errLower, 'timeout')
                || str_contains($errLower, 'timed out')
                || str_contains($errLower, '08006')
                || str_contains($errLower, 'connection refused')
                || str_contains($errLower, 'could not connect')
                || str_contains($errLower, 'terminating connection')
                || str_contains($errLower, 'canceling statement');

            // Log crítico detallado para diagnóstico inmediato
            \Illuminate\Support\Facades\Log::error("[DATABASE_ERROR_MONITOR] " . ($isTimeout ? "[TIMEOUT_DETECTADO] " : "") . $e->getMessage(), [
                'is_timeout' => $isTimeout,
                'code' => $e->getCode(),
                'ip' => $request->ip(),
                'url' => $request->fullUrl(),
                'method' => $request->method(),
                'timestamp' => now()->toIso8601String(),
            ]);

            $code = (string) $e->getCode();
            $msg = 'Fallo en la operación con la base de datos PostgreSQL.';

            if ($isTimeout) {
                $msg = 'Base de datos ocupada o tiempo de espera agotado (Time Out). Por favor recargue la página en unos momentos.';
            } elseif ($code === '23505') {
                $msg = 'Conflicto de registro duplicado o clave única en la base de datos.';
            } elseif ($code === '23503') {
                $msg = 'No es posible realizar la acción por restricción de integridad referencial (registros vinculados).';
            }

            if ($request->is('api/*') || $request->wantsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $msg,
                    'detail' => config('app.debug') ? $e->getMessage() : null,
                ], 500);
            }

            return back()->with('error', $msg . (config('app.debug') ? ' [Detalle: ' . $e->getMessage() . ']' : ''));
        };

        $exceptions->render(function (\Illuminate\Database\QueryException $e, Request $request) use ($dbHandler) {
            return $dbHandler($e, $request);
        });

        $exceptions->render(function (\PDOException $e, Request $request) use ($dbHandler) {
            return $dbHandler($e, $request);
        });

        // Manejo controlado de registro no encontrado (evitar pantalla 404/500 genérica)
        $exceptions->render(function (\Illuminate\Database\Eloquent\ModelNotFoundException $e, Request $request) {
            \Illuminate\Support\Facades\Log::warning("[REGISTRO_NO_ENCONTRADO_404] " . $request->method() . " " . $request->fullUrl() . " - El registro solicitado no existe en base de datos.");
            if ($request->is('api/*') || $request->wantsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'El registro solicitado no fue encontrado o fue eliminado.',
                ], 404);
            }

            return back()->with('error', 'El registro solicitado no existe o ya no está disponible.');
        });

        // Captura de rutas o endpoints no encontrados (404 por desconfiguración de .htaccess o URL errónea)
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, Request $request) {
            \Illuminate\Support\Facades\Log::warning("[RUTA_NO_ENCONTRADA_404] " . $request->method() . " " . $request->fullUrl() . " | Causa posible: enlace roto, asset inexistente o fallo de reescritura .htaccess.");
        });
    })->create();
