import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import Card from '@/Shared/Card';
import Button from '@/Shared/Button';
import Badge from '@/Shared/Badge';
import Pagination from '@/Shared/Pagination';
import {
  GraduationCap,
  Search,
  Filter,
  Eye,
  Phone,
  Mail,
  MapPin,
  Calendar,
  X,
  Inbox,
  Kanban as KanbanIcon,
} from 'lucide-react';

function getEnrollmentOrigin(lead) {
  const enviosLead = lead.envios_matricula || lead.enviosMatricula || [];
  if (enviosLead.some((e) => e.origen_registro === 'GRUPO_06')) {
    return 'GRUPO_06';
  }
  if (enviosLead.some((e) => e.estado === 'ENVIADO')) {
    return 'CRM';
  }

  const comprobantes = lead.comprobantes || [];
  if (comprobantes.some((c) => c.envio_matricula?.estado === 'ENVIADO')) {
    return 'CRM';
  }

  const intereses = lead.intereses || [];
  if (
    intereses.some(
      (i) =>
        i.envio_matricula?.estado === 'ENVIADO' ||
        (i.envios_matricula || i.enviosMatricula || []).some((e) => e.estado === 'ENVIADO')
    )
  ) {
    return 'CRM';
  }

  return 'REGISTRO';
}

