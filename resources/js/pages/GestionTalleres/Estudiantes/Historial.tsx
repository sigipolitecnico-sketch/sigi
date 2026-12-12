import {
    ModuloClave,
    SigiButton,
    SigiCodeBadge,
    SigiEmptyRow,
    SigiInput,
    SigiLayout,
    SigiMetricRow,
    SigiModal,
    SigiPageHeader,
    SigiSelect,
    SigiStatusText,
    SigiTable,
    SigiTd,
    SigiTextarea,
    SigiTh,
    SigiThead,
} from '@/components/sigi';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { DestinatarioWhatsapp, ModalRecordatorioWhatsapp } from '@/modules/GestionTalleres/components/ModalRecordatorioWhatsapp';
import { AnioResumen, FichaHistoricaData, GradoOpcion, TallerResumen } from '@/modules/GestionTalleres/types/talleres';
import { Link, useForm } from '@inertiajs/react';
import { Ban, Download, Edit3, ExternalLink, MessageSquareShare, PlusCircle, Undo2, UserPlus } from 'lucide-react';
import { FormEvent, Fragment, useState } from 'react';

interface HistorialProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    ficha: FichaHistoricaData;
    grados?: GradoOpcion[];
    talleresActivos?: TallerResumen[];
    fechaHoy?: string;
}

