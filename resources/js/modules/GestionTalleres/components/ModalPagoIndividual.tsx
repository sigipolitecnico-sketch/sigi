import { SigiButton, SigiCodeBadge, SigiInput, SigiModal, SigiStatusText, SigiTextarea } from '@/components/sigi';
import { router } from '@inertiajs/react';
import { ClipboardPaste, ExternalLink, FileUp, RotateCcw, Trash2 } from 'lucide-react';
import { ClipboardEvent, FormEvent, useEffect, useState } from 'react';
import { InscripcionTallerFila, PagoEstudianteItem } from '../types/talleres';

export type ModoAccionPago = 'registrar' | 'corregir' | 'revertir';

interface ModalPagoIndividualProps {
    abierto: boolean;
    modo: ModoAccionPago;
    estudiante: InscripcionTallerFila | null;
    pago: PagoEstudianteItem | null;
    fechaHoy: string;
    anioCerrado: boolean;
    onClose: () => void;
}

export function ModalPagoIndividual({ abierto, modo, estudiante, pago, fechaHoy, anioCerrado, onClose }: ModalPagoIndividualProps) {
    const [voucherNumero, setVoucherNumero] = useState('');
    const [voucherFecha, setVoucherFecha] = useState(fechaHoy);
    const [montoPagado, setMontoPagado] = useState('');
    const [abonoHoy, setAbonoHoy] = useState('');
    const [nota, setNota] = useState('');
    const [motivo, setMotivo] = useState('');
    const [archivo, setArchivo] = useState<File | null>(null);
    const [previewImagenUrl, setPreviewImagenUrl] = useState<string | null>(null);
    const [procesando, setProcesando] = useState(false);
    const [errores, setErrores] = useState<Record<string, string>>({});

    useEffect(() => {
        if (!abierto || !pago) return;

        setErrores({});
        setArchivo(null);
        setPreviewImagenUrl(null);
        setMotivo('');

        if (modo === 'registrar') {
            if (pago.estado === 'parcial') {
                const abonadoPrevio = pago.monto_pagado ?? 0;
                const faltante = Math.max(0, pago.monto - abonadoPrevio);
                setVoucherNumero(pago.voucher_numero ?? '');
                setVoucherFecha(pago.voucher_fecha ?? fechaHoy);
                setAbonoHoy(faltante.toFixed(2));
                setMontoPagado(pago.monto.toFixed(2));
                setNota(pago.nota ?? '');
            } else {
                setVoucherNumero('');
                setVoucherFecha(fechaHoy);
                setAbonoHoy('');
                setMontoPagado(pago.monto.toFixed(2));
                setNota('');
            }
        } else {
            setVoucherNumero(pago.voucher_numero ?? '');
            setVoucherFecha(pago.voucher_fecha ?? fechaHoy);
            setAbonoHoy('');
            setMontoPagado((pago.monto_pagado ?? pago.monto).toFixed(2));
            setNota(pago.nota ?? '');
        }
    }, [abierto, pago, modo, fechaHoy]);

    useEffect(() => {
        return () => {
            if (previewImagenUrl) {
                URL.revokeObjectURL(previewImagenUrl);
            }
        };
    }, [previewImagenUrl]);

    const seleccionarArchivo = (nuevoArchivo: File | null) => {
        if (previewImagenUrl) {
            URL.revokeObjectURL(previewImagenUrl);
            setPreviewImagenUrl(null);
        }
        setArchivo(nuevoArchivo);
        if (nuevoArchivo && nuevoArchivo.type.startsWith('image/')) {
            setPreviewImagenUrl(URL.createObjectURL(nuevoArchivo));
        }
    };

    const manejarPegadoPortapapeles = (e: ClipboardEvent<HTMLDivElement>) => {
        if (modo === 'revertir') return;

        const items = e.clipboardData?.items;
        if (!items) return;

        for (let i = 0; i < items.length; i++) {
            const item = items[i];
            if (item.type.startsWith('image/')) {
                const blob = item.getAsFile();
                if (blob) {
                    const ext = blob.type.split('/')[1] || 'png';
                    const filePegado = new File([blob], `captura_voucher_${Date.now()}.${ext}`, {
                        type: blob.type,
                    });
                    seleccionarArchivo(filePegado);
                    e.preventDefault();
                    break;
                }
            }
        }
    };

    const cambiarAbonoAdicional = (valor: string) => {
        setAbonoHoy(valor);
        if (!pago) return;
        const previo = pago.monto_pagado ?? 0;
        const num = parseFloat(valor);
        if (!Number.isNaN(num) && num >= 0) {
            setMontoPagado((previo + num).toFixed(2));
        }
    };

    const enviarFormulario = (e: FormEvent) => {
        e.preventDefault();
        if (!pago) return;

        setProcesando(true);
        setErrores({});

        if (modo === 'revertir') {
            router.post(
                route('talleres.pagos.revertir', pago.id),
                { motivo },
                {
                    preserveScroll: true,
                    onFinish: () => setProcesando(false),
                    onSuccess: () => onClose(),
                    onError: (errs) => setErrores(errs as Record<string, string>),
                },
            );
            return;
        }

        const rutaDestino = modo === 'registrar' ? route('talleres.pagos.registrar', pago.id) : route('talleres.pagos.corregir', pago.id);

        const payload: Record<string, string | File> = {
            voucher_numero: voucherNumero,
            voucher_fecha: voucherFecha,
            monto_pagado: montoPagado,
            nota,
        };

        if (modo === 'corregir') {
            payload.motivo = motivo;
        }
        if (archivo) {
            payload.evidencia = archivo;
        }

        router.post(rutaDestino, payload, {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => setProcesando(false),
            onSuccess: () => onClose(),
            onError: (errs) => setErrores(errs as Record<string, string>),
        });
    };

    if (!estudiante || !pago) {
        return null;
    }

    const esParcialEnRegistro = modo === 'registrar' && pago.estado === 'parcial';
    const abonadoPrevio = pago.monto_pagado ?? 0;
    const saldoActual = pago.saldo_pendiente ?? Math.max(0, pago.monto - abonadoPrevio);
    const montoIngresadoNum = parseFloat(montoPagado);
    const montoValido = !Number.isNaN(montoIngresadoNum) && montoIngresadoNum > 0;
    const faltanteProyectado = montoValido ? Math.max(0, pago.monto - montoIngresadoNum) : pago.monto;
    const quedaraParcial = montoValido && pago.monto > 0 && montoIngresadoNum < pago.monto;

    const titulo =
        modo === 'registrar'
            ? anioCerrado
                ? esParcialEnRegistro
                    ? 'Regularizar Saldo Parcial en Año Cerrado'
                    : 'Regularizar Deuda en Año Cerrado'
                : esParcialEnRegistro
                  ? 'Completar o Abonar Pago Parcial'
                  : 'Registrar Pago Individual'
            : modo === 'corregir'
              ? 'Corregir Datos o Reemplazar Voucher'
              : 'Revertir Pago a Estado de Deuda';

    const subtitulo = `${estudiante.nombre_completo} · ${pago.concepto_nombre} (Cuota S/ ${pago.monto.toFixed(2)})`;

    return (
        <SigiModal
            open={abierto}
            onClose={onClose}
            title={titulo}
            subtitle={subtitulo}
            maxWidthClass="max-w-4xl"
            footer={
                <>
                    <SigiButton variant="secondary" onClick={onClose}>
                        Cancelar
                    </SigiButton>
                    <SigiButton
                        type="submit"
                        form="form-pago-individual"
                        variant={modo === 'revertir' ? 'danger' : 'primary'}
                        icon={modo === 'revertir' ? RotateCcw : undefined}
                        loading={procesando}
                    >
                        {modo === 'registrar'
                            ? anioCerrado
                                ? 'Confirmar regularización'
                                : quedaraParcial
                                  ? 'Guardar pago parcial'
                                  : esParcialEnRegistro
                                    ? 'Completar cuota'
                                    : 'Registrar pago'
                            : modo === 'corregir'
                              ? 'Guardar corrección'
                              : 'Confirmar reversión a deuda'}
                    </SigiButton>
                </>
            }
        >
            <div onPaste={manejarPegadoPortapapeles}>
                <form id="form-pago-individual" onSubmit={enviarFormulario} className="space-y-4">
                    {modo === 'revertir' ? (
                        <div className="space-y-4">
                            <div className="border-line bg-tint text-ink rounded-[4px] border p-3 text-[13px]">
                                <p>
                                    Estado actual: <strong>{pago.estado === 'parcial' ? 'Pago parcial' : 'Pagado'}</strong> (Abonó S/{' '}
                                    {(pago.monto_pagado ?? pago.monto).toFixed(2)} de S/ {pago.monto.toFixed(2)}) · Comprobante:{' '}
                                    {pago.voucher_numero ? <SigiCodeBadge>{pago.voucher_numero}</SigiCodeBadge> : 'Sin número'} con fecha{' '}
                                    <strong>{pago.voucher_fecha ?? '—'}</strong>.
                                </p>
                                <p className="text-mute mt-1">
                                    Al confirmar, el concepto volverá a figurar como deuda pendiente por S/ {pago.monto.toFixed(2)}. Si tenía voucher,
                                    se quitará de este pago y se guardará aparte en la carpeta «Revertidos».
                                </p>
                            </div>

                            <SigiTextarea
                                label="Motivo obligatorio de la reversión"
                                value={motivo}
                                onChange={(e) => setMotivo(e.target.value)}
                                placeholder="Ej. Comprobante asignado por error a un estudiante homónimo..."
                                error={errores.motivo}
                                required
                            />
                        </div>
                    ) : (
                        <>
                            {anioCerrado && modo === 'registrar' && (
                                <div className="border-line bg-tint text-pend rounded-[4px] border p-3 text-[13px]">
                                    Excepción de año cerrado (Subdirección de Talleres): indique la fecha real que figura en el recibo de pago. El
                                    registro quedará marcado como regularizado en año cerrado.
                                </div>
                            )}

                            {esParcialEnRegistro && (
                                <div className="border-line bg-tint flex flex-wrap items-center justify-between gap-3 rounded-[4px] border px-4 py-3 text-[13px]">
                                    <div className="space-y-0.5">
                                        <p className="text-ink font-medium">
                                            Cuota con pago parcial previo: <span className="font-mono">Abonó: S/ {abonadoPrevio.toFixed(2)}</span> ·{' '}
                                            <span className="text-debt font-mono">Falta: S/ {saldoActual.toFixed(2)}</span>
                                        </p>
                                        <p className="text-mute text-[12px]">
                                            Puede indicar cuánto abona hoy para sumarlo automáticamente o editar directamente el monto total
                                            acumulado.
                                        </p>
                                    </div>
                                    <SigiButton
                                        type="button"
                                        variant="secondary"
                                        onClick={() => {
                                            setAbonoHoy(saldoActual.toFixed(2));
                                            setMontoPagado(pago.monto.toFixed(2));
                                        }}
                                    >
                                        Completar saldo (S/ {saldoActual.toFixed(2)})
                                    </SigiButton>
                                </div>
                            )}

                            <div className={`grid grid-cols-1 gap-4 ${esParcialEnRegistro ? 'sm:grid-cols-4' : 'sm:grid-cols-3'}`}>
                                {esParcialEnRegistro && (
                                    <SigiInput
                                        label="Nuevo abono hoy (S/)"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        mono
                                        value={abonoHoy}
                                        onChange={(e) => cambiarAbonoAdicional(e.target.value)}
                                        hint={`Se suma a S/ ${abonadoPrevio.toFixed(2)}`}
                                    />
                                )}
                                <SigiInput
                                    label={esParcialEnRegistro ? 'Monto total acumulado (S/) *' : 'Monto pagado (S/) *'}
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    mono
                                    value={montoPagado}
                                    onChange={(e) => setMontoPagado(e.target.value)}
                                    error={errores.monto_pagado}
                                    required
                                />
                                <SigiInput
                                    label="N.º de Voucher (opcional)"
                                    mono
                                    value={voucherNumero}
                                    onChange={(e) => setVoucherNumero(e.target.value)}
                                    placeholder="Ej. 004512"
                                    error={errores.voucher_numero}
                                />
                                <SigiInput
                                    label="Fecha del recibo (opcional)"
                                    type="date"
                                    value={voucherFecha}
                                    onChange={(e) => setVoucherFecha(e.target.value)}
                                    error={errores.voucher_fecha}
                                />
                            </div>

                            {/* Vista previa en vivo del estado resultante */}
                            <div className="border-line bg-page flex flex-wrap items-center justify-between gap-2 rounded-[4px] border px-3.5 py-2.5 text-[13px]">
                                <span className="text-mute">
                                    Cuota establecida: <strong className="text-ink font-mono">S/ {pago.monto.toFixed(2)}</strong>
                                </span>
                                {montoValido ? (
                                    quedaraParcial ? (
                                        <SigiStatusText tone="pendiente">
                                            Parcial · Abonó: S/ {montoIngresadoNum.toFixed(2)} · Falta: S/ {faltanteProyectado.toFixed(2)}
                                        </SigiStatusText>
                                    ) : (
                                        <SigiStatusText tone="normal">Pago completo · Saldo pendiente: S/ 0.00</SigiStatusText>
                                    )
                                ) : (
                                    <SigiStatusText tone="deuda">Indique un monto mayor a S/ 0.00</SigiStatusText>
                                )}
                            </div>

                            {/* Evidencia: archivo suelto, camara movil o Ctrl+V */}
                            <div className="border-line bg-page space-y-2 rounded-[4px] border p-3.5">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <p className="text-ink text-[13px] font-medium">Evidencia del voucher (opcional · se sube a Google Drive)</p>
                                        <p className="text-mute mt-0.5 flex items-center gap-1.5 text-[12px]">
                                            <ClipboardPaste size={16} strokeWidth={1.5} className="text-mute" />
                                            <span>
                                                Puede elegir un PDF/foto o presionar <kbd className="font-mono">Ctrl+V</kbd> para pegar una captura
                                                directa desde WhatsApp Web.
                                            </span>
                                        </p>
                                    </div>
                                    {pago.tiene_evidencia && (
                                        <a
                                            href={route('talleres.pagos.evidencia', pago.id)}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="text-wine inline-flex items-center gap-1.5 text-[12px] font-medium hover:underline"
                                        >
                                            <ExternalLink size={16} strokeWidth={1.5} />
                                            <span>Ver voucher actual</span>
                                        </a>
                                    )}
                                </div>

                                <div className="flex flex-wrap items-center gap-3 pt-1">
                                    <label className="border-line bg-surface text-ink hover:bg-tint inline-flex cursor-pointer items-center gap-2 rounded-[4px] border px-3 py-2 text-[13px] font-medium">
                                        <FileUp size={16} strokeWidth={1.5} className="text-mute" />
                                        <span>Seleccionar archivo o cámara</span>
                                        <input
                                            type="file"
                                            accept="application/pdf,image/*"
                                            capture="environment"
                                            className="hidden"
                                            onChange={(e) => seleccionarArchivo(e.target.files?.[0] ?? null)}
                                        />
                                    </label>

                                    {archivo && (
                                        <div className="text-ink flex items-center gap-2 text-[12px]">
                                            <SigiCodeBadge>{archivo.name}</SigiCodeBadge>
                                            <button
                                                type="button"
                                                onClick={() => seleccionarArchivo(null)}
                                                className="text-mute hover:text-debt inline-flex items-center gap-1"
                                            >
                                                <Trash2 size={16} strokeWidth={1.5} />
                                                <span>Quitar</span>
                                            </button>
                                        </div>
                                    )}
                                </div>

                                {previewImagenUrl && (
                                    <div className="border-line bg-surface mt-2 rounded-[4px] border p-2">
                                        <img
                                            src={previewImagenUrl}
                                            alt="Vista previa de captura de voucher"
                                            className="max-h-44 w-auto object-contain"
                                        />
                                    </div>
                                )}

                                {errores.evidencia && <p className="text-debt text-[12px]">{errores.evidencia}</p>}
                            </div>

                            <SigiInput
                                label="Nota u observación (opcional)"
                                value={nota}
                                onChange={(e) => setNota(e.target.value)}
                                placeholder="Observación breve opcional..."
                                error={errores.nota}
                            />

                            {modo === 'corregir' && (
                                <SigiTextarea
                                    label="Motivo de la corrección / reemplazo (opcional)"
                                    value={motivo}
                                    onChange={(e) => setMotivo(e.target.value)}
                                    placeholder="Opcional: indique por qué se corrige o adjunta el comprobante..."
                                    error={errores.motivo}
                                />
                            )}
                        </>
                    )}
                </form>
            </div>
        </SigiModal>
    );
}
