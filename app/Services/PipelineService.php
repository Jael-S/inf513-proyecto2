<?php

namespace App\Services;

use App\Models\CoordinadorVersion;
use App\Models\EtapaPipeline;
use App\Models\Lead;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PipelineService
{
    /**
     * Obtiene las 6 etapas del pipeline con sus respectivos prospectos asociados.
     */
    public function obtenerTablero(Usuario $user, array $filtros = []): array
    {
        $etapas = EtapaPipeline::orderBy('orden')->get();

        $leadsQuery = Lead::with([
            'origen',
            'vendedor',
            'profesion',
            'descuento',
            'intereses',
            'motivoPerdida',
            'comprobantes',
        ]);

        // Alcance por rol
        if ($user->isVendedor()) {
            $leadsQuery->where('id_vendedor', $user->id_usuario);
        } elseif ($user->isCoordinador()) {
            $versionIds = CoordinadorVersion::where('id_usuario', $user->id_usuario)
                ->pluck('id_version_externo');

            $leadsQuery->whereHas('intereses', function ($q) use ($versionIds) {
                $q->where('tipo', 'PROGRAMA')->whereIn('id_version_externo', $versionIds);
            });
        }

        // Filtro opcional por vendedor (para Admin y Coordinador)
        if (!empty($filtros['id_vendedor']) && ($user->isAdmin() || $user->isCoordinador())) {
            $leadsQuery->where('id_vendedor', $filtros['id_vendedor']);
        }

        // Filtro por búsqueda de texto
        if (!empty($filtros['search'])) {
            $search = '%' . trim($filtros['search']) . '%';
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $leadsQuery->where(function ($q) use ($search, $like) {
                $q->where('nombre', $like, $search)
                  ->orWhere('telefono', $like, $search)
                  ->orWhere('correo', $like, $search);
            });
        }

        // Filtro por programa o módulo de interés
        LeadService::aplicarFiltroPrograma($leadsQuery, $filtros['programa_interes'] ?? null);

        $allLeads = $leadsQuery->latest('updated_at')->get();

        // Agrupar prospectos por id_etapa (etapas terminales limitadas a los 20 más recientes)
        $columnas = $etapas->map(function ($etapa) use ($allLeads) {
            $leadsEtapa = $allLeads->where('id_etapa', $etapa->id_etapa);
            $totalEtapa = $leadsEtapa->count();
            $leadsVisibles = in_array((int) $etapa->id_etapa, [5, 6], true)
                ? $leadsEtapa->take(20)
                : $leadsEtapa;

            return [
                'id_etapa' => $etapa->id_etapa,
                'nombre' => $etapa->nombre,
                'orden' => $etapa->orden,
                'leads' => $leadsVisibles->values(),
                'total_etapa' => $totalEtapa,
                'limitado' => $totalEtapa > $leadsVisibles->count(),
            ];
        });

        return [
            'columnas' => $columnas,
            'total_leads' => $allLeads->count(),
        ];
    }

    /**
     * Realiza la transición de etapa de un prospecto validando reglas de negocio.
     * 
     * @throws ValidationException Si faltan datos obligatorios para Perdido o Convertido
     */
    public function cambiarEtapa(Lead $lead, int $nuevaEtapaId, array $datos, Usuario $usuario): Lead
    {
        return DB::transaction(function () use ($lead, $nuevaEtapaId, $datos, $usuario) {
            $etapaAnterior = $lead->etapa;
            $etapaNueva = EtapaPipeline::findOrFail($nuevaEtapaId);

            // Regla: No permitir revertir un alumno Convertido sin privilegios de Administrador
            if ($lead->id_etapa === 5 && $nuevaEtapaId !== 5 && !$usuario->isAdmin()) {
                throw ValidationException::withMessages([
                    'id_etapa' => 'No es posible revertir la etapa de un alumno ya matriculado y Convertido. Solo el Administrador puede gestionar esta excepción.',
                ]);
            }

            // Regla de Negocio: No permitir etapa "En Contacto" o superior sin vendedor asignado
            if ($nuevaEtapaId >= 2 && $nuevaEtapaId !== 6 && empty($lead->id_vendedor)) {
                throw ValidationException::withMessages([
                    'id_vendedor' => "No es posible mover el prospecto a la etapa '{$etapaNueva->nombre}' sin tener un vendedor asignado. Asigne un asesor comercial previamente.",
                ]);
            }

            // Regla RF3.3: Marcar como Perdido requiere motivo obligatorio
            if ($nuevaEtapaId === 6) {
                if (empty($datos['id_motivo_perdida'])) {
                    throw ValidationException::withMessages([
                        'id_motivo_perdida' => 'Debe seleccionar obligatoriamente un motivo para marcar el prospecto como Perdido.',
                    ]);
                }

                $lead->id_motivo_perdida = $datos['id_motivo_perdida'];
                $lead->comentario_perdida = $datos['comentario_perdida'] ?? null;
            } else {
                // Si sale de Perdido a otra etapa, limpiamos los datos de descarte
                if ($lead->id_etapa === 6) {
                    $lead->id_motivo_perdida = null;
                    $lead->comentario_perdida = null;
                }
            }

            // Regla RF3.4: Marcar como Convertido requiere datos completos de alumno
            if ($nuevaEtapaId === 5) {
                // Si vienen datos adicionales en la petición, los sincronizamos
                if (!empty($datos['ci'])) $lead->ci = $datos['ci'];
                if (!empty($datos['nombre_completo'])) $lead->nombre_completo = $datos['nombre_completo'];
                if (!empty($datos['fecha_nacimiento'])) $lead->fecha_nacimiento = $datos['fecha_nacimiento'];
                if (!empty($datos['ciudad'])) $lead->ciudad = $datos['ciudad'];

                // Si nombre_completo está vacío, usamos el nombre del prospecto
                if (empty($lead->nombre_completo)) {
                    $lead->nombre_completo = $lead->nombre;
                }

                // Validación estricta
                $faltantes = [];
                if (empty($lead->ci)) $faltantes[] = 'Cédula de Identidad (CI)';
                if (empty($lead->fecha_nacimiento)) $faltantes[] = 'Fecha de Nacimiento';
                if (empty($lead->ciudad)) $faltantes[] = 'Ciudad de Residencia';

                if (!empty($faltantes)) {
                    throw ValidationException::withMessages([
                        'conversion' => 'No es posible convertir el prospecto a alumno. Faltan los siguientes campos obligatorios: ' . implode(', ', $faltantes) . '.',
                    ]);
                }
            }

            $lead->id_etapa = $nuevaEtapaId;
            $lead->save();

            // Disparar bitácora automática de auditoría
            BitacoraService::registrar(
                $lead->id_lead,
                'CAMBIO_ESTADO',
                "Prospecto movido de la etapa '{$etapaAnterior->nombre}' a '{$etapaNueva->nombre}'",
                $usuario->id_usuario,
                $etapaAnterior->id_etapa,
                $etapaNueva->id_etapa
            );

            return $lead->load(['origen', 'etapa', 'vendedor', 'profesion', 'descuento', 'motivoPerdida']);
        });
    }

    /**
     * Reactiva un prospecto desde la etapa Perdido hacia una etapa activa.
     * Solo permitido para el rol Administrador.
     *
     * @throws AuthorizationException Si el usuario no es Administrador
     * @throws ValidationException Si el prospecto no está Perdido o la etapa destino es inválida
     */
    public function reactivarPerdido(Lead $lead, Usuario $usuario, int $etapaDestino = 2, ?string $nota = null): Lead
    {
        if (!$usuario->isAdmin()) {
            throw new AuthorizationException('Solo el Administrador puede reactivar un prospecto perdido.');
        }

        if ((int) $lead->id_etapa !== 6) {
            throw ValidationException::withMessages([
                'id_etapa' => 'Solo es posible reactivar prospectos que se encuentren en la etapa Perdido.',
            ]);
        }

        if (!in_array($etapaDestino, [1, 2, 3], true)) {
            throw ValidationException::withMessages([
                'id_etapa' => 'La etapa destino para reactivación debe ser Nuevo (1), En Contacto (2) o Seguimiento (3).',
            ]);
        }

        if (empty($lead->id_vendedor) && $etapaDestino !== 1) {
            throw ValidationException::withMessages([
                'id_etapa' => 'Un prospecto sin vendedor asignado solo puede reactivarse a la etapa Nuevo (1).',
            ]);
        }

        return DB::transaction(function () use ($lead, $usuario, $etapaDestino, $nota) {
            $etapaAnterior = $lead->etapa ?? EtapaPipeline::find($lead->id_etapa);
            $etapaNueva = EtapaPipeline::findOrFail($etapaDestino);

            $lead->id_motivo_perdida = null;
            $lead->comentario_perdida = null;
            $lead->id_etapa = $etapaDestino;
            $lead->save();

            $descripcion = "Prospecto reactivado desde la etapa '{$etapaAnterior?->nombre}' a '{$etapaNueva->nombre}'";
            if (!empty($nota)) {
                $descripcion .= '. Nota: ' . trim($nota);
            }

            BitacoraService::registrar(
                $lead->id_lead,
                'CAMBIO_ESTADO',
                $descripcion,
                $usuario->id_usuario,
                $etapaAnterior?->id_etapa ?? 6,
                $etapaNueva->id_etapa
            );

            return $lead->load(['origen', 'etapa', 'vendedor', 'profesion', 'descuento', 'motivoPerdida']);
        });
    }
}
