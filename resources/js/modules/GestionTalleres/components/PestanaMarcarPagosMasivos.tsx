import {
    SigiAlert,
    SigiButton,
    SigiCodeBadge,
    SigiEmptyRow,
    SigiSelect,
    SigiStatusText,
    SigiTable,
    SigiTd,
    SigiTh,
    SigiThead,
} from '@/components/sigi';
import { sigiFetch } from '@/lib/sigi-fetch';
import { CheckCircle2, CheckSquare, RotateCcw, Save, X } from 'lucide-react';
import { FormEvent, useEffect, useMemo, useState } from 'react';
import { ConceptoPagoItem, InscripcionTallerFila, PagoEstudianteItem } from '../types/talleres';

export interface FilaConceptoAlumno {
    alumno: InscripcionTallerFila;
    pago: PagoEstudianteItem;
}

interface BorradorFilaMasiva {
    pagoCompleto: boolean;
    montoPagado: string;
    voucherNumero: string;
    voucherFecha: string;
    nota: string;
}

interface PestanaMarcarPagosMasivosProps {
    tallerId: number;
    anioEscolarId: number;
    anioCerrado: boolean;
    puedeCorregir: boolean;
    concepto: ConceptoPagoItem | null;
    filasConcepto: FilaConceptoAlumno[];
    onPagosActualizados: (pagosActualizados: PagoEstudianteItem[]) => void;
}

