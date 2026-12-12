import { SigiButton, SigiInput, SigiModal, SigiSelect, SigiTextarea } from '@/components/sigi';
import { useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';
import { FormEvent, useEffect } from 'react';
import { MatriculaFila, SeccionOpcion } from '../types/oficina';

interface ModalEditarMatriculaProps {
    matricula: MatriculaFila | null;
    secciones: SeccionOpcion[];
    onClose: () => void;
}

export function ModalEditarMatricula({ matricula, secciones, onClose }: ModalEditarMatriculaProps) {
    const form = useForm({
        seccion_id: matricula?.seccion_id ?? 0,
        tipo: matricula?.tipo ?? 'nuevo',
        fecha_matricula: matricula?.fecha_matricula ?? '',
        observacion: matricula?.observacion ?? '',
    });

    useEffect(() => {
        if (matricula) {
            form.setData({
                seccion_id: matricula.seccion_id,
                tipo: matricula.tipo,
                fecha_matricula: matricula.fecha_matricula ?? '',
                observacion: matricula.observacion ?? '',
            });
            form.clearErrors();
        }
    }, [matricula]);

    const enviar = (e: FormEvent) => {
        e.preventDefault();
        if (!matricula) return;

        form.put(route('oficina.matriculas.update', matricula.id), {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <SigiModal
            open={matricula !== null}
            onClose={onClose}
            maxWidthClass="max-w-3xl"
            title="Editar datos de matrícula"
            subtitle={matricula ? matricula.estudiante.nombre_completo : undefined}
            footer={
                <>
                    <SigiButton variant="secondary" onClick={onClose}>
                        Cancelar
                    </SigiButton>
                    <SigiButton type="submit" form="form-editar-matricula" icon={Save} loading={form.processing}>
                        Guardar cambios
                    </SigiButton>
                </>
            }
        >
            <form id="form-editar-matricula" onSubmit={enviar} className="space-y-4">
                <SigiSelect
                    label="Grado y sección *"
                    value={form.data.seccion_id}
                    onChange={(e) => form.setData('seccion_id', Number(e.target.value))}
                    options={secciones.map((s) => ({
                        value: s.id,
                        label: `${s.grado} · Sección ${s.letra}`,
                    }))}
                    error={form.errors.seccion_id}
                />

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <SigiSelect
                        label="Condición de matrícula *"
                        value={form.data.tipo}
                        onChange={(e) => form.setData('tipo', e.target.value)}
                        options={[
                            { value: 'nuevo', label: 'Nuevo ingresante' },
                            { value: 'ratificacion', label: 'Continuador' },
                            { value: 'traslado', label: 'Traslado' },
                        ]}
                        error={form.errors.tipo}
                    />
                    <SigiInput
                        type="date"
                        label="Fecha de matrícula *"
                        value={form.data.fecha_matricula}
                        onChange={(e) => form.setData('fecha_matricula', e.target.value)}
                        error={form.errors.fecha_matricula}
                        required
                    />
                </div>

                <SigiTextarea
                    label="Observación"
                    rows={3}
                    value={form.data.observacion}
                    onChange={(e) => form.setData('observacion', e.target.value)}
                    error={form.errors.observacion}
                />
            </form>
        </SigiModal>
    );
}
