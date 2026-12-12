import { SigiButton, SigiCodeBadge, SigiInput, SigiModal } from '@/components/sigi';
import { useForm } from '@inertiajs/react';
import { Eye, EyeOff, RefreshCw, UserPlus } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';
import { RolCatalogoItem } from '../types/administracion';

interface ModalCrearUsuarioProps {
    open: boolean;
    onClose: () => void;
    catalogoRoles: RolCatalogoItem[];
}

function sugerirClaveTemporal(): string {
    const alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    let salida = 'Poli-';
    for (let i = 0; i < 6; i++) {
        salida += alfabeto[Math.floor(Math.random() * alfabeto.length)];
    }
    return salida;
}

export function ModalCrearUsuario({ open, onClose, catalogoRoles }: ModalCrearUsuarioProps) {
    const [mostrarPassword, setMostrarPassword] = useState(true);

    const { data, setData, post, processing, errors, reset, clearErrors } = useForm<{
        nombre_encargado: string;
        usuario: string;
        password: string;
        roles: string[];
    }>({
        nombre_encargado: '',
        usuario: '',
        password: '',
        roles: [],
    });

    useEffect(() => {
        if (open) clearErrors();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const alternarRol = (codigo: string) => {
        setData('roles', data.roles.includes(codigo) ? data.roles.filter((r) => r !== codigo) : [...data.roles, codigo]);
    };

    const manejarCerrar = () => {
        reset();
        clearErrors();
        onClose();
    };

    const manejarSubmit = (e: FormEvent) => {
        e.preventDefault();
        post(route('administracion.usuarios.store'), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    };

    return (
        <SigiModal
            open={open}
            onClose={manejarCerrar}
            title="Crear cuenta de usuario"
            maxWidthClass="max-w-4xl"
            footer={
                <>
                    <SigiButton variant="secondary" onClick={manejarCerrar} disabled={processing}>
                        Cancelar
                    </SigiButton>
                    <SigiButton type="submit" form="form-crear-usuario" icon={UserPlus} loading={processing}>
                        Crear cuenta y asignar roles
                    </SigiButton>
                </>
            }
        >
            <form id="form-crear-usuario" onSubmit={manejarSubmit} className="space-y-5">
                {/* 1. Encargado de la cuenta (texto libre, sin ficha de Personal) */}
                <SigiInput
                    label="1. Nombre del encargado"
                    placeholder="Ej. María Quispe Torres"
                    value={data.nombre_encargado}
                    onChange={(e) => setData('nombre_encargado', e.target.value)}
                    error={errors.nombre_encargado}
                    required
                />

                {/* 2. Credenciales entregables por el Administrador */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <SigiInput
                        label="2. Usuario de acceso"
                        mono
                        placeholder="Ej. mquispe"
                        value={data.usuario}
                        onChange={(e) => setData('usuario', e.target.value)}
                        error={errors.usuario}
                        required
                    />

                    <div className="space-y-1.5">
                        <div className="flex items-end gap-1.5">
                            <div className="flex-1">
                                <SigiInput
                                    label="Contraseña inicial para entregar"
                                    type={mostrarPassword ? 'text' : 'password'}
                                    mono
                                    placeholder="Mínimo 6 caracteres"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    error={errors.password}
                                    required
                                />
                            </div>
                            <SigiButton
                                type="button"
                                variant="secondary"
                                icon={mostrarPassword ? EyeOff : Eye}
                                onClick={() => setMostrarPassword((prev) => !prev)}
                                title={mostrarPassword ? 'Ocultar clave' : 'Ver clave'}
                            />
                            <SigiButton
                                type="button"
                                variant="secondary"
                                icon={RefreshCw}
                                onClick={() => {
                                    setMostrarPassword(true);
                                    setData('password', sugerirClaveTemporal());
                                }}
                                title="Generar contraseña sugerida"
                            />
                        </div>
                        <p className="text-mute text-[12px]">El encargado no cambia su propia clave; entréguele estas credenciales directamente.</p>
                    </div>
                </div>

                {/* 3. Roles iniciales */}
                <div className="space-y-2">
                    <p className="text-ink text-[13px] font-medium">3. Roles vigentes iniciales</p>
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {catalogoRoles.map((rol) => {
                            const marcado = data.roles.includes(rol.codigo);
                            return (
                                <label
                                    key={rol.codigo}
                                    className={`flex cursor-pointer items-start gap-2.5 rounded-[4px] border p-2.5 text-[13px] transition-colors ${
                                        marcado ? 'border-wine bg-tint text-ink' : 'border-line bg-surface text-ink hover:bg-tint'
                                    }`}
                                >
                                    <input
                                        type="checkbox"
                                        checked={marcado}
                                        onChange={() => alternarRol(rol.codigo)}
                                        className="accent-wine mt-0.5"
                                    />
                                    <div className="min-w-0">
                                        <p className="font-medium">{rol.nombre}</p>
                                        <SigiCodeBadge className="mt-1">{rol.codigo}</SigiCodeBadge>
                                    </div>
                                </label>
                            );
                        })}
                    </div>
                    {errors.roles && <p className="text-debt text-[12px]">{errors.roles}</p>}
                </div>
            </form>
        </SigiModal>
    );
}
