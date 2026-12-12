import React, { useState, useEffect } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import Button from '@/Shared/Button';
import Badge from '@/Shared/Badge';
import PaymentUploadModal from '@/Shared/PaymentUploadModal';
import { toUrl } from '@/utils/asset';
import {
  Kanban as KanbanIcon,
  Search,
  Filter,
  Plus,
  Phone,
  MessageCircle,
  User,
  Share2,
  CheckCircle2,
  XCircle,
  AlertTriangle,
  X,
  ExternalLink,
  Clock,
  Sparkles,
  UploadCloud,
  Mail,
  Send,
  Building2
} from 'lucide-react';

export default function PipelineKanban({
  columnas = [],
  totalLeads = 0,
  motivosPerdida = [],
  vendedores = [],
  programasFiltro = [],
  filters = {},
  catalogo = { programas: [], modulos_sueltos: [] },
}) {
  const { auth } = usePage().props;
  const user = auth?.user;
  const isVendedor = user?.rol?.nombre === 'Vendedor';
  const canHandlePayments = user?.rol?.nombre === 'Administrador' || user?.rol?.nombre === 'Vendedor';

  // Estado local para permitir actualización optimista y drag & drop
  const [boardColumns, setBoardColumns] = useState(columnas);
  const [draggedLead, setDraggedLead] = useState(null);
  const [dragSourceStageId, setDragSourceStageId] = useState(null);
  const [dragOverStageId, setDragOverStageId] = useState(null);

  // Filtros de búsqueda local/remota
  const [searchTerm, setSearchTerm] = useState(filters.search || '');
  const [selectedVendedor, setSelectedVendedor] = useState(filters.id_vendedor || '');
  const [selectedPrograma, setSelectedPrograma] = useState(filters.programa_interes || '');

  // Modales interactivos
  const [lostModalData, setLostModalData] = useState(null); // { lead, targetStageId }
  const [lostReasonId, setLostReasonId] = useState('');
  const [lostComment, setLostComment] = useState('');
  const [lostError, setLostError] = useState('');

  const [conversionModalData, setConversionModalData] = useState(null); // { lead, targetStageId }
  const [conversionForm, setConversionForm] = useState({
    ci: '',
    nombre_completo: '',
    fecha_nacimiento: '',
    ciudad: '',
  });
  const [conversionError, setConversionError] = useState('');

  // Modal para comprobante de pago digital
  const [paymentModalOpen, setPaymentModalOpen] = useState(false);
  const [paymentModalLead, setPaymentModalLead] = useState(null);

  // Modal de Instrucciones de Pago para Etapa 4 (WhatsApp / Correo)
  const [instructionsModalLead, setInstructionsModalLead] = useState(null);
  const [instructionsForm, setInstructionsForm] = useState({
    monto: 1200,
    programa: '',
    metodo: 'ambos', // 'ambos', 'whatsapp', 'correo'
  });
  const [sendingInstructions, setSendingInstructions] = useState(false);
  const [instructionsSuccess, setInstructionsSuccess] = useState('');
  const [instructionsError, setInstructionsError] = useState('');

  const openPaymentInstructions = (lead) => {
    const firstInteres = lead.intereses?.[0];
    const programaNombre = firstInteres?.nombre_snapshot || firstInteres?.nombre_curso || 'Programa Académico UNEXO';
    const monto = firstInteres?.monto_pactado ? Number(firstInteres.monto_pactado) : 1200;
    setInstructionsForm({
      monto,
      programa: programaNombre,
      metodo: 'ambos',
    });
    setInstructionsModalLead(lead);
    setInstructionsSuccess('');
    setInstructionsError('');
  };

  // Sincronizar estado cuando las props cambian
  useEffect(() => {
    setBoardColumns(columnas);
  }, [columnas]);

  // Manejador de filtros
  const handleFilterSubmit = (e) => {
    if (e) e.preventDefault();
    router.get(
      '/pipeline',
      {
        search: searchTerm || undefined,
        id_vendedor: selectedVendedor || undefined,
        programa_interes: selectedPrograma || undefined,
      },
      { preserveState: true, replace: true }
    );
  };

  // Drag & Drop Handlers
  const handleDragStart = (e, lead, sourceStageId) => {
    if (isVendedor && lead.id_vendedor !== user.id_usuario) {
      e.preventDefault();
      return;
    }
    setDraggedLead(lead);
    setDragSourceStageId(sourceStageId);
    e.dataTransfer.setData('text/plain', lead.id_lead);
  };

  const handleDragOver = (e, stageId) => {
    e.preventDefault();
    if (dragOverStageId !== stageId) {
      setDragOverStageId(stageId);
    }
  };

  const handleDragLeave = () => {
    setDragOverStageId(null);
  };

  const handleDrop = (e, targetStageId) => {
    e.preventDefault();
    setDragOverStageId(null);

    if (!draggedLead || dragSourceStageId === targetStageId) {
      setDraggedLead(null);
      setDragSourceStageId(null);
      return;
    }

    triggerStageTransition(draggedLead, targetStageId);
    setDraggedLead(null);
    setDragSourceStageId(null);
  };

  // Orquestador de transiciones
  const triggerStageTransition = (lead, targetStageId) => {
    // 0. Regla: No puede avanzar a "En Contacto" o etapas posteriores sin vendedor asignado
    if (targetStageId >= 2 && targetStageId !== 6 && !lead.id_vendedor) {
      alert('[AVISO] Validacion de Proceso Comercial:\n\nNo es posible mover el prospecto a la etapa solicitada porque no tiene un asesor comercial asignado.\n\nAsigne primero un vendedor desde la Bolsa Comun o la ficha del prospecto.');
      return;
    }

    // 1. Regla RF3.3: Marcar como Perdido (etapa 6) exige motivo
    if (targetStageId === 6) {
      setLostModalData({ lead, targetStageId });
      setLostReasonId('');
      setLostComment('');
      setLostError('');
      return;
    }

    // 2. Regla RF3.4: Marcar como Convertido (etapa 5) exige datos de alumno
    if (targetStageId === 5) {
      const needsData =
        !lead.ci || !lead.fecha_nacimiento || !lead.ciudad;

      if (needsData) {
        setConversionModalData({ lead, targetStageId });
        setConversionForm({
          ci: lead.ci || '',
          nombre_completo: lead.nombre_completo || lead.nombre || '',
          fecha_nacimiento: lead.fecha_nacimiento ? lead.fecha_nacimiento.split('T')[0] : '',
          ciudad: lead.ciudad || '',
        });
        setConversionError('');
        return;
      }
    }

    // 3. Regla Promesa de Pago (etapa 4): realizar transición y abrir modal de envío de instrucciones
    if (targetStageId === 4) {
      executeStageChange(lead, targetStageId, {});
      openPaymentInstructions(lead);
      return;
    }

    // 4. Transición ordinaria directa
    executeStageChange(lead, targetStageId, {});
  };

  // Ejecución de la petición con rollback optimista
  const executeStageChange = (lead, targetStageId, payload = {}) => {
    const previousColumns = JSON.parse(JSON.stringify(boardColumns));

    // Actualización visual optimista instantánea
    setBoardColumns((prev) =>
      prev.map((col) => {
        if (col.id_etapa === lead.id_etapa) {
          return { ...col, leads: col.leads.filter((l) => l.id_lead !== lead.id_lead) };
        }
        if (col.id_etapa === targetStageId) {
          return {
            ...col,
            leads: [{ ...lead, id_etapa: targetStageId, ...payload }, ...col.leads],
          };
        }
        return col;
      })
    );

    router.patch(
      `/leads/${lead.id_lead}/etapa`,
      {
        id_etapa: targetStageId,
        ...payload,
      },
      {
        preserveScroll: true,
        onError: (errors) => {
          // Revertir estado visual en caso de error
          setBoardColumns(previousColumns);
          const msg = Object.values(errors)[0] || 'No se pudo mover el prospecto de etapa.';
          alert(msg);
        },
      }
    );
  };

  // Envío del modal de pérdida
  const handleLostSubmit = (e) => {
    e.preventDefault();
    if (!lostReasonId) {
      setLostError('Debes seleccionar obligatoriamente un motivo de pérdida.');
      return;
    }

    const { lead, targetStageId } = lostModalData;
    executeStageChange(lead, targetStageId, {
      id_motivo_perdida: lostReasonId,
      comentario_perdida: lostComment,
    });
    setLostModalData(null);
  };

  // Envío del modal de conversión
  const handleConversionSubmit = (e) => {
    e.preventDefault();
    if (!conversionForm.ci.trim() || !conversionForm.fecha_nacimiento || !conversionForm.ciudad.trim()) {
      setConversionError('Todos los campos marcados con asterisco (*) son obligatorios.');
      return;
    }

    const { lead, targetStageId } = conversionModalData;
    executeStageChange(lead, targetStageId, {
      ...conversionForm,
    });
    setConversionModalData(null);
  };

  // Envío de instrucciones de pago para Etapa 4
  const handleSendPaymentInstructions = async (e) => {
    if (e) e.preventDefault();
    if (!instructionsModalLead) return;

    setSendingInstructions(true);
    setInstructionsError('');
    setInstructionsSuccess('');

    const lead = instructionsModalLead;
    const metodo = instructionsForm.metodo;

    // 1. WhatsApp con mensaje completo y link de seguimiento
    if (metodo === 'whatsapp' || metodo === 'ambos') {
      const trackingUrl = lead.token_seguimiento ? `${window.location.origin}/estado/${lead.token_seguimiento}` : window.location.origin;
      const cleanTel = (lead.telefono || '').replace(/\D/g, '');
      const msg = `Hola ${lead.nombre}, tu postulación a *${instructionsForm.programa}* avanzó a la etapa de Promesa de Pago.\n\n` +
        `*Monto a depositar:* Bs. ${Number(instructionsForm.monto).toFixed(2)}\n\n` +
        `*Datos para transferencia bancaria:*\n` +
        `• Banco: Banco Unión S.A.\n` +
        `• Titular: UNEXO FICCT - UAGRM\n` +
        `• Nro. Cuenta: 1-6102898-0-6\n` +
        `• Tipo: Caja de Ahorros en Bs.\n\n` +
        `Una vez realizado el depósito, envía la foto del comprobante para registrar tu matrícula.\n\n` +
        `Consulta el estado de tu postulación en:\n${trackingUrl}`;
      const waUrl = `https://wa.me/${cleanTel ? '591' + cleanTel.replace(/^591/, '') : ''}?text=${encodeURIComponent(msg)}`;
      window.open(waUrl, '_blank');
    }

    // 2. Correo electrónico vía backend
    if ((metodo === 'correo' || metodo === 'ambos') && lead.correo) {
      try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const res = await fetch(toUrl(`/leads/${lead.id_lead}/enviar-instrucciones-pago`), {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json',
          },
          body: JSON.stringify({
            monto: instructionsForm.monto,
            programa: instructionsForm.programa,
            metodo: instructionsForm.metodo,
          }),
        });

        const data = await res.json();
        if (data.ok) {
          setInstructionsSuccess('Instrucciones registradas y enviadas correctamente.');
        } else {
          setInstructionsError(data.message || 'No se pudo enviar el correo.');
        }
      } catch (err) {
        setInstructionsError('Error al contactar con el servidor.');
      }
    } else if (metodo === 'whatsapp') {
      setInstructionsSuccess('Enlace de WhatsApp generado con éxito.');
    } else if (!lead.correo && metodo === 'correo') {
      setInstructionsError('El prospecto no tiene un correo electrónico registrado.');
    }

    setSendingInstructions(false);
  };

  // Colores temáticos y acentos por etapa comercial
  const getStageBadgeStyle = (stageId) => {
    switch (stageId) {
      case 1: // Nuevo
        return {
          topBorder: 'border-t-4 border-t-blue-500',
          dot: 'bg-blue-500',
          countBadge: 'bg-blue-50 text-blue-700 border-blue-200',
          accent: 'text-blue-700',
        };
      case 2: // En Contacto
        return {
          topBorder: 'border-t-4 border-t-amber-500',
          dot: 'bg-amber-500',
          countBadge: 'bg-amber-50 text-amber-700 border-amber-200',
          accent: 'text-amber-700',
        };
      case 3: // Seguimiento
        return {
          topBorder: 'border-t-4 border-t-purple-500',
          dot: 'bg-purple-500',
          countBadge: 'bg-purple-50 text-purple-700 border-purple-200',
          accent: 'text-purple-700',
        };
      case 4: // Promesa de Pago
        return {
          topBorder: 'border-t-4 border-t-cyan-500',
          dot: 'bg-cyan-500',
          countBadge: 'bg-cyan-50 text-cyan-700 border-cyan-200',
          accent: 'text-cyan-700',
        };
      case 5: // Convertido
        return {
          topBorder: 'border-t-4 border-t-emerald-500',
          dot: 'bg-emerald-500',
          countBadge: 'bg-emerald-50 text-emerald-700 border-emerald-200',
          accent: 'text-emerald-700',
        };
      case 6: // Perdido
        return {
          topBorder: 'border-t-4 border-t-rose-500',
          dot: 'bg-rose-500',
          countBadge: 'bg-rose-50 text-rose-700 border-rose-200',
          accent: 'text-rose-700',
        };
      default:
        return {
          topBorder: 'border-t-4 border-t-slate-400',
          dot: 'bg-slate-400',
          countBadge: 'bg-slate-50 text-slate-700 border-slate-200',
          accent: 'text-slate-700',
        };
    }
  };

  return (
    <AppLayout title="Pipeline Kanban">
      <Head title="Pipeline Comercial (Kanban) - CRM Educativo" />

      <div className="space-y-6">
        {/* Cabecera Uniforme */}
        <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 pb-3 border-b border-slate-200">
          <div className="flex items-center gap-2.5">
            <KanbanIcon className="text-blue-600" size={24} />
            <h1 className="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
              Tablero Pipeline
            </h1>
            <span className="text-xs px-2.5 py-0.5 rounded-full bg-blue-50 text-blue-700 font-semibold border border-blue-200">
              {totalLeads} prospectos
            </span>
          </div>

          <div className="flex flex-wrap items-center gap-2.5">
            {/* Buscador */}
            <form onSubmit={handleFilterSubmit} className="relative flex items-center">
              <Search
                size={16}
                className="absolute left-3 text-[var(--color-secondary)] pointer-events-none"
              />
              <input
                type="text"
                placeholder="Buscar prospecto..."
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                className="pl-9 pr-3 py-2 text-xs bg-[var(--bg-surface)] border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] text-[var(--text-heading)] focus:outline-none focus:border-[var(--color-primary)] w-48 sm:w-56 shadow-2xs"
              />
            </form>

            {/* Filtro por Programa / Módulo de interés */}
            <select
              value={selectedPrograma}
              onChange={(e) => {
                const val = e.target.value;
                setSelectedPrograma(val);
                router.get(
                  '/pipeline',
                  {
                    search: searchTerm || undefined,
                    id_vendedor: selectedVendedor || undefined,
                    programa_interes: val || undefined,
                  },
                  { preserveState: true, replace: true }
                );
              }}
              className="py-2 px-3 text-xs bg-[var(--bg-surface)] border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] text-[var(--text-heading)] focus:outline-none focus:border-[var(--color-primary)] shadow-2xs max-w-[230px]"
            >
              <option value="">Todos los programas / módulos</option>
              <option value="SIN_INTERES">Sin programa asignado</option>
              {programasFiltro.map((p, idx) => (
                <option key={p.value ?? p.key ?? idx} value={p.value ?? p.key}>
                  {p.label} ({p.total_leads})
                </option>
              ))}
            </select>

            {/* Filtro por vendedor (Admin y Coordinador) */}
            {!isVendedor && vendedores.length > 0 && (
              <select
                value={selectedVendedor}
                onChange={(e) => {
                  setSelectedVendedor(e.target.value);
                  router.get(
                    '/pipeline',
                    {
                      search: searchTerm || undefined,
                      id_vendedor: e.target.value || undefined,
                      programa_interes: selectedPrograma || undefined,
                    },
                    { preserveState: true, replace: true }
                  );
                }}
                className="py-2 px-3 text-xs bg-[var(--bg-surface)] border border-[var(--border-color-dark)] rounded-[var(--radius-sm)] text-[var(--text-heading)] focus:outline-none focus:border-[var(--color-primary)] shadow-2xs"
              >
                <option value="">Todos los asesores</option>
                {vendedores.map((v) => (
                  <option key={v.id_usuario} value={v.id_usuario}>
                    {v.nombre_completo}
                  </option>
                ))}
              </select>
            )}

            <Button
              type="button"
              variant="primary"
              onClick={() => router.visit('/leads/create')}
              className="inline-flex items-center gap-1.5 text-xs py-2 px-3 cursor-pointer shadow-xs"
            >
              <Plus size={16} />
              Nuevo Prospecto
            </Button>
          </div>
        </div>

        {/* Tablero Kanban (6 Columnas con scroll horizontal fluido y fondo claro moderno) */}
        <div className="overflow-x-auto pb-4">
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4 min-w-[1280px]">
            {boardColumns.map((columna) => {
              const style = getStageBadgeStyle(columna.id_etapa);
              const isOver = dragOverStageId === columna.id_etapa;

              return (
                <div
                  key={columna.id_etapa}
                  onDragOver={(e) => handleDragOver(e, columna.id_etapa)}
                  onDragLeave={handleDragLeave}
                  onDrop={(e) => handleDrop(e, columna.id_etapa)}
                  className={`flex flex-col bg-slate-100/90 border border-slate-200/90 rounded-2xl transition-all min-h-[580px] max-h-[calc(100vh-210px)] shadow-xs ${
                    isOver
                      ? 'border-blue-500 ring-2 ring-blue-500/20 bg-blue-50/40'
                      : 'border-slate-200/80'
                  }`}
                >
                  {/* Cabecera de Columna Clara con Acento Superior */}
                  <div className={`p-3.5 bg-white border-b border-slate-200 rounded-t-2xl flex items-center justify-between sticky top-0 z-10 shadow-xs ${style.topBorder}`}>
                    <div className="flex items-center gap-2">
                      <span className={`w-2.5 h-2.5 rounded-full ${style.dot}`} />
                      <span className="text-xs font-bold text-slate-900 truncate">
                        {columna.nombre}
                      </span>
                      {columna.id_etapa === 4 && canHandlePayments && (
                        <Link
                          href="/pagos/revision"
                          className="text-cyan-600 hover:text-cyan-700 transition ml-0.5"
                          title="Ir a Cola de Revisión de Pagos"
                        >
                          <ExternalLink size={12} />
                        </Link>
                      )}
                    </div>
                    <span
                      className={`text-[11px] font-bold px-2 py-0.5 rounded-full border shadow-2xs ${style.countBadge}`}
                    >
                      {columna.limitado
                        ? `${columna.leads?.length || 0} / ${columna.total_etapa ?? columna.leads?.length ?? 0}`
                        : columna.leads?.length || 0}
                    </span>
                  </div>

                  {/* Lista de Tarjetas de Prospectos */}
                  <div className="p-2.5 space-y-3 flex-1 overflow-y-auto">
                    {columna.leads?.length === 0 ? (
                      <div className="h-36 flex flex-col items-center justify-center text-center p-4 text-xs text-slate-400 border-2 border-dashed border-slate-200/90 rounded-xl bg-white/50">
                        <span className="font-semibold text-slate-500">Sin prospectos</span>
                        <span className="text-[11px] mt-1 text-slate-400">Arrastra aquí para mover</span>
                      </div>
                    ) : (
                      columna.leads.map((lead) => {
                        const canDrag = !isVendedor || lead.id_vendedor === user?.id_usuario;
                        const cleanPhone = (lead.telefono || '').replace(/\D/g, '');

                        return (
                          <div
                            key={lead.id_lead}
                            draggable={canDrag}
                            onDragStart={(e) => handleDragStart(e, lead, columna.id_etapa)}
                            className={`bg-white border border-slate-200/90 p-3.5 rounded-xl shadow-xs transition-all duration-150 relative group ${
                              canDrag
                                ? 'cursor-grab active:cursor-grabbing hover:shadow-md hover:border-slate-300 hover:-translate-y-0.5'
                                : 'opacity-85 cursor-default'
                            }`}
                          >
                            {/* Nombre del Prospecto y Link a Detalle */}
                            <div className="flex items-start justify-between gap-1.5 mb-2">
                              <Link
                                href={`/leads/${lead.id_lead}`}
                                className="text-xs font-bold text-slate-900 hover:text-blue-600 transition line-clamp-1 flex-1"
                                title={lead.nombre}
                              >
                                {lead.nombre}
                              </Link>
                              <Link
                                href={`/leads/${lead.id_lead}`}
                                title="Ver ficha completa"
                                className="text-slate-400 hover:text-blue-600 opacity-0 group-hover:opacity-100 transition p-0.5"
                              >
                                <ExternalLink size={13} />
                              </Link>
                            </div>

                            {/* Teléfono y WhatsApp rápido */}
                            <div className="flex items-center justify-between text-[11px] text-slate-500 mb-2.5">
                              <span className="flex items-center gap-1 font-mono text-slate-600">
                                <Phone size={12} className="text-slate-400" />
                                {lead.telefono}
                              </span>
                              {cleanPhone && (
                                <a
                                  href={`https://wa.me/591${cleanPhone}?text=Hola%20${encodeURIComponent(
                                    lead.nombre
                                  )},%20te%20escribo%20de%20la%20facultad.`}
                                  target="_blank"
                                  rel="noopener noreferrer"
                                  title="Abrir WhatsApp"
                                  className="text-emerald-600 hover:text-emerald-700 bg-emerald-50 hover:bg-emerald-100 p-1.5 rounded-lg border border-emerald-200/60 shadow-2xs transition"
                                >
                                  <MessageCircle size={13} />
                                </a>
                              )}
                            </div>

                            {/* Intereses / Cursos si existen */}
                            {lead.intereses && lead.intereses.length > 0 && (
                              <div className="mb-2 flex flex-wrap gap-1">
                                {lead.intereses.slice(0, 2).map((item, idx) => (
                                  <span
                                    key={idx}
                                    className="text-[10px] bg-indigo-50 text-indigo-700 border border-indigo-100 px-2 py-0.5 rounded-md font-medium truncate max-w-[170px]"
                                    title={item.nombre_curso}
                                  >
                                    {item.nombre_curso}
                                  </span>
                                ))}
                                {lead.intereses.length > 2 && (
                                  <span className="text-[10px] bg-slate-100 text-slate-600 px-1.5 py-0.5 rounded-md font-medium">
                                    +{lead.intereses.length - 2}
                                  </span>
                                )}
                              </div>
                            )}

                            {/* Canal de Origen */}
                            {lead.origen && (
                              <div className="mb-2.5">
                                <span className="text-[10px] bg-sky-50 text-sky-800 border border-sky-100 px-2 py-0.5 rounded-md font-semibold inline-flex items-center gap-1">
                                  <Share2 size={10} className="text-sky-600" />
                                  {lead.origen.nombre}
                                </span>
                              </div>
                            )}

                            {/* Info de Pérdida en la columna 6 */}
                            {columna.id_etapa === 6 && lead.motivo_perdida && (
                              <div className="mb-2.5 p-2 bg-rose-50 border border-rose-200 rounded-lg text-[10px] text-rose-800">
                                <span className="font-bold block text-[9px] uppercase tracking-wider text-rose-600 mb-0.5">Motivo de descarte:</span>
                                {lead.motivo_perdida.nombre}
                              </div>
                            )}

                            {/* Acciones para Etapa 4 (Promesa de Pago) */}
                            {columna.id_etapa === 4 && (
                              <div className="my-2 flex items-center gap-1.5 w-full">
                                <button
                                  type="button"
                                  onClick={(ev) => {
                                    ev.stopPropagation();
                                    openPaymentInstructions(lead);
                                  }}
                                  className="flex-1 min-w-0 py-1 px-1.5 bg-white hover:bg-sky-50 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 hover:border-sky-300 text-slate-700 dark:text-slate-200 hover:text-sky-700 rounded-md text-[10px] font-semibold flex items-center justify-center gap-1 transition shadow-2xs cursor-pointer truncate"
                                  title="Enviar datos bancarios por WhatsApp o Correo"
                                >
                                  <Send size={11} className="shrink-0 text-sky-600" />
                                  <span className="truncate">Datos</span>
                                </button>
                                {canHandlePayments && (!isVendedor || lead.id_vendedor === user?.id_usuario) && (
                                  <button
                                    type="button"
                                    onClick={(ev) => {
                                      ev.stopPropagation();
                                      setPaymentModalLead({ ...lead, id_etapa: 4 });
                                      setPaymentModalOpen(true);
                                    }}
                                    className="flex-1 min-w-0 py-1 px-1.5 bg-sky-600 hover:bg-sky-700 text-white rounded-md text-[10px] font-semibold flex items-center justify-center gap-1 transition shadow-2xs cursor-pointer truncate"
                                    title="Subir comprobante bancario"
                                  >
                                    <UploadCloud size={11} className="shrink-0 text-white" />
                                    <span className="truncate">Voucher</span>
                                  </button>
                                )}
                              </div>
                            )}

                            {/* Pie de tarjeta: Asesor asignado */}
                            <div className="mt-2.5 pt-2 border-t border-slate-100 flex items-center justify-between text-[11px]">
                              <div className="flex items-center gap-1.5 text-slate-500 truncate">
                                <User size={12} className="text-slate-400" />
                                <span className="truncate font-medium">
                                  {lead.vendedor ? lead.vendedor.nombre_completo : 'Bolsa Común'}
                                </span>
                              </div>
                            </div>
                          </div>
                        );
                      })
                    )}

                    {(columna.id_etapa === 5 || columna.id_etapa === 6) &&
                      (columna.limitado ||
                        (columna.total_etapa ?? 0) > 20 ||
                        (columna.leads?.length || 0) > 0) && (
                        <div className="pt-2 border-t border-slate-200/80 text-center">
                          <Link
                            href={columna.id_etapa === 5 ? '/alumnos' : '/leads/perdidos'}
                            className="inline-flex items-center justify-center gap-1 text-[11px] font-semibold text-blue-700 hover:text-blue-900 hover:underline py-1.5 px-2 rounded-lg hover:bg-white/70 transition"
                          >
                            <span>
                              {columna.limitado || (columna.total_etapa ?? 0) > 20
                                ? columna.id_etapa === 5
                                  ? 'Mostrando los 20 más recientes — Ver todos en Alumnos Convertidos'
                                  : 'Mostrando los 20 más recientes — Ver todos en Leads Perdidos'
                                : columna.id_etapa === 5
                                ? 'Ver todos en Alumnos Convertidos'
                                : 'Ver todos en Leads Perdidos'}
                            </span>
                            <ExternalLink size={11} className="shrink-0" />
                          </Link>
                        </div>
                      )}
                  </div>
                </div>
              );
            })}
          </div>
        </div>

        {/* MODAL RF3.3: Motivo de Pérdida Obligatorio */}
        {lostModalData && (
          <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs animate-in fade-in duration-150">
            <div
              className="w-full max-w-md bg-[var(--bg-surface)] border border-[var(--border-color-light)] shadow-2xl p-6 relative animate-in zoom-in-95 duration-150"
              style={{ borderRadius: 'var(--radius-xl)' }}
            >
              <button
                onClick={() => setLostModalData(null)}
                className="absolute right-4 top-4 text-[var(--color-secondary)] hover:text-[var(--text-heading)] p-1 rounded-full hover:bg-gray-100 transition cursor-pointer"
              >
                <X size={18} />
              </button>

              <div className="flex items-center gap-3 mb-3 text-rose-600">
                <div className="p-2.5 bg-rose-50 border border-rose-100 rounded-full">
                  <XCircle size={22} />
                </div>
                <div>
                  <h3 className="text-base font-bold text-[var(--text-heading)] leading-snug">
                    Marcar Prospecto como Perdido
                  </h3>
                  <p className="text-xs text-[var(--text-muted)]">
                    Prospecto: <strong className="text-[var(--text-heading)]">{lostModalData.lead.nombre}</strong>
                  </p>
                </div>
              </div>

              {lostError && (
                <div className="mb-4 p-3 bg-red-50 border border-red-200 text-red-700 text-xs rounded-[var(--radius-sm)] flex items-center gap-2">
                  <AlertTriangle size={16} className="shrink-0" />
                  <span>{lostError}</span>
                </div>
              )}

              <form onSubmit={handleLostSubmit} className="space-y-4">
                <div>
                  <label className="block text-xs font-semibold text-[var(--text-heading)] mb-1.5">
                    Motivo de Descarte <span className="text-red-500">*</span>
                  </label>
                  <select
                    value={lostReasonId}
                    onChange={(e) => {
                      setLostReasonId(e.target.value);
                      setLostError('');
                    }}
                    className="w-full px-3 py-2 bg-[var(--bg-surface)] border border-[var(--border-color-dark)] text-xs rounded-[var(--radius-sm)] text-[var(--text-heading)] focus:outline-none focus:border-[var(--color-primary)]"
                  >
                    <option value="">-- Selecciona un motivo --</option>
                    {motivosPerdida.map((m) => (
                      <option key={m.id_motivo} value={m.id_motivo}>
                        {m.nombre}
                      </option>
                    ))}
                  </select>
                </div>

                <div>
                  <label className="block text-xs font-semibold text-[var(--text-heading)] mb-1.5">
                    Comentario adicional (opcional)
                  </label>
                  <textarea
                    rows={3}
                    value={lostComment}
                    onChange={(e) => setLostComment(e.target.value)}
                    placeholder="Detalles sobre por qué el prospecto desistió o no continuará..."
                    className="w-full px-3 py-2 bg-[var(--bg-surface)] border border-[var(--border-color-dark)] text-xs rounded-[var(--radius-sm)] text-[var(--text-heading)] focus:outline-none focus:border-[var(--color-primary)] resize-none"
                  />
                </div>

                <div className="flex items-center justify-end gap-2.5 pt-3 border-t border-[var(--border-color-light)]">
                  <Button
                    type="button"
                    variant="ghost"
                    onClick={() => setLostModalData(null)}
                  >
                    Cancelar
                  </Button>
                  <Button
                    type="submit"
                    variant="danger"
                    disabled={!lostReasonId}
                    className="bg-rose-600 hover:bg-rose-700 text-white"
                  >
                    Confirmar Descarte
                  </Button>
                </div>
              </form>
            </div>
          </div>
        )}

        {/* MODAL RF3.4: Validación de Datos de Alumno para Convertido */}
        {conversionModalData && (
          <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs animate-in fade-in duration-150">
            <div
              className="w-full max-w-lg bg-[var(--bg-surface)] border border-[var(--border-color-light)] shadow-2xl p-6 relative animate-in zoom-in-95 duration-150"
              style={{ borderRadius: 'var(--radius-xl)' }}
            >
              <button
                onClick={() => setConversionModalData(null)}
                className="absolute right-4 top-4 text-[var(--color-secondary)] hover:text-[var(--text-heading)] p-1 rounded-full hover:bg-gray-100 transition cursor-pointer"
              >
                <X size={18} />
              </button>

              <div className="flex items-center gap-3 mb-3 text-emerald-600">
                <div className="p-2.5 bg-emerald-50 border border-emerald-100 rounded-full">
                  <CheckCircle2 size={24} />
                </div>
                <div>
                  <h3 className="text-base font-bold text-[var(--text-heading)] leading-snug">
                    Convertir a Alumno Matriculado
                  </h3>
                  <p className="text-xs text-[var(--text-muted)]">
                    Prospecto: <strong className="text-[var(--text-heading)]">{conversionModalData.lead.nombre}</strong>
                  </p>
                </div>
              </div>

              {/* Resumen de Datos Ya Conocidos (Solo Lectura) */}
              <div className="bg-slate-100 dark:bg-slate-800/80 p-3.5 rounded-xl border border-slate-300 dark:border-slate-700 text-xs mb-4 space-y-1.5 shadow-2xs">
                <div className="text-[11px] font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">
                  Datos de contacto registrados (Solo lectura)
                </div>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-slate-800 dark:text-slate-200">
                  <div>
                    <span className="font-semibold text-slate-600 dark:text-slate-400">Nombre:</span>{' '}
                    <strong className="font-bold text-slate-900 dark:text-slate-100">{conversionModalData.lead.nombre}</strong>
                  </div>
                  <div>
                    <span className="font-semibold text-slate-600 dark:text-slate-400">Teléfono:</span>{' '}
                    <strong className="font-bold text-slate-900 dark:text-slate-100">{conversionModalData.lead.telefono || 'Sin teléfono'}</strong>
                  </div>
                  <div className="sm:col-span-2">
                    <span className="font-semibold text-slate-600 dark:text-slate-400">Correo:</span>{' '}
                    <strong className="font-bold text-slate-900 dark:text-slate-100">{conversionModalData.lead.correo || 'Sin correo'}</strong>
                  </div>
                </div>
              </div>

              {conversionError && (
                <div className="mb-4 p-3 bg-red-50 border border-red-200 text-red-700 text-xs rounded-[var(--radius-sm)] flex items-center gap-2">
                  <AlertTriangle size={16} className="shrink-0" />
                  <span>{conversionError}</span>
                </div>
              )}

              <form onSubmit={handleConversionSubmit} className="space-y-3.5">
                <div className="text-[11px] font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider">
                  Datos académicos requeridos para formalizar matrícula:
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div>
                    <label className="block text-xs font-semibold text-[var(--text-heading)] mb-1">
                      Cédula de Identidad (CI) <span className="text-red-500">*</span>
                    </label>
                    <input
                      type="text"
                      placeholder="Ej. 8765432"
                      value={conversionForm.ci}
                      onChange={(e) =>
                        setConversionForm({ ...conversionForm, ci: e.target.value })
                      }
                      className="w-full px-3 py-2 bg-[var(--bg-surface)] border border-[var(--border-color-dark)] text-xs rounded-[var(--radius-sm)] text-[var(--text-heading)] focus:outline-none focus:border-[var(--color-primary)]"
                      required
                    />
                  </div>

                  <div>
                    <label className="block text-xs font-semibold text-[var(--text-heading)] mb-1">
                      Fecha de Nacimiento <span className="text-red-500">*</span>
                    </label>
                    <input
                      type="date"
                      value={conversionForm.fecha_nacimiento}
                      onChange={(e) =>
                        setConversionForm({
                          ...conversionForm,
                          fecha_nacimiento: e.target.value,
                        })
                      }
                      className="w-full px-3 py-2 bg-[var(--bg-surface)] border border-[var(--border-color-dark)] text-xs rounded-[var(--radius-sm)] text-[var(--text-heading)] focus:outline-none focus:border-[var(--color-primary)]"
                      required
                    />
                  </div>
                </div>

                <div>
                  <label className="block text-xs font-semibold text-[var(--text-heading)] mb-1">
                    Ciudad de Expedición / Residencia <span className="text-red-500">*</span>
                  </label>
                  <input
                    type="text"
                    placeholder="Ej. Santa Cruz de la Sierra"
                    value={conversionForm.ciudad}
                    onChange={(e) =>
                      setConversionForm({ ...conversionForm, ciudad: e.target.value })
                    }
                    className="w-full px-3 py-2 bg-[var(--bg-surface)] border border-[var(--border-color-dark)] text-xs rounded-[var(--radius-sm)] text-[var(--text-heading)] focus:outline-none focus:border-[var(--color-primary)]"
                    required
                  />
                </div>

                <div className="flex items-center justify-end gap-2.5 pt-3 border-t border-[var(--border-color-light)]">
                  <Button
                    type="button"
                    variant="ghost"
                    onClick={() => setConversionModalData(null)}
                  >
                    Cancelar
                  </Button>
                  <Button
                    type="submit"
                    variant="primary"
                    className="bg-emerald-600 hover:bg-emerald-700 text-white"
                  >
                    Guardar y Convertir a Alumno
                  </Button>
                </div>
              </form>
            </div>
          </div>
        )}

        {/* MODAL RF4.1: Subir Comprobante de Pago Enriquecido */}
        {paymentModalLead && (
          <PaymentUploadModal
            isOpen={paymentModalOpen}
            onClose={() => {
              setPaymentModalOpen(false);
              setPaymentModalLead(null);
            }}
            lead={paymentModalLead}
            catalogo={catalogo}
            onSuccess={() => {
              setPaymentModalOpen(false);
              setPaymentModalLead(null);
              router.reload({ only: ['columnas'] });
            }}
          />
        )}

        {/* MODAL ETAPA 4: Enviar Datos de Pago (WhatsApp y Correo) */}
        {instructionsModalLead && (
          <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs animate-in fade-in duration-150">
            <div
              className="w-full max-w-lg bg-[var(--bg-surface)] border border-[var(--border-color-light)] shadow-2xl p-6 relative animate-in zoom-in-95 duration-150"
              style={{ borderRadius: 'var(--radius-xl)' }}
            >
              <button
                onClick={() => setInstructionsModalLead(null)}
                className="absolute right-4 top-4 text-[var(--color-secondary)] hover:text-[var(--text-heading)] p-1 rounded-full hover:bg-gray-100 transition cursor-pointer"
              >
                <X size={18} />
              </button>

              <div className="flex items-center gap-3 mb-4">
                <div className="p-2.5 bg-sky-50 dark:bg-sky-950/40 border border-sky-200/80 dark:border-sky-800/50 rounded-full text-sky-700 dark:text-sky-300">
                  <Building2 size={22} />
                </div>
                <div>
                  <h3 className="text-base font-bold text-[var(--text-heading)] leading-snug">
                    Instrucciones de Pago — Promesa de Pago
                  </h3>
                  <p className="text-xs text-[var(--text-muted)]">
                    Prospecto: <strong className="text-[var(--text-heading)]">{instructionsModalLead.nombre}</strong>
                  </p>
                </div>
              </div>

              {instructionsSuccess && (
                <div className="mb-4 p-3 bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs rounded-[var(--radius-sm)] flex items-center gap-2">
                  <CheckCircle2 size={16} className="shrink-0 text-emerald-600" />
                  <span>{instructionsSuccess}</span>
                </div>
              )}

              {instructionsError && (
                <div className="mb-4 p-3 bg-red-50 border border-red-200 text-red-700 text-xs rounded-[var(--radius-sm)] flex items-center gap-2">
                  <AlertTriangle size={16} className="shrink-0" />
                  <span>{instructionsError}</span>
                </div>
              )}

              {/* Tarjeta con los datos bancarios oficiales ya configurados */}
              <div className="p-4 bg-slate-50 rounded-xl border border-slate-300 text-xs mb-4 shadow-sm">
                <div className="flex items-center justify-between pb-2 mb-2.5 border-b border-slate-200">
                  <span className="font-extrabold text-[11px] uppercase tracking-wider text-slate-900 inline-flex items-center gap-1.5">
                    <Building2 size={14} className="text-slate-800" />
                    Cuenta Oficial para Transferencia
                  </span>
                  <span className="text-[10px] font-bold bg-emerald-100 text-emerald-900 border border-emerald-300 px-2.5 py-0.5 rounded-full">
                    Activa
                  </span>
                </div>
                
                <div className="grid grid-cols-2 gap-x-4 gap-y-2.5">
                  <div>
                    <span className="text-[11px] font-bold text-slate-800 block">Banco:</span>
                    <span className="font-extrabold text-black text-sm block">Banco Unión S.A.</span>
                  </div>
                  <div>
                    <span className="text-[11px] font-bold text-slate-800 block">Tipo de Cuenta:</span>
                    <span className="font-bold text-black text-sm block">Caja de Ahorros (Bs.)</span>
                  </div>
                  <div className="col-span-2 pt-1 border-t border-slate-200">
                    <span className="text-[11px] font-bold text-slate-800 block">Titular:</span>
                    <span className="font-extrabold text-black text-sm block">UNEXO FICCT - UAGRM</span>
                  </div>
                  <div className="col-span-2 pt-1">
                    <span className="text-[11px] font-bold text-slate-800 block mb-1">Número de Cuenta Oficial:</span>
                    <div className="flex items-center justify-between bg-white border-2 border-slate-400 rounded-lg px-3.5 py-2.5 shadow-xs">
                      <span className="font-mono font-black text-base text-black tracking-wider">
                        1-6102898-0-6
                      </span>
                      <span className="text-xs font-bold text-slate-700 uppercase tracking-wider">
                        Bolivia (Bs.)
                      </span>
                    </div>
                  </div>
                </div>
              </div>

              <form onSubmit={handleSendPaymentInstructions} className="space-y-3.5">
                <div>
                  <label className="block text-xs font-semibold text-[var(--text-heading)] mb-1">
                    Programa / Módulo de Interés
                  </label>
                  <input
                    type="text"
                    value={instructionsForm.programa}
                    onChange={(e) => setInstructionsForm({ ...instructionsForm, programa: e.target.value })}
                    className="w-full px-3 py-2 bg-[var(--bg-surface)] border border-[var(--border-color-dark)] text-xs rounded-[var(--radius-sm)] text-[var(--text-heading)] focus:outline-none focus:border-[var(--color-primary)]"
                    required
                  />
                </div>

                <div>
                  <label className="block text-xs font-semibold text-[var(--text-heading)] mb-1">
                    Monto a Depositar (Bs.)
                  </label>
                  <input
                    type="number"
                    step="0.01"
                    min="1"
                    value={instructionsForm.monto}
                    onChange={(e) => setInstructionsForm({ ...instructionsForm, monto: e.target.value })}
                    className="w-full px-3 py-2 bg-[var(--bg-surface)] border border-[var(--border-color-dark)] text-xs rounded-[var(--radius-sm)] text-[var(--text-heading)] font-mono font-bold focus:outline-none focus:border-[var(--color-primary)]"
                    required
                  />
                </div>

                <div>
                  <label className="block text-xs font-semibold text-[var(--text-heading)] mb-1.5">
                    Canal de Envío
                  </label>
                  <div className="grid grid-cols-3 gap-2">
                    <label className={`p-2.5 rounded-lg border text-xs font-medium cursor-pointer flex flex-col items-center gap-1 transition ${
                      instructionsForm.metodo === 'ambos' ? 'bg-blue-50 border-blue-300 text-blue-900 font-bold' : 'border-slate-200 hover:bg-slate-50'
                    }`}>
                      <input
                        type="radio"
                        name="metodoEnvio"
                        value="ambos"
                        checked={instructionsForm.metodo === 'ambos'}
                        onChange={(e) => setInstructionsForm({ ...instructionsForm, metodo: e.target.value })}
                        className="sr-only"
                      />
                      <div className="flex items-center gap-1">
                        <MessageCircle size={14} className="text-emerald-600" />
                        <Mail size={14} className="text-blue-600" />
                      </div>
                      <span className="text-[11px]">Ambos</span>
                    </label>

                    <label className={`p-2.5 rounded-lg border text-xs font-medium cursor-pointer flex flex-col items-center gap-1 transition ${
                      instructionsForm.metodo === 'whatsapp' ? 'bg-emerald-50 border-emerald-300 text-emerald-900 font-bold' : 'border-slate-200 hover:bg-slate-50'
                    }`}>
                      <input
                        type="radio"
                        name="metodoEnvio"
                        value="whatsapp"
                        checked={instructionsForm.metodo === 'whatsapp'}
                        onChange={(e) => setInstructionsForm({ ...instructionsForm, metodo: e.target.value })}
                        className="sr-only"
                      />
                      <MessageCircle size={14} className="text-emerald-600" />
                      <span className="text-[11px]">WhatsApp</span>
                    </label>

                    <label className={`p-2.5 rounded-lg border text-xs font-medium cursor-pointer flex flex-col items-center gap-1 transition ${
                      instructionsForm.metodo === 'correo' ? 'bg-blue-50 border-blue-300 text-blue-900 font-bold' : 'border-slate-200 hover:bg-slate-50'
                    }`}>
                      <input
                        type="radio"
                        name="metodoEnvio"
                        value="correo"
                        checked={instructionsForm.metodo === 'correo'}
                        onChange={(e) => setInstructionsForm({ ...instructionsForm, metodo: e.target.value })}
                        className="sr-only"
                      />
                      <Mail size={14} className="text-blue-600" />
                      <span className="text-[11px]">Correo</span>
                    </label>
                  </div>
                </div>

                <div className="flex items-center justify-end gap-2.5 pt-3 border-t border-[var(--border-color-light)]">
                  <Button
                    type="button"
                    variant="ghost"
                    onClick={() => setInstructionsModalLead(null)}
                  >
                    Cerrar
                  </Button>
                  <Button
                    type="submit"
                    variant="primary"
                    disabled={sendingInstructions}
                    className="bg-sky-600 hover:bg-sky-700 text-white flex items-center gap-1.5 cursor-pointer shadow-xs"
                  >
                    <Send size={14} />
                    <span>{sendingInstructions ? 'Enviando...' : 'Enviar Instrucciones'}</span>
                  </Button>
                </div>
              </form>
            </div>
          </div>
        )}
      </div>
    </AppLayout>
  );
}
