import { SigiConfirmModal, SigiInput, SigiTextarea } from '@/components/sigi';
import { useForm } from '@inertiajs/react';
import { UserMinus } from 'lucide-react';
import { useEffect } from 'react';
import { PersonalItem } from '../types/personal';

export interface ModalInactivarPersonalProps {
    personal: PersonalItem | null;
    onClose: () => void;
}

export function ModalInactivarPersonal({ personal, onClose }: ModalInactivarPersonalProps) {
    const hoy = new Date().toISOString().slice(0, 10);

    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        fecha_cese: hoy,
        motivo_inactivacion: '',
    });

    useEffect(() => {
        if (personal) {
            setData({
                fecha_cese: hoy,
                motivo_inactivacion: '',
            });
            clearErrors();
        }
    }, [personal, hoy, setData, clearErrors]);

    const ejecutar = () => {
        if (!personal) {
            return;
        }

        post(route('personal.inactivar', personal.id), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    };

    return (
        <SigiConfirmModal
            open={Boolean(personal)}
            onClose={onClose}
            onConfirm={ejecutar}
            loading={processing}
            tone="danger"
            icon={UserMinus}
            title="Inactivar ficha de personal"
            confirmLabel="Sí, inactivar ficha"
            description={
                personal ? (
                    <span>
                        <strong>{personal.nombre_completo}</strong> pasará a estado inactivo conservando su historial. Ya no aparecerá para elegirlo
                        como interesado al registrar derivaciones.
                    </span>
                ) : undefined
            }
        >
            <div className="space-y-3">
                <SigiInput
                    type="date"
                    label="Fecha de cese o término de vínculo *"
                    required
                    value={data.fecha_cese}
                    error={errors.fecha_cese}
                    onChange={(e) => setData('fecha_cese', e.target.value)}
                />

                <SigiTextarea
                    label="Motivo de inactivación (opcional)"
                    placeholder="Ej. Fin de contrato anual, reasignación UGEL o licencia..."
                    rows={2}
                    value={data.motivo_inactivacion}
                    error={errors.motivo_inactivacion}
                    onChange={(e) => setData('motivo_inactivacion', e.target.value)}
                />
            </div>
        </SigiConfirmModal>
    );
}
