import {
    ModuloClave,
    SigiButton,
    SigiCodeBadge,
    SigiEmptyRow,
    SigiLayout,
    SigiLiveSearch,
    SigiMetricRow,
    SigiPageHeader,
    SigiSelect,
    SigiStatusText,
    SigiTable,
    SigiTd,
    SigiTh,
    SigiThead,
} from '@/components/sigi';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { ModalCambioTaller } from '@/modules/GestionTalleres/components/ModalCambioTaller';
import { ModalPagoIndividual, ModoAccionPago } from '@/modules/GestionTalleres/components/ModalPagoIndividual';
import { DestinatarioWhatsapp, ModalRecordatorioWhatsapp } from '@/modules/GestionTalleres/components/ModalRecordatorioWhatsapp';
import { ConteoPorSeccion, useFiltroGradoSeccion } from '@/modules/GestionTalleres/hooks/use-filtro-grado-seccion';
import {
    AnioResumen,
    ConceptoPagoItem,
    EstadoCuentaEstudiante,
    GradoOpcion,
    InscripcionTallerFila,
    ModuloFormativoItem,
    PagoEstudianteItem,
    SeccionOpcion,
    TallerResumen,
} from '@/modules/GestionTalleres/types/talleres';
import { Link, router } from '@inertiajs/react';
import {
    ArrowLeftRight,
    BookOpen,
    Edit3,
    ExternalLink,
    Eye,
    FileStack,
    FileText,
    MessageSquareShare,
    PlusCircle,
    Receipt,
    RotateCcw,
    Search,
} from 'lucide-react';
import { FormEvent, useState } from 'react';

interface TallerShowProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    taller: TallerResumen;
    talleresVisibles: TallerResumen[];
    talleresActivos: TallerResumen[];
    grados: GradoOpcion[];
    secciones: SeccionOpcion[];
    modulosFormativos: ModuloFormativoItem[];
    conceptos: ConceptoPagoItem[];
    inscripciones: InscripcionTallerFila[];
    metricas: {
        inscritos: number;
        con_pago?: number;
        pago_completo?: number;
        pago_parcial?: number;
        sin_registro?: number;
        al_dia: number;
        con_deuda: number;
        monto_recaudado: number;
        recaudado_anios_anteriores?: number;
    };
    filtros: {
        buscar: string;
        grado_id: string;
        seccion_id: string;
        estado_pago: string;
    };
    alumnosPorSeccion: ConteoPorSeccion;
    fechaHoy: string;
}

const etiquetaOrigen: Record<string, string> = {
    heredado: 'Continuidad anual',
    primera_asignacion: '1.ª asignación',
    cambio: 'Por cambio de taller',
};

function resolverEstadoCuenta(ins: InscripcionTallerFila): EstadoCuentaEstudiante {
    if (ins.estado_cuenta) return ins.estado_cuenta;
    if (!ins.tiene_deuda && ins.monto_pagado_total > 0) return 'pago';
    if (ins.monto_pagado_total > 0) return 'pago_parcial';
    return 'sin_registro';
}

