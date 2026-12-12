import {
    SigiAlert,
    SigiButton,
    SigiCodeBadge,
    SigiEmptyRow,
    SigiModal,
    SigiSelect,
    SigiStatusText,
    SigiTable,
    SigiTd,
    SigiTextarea,
    SigiTh,
    SigiThead,
} from '@/components/sigi';
import { useForm } from '@inertiajs/react';
import { AlertCircle, Plus, ShieldOff } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';
import { RolCatalogoItem, UsuarioAdminItem } from '../types/administracion';

interface ModalRolesHistorialUsuarioProps {
    usuario: UsuarioAdminItem | null;
    catalogoRoles: RolCatalogoItem[];
    onClose: () => void;
}

export function ModalRolesHistorialUsuario({ usuario, catalogoRoles, onClose }: ModalRolesHistorialUsuarioProps) {
    const [rolARetirar, setRolARetirar] = useState<string | null>(null);

    const formAsignar = useForm<{ rol: string }>({ rol: '' });
    const formRetirar = useForm<{ rol: string; motivo_retiro: string }>({
        rol: '',
        motivo_retiro: '',
    });

    const codigosVigentes = new Set((usuario?.roles ?? []).map((r) => r.codigo));
    const rolesDisponiblesParaAsignar = catalogoRoles.filter((r) => !codigosVigentes.has(r.codigo));

    useEffect(() => {
        setRolARetirar(null);
        formAsignar.clearErrors();
        formRetirar.clearErrors();
        formAsignar.setData('rol', rolesDisponiblesParaAsignar[0]?.codigo ?? '');
    }, [usuario?.id, usuario?.roles.length]);

    const manejarAsignar = (e: FormEvent) => {
        e.preventDefault();
        if (!usuario || !formAsignar.data.rol) {
            return;
        }
        formAsignar.post(route('administracion.usuarios.roles.asignar', usuario.id), {
            preserveScroll: true,
        });
    };

    const iniciarRetiro = (codigoRol: string) => {
        setRolARetirar(codigoRol);
        formRetirar.setData({ rol: codigoRol, motivo_retiro: '' });
        formRetirar.clearErrors();
    };

    const confirmarRetiro = (e: FormEvent) => {
        e.preventDefault();
        if (!usuario || !rolARetirar) {
            return;
        }
        formRetirar.post(route('administracion.usuarios.roles.retirar', usuario.id), {
            preserveScroll: true,
            onSuccess: () => {
                setRolARetirar(null);
                formRetirar.reset();
            },
        });
    };

    const esUltimoRol = (usuario?.roles.length ?? 0) === 1;

    return (
        <SigiModal
            open={usuario !== null}
            onClose={onClose}
            title="Roles vigentes e historial de cargos"
            subtitle={
                usuario ? `${usuario.nombre_encargado} (${usuario.usuario}) · Al retirar un rol se cierra su vigencia con fecha_fin.` : undefined
            }
            maxWidthClass="max-w-4xl"
            footer={
                <SigiButton variant="secondary" onClick={onClose}>
                    Cerrar ventana
                </SigiButton>
            }
        >
            {usuario && (
                <div className="space-y-6">
                    {/* Roles vigentes */}
                    <section className="space-y-3">
                        <h3 className="text-ink text-[14px] font-medium">Roles vigentes asignados</h3>

                        {usuario.roles.length === 0 ? (
                            <SigiAlert tone="pendiente" icon={AlertCircle}>
                                La cuenta no posee roles vigentes y permanece bloqueada con motivo <SigiCodeBadge>sin_roles</SigiCodeBadge>. Asigne un
                                rol para reactivar su acceso.
                            </SigiAlert>
                        ) : (
                            <div className="divide-line border-line bg-surface divide-y rounded-[4px] border">
                                {usuario.roles.map((r) => (
                                    <div key={r.codigo} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                                        <div className="flex items-center gap-2.5">
                                            <span className="text-ink font-medium">{r.nombre}</span>
                                            <SigiCodeBadge>{r.codigo}</SigiCodeBadge>
                                        </div>
                                        <SigiButton variant="ghost" icon={ShieldOff} onClick={() => iniciarRetiro(r.codigo)}>
                                            Retirar rol
                                        </SigiButton>
                                    </div>
                                ))}
                            </div>
                        )}

                        {/* Formulario contextual para retirar rol con motivo obligatorio */}
                        {rolARetirar && (
                            <form onSubmit={confirmarRetiro} className="border-line bg-page space-y-3 rounded-[4px] border p-4">
                                <div className="flex items-center justify-between">
                                    <p className="text-ink text-[13px] font-medium">
                                        Retirar rol{' '}
                                        <SigiCodeBadge>{catalogoRoles.find((c) => c.codigo === rolARetirar)?.nombre ?? rolARetirar}</SigiCodeBadge>
                                    </p>
                                </div>

                                {esUltimoRol && (
                                    <SigiAlert tone="pendiente" icon={AlertCircle}>
                                        Es el único rol vigente de esta cuenta. Al retirarlo, el sistema bloqueará automáticamente el acceso con
                                        motivo <SigiCodeBadge>sin_roles</SigiCodeBadge>.
                                    </SigiAlert>
                                )}

                                <SigiTextarea
                                    label="Motivo del retiro (obligatorio para historial)"
                                    rows={2}
                                    placeholder="Ej. Culminación de encargatura anual, cambio de funciones..."
                                    value={formRetirar.data.motivo_retiro}
                                    onChange={(e) => formRetirar.setData('motivo_retiro', e.target.value)}
                                    error={formRetirar.errors.motivo_retiro ?? formRetirar.errors.rol}
                                    required
                                />

                                <div className="flex items-center justify-end gap-2">
                                    <SigiButton type="button" variant="secondary" onClick={() => setRolARetirar(null)}>
                                        Cancelar
                                    </SigiButton>
                                    <SigiButton type="submit" variant="danger" icon={ShieldOff} loading={formRetirar.processing}>
                                        Confirmar retiro y cerrar vigencia
                                    </SigiButton>
                                </div>
                            </form>
                        )}

                        {/* Asignar nuevo rol */}
                        {rolesDisponiblesParaAsignar.length > 0 && (
                            <form
                                onSubmit={manejarAsignar}
                                className="border-line bg-page flex flex-col items-stretch gap-2 rounded-[4px] border p-3 sm:flex-row sm:items-end"
                            >
                                <div className="flex-1">
                                    <SigiSelect
                                        label="Asignar rol adicional"
                                        value={formAsignar.data.rol}
                                        onChange={(e) => formAsignar.setData('rol', e.target.value)}
                                        options={rolesDisponiblesParaAsignar.map((r) => ({
                                            value: r.codigo,
                                            label: `${r.nombre} (${r.codigo})`,
                                        }))}
                                        error={formAsignar.errors.rol}
                                    />
                                </div>
                                <SigiButton type="submit" variant="primary" icon={Plus} loading={formAsignar.processing}>
                                    Asignar rol
                                </SigiButton>
                            </form>
                        )}
                    </section>

                    {/* Linea de tiempo en historial_roles_usuario */}
                    <section className="space-y-2">
                        <h3 className="text-ink text-[14px] font-medium">Línea de tiempo histórica (historial_roles_usuario)</h3>
                        <SigiTable>
                            <SigiThead>
                                <tr>
                                    <SigiTh>Rol</SigiTh>
                                    <SigiTh>Inicio</SigiTh>
                                    <SigiTh>Fin / Estado</SigiTh>
                                    <SigiTh>Motivo de retiro y autoría</SigiTh>
                                </tr>
                            </SigiThead>
                            <tbody>
                                {usuario.historial_roles.length === 0 ? (
                                    <SigiEmptyRow colSpan={4}>Sin movimientos históricos registrados.</SigiEmptyRow>
                                ) : (
                                    usuario.historial_roles.map((h) => (
                                        <tr key={h.id} className="hover:bg-tint">
                                            <SigiTd>
                                                <p className="text-ink font-medium">{h.rol_nombre}</p>
                                                <SigiCodeBadge className="mt-0.5">{h.rol}</SigiCodeBadge>
                                            </SigiTd>
                                            <SigiTd className="text-mute font-mono text-[12px]">{h.fecha_inicio ?? '—'}</SigiTd>
                                            <SigiTd>
                                                {h.fecha_fin ? (
                                                    <span className="text-mute font-mono text-[12px]">{h.fecha_fin}</span>
                                                ) : (
                                                    <SigiStatusText tone="normal">Vigente</SigiStatusText>
                                                )}
                                            </SigiTd>
                                            <SigiTd>
                                                {h.motivo_retiro ? (
                                                    <p className="text-ink text-[13px]">{h.motivo_retiro}</p>
                                                ) : (
                                                    <span className="text-mute text-[12px]">—</span>
                                                )}
                                                <p className="text-mute mt-0.5 text-[12px]">
                                                    {h.asignado_por && `Asignó: ${h.asignado_por}`}
                                                    {h.retirado_por && ` · Retiró: ${h.retirado_por}`}
                                                </p>
                                            </SigiTd>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </SigiTable>
                    </section>
                </div>
            )}
        </SigiModal>
    );
}
