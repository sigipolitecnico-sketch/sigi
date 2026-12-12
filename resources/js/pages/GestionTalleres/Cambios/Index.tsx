import {
    ModuloClave,
    SigiButton,
    SigiCodeBadge,
    SigiConfirmModal,
    SigiEmptyRow,
    SigiInput,
    SigiLayout,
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
import {
    AnioResumen,
    CambioTallerRegistro,
    GradoOpcion,
    InscritoCambioItem,
    SeccionOpcion,
    TallerResumen,
} from '@/modules/GestionTalleres/types/talleres';
import { Link, useForm } from '@inertiajs/react';
import { ArrowLeftRight, Eye, X } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

interface CambiosIndexProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    talleresActivos: TallerResumen[];
    grados: GradoOpcion[];
    secciones: SeccionOpcion[];
    inscritos: InscritoCambioItem[];
    cambios: CambioTallerRegistro[];
    fechaHoy: string;
}

export default function Index({ moduloActual, anioSeleccionado, talleresActivos, secciones, inscritos, cambios, fechaHoy }: CambiosIndexProps) {
    const { can, puedeEditarAnio } = useSigiPermisos();
    const puedeCambiar = puedeEditarAnio(false) && can('talleres.cambiar_taller');
    const puedeFicha = can('talleres.ficha_deudas');

    const [termino, setTermino] = useState('');
    const [mostrarSugerencias, setMostrarSugerencias] = useState(false);
    const [seleccionado, setSeleccionado] = useState<InscritoCambioItem | null>(null);
    const [confirmacionAbierta, setConfirmacionAbierta] = useState(false);

    const form = useForm({
        taller_destino_id: '',
        seccion_destino_id: '',
        fecha_cambio: fechaHoy,
        motivo: '',
    });

    const sugerencias = useMemo(() => {
        const q = termino.trim().toLowerCase();
        const elegibles = inscritos.filter((i) => i.estado_matricula === 'matriculado');
        if (!q) {
            return elegibles.slice(0, 12);
        }

        return elegibles
            .filter(
                (i) =>
                    i.nombre_completo.toLowerCase().includes(q) ||
                    (i.numero_documento ?? '').toLowerCase().includes(q) ||
                    (i.codigo_siagie ?? '').includes(q) ||
                    `${i.grado} ${i.seccion}`.toLowerCase().includes(q) ||
                    i.taller_nombre.toLowerCase().includes(q) ||
                    i.taller_codigo.toLowerCase().includes(q),
            )
            .slice(0, 15);
    }, [inscritos, termino]);

    const talleresDestino = useMemo(() => {
        if (!seleccionado) return [];
        return talleresActivos.filter((t) => t.id !== seleccionado.taller_id);
    }, [talleresActivos, seleccionado]);

    const seccionesMismoGrado = useMemo(() => {
        if (!seleccionado) return [];
        return secciones.filter((s) => s.grado_id === seleccionado.grado_id);
    }, [secciones, seleccionado]);

    const tallerDestinoNombre = useMemo(() => {
        return talleresDestino.find((t) => String(t.id) === form.data.taller_destino_id)?.nombre ?? 'nuevo taller';
    }, [talleresDestino, form.data.taller_destino_id]);

    const elegirEstudiante = (est: InscritoCambioItem) => {
        setSeleccionado(est);
        setTermino(est.nombre_completo);
        setMostrarSugerencias(false);

        const disponibles = talleresActivos.filter((t) => t.id !== est.taller_id);
        form.clearErrors();
        form.setData({
            taller_destino_id: disponibles[0]?.id ? String(disponibles[0].id) : '',
            seccion_destino_id: String(est.seccion_id),
            fecha_cambio: fechaHoy,
            motivo: '',
        });
    };

    const limpiarSeleccion = () => {
        setSeleccionado(null);
        setTermino('');
        form.clearErrors();
    };

    const preValidarCambio = (e: FormEvent) => {
        e.preventDefault();
        if (!seleccionado || !form.data.taller_destino_id || !form.data.motivo.trim()) return;
        setConfirmacionAbierta(true);
    };

    const ejecutarCambio = () => {
        if (!seleccionado) return;

        form.post(route('talleres.inscripciones.cambiar', seleccionado.inscripcion_id), {
            preserveScroll: true,
            onSuccess: () => {
                setConfirmacionAbierta(false);
                setSeleccionado(null);
                setTermino('');
                form.reset('motivo');
            },
            onError: () => setConfirmacionAbierta(false),
        });
    };

    return (
        <SigiLayout title="Cambios de Taller" moduloActual={moduloActual} esModuloAnual>
            <SigiPageHeader backHref={route('talleres.index')} backLabel="Inicio de Talleres" title="Cambios de Taller" />

            <section className="border-line bg-surface space-y-5 rounded-xl border p-5 shadow-2xs">
                <h2 className="text-ink text-[16px] font-semibold tracking-tight">Nuevo cambio de taller</h2>

                <div className="relative">
                    <div className="flex items-end gap-2">
                        <div className="flex-1">
                            <SigiInput
                                label="Buscar estudiante activo en taller"
                                value={termino}
                                onFocus={() => setMostrarSugerencias(true)}
                                onChange={(e) => {
                                    setTermino(e.target.value);
                                    setMostrarSugerencias(true);
                                    if (seleccionado && e.target.value !== seleccionado.nombre_completo) {
                                        setSeleccionado(null);
                                    }
                                }}
                                placeholder="Escriba apellidos, nombres, DNI, SIAGIE, sección o taller..."
                            />
                        </div>
                        {termino && (
                            <SigiButton variant="secondary" icon={X} onClick={limpiarSeleccion}>
                                Limpiar
                            </SigiButton>
                        )}
                    </div>

                    {mostrarSugerencias && !seleccionado && (
                        <div className="divide-line border-line bg-surface absolute z-30 mt-1 max-h-80 w-full divide-y overflow-y-auto rounded-xl border shadow-sm">
                            {sugerencias.length === 0 ? (
                                <p className="text-mute px-4 py-3 text-[13px]">
                                    No se encontraron estudiantes activos con taller para &laquo;{termino}&raquo;.
                                </p>
                            ) : (
                                sugerencias.map((est) => (
                                    <button
                                        key={est.inscripcion_id}
                                        type="button"
                                        onClick={() => elegirEstudiante(est)}
                                        className="hover:bg-tint flex w-full flex-wrap items-center justify-between gap-3 px-4 py-3 text-left transition-colors"
                                    >
                                        <div className="space-y-1">
                                            <p className="text-ink text-[14px] font-medium">{est.nombre_completo}</p>
                                            <div className="text-mute flex flex-wrap items-center gap-2 text-[12px]">
                                                <SigiCodeBadge>
                                                    {est.grado} {est.seccion}
                                                </SigiCodeBadge>
                                                <SigiCodeBadge>
                                                    {est.taller_codigo} · {est.taller_nombre}
                                                </SigiCodeBadge>
                                                {est.numero_documento && (
                                                    <span className="font-mono">
                                                        {(est.tipo_documento ?? '').toUpperCase()} {est.numero_documento}
                                                    </span>
                                                )}
                                                {est.codigo_siagie && <span className="font-mono">SIAGIE {est.codigo_siagie}</span>}
                                            </div>
                                        </div>
                                        <div className="text-right text-[12px]">
                                            {!est.tiene_deuda ? (
                                                <SigiStatusText tone="ok">Pagó</SigiStatusText>
                                            ) : est.estado_cuenta === 'pago_parcial' ? (
                                                <SigiStatusText tone="pendiente">Pago parcial</SigiStatusText>
                                            ) : (
                                                <SigiStatusText tone="neutral">Sin registro</SigiStatusText>
                                            )}
                                        </div>
                                    </button>
                                ))
                            )}
                        </div>
                    )}
                </div>

                {seleccionado ? (
                    <form onSubmit={preValidarCambio} className="border-line space-y-5 border-t pt-5">
                        <div className="border-line bg-tint flex flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3">
                            <div>
                                <p className="text-ink text-[15px] font-medium">{seleccionado.nombre_completo}</p>
                                <p className="text-mute mt-0.5 text-[13px]">
                                    Actualmente en{' '}
                                    <strong className="text-ink">
                                        {seleccionado.taller_codigo} · {seleccionado.taller_nombre}
                                    </strong>{' '}
                                    — Salón{' '}
                                    <strong className="text-ink">
                                        {seleccionado.grado} {seleccionado.seccion}
                                    </strong>
                                </p>
                            </div>
                            {puedeFicha && (
                                <Link href={route('talleres.estudiantes.historial', seleccionado.estudiante_id)}>
                                    <SigiButton variant="secondary" icon={Eye}>
                                        Ver historial
                                    </SigiButton>
                                </Link>
                            )}
                        </div>

                        <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                            <SigiSelect
                                label="Nuevo Taller de destino *"
                                value={form.data.taller_destino_id}
                                onChange={(e) => form.setData('taller_destino_id', e.target.value)}
                                error={form.errors.taller_destino_id}
                                options={talleresDestino.map((t) => ({
                                    value: String(t.id),
                                    label: `${t.codigo} · ${t.nombre}`,
                                }))}
                            />
                            <SigiSelect
                                label={`Sección en ${seleccionado.grado} (opcional)`}
                                value={form.data.seccion_destino_id}
                                onChange={(e) => form.setData('seccion_destino_id', e.target.value)}
                                error={form.errors.seccion_destino_id}
                                options={seccionesMismoGrado.map((s) => ({
                                    value: String(s.id),
                                    label: `${s.grado} ${s.letra}${s.id === seleccionado.seccion_id ? ' (actual)' : ''}`,
                                }))}
                            />
                            <SigiInput
                                label="Fecha del cambio *"
                                type="date"
                                value={form.data.fecha_cambio}
                                onChange={(e) => form.setData('fecha_cambio', e.target.value)}
                                error={form.errors.fecha_cambio}
                                required
                            />
                        </div>

                        <SigiTextarea
                            label="Motivo del cambio de taller *"
                            value={form.data.motivo}
                            onChange={(e) => form.setData('motivo', e.target.value)}
                            placeholder="Ej. Solicitud de apoderado / reubicación autorizada por Subdirección de Talleres..."
                            error={form.errors.motivo}
                            required
                        />

                        <div className="flex items-center justify-end gap-3">
                            <SigiButton variant="secondary" onClick={limpiarSeleccion}>
                                Cancelar
                            </SigiButton>
                            <SigiButton
                                type="submit"
                                variant="primary"
                                icon={ArrowLeftRight}
                                loading={form.processing}
                                disabled={!puedeCambiar || talleresDestino.length === 0}
                            >
                                Confirmar cambio de taller
                            </SigiButton>
                        </div>
                    </form>
                ) : null}
            </section>

            <section className="space-y-3">
                <h2 className="text-ink text-[16px] font-semibold tracking-tight">Cambios registrados ({cambios.length})</h2>

                <SigiTable>
                    <SigiThead>
                        <tr>
                            <SigiTh>Fecha</SigiTh>
                            <SigiTh>Estudiante</SigiTh>
                            <SigiTh>Cambio de Taller</SigiTh>
                            <SigiTh>Cambio de Sección</SigiTh>
                            <SigiTh>Motivo</SigiTh>
                            <SigiTh className="text-right">Historial</SigiTh>
                        </tr>
                    </SigiThead>
                    <tbody>
                        {cambios.length === 0 ? (
                            <SigiEmptyRow colSpan={6}>Sin cambios de taller registrados en el año {anioSeleccionado.anio}.</SigiEmptyRow>
                        ) : (
                            cambios.map((cb) => (
                                <tr key={cb.id} className="hover:bg-tint/50">
                                    <SigiTd className="text-mute font-mono text-[12px]">{cb.fecha_cambio ?? '—'}</SigiTd>
                                    <SigiTd>
                                        <p className="text-ink font-medium">{cb.nombre_completo}</p>
                                        {cb.numero_documento && <p className="text-mute font-mono text-[12px]">{cb.numero_documento}</p>}
                                    </SigiTd>
                                    <SigiTd className="text-[13px]">
                                        <span className="text-mute">{cb.taller_origen}</span>
                                        <span className="text-wine mx-1.5">→</span>
                                        <span className="text-ink font-medium">{cb.taller_destino}</span>
                                    </SigiTd>
                                    <SigiTd className="text-mute text-[13px]">
                                        {cb.seccion_origen && cb.seccion_destino && cb.seccion_origen !== cb.seccion_destino
                                            ? `${cb.seccion_origen} → ${cb.seccion_destino}`
                                            : (cb.seccion_destino ?? 'Sin cambio')}
                                    </SigiTd>
                                    <SigiTd className="text-ink text-[13px]">{cb.motivo}</SigiTd>
                                    <SigiTd className="text-right">
                                        {puedeFicha && cb.estudiante_id > 0 && (
                                            <Link href={route('talleres.estudiantes.historial', cb.estudiante_id)}>
                                                <SigiButton variant="ghost" icon={Eye}>
                                                    Ver ficha
                                                </SigiButton>
                                            </Link>
                                        )}
                                    </SigiTd>
                                </tr>
                            ))
                        )}
                    </tbody>
                </SigiTable>
            </section>

            <SigiConfirmModal
                open={confirmacionAbierta}
                onClose={() => setConfirmacionAbierta(false)}
                onConfirm={ejecutarCambio}
                loading={form.processing}
                tone="warning"
                title="Confirmar cambio de taller"
                confirmLabel="Sí, ejecutar cambio"
                description={
                    seleccionado ? (
                        <span>
                            <strong>{seleccionado.nombre_completo}</strong> pasará de <strong>{seleccionado.taller_nombre}</strong> a{' '}
                            <strong>{tallerDestinoNombre}</strong>.
                        </span>
                    ) : undefined
                }
            />
        </SigiLayout>
    );
}
