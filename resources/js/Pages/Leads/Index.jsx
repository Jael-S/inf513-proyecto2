import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import Card from '@/Shared/Card';
import Button from '@/Shared/Button';
import Badge from '@/Shared/Badge';
import Pagination from '@/Shared/Pagination';
import {
  UserCheck,
  UserPlus,
  Search,
  Inbox,
  Phone,
  Mail,
  Filter,
  Eye,
  Edit2,
  Calendar,
  X
} from 'lucide-react';

export default function LeadsIndex({
  leads,
  filters,
  origenes = [],
  etapas = [],
  vendedores = [],
  programasFiltro = [],
}) {
  const [search, setSearch] = useState(filters?.search || '');
  const [stageFilter, setStageFilter] = useState(filters?.id_etapa || '');
  const [originFilter, setOriginFilter] = useState(filters?.id_origen || '');
  const [vendorFilter, setVendorFilter] = useState(filters?.id_vendedor || '');
  const [programaFilter, setProgramaFilter] = useState(filters?.programa_interes || '');

  const applyIndexFilters = (overrides = {}) => {
    const params = {
      search,
      id_etapa: stageFilter,
      id_origen: originFilter,
      id_vendedor: vendorFilter,
      programa_interes: programaFilter,
      ...overrides,
    };

    router.get('/leads', {
      search: params.search || undefined,
      id_etapa: params.id_etapa || undefined,
      id_origen: params.id_origen || undefined,
      id_vendedor: params.id_vendedor || undefined,
      programa_interes: params.programa_interes || undefined,
    }, { preserveState: true, replace: true });
  };

  const handleSearchSubmit = (e) => {
    e.preventDefault();
    applyIndexFilters();
  };

  const handleClearFilters = () => {
    setSearch('');
    setStageFilter('');
    setOriginFilter('');
    setVendorFilter('');
    setProgramaFilter('');
    router.get('/leads');
  };

  const getStageBadgeVariant = (stageName) => {
    switch (stageName) {
      case 'Nuevo':
        return 'info';
      case 'En Contacto':
      case 'Seguimiento':
        return 'warning';
      case 'Promesa de Pago':
      case 'Convertido':
        return 'success';
      case 'Perdido':
        return 'danger';
      default:
        return 'info';
    }
  };

  return (
    <AppLayout>
      <Head title="Prospectos (Leads)" />

      <div className="space-y-6">
        {/* Cabecera Uniforme */}
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-slate-200">
          <div className="flex items-center gap-2.5">
            <UserCheck className="text-blue-600" size={24} />
            <h1 className="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
              Mis Prospectos
            </h1>
            <span className="text-xs px-2.5 py-0.5 rounded-full bg-blue-50 text-blue-700 font-semibold border border-blue-200">
              {leads.total || leads.data?.length || 0} registrados
            </span>
          </div>

          <div className="flex items-center gap-2.5">
            <Link href="/leads/bolsa-comun">
              <Button variant="secondary" className="flex items-center gap-2">
                <Inbox size={18} />
                <span>Bolsa Común</span>
              </Button>
            </Link>

            <Link href="/leads/create">
              <Button variant="primary" className="flex items-center gap-2">
                <UserPlus size={18} />
                <span>Nuevo Prospecto</span>
              </Button>
            </Link>
          </div>
        </div>

        {/* Barra de Filtros */}
        <Card compact>
          <form onSubmit={handleSearchSubmit} className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-3 items-center">
            {/* Buscador */}
            <div className="relative lg:col-span-2">
              <Search size={16} className="absolute left-3 top-1/2 -translate-y-1/2 text-[var(--color-secondary)]" />
              <input
                type="text"
                placeholder="Buscar por nombre, teléfono o correo..."
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                className="w-full pl-9 pr-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff]"
              />
            </div>

            {/* Filtro Programa / Módulo de interés */}
            <div>
              <select
                value={programaFilter}
                onChange={(e) => {
                  const val = e.target.value;
                  setProgramaFilter(val);
                  applyIndexFilters({ programa_interes: val });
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

            {/* Filtro Etapa */}
            <div>
              <select
                value={stageFilter}
                onChange={(e) => {
                  const val = e.target.value;
                  setStageFilter(val);
                  applyIndexFilters({ id_etapa: val });
                }}
                className="w-full px-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff]"
              >
                <option value="">Todas las Etapas</option>
                {etapas.map((etapa) => (
                  <option key={etapa.id_etapa} value={etapa.id_etapa}>
                    {etapa.nombre}
                  </option>
                ))}
              </select>
            </div>

            {/* Filtro Origen */}
            <div>
              <select
                value={originFilter}
                onChange={(e) => {
                  const val = e.target.value;
                  setOriginFilter(val);
                  applyIndexFilters({ id_origen: val });
                }}
                className="w-full px-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff]"
              >
                <option value="">Todos los Orígenes</option>
                {origenes.map((origen) => (
                  <option key={origen.id_origen} value={origen.id_origen}>
                    {origen.nombre}
                  </option>
                ))}
              </select>
            </div>

            {/* Filtro Vendedor (Admin y Coordinador) */}
            <div>
              <select
                value={vendorFilter}
                onChange={(e) => {
                  const val = e.target.value;
                  setVendorFilter(val);
                  applyIndexFilters({ id_vendedor: val });
                }}
                className="w-full px-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff]"
              >
                <option value="">Todos los Asesores</option>
                <option value="sin_asignar">Bolsa Común (Sin Asignar)</option>
                {vendedores.map((vendedor) => (
                  <option key={vendedor.id_usuario} value={vendedor.id_usuario}>
                    {vendedor.nombre_completo}
                  </option>
                ))}
              </select>
            </div>

            {/* Botones de acción */}
            <div className="flex items-center gap-2">
              <Button type="submit" variant="primary" className="flex-1 text-sm py-2">
                <Filter size={16} className="mr-1.5" />
                Filtrar
              </Button>
              {(search || stageFilter || originFilter || vendorFilter || programaFilter) && (
                <button
                  type="button"
                  onClick={handleClearFilters}
                  title="Limpiar filtros"
                  className="p-2 text-gray-500 hover:text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-[var(--radius-sm)] transition"
                >
                  <X size={18} />
                </button>
              )}
            </div>
          </form>
        </Card>

        {/* Tabla de Prospectos */}
        <Card className="p-0 overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm text-[var(--text-main)]">
              <thead className="bg-[var(--bg-highlight)] text-xs font-semibold uppercase text-[var(--text-heading)] border-b border-[var(--border-color-light)]">
                <tr>
                  <th className="px-6 py-3.5">Prospecto</th>
                  <th className="px-6 py-3.5">Contacto</th>
                  <th className="px-6 py-3.5">Programa / Módulo</th>
                  <th className="px-6 py-3.5">Origen</th>
                  <th className="px-6 py-3.5">Etapa</th>
                  <th className="px-6 py-3.5">Vendedor Asignado</th>
                  <th className="px-6 py-3.5 text-right">Acciones</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[var(--border-color-light)]">
                {leads.data && leads.data.length > 0 ? (
                  leads.data.map((lead) => (
                    <tr key={lead.id_lead} className="hover:bg-gray-50/70 transition">
                      {/* Nombre & Snapshot */}
                      <td className="px-6 py-4">
                        <Link
                          href={`/leads/${lead.id_lead}`}
                          className="font-bold text-[var(--text-heading)] hover:text-[var(--color-primary)] transition"
                        >
                          {lead.nombre}
                        </Link>
                        <div className="text-xs text-[var(--text-muted)] flex items-center gap-1 mt-0.5">
                          <Calendar size={12} />
                          <span>{new Date(lead.created_at).toLocaleDateString()}</span>
                        </div>
                      </td>

                      {/* Contacto */}
                      <td className="px-6 py-4 space-y-1">
                        <div className="flex items-center gap-1.5 text-xs text-[var(--text-main)] font-medium">
                          <Phone size={13} className="text-[var(--color-secondary)]" />
                          <span>{lead.telefono}</span>
                        </div>
                        {lead.correo && (
                          <div className="flex items-center gap-1.5 text-xs text-[var(--text-muted)]">
                            <Mail size={13} className="text-[var(--color-secondary)]" />
                            <span className="truncate max-w-[180px]">{lead.correo}</span>
                          </div>
                        )}
                      </td>

                      {/* Programa / Módulo */}
                      <td className="px-6 py-4">
                        {lead.intereses && lead.intereses.length > 0 ? (
                          <div className="flex flex-wrap gap-1 max-w-[240px]">
                            {lead.intereses.map((interes, idx) => (
                              <span
                                key={interes.id_interes || idx}
                                className="inline-block px-2 py-0.5 text-xs font-medium bg-indigo-50 text-indigo-700 border border-indigo-200 rounded-[var(--radius-sm)] truncate max-w-[220px]"
                                title={interes.nombre_snapshot || interes.nombre_curso}
                              >
                                {interes.nombre_snapshot || interes.nombre_curso}
                              </span>
                            ))}
                          </div>
                        ) : (
                          <span className="text-xs text-[var(--text-muted)] italic">
                            Sin interés registrado
                          </span>
                        )}
                      </td>

                      {/* Origen */}
                      <td className="px-6 py-4">
                        <span className="inline-block px-2.5 py-1 text-xs font-medium bg-[#ebf0f9] text-[var(--brand-primary)] rounded-[var(--radius-sm)]">
                          {lead.origen?.nombre || 'Desconocido'}
                        </span>
                      </td>

                      {/* Etapa */}
                      <td className="px-6 py-4">
                        <Badge variant={getStageBadgeVariant(lead.etapa?.nombre)}>
                          {(lead.etapa?.nombre || '').toLowerCase().includes('promesa') ? 'Promesa' : (lead.etapa?.nombre || 'Nuevo')}
                        </Badge>
                      </td>

                      {/* Vendedor */}
                      <td className="px-6 py-4">
                        {lead.vendedor ? (
                          <div className="flex items-center gap-2">
                            <div className="w-7 h-7 rounded-full bg-[var(--brand-primary)] text-white text-xs font-bold flex items-center justify-center">
                              {lead.vendedor.nombre_completo.charAt(0)}
                            </div>
                            <span className="text-xs font-semibold text-[var(--text-heading)]">
                              {lead.vendedor.nombre_completo}
                            </span>
                          </div>
                        ) : (
                          <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-amber-100 text-amber-800">
                            <Inbox size={12} />
                            Bolsa Común
                          </span>
                        )}
                      </td>

                      {/* Acciones */}
                      <td className="px-6 py-4 text-right">
                        <div className="inline-flex items-center gap-1.5 justify-end">
                          <Link
                            href={`/leads/${lead.id_lead}`}
                            className="p-1.5 text-slate-400 hover:text-sky-500 dark:hover:text-sky-400 hover:bg-slate-100 dark:hover:bg-slate-800 rounded transition"
                            title="Ver Ficha Detallada"
                          >
                            <Eye size={17} />
                          </Link>
                          <Link
                            href={`/leads/${lead.id_lead}/edit`}
                            className="p-1.5 text-slate-400 hover:text-sky-500 dark:hover:text-sky-400 hover:bg-slate-100 dark:hover:bg-slate-800 rounded transition"
                            title="Editar Datos"
                          >
                            <Edit2 size={17} />
                          </Link>
                        </div>
                      </td>
                    </tr>
                  ))
                ) : (
                  <tr>
                    <td colSpan={7} className="px-6 py-12 text-center text-sm text-[var(--text-muted)]">
                      <Inbox size={40} className="mx-auto mb-2 text-gray-300" />
                      <p className="font-semibold text-[var(--text-heading)]">No se encontraron prospectos</p>
                      <p className="text-xs text-[var(--text-muted)] mt-1">
                        Intenta ajustar los filtros de búsqueda o registra un nuevo prospecto.
                      </p>
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>

          {/* Paginación */}
          <Pagination
            links={leads.links}
            from={leads.from}
            to={leads.to}
            total={leads.total}
            label="prospectos"
          />
        </Card>
      </div>
    </AppLayout>
  );
}