export default function LeadsConvertidos({
  leads = { data: [] },
  filters = {},
  programasFiltro = [],
  vendedores = [],
  origenes = [],
}) {
  const [search, setSearch] = useState(filters?.search || '');
  const [programaFilter, setProgramaFilter] = useState(filters?.programa_interes || '');
  const [vendorFilter, setVendorFilter] = useState(filters?.id_vendedor || '');
  const [originFilter, setOriginFilter] = useState(filters?.id_origen || '');
  const [fechaDesde, setFechaDesde] = useState(filters?.fecha_desde || '');
  const [fechaHasta, setFechaHasta] = useState(filters?.fecha_hasta || '');

  const applyFilters = (overrides = {}) => {
    const params = {
      search,
      programa_interes: programaFilter,
      id_vendedor: vendorFilter,
      id_origen: originFilter,
      fecha_desde: fechaDesde,
      fecha_hasta: fechaHasta,
      ...overrides,
    };

    router.get(
      '/alumnos',
      {
        search: params.search || undefined,
        programa_interes: params.programa_interes || undefined,
        id_vendedor: params.id_vendedor || undefined,
        id_origen: params.id_origen || undefined,
        fecha_desde: params.fecha_desde || undefined,
        fecha_hasta: params.fecha_hasta || undefined,
      },
      { preserveState: true, replace: true }
    );
  };

  const handleFilterSubmit = (e) => {
    e.preventDefault();
    applyFilters();
  };

  const handleClearFilters = () => {
    setSearch('');
    setProgramaFilter('');
    setVendorFilter('');
    setOriginFilter('');
    setFechaDesde('');
    setFechaHasta('');
    router.get('/alumnos');
  };

  const hasActiveFilters = Boolean(
    search || programaFilter || vendorFilter || originFilter || fechaDesde || fechaHasta
  );

  return (
    <AppLayout title="Alumnos Convertidos">
      <Head title="Alumnos Convertidos - CRM Educativo" />

      <div className="space-y-6">
        {/* Cabecera */}
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-slate-200">
          <div className="flex items-center gap-2.5">
            <GraduationCap className="text-emerald-600" size={24} />
            <h1 className="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
              Alumnos Convertidos
            </h1>
            <span className="text-xs px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-semibold border border-emerald-200">
              {leads.total ?? leads.data?.length ?? 0} matriculados
            </span>
          </div>

          <div className="flex items-center gap-2.5">
            <Link href="/pipeline">
              <Button variant="secondary" className="flex items-center gap-2 text-xs py-2">
                <KanbanIcon size={16} />
                <span>Tablero Pipeline</span>
              </Button>
            </Link>
            <Link href="/leads">
              <Button variant="primary" className="flex items-center gap-2 text-xs py-2">
                <span>Todos los Prospectos</span>
              </Button>
            </Link>
          </div>
        </div>

        {/* Barra de Filtros */}
        <Card compact>
          <form onSubmit={handleFilterSubmit} className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div className="lg:col-span-2">
              <label className="block text-[11px] font-semibold uppercase tracking-wider text-[var(--text-muted)] mb-1">
                Buscar Alumno
              </label>
              <div className="relative">
                <Search size={16} className="absolute left-3 top-1/2 -translate-y-1/2 text-[var(--color-secondary)]" />
                <input
                  type="text"
                  placeholder="Nombre, CI, correo o teléfono..."
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  className="w-full pl-9 pr-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff]"
                />
              </div>
            </div>

            <div>
              <label className="block text-[11px] font-semibold uppercase tracking-wider text-[var(--text-muted)] mb-1">
                Programa / Módulo
              </label>
              <select
                value={programaFilter}
                onChange={(e) => {
                  const val = e.target.value;
                  setProgramaFilter(val);
                  applyFilters({ programa_interes: val });
                }}
                className="w-full px-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff]"
              >
                <option value="">Todos los Programas / Módulos</option>
                <option value="SIN_INTERES">Sin programa asignado</option>
                {programasFiltro.map((p, idx) => (
                  <option key={p.value ?? p.key ?? p.id ?? idx} value={p.value ?? p.key}>
                    {p.label} ({p.total_leads})
                  </option>
                ))}
              </select>
            </div>

            {vendedores.length > 0 && (
              <div>
                <label className="block text-[11px] font-semibold uppercase tracking-wider text-[var(--text-muted)] mb-1">
                  Asesor
                </label>
                <select
                  value={vendorFilter}
                  onChange={(e) => setVendorFilter(e.target.value)}
                  className="w-full px-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff]"
                >
                  <option value="">Todos los Asesores</option>
                  {vendedores.map((v) => (
                    <option key={v.id_usuario} value={v.id_usuario}>
                      {v.nombre_completo}
                    </option>
                  ))}
                </select>
              </div>
            )}

            {origenes.length > 0 && vendedores.length === 0 && (
              <div>
                <label className="block text-[11px] font-semibold uppercase tracking-wider text-[var(--text-muted)] mb-1">
                  Origen
                </label>
                <select
                  value={originFilter}
                  onChange={(e) => setOriginFilter(e.target.value)}
                  className="w-full px-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff]"
                >
                  <option value="">Todos los Orígenes</option>
                  {origenes.map((o) => (
                    <option key={o.id_origen} value={o.id_origen}>
                      {o.nombre}
                    </option>
                  ))}
                </select>
              </div>
            )}

            <div>
              <label className="block text-[11px] font-semibold uppercase tracking-wider text-[var(--text-muted)] mb-1">
                Desde
              </label>
              <input
                type="date"
                value={fechaDesde}
                onChange={(e) => setFechaDesde(e.target.value)}
                className="w-full px-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff]"
              />
            </div>

            <div>
              <label className="block text-[11px] font-semibold uppercase tracking-wider text-[var(--text-muted)] mb-1">
                Hasta
              </label>
              <div className="flex items-center gap-2">
                <input
                  type="date"
                  value={fechaHasta}
                  onChange={(e) => setFechaHasta(e.target.value)}
                  className="w-full px-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff]"
                />
                <Button type="submit" variant="primary" className="text-sm py-2 shrink-0">
                  <Filter size={15} className="mr-1" />
                  Filtrar
                </Button>
                {hasActiveFilters && (
                  <button
                    type="button"
                    onClick={handleClearFilters}
                    title="Limpiar filtros"
                    className="p-2 text-gray-500 hover:text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-[var(--radius-sm)] transition shrink-0 cursor-pointer"
                  >
                    <X size={18} />
                  </button>
                )}
              </div>
            </div>
          </form>
        </Card>

        {/* Tabla de Alumnos Convertidos */}
        <Card className="p-0 overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm text-[var(--text-main)]">
              <thead className="bg-[var(--bg-highlight)] text-xs font-semibold uppercase text-[var(--text-heading)] border-b border-[var(--border-color-light)]">
                <tr>
                  <th className="px-6 py-3.5">Alumno</th>
                  <th className="px-6 py-3.5">Contacto</th>
                  <th className="px-6 py-3.5">Programas Matriculados</th>
                  <th className="px-6 py-3.5">Origen Matrícula</th>
                  <th className="px-6 py-3.5">Vendedor Asignado</th>
                  <th className="px-6 py-3.5 text-right">Acciones</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[var(--border-color-light)]">
                {leads.data && leads.data.length > 0 ? (
                  leads.data.map((lead) => {
                    const matriculados = (lead.intereses || []).filter(
                      (item) => item.estado === 'MATRICULADO'
                    );
                    const origenMatricula = getEnrollmentOrigin(lead);
                    const fechaConversion = lead.fecha_conversion || lead.updated_at;

                    return (
                      <tr key={lead.id_lead} className="hover:bg-gray-50/70 transition">
                        {/* Alumno */}
                        <td className="px-6 py-4">
                          <Link
                            href={`/leads/${lead.id_lead}`}
                            className="font-bold text-[var(--text-heading)] hover:text-[var(--color-primary)] transition block"
                          >
                            {lead.nombre_completo || lead.nombre}
                          </Link>
                          <div className="text-xs text-[var(--text-muted)] mt-0.5 space-y-0.5">
                            <div>CI: {lead.ci || 'Sin CI registrado'}</div>
                            {fechaConversion && (
                              <div className="flex items-center gap-1">
                                <Calendar size={12} />
                                <span>
                                  Conv.: {new Date(fechaConversion).toLocaleDateString('es-BO')}
                                </span>
                              </div>
                            )}
                          </div>
                        </td>

                        {/* Contacto */}
                        <td className="px-6 py-4 space-y-1">
                          <div className="flex items-center gap-1.5 text-xs font-medium text-[var(--text-main)]">
                            <Phone size={13} className="text-[var(--color-secondary)]" />
                            <span>{lead.telefono || 'Sin teléfono'}</span>
                          </div>
                          {lead.correo && (
                            <div className="flex items-center gap-1.5 text-xs text-[var(--text-muted)]">
                              <Mail size={13} className="text-[var(--color-secondary)]" />
                              <span className="truncate max-w-[190px]">{lead.correo}</span>
                            </div>
                          )}
                          {lead.ciudad && (
                            <div className="flex items-center gap-1.5 text-xs text-[var(--text-muted)]">
                              <MapPin size={13} className="text-[var(--color-secondary)]" />
                              <span>{lead.ciudad}</span>
                            </div>
                          )}
                        </td>

                        {/* Programas Matriculados */}
                        <td className="px-6 py-4">
                          {matriculados.length > 0 ? (
                            <div className="flex flex-wrap gap-1 max-w-[260px]">
                              {matriculados.map((interes, idx) => (
                                <Badge key={interes.id_interes || idx} variant="success">
                                  {interes.nombre_snapshot || interes.nombre_curso}
                                </Badge>
                              ))}
                            </div>
                          ) : (
                            <span className="text-xs text-[var(--text-muted)] italic">
                              Sin programa matriculado
                            </span>
                          )}
                        </td>

                        {/* Origen Matrícula */}
                        <td className="px-6 py-4 whitespace-nowrap">
                          {origenMatricula === 'GRUPO_06' ? (
                            <Badge variant="warning" className="whitespace-nowrap">Grupo 06</Badge>
                          ) : origenMatricula === 'CRM' ? (
                            <Badge variant="info" className="whitespace-nowrap">CRM UNEXO</Badge>
                          ) : (
                            <Badge variant="gray" className="whitespace-nowrap">Registro</Badge>
                          )}
                        </td>

                        {/* Vendedor Asignado */}
                        <td className="px-6 py-4">
                          {lead.vendedor ? (
                            <div className="flex items-center gap-2">
                              <div className="w-7 h-7 rounded-full bg-[var(--brand-primary)] text-white text-xs font-bold flex items-center justify-center shrink-0">
                                {lead.vendedor.nombre_completo.charAt(0)}
                              </div>
                              <span className="text-xs font-semibold text-[var(--text-heading)]">
                                {lead.vendedor.nombre_completo}
                              </span>
                            </div>
                          ) : (
                            <span className="text-xs text-[var(--text-muted)]">Sin asignar</span>
                          )}
                        </td>

                        {/* Acciones */}
                        <td className="px-6 py-4 text-right">
                          <Link
                            href={`/leads/${lead.id_lead}`}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded-[var(--radius-sm)] transition"
                          >
                            <Eye size={14} />
                            <span>Ver Ficha</span>
                          </Link>
                        </td>
                      </tr>
                    );
                  })
                ) : (
                  <tr>
                    <td colSpan={6} className="px-6 py-12 text-center text-sm text-[var(--text-muted)]">
                      <Inbox size={40} className="mx-auto mb-2 text-gray-300" />
                      <p className="font-semibold text-[var(--text-heading)]">
                        No se encontraron alumnos convertidos
                      </p>
                      <p className="text-xs text-[var(--text-muted)] mt-1">
                        Ajusta los filtros de búsqueda para visualizar otros registros matriculados.
                      </p>
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>

          <Pagination
            links={leads.links}
            from={leads.from}
            to={leads.to}
            total={leads.total}
            label="alumnos convertidos"
          />
        </Card>
      </div>
    </AppLayout>
  );
}