export default function Show({
    moduloActual,
    anioSeleccionado,
    taller,
    talleresVisibles,
    talleresActivos,
    grados,
    secciones,
    inscripciones,
    metricas,
    filtros,
    alumnosPorSeccion,
    fechaHoy,
}: TallerShowProps) {
    const { can, anioCerrado, puedeEditarAnio } = useSigiPermisos();
    const editable = puedeEditarAnio(false);

    const puedeRegistrar = (editable && can('talleres.pagos.registrar')) || (anioCerrado && can('talleres.pagos.regularizar_cerrado'));
    const puedeCorregir = editable && can('talleres.pagos.corregir');
    const puedeCambiarTaller = editable && can('talleres.cambiar_taller');
    const puedeFichaDeudas = can('talleres.ficha_deudas');
    const puedeWhatsapp = editable && can('talleres.whatsapp');

    const [buscar, setBuscar] = useState(filtros.buscar);
    const [gradoId, setGradoId] = useState(filtros.grado_id);
    const [seccionId, setSeccionId] = useState(filtros.seccion_id);
    const [estadoPago, setEstadoPago] = useState(filtros.estado_pago);

    const [accionPago, setAccionPago] = useState<{
        modo: ModoAccionPago;
        estudiante: InscripcionTallerFila;
        pago: PagoEstudianteItem;
    } | null>(null);
    const [estudianteCambio, setEstudianteCambio] = useState<InscripcionTallerFila | null>(null);
    const [destinatarioWa, setDestinatarioWa] = useState<DestinatarioWhatsapp | null>(null);

    // Solo grados y secciones que tienen alumnos en este taller, con la cantidad al lado.
    const { opcionesGrado, opcionesSeccion } = useFiltroGradoSeccion(grados, secciones, alumnosPorSeccion, gradoId, seccionId);

    const aplicarFiltros = (e?: FormEvent, overrides?: Partial<typeof filtros>) => {
        e?.preventDefault();
        router.get(
            route('talleres.show', taller.id),
            {
                buscar: overrides?.buscar ?? buscar,
                grado_id: overrides?.grado_id ?? gradoId,
                seccion_id: overrides?.seccion_id ?? seccionId,
                estado_pago: overrides?.estado_pago ?? estadoPago,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const conPago = metricas.con_pago ?? metricas.al_dia;
    const pagoCompleto = metricas.pago_completo ?? metricas.al_dia;
    const pagoParcial = metricas.pago_parcial ?? 0;
    const sinRegistro = metricas.sin_registro ?? metricas.con_deuda;

    return (
        <SigiLayout
            title={`${taller.codigo} · ${taller.nombre}`}
            moduloActual={moduloActual}
            esModuloAnual
            subBreadcrumb={{
                label: `${taller.codigo} · ${taller.nombre}`,
                sectionHref: route('talleres.listado'),
            }}
        >
            <SigiPageHeader
                backHref={route('talleres.listado')}
                backLabel="Talleres y Pagos"
                title={`${taller.codigo} · ${taller.nombre}`}
                actions={
                    <>
                        {talleresVisibles.length > 1 && (
                            <div className="w-60">
                                <SigiSelect
                                    aria-label="Cambiar taller visualizado"
                                    value={String(taller.id)}
                                    onChange={(e) => router.get(route('talleres.show', Number(e.target.value)))}
                                    options={talleresVisibles.map((tv) => ({
                                        value: String(tv.id),
                                        label: `${tv.codigo} · ${tv.nombre}`,
                                    }))}
                                />
                            </div>
                        )}
                        {can('talleres.conceptos.gestionar') && (
                            <Link href={route('talleres.conceptos.index', { taller_id: taller.id })}>
                                <SigiButton variant="secondary" icon={Receipt}>
                                    Conceptos
                                </SigiButton>
                            </Link>
                        )}
                        {can('talleres.modulo_formativo.gestionar') && (
                            <Link href={route('talleres.modulos.index', { taller_id: taller.id })}>
                                <SigiButton variant="secondary" icon={BookOpen}>
                                    Módulos
                                </SigiButton>
                            </Link>
                        )}
                        {puedeRegistrar && (
                            <Link href={route('talleres.modo-lote', taller.id)}>
                                <SigiButton variant="primary" icon={FileStack}>
                                    Lote PDF
                                </SigiButton>
                            </Link>
                        )}
                    </>
                }
            />

            <SigiMetricRow
                items={[
                    {
                        label: 'Total recaudado',
                        value: `S/ ${metricas.monto_recaudado.toFixed(2)}`,
                        detail:
                            (metricas.recaudado_anios_anteriores ?? 0) > 0
                                ? `Incluye S/ ${(metricas.recaudado_anios_anteriores ?? 0).toFixed(2)} de años anteriores`
                                : undefined,
                        tone: 'ok',
                    },
                    {
                        label: 'Estudiantes inscritos',
                        value: metricas.inscritos,
                        tone: 'info',
                    },
                    {
                        label: 'Con pago',
                        value: conPago,
                        detail: pagoParcial > 0 ? `${pagoCompleto} pagó · ${pagoParcial} parcial` : `${pagoCompleto} pagó`,
                        tone: 'ok',
                    },
                    {
                        label: 'Sin registro',
                        value: sinRegistro,
                        tone: sinRegistro > 0 ? 'pendiente' : 'default',
                    },
                ]}
            />

            <form
                onSubmit={aplicarFiltros}
                className="border-line bg-surface grid grid-cols-1 gap-4 rounded-xl border p-4 shadow-2xs sm:grid-cols-2 lg:grid-cols-6"
            >
                <div className="lg:col-span-2">
                    <SigiLiveSearch<InscripcionTallerFila>
                        label="Buscar en el taller"
                        value={buscar}
                        onChange={setBuscar}
                        onClear={() => aplicarFiltros(undefined, { buscar: '' })}
                        placeholder="Nombre, documento o código SIAGIE..."
                        items={inscripciones}
                        filterItem={(ins, q) => {
                            const m = q.toLowerCase();
                            return (
                                ins.nombre_completo.toLowerCase().includes(m) ||
                                (ins.numero_documento ?? '').toLowerCase().includes(m) ||
                                (ins.codigo_siagie ?? '').includes(m) ||
                                `${ins.grado} ${ins.seccion}`.toLowerCase().includes(m)
                            );
                        }}
                        getItemKey={(ins) => ins.inscripcion_id}
                        onSelect={(ins) => {
                            const criterio = ins.numero_documento ?? ins.nombre_completo;
                            setBuscar(criterio);
                            aplicarFiltros(undefined, { buscar: criterio });
                        }}
                        renderItem={(ins) => {
                            const ec = resolverEstadoCuenta(ins);
                            return (
                                <>
                                    <div className="min-w-0">
                                        <p className="text-ink font-medium">{ins.nombre_completo}</p>
                                        <p className="text-mute text-[12px]">
                                            {ins.grado} {ins.seccion}
                                            {ins.numero_documento ? ` · ${ins.numero_documento}` : ''}
                                        </p>
                                    </div>
                                    <SigiStatusText tone={ec === 'pago' ? 'ok' : ec === 'pago_parcial' ? 'pendiente' : 'neutral'}>
                                        {ec === 'pago' ? 'Pagó' : ec === 'pago_parcial' ? 'Pago parcial' : 'Sin registro'}
                                    </SigiStatusText>
                                </>
                            );
                        }}
                    />
                </div>
                <SigiSelect
                    label="Grado"
                    value={gradoId}
                    onChange={(e) => {
                        const nuevo = e.target.value;
                        setGradoId(nuevo);
                        setSeccionId('');
                        aplicarFiltros(undefined, { grado_id: nuevo, seccion_id: '' });
                    }}
                    options={opcionesGrado}
                />
                <SigiSelect
                    label="Sección"
                    value={seccionId}
                    onChange={(e) => {
                        const nueva = e.target.value;
                        setSeccionId(nueva);
                        aplicarFiltros(undefined, { seccion_id: nueva });
                    }}
                    options={opcionesSeccion}
                />
                <SigiSelect
                    label="Estado de pago"
                    value={estadoPago}
                    onChange={(e) => {
                        const nuevo = e.target.value;
                        setEstadoPago(nuevo);
                        aplicarFiltros(undefined, { estado_pago: nuevo });
                    }}
                    options={[
                        { value: 'todos', label: 'Todos los estados' },
                        { value: 'pago', label: 'Pagó' },
                        { value: 'pago_parcial', label: 'Pago parcial' },
                        { value: 'sin_registro', label: 'Sin registro' },
                    ]}
                />
                <div className="flex items-end">
                    <SigiButton type="submit" variant="secondary" icon={Search} className="w-full">
                        Filtrar
                    </SigiButton>
                </div>
            </form>

            <SigiTable>
                <SigiThead>
                    <tr>
                        <SigiTh>Grado / Sec.</SigiTh>
                        <SigiTh>Estudiante</SigiTh>
                        <SigiTh>Cuotas y Comprobantes</SigiTh>
                        <SigiTh>Estado</SigiTh>
                        <SigiTh className="text-right">Gestión</SigiTh>
                    </tr>
                </SigiThead>
                <tbody>
                    {inscripciones.length === 0 ? (
                        <SigiEmptyRow colSpan={5}>No se encontraron estudiantes activos en este taller para los filtros seleccionados.</SigiEmptyRow>
                    ) : (
                        inscripciones.map((ins) => {
                            const ec = resolverEstadoCuenta(ins);
                            return (
                                <tr key={ins.inscripcion_id} className="hover:bg-tint/50">
                                    <SigiTd>
                                        <span className="text-ink font-medium">
                                            {ins.grado} {ins.seccion}
                                        </span>
                                        <p className="text-mute text-[12px]">{etiquetaOrigen[ins.origen] ?? ins.origen}</p>
                                    </SigiTd>
                                    <SigiTd>
                                        <p className="text-ink font-medium">{ins.nombre_completo}</p>
                                        <div className="mt-1 flex flex-wrap items-center gap-1.5">
                                            {ins.numero_documento && (
                                                <SigiCodeBadge>
                                                    {(ins.tipo_documento ?? '').toUpperCase()} {ins.numero_documento}
                                                </SigiCodeBadge>
                                            )}
                                            {ins.codigo_siagie && <SigiCodeBadge>SIAGIE {ins.codigo_siagie}</SigiCodeBadge>}
                                        </div>
                                        {ins.apoderado_nombre && (
                                            <p className="text-mute mt-1 text-[12px]">
                                                Apoderado: {ins.apoderado_nombre}
                                                {ins.apoderado_telefono ? ` · ${ins.apoderado_telefono}` : ''}
                                            </p>
                                        )}
                                    </SigiTd>
                                    <SigiTd>
                                        {ins.pagos.length === 0 ? (
                                            <span className="text-mute text-[12px]">Sin conceptos activos configurados para su grado</span>
                                        ) : (
                                            <div className="space-y-2">
                                                {ins.pagos.map((p) => (
                                                    <div
                                                        key={p.id}
                                                        className="border-line bg-page flex flex-wrap items-center justify-between gap-2 rounded-lg border px-3 py-2"
                                                    >
                                                        <div>
                                                            <p className="text-ink text-[13px] font-medium">
                                                                {p.concepto_nombre}{' '}
                                                                <span className="text-mute font-mono text-[12px]">(S/ {p.monto.toFixed(2)})</span>
                                                            </p>
                                                            {p.estado === 'pagado' ? (
                                                                <div className="text-mute mt-0.5 flex flex-wrap items-center gap-1.5 text-[12px]">
                                                                    <SigiStatusText tone="ok">Pagó</SigiStatusText>
                                                                    {p.voucher_numero && <SigiCodeBadge>Recibo {p.voucher_numero}</SigiCodeBadge>}
                                                                    {p.voucher_fecha && <span>{p.voucher_fecha}</span>}
                                                                    {p.regularizado_en_anio_cerrado && (
                                                                        <span className="text-pend">· Regularizado en año cerrado</span>
                                                                    )}
                                                                    {p.evidencia_estado === 'pendiente_subida' && (
                                                                        <span className="text-pend">· Subiendo a Drive</span>
                                                                    )}
                                                                    {p.evidencia_estado === 'error_subida' && (
                                                                        <span className="text-debt">· Error subida Drive</span>
                                                                    )}
                                                                </div>
                                                            ) : p.estado === 'parcial' ? (
                                                                <div className="mt-0.5 flex flex-wrap items-center gap-1.5 text-[12px]">
                                                                    <SigiStatusText tone="pendiente">Pago parcial</SigiStatusText>
                                                                    <span className="text-mute font-mono">
                                                                        Abonó: S/ {(p.monto_pagado ?? 0).toFixed(2)}
                                                                    </span>
                                                                    <span className="text-mute font-mono">
                                                                        · Saldo: S/ {p.saldo_pendiente.toFixed(2)}
                                                                    </span>
                                                                    {p.voucher_numero && <SigiCodeBadge>Recibo {p.voucher_numero}</SigiCodeBadge>}
                                                                    {p.voucher_fecha && <span className="text-mute">{p.voucher_fecha}</span>}
                                                                </div>
                                                            ) : (
                                                                <p className="text-mute mt-0.5 text-[12px]">Sin registro de pago</p>
                                                            )}
                                                        </div>

                                                        <div className="flex flex-wrap items-center gap-1">
                                                            {p.tiene_evidencia && (
                                                                <a
                                                                    href={route('talleres.pagos.evidencia', p.id)}
                                                                    target="_blank"
                                                                    rel="noreferrer"
                                                                    title="Ver comprobante de pago"
                                                                >
                                                                    <SigiButton variant="ghost" icon={ExternalLink}>
                                                                        Voucher
                                                                    </SigiButton>
                                                                </a>
                                                            )}

                                                            {(p.estado === 'deuda' || p.estado === 'parcial') && puedeRegistrar && (
                                                                <SigiButton
                                                                    variant="secondary"
                                                                    icon={PlusCircle}
                                                                    onClick={() =>
                                                                        setAccionPago({
                                                                            modo: 'registrar',
                                                                            estudiante: ins,
                                                                            pago: p,
                                                                        })
                                                                    }
                                                                >
                                                                    {anioCerrado ? 'Regularizar' : p.estado === 'parcial' ? 'Completar' : 'Registrar'}
                                                                </SigiButton>
                                                            )}

                                                            {(p.estado === 'pagado' || p.estado === 'parcial') && puedeCorregir && (
                                                                <>
                                                                    <SigiButton
                                                                        variant="ghost"
                                                                        icon={Edit3}
                                                                        title="Corregir datos o reemplazar archivo de voucher"
                                                                        onClick={() =>
                                                                            setAccionPago({
                                                                                modo: 'corregir',
                                                                                estudiante: ins,
                                                                                pago: p,
                                                                            })
                                                                        }
                                                                    >
                                                                        Corregir
                                                                    </SigiButton>
                                                                    <SigiButton
                                                                        variant="ghost"
                                                                        icon={RotateCcw}
                                                                        className="hover:text-debt"
                                                                        title="Revertir pago"
                                                                        onClick={() =>
                                                                            setAccionPago({
                                                                                modo: 'revertir',
                                                                                estudiante: ins,
                                                                                pago: p,
                                                                            })
                                                                        }
                                                                    >
                                                                        Revertir
                                                                    </SigiButton>
                                                                </>
                                                            )}
                                                        </div>
                                                    </div>
                                                ))}
                                            </div>
                                        )}
                                    </SigiTd>
                                    <SigiTd>
                                        {ec === 'pago' ? (
                                            <div className="space-y-0.5">
                                                <SigiStatusText tone="ok">Pagó</SigiStatusText>
                                                {ins.monto_pagado_total > 0 && (
                                                    <p className="text-mute font-mono text-[11px]">S/ {ins.monto_pagado_total.toFixed(2)}</p>
                                                )}
                                            </div>
                                        ) : ec === 'pago_parcial' ? (
                                            <div className="space-y-0.5">
                                                <SigiStatusText tone="pendiente">Pago parcial</SigiStatusText>
                                                <p className="text-mute font-mono text-[11px]">Abonó: S/ {ins.monto_pagado_total.toFixed(2)}</p>
                                            </div>
                                        ) : (
                                            <SigiStatusText tone="neutral">Sin registro</SigiStatusText>
                                        )}
                                    </SigiTd>
                                    <SigiTd className="text-right">
                                        <div className="inline-flex flex-wrap justify-end gap-1">
                                            {puedeFichaDeudas && (
                                                <>
                                                    <Link href={route('talleres.estudiantes.historial', ins.estudiante_id)}>
                                                        <SigiButton variant="ghost" icon={Eye}>
                                                            Historial
                                                        </SigiButton>
                                                    </Link>
                                                    <a href={route('talleres.estudiantes.ficha-deudas', ins.estudiante_id)}>
                                                        <SigiButton variant="ghost" icon={FileText}>
                                                            PDF
                                                        </SigiButton>
                                                    </a>
                                                </>
                                            )}

                                            {puedeWhatsapp && (
                                                <SigiButton
                                                    variant="ghost"
                                                    icon={MessageSquareShare}
                                                    onClick={() =>
                                                        setDestinatarioWa({
                                                            estudiante_id: ins.estudiante_id,
                                                            nombre_completo: ins.nombre_completo,
                                                            grado: ins.grado,
                                                            seccion: ins.seccion,
                                                            taller_nombre: taller.nombre,
                                                            conceptos_resumen: ins.conceptos_adeudados.join(', '),
                                                            monto_pendiente: ins.monto_pendiente_total,
                                                            apoderado_nombre: ins.apoderado_nombre,
                                                            apoderado_telefono: ins.apoderado_telefono,
                                                            comunicaciones_count: ins.comunicaciones_count,
                                                        })
                                                    }
                                                >
                                                    WhatsApp ({ins.comunicaciones_count})
                                                </SigiButton>
                                            )}

                                            {puedeCambiarTaller && ins.estado_matricula === 'matriculado' && (
                                                <SigiButton variant="ghost" icon={ArrowLeftRight} onClick={() => setEstudianteCambio(ins)}>
                                                    Cambiar taller
                                                </SigiButton>
                                            )}
                                        </div>
                                    </SigiTd>
                                </tr>
                            );
                        })
                    )}
                </tbody>
            </SigiTable>

            <ModalPagoIndividual
                abierto={Boolean(accionPago)}
                modo={accionPago?.modo ?? 'registrar'}
                estudiante={accionPago?.estudiante ?? null}
                pago={accionPago?.pago ?? null}
                fechaHoy={fechaHoy}
                anioCerrado={anioCerrado}
                onClose={() => setAccionPago(null)}
            />

            <ModalCambioTaller
                estudiante={estudianteCambio}
                tallerActualId={taller.id}
                talleresActivos={talleresActivos}
                secciones={secciones}
                fechaHoy={fechaHoy}
                onClose={() => setEstudianteCambio(null)}
            />

            <ModalRecordatorioWhatsapp
                anioEscolarId={anioSeleccionado.id}
                anioNumero={anioSeleccionado.anio}
                destinatario={destinatarioWa}
                onClose={() => setDestinatarioWa(null)}
            />
        </SigiLayout>
    );
}
