import { SigiAlert, SigiButton, SigiCodeBadge, SigiModal, SigiSelect, SigiStatusText } from '@/components/sigi';
import { sigiFetch } from '@/lib/sigi-fetch';
import { CheckCircle2, Copy, ExternalLink, FileUp, GripVertical, Maximize2, RotateCcw, RotateCw, Save, Trash2, X } from 'lucide-react';
import { DragEvent, FormEvent, useEffect, useMemo, useRef, useState } from 'react';
import { HojaPdfBandeja, useBandejaPdf } from '../hooks/use-lote-pdf';
import { ConceptoPagoItem, PagoEstudianteItem } from '../types/talleres';
import { FilaConceptoAlumno } from './PestanaMarcarPagosMasivos';

type FiltroVisibilidadPdf = 'sin_voucher' | 'todos_abonados' | 'incluir_deuda';

interface EdicionFilaVoucher {
    montoPagado: string;
    voucherNumero: string;
    voucherFecha: string;
    nota: string;
}

interface PestanaAsignarVouchersPdfProps {
    tallerId: number;
    tallerNombre: string;
    anioEscolarId: number;
    anioCerrado: boolean;
    puedeCorregir: boolean;
    concepto: ConceptoPagoItem | null;
    filasConcepto: FilaConceptoAlumno[];
    onPagosActualizados: (pagosActualizados: PagoEstudianteItem[]) => void;
    onIrAPestanaMasiva: () => void;
}

const MIME_ARRASTRE_HOJA = 'application/x-sigi-hoja-uid';

