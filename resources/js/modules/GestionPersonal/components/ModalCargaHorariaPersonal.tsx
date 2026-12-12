import { SigiButton, SigiModal } from '@/components/sigi';
import { useForm } from '@inertiajs/react';
import { FormEvent, useEffect } from 'react';
import { AreaCursoItem, PersonalItem } from '../types/personal';
import { EditorAreasCursos } from './EditorAreasCursos';

export interface ModalCargaHorariaPersonalProps {
    personal: PersonalItem | null;
    onClose: () => void;
}

export function ModalCargaHorariaPersonal({ personal, onClose }: ModalCargaHorariaPersonalProps) {
    const { data, setData, put, processing, errors, clearErrors } = useForm<{
        areas_cursos: AreaCursoItem[];
    }>({
        areas_cursos: [],
    });

    useEffect(() => {
        if (personal) {
            setData(
                'areas_cursos',
                personal.areas_cursos.map((item) => ({
                    id: item.id ?? null,
                    nombre: item.nombre,
                    horas: item.horas,
                })),
            );
            clearErrors();
        }
    }, [personal, setData, clearErrors]);

    const manejarEnvio = (e: FormEvent) => {
        e.preventDefault();
        if (!personal) {
            return;
        }

        put(route('personal.areas-cursos.sincronizar', personal.id), {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <SigiModal
            open={Boolean(personal)}
            onClose={onClose}
            title="Gestión de carga horaria"
            subtitle={personal ? `${personal.nombre_completo}${personal.cargo ? ` · ${personal.cargo}` : ''}` : undefined}
            maxWidthClass="max-w-4xl"
            footer={
                <>
                    <SigiButton variant="secondary" onClick={onClose} disabled={processing}>
                        Cerrar
                    </SigiButton>
                    <SigiButton type="submit" form="form-carga-horaria-personal" loading={processing}>
                        Guardar carga horaria
                    </SigiButton>
                </>
            }
        >
            <form id="form-carga-horaria-personal" onSubmit={manejarEnvio}>
                <EditorAreasCursos
                    items={data.areas_cursos}
                    onChange={(nuevos) => setData('areas_cursos', nuevos)}
                    errors={errors as Record<string, string | undefined>}
                    disabled={processing}
                />
            </form>
        </SigiModal>
    );
}
