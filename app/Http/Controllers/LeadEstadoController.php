<?php

namespace App\Http\Controllers;

use App\Mail\InstruccionesPagoMail;
use App\Models\Lead;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class LeadEstadoController extends Controller
{
    /**
     * Pagina publica de estado de postulacion (acceso por token, sin login).
     */
    public function show(string $token)
    {
        $lead = Lead::where('token_seguimiento', $token)
            ->with(['intereses', 'vendedor'])
            ->firstOrFail();

        return view('estado-lead', compact('lead'));
    }

    /**
     * Enviar instrucciones de pago al lead por correo (desde Kanban, etapa 4).
     * JSON response para consumo desde el modal React.
     */
    public function enviarInstruccionesPago(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $lead = Lead::with(['intereses', 'vendedor'])->findOrFail($id);
        Gate::authorize('sendPaymentInstructions', $lead);

        $request->validate([
            'monto'    => ['required', 'numeric', 'min:1'],
            'programa' => ['required', 'string', 'max:200'],
            'metodo'   => ['required', 'string', 'in:correo,whatsapp,ambos'],
        ]);

        $monto    = (float) $request->input('monto');
        $programa = $request->input('programa');
        $metodo   = $request->input('metodo');

        $datosBancarios = [
            'Banco'          => 'Banco Union S.A.',
            'Titular'        => 'UNEXO FICCT - UAGRM',
            'Nro. de Cuenta' => '1-6102898-0-6',
            'Tipo de Cuenta' => 'Caja de Ahorros en Bolivianos',
        ];

        $urlSeguimiento = $lead->token_seguimiento
            ? url('/estado/' . $lead->token_seguimiento)
            : url('/');

        $correoEnviado  = false;
        $whatsappUrl    = null;
        $errCorreo      = null;

        // Envio por correo
        if (in_array($metodo, ['correo', 'ambos']) && $lead->correo) {
            try {
                Mail::to($lead->correo)->send(new InstruccionesPagoMail($lead, $programa, $monto, $datosBancarios, $urlSeguimiento));
                $correoEnviado = true;
                Log::info("[INSTRUCCIONES_PAGO] Correo enviado exitosamente a {$lead->correo} para prospecto #{$lead->id_lead} ({$lead->nombre}). Monto: Bs. {$monto}");
            } catch (\Throwable $e) {
                $errCorreo = $e->getMessage();
                Log::error("[INSTRUCCIONES_PAGO_ERROR] Fallo envio de correo a {$lead->correo} para prospecto #{$lead->id_lead}: " . $e->getMessage());
            }
        }

        // Generar link de WhatsApp
        if (in_array($metodo, ['whatsapp', 'ambos'])) {
            $lineas = [
                "Hola {$lead->nombre}, te informamos que tu postulacion a *{$programa}* paso a la etapa de Promesa de Pago.",
                "",
                "*Monto a depositar:* Bs. " . number_format($monto, 2),
                "",
                "*Datos para transferencia:*",
                "Banco: Banco Union S.A.",
                "Titular: UNEXO FICCT - UAGRM",
                "Nro. Cuenta: 1-6102898-0-6",
                "Tipo: Caja de Ahorros en Bs.",
                "",
                "Una vez realizado el deposito, envia el comprobante a tu asesor.",
                "",
                "Consulta el estado de tu postulacion: {$urlSeguimiento}",
            ];

            $mensaje     = implode("\n", $lineas);
            $telefono    = preg_replace('/\D/', '', $lead->telefono ?? '');
            $whatsappUrl = 'https://wa.me/' . ($telefono ? '591' . ltrim($telefono, '591') : '') . '?text=' . rawurlencode($mensaje);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'ok'              => true,
                'correo_enviado'  => $correoEnviado,
                'err_correo'      => $errCorreo,
                'whatsapp_url'    => $whatsappUrl,
                'datos_bancarios' => $datosBancarios,
            ]);
        }

        return redirect()->back()->with('success', 'Instrucciones de pago enviadas correctamente.');
    }
}
