<?php

namespace App\Services;

use App\Models\EnvioMatricula;
use App\Models\Lead;
use App\Models\LeadInteres;
use App\Models\OrigenLead;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExternalEnrollmentService
{
    public function __construct(
        protected CatalogService $catalogService
    ) {}

    /**
     * Procesa e integra una matricula enviada desde el sistema academico de Grupo 06.
     */
    public function sincronizarMatricula(array $datos): array
    {
        return DB::transaction(function () use ($datos): array {
            $matriculaId = trim((string) $datos['matricula_id']);
            $estadoExterno = strtolower(trim((string) $datos['estado']));
            $esActiva = in_array($estadoExterno, ['activa', 'reservada', 'finalizada'], true);
            $tipoApi = strtolower(trim((string) $datos['tipo'])); // 'cohorte' | 'grupo'
            $tipoInteres = $tipoApi === 'cohorte' ? 'PROGRAMA' : 'MODULO';
            $idVersionExterno = $tipoInteres === 'PROGRAMA' ? (int) $datos['cohorte_id'] : null;
            $idModuloExterno = $tipoInteres === 'MODULO' ? (int) $datos['grupo_id'] : null;
            $nombreOferta = $this->resolverNombreOferta(
                $datos['nombre_oferta'] ?? null,
                $tipoInteres,
                $idVersionExterno ?? $idModuloExterno
            );

            $systemAdminId = $this->obtenerUsuarioSistemaId();

            // 1. Verificar idempotencia: si esta matricula externa ya fue recibida antes, actualizar estado
            $envioExistente = EnvioMatricula::where('origen_registro', 'GRUPO_06')
                ->where('matricula_externa_id', $matriculaId)
                ->with(['lead', 'interes'])
                ->first();

            if ($envioExistente && $envioExistente->lead) {
                $lead = $envioExistente->lead;
                $interes = $envioExistente->interes;
                $estadoAnteriorExt = $envioExistente->estado_externo;

                $this->completarDatosFaltantesLead($lead, $datos);

                $envioExistente->update([
                    'estado_externo' => $estadoExterno,
                    'payload' => $datos,
                    'respuesta_api' => json_encode(['sincronizado' => 'actualizado', 'estado' => $estadoExterno]),
                ]);

                if ($interes) {
                    $interes->update([
                        'estado' => $esActiva ? 'MATRICULADO' : 'DESCARTADO',
                        'nombre_snapshot' => $nombreOferta ?: $interes->nombre_snapshot,
                    ]);
                }

                if ($esActiva && (int) $lead->id_etapa !== 5) {
                    $etapaAnterior = $lead->id_etapa;
                    $lead->update(['id_etapa' => 5]);
                    BitacoraService::registrar(
                        $lead->id_lead,
                        'CAMBIO_ESTADO',
                        "Actualizacion desde Grupo 06 (matricula #{$matriculaId}): estado '{$estadoExterno}'. Lead movido a Convertido.",
                        $systemAdminId,
                        $etapaAnterior,
                        5
                    );
                } elseif ($estadoAnteriorExt !== $estadoExterno) {
                    BitacoraService::registrar(
                        $lead->id_lead,
                        'PAGO',
                        "Actualizacion desde Grupo 06 (matricula #{$matriculaId}): estado cambiado de '{$estadoAnteriorExt}' a '{$estadoExterno}' para '{$nombreOferta}'.",
                        $systemAdminId
                    );
                }

                return [
                    'accion' => 'actualizado',
                    'status_code' => 200,
                    'lead' => $lead->fresh(),
                    'interes' => $interes?->fresh(),
                    'envio' => $envioExistente->fresh(),
                ];
            }

            // 2. Si viene crm_lead_id de una matricula originada en el CRM, evitar duplicados
            if (!empty($datos['crm_lead_id'])) {
                $leadDesdeCrm = $this->buscarPorCrmLeadId((string) $datos['crm_lead_id']);
                if ($leadDesdeCrm) {
                    if (!$esActiva) {
                        BitacoraService::registrar(
                            $leadDesdeCrm->id_lead,
                            'PAGO',
                            "Notificacion de Grupo 06 sobre matricula #{$matriculaId} ({$datos['crm_lead_id']}): nuevo estado '{$estadoExterno}'.",
                            $systemAdminId
                        );
                    }

                    return [
                        'accion' => 'ya_sincronizado',
                        'status_code' => 200,
                        'lead' => $leadDesdeCrm,
                        'interes' => null,
                        'envio' => null,
                    ];
                }
            }

            // 3. Buscar Lead existente por CI, correo o telefono
            $lead = $this->buscarLeadExistente($datos);
            $fueCreado = false;

            if ($lead) {
                $this->completarDatosFaltantesLead($lead, $datos);

                if ($esActiva && (int) $lead->id_etapa !== 5) {
                    $etapaAnterior = $lead->id_etapa;
                    $lead->update([
                        'id_etapa' => 5,
                        'id_motivo_perdida' => null,
                        'comentario_perdida' => null,
                    ]);

                    BitacoraService::registrar(
                        $lead->id_lead,
                        'CAMBIO_ESTADO',
                        "Lead conciliado y convertido a Alumno por matricula directa en Grupo 06 (#{$matriculaId}) para '{$nombreOferta}'.",
                        $systemAdminId,
                        $etapaAnterior,
                        5
                    );
                }
            } else {
                $fueCreado = true;
                $origenExterno = $this->obtenerOrigenGrupo06();
                $nombreCompleto = trim(((string) ($datos['name'] ?? '')) . ' ' . ((string) ($datos['apellidos'] ?? '')));
                $nombreCompleto = $nombreCompleto !== '' ? $nombreCompleto : 'Estudiante Grupo 06';
                $documentoLimpio = $this->limpiarDocumento((string) ($datos['documento'] ?? ''));

                $lead = Lead::create([
                    'nombre' => mb_substr($nombreCompleto, 0, 120),
                    'nombre_completo' => mb_substr($nombreCompleto, 0, 150),
                    'ci' => $documentoLimpio !== '' ? mb_substr($documentoLimpio, 0, 20) : null,
                    'telefono' => mb_substr(trim((string) ($datos['telefono'] ?? '')) ?: 'Sin telefono', 0, 20),
                    'correo' => !empty($datos['email']) ? mb_substr(trim((string) $datos['email']), 0, 120) : null,
                    'ciudad' => !empty($datos['ciudad']) ? mb_substr(trim((string) $datos['ciudad']), 0, 60) : null,
                    'fecha_nacimiento' => $datos['fecha_nacimiento'] ?? null,
                    'token_seguimiento' => Str::random(48),
                    'id_origen' => $origenExterno->id_origen,
                    'id_etapa' => $esActiva ? 5 : 1,
                    'id_vendedor' => null,
                    'created_by' => $systemAdminId,
                ]);
            }

            // 4. Crear o actualizar LeadInteres respetando constraint chk_tipo_interes
            $interesQuery = LeadInteres::where('id_lead', $lead->id_lead)
                ->where('tipo', $tipoInteres);

            if ($tipoInteres === 'PROGRAMA') {
                $interesQuery->where('id_version_externo', $idVersionExterno);
            } else {
                $interesQuery->where('id_modulo_externo', $idModuloExterno);
            }

            $interes = $interesQuery->first();

            if ($interes) {
                $interes->update([
                    'estado' => $esActiva ? 'MATRICULADO' : 'DESCARTADO',
                    'nombre_snapshot' => mb_substr($nombreOferta, 0, 150),
                ]);
            } else {
                $interes = LeadInteres::create([
                    'id_lead' => $lead->id_lead,
                    'tipo' => $tipoInteres,
                    'id_version_externo' => $idVersionExterno,
                    'id_modulo_externo' => $idModuloExterno,
                    'nombre_snapshot' => mb_substr($nombreOferta, 0, 150),
                    'estado' => $esActiva ? 'MATRICULADO' : 'DESCARTADO',
                    'monto_pactado' => null,
                ]);
            }

            // 5. Registrar envio en envios_matricula para trazabilidad de origen e idempotencia
            $envio = EnvioMatricula::create([
                'id_lead' => $lead->id_lead,
                'id_interes' => $interes->id_interes,
                'id_comprobante' => null,
                'origen_registro' => 'GRUPO_06',
                'matricula_externa_id' => $matriculaId,
                'estado_externo' => $estadoExterno,
                'payload' => $datos,
                'estado' => 'ENVIADO',
                'respuesta_api' => json_encode(['origen' => 'GRUPO_06', 'estado' => $estadoExterno]),
                'intentos' => 1,
                'fecha_envio' => $datos['fecha_matricula'] ?? now(),
            ]);

            BitacoraService::registrar(
                $lead->id_lead,
                'PAGO',
                $fueCreado
                    ? "Alumno registrado automaticamente por matricula externa en Grupo 06 (#{$matriculaId}, estado: {$estadoExterno}) para '{$nombreOferta}'."
                    : "Matricula externa sincronizada desde Grupo 06 (#{$matriculaId}, estado: {$estadoExterno}) para '{$nombreOferta}'.",
                $systemAdminId,
                null,
                $lead->id_etapa
            );

            return [
                'accion' => $fueCreado ? 'creado' : 'vinculado',
                'status_code' => $fueCreado ? 201 : 200,
                'lead' => $lead->fresh(),
                'interes' => $interes->fresh(),
                'envio' => $envio->fresh(),
            ];
        });
    }

    protected function buscarPorCrmLeadId(string $crmLeadId): ?Lead
    {
        if (preg_match('/^LEAD-(\d+)(?:-(\d+))?$/i', trim($crmLeadId), $m)) {
            return Lead::find((int) $m[1]);
        }

        return null;
    }

    protected function buscarLeadExistente(array $datos): ?Lead
    {
        $documentoRaw = trim((string) ($datos['documento'] ?? ''));
        $documentoSoloDigitos = $this->limpiarDocumento($documentoRaw);
        $email = trim((string) ($datos['email'] ?? ''));
        $telefonoClean = preg_replace('/\D/', '', (string) ($datos['telefono'] ?? ''));

        if ($documentoRaw !== '' || $documentoSoloDigitos !== '') {
            $lead = Lead::where(function ($q) use ($documentoRaw, $documentoSoloDigitos) {
                if ($documentoRaw !== '') {
                    $q->where('ci', $documentoRaw);
                }
                if ($documentoSoloDigitos !== '' && $documentoSoloDigitos !== $documentoRaw) {
                    $q->orWhere('ci', $documentoSoloDigitos);
                }
            })->first();

            if ($lead) {
                return $lead;
            }
        }

        if ($email !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $lead = Lead::where('correo', $like, $email)->first();
            if ($lead) {
                return $lead;
            }
        }

        if ($telefonoClean !== '' && strlen($telefonoClean) >= 7) {
            $lead = DB::getDriverName() === 'pgsql'
                ? Lead::whereRaw("REGEXP_REPLACE(telefono, '[^0-9]', '', 'g') = ?", [$telefonoClean])->first()
                : Lead::where('telefono', trim((string) $datos['telefono']))->first();

            if ($lead) {
                return $lead;
            }
        }

        return null;
    }

    protected function completarDatosFaltantesLead(Lead $lead, array $datos): void
    {
        $updates = [];

        $doc = $this->limpiarDocumento((string) ($datos['documento'] ?? ''));
        if (empty($lead->ci) && $doc !== '') {
            $updates['ci'] = mb_substr($doc, 0, 20);
        }

        $nombreCompleto = trim(((string) ($datos['name'] ?? '')) . ' ' . ((string) ($datos['apellidos'] ?? '')));
        if (empty($lead->nombre_completo) && $nombreCompleto !== '') {
            $updates['nombre_completo'] = mb_substr($nombreCompleto, 0, 150);
        }

        if (empty($lead->correo) && !empty($datos['email'])) {
            $updates['correo'] = mb_substr(trim((string) $datos['email']), 0, 120);
        }

        if ((empty($lead->telefono) || $lead->telefono === 'Sin telefono') && !empty($datos['telefono'])) {
            $updates['telefono'] = mb_substr(trim((string) $datos['telefono']), 0, 20);
        }

        if (empty($lead->ciudad) && !empty($datos['ciudad'])) {
            $updates['ciudad'] = mb_substr(trim((string) $datos['ciudad']), 0, 60);
        }

        if (empty($lead->fecha_nacimiento) && !empty($datos['fecha_nacimiento'])) {
            $updates['fecha_nacimiento'] = $datos['fecha_nacimiento'];
        }

        if (empty($lead->token_seguimiento)) {
            $updates['token_seguimiento'] = Str::random(48);
        }

        if (!empty($updates)) {
            $lead->update($updates);
        }
    }

    protected function resolverNombreOferta(?string $nombreOferta, string $tipoInteres, ?int $idExterno): string
    {
        $limpio = trim((string) $nombreOferta);
        if ($limpio !== '') {
            return $limpio;
        }

        if ($idExterno) {
            try {
                $catalogo = $this->catalogService->getCatalogCompleto();
                if ($tipoInteres === 'PROGRAMA') {
                    foreach ($catalogo['programas'] ?? [] as $programa) {
                        foreach ($programa['versiones'] ?? [] as $version) {
                            if ((int) ($version['id'] ?? 0) === $idExterno) {
                                return trim(($programa['nombre'] ?? 'Programa') . ' - ' . ($version['nombre'] ?? "Cohorte {$idExterno}"));
                            }
                        }
                    }
                } else {
                    foreach ($catalogo['modulos_sueltos'] ?? [] as $modulo) {
                        if ((int) ($modulo['id'] ?? 0) === $idExterno) {
                            return $modulo['nombre'] ?? "Grupo {$idExterno}";
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Continuar con fallback legible
            }

            return $tipoInteres === 'PROGRAMA' ? "Cohorte #{$idExterno} (Grupo 06)" : "Grupo #{$idExterno} (Grupo 06)";
        }

        return 'Programa Academico (Grupo 06)';
    }

    protected function limpiarDocumento(string $documento): string
    {
        $soloDigitos = preg_replace('/[^0-9]/', '', $documento);
        return $soloDigitos !== '' ? $soloDigitos : trim($documento);
    }

    protected function obtenerOrigenGrupo06(): OrigenLead
    {
        $existente = OrigenLead::where('nombre', 'Sistema Academico Grupo 06')
            ->orWhere('nombre', 'Grupo 06')
            ->first();

        if ($existente) {
            return $existente;
        }

        return OrigenLead::create(['nombre' => 'Sistema Academico Grupo 06']);
    }

    protected function obtenerUsuarioSistemaId(): int
    {
        $admin = Usuario::whereHas('rol', fn ($q) => $q->where('nombre', 'Administrador'))
            ->orderBy('id_usuario')
            ->first();

        return $admin?->id_usuario ?? 1;
    }
}