export function PestanaAsignarVouchersPdf({
    tallerId,
    anioEscolarId,
    anioCerrado,
    puedeCorregir,
    concepto,
    filasConcepto,
    onPagosActualizados,
    onIrAPestanaMasiva,
}: PestanaAsignarVouchersPdfProps) {
    const bandeja = useBandejaPdf();

    // REGLA CLAVE: Por defecto SOLO aparecen quienes YA estan en 'pagado' o 'parcial' sin voucher adjunto.
    const [filtroVisibilidad, setFiltroVisibilidad] = useState<FiltroVisibilidadPdf>('sin_voucher');

    // Mapa pagoId -> hojaUid
    const [asignacionPorPago, setAsignacionPorPago] = useState<Record<number, string>>({});
    const [edicionesPorPago, setEdicionesPorPago] = useState<Record<number, EdicionFilaVoucher>>({});
    const [hojaActivaUid, setHojaActivaUid] = useState<string | null>(null);
    const [pagoSobreArrastre, setPagoSobreArrastre] = useState<number | null>(null);
    const [hojaVistaGrandeUid, setHojaVistaGrandeUid] = useState<string | null>(null);

    const [guardando, setGuardando] = useState(false);
    const [mensaje, setMensaje] = useState<{ tipo: 'ok' | 'error'; texto: string } | null>(null);

    const canvasGrandeRef = useRef<HTMLCanvasElement | null>(null);

    const hojasPorUid = useMemo(() => {
        const m = new Map<string, HojaPdfBandeja>();
        for (const h of bandeja.hojas) {
            m.set(h.uid, h);
        }
        return m;
    }, [bandeja.hojas]);

    const hojaVistaGrande = hojaVistaGrandeUid ? (hojasPorUid.get(hojaVistaGrandeUid) ?? null) : null;

    useEffect(() => {
        if (!hojaVistaGrande || !canvasGrandeRef.current) return;
        void bandeja.renderizarHojaEnCanvas(hojaVistaGrande, canvasGrandeRef.current);
    }, [hojaVistaGrande, bandeja]);

    // Limpia asignaciones pendientes si cambia el concepto o taller
    useEffect(() => {
        setAsignacionPorPago({});
        setEdicionesPorPago({});
        setHojaActivaUid(null);
        setMensaje(null);
    }, [concepto?.id, tallerId]);

    const esElegibleParaVoucher = (pago: PagoEstudianteItem): boolean => {
        if (pago.estado === 'transferido') return false;
        if (anioCerrado) {
            // En anio cerrado esta prohibido alterar pagos ya cerrados en 'pagado'; solo regulariza 'deuda' o 'parcial'
            return pago.estado === 'deuda' || pago.estado === 'parcial';
        }
        if (pago.estado === 'pagado') {
            return puedeCorregir;
        }
        return true;
    };

    const filasAlumnosVisibles = useMemo(() => {
        return filasConcepto.filter(({ pago }) => {
            if (!esElegibleParaVoucher(pago)) return false;

            // Si ya tiene una hoja asignada en curso, mantener visible la fila
            if (asignacionPorPago[pago.id] && hojasPorUid.has(asignacionPorPago[pago.id])) {
                return true;
            }

            if (filtroVisibilidad === 'sin_voucher') {
                return (pago.estado === 'pagado' || pago.estado === 'parcial') && !pago.tiene_evidencia;
            }

            if (filtroVisibilidad === 'todos_abonados') {
                return pago.estado === 'pagado' || pago.estado === 'parcial';
            }

            // incluir_deuda
            return pago.estado === 'pagado' || pago.estado === 'parcial' || pago.estado === 'deuda';
        });
    }, [filasConcepto, filtroVisibilidad, asignacionPorPago, hojasPorUid, anioCerrado, puedeCorregir]);

    // Mapa inverso hojaUid -> alumno asignado
    const alumnoAsignadoPorHoja = useMemo(() => {
        const mapa = new Map<string, { pagoId: number; nombreAlumno: string }>();
        const nombresPorPago = new Map<number, string>();
        for (const { alumno, pago } of filasConcepto) {
            nombresPorPago.set(pago.id, alumno.nombre_completo);
        }

        for (const [pagoIdStr, hojaUid] of Object.entries(asignacionPorPago)) {
            if (!hojasPorUid.has(hojaUid)) continue;
            const pagoId = Number(pagoIdStr);
            mapa.set(hojaUid, {
                pagoId,
                nombreAlumno: nombresPorPago.get(pagoId) ?? `Pago #${pagoId}`,
            });
        }
        return mapa;
    }, [asignacionPorPago, filasConcepto, hojasPorUid]);

    const obtenerEdicionFila = (pago: PagoEstudianteItem): EdicionFilaVoucher => {
        return (
            edicionesPorPago[pago.id] ?? {
                montoPagado: (pago.monto_pagado ?? pago.monto).toFixed(2),
                voucherNumero: pago.voucher_numero ?? '',
                voucherFecha: pago.voucher_fecha ?? '',
                nota: pago.nota ?? '',
            }
        );
    };

    const actualizarEdicionFila = (pago: PagoEstudianteItem, parcial: Partial<EdicionFilaVoucher>) => {
        setEdicionesPorPago((prev) => ({
            ...prev,
            [pago.id]: {
                ...obtenerEdicionFila(pago),
                ...parcial,
            },
        }));
    };

    const asignarHojaAPago = (hojaUid: string, pago: PagoEstudianteItem) => {
        if (!hojasPorUid.has(hojaUid)) return;

        setAsignacionPorPago((prev) => {
            const siguiente: Record<number, string> = {};
            for (const [idStr, uidActual] of Object.entries(prev)) {
                // Una tarjeta individual se asigna a 1 fila; para compartir voucher existe "Duplicar hoja"
                if (uidActual !== hojaUid) {
                    siguiente[Number(idStr)] = uidActual;
                }
            }
            siguiente[pago.id] = hojaUid;
            return siguiente;
        });

        setEdicionesPorPago((prev) => {
            if (prev[pago.id]) return prev;
            return {
                ...prev,
                [pago.id]: obtenerEdicionFila(pago),
            };
        });

        setHojaActivaUid(null);
    };

    const desasignarHojaDePago = (pagoId: number) => {
        setAsignacionPorPago((prev) => {
            const copia = { ...prev };
            delete copia[pagoId];
            return copia;
        });
    };

    const eliminarTarjetaHoja = (hojaUid: string) => {
        bandeja.quitarHoja(hojaUid);
        if (hojaActivaUid === hojaUid) {
            setHojaActivaUid(null);
        }
        if (hojaVistaGrandeUid === hojaUid) {
            setHojaVistaGrandeUid(null);
        }
        setAsignacionPorPago((prev) => {
            const siguiente: Record<number, string> = {};
            for (const [idStr, uidActual] of Object.entries(prev)) {
                if (uidActual !== hojaUid) {
                    siguiente[Number(idStr)] = uidActual;
                }
            }
            return siguiente;
        });
    };

    const iniciarArrastreHoja = (e: DragEvent<HTMLDivElement>, hojaUid: string) => {
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData(MIME_ARRASTRE_HOJA, hojaUid);
        e.dataTransfer.setData('text/plain', hojaUid);
    };

    const manejarSoltarEnFila = (e: DragEvent<HTMLDivElement>, pago: PagoEstudianteItem) => {
        e.preventDefault();
        setPagoSobreArrastre(null);
        const uid = e.dataTransfer.getData(MIME_ARRASTRE_HOJA) || e.dataTransfer.getData('text/plain');
        if (uid && hojasPorUid.has(uid)) {
            asignarHojaAPago(uid, pago);
        }
    };

    const manejarSoltarArchivoEnBandeja = (e: DragEvent<HTMLDivElement>) => {
        e.preventDefault();
        if (e.dataTransfer.files && e.dataTransfer.files.length > 0) {
            void bandeja.cargarArchivosPdf(e.dataTransfer.files);
        }
    };

    const asignacionesValidas = useMemo(() => {
        const mapaPagos = new Map<number, PagoEstudianteItem>();
        for (const { pago } of filasConcepto) {
            mapaPagos.set(pago.id, pago);
        }

        const lista: { pago: PagoEstudianteItem; hoja: HojaPdfBandeja; edicion: EdicionFilaVoucher }[] = [];
        for (const [pagoIdStr, hojaUid] of Object.entries(asignacionPorPago)) {
            const pagoId = Number(pagoIdStr);
            const pago = mapaPagos.get(pagoId);
            const hoja = hojasPorUid.get(hojaUid);
            if (!pago || !hoja || !esElegibleParaVoucher(pago)) continue;
            lista.push({
                pago,
                hoja,
                edicion: obtenerEdicionFila(pago),
            });
        }
        return lista;
    }, [asignacionPorPago, filasConcepto, hojasPorUid, edicionesPorPago, anioCerrado, puedeCorregir]);

    const guardarTodoLoteVouchers = async (e: FormEvent) => {
        e.preventDefault();
        if (asignacionesValidas.length === 0) return;

        for (const { pago, edicion } of asignacionesValidas) {
            const num = parseFloat(edicion.montoPagado);
            if (Number.isNaN(num) || (pago.monto > 0 && num <= 0) || num < 0) {
                setMensaje({
                    tipo: 'error',
                    texto: 'Cada fila con voucher asignado debe tener un monto pagado mayor a S/ 0.00.',
                });
                return;
            }
        }

        setGuardando(true);
        setMensaje(null);

        try {
            const archivosCortados = await bandeja.recortarLoteHojasComoPdf(asignacionesValidas.map(({ pago, hoja }) => ({ pagoId: pago.id, hoja })));

            const formData = new FormData();
            formData.append('anio_escolar_id', String(anioEscolarId));

            asignacionesValidas.forEach(({ pago, edicion }, idx) => {
                const archivoPdf = archivosCortados.get(pago.id);
                formData.append(`items[${idx}][pago_id]`, String(pago.id));
                formData.append(`items[${idx}][monto_pagado]`, edicion.montoPagado.trim());
                formData.append(`items[${idx}][voucher_numero]`, edicion.voucherNumero.trim());
                formData.append(`items[${idx}][voucher_fecha]`, edicion.voucherFecha.trim());
                formData.append(`items[${idx}][nota]`, edicion.nota.trim());
                if (archivoPdf) {
                    formData.append(`items[${idx}][evidencia]`, archivoPdf);
                }
            });

            const respuesta = await sigiFetch(route('talleres.pagos.lote', tallerId), {
                method: 'POST',
                body: formData,
            });

            const payload = (await respuesta.json()) as {
                mensaje?: string;
                message?: string;
                pagos?: PagoEstudianteItem[];
                errors?: Record<string, string[]>;
            };

            if (!respuesta.ok || !payload.pagos) {
                const primerError = payload.errors ? Object.values(payload.errors).flat()[0] : payload.message;
                setMensaje({
                    tipo: 'error',
                    texto: primerError ?? 'No se pudieron guardar los vouchers asignados.',
                });
                return;
            }

            const uidsProcesados = asignacionesValidas.map((a) => a.hoja.uid);
            onPagosActualizados(payload.pagos);
            bandeja.quitarHojasPorUids(uidsProcesados);
            setAsignacionPorPago({});
            setEdicionesPorPago({});
            setHojaActivaUid(null);

            setMensaje({
                tipo: 'ok',
                texto: `Se guardaron ${payload.pagos.length} voucher(s) individuales en PDF y se encolaron para Google Drive.`,
            });
        } catch {
            setMensaje({
                tipo: 'error',
                texto: 'Error al recortar las hojas PDF o transmitir el lote al servidor.',
            });
        } finally {
            setGuardando(false);
        }
    };

    if (!concepto) {
        return (
            <div className="border-line bg-surface text-mute rounded-[4px] border p-6 text-[14px]">
                Este taller aún no tiene conceptos de pago configurados para el año escolar seleccionado.
            </div>
        );
    }

    const totalLibres = bandeja.hojas.length - alumnoAsignadoPorHoja.size;

    return (
        <form onSubmit={(e) => void guardarTodoLoteVouchers(e)} className="space-y-4">
            {mensaje && (
                <SigiAlert tone={mensaje.tipo === 'ok' ? 'info' : 'deuda'} icon={CheckCircle2}>
                    {mensaje.texto}
                </SigiAlert>
            )}

            {bandeja.errorPdf && <SigiAlert tone="deuda">{bandeja.errorPdf}</SigiAlert>}

            {/* Barra superior de accion y filtro secundario discreto */}
            <div className="border-line bg-surface flex flex-wrap items-center justify-between gap-3 rounded-[4px] border px-4 py-3.5">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="w-80">
                        <SigiSelect
                            aria-label="Filtro de visibilidad de alumnos para vouchers"
                            value={filtroVisibilidad}
                            onChange={(e) => setFiltroVisibilidad(e.target.value as FiltroVisibilidadPdf)}
                            options={[
                                {
                                    value: 'sin_voucher',
                                    label: 'Pagados y parciales sin voucher (por defecto)',
                                },
                                {
                                    value: 'todos_abonados',
                                    label: 'Todos los pagados y parciales',
                                },
                                {
                                    value: 'incluir_deuda',
                                    label: anioCerrado ? 'Incluir en deuda (regularización año cerrado)' : 'Incluir en deuda',
                                },
                            ]}
                        />
                    </div>
                    <span className="text-mute text-[12px]">
                        {filasAlumnosVisibles.length} alumno(s) mostrados · Los alumnos en deuda se ocultan por defecto para facilitar el arrastre.
                    </span>
                </div>

                <SigiButton type="submit" variant="primary" icon={Save} loading={guardando} disabled={asignacionesValidas.length === 0}>
                    Guardar todo ({asignacionesValidas.length} vouchers)
                </SigiButton>
            </div>

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                {/* COLUMNA IZQUIERDA: Bandeja de hojas del PDF */}
                <section
                    onDragOver={(e) => {
                        if (e.dataTransfer.types.includes('Files')) {
                            e.preventDefault();
                        }
                    }}
                    onDrop={manejarSoltarArchivoEnBandeja}
                    className="border-line bg-surface space-y-3 rounded-[4px] border p-4 lg:col-span-5"
                >
                    <div className="border-line flex flex-wrap items-center justify-between gap-2 border-b pb-3">
                        <div>
                            <h2 className="text-ink text-[15px] font-semibold">Bandeja PDF ({bandeja.hojas.length})</h2>
                            {bandeja.hojas.length > 0 && (
                                <p className="text-mute text-[12px]">
                                    {totalLibres} libre(s) · {alumnoAsignadoPorHoja.size} asignada(s)
                                </p>
                            )}
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <label className="border-wine bg-wine text-wine-ink inline-flex cursor-pointer items-center gap-1.5 rounded-[4px] border px-3 py-2 text-[13px] font-medium hover:opacity-90">
                                <FileUp size={16} strokeWidth={1.5} />
                                <span>{bandeja.cargandoPdf ? 'Cargando...' : 'Cargar PDF(s)'}</span>
                                <input
                                    type="file"
                                    accept="application/pdf"
                                    multiple
                                    className="hidden"
                                    onChange={(e) => {
                                        if (e.target.files && e.target.files.length > 0) {
                                            void bandeja.cargarArchivosPdf(e.target.files);
                                            e.target.value = '';
                                        }
                                    }}
                                />
                            </label>
                            {bandeja.hojas.length > 0 && (
                                <SigiButton
                                    type="button"
                                    variant="ghost"
                                    icon={Trash2}
                                    onClick={() => {
                                        bandeja.limpiarBandeja();
                                        setAsignacionPorPago({});
                                        setHojaActivaUid(null);
                                    }}
                                >
                                    Vaciar
                                </SigiButton>
                            )}
                        </div>
                    </div>

                    {hojaActivaUid && hojasPorUid.has(hojaActivaUid) && (
                        <div className="border-wine bg-tint text-ink flex items-center justify-between gap-2 rounded-[4px] border px-3 py-2 text-[12px]">
                            <span>
                                Hoja seleccionada: haga clic en <strong>«Soltar hoja aquí»</strong> sobre el alumno de la derecha.
                            </span>
                            <button type="button" onClick={() => setHojaActivaUid(null)} className="text-mute hover:text-ink">
                                <X size={16} strokeWidth={1.5} />
                            </button>
                        </div>
                    )}

                    {bandeja.hojas.length === 0 ? (
                        <div className="border-line bg-page rounded-xl border border-dashed px-5 py-12 text-center">
                            <p className="text-ink text-[15px] font-medium">Suelte aquí sus PDF escaneados</p>
                        </div>
                    ) : (
                        <div className="grid max-h-[760px] grid-cols-1 gap-3 overflow-y-auto pr-1 sm:grid-cols-2">
                            {bandeja.hojas.map((hoja) => {
                                const infoAsignacion = alumnoAsignadoPorHoja.get(hoja.uid);
                                const estaSeleccionada = hojaActivaUid === hoja.uid;

                                return (
                                    <div
                                        key={hoja.uid}
                                        draggable
                                        onDragStart={(e) => iniciarArrastreHoja(e, hoja.uid)}
                                        onClick={() => setHojaActivaUid((actual) => (actual === hoja.uid ? null : hoja.uid))}
                                        className={`flex cursor-grab flex-col justify-between rounded-[4px] border p-2.5 transition-colors active:cursor-grabbing ${
                                            estaSeleccionada
                                                ? 'border-wine bg-tint'
                                                : infoAsignacion
                                                  ? 'border-line bg-tint/60'
                                                  : 'border-line bg-page hover:bg-tint/40'
                                        }`}
                                    >
                                        <div className="mb-2 flex items-center justify-between gap-1">
                                            <div className="flex min-w-0 items-center gap-1">
                                                <GripVertical size={16} strokeWidth={1.5} className="text-mute shrink-0" />
                                                <SigiCodeBadge>
                                                    Pág. {hoja.numeroPagina}
                                                    {hoja.esCopia ? ' · Copia' : ''}
                                                </SigiCodeBadge>
                                            </div>
                                            {infoAsignacion ? (
                                                <SigiStatusText tone="normal" className="truncate text-[11px]">
                                                    Asignada
                                                </SigiStatusText>
                                            ) : (
                                                <SigiStatusText tone="pendiente" className="text-[11px]">
                                                    Libre
                                                </SigiStatusText>
                                            )}
                                        </div>

                                        <div className="border-line bg-surface flex h-44 items-center justify-center overflow-hidden rounded-[4px] border p-1">
                                            <img
                                                src={hoja.miniaturaUrl}
                                                alt={`Página ${hoja.numeroPagina} de ${hoja.archivoNombre}`}
                                                className="max-h-full max-w-full object-contain select-none"
                                                draggable={false}
                                            />
                                        </div>

                                        <div className="mt-2 space-y-1.5">
                                            <p className="text-mute truncate text-[11px]" title={hoja.archivoNombre}>
                                                {infoAsignacion ? `Alumno: ${infoAsignacion.nombreAlumno}` : hoja.archivoNombre}
                                            </p>

                                            <div
                                                className="border-line flex flex-wrap items-center justify-between gap-1 border-t pt-2"
                                                onClick={(e) => e.stopPropagation()}
                                            >
                                                <button
                                                    type="button"
                                                    onClick={() => setHojaVistaGrandeUid(hoja.uid)}
                                                    title="Ver voucher en grande"
                                                    className="border-line bg-surface text-ink hover:bg-tint inline-flex items-center gap-1 rounded-[4px] border px-2 py-1 text-[11px] font-medium"
                                                >
                                                    <Maximize2 size={16} strokeWidth={1.5} className="text-mute" />
                                                    <span>Ver</span>
                                                </button>
                                                <div className="flex items-center gap-1">
                                                    <button
                                                        type="button"
                                                        onClick={() => void bandeja.rotarHoja(hoja.uid, -90)}
                                                        title="Rotar 90° a la izquierda"
                                                        className="border-line bg-surface text-mute hover:bg-tint hover:text-ink rounded-[4px] border p-1"
                                                    >
                                                        <RotateCcw size={16} strokeWidth={1.5} />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => void bandeja.rotarHoja(hoja.uid, 90)}
                                                        title="Rotar 90° a la derecha"
                                                        className="border-line bg-surface text-mute hover:bg-tint hover:text-ink rounded-[4px] border p-1"
                                                    >
                                                        <RotateCw size={16} strokeWidth={1.5} />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => bandeja.duplicarHoja(hoja.uid)}
                                                        title="Duplicar hoja (para 2 hermanos o 2 conceptos)"
                                                        className="border-line bg-surface text-mute hover:bg-tint hover:text-ink rounded-[4px] border p-1"
                                                    >
                                                        <Copy size={16} strokeWidth={1.5} />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => eliminarTarjetaHoja(hoja.uid)}
                                                        title="Quitar hoja de la bandeja"
                                                        className="border-line bg-surface text-mute hover:bg-tint hover:text-debt rounded-[4px] border p-1"
                                                    >
                                                        <Trash2 size={16} strokeWidth={1.5} />
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </section>

                {/* COLUMNA DERECHA: Filas de alumnos para soltar voucher */}
                <section className="space-y-3 lg:col-span-7">
                    {filasAlumnosVisibles.length === 0 ? (
                        <div className="border-line bg-surface space-y-3 rounded-xl border p-6">
                            <p className="text-ink text-[15px] font-medium">Sin alumnos pendientes de voucher en este filtro</p>
                            <div className="flex flex-wrap gap-2 pt-1">
                                <SigiButton type="button" variant="secondary" onClick={onIrAPestanaMasiva}>
                                    Pagos en Lista
                                </SigiButton>
                                {filtroVisibilidad !== 'incluir_deuda' && (
                                    <SigiButton type="button" variant="ghost" onClick={() => setFiltroVisibilidad('incluir_deuda')}>
                                        Incluir en deuda
                                    </SigiButton>
                                )}
                            </div>
                        </div>
                    ) : (
                        <div className="max-h-[820px] space-y-3 overflow-y-auto pr-1">
                            {filasAlumnosVisibles.map(({ alumno, pago }) => {
                                const hojaAsignadaUid = asignacionPorPago[pago.id];
                                const hojaAsignada = hojaAsignadaUid ? (hojasPorUid.get(hojaAsignadaUid) ?? null) : null;
                                const edicion = obtenerEdicionFila(pago);
                                const numMonto = parseFloat(edicion.montoPagado);
                                const esParcialEditado = !Number.isNaN(numMonto) && numMonto > 0 && pago.monto > 0 && numMonto < pago.monto;
                                const arrastrandoEncima = pagoSobreArrastre === pago.id;

                                return (
                                    <div
                                        key={pago.id}
                                        className={`bg-surface rounded-[4px] border p-4 transition-colors ${
                                            hojaAsignada ? 'border-wine' : 'border-line'
                                        }`}
                                    >
                                        <div className="grid grid-cols-1 gap-4 md:grid-cols-12">
                                            {/* Datos del alumno + inputs editables */}
                                            <div className="space-y-3 md:col-span-8">
                                                <div className="flex flex-wrap items-start justify-between gap-2">
                                                    <div>
                                                        <p className="text-ink text-[14px] font-medium">{alumno.nombre_completo}</p>
                                                        <div className="text-mute mt-1 flex flex-wrap items-center gap-1.5 text-[12px]">
                                                            <SigiCodeBadge>
                                                                {alumno.grado} {alumno.seccion}
                                                            </SigiCodeBadge>
                                                            {alumno.numero_documento && (
                                                                <SigiCodeBadge>
                                                                    {(alumno.tipo_documento ?? 'DOC').toUpperCase()} {alumno.numero_documento}
                                                                </SigiCodeBadge>
                                                            )}
                                                            {pago.tiene_evidencia && (
                                                                <a
                                                                    href={route('talleres.pagos.evidencia', pago.id)}
                                                                    target="_blank"
                                                                    rel="noreferrer"
                                                                    className="text-wine inline-flex items-center gap-1 text-[12px] font-medium hover:underline"
                                                                >
                                                                    <ExternalLink size={16} strokeWidth={1.5} />
                                                                    <span>Ver voucher actual</span>
                                                                </a>
                                                            )}
                                                        </div>
                                                    </div>

                                                    <div className="text-right">
                                                        {pago.estado === 'pagado' ? (
                                                            <div>
                                                                <SigiStatusText tone="normal">Pagado</SigiStatusText>
                                                                <p className="text-mute font-mono text-[11px]">
                                                                    Abonó: S/ {(pago.monto_pagado ?? pago.monto).toFixed(2)}
                                                                </p>
                                                            </div>
                                                        ) : pago.estado === 'parcial' ? (
                                                            <div>
                                                                <SigiStatusText tone="pendiente">Parcial</SigiStatusText>
                                                                <p className="text-mute font-mono text-[11px]">
                                                                    Abonó: S/ {(pago.monto_pagado ?? 0).toFixed(2)} · Falta: S/{' '}
                                                                    {pago.saldo_pendiente.toFixed(2)}
                                                                </p>
                                                            </div>
                                                        ) : (
                                                            <div>
                                                                <SigiStatusText tone="deuda">Con deuda</SigiStatusText>
                                                                <p className="text-debt font-mono text-[11px]">
                                                                    Falta: S/ {pago.saldo_pendiente.toFixed(2)}
                                                                </p>
                                                            </div>
                                                        )}
                                                    </div>
                                                </div>

                                                <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                                    <div>
                                                        <label className="text-mute mb-1 block text-[11px] font-medium">Monto pagado *</label>
                                                        <input
                                                            type="number"
                                                            step="0.01"
                                                            min="0.01"
                                                            value={edicion.montoPagado}
                                                            onChange={(e) =>
                                                                actualizarEdicionFila(pago, {
                                                                    montoPagado: e.target.value,
                                                                })
                                                            }
                                                            className="border-line bg-surface text-ink focus:border-wine w-full rounded-[4px] border px-2.5 py-1.5 font-mono text-[12px] focus:outline-none"
                                                        />
                                                        {esParcialEditado && (
                                                            <p className="text-pend mt-0.5 text-[11px]">
                                                                Falta S/ {(pago.monto - numMonto).toFixed(2)}
                                                            </p>
                                                        )}
                                                    </div>
                                                    <div>
                                                        <label className="text-mute mb-1 block text-[11px] font-medium">N.º Voucher</label>
                                                        <input
                                                            type="text"
                                                            value={edicion.voucherNumero}
                                                            placeholder="Opcional"
                                                            onChange={(e) =>
                                                                actualizarEdicionFila(pago, {
                                                                    voucherNumero: e.target.value,
                                                                })
                                                            }
                                                            className="border-line bg-surface text-ink focus:border-wine w-full rounded-[4px] border px-2.5 py-1.5 font-mono text-[12px] focus:outline-none"
                                                        />
                                                    </div>
                                                    <div>
                                                        <label className="text-mute mb-1 block text-[11px] font-medium">Fecha</label>
                                                        <input
                                                            type="date"
                                                            value={edicion.voucherFecha}
                                                            onChange={(e) =>
                                                                actualizarEdicionFila(pago, {
                                                                    voucherFecha: e.target.value,
                                                                })
                                                            }
                                                            className="border-line bg-surface text-ink focus:border-wine w-full rounded-[4px] border px-2 py-1.5 text-[12px] focus:outline-none"
                                                        />
                                                    </div>
                                                    <div>
                                                        <label className="text-mute mb-1 block text-[11px] font-medium">Nota</label>
                                                        <input
                                                            type="text"
                                                            value={edicion.nota}
                                                            placeholder="Opcional"
                                                            onChange={(e) =>
                                                                actualizarEdicionFila(pago, {
                                                                    nota: e.target.value,
                                                                })
                                                            }
                                                            className="border-line bg-surface text-ink focus:border-wine w-full rounded-[4px] border px-2.5 py-1.5 text-[12px] focus:outline-none"
                                                        />
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Zona clara: Soltar hoja aqui */}
                                            <div
                                                onDragOver={(e) => {
                                                    e.preventDefault();
                                                    if (pagoSobreArrastre !== pago.id) {
                                                        setPagoSobreArrastre(pago.id);
                                                    }
                                                }}
                                                onDragLeave={() => {
                                                    if (pagoSobreArrastre === pago.id) {
                                                        setPagoSobreArrastre(null);
                                                    }
                                                }}
                                                onDrop={(e) => manejarSoltarEnFila(e, pago)}
                                                onClick={() => {
                                                    if (hojaActivaUid && hojasPorUid.has(hojaActivaUid)) {
                                                        asignarHojaAPago(hojaActivaUid, pago);
                                                    }
                                                }}
                                                className={`flex flex-col items-center justify-center rounded-[4px] border p-2.5 text-center transition-colors md:col-span-4 ${
                                                    arrastrandoEncima
                                                        ? 'border-wine bg-tint'
                                                        : hojaAsignada
                                                          ? 'border-line bg-tint/60'
                                                          : hojaActivaUid
                                                            ? 'border-wine bg-page hover:bg-tint cursor-pointer border-dashed'
                                                            : 'border-line bg-page border-dashed'
                                                }`}
                                            >
                                                {hojaAsignada ? (
                                                    <div className="flex w-full items-center justify-between gap-2">
                                                        <div className="flex min-w-0 items-center gap-2">
                                                            <img
                                                                src={hojaAsignada.miniaturaUrl}
                                                                alt={`Hoja asignada pág. ${hojaAsignada.numeroPagina}`}
                                                                className="border-line bg-surface h-20 w-16 shrink-0 rounded-[3px] border object-contain"
                                                            />
                                                            <div className="min-w-0 text-left">
                                                                <SigiCodeBadge>
                                                                    Pág. {hojaAsignada.numeroPagina}
                                                                    {hojaAsignada.esCopia ? ' · Copia' : ''}
                                                                </SigiCodeBadge>
                                                                <p className="text-mute mt-1 truncate text-[11px]" title={hojaAsignada.archivoNombre}>
                                                                    {hojaAsignada.archivoNombre}
                                                                </p>
                                                                <button
                                                                    type="button"
                                                                    onClick={(e) => {
                                                                        e.stopPropagation();
                                                                        setHojaVistaGrandeUid(hojaAsignada.uid);
                                                                    }}
                                                                    className="text-wine mt-1 inline-flex items-center gap-1 text-[11px] font-medium hover:underline"
                                                                >
                                                                    <Maximize2 size={16} strokeWidth={1.5} />
                                                                    <span>Ampliar</span>
                                                                </button>
                                                            </div>
                                                        </div>

                                                        <button
                                                            type="button"
                                                            onClick={(e) => {
                                                                e.stopPropagation();
                                                                desasignarHojaDePago(pago.id);
                                                            }}
                                                            title="Desasignar hoja"
                                                            className="border-line bg-surface text-mute hover:bg-page hover:text-debt shrink-0 rounded-[4px] border p-1.5"
                                                        >
                                                            <X size={16} strokeWidth={1.5} />
                                                        </button>
                                                    </div>
                                                ) : (
                                                    <div className="py-3">
                                                        <p className="text-ink text-[13px] font-medium">Soltar hoja aquí</p>
                                                        <p className="text-mute mt-0.5 text-[11px]">
                                                            {hojaActivaUid
                                                                ? 'Haga clic aquí para pegar la hoja seleccionada'
                                                                : 'Arrastre una tarjeta desde la bandeja izquierda'}
                                                        </p>
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </section>
            </div>

            {asignacionesValidas.length > 0 && (
                <div className="border-line bg-tint flex flex-wrap items-center justify-between gap-3 rounded-[4px] border px-4 py-3">
                    <span className="text-ink text-[13px]">
                        Listo para recortar y enviar <strong>{asignacionesValidas.length}</strong> voucher(s) PDF a la cola de Google Drive.
                    </span>
                    <SigiButton type="submit" variant="primary" icon={Save} loading={guardando}>
                        Guardar todo ({asignacionesValidas.length} vouchers)
                    </SigiButton>
                </div>
            )}

            {/* Modal para ver en grande el voucher */}
            <SigiModal
                open={Boolean(hojaVistaGrande)}
                onClose={() => setHojaVistaGrandeUid(null)}
                title={
                    hojaVistaGrande
                        ? `Vista ampliada · Página ${hojaVistaGrande.numeroPagina}${hojaVistaGrande.esCopia ? ' (Copia)' : ''}`
                        : 'Vista ampliada de hoja PDF'
                }
                subtitle={hojaVistaGrande?.archivoNombre}
                footer={
                    hojaVistaGrande ? (
                        <>
                            <SigiButton
                                type="button"
                                variant="secondary"
                                icon={RotateCcw}
                                onClick={() => void bandeja.rotarHoja(hojaVistaGrande.uid, -90)}
                            >
                                Rotar 90° izq.
                            </SigiButton>
                            <SigiButton
                                type="button"
                                variant="secondary"
                                icon={RotateCw}
                                onClick={() => void bandeja.rotarHoja(hojaVistaGrande.uid, 90)}
                            >
                                Rotar 90° der.
                            </SigiButton>
                            <SigiButton type="button" variant="primary" onClick={() => setHojaVistaGrandeUid(null)}>
                                Cerrar vista
                            </SigiButton>
                        </>
                    ) : undefined
                }
            >
                <div className="border-line bg-page flex justify-center overflow-auto rounded-[4px] border p-4">
                    <canvas ref={canvasGrandeRef} className="border-line bg-surface max-w-full border" />
                </div>
            </SigiModal>
        </form>
    );
}
