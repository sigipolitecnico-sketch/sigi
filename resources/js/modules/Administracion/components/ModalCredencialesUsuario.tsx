import { SigiButton, SigiInput, SigiModal, SigiTextarea } from '@/components/sigi';
import { useForm } from '@inertiajs/react';
import { Eye, EyeOff, KeyRound, RefreshCw } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';
import { UsuarioAdminItem } from '../types/administracion';

interface ModalCredencialesUsuarioProps {
    usuario: UsuarioAdminItem | null;
    onClose: () => void;
}

function sugerirClave(): string {
    const alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    let salida = 'Poli-';
    for (let i = 0; i < 6; i++) {
        salida += alfabeto[Math.floor(Math.random() * alfabeto.length)];
    }
    return salida;
}

export function ModalCredencialesUsuario({ usuario, onClose }: ModalCredencialesUsuarioProps) {
    const [mostrarClave, setMostrarClave] = useState(true);

    const { data, setData, put, processing, errors, reset, clearErrors } = useForm<{
        usuario: string;
        password: string;
        cerrar_sesiones: boolean;
        motivo: string;
    }>({
        usuario: '',
        password: '',
        cerrar_sesiones: true,
        motivo: '',
    });

    useEffect(() => {
        if (usuario) {
            setData({
                usuario: usuario.usuario,
                password: '',
                cerrar_sesiones: true,
                motivo: '',
            });
            clearErrors();
        }
    }, [usuario]);

    const manejarCerrar = () => {
        reset();
        clearErrors();
        onClose();
    };

    const manejarSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (!usuario) {
            return;
        }

        put(route('administracion.usuarios.credenciales', usuario.id), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    };

    return (
        <SigiModal
            open={usuario !== null}
            onClose={manejarCerrar}
            title="Entregar o actualizar credenciales"
            subtitle={usuario ? `${usuario.nombre_encargado} · Ningún usuario cambia su propia contraseña.` : undefined}
            footer={
                <>
                    <SigiButton variant="secondary" onClick={manejarCerrar} disabled={processing}>
                        Cancelar
                    </SigiButton>
                    <SigiButton type="submit" form="form-credenciales-usuario" icon={KeyRound} loading={processing}>
                        Guardar credenciales
                    </SigiButton>
                </>
            }
        >
            <form id="form-credenciales-usuario" onSubmit={manejarSubmit} className="space-y-4">
                <SigiInput
                    label="Nombre de usuario"
                    mono
                    value={data.usuario}
                    onChange={(e) => setData('usuario', e.target.value)}
                    error={errors.usuario}
                    required
                />

                <div className="space-y-1.5">
                    <div className="flex items-end gap-1.5">
                        <div className="flex-1">
                            <SigiInput
                                label="Nueva contraseña (dejar vacío para conservar la actual)"
                                type={mostrarClave ? 'text' : 'password'}
                                mono
                                placeholder="Escriba o genere una nueva clave..."
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                error={errors.password}
                            />
                        </div>
                        <SigiButton
                            type="button"
                            variant="secondary"
                            icon={mostrarClave ? EyeOff : Eye}
                            onClick={() => setMostrarClave((p) => !p)}
                            title={mostrarClave ? 'Ocultar' : 'Mostrar'}
                        />
                        <SigiButton
                            type="button"
                            variant="secondary"
                            icon={RefreshCw}
                            onClick={() => {
                                setMostrarClave(true);
                                setData('password', sugerirClave());
                            }}
                            title="Generar contraseña"
                        />
                    </div>
                </div>

                <label className="border-line bg-page text-ink flex cursor-pointer items-center gap-2.5 rounded-[4px] border px-3 py-2.5 text-[13px]">
                    <input
                        type="checkbox"
                        checked={data.cerrar_sesiones}
                        onChange={(e) => setData('cerrar_sesiones', e.target.checked)}
                        className="accent-wine"
                    />
                    <span>Cerrar de inmediato las sesiones activas anteriores de esta cuenta</span>
                </label>

                <SigiTextarea
                    label="Observación de auditoría (opcional)"
                    rows={2}
                    placeholder="Ej. Renovación de credenciales por relevo de cargo..."
                    value={data.motivo}
                    onChange={(e) => setData('motivo', e.target.value)}
                    error={errors.motivo}
                />
            </form>
        </SigiModal>
    );
}
