import { SigiButton, SigiConfirmModal, SigiInput, SigiModal, SigiSelect, SigiTextarea } from '@/components/sigi';
import { useForm } from '@inertiajs/react';
import { FormEvent, useEffect, useMemo, useState } from 'react';
import { InscripcionTallerFila, SeccionOpcion, TallerResumen } from '../types/talleres';

interface ModalCambioTallerProps {
    estudiante: InscripcionTallerFila | null;
    tallerActualId: number;
    talleresActivos: TallerResumen[];
    secciones: SeccionOpcion[];
    fechaHoy: string;
    onClose: () => void;
}

export function ModalCambioTaller({ estudiante, tallerActualId, talleresActivos, secciones, fechaHoy, onClose }: ModalCambioTallerProps) {
    const [confirmacionAbierta, setConfirmacionAbierta] = useState(false);

    const opcionesTalleresDestino = useMemo(() => talleresActivos.filter((t) => t.id !== tallerActualId), [talleresActivos, tallerActualId]);

    const seccionesDelMismoGrado = useMemo(() => {
        if (!estudiante) return [];
        return secciones.filter((s) => s.grado_id === estudiante.grado_id);
    }, [secciones, estudiante]);

    const form = useForm<{
        taller_destino_id: string;
        seccion_destino_id: string;
        fecha_cambio: string;
        motivo: string;
    }>({
        taller_destino_id: '',
        seccion_destino_id: '',
        fecha_cambio: fechaHoy,
        motivo: '',
    });

    useEffect(() => {
        if (!estudiante) return;
        setConfirmacionAbierta(false);
        form.clearErrors();
        form.setData({
            taller_destino_id: opcionesTalleresDestino[0]?.id ? String(opcionesTalleresDestino[0].id) : '',
            seccion_destino_id: String(estudiante.seccion_id),
            fecha_cambio: fechaHoy,
            motivo: '',
        });
    }, [estudiante, opcionesTalleresDestino, fechaHoy]);

    if (!estudiante) {
        return null;
    }

    const tallerDestinoNombre = opcionesTalleresDestino.find((t) => String(t.id) === form.data.taller_destino_id)?.nombre ?? 'nuevo taller';

    const preValidar = (e: FormEvent) => {
        e.preventDefault();
        if (!form.data.taller_destino_id || !form.data.motivo.trim()) return;
        setConfirmacionAbierta(true);
    };

    const ejecutarCambio = () => {
        form.post(route('talleres.inscripciones.cambiar', estudiante.inscripcion_id), {
            preserveScroll: true,
            onSuccess: () => {
                setConfirmacionAbierta(false);
                onClose();
            },
            onError: () => setConfirmacionAbierta(false),
        });
    };

    return (
        <>
            <SigiModal
                open={Boolean(estudiante)}
                onClose={onClose}
                title="Cambio de Taller Técnico"
                subtitle={`${estudiante.nombre_completo} · Actualmente en ${estudiante.grado} ${estudiante.seccion}`}
                maxWidthClass="max-w-3xl"
                footer={
                    <>
                        <SigiButton variant="secondary" onClick={onClose}>
                            Cancelar
                        </SigiButton>
                        <SigiButton type="submit" form="form-cambio-taller" variant="primary" loading={form.processing}>
                            Continuar
                        </SigiButton>
                    </>
                }
            >
                <form id="form-cambio-taller" onSubmit={preValidar} className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <SigiSelect
                            label="Taller técnico de destino *"
                            value={form.data.taller_destino_id}
                            onChange={(e) => form.setData('taller_destino_id', e.target.value)}
                            error={form.errors.taller_destino_id}
                            options={opcionesTalleresDestino.map((t) => ({
                                value: String(t.id),
                                label: `${t.codigo} · ${t.nombre}`,
                            }))}
                        />
                        <SigiSelect
                            label={`Sección en ${estudiante.grado} (mismo grado)`}
                            value={form.data.seccion_destino_id}
                            onChange={(e) => form.setData('seccion_destino_id', e.target.value)}
                            error={form.errors.seccion_destino_id}
                            options={seccionesDelMismoGrado.map((s) => ({
                                value: String(s.id),
                                label: `${s.grado} ${s.letra}${s.id === estudiante.seccion_id ? ' (actual)' : ''}`,
                            }))}
                        />
                    </div>

                    <SigiInput
                        label="Fecha del cambio *"
                        type="date"
                        value={form.data.fecha_cambio}
                        onChange={(e) => form.setData('fecha_cambio', e.target.value)}
                        error={form.errors.fecha_cambio}
                        required
                    />

                    <SigiTextarea
                        label="Motivo del cambio de taller *"
                        value={form.data.motivo}
                        onChange={(e) => form.setData('motivo', e.target.value)}
                        placeholder="Ej. Solicitud sustentada del apoderado autorizada por Subdirección de Talleres..."
                        error={form.errors.motivo}
                        required
                    />

                    {estudiante.cambios.length > 0 && (
                        <div className="border-line space-y-1.5 border-t pt-3">
                            <p className="text-mute text-[12px] font-medium">Historial de cambios en este año escolar</p>
                            <ul className="text-mute space-y-1 text-[12px]">
                                {estudiante.cambios.map((cb) => (
                                    <li key={cb.id}>
                                        {cb.fecha_cambio}: {cb.taller_origen} → {cb.taller_destino} ({cb.motivo})
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </form>
            </SigiModal>

            <SigiConfirmModal
                open={confirmacionAbierta}
                onClose={() => setConfirmacionAbierta(false)}
                onConfirm={ejecutarCambio}
                loading={form.processing}
                tone="warning"
                title="Confirmar cambio de taller"
                confirmLabel="Sí, cambiar de taller"
                description={
                    <span>
                        <strong>{estudiante.nombre_completo}</strong> pasará a <strong>{tallerDestinoNombre}</strong> y quedará registrado en el
                        historial auditable del año escolar.
                    </span>
                }
            />
        </>
    );
}
