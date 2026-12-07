import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import Card from '@/Shared/Card';
import Button from '@/Shared/Button';
import Badge from '@/Shared/Badge';
import Modal from '@/Shared/Modal';
import Pagination from '@/Shared/Pagination';
import {
  XCircle,
  Search,
  Filter,
  Eye,
  Phone,
  Mail,
  Calendar,
  RotateCcw,
  X,
  Inbox,
  Kanban as KanbanIcon,
} from 'lucide-react';

export default function LeadsPerdidos({
  leads = { data: [] },
  filters = {},
  motivosPerdida = [],
  programasFiltro = [],
  vendedores = [],
}) {
  const { auth } = usePage().props;
  const user = auth?.user;
  const isAdmin = user?.rol?.nombre === 'Administrador';

  const [search, setSearch] = useState(filters?.search || '');
  const [motivoFilter, setMotivoFilter] = useState(filters?.id_motivo_perdida || '');
  const [programaFilter, setProgramaFilter] = useState(filters?.programa_interes || '');
  const [vendorFilter, setVendorFilter] = useState(filters?.id_vendedor || '');
  const [fechaDesde, setFechaDesde] = useState(filters?.fecha_desde || '');
  const [fechaHasta, setFechaHasta] = useState(filters?.fecha_hasta || '');

  // Modal de reactivación (solo Administrador)
  const [reactivateLead, setReactivateLead] = useState(null);
  const [targetStage, setTargetStage] = useState('2');
  const [reactivateNote, setReactivateNote] = useState('');
  const [reactivating, setReactivating] = useState(false);

  const applyFilters = (overrides = {}) => {
    const params = {
      search,
      id_motivo_perdida: motivoFilter,
      programa_interes: programaFilter,
      id_vendedor: vendorFilter,
      fecha_desde: fechaDesde,
      fecha_hasta: fechaHasta,
      ...overrides,
    };

    router.get(
      '/leads/perdidos',
      {
        search: params.search || undefined,
        id_motivo_perdida: params.id_motivo_perdida || undefined,
        programa_interes: params.programa_interes || undefined,
        id_vendedor: params.id_vendedor || undefined,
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
    setMotivoFilter('');
    setProgramaFilter('');
    setVendorFilter('');
    setFechaDesde('');
    setFechaHasta('');
    router.get('/leads/perdidos');
  };

  const openReactivateModal = (lead) => {
    setReactivateLead(lead);
    setTargetStage(lead.id_vendedor ? '2' : '1');
    setReactivateNote('');
  };

  const handleReactivateSubmit = (e) => {
    e.preventDefault();
    if (!reactivateLead) return;

    setReactivating(true);
    router.post(
      `/leads/${reactivateLead.id_lead}/reactivar`,
      {
        id_etapa: Number(targetStage),
        nota: reactivateNote || undefined,
      },
      {
        preserveScroll: true,
        onSuccess: () => {
          setReactivateLead(null);
          setReactivateNote('');
        },
        onFinish: () => setReactivating(false),
      }
    );
  };

  const hasActiveFilters = Boolean(
    search || motivoFilter || programaFilter || vendorFilter || fechaDesde || fechaHasta
  );

  return (
    <AppLayout title="Leads Perdidos">
      <Head title="Leads Perdidos - CRM Educativo" />

      <div className="space-y-6">
        {/* Cabecera */}
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-slate-200">
          <div className="flex items-center gap-2.5">
            <XCircle className="text-rose-600" size={24} />
            <h1 className="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
              Leads Perdidos / Descartados
            </h1>
            <span className="text-xs px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 font-semibold border border-rose-200">
              {leads.total ?? leads.data?.length ?? 0} descartados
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
                Buscar Prospecto
              </label>
              <div className="relative">
                <Search size={16} className="absolute left-3 top-1/2 -translate-y-1/2 text-[var(--color-secondary)]" />
                <input
                  type="text"
                  placeholder="Nombre, teléfono o correo..."
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  className="w-full pl-9 pr-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff]"
                />
              </div>
            </div>

            <div>
              <label className="block text-[11px] font-semibold uppercase tracking-wider text-[var(--text-muted)] mb-1">
                Motivo de Pérdida
              </label>
              <select
                value={motivoFilter}
                onChange={(e) => {
                  const val = e.target.value;
                  setMotivoFilter(val);
                  applyFilters({ id_motivo_perdida: val });
                }}
                className="w-full px-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff]"
              >
                <option value="">Todos los Motivos</option>
                {motivosPerdida.map((m) => (
                  <option key={m.id_motivo} value={m.id_motivo}>
                    {m.nombre}
                  </option>
                ))}
              </select>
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

            <div className={vendedores.length > 0 ? 'lg:col-span-6 flex flex-wrap items-end justify-between gap-3' : ''}>
              <div className={vendedores.length > 0 ? 'w-full sm:w-52' : 'w-full'}>
                <label className="block text-[11px] font-semibold uppercase tracking-wider text-[var(--text-muted)] mb-1">
                  Hasta
                </label>
                <input
                  type="date"
                  value={fechaHasta}
                  onChange={(e) => setFechaHasta(e.target.value)}
                  className="w-full px-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff]"
                />
              </div>

              <div className="flex items-center gap-2 mt-2 sm:mt-0">
                <Button type="submit" variant="primary" className="text-sm py-2">
                  <Filter size={15} className="mr-1.5" />
                  Filtrar
                </Button>
                {hasActiveFilters && (
                  <button
                    type="button"
                    onClick={handleClearFilters}
                    title="Limpiar filtros"
                    className="p-2 text-gray-500 hover:text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-[var(--radius-sm)] transition cursor-pointer"
                  >
                    <X size={18} />
                  </button>
                )}
              </div>
            </div>
          </form>
        </Card>

        {/* Tabla de Leads Perdidos */}
        <Card className="p-0 overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm text-[var(--text-main)]">
              <thead className="bg-[var(--bg-highlight)] text-xs font-semibold uppercase text-[var(--text-heading)] border-b border-[var(--border-color-light)]">
                <tr>
                  <th className="px-6 py-3.5">Prospecto y Contacto</th>
                  <th className="px-6 py-3.5">Programa de Interés</th>
                  <th className="px-6 py-3.5">Motivo de Pérdida</th>
                  <th className="px-6 py-3.5">Vendedor Asignado</th>
                  <th className="px-6 py-3.5">Fecha de Descarte</th>
                  <th className="px-6 py-3.5 text-right">Acciones</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[var(--border-color-light)]">
                {leads.data && leads.data.length > 0 ? (
                  leads.data.map((lead) => (
                    <tr key={lead.id_lead} className="hover:bg-gray-50/70 transition">
                      {/* Prospecto y Contacto */}
                      <td className="px-6 py-4 space-y-1">
                        <Link
                          href={`/leads/${lead.id_lead}`}
                          className="font-bold text-[var(--text-heading)] hover:text-[var(--color-primary)] transition block"
                        >
                          {lead.nombre}
                        </Link>
                        <div className="flex items-center gap-1.5 text-xs text-[var(--text-main)]">
                          <Phone size={12} className="text-[var(--color-secondary)]" />
                          <span>{lead.telefono || 'Sin teléfono'}</span>
                        </div>
                        {lead.correo && (
                          <div className="flex items-center gap-1.5 text-xs text-[var(--text-muted)]">
                            <Mail size={12} className="text-[var(--color-secondary)]" />
                            <span className="truncate max-w-[190px]">{lead.correo}</span>
                          </div>
                        )}
                      </td>

                      {/* Programa de Interés */}
                      <td className="px-6 py-4">
                        {lead.intereses && lead.intereses.length > 0 ? (
                          <div className="flex flex-wrap gap-1 max-w-[230px]">
                            {lead.intereses.map((interes, idx) => (
                              <span
                                key={interes.id_interes || idx}
                                className="inline-block px-2 py-0.5 text-xs font-medium bg-indigo-50 text-indigo-700 border border-indigo-200 rounded-[var(--radius-sm)] truncate max-w-[210px]"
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

                      {/* Motivo de Pérdida */}
                      <td className="px-6 py-4 max-w-[260px]">
                        <Badge variant="danger">
                          {lead.motivo_perdida?.nombre || 'Sin motivo'}
                        </Badge>
                        {lead.comentario_perdida && (
                          <p className="text-xs text-[var(--text-muted)] mt-1.5 line-clamp-2">
                            {lead.comentario_perdida}
                          </p>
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
                          <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-amber-100 text-amber-800">
                            <Inbox size={12} />
                            Bolsa Común
                          </span>
                        )}
                      </td>

                      {/* Fecha de Descarte */}
                      <td className="px-6 py-4 text-xs text-[var(--text-muted)]">
                        <div className="flex items-center gap-1.5">
                          <Calendar size={13} />
                          <span>
                            {lead.updated_at
                              ? new Date(lead.updated_at).toLocaleDateString('es-BO')
                              : 'Sin fecha'}
                          </span>
                        </div>
                      </td>

                      {/* Acciones */}
                      <td className="px-6 py-4 text-right">
                        <div className="inline-flex items-center gap-2 justify-end">
                          <Link
                            href={`/leads/${lead.id_lead}`}
                            className="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded-[var(--radius-sm)] transition"
                          >
                            <Eye size={14} />
                            <span>Ver Ficha</span>
                          </Link>

                          {isAdmin && (
                            <Button
                              type="button"
                              variant="success"
                              onClick={() => openReactivateModal(lead)}
                              className="text-xs py-1.5 px-3 inline-flex items-center gap-1"
                            >
                              <RotateCcw size={13} />
                              <span>Reactivar</span>
                            </Button>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))
                ) : (
                  <tr>
                    <td colSpan={6} className="px-6 py-12 text-center text-sm text-[var(--text-muted)]">
                      <Inbox size={40} className="mx-auto mb-2 text-gray-300" />
                      <p className="font-semibold text-[var(--text-heading)]">
                        No se encontraron leads perdidos
                      </p>
                      <p className="text-xs text-[var(--text-muted)] mt-1">
                        Intenta ajustar los filtros de búsqueda para ver otros prospectos descartados.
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
            label="leads perdidos"
          />
        </Card>

        {/* Modal Reactivar Prospecto (Solo Administrador) */}
        <Modal
          isOpen={Boolean(reactivateLead)}
          onClose={() => !reactivating && setReactivateLead(null)}
          title={`Reactivar Prospecto: ${reactivateLead?.nombre || ''}`}
        >
          <form onSubmit={handleReactivateSubmit} className="space-y-4">
            <p className="text-xs text-[var(--text-muted)]">
              El prospecto saldrá de la etapa de Perdidos y volverá al Pipeline comercial activo.
            </p>

            <div>
              <label className="block text-xs font-semibold uppercase tracking-wider text-[var(--text-heading)] mb-1.5">
                Etapa de Destino
              </label>
              <select
                value={targetStage}
                onChange={(e) => setTargetStage(e.target.value)}
                className="w-full px-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff]"
                required
              >
                {!reactivateLead?.id_vendedor && (
                  <option value="1">1: Nuevo (Bolsa Común)</option>
                )}
                <option value="2">2: En Contacto</option>
                <option value="3">3: Seguimiento</option>
              </select>
            </div>

            <div>
              <label className="block text-xs font-semibold uppercase tracking-wider text-[var(--text-heading)] mb-1.5">
                Nota de reactivación (opcional)
              </label>
              <textarea
                rows={3}
                value={reactivateNote}
                onChange={(e) => setReactivateNote(e.target.value)}
                placeholder="Motivo por el cual se retoma el seguimiento del prospecto..."
                className="w-full px-3 py-2 text-sm bg-white border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] focus:outline-none focus:border-[#7aa5ff] resize-none"
              />
            </div>

            <div className="pt-3 border-t border-[var(--border-color-light)] flex justify-end gap-2">
              <Button
                type="button"
                variant="ghost"
                onClick={() => setReactivateLead(null)}
                disabled={reactivating}
              >
                Cancelar
              </Button>
              <Button type="submit" variant="primary" disabled={reactivating}>
                {reactivating ? 'Reactivando...' : 'Confirmar Reactivación'}
              </Button>
            </div>
          </form>
        </Modal>
      </div>
    </AppLayout>
  );
}
