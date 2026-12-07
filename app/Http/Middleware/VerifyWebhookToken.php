<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyWebhookToken
{
    /**
     * Valida el token Bearer compartido para webhooks entrantes desde el Sistema Academico (Grupo 06).
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!config('services.crm_webhook.require_token', false)) {
            return $next($request);
        }

        $expectedToken = (string) config('services.crm_webhook.token', '');

        if ($expectedToken === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Token de integracion (CRM_WEBHOOK_TOKEN) no configurado en el servidor.',
            ], 503);
        }

        $providedToken = (string) ($request->bearerToken() ?: $request->header('X-CRM-Webhook-Token', ''));

        if ($providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
            return response()->json([
                'ok' => false,
                'message' => 'No autorizado. Token invalido o ausente.',
            ], 401);
        }

        return $next($request);
    }
}
