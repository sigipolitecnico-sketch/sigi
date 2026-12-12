import { SigiConfirmModal, SigiTextarea } from '@/components/sigi';
import { useForm } from '@inertiajs/react';
import { Lock, Unlock } from 'lucide-react';
import { useEffect } from 'react';
import { UsuarioAdminItem } from '../types/administracion';

interface ModalEstadoUsuarioProps {
    accion: { usuario: UsuarioAdminItem; modo: 'bloquear' | 'desbloquear' } | null;
    onClose: () => void;
}

export function ModalEstadoUsuario({ accion, onClose }: ModalEstadoUsuarioProps) {
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm<{
        observacion: string;
    }>({
        observacion: '',
    });

    useEffect(() => {
        if (accion) {
            setData('observacion', '');
            clearErrors();
        }
    }, [accion]);

    const ejecutar = () => {
        if (!accion) {
            return;
        }

        const destino =
            accion.modo === 'bloquear'
                ? route('administracion.usuarios.bloquear', accion.usuario.id)
                : route('administracion.usuarios.desbloquear', accion.usuario.id);

        post(destino, {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    };

    const esBloqueo = accion?.modo === 'bloquear';

    return (
        <SigiConfirmModal
            open={accion !== null}
            onClose={onClose}
            onConfirm={ejecutar}
            loading={processing}
            tone={esBloqueo ? 'danger' : 'ok'}
            icon={esBloqueo ? Lock : Unlock}
            title={esBloqueo ? 'Bloquear cuenta de usuario' : 'Desbloquear cuenta de usuario'}
            confirmLabel={esBloqueo ? 'Sí, bloquear acceso' : 'Sí, habilitar acceso'}
            description={
                accion ? (
                    <span>
                        <strong>{accion.usuario.nombre_encargado}</strong> ({accion.usuario.usuario}):{' '}
                        {esBloqueo
                            ? 'no podrá iniciar sesión y cualquier sesión abierta será cerrada de inmediato.'
                            : 'se restablecerá su acceso al sistema si su ficha de Personal sigue activa y tiene roles vigentes.'}
                    </span>
                ) : undefined
            }
        >
            <SigiTextarea
                label="Observación en auditoría (opcional)"
                rows={2}
                placeholder={esBloqueo ? 'Ej. Licencia temporal...' : 'Ej. Reincorporación autorizada...'}
                value={data.observacion}
                onChange={(e) => setData('observacion', e.target.value)}
                error={errors.observacion ?? (errors as Record<string, string>).usuario}
            />
        </SigiConfirmModal>
    );
}
