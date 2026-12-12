<?php

namespace App\Services;

use App\Models\AsignacionLead;
use App\Models\CoordinadorVersion;
use App\Models\Lead;
use App\Models\LeadInteres;
use App\Models\Usuario;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class LeadService
{
    /**
     * Listado principal de leads con filtrado por rol y búsqueda.
     */
    public function listar(Usuario $user, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Lead::with(['origen', 'etapa', 'vendedor', 'creador', 'intereses']);

        $this->aplicarAlcancePorRol($query, $user);

        // Búsqueda por nombre, teléfono o correo
        $this->aplicarFiltroSearch($query, $filtros['search'] ?? null, ['nombre', 'telefono', 'correo']);

        // Filtro por etapa
        if (!empty($filtros['id_etapa'])) {
            $query->where('id_etapa', $filtros['id_etapa']);
        }

        // Filtro por origen
        if (!empty($filtros['id_origen'])) {
            $query->where('id_origen', $filtros['id_origen']);
        }

        // Filtro por vendedor (solo relevante si es Admin o Coordinador)
        $this->aplicarFiltroVendedor($query, $user, $filtros);

        // Filtro por programa o módulo de interés
        $this->aplicarFiltroProgramaInteres($query, $filtros['programa_interes'] ?? null);

        return $query->latest('id_lead')->paginate($perPage)->withQueryString();
    }

    /**
     * Listado de prospectos en la Bolsa Común (sin vendedor asignado).
     */
    public function listarBolsaComun(array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Lead::bolsaComun()->with(['origen', 'etapa', 'creador', 'intereses']);

        $this->aplicarFiltroSearch($query, $filtros['search'] ?? null, ['nombre', 'telefono', 'correo']);

        if (!empty($filtros['id_origen'])) {
            $query->where('id_origen', $filtros['id_origen']);
        }

        $this->aplicarFiltroProgramaInteres($query, $filtros['programa_interes'] ?? null);

        return $query->latest('id_lead')->paginate($perPage)->withQueryString();
    }

    /**
     * Obtiene las opciones de programas y módulos de interés para filtros,
     * respetando el alcance del rol, bolsa común y etapa opcional.
     */
    public function obtenerOpcionesProgramasInteres(?Usuario $user = null, bool $soloBolsa = false, ?int $idEtapa = null): array
    {
        $query = LeadInteres::query()
            ->join('leads', 'lead_interes.id_lead', '=', 'leads.id_lead');

        if ($soloBolsa) {
            $query->whereNull('leads.id_vendedor');
        } elseif ($user && $user->isVendedor()) {
            $query->where('leads.id_vendedor', $user->id_usuario);
        }

        $versionIds = null;
        if ($user && $user->isCoordinador()) {
            $versionIds = CoordinadorVersion::where('id_usuario', $user->id_usuario)
                ->pluck('id_version_externo');

            $query->where('lead_interes.tipo', 'PROGRAMA')
                ->whereIn('lead_interes.id_version_externo', $versionIds);
        }

        if (!is_null($idEtapa)) {
            $query->where('leads.id_etapa', $idEtapa);
        }

        $rows = $query
            ->selectRaw('
                lead_interes.tipo,
                lead_interes.id_version_externo,
                lead_interes.id_modulo_externo,
                MAX(lead_interes.nombre_snapshot) as nombre_snapshot,
                COUNT(DISTINCT lead_interes.id_lead) as total_leads
            ')
            ->groupBy(
                'lead_interes.tipo',
                'lead_interes.id_version_externo',
                'lead_interes.id_modulo_externo'
            )
            ->get();

        $opciones = [];

        foreach ($rows as $row) {
            $key = null;
            if ($row->tipo === 'PROGRAMA' && !is_null($row->id_version_externo)) {
                $key = "PROGRAMA:{$row->id_version_externo}";
            } elseif ($row->tipo === 'MODULO' && !is_null($row->id_modulo_externo)) {
                $key = "MODULO:{$row->id_modulo_externo}";
            } elseif (!empty($row->nombre_snapshot)) {
                $key = "NOMBRE:{$row->nombre_snapshot}";
            }

            if ($key === null) {
                continue;
            }

            $opciones[$key] = [
                'key' => $key,
                'value' => $key,
                'label' => $row->nombre_snapshot ?: $key,
                'tipo' => $row->tipo,
                'total_leads' => (int) $row->total_leads,
            ];
        }

        // Complementar opcionalmente con el catálogo externo sin fallar si no hay red
        try {
            $catalogo = app(CatalogService::class)->getCatalogCompleto();

            foreach ($catalogo['programas'] ?? [] as $programa) {
                foreach ($programa['versiones'] ?? [] as $version) {
                    if (!isset($version['id'])) {
                        continue;
                    }
                    if ($versionIds !== null && !$versionIds->contains($version['id'])) {
                        continue;
                    }

                    $key = "PROGRAMA:{$version['id']}";
                    if (!isset($opciones[$key])) {
                        $label = trim(($programa['nombre'] ?? 'Programa') . ' - ' . ($version['nombre'] ?? "Versión {$version['id']}"));
                        $opciones[$key] = [
                            'key' => $key,
                            'value' => $key,
                            'label' => $label,
                            'tipo' => 'PROGRAMA',
                            'total_leads' => 0,
                        ];
                    }
                }
            }

            if ($versionIds === null) {
                foreach ($catalogo['modulos_sueltos'] ?? [] as $modulo) {
                    if (!isset($modulo['id'])) {
                        continue;
                    }

                    $key = "MODULO:{$modulo['id']}";
                    if (!isset($opciones[$key])) {
                        $opciones[$key] = [
                            'key' => $key,
                            'value' => $key,
                            'label' => $modulo['nombre'] ?? "Módulo {$modulo['id']}",
                            'tipo' => 'MODULO',
                            'total_leads' => 0,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            // No interrumpir si falla el catálogo externo
        }

        $resultado = array_values($opciones);
        usort($resultado, fn (array $a, array $b) => strcasecmp($a['label'], $b['label']));

        return $resultado;
    }

    /**
     * Listado de prospectos Convertidos / Alumnos (etapa 5).
     */
    public function listarConvertidos(Usuario $user, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Lead::where('id_etapa', 5)
            ->with(['origen', 'etapa', 'vendedor', 'intereses', 'enviosMatricula', 'comprobantes']);

        $this->aplicarAlcancePorRol($query, $user);
        $this->aplicarFiltroSearch($query, $filtros['search'] ?? null, ['nombre', 'ci', 'correo', 'telefono']);
        if (!empty($filtros['id_origen'])) {
            $query->where('id_origen', (int) $filtros['id_origen']);
        }
        $this->aplicarFiltroProgramaInteres($query, $filtros['programa_interes'] ?? null);
        $this->aplicarFiltroVendedor($query, $user, $filtros);
        $this->aplicarFiltroFechas($query, $filtros);

        return $query->latest('updated_at')->paginate($perPage)->withQueryString();
    }

    /**
     * Listado de prospectos Perdidos (etapa 6).
     */
    public function listarPerdidos(Usuario $user, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Lead::where('id_etapa', 6)
            ->with(['origen', 'etapa', 'vendedor', 'motivoPerdida', 'intereses']);

        $this->aplicarAlcancePorRol($query, $user);
        $this->aplicarFiltroSearch($query, $filtros['search'] ?? null, ['nombre', 'telefono', 'correo']);

        if (!empty($filtros['id_motivo_perdida'])) {
            $query->where('id_motivo_perdida', (int) $filtros['id_motivo_perdida']);
        }

        $this->aplicarFiltroProgramaInteres($query, $filtros['programa_interes'] ?? null);
        $this->aplicarFiltroVendedor($query, $user, $filtros);
        $this->aplicarFiltroFechas($query, $filtros);

        return $query->latest('updated_at')->paginate($perPage)->withQueryString();
    }

    /**
     * Aplica el alcance de visibilidad de leads según el rol del usuario.
     */
    protected function aplicarAlcancePorRol(Builder $query, Usuario $user): void
    {
        if ($user->isVendedor()) {
            $query->deVendedor($user->id_usuario);
        }

        if ($user->isCoordinador()) {
            $versionIds = CoordinadorVersion::where('id_usuario', $user->id_usuario)
                ->pluck('id_version_externo');

            $query->whereHas('intereses', function ($intereses) use ($versionIds) {
                $intereses->where('tipo', 'PROGRAMA')
                    ->whereIn('id_version_externo', $versionIds);
            });
        }
    }

    /**
     * Aplica filtro de búsqueda textual sobre las columnas indicadas.
     */
    protected function aplicarFiltroSearch(Builder $query, ?string $search, array $columnas): void
    {
        if (empty($search)) {
            return;
        }

        $term = '%' . trim($search) . '%';
        $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $query->where(function ($q) use ($term, $like, $columnas) {
            foreach ($columnas as $index => $columna) {
                if ($index === 0) {
                    $q->where($columna, $like, $term);
                } else {
                    $q->orWhere($columna, $like, $term);
                }
            }
        });
    }

    /**
     * Aplica filtro por vendedor para Administrador o Coordinador.
     */
    protected function aplicarFiltroVendedor(Builder $query, Usuario $user, array $filtros): void
    {
        if (!empty($filtros['id_vendedor']) && ($user->isAdmin() || $user->isCoordinador())) {
            if ($filtros['id_vendedor'] === 'sin_asignar') {
                $query->whereNull('id_vendedor');
            } else {
                $query->where('id_vendedor', (int) $filtros['id_vendedor']);
            }
        }
    }

    /**
     * Aplica filtro de rango de fechas sobre updated_at.
     */
    protected function aplicarFiltroFechas(Builder $query, array $filtros): void
    {
        if (!empty($filtros['fecha_desde'])) {
            $query->whereDate('updated_at', '>=', $filtros['fecha_desde']);
        }

        if (!empty($filtros['fecha_hasta'])) {
            $query->whereDate('updated_at', '<=', $filtros['fecha_hasta']);
        }
    }

    /**
     * Aplica el filtro de programa o módulo de interés sobre la relación intereses.
     */
    public static function aplicarFiltroPrograma(Builder $query, ?string $programaInteres): void
    {
        if (empty($programaInteres)) {
            return;
        }

        $valor = trim($programaInteres);

        if ($valor === 'SIN_INTERES') {
            $query->whereDoesntHave('intereses');
            return;
        }

        if (str_starts_with($valor, 'PROGRAMA:')) {
            $id = (int) substr($valor, strlen('PROGRAMA:'));
            $query->whereHas('intereses', fn ($q) => $q->where('tipo', 'PROGRAMA')->where('id_version_externo', $id));
            return;
        }

        if (str_starts_with($valor, 'MODULO:')) {
            $id = (int) substr($valor, strlen('MODULO:'));
            $query->whereHas('intereses', fn ($q) => $q->where('tipo', 'MODULO')->where('id_modulo_externo', $id));
            return;
        }

        if (str_starts_with($valor, 'NOMBRE:')) {
            $texto = trim(substr($valor, strlen('NOMBRE:')));
            if ($texto !== '') {
                $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $query->whereHas('intereses', fn ($q) => $q->where('nombre_snapshot', $like, '%' . $texto . '%'));
            }
        }
    }

    /**
     * Alias interno retrocompatible.
     */
    protected function aplicarFiltroProgramaInteres(Builder $query, ?string $programaInteres): void
    {
        self::aplicarFiltroPrograma($query, $programaInteres);
    }

    /**
     * Crear un nuevo prospecto.
     */
    public function crear(array $datos, int $idCreador): Lead
    {
        return DB::transaction(function () use ($datos, $idCreador) {
            $datos['created_by'] = $idCreador;
            $datos['id_etapa'] = $datos['id_etapa'] ?? 1; // Default: 'Nuevo'
            
            $idVendedor = !empty($datos['id_vendedor']) ? (int) $datos['id_vendedor'] : null;
            $datos['id_vendedor'] = $idVendedor;

            if ($idVendedor) {
                $datos['fecha_asignacion'] = now();
            }

            $lead = Lead::create($datos);

            if ($idVendedor) {
                // Registrar en historial de asignaciones
                AsignacionLead::create([
                    'id_lead' => $lead->id_lead,
                    'id_vendedor_anterior' => null,
                    'id_vendedor_nuevo' => $idVendedor,
                    'asignado_por' => $idCreador,
                    'tipo' => 'MANUAL',
                    'motivo' => 'Asignación al momento del registro',
                    'created_at' => now(),
                ]);

                BitacoraService::registrar(
                    $lead->id_lead,
                    'ASIGNACION',
                    "Prospecto registrado directamente en el CRM y asignado al vendedor #{$idVendedor}",
                    $idCreador,
                    null,
                    $lead->id_etapa
                );
            } else {
                BitacoraService::registrar(
                    $lead->id_lead,
                    'NOTA',
                    'Prospecto registrado directamente en el CRM (Bolsa Común)',
                    $idCreador,
                    null,
                    $lead->id_etapa
                );
            }

            return $lead->load(['origen', 'etapa', 'vendedor', 'creador']);
        });
    }

    /**
     * Actualizar datos del prospecto.
     */
    public function actualizar(Lead $lead, array $datos): Lead
    {
        $etapaAnterior = $lead->id_etapa;
        $nuevaEtapa = isset($datos['id_etapa']) ? (int) $datos['id_etapa'] : null;

        $lead->update($datos);

        if ($nuevaEtapa && $nuevaEtapa !== $etapaAnterior) {
            $etapaAntModel = \App\Models\EtapaPipeline::find($etapaAnterior);
            $etapaNuevaModel = \App\Models\EtapaPipeline::find($nuevaEtapa);
            BitacoraService::registrar(
                $lead->id_lead,
                'CAMBIO_ESTADO',
                "Prospecto movido de la etapa '{$etapaAntModel?->nombre}' a '{$etapaNuevaModel?->nombre}' desde formulario de edición",
                auth()->id() ?? 1,
                $etapaAnterior,
                $nuevaEtapa
            );
        }

        return $lead->fresh(['origen', 'etapa', 'vendedor', 'creador']);
    }

    /**
     * Obtener un prospecto por su ID con todas sus relaciones.
     */
    public function obtenerPorId(int $idLead): Lead
    {
        return Lead::with([
            'origen',
            'etapa',
            'vendedor.rol',
            'creador.rol',
            'motivoPerdida',
            'asignaciones.vendedorAnterior',
            'asignaciones.vendedorNuevo',
            'asignaciones.asignadoPor'
        ])->findOrFail($idLead);
    }
}
