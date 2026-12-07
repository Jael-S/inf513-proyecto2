<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ExternalEnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ExternalEnrollmentController extends Controller
{
    public function __construct(
        protected ExternalEnrollmentService $externalEnrollmentService
    ) {}

    /**
     * Recibe matriculas registradas directamente en el sistema academico de Grupo 06.
     * Endpoint: POST /api/v1/matriculas-externas
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'matricula_id' => ['required', 'max:100'],
            'estado' => ['required', 'string', 'in:activa,reservada,retirada,finalizada,anulada'],
            'documento' => ['required', 'max:30'],
            'name' => ['required', 'string', 'max:120'],
            'apellidos' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:120'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'ciudad' => ['nullable', 'string', 'max:60'],
            'fecha_nacimiento' => ['nullable', 'date'],
            'tipo' => ['required', 'string', 'in:cohorte,grupo'],
            'cohorte_id' => ['required_if:tipo,cohorte', 'nullable', 'integer', 'min:1'],
            'grupo_id' => ['required_if:tipo,grupo', 'nullable', 'integer', 'min:1'],
            'nombre_oferta' => ['nullable', 'string', 'max:150'],
            'crm_lead_id' => ['nullable', 'string', 'max:100'],
            'fecha_matricula' => ['nullable', 'date'],
        ], [
            'matricula_id.required' => 'El campo matricula_id es obligatorio.',
            'estado.in' => 'El estado debe ser: activa, reservada, retirada, finalizada o anulada.',
            'documento.required' => 'El documento (CI) es obligatorio.',
            'name.required' => 'El nombre del estudiante es obligatorio.',
            'tipo.in' => 'El tipo debe ser cohorte o grupo.',
            'cohorte_id.required_if' => 'El campo cohorte_id es obligatorio cuando tipo es cohorte.',
            'grupo_id.required_if' => 'El campo grupo_id es obligatorio cuando tipo es grupo.',
        ]);

        try {
            $resultado = $this->externalEnrollmentService->sincronizarMatricula($validated);

            return response()->json([
                'ok' => true,
                'accion' => $resultado['accion'],
                'lead' => [
                    'id_lead' => $resultado['lead']->id_lead,
                    'nombre' => $resultado['lead']->nombre_completo ?: $resultado['lead']->nombre,
                    'ci' => $resultado['lead']->ci,
                    'id_etapa' => $resultado['lead']->id_etapa,
                ],
                'id_interes' => $resultado['interes']?->id_interes,
                'id_envio' => $resultado['envio']?->id_envio,
            ], $resultado['status_code']);
        } catch (\Throwable $e) {
            Log::error('[WEBHOOK-GRUPO06] Error procesando matricula externa: ' . $e->getMessage());

            return response()->json([
                'ok' => false,
                'message' => 'Error interno al sincronizar la matricula en el CRM.',
            ], 500);
        }
    }
}