export default function Historial({
    moduloActual,
    anioSeleccionado,
    ficha,
    grados = [],
    talleresActivos = [],
    fechaHoy = new Date().toISOString().slice(0, 10),
}: HistorialProps) {
    const { can, puedeEditarAnio } = useSigiPermisos();
    const { estudiante, apoderado, totales, periodos, comunicaciones } = ficha;
    const [destinatarioWa, setDestinatarioWa] = useState<DestinatarioWhatsapp | null>(null);
    const [modalAnioAnterior, setModalAnioAnterior] = useState(false);
    const [pagoEditandoId, setPagoEditandoId] = useState<number | null>(null);

    const editable = puedeEditarAnio(false);
    const puedeWhatsapp = editable && can('talleres.whatsapp');
    const puedeRegistrarAnioAnterior = editable && can('talleres.pagos.registrar') && (can('talleres.ver_todos') || can('talleres.ficha_deudas'));
    // Solo la Subdirectora edita pagos de años anteriores
    const puedeEditarAnioAnterior = can('talleres.pagos.registrar') && can('talleres.ver_todos');

    // Solo la Subdirectora registra devoluciones de dinero
    const puedeDevolver = can('talleres.pagos.devolver');
    const [pagoDevolucion, setPagoDevolucion] = useState<{ id: number; concepto: string; pagado: number } | null>(null);
    const formDevolucion = useForm<{ monto: string; fecha: string; motivo: string; sigue_debiendo: '' | '1' | '0'; constancia: File | null }>({
        monto: '',
        fecha: '',
        motivo: '',
        sigue_debiendo: '',
        constancia: null,
    });

    const formAnterior = useForm<{
        anio_correspondiente: string;
        grado_correspondiente_id: string;
        taller_correspondiente_id: string;
        concepto_nombre: string;
        monto_cuota: string;
        monto_pagado: string;
        voucher_fecha: string;
        voucher_numero: string;
        nota: string;
        cuenta_en_estadisticas: '' | '1' | '0';
        evidencia: File | null;
    }>({
        anio_correspondiente: String(anioSeleccionado.anio - 1),
        grado_correspondiente_id: grados[0]?.id ? String(grados[0].id) : '',
        taller_correspondiente_id: '',
        concepto_nombre: '',
        monto_cuota: '',
        monto_pagado: '',
        voucher_fecha: fechaHoy,
        voucher_numero: '',
        nota: '',
        cuenta_en_estadisticas: '',
        evidencia: null,
    });

    const abrirModalPagoAnterior = () => {
        formAnterior.clearErrors();
        formAnterior.setData({
            anio_correspondiente: String(anioSeleccionado.anio - 1),
            grado_correspondiente_id: grados[0]?.id ? String(grados[0].id) : '',
            taller_correspondiente_id: '',
            concepto_nombre: '',
            monto_cuota: '',
            monto_pagado: '',
            voucher_fecha: fechaHoy,
            voucher_numero: '',
            nota: '',
            cuenta_en_estadisticas: '',
            evidencia: null,
        });
        setPagoEditandoId(null);
        setModalAnioAnterior(true);
    };

    const abrirEditarPagoAnterior = (p: (typeof periodos)[number]['pagos'][number]) => {
        formAnterior.clearErrors();
        formAnterior.setData({
            anio_correspondiente: String(p.anio_correspondiente ?? anioSeleccionado.anio - 1),
            grado_correspondiente_id: p.grado_correspondiente_id ? String(p.grado_correspondiente_id) : '',
            taller_correspondiente_id: p.taller_correspondiente_id ? String(p.taller_correspondiente_id) : '',
            concepto_nombre: p.concepto,
            monto_cuota: String(p.monto),
            monto_pagado: String(p.monto_pagado ?? 0),
            voucher_fecha: p.voucher_fecha ?? '',
            voucher_numero: p.voucher_numero ?? '',
            nota: p.nota ?? '',
            cuenta_en_estadisticas: p.cuenta_en_estadisticas === false ? '0' : '1',
            evidencia: null,
        });
        setPagoEditandoId(p.id);
        setModalAnioAnterior(true);
    };

    const [cuotaAnular, setCuotaAnular] = useState<{ id: number; concepto: string } | null>(null);
    const formAnular = useForm<{ motivo: string }>({ motivo: '' });
    const abrirAnular = (p: (typeof periodos)[number]['pagos'][number]) => {
        formAnular.reset();
        formAnular.clearErrors();
        setCuotaAnular({ id: p.id, concepto: p.concepto });
    };
    const guardarAnulacion = (e: FormEvent) => {
        e.preventDefault();
        if (cuotaAnular === null) return;
        formAnular.post(route('talleres.pagos-anteriores.anular', cuotaAnular.id), { preserveScroll: true, onSuccess: () => setCuotaAnular(null) });
    };

    const abrirDevolucion = (p: (typeof periodos)[number]['pagos'][number]) => {
        const pagado = Number(p.monto_pagado ?? p.monto);
        formDevolucion.clearErrors();
        formDevolucion.setData({ monto: pagado.toFixed(2), fecha: fechaHoy, motivo: '', sigue_debiendo: '', constancia: null });
        setPagoDevolucion({ id: p.id, concepto: p.concepto, pagado });
    };

    const guardarDevolucion = (e: FormEvent) => {
        e.preventDefault();
        if (pagoDevolucion === null) return;
        if (formDevolucion.data.sigue_debiendo === '') {
            formDevolucion.setError('sigue_debiendo', 'Elija si el alumno sigue debiendo la cuota.');
            return;
        }
        formDevolucion.post(route('talleres.pagos.devolucion', pagoDevolucion.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setPagoDevolucion(null),
        });
    };

    const guardarPagoAnterior = (e: FormEvent) => {
        e.preventDefault();
        if (formAnterior.data.cuenta_en_estadisticas === '') {
            formAnterior.setError('cuenta_en_estadisticas', 'Elija si este pago cuenta o no en las estadísticas del año.');
            return;
        }
        const opciones = { forceFormData: true, preserveScroll: true, onSuccess: () => setModalAnioAnterior(false) };
        if (pagoEditandoId !== null) {
            formAnterior.transform((d) => ({ ...d, _method: 'put' }));
            formAnterior.post(route('talleres.pagos-anteriores.update', pagoEditandoId), opciones);
        } else {
            formAnterior.transform((d) => d);
            formAnterior.post(route('talleres.estudiantes.pagos-anteriores.store', estudiante.id), opciones);
        }
    };

    const ultimoPeriodo = periodos[0];
    const conceptosAdeudadosUltimo = ultimoPeriodo
        ? ultimoPeriodo.pagos
              .filter((p) => p.estado === 'deuda' || p.estado === 'parcial')
              .map((p) => (p.estado === 'parcial' ? `${p.concepto} (Pago parcial · Saldo: S/ ${p.saldo_pendiente.toFixed(2)})` : p.concepto))
        : [];

    return (
        <SigiLayout title={estudiante.nombre_completo} moduloActual={moduloActual} esModuloAnual>
            <SigiPageHeader
                backHref={route('talleres.index')}
                backLabel="Inicio de Talleres"
                title={estudiante.nombre_completo}
                actions={
                    <>
                        {puedeRegistrarAnioAnterior && grados.length > 0 && (
                            <SigiButton variant="secondary" icon={PlusCircle} onClick={abrirModalPagoAnterior}>
                                Pago de año anterior
                            </SigiButton>
                        )}
                        {puedeWhatsapp && (
                            <SigiButton
                                variant="secondary"
                                icon={MessageSquareShare}
                                onClick={() =>
                                    setDestinatarioWa({
                                        estudiante_id: estudiante.id,
                                        nombre_completo: estudiante.nombre_completo,
                                        grado: ultimoPeriodo?.grado ?? '—',
                                        seccion: ultimoPeriodo?.seccion ?? '',
                                        taller_nombre: ultimoPeriodo?.taller_nombre ?? 'Taller',
                                        conceptos_resumen: conceptosAdeudadosUltimo.join(', '),
                                        monto_pendiente: totales.total_deuda,
                                        apoderado_nombre: apoderado?.apoderado ?? null,
                                        apoderado_telefono: apoderado?.telefono ?? null,
                                        comunicaciones_count: comunicaciones.length,
                                    })
                                }
                            >
                                WhatsApp
                            </SigiButton>
                        )}
                        <a href={route('talleres.estudiantes.ficha-deudas', estudiante.id)}>
                            <SigiButton variant="primary" icon={Download}>
                                Ficha PDF
                            </SigiButton>
                        </a>
                    </>
                }
            />

            {(estudiante.numero_documento || estudiante.codigo_siagie || apoderado?.apoderado) && (
                <div className="flex flex-wrap items-center gap-2">
                    {estudiante.numero_documento && (
                        <SigiCodeBadge>
                            {(estudiante.tipo_documento ?? 'DOC').toUpperCase()} {estudiante.numero_documento}
                        </SigiCodeBadge>
                    )}
                    {estudiante.codigo_siagie && <SigiCodeBadge>SIAGIE {estudiante.codigo_siagie}</SigiCodeBadge>}
                    {apoderado?.apoderado && (
                        <span className="bg-tint text-mute rounded-[5px] px-2.5 py-0.5 text-[12px]">
                            Apoderado: <strong className="text-ink font-medium">{apoderado.apoderado}</strong>
                            {apoderado.telefono ? ` · ${apoderado.telefono}` : ''}
                        </span>
                    )}
                </div>
            )}

            <SigiMetricRow
                items={[
                    {
                        label: 'Años registrados',
                        value: totales.anios_cursados,
                        tone: 'info',
                    },
                    {
                        label: 'Total pagado',
                        value: `S/ ${totales.total_pagado.toFixed(2)}`,
                        tone: 'ok',
                    },
                    {
                        label: 'Comunicaciones',
                        value: totales.comunicaciones_registradas,
                        tone: 'default',
                    },
                ]}
            />

            <section className="space-y-5">
                {periodos.length === 0 ? (
                    <div className="border-line bg-surface flex flex-wrap items-center justify-between gap-3 rounded-xl border p-5">
                        <span className="text-mute text-[14px]">Sin inscripciones ni pagos históricos registrados.</span>
                        {editable && can('talleres.asignar_taller') && (
                            <Link href={route('talleres.asignacion.index')}>
                                <SigiButton variant="secondary" icon={UserPlus}>
                                    Asignar taller
                                </SigiButton>
                            </Link>
                        )}
                    </div>
                ) : (
                    periodos.map((per) => (
                        <div key={`${per.anio}-${per.taller_codigo}`} className="border-line bg-surface space-y-4 rounded-xl border p-5">
                            <div className="border-line flex flex-wrap items-center justify-between gap-3 border-b pb-3">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="text-ink text-[16px] font-semibold tracking-tight">Año {per.anio}</h2>
                                    <SigiCodeBadge>
                                        {per.grado}
                                        {per.seccion && per.seccion !== '—' ? ` ${per.seccion}` : ''}
                                    </SigiCodeBadge>
                                    <SigiCodeBadge>
                                        {per.taller_codigo} · {per.taller_nombre}
                                    </SigiCodeBadge>
                                    <SigiStatusText tone={per.estado_anio === 'activo' ? 'ok' : 'neutral'}>{per.estado_anio}</SigiStatusText>
                                </div>
                                <div className="text-ink font-mono text-[13px] font-medium">Pagado: S/ {per.pagado_anio.toFixed(2)}</div>
                            </div>

                            <SigiTable>
                                <SigiThead>
                                    <tr>
                                        <SigiTh>Concepto</SigiTh>
                                        <SigiTh className="text-right">Monto</SigiTh>
                                        <SigiTh>Estado</SigiTh>
                                        <SigiTh>Recibo / Fecha</SigiTh>
                                        <SigiTh className="text-right">Voucher / Acciones</SigiTh>
                                    </tr>
                                </SigiThead>
                                <tbody>
                                    {per.pagos.length === 0 ? (
                                        <SigiEmptyRow colSpan={5}>Sin conceptos de pago.</SigiEmptyRow>
                                    ) : (
                                        per.pagos.map((p) => (
                                            <Fragment key={p.id}>
                                                <tr className="hover:bg-tint/50">
                                                    <SigiTd>
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <p className="text-ink font-medium">{p.concepto}</p>
                                                            {p.es_pago_anio_anterior && p.anio_recaudacion && (
                                                                <SigiCodeBadge>Regularizado en {p.anio_recaudacion}</SigiCodeBadge>
                                                            )}
                                                            {p.es_pago_anio_anterior && p.cuenta_en_estadisticas === false && (
                                                                <SigiCodeBadge>No cuenta en estadísticas</SigiCodeBadge>
                                                            )}
                                                        </div>
                                                        {p.taller_concepto !== per.taller_nombre && (
                                                            <p className="text-mute text-[12px]">{p.taller_concepto}</p>
                                                        )}
                                                        {p.nota && <p className="text-mute text-[12px]">{p.nota}</p>}
                                                    </SigiTd>
                                                    <SigiTd className="text-right font-mono text-[13px]">
                                                        <p className="text-ink">S/ {(p.monto_pagado ?? p.monto).toFixed(2)}</p>
                                                        {p.estado === 'parcial' && (
                                                            <p className="text-mute mt-0.5 text-[11px]">de S/ {p.monto.toFixed(2)}</p>
                                                        )}
                                                    </SigiTd>
                                                    <SigiTd>
                                                        {p.estado === 'pagado' ? (
                                                            <div>
                                                                <SigiStatusText tone="ok">Pagó</SigiStatusText>
                                                                {p.regularizado_en_anio_cerrado && (
                                                                    <p className="text-pend mt-0.5 text-[11px]">Año cerrado</p>
                                                                )}
                                                            </div>
                                                        ) : p.estado === 'anulado' ? (
                                                            <div>
                                                                <SigiStatusText tone="neutral">Anulada</SigiStatusText>
                                                                {p.motivo_anulacion && (
                                                                    <p className="text-mute mt-0.5 max-w-[240px] text-[11px]">
                                                                        {p.anulado_en} · {p.motivo_anulacion}
                                                                    </p>
                                                                )}
                                                            </div>
                                                        ) : p.estado === 'parcial' ? (
                                                            <SigiStatusText tone="pendiente">Pago parcial</SigiStatusText>
                                                        ) : (
                                                            <SigiStatusText tone="neutral">Sin registro</SigiStatusText>
                                                        )}
                                                    </SigiTd>
                                                    <SigiTd className="text-mute text-[13px]">
                                                        {p.voucher_numero ? <SigiCodeBadge>{p.voucher_numero}</SigiCodeBadge> : <span>—</span>}
                                                        {p.voucher_fecha && <span className="ml-2">{p.voucher_fecha}</span>}
                                                    </SigiTd>
                                                    <SigiTd className="text-right">
                                                        {p.es_pago_anio_anterior &&
                                                            puedeEditarAnioAnterior &&
                                                            p.anio_recaudacion_abierto &&
                                                            p.estado !== 'anulado' && (
                                                                <>
                                                                    <SigiButton
                                                                        variant="ghost"
                                                                        icon={Edit3}
                                                                        onClick={() => abrirEditarPagoAnterior(p)}
                                                                    >
                                                                        Editar
                                                                    </SigiButton>
                                                                    <SigiButton variant="ghost" icon={Ban} onClick={() => abrirAnular(p)}>
                                                                        Anular
                                                                    </SigiButton>
                                                                </>
                                                            )}
                                                        {p.tiene_evidencia ? (
                                                            <a href={route('talleres.pagos.evidencia', p.id)} target="_blank" rel="noreferrer">
                                                                <SigiButton variant="ghost" icon={ExternalLink}>
                                                                    Voucher
                                                                </SigiButton>
                                                            </a>
                                                        ) : (
                                                            <span className="text-mute text-[12px]">—</span>
                                                        )}
                                                        {puedeDevolver &&
                                                            (!p.es_pago_anio_anterior || p.anio_recaudacion_abierto) &&
                                                            (p.estado === 'pagado' || p.estado === 'parcial') &&
                                                            (p.monto_pagado ?? p.monto) > 0 && (
                                                                <SigiButton variant="ghost" icon={Undo2} onClick={() => abrirDevolucion(p)}>
                                                                    Devolución
                                                                </SigiButton>
                                                            )}
                                                    </SigiTd>
                                                </tr>
                                                {(p.devoluciones ?? []).map((d) => (
                                                    <tr key={`dev-${d.id}`} className="bg-tint/40">
                                                        <SigiTd colSpan={5} className="text-[13px]">
                                                            <span className="text-debt font-medium">Devolución S/ {d.monto.toFixed(2)}</span>
                                                            <span className="text-mute">
                                                                {' '}
                                                                · {d.fecha ?? '—'} · {d.motivo} ·{' '}
                                                                {d.sigue_debiendo ? 'la cuota vuelve a quedar pendiente' : 'la cuota quedó cerrada'}
                                                            </span>
                                                            {d.tiene_constancia && (
                                                                <a
                                                                    className="text-wine ml-2 underline"
                                                                    href={route('talleres.devoluciones.constancia', d.id)}
                                                                    target="_blank"
                                                                    rel="noreferrer"
                                                                >
                                                                    Ver constancia
                                                                </a>
                                                            )}
                                                        </SigiTd>
                                                    </tr>
                                                ))}
                                            </Fragment>
                                        ))
                                    )}
                                </tbody>
                            </SigiTable>

                            {per.cambios.length > 0 && (
                                <div className="border-line bg-page rounded-lg border p-3.5 text-[13px]">
                                    <p className="text-ink font-medium">Cambios de taller</p>
                                    <ul className="text-mute mt-1.5 space-y-1">
                                        {per.cambios.map((cb, idx) => (
                                            <li key={idx}>
                                                <span className="font-mono text-[12px]">{cb.fecha_cambio ?? '—'}</span>: {cb.origen} →{' '}
                                                <strong className="text-ink">{cb.destino}</strong> — {cb.motivo}
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                        </div>
                    ))
                )}
            </section>

            <section className="space-y-3">
                <h2 className="text-ink text-[16px] font-semibold tracking-tight">Comunicaciones ({comunicaciones.length})</h2>
                <SigiTable>
                    <SigiThead>
                        <tr>
                            <SigiTh>Fecha</SigiTh>
                            <SigiTh>Año</SigiTh>
                            <SigiTh>Teléfono</SigiTh>
                            <SigiTh>Mensaje</SigiTh>
                        </tr>
                    </SigiThead>
                    <tbody>
                        {comunicaciones.length === 0 ? (
                            <SigiEmptyRow colSpan={4}>Sin comunicaciones registradas.</SigiEmptyRow>
                        ) : (
                            comunicaciones.map((c) => (
                                <tr key={c.id} className="hover:bg-tint/50">
                                    <SigiTd className="text-mute font-mono text-[12px]">{c.enviada_en ?? '—'}</SigiTd>
                                    <SigiTd className="font-mono text-[12px]">{c.anio ?? '—'}</SigiTd>
                                    <SigiTd className="font-mono text-[12px]">{c.telefono_destino}</SigiTd>
                                    <SigiTd>
                                        <p className="text-ink text-[13px] font-medium">{c.asunto}</p>
                                        <p className="text-mute mt-0.5 text-[12px]">{c.mensaje}</p>
                                    </SigiTd>
                                </tr>
                            ))
                        )}
                    </tbody>
                </SigiTable>
            </section>

            {/* Modal de anulación de cuota de año anterior (solo Subdirectora) */}
            <SigiModal
                open={cuotaAnular !== null}
                onClose={() => setCuotaAnular(null)}
                title="Anular cuota de año anterior"
                subtitle={cuotaAnular ? `${estudiante.nombre_completo} · ${cuotaAnular.concepto}` : ''}
                maxWidthClass="max-w-lg"
                footer={
                    <>
                        <SigiButton variant="secondary" onClick={() => setCuotaAnular(null)}>
                            Cancelar
                        </SigiButton>
                        <SigiButton type="submit" form="form-anular-cuota" variant="primary" loading={formAnular.processing}>
                            Anular cuota
                        </SigiButton>
                    </>
                }
            >
                <form id="form-anular-cuota" onSubmit={guardarAnulacion} className="space-y-3">
                    <p className="text-mute text-[13px]">
                        Úselo solo si esta cuota se registró por error (por ejemplo, el alumno no estaba en el colegio ese año). No se borra: queda en
                        el historial como «Anulada» con su motivo, y deja de figurar en Deudores y en la recaudación. No se puede deshacer.
                    </p>
                    <SigiTextarea
                        label="Motivo *"
                        rows={2}
                        value={formAnular.data.motivo}
                        onChange={(e) => formAnular.setData('motivo', e.target.value)}
                        error={formAnular.errors.motivo ?? (formAnular.errors as Record<string, string>).pago}
                        required
                    />
                </form>
            </SigiModal>

            {/* Modal de devolución de dinero (solo Subdirectora) */}
            <SigiModal
                open={pagoDevolucion !== null}
                onClose={() => setPagoDevolucion(null)}
                title="Registrar devolución de dinero"
                subtitle={
                    pagoDevolucion ? `${estudiante.nombre_completo} · ${pagoDevolucion.concepto} · pagado S/ ${pagoDevolucion.pagado.toFixed(2)}` : ''
                }
                maxWidthClass="max-w-xl"
                footer={
                    <>
                        <SigiButton variant="secondary" onClick={() => setPagoDevolucion(null)}>
                            Cancelar
                        </SigiButton>
                        <SigiButton type="submit" form="form-devolucion" variant="primary" loading={formDevolucion.processing}>
                            Registrar devolución
                        </SigiButton>
                    </>
                }
            >
                <form id="form-devolucion" onSubmit={guardarDevolucion} className="space-y-4">
                    <p className="text-mute text-[13px]">
                        El pago no se borra: la devolución queda como una línea aparte en el historial del alumno y lo devuelto deja de contar en el
                        Total recaudado.
                    </p>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <SigiInput
                            label="Monto devuelto (S/) *"
                            type="number"
                            step="0.01"
                            min="0.01"
                            max={pagoDevolucion?.pagado}
                            mono
                            value={formDevolucion.data.monto}
                            onChange={(e) => formDevolucion.setData('monto', e.target.value)}
                            error={formDevolucion.errors.monto}
                            required
                        />
                        <SigiInput
                            label="Fecha de la devolución *"
                            type="date"
                            value={formDevolucion.data.fecha}
                            onChange={(e) => formDevolucion.setData('fecha', e.target.value)}
                            error={formDevolucion.errors.fecha}
                            required
                        />
                    </div>
                    <SigiTextarea
                        label="Motivo *"
                        rows={2}
                        placeholder="Ej.: se retiró del colegio, pagó dos veces…"
                        value={formDevolucion.data.motivo}
                        onChange={(e) => formDevolucion.setData('motivo', e.target.value)}
                        error={formDevolucion.errors.motivo}
                        required
                    />
                    <div>
                        <label className="text-ink mb-1.5 block text-[13px] font-medium">Constancia de devolución (PDF o imagen, opcional)</label>
                        <input
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png,.webp"
                            onChange={(e) => formDevolucion.setData('constancia', e.target.files?.[0] ?? null)}
                            className="border-line bg-surface text-ink file:border-line file:bg-tint file:text-ink w-full rounded-lg border px-3 py-2 text-[14px] file:mr-3 file:rounded-md file:border file:px-3 file:py-1 file:text-[13px] file:font-medium"
                        />
                        {formDevolucion.errors.constancia && <p className="text-debt mt-1 text-[12px]">{formDevolucion.errors.constancia}</p>}
                    </div>
                    {/* Decisión obligatoria: sin opción marcada por defecto */}
                    <div className="border-pend/40 bg-tint rounded-lg border p-3.5">
                        <p className="text-ink text-[13px] font-medium">¿El alumno sigue debiendo la cuota? *</p>
                        <p className="text-mute mt-0.5 text-[12px]">
                            Sí: lo devuelto vuelve a quedar como pendiente (por ejemplo, se le devolvió para que pague de otra forma). No: la cuota
                            queda cerrada (por ejemplo, se retiró o pagó de más).
                        </p>
                        <div className="mt-2.5 grid grid-cols-1 gap-2 sm:grid-cols-2" role="radiogroup">
                            {(
                                [
                                    ['1', 'Sí, sigue debiendo'],
                                    ['0', 'No, la cuota queda cerrada'],
                                ] as const
                            ).map(([valor, texto]) => (
                                <button
                                    key={valor}
                                    type="button"
                                    role="radio"
                                    aria-checked={formDevolucion.data.sigue_debiendo === valor}
                                    onClick={() => {
                                        formDevolucion.setData('sigue_debiendo', valor);
                                        formDevolucion.clearErrors('sigue_debiendo');
                                    }}
                                    className={`rounded-lg border px-3 py-2 text-left text-[13px] transition-colors ${
                                        formDevolucion.data.sigue_debiendo === valor
                                            ? 'border-wine bg-surface text-ink font-medium'
                                            : 'border-line bg-page text-mute hover:text-ink'
                                    }`}
                                >
                                    {texto}
                                </button>
                            ))}
                        </div>
                        {formDevolucion.errors.sigue_debiendo && (
                            <p className="text-debt mt-1.5 text-[12px]">{formDevolucion.errors.sigue_debiendo}</p>
                        )}
                    </div>
                </form>
            </SigiModal>

            {/* Modal para registrar pago puntual de un anio anterior */}
            <SigiModal
                open={modalAnioAnterior}
                onClose={() => setModalAnioAnterior(false)}
                title={pagoEditandoId !== null ? 'Editar cuota de año anterior' : 'Registrar cuota de año anterior (pago o deuda)'}
                subtitle={estudiante.nombre_completo}
                maxWidthClass="max-w-2xl"
                footer={
                    <>
                        <SigiButton variant="secondary" onClick={() => setModalAnioAnterior(false)}>
                            Cancelar
                        </SigiButton>
                        <SigiButton type="submit" form="form-pago-anio-anterior" variant="primary" loading={formAnterior.processing}>
                            {pagoEditandoId !== null ? 'Guardar cambios' : 'Guardar pago'}
                        </SigiButton>
                    </>
                }
            >
                <form id="form-pago-anio-anterior" onSubmit={guardarPagoAnterior} className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <SigiInput
                            label="Año al que corresponde *"
                            type="number"
                            min="1990"
                            max={anioSeleccionado.anio - 1}
                            mono
                            value={formAnterior.data.anio_correspondiente}
                            onChange={(e) => formAnterior.setData('anio_correspondiente', e.target.value)}
                            error={formAnterior.errors.anio_correspondiente}
                            required
                        />
                        <SigiSelect
                            label="Grado que cursaba *"
                            value={formAnterior.data.grado_correspondiente_id}
                            onChange={(e) => formAnterior.setData('grado_correspondiente_id', e.target.value)}
                            error={formAnterior.errors.grado_correspondiente_id}
                            options={grados.map((g) => ({ value: String(g.id), label: g.nombre }))}
                        />
                        <SigiSelect
                            label="Taller de ese año (opcional)"
                            value={formAnterior.data.taller_correspondiente_id}
                            onChange={(e) => formAnterior.setData('taller_correspondiente_id', e.target.value)}
                            error={formAnterior.errors.taller_correspondiente_id}
                            options={[
                                { value: '', label: 'Sin taller especificado' },
                                ...talleresActivos.map((t) => ({
                                    value: String(t.id),
                                    label: `${t.codigo} · ${t.nombre}`,
                                })),
                            ]}
                        />
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <SigiInput
                            label="Concepto (opcional)"
                            value={formAnterior.data.concepto_nombre}
                            onChange={(e) => formAnterior.setData('concepto_nombre', e.target.value)}
                            placeholder="Ej. Cuota de Materiales (vacío = Regularización de Taller)"
                            error={formAnterior.errors.concepto_nombre}
                        />
                        <SigiInput
                            label="Monto de la cuota (S/)"
                            type="number"
                            step="0.01"
                            min="0.01"
                            mono
                            placeholder="Vacío = igual a lo pagado"
                            value={formAnterior.data.monto_cuota}
                            onChange={(e) => formAnterior.setData('monto_cuota', e.target.value)}
                            error={formAnterior.errors.monto_cuota}
                        />
                        <SigiInput
                            label="Monto pagado (S/) *"
                            type="number"
                            step="0.01"
                            min="0"
                            mono
                            value={formAnterior.data.monto_pagado}
                            onChange={(e) => formAnterior.setData('monto_pagado', e.target.value)}
                            error={formAnterior.errors.monto_pagado}
                            required
                        />
                    </div>

                    <p className="text-mute -mt-1 text-[12px]">
                        Si el alumno aún debe esa cuota, ponga el monto de la cuota y 0 en lo pagado: quedará como deuda del año anterior y aparecerá
                        en Deudores hasta que se pague (luego se edita lo pagado).
                    </p>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <SigiInput
                            label="Fecha de pago"
                            type="date"
                            value={formAnterior.data.voucher_fecha}
                            onChange={(e) => formAnterior.setData('voucher_fecha', e.target.value)}
                            error={formAnterior.errors.voucher_fecha}
                        />
                        <SigiInput
                            label="N.º de recibo / voucher (opcional)"
                            mono
                            value={formAnterior.data.voucher_numero}
                            onChange={(e) => formAnterior.setData('voucher_numero', e.target.value)}
                            error={formAnterior.errors.voucher_numero}
                        />
                    </div>

                    <div>
                        <label className="text-ink mb-1.5 block text-[13px] font-medium">Archivo de voucher (PDF o imagen, opcional)</label>
                        <input
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png,.webp"
                            onChange={(e) => formAnterior.setData('evidencia', e.target.files?.[0] ?? null)}
                            className="border-line bg-surface text-ink file:border-line file:bg-tint file:text-ink w-full rounded-lg border px-3 py-2 text-[14px] file:mr-3 file:rounded-md file:border file:px-3 file:py-1 file:text-[13px] file:font-medium"
                        />
                        {formAnterior.errors.evidencia && <p className="text-debt mt-1 text-[12px]">{formAnterior.errors.evidencia}</p>}
                    </div>

                    <SigiTextarea
                        label="Nota / observación (opcional)"
                        rows={2}
                        value={formAnterior.data.nota}
                        onChange={(e) => formAnterior.setData('nota', e.target.value)}
                        error={formAnterior.errors.nota}
                    />

                    {/* Decisión obligatoria: sin opción marcada por defecto */}
                    <div className="border-pend/40 bg-tint rounded-lg border p-3.5">
                        <p className="text-ink text-[13px] font-medium">¿Este pago cuenta en las estadísticas del año {anioSeleccionado.anio}? *</p>
                        <p className="text-mute mt-0.5 text-[12px]">
                            Si cuenta, se suma al Total recaudado y a los reportes del año. Si no, solo queda en el historial del alumno.
                        </p>
                        <div className="mt-2.5 grid grid-cols-1 gap-2 sm:grid-cols-2" role="radiogroup">
                            {(
                                [
                                    ['1', 'Sí, contar en las estadísticas'],
                                    ['0', 'No, solo en el historial'],
                                ] as const
                            ).map(([valor, texto]) => (
                                <button
                                    key={valor}
                                    type="button"
                                    role="radio"
                                    aria-checked={formAnterior.data.cuenta_en_estadisticas === valor}
                                    onClick={() => {
                                        formAnterior.setData('cuenta_en_estadisticas', valor);
                                        formAnterior.clearErrors('cuenta_en_estadisticas');
                                    }}
                                    className={`rounded-lg border px-3 py-2 text-left text-[13px] transition-colors ${
                                        formAnterior.data.cuenta_en_estadisticas === valor
                                            ? 'border-wine bg-surface text-ink font-medium'
                                            : 'border-line bg-page text-mute hover:text-ink'
                                    }`}
                                >
                                    {texto}
                                </button>
                            ))}
                        </div>
                        {formAnterior.errors.cuenta_en_estadisticas && (
                            <p className="text-debt mt-1.5 text-[12px]">{formAnterior.errors.cuenta_en_estadisticas}</p>
                        )}
                    </div>
                </form>
            </SigiModal>

            <ModalRecordatorioWhatsapp
                anioEscolarId={anioSeleccionado.id}
                anioNumero={anioSeleccionado.anio}
                destinatario={destinatarioWa}
                onClose={() => setDestinatarioWa(null)}
            />
        </SigiLayout>
    );
}
