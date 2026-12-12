import { SigiAlert, SigiButton, SigiConfirmModal, SigiInput, SigiModal, SigiSelect, SigiTextarea } from '@/components/sigi';
import { useForm } from '@inertiajs/react';
import { Info, UserMinus } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';
import { MatriculaFila } from '../types/oficina';

export type ModoAccionMatricula = 'salida' | null;

interface ModalEstadoMatriculaProps {
    matricula: MatriculaFila | null;
    modo: ModoAccionMatricula;
    fechaHoy: string;
    onClose: () => void;
}

export function ModalEstadoMatricula({ matricula, modo, fechaHoy, onClose }: ModalEstadoMatriculaProps) {
    const [confirmacionAbierta, setConfirmacionAbierta] = useState(false);

    const formSalida = useForm({
        estado: '',
        fecha_salida: fechaHoy,
        motivo: '',
    });

    useEffect(() => {
        if (!matricula || !modo) return;

        setConfirmacionAbierta(false);
        const estadoPrevio = matricula.estado === 'trasladado' || matricula.estado === 'retirado' ? matricula.estado : '';
        formSalida.setData({
            estado: estadoPrevio,
            fecha_salida: matricula.estudiante.fecha_salida ?? fechaHoy,
            motivo: matricula.estudiante.motivo_salida ?? '',
        });
        formSalida.clearErrors();
    }, [matricula, modo, fechaHoy]);

    const preValidarSalida = (e: FormEvent) => {
        e.preventDefault();
        if (!matricula || !formSalida.data.estado || !formSalida.data.motivo.trim()) return;
        setConfirmacionAbierta(true);
    };

    const ejecutarSalida = () => {
        if (!matricula) return;

        formSalida.post(route('oficina.matriculas.estado', matricula.id), {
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
                open={matricula !== null && modo !== null}
                onClose={onClose}
                maxWidthClass="max-w-3xl"
                title="Registrar traslado o retiro"
                subtitle={matricula ? `${matricula.estudiante.nombre_completo} · ${matricula.grado} ${matricula.letra}` : undefined}
                footer={
                    <>
                        <SigiButton variant="secondary" onClick={onClose}>
                            Cancelar
                        </SigiButton>
                        <SigiButton type="submit" form="form-salida-matricula" variant="primary" icon={UserMinus} loading={formSalida.processing}>
                            Continuar
                        </SigiButton>
                    </>
                }
            >
                <form id="form-salida-matricula" onSubmit={preValidarSalida} className="space-y-4">
                    <SigiAlert tone="info" icon={Info} title="Alumno matriculado que dejó de asistir o pasó a otro colegio">
                        Conserva la validez histórica de su matrícula y actualiza su estado oficial a trasladado o retirado.
                    </SigiAlert>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <SigiSelect
                            label="Nueva situación *"
                            value={formSalida.data.estado}
                            onChange={(e) => formSalida.setData('estado', e.target.value)}
                            options={[
                                { value: '', label: 'Seleccione si es trasladado o retirado...' },
                                { value: 'trasladado', label: 'Trasladado a otra I.E.' },
                                { value: 'retirado', label: 'Retirado (dejó de asistir)' },
                            ]}
                            error={formSalida.errors.estado}
                            required
                        />
                        <SigiInput
                            type="date"
                            label="Fecha de traslado / retiro *"
                            value={formSalida.data.fecha_salida}
                            onChange={(e) => formSalida.setData('fecha_salida', e.target.value)}
                            error={formSalida.errors.fecha_salida}
                            required
                        />
                    </div>

                    <SigiTextarea
                        label="Motivo o resolución de respaldo *"
                        rows={3}
                        value={formSalida.data.motivo}
                        onChange={(e) => formSalida.setData('motivo', e.target.value)}
                        placeholder="Ej. R.D. N.º 084-2026 traslado a otra I.E..."
                        error={formSalida.errors.motivo}
                        required
                    />
                </form>
            </SigiModal>

            <SigiConfirmModal
                open={confirmacionAbierta}
                onClose={() => setConfirmacionAbierta(false)}
                onConfirm={ejecutarSalida}
                loading={formSalida.processing}
                tone="warning"
                title={`Confirmar ${formSalida.data.estado === 'trasladado' ? 'traslado' : 'retiro'} de estudiante`}
                confirmLabel="Sí, registrar salida"
                description={
                    matricula ? (
                        <span>
                            <strong>{matricula.estudiante.nombre_completo}</strong> pasará a situación{' '}
                            <strong>{formSalida.data.estado === 'trasladado' ? 'Trasladado' : 'Retirado'}</strong>.
                        </span>
                    ) : undefined
                }
            />
        </>
    );
}