export function PestanaMarcarPagosMasivos({
    tallerId,
    anioEscolarId,
    anioCerrado,
    puedeCorregir,
    concepto,
    filasConcepto,
    onPagosActualizados,
}: PestanaMarcarPagosMasivosProps) {
    const [filtroVista, setFiltroVista] = useState<'pendientes' | 'todos'>('pendientes');
    const [borradores, setBorradores] = useState<Record<number, BorradorFilaMasiva>>({});
    const [guardando, setGuardando] = useState(false);
    const [mensaje, setMensaje] = useState<{ tipo: 'ok' | 'error'; texto: string } | null>(null);

    // Al cambiar de concepto, limpia borradores sin guardar del concepto anterior
    useEffect(() => {
        setBorradores({});
        setMensaje(null);
    }, [concepto?.id, tallerId]);

    const esFilaEditable = (pago: PagoEstudianteItem): boolean => {
        if (pago.estado === 'transferido') return false;
        if (anioCerrado) {
            return pago.estado === 'deuda' || pago.estado === 'parcial';
        }
        if (pago.estado === 'pagado') {
            return puedeCorregir;
        }
        return true;
    };

    const filasVisibles = useMemo(() => {
        return filasConcepto.filter(({ pago }) => {
            if (borradores[pago.id]) return true;
            if (filtroVista === 'pendientes') {
                return pago.estado === 'deuda' || pago.estado === 'parcial';
            }
            return true;
        });
    }, [filasConcepto, filtroVista, borradores]);

    const actualizarBorrador = (pago: PagoEstudianteItem, cambios: Partial<BorradorFilaMasiva>) => {
        setBorradores((prev) => {
            const actual: BorradorFilaMasiva = prev[pago.id] ?? {
                pagoCompleto: false,
                montoPagado: pago.monto_pagado !== null ? pago.monto_pagado.toFixed(2) : '',
                voucherNumero: pago.voucher_numero ?? '',
                voucherFecha: pago.voucher_fecha ?? '',
                nota: pago.nota ?? '',
            };
            return {
                ...prev,
                [pago.id]: {
                    ...actual,
                    ...cambios,
                },
            };
        });
    };

    const descartarFila = (pagoId: number) => {
        setBorradores((prev) => {
            const copia = { ...prev };
            delete copia[pagoId];
            return copia;
        });
    };

    const alternarPagoCompleto = (pago: PagoEstudianteItem, marcado: boolean) => {
        if (!marcado) {
            descartarFila(pago.id);
            return;
        }

        const actual = borradores[pago.id];
        setBorradores((prev) => ({
            ...prev,
            [pago.id]: {
                pagoCompleto: true,
                montoPagado: pago.monto.toFixed(2),
                voucherNumero: actual?.voucherNumero ?? pago.voucher_numero ?? '',
                voucherFecha: actual?.voucherFecha ?? pago.voucher_fecha ?? '',
                nota: actual?.nota ?? pago.nota ?? '',
            },
        }));
    };

    const cambiarMontoFila = (pago: PagoEstudianteItem, valor: string) => {
        if (valor.trim() === '' && pago.estado === 'deuda') {
            const actual = borradores[pago.id];
            const tieneExtra = Boolean(actual?.voucherNumero.trim()) || Boolean(actual?.voucherFecha.trim()) || Boolean(actual?.nota.trim());
            if (!tieneExtra) {
                descartarFila(pago.id);
                return;
            }
        }

        const num = parseFloat(valor);
        const igualaCuota = !Number.isNaN(num) && Math.abs(num - pago.monto) < 0.005;

        actualizarBorrador(pago, {
            montoPagado: valor,
            pagoCompleto: igualaCuota,
        });
    };

    const marcarVisiblesComoCompleto = () => {
        setBorradores((prev) => {
            const siguiente = { ...prev };
            for (const { pago } of filasVisibles) {
                if (!esFilaEditable(pago)) continue;
                if (pago.estado === 'pagado') continue;
                const previo = siguiente[pago.id];
                siguiente[pago.id] = {
                    pagoCompleto: true,
                    montoPagado: pago.monto.toFixed(2),
                    voucherNumero: previo?.voucherNumero ?? pago.voucher_numero ?? '',
                    voucherFecha: previo?.voucherFecha ?? pago.voucher_fecha ?? '',
                    nota: previo?.nota ?? pago.nota ?? '',
                };
            }
            return siguiente;
        });
    };

    const filasParaGuardar = useMemo(() => {
        const mapaPagos = new Map<number, PagoEstudianteItem>();
        for (const { pago } of filasConcepto) {
            mapaPagos.set(pago.id, pago);
        }

        const lista: { pago: PagoEstudianteItem; borrador: BorradorFilaMasiva }[] = [];
        for (const [idStr, borrador] of Object.entries(borradores)) {
            const pago = mapaPagos.get(Number(idStr));
            if (!pago || !esFilaEditable(pago)) continue;
            if (borrador.montoPagado.trim() === '') continue;
            lista.push({ pago, borrador });
        }
        return lista;
    }, [borradores, filasConcepto, anioCerrado, puedeCorregir]);

    const guardarLoteMasivo = async (e: FormEvent) => {
        e.preventDefault();
        if (filasParaGuardar.length === 0) return;

        for (const { pago, borrador } of filasParaGuardar) {
            const num = parseFloat(borrador.montoPagado);
            if (Number.isNaN(num) || (pago.monto > 0 && num <= 0) || num < 0) {
                setMensaje({
                    tipo: 'error',
                    texto: 'Revise los montos marcados: cada monto pagado debe ser mayor a S/ 0.00.',
                });
                return;
            }
        }

        setGuardando(true);
        setMensaje(null);

        try {
            const formData = new FormData();
            formData.append('anio_escolar_id', String(anioEscolarId));

            filasParaGuardar.forEach(({ pago, borrador }, idx) => {
                formData.append(`items[${idx}][pago_id]`, String(pago.id));
                formData.append(`items[${idx}][monto_pagado]`, borrador.montoPagado.trim());
                formData.append(`items[${idx}][voucher_numero]`, borrador.voucherNumero.trim());
                formData.append(`items[${idx}][voucher_fecha]`, borrador.voucherFecha.trim());
                formData.append(`items[${idx}][nota]`, borrador.nota.trim());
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
                    texto: primerError ?? 'No se pudo guardar el lote de pagos.',
                });
                return;
            }

            onPagosActualizados(payload.pagos);
            setBorradores({});
            setMensaje({
                tipo: 'ok',
                texto:
                    payload.mensaje ??
                    `Se guardaron ${payload.pagos.length} pago(s) correctamente. Ahora puede ir a la pestaña 2 si desea arrastrar vouchers PDF.`,
            });
        } catch {
            setMensaje({
                tipo: 'error',
                texto: 'Error de conexión al guardar los pagos en lote.',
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

    return (
        <form onSubmit={(e) => void guardarLoteMasivo(e)} className="space-y-4">
            {mensaje && (
                <SigiAlert tone={mensaje.tipo === 'ok' ? 'info' : 'deuda'} icon={CheckCircle2}>
                    {mensaje.texto}
                </SigiAlert>
            )}

            <div className="border-line bg-surface flex flex-wrap items-center justify-between gap-3 rounded-[4px] border px-4 py-3.5">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="w-64">
                        <SigiSelect
                            aria-label="Mostrar alumnos en tabla masiva"
                            value={filtroVista}
                            onChange={(e) => setFiltroVista(e.target.value as 'pendientes' | 'todos')}
                            options={[
                                { value: 'pendientes', label: 'Pendientes (deuda y parcial)' },
                                { value: 'todos', label: 'Ver todos' },
                            ]}
                        />
                    </div>
                    <span className="text-mute text-[13px]">
                        Cuota de <strong className="text-ink">{concepto.nombre}</strong>:{' '}
                        <strong className="text-ink font-mono">S/ {concepto.monto.toFixed(2)}</strong> · {filasVisibles.length} estudiante(s) en vista
                    </span>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <SigiButton
                        type="button"
                        variant="secondary"
                        icon={CheckSquare}
                        disabled={filasVisibles.length === 0}
                        onClick={marcarVisiblesComoCompleto}
                    >
                        Marcar visibles completo
                    </SigiButton>
                    {Object.keys(borradores).length > 0 && (
                        <SigiButton type="button" variant="ghost" icon={RotateCcw} onClick={() => setBorradores({})}>
                            Limpiar marcas
                        </SigiButton>
                    )}
                    <SigiButton type="submit" variant="primary" icon={Save} loading={guardando} disabled={filasParaGuardar.length === 0}>
                        Guardar pagos marcados ({filasParaGuardar.length})
                    </SigiButton>
                </div>
            </div>

            <SigiTable>
                <SigiThead>
                    <tr>
                        <SigiTh>Estudiante / Salón</SigiTh>
                        <SigiTh>Estado actual</SigiTh>
                        <SigiTh>Pagó completo</SigiTh>
                        <SigiTh>Monto pagado (S/) *</SigiTh>
                        <SigiTh>N.º Voucher (opc.)</SigiTh>
                        <SigiTh>Fecha (opc.)</SigiTh>
                        <SigiTh>Nota (opc.)</SigiTh>
                    </tr>
                </SigiThead>
                <tbody>
                    {filasVisibles.length === 0 ? (
                        <SigiEmptyRow colSpan={7}>
                            No hay estudiantes pendientes en este concepto para el grado y sección filtrados. Cambie a «Ver todos» si desea revisar
                            los alumnos al día.
                        </SigiEmptyRow>
                    ) : (
                        filasVisibles.map(({ alumno, pago }) => {
                            const editable = esFilaEditable(pago);
                            const borrador = borradores[pago.id];
                            const tocado = Boolean(borrador);
                            const valorMonto = borrador ? borrador.montoPagado : pago.monto_pagado !== null ? pago.monto_pagado.toFixed(2) : '';

                            const numMonto = parseFloat(valorMonto);
                            const montoEsNumero = !Number.isNaN(numMonto);

                            return (
                                <tr key={pago.id} className={tocado ? 'bg-tint/70' : 'hover:bg-tint'}>
                                    <SigiTd>
                                        <p className="text-ink font-medium">{alumno.nombre_completo}</p>
                                        <div className="text-mute mt-1 flex flex-wrap items-center gap-1.5 text-[12px]">
                                            <SigiCodeBadge>
                                                {alumno.grado} {alumno.seccion}
                                            </SigiCodeBadge>
                                            {alumno.numero_documento && (
                                                <SigiCodeBadge>
                                                    {(alumno.tipo_documento ?? 'DOC').toUpperCase()} {alumno.numero_documento}
                                                </SigiCodeBadge>
                                            )}
                                        </div>
                                    </SigiTd>

                                    <SigiTd>
                                        {pago.estado === 'pagado' ? (
                                            <div>
                                                <SigiStatusText tone="normal">Pagado</SigiStatusText>
                                                <p className="text-mute font-mono text-[11px]">S/ {(pago.monto_pagado ?? pago.monto).toFixed(2)}</p>
                                            </div>
                                        ) : pago.estado === 'parcial' ? (
                                            <div>
                                                <SigiStatusText tone="pendiente">Parcial</SigiStatusText>
                                                <p className="text-mute font-mono text-[11px]">Abonó: S/ {(pago.monto_pagado ?? 0).toFixed(2)}</p>
                                                <p className="text-debt font-mono text-[11px]">Falta: S/ {pago.saldo_pendiente.toFixed(2)}</p>
                                            </div>
                                        ) : (
                                            <div>
                                                <SigiStatusText tone="deuda">Con deuda</SigiStatusText>
                                                <p className="text-debt font-mono text-[11px]">Falta: S/ {pago.saldo_pendiente.toFixed(2)}</p>
                                            </div>
                                        )}
                                    </SigiTd>

                                    <SigiTd>
                                        {editable ? (
                                            <label className="text-ink inline-flex cursor-pointer items-center gap-2 text-[13px]">
                                                <input
                                                    type="checkbox"
                                                    checked={Boolean(borrador?.pagoCompleto)}
                                                    onChange={(e) => alternarPagoCompleto(pago, e.target.checked)}
                                                    className="border-line accent-wine focus:outline-wine h-4 w-4 rounded-[3px] border focus:outline-2 focus:outline-offset-2"
                                                />
                                                <span>Pagó completo</span>
                                            </label>
                                        ) : (
                                            <span className="text-mute text-[12px]">Solo lectura</span>
                                        )}
                                    </SigiTd>

                                    <SigiTd>
                                        {editable ? (
                                            <div className="space-y-1">
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    aria-label={`Monto pagado de ${alumno.nombre_completo}`}
                                                    value={valorMonto}
                                                    placeholder={`0.00 / ${pago.monto.toFixed(2)}`}
                                                    onChange={(e) => cambiarMontoFila(pago, e.target.value)}
                                                    className="border-line bg-surface text-ink focus:border-wine w-32 rounded-[4px] border px-2.5 py-1.5 font-mono text-[13px] focus:outline-none"
                                                />
                                                {tocado && valorMonto.trim() !== '' && (
                                                    <div>
                                                        {!montoEsNumero || (pago.monto > 0 && numMonto <= 0) ? (
                                                            <SigiStatusText tone="deuda" className="text-[12px]">
                                                                Indique monto &gt; 0
                                                            </SigiStatusText>
                                                        ) : pago.monto > 0 && numMonto < pago.monto ? (
                                                            <SigiStatusText tone="pendiente" className="text-[12px]">
                                                                Parcial · Falta S/ {(pago.monto - numMonto).toFixed(2)}
                                                            </SigiStatusText>
                                                        ) : (
                                                            <SigiStatusText tone="normal" className="text-[12px]">
                                                                Completo
                                                            </SigiStatusText>
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        ) : (
                                            <span className="text-mute font-mono text-[13px]">S/ {(pago.monto_pagado ?? pago.monto).toFixed(2)}</span>
                                        )}
                                    </SigiTd>

                                    <SigiTd>
                                        <input
                                            type="text"
                                            disabled={!editable}
                                            aria-label={`Voucher de ${alumno.nombre_completo}`}
                                            value={borrador ? borrador.voucherNumero : (pago.voucher_numero ?? '')}
                                            placeholder="Opcional"
                                            onChange={(e) =>
                                                actualizarBorrador(pago, {
                                                    voucherNumero: e.target.value,
                                                    montoPagado: borrador?.montoPagado ?? (pago.monto_pagado ?? pago.monto).toFixed(2),
                                                    pagoCompleto: borrador?.pagoCompleto ?? (pago.monto_pagado ?? pago.monto) >= pago.monto,
                                                })
                                            }
                                            className="border-line bg-surface text-ink focus:border-wine w-28 rounded-[4px] border px-2.5 py-1.5 font-mono text-[12px] focus:outline-none disabled:opacity-60"
                                        />
                                    </SigiTd>

                                    <SigiTd>
                                        <input
                                            type="date"
                                            disabled={!editable}
                                            aria-label={`Fecha de voucher de ${alumno.nombre_completo}`}
                                            value={borrador ? borrador.voucherFecha : (pago.voucher_fecha ?? '')}
                                            onChange={(e) =>
                                                actualizarBorrador(pago, {
                                                    voucherFecha: e.target.value,
                                                    montoPagado: borrador?.montoPagado ?? (pago.monto_pagado ?? pago.monto).toFixed(2),
                                                    pagoCompleto: borrador?.pagoCompleto ?? (pago.monto_pagado ?? pago.monto) >= pago.monto,
                                                })
                                            }
                                            className="border-line bg-surface text-ink focus:border-wine w-34 rounded-[4px] border px-2 py-1.5 text-[12px] focus:outline-none disabled:opacity-60"
                                        />
                                    </SigiTd>

                                    <SigiTd>
                                        <div className="flex items-center gap-1.5">
                                            <input
                                                type="text"
                                                disabled={!editable}
                                                aria-label={`Nota de ${alumno.nombre_completo}`}
                                                value={borrador ? borrador.nota : (pago.nota ?? '')}
                                                placeholder="Opcional..."
                                                onChange={(e) =>
                                                    actualizarBorrador(pago, {
                                                        nota: e.target.value,
                                                        montoPagado: borrador?.montoPagado ?? (pago.monto_pagado ?? pago.monto).toFixed(2),
                                                        pagoCompleto: borrador?.pagoCompleto ?? (pago.monto_pagado ?? pago.monto) >= pago.monto,
                                                    })
                                                }
                                                className="border-line bg-surface text-ink focus:border-wine w-full min-w-[120px] rounded-[4px] border px-2.5 py-1.5 text-[12px] focus:outline-none disabled:opacity-60"
                                            />
                                            {tocado && (
                                                <button
                                                    type="button"
                                                    onClick={() => descartarFila(pago.id)}
                                                    title="Descartar cambios de esta fila"
                                                    className="border-line bg-surface text-mute hover:bg-page hover:text-debt inline-flex rounded-[4px] border p-1.5"
                                                >
                                                    <X size={16} strokeWidth={1.5} />
                                                </button>
                                            )}
                                        </div>
                                    </SigiTd>
                                </tr>
                            );
                        })
                    )}
                </tbody>
            </SigiTable>

            {filasParaGuardar.length > 0 && (
                <div className="border-line bg-tint flex flex-wrap items-center justify-between gap-3 rounded-[4px] border px-4 py-3">
                    <span className="text-ink text-[13px]">
                        Se enviarán únicamente las <strong>{filasParaGuardar.length}</strong> fila(s) modificadas. Los demás estudiantes permanecerán
                        sin cambios.
                    </span>
                    <SigiButton type="submit" variant="primary" icon={Save} loading={guardando}>
                        Guardar pagos marcados ({filasParaGuardar.length})
                    </SigiButton>
                </div>
            )}
        </form>
    );
}
