import {
    ModuloClave,
    SigiButton,
    SigiCodeBadge,
    SigiConfirmModal,
    SigiEmptyRow,
    SigiLayout,
    SigiLiveSearch,
    SigiMetricRow,
    SigiPageHeader,
    SigiPagination,
    SigiSelect,
    SigiStatusText,
    SigiTable,
    SigiTd,
    SigiTh,
    SigiThead,
} from '@/components/sigi';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { sigiFetch } from '@/lib/sigi-fetch';
import { ModalCrearUsuario } from '@/modules/Administracion/components/ModalCrearUsuario';
import { ModalCredencialesUsuario } from '@/modules/Administracion/components/ModalCredencialesUsuario';
import { ModalEstadoUsuario } from '@/modules/Administracion/components/ModalEstadoUsuario';
import { ModalRolesHistorialUsuario } from '@/modules/Administracion/components/ModalRolesHistorialUsuario';
import {
    PaginatedData,
    RolCatalogoItem,
    SeccionAdministracionClave,
    UsuarioAdminItem,
    UsuariosFiltros,
    UsuariosMetricas,
} from '@/modules/Administracion/types/administracion';
import { router } from '@inertiajs/react';
import { KeyRound, Lock, LogOut, Search, Shield, Unlock, UserPlus } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface IndexUsuariosProps {
    moduloActual: ModuloClave;
    seccionActiva: SeccionAdministracionClave;
    filtros: UsuariosFiltros;
    metricas: UsuariosMetricas;
    usuarios: PaginatedData<UsuarioAdminItem>;
    catalogoRoles: RolCatalogoItem[];
}

const etiquetasMotivoBloqueo: Record<string, string> = {
    personal_inactivo: 'Personal inactivo (antiguo)',
    sin_roles: 'Sin roles vigentes',
    manual: 'Bloqueo manual',
};

export default function IndexUsuarios({ moduloActual, filtros, metricas, usuarios, catalogoRoles }: IndexUsuariosProps) {
    const { auth, can } = useSigiPermisos();
    const puedeGestionarUsuarios = can('administracion.usuarios.gestionar');
    const puedeAsignarRoles = can('administracion.roles.asignar');
    const puedeCredenciales = can('administracion.credenciales.gestionar');
    const puedeForzarCierre = can('administracion.sesiones.forzar_cierre');

    const [buscar, setBuscar] = useState(filtros.buscar ?? '');
    const [estado, setEstado] = useState(filtros.estado ?? 'todos');
    const [rol, setRol] = useState(filtros.rol ?? 'todos');

    const [crearAbierto, setCrearAbierto] = useState(false);
    const [usuarioCredenciales, setUsuarioCredenciales] = useState<UsuarioAdminItem | null>(null);
    const [usuarioRolesId, setUsuarioRolesId] = useState<number | null>(null);
    const [accionEstado, setAccionEstado] = useState<{
        usuario: UsuarioAdminItem;
        modo: 'bloquear' | 'desbloquear';
    } | null>(null);
    const [usuarioCierreForzado, setUsuarioCierreForzado] = useState<UsuarioAdminItem | null>(null);
    const [forzandoCierre, setForzandoCierre] = useState(false);

    const usuarioRolesActual = usuarioRolesId !== null ? (usuarios.data.find((u) => u.id === usuarioRolesId) ?? null) : null;

    const aplicarFiltros = (nuevoBuscar: string, nuevoEstado: string, nuevoRol: string) => {
        router.get(
            route('administracion.usuarios.index'),
            {
                buscar: nuevoBuscar.trim() !== '' ? nuevoBuscar.trim() : undefined,
                estado: nuevoEstado !== 'todos' ? nuevoEstado : undefined,
                rol: nuevoRol !== 'todos' ? nuevoRol : undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const manejarSubmitFiltros = (e: FormEvent) => {
        e.preventDefault();
        aplicarFiltros(buscar, estado, rol);
    };

    const limpiarFiltros = () => {
        setBuscar('');
        setEstado('todos');
        setRol('todos');
        router.get(route('administracion.usuarios.index'), {}, { preserveState: true, preserveScroll: true, replace: true });
    };

    const ejecutarForzarCierre = () => {
        if (!usuarioCierreForzado) return;
        setForzandoCierre(true);
        router.post(
            route('administracion.usuarios.forzar-cierre', usuarioCierreForzado.id),
            {},
            {
                preserveScroll: true,
                onSuccess: () => setUsuarioCierreForzado(null),
                onFinish: () => setForzandoCierre(false),
            },
        );
    };

    return (
        <SigiLayout title="Usuarios y Roles" moduloActual={moduloActual} esModuloAnual={false}>
            <SigiPageHeader
                backHref={route('administracion.index')}
                backLabel="Administración"
                title="Usuarios y Roles"
                actions={
                    puedeGestionarUsuarios ? (
                        <SigiButton variant="primary" icon={UserPlus} onClick={() => setCrearAbierto(true)}>
                            Nueva cuenta
                        </SigiButton>
                    ) : undefined
                }
            />

            <SigiMetricRow
                items={[
                    {
                        label: 'Cuentas registradas',
                        value: metricas.total,
                        tone: 'info',
                    },
                    {
                        label: 'Operativas',
                        value: metricas.activos,
                        tone: 'ok',
                    },
                    {
                        label: 'Bloqueadas',
                        value: metricas.bloqueados,
                        tone: metricas.bloqueados > 0 ? 'deuda' : 'default',
                    },
                    {
                        label: 'Sin roles vigentes',
                        value: metricas.sin_roles,
                        tone: metricas.sin_roles > 0 ? 'pendiente' : 'default',
                    },
                ]}
            />

            <form
                onSubmit={manejarSubmitFiltros}
                className="border-line bg-surface grid grid-cols-1 items-end gap-4 rounded-xl border p-4 shadow-2xs sm:grid-cols-2 lg:grid-cols-[1fr_190px_230px_auto]"
            >
                <SigiLiveSearch<UsuarioAdminItem>
                    label="Buscar cuenta o trabajador"
                    placeholder="Usuario o nombre del encargado..."
                    value={buscar}
                    onChange={setBuscar}
                    onClear={() => aplicarFiltros('', estado, rol)}
                    fetchSuggestions={async (q, signal) => {
                        const params = new URLSearchParams({ q, estado, rol });
                        const resp = await sigiFetch(`${route('administracion.usuarios.sugerencias')}?${params.toString()}`, { signal });
                        if (!resp.ok) return [];
                        const json = (await resp.json()) as { sugerencias?: UsuarioAdminItem[] };
                        return json.sugerencias ?? [];
                    }}
                    getItemKey={(u) => u.id}
                    onSelect={(u) => {
                        setBuscar(u.usuario);
                        aplicarFiltros(u.usuario, estado, rol);
                    }}
                    renderItem={(u) => (
                        <>
                            <div className="min-w-0">
                                <p className="text-ink font-medium">{u.nombre_encargado}</p>
                                <p className="text-mute text-[12px]">{u.roles.length > 0 ? u.roles.map((r) => r.nombre).join(', ') : 'Sin roles'}</p>
                            </div>
                            <div className="flex shrink-0 items-center gap-2">
                                <SigiCodeBadge>{u.usuario}</SigiCodeBadge>
                                <SigiStatusText tone={!u.activo || u.bloqueado_en ? 'deuda' : 'ok'}>
                                    {!u.activo || u.bloqueado_en ? 'Bloqueado' : 'Operativo'}
                                </SigiStatusText>
                            </div>
                        </>
                    )}
                />

                <SigiSelect
                    label="Estado"
                    value={estado}
                    onChange={(e) => {
                        const v = e.target.value;
                        setEstado(v);
                        aplicarFiltros(buscar, v, rol);
                    }}
                    options={[
                        { value: 'todos', label: 'Todos los estados' },
                        { value: 'activos', label: 'Operativos' },
                        { value: 'bloqueados', label: 'Bloqueados' },
                        { value: 'sin_roles', label: 'Sin roles vigentes' },
                    ]}
                />

                <SigiSelect
                    label="Rol vigente"
                    value={rol}
                    onChange={(e) => {
                        const v = e.target.value;
                        setRol(v);
                        aplicarFiltros(buscar, estado, v);
                    }}
                    options={[{ value: 'todos', label: 'Todos los roles' }, ...catalogoRoles.map((r) => ({ value: r.codigo, label: r.nombre }))]}
                />

                <div className="flex items-center gap-2">
                    <SigiButton type="submit" variant="secondary" icon={Search}>
                        Filtrar
                    </SigiButton>
                    {(buscar !== '' || estado !== 'todos' || rol !== 'todos') && (
                        <SigiButton type="button" variant="ghost" onClick={limpiarFiltros}>
                            Limpiar
                        </SigiButton>
                    )}
                </div>
            </form>

            <section className="space-y-4">
                <SigiTable>
                    <SigiThead>
                        <tr>
                            <SigiTh>Encargado</SigiTh>
                            <SigiTh>Usuario</SigiTh>
                            <SigiTh>Roles vigentes</SigiTh>
                            <SigiTh>Estado de cuenta</SigiTh>
                            <SigiTh>Actividad de sesión</SigiTh>
                            <SigiTh className="text-right">Acciones</SigiTh>
                        </tr>
                    </SigiThead>
                    <tbody>
                        {usuarios.data.length === 0 ? (
                            <SigiEmptyRow colSpan={6}>No se encontraron cuentas de usuario con los filtros seleccionados.</SigiEmptyRow>
                        ) : (
                            usuarios.data.map((fila) => {
                                const estaBloqueado = !fila.activo || fila.bloqueado_en !== null;
                                const esCuentaPropia = auth.user?.id === fila.id;

                                return (
                                    <tr key={fila.id} className="hover:bg-tint/50">
                                        <SigiTd>
                                            <p className="text-ink font-medium">{fila.nombre_encargado}</p>
                                        </SigiTd>

                                        <SigiTd>
                                            <div className="space-y-1">
                                                <div>
                                                    <SigiCodeBadge>{fila.usuario}</SigiCodeBadge>
                                                </div>
                                            </div>
                                        </SigiTd>

                                        <SigiTd>
                                            {fila.roles.length > 0 ? (
                                                <div className="flex flex-wrap gap-1">
                                                    {fila.roles.map((r) => (
                                                        <SigiCodeBadge key={r.codigo}>{r.nombre}</SigiCodeBadge>
                                                    ))}
                                                </div>
                                            ) : (
                                                <SigiStatusText tone="pendiente">0 roles asignados</SigiStatusText>
                                            )}
                                            <p className="text-mute mt-1 text-[12px]">{fila.historial_roles.length} registro(s) en historial</p>
                                        </SigiTd>

                                        <SigiTd>
                                            {estaBloqueado ? (
                                                <div>
                                                    <SigiStatusText tone="deuda">
                                                        Bloqueado
                                                        {fila.motivo_bloqueo
                                                            ? ` · ${etiquetasMotivoBloqueo[fila.motivo_bloqueo] ?? fila.motivo_bloqueo}`
                                                            : ''}
                                                    </SigiStatusText>
                                                    {fila.bloqueado_en && (
                                                        <p className="text-mute mt-0.5 font-mono text-[12px]">{fila.bloqueado_en}</p>
                                                    )}
                                                </div>
                                            ) : (
                                                <SigiStatusText tone="ok">Operativo</SigiStatusText>
                                            )}
                                        </SigiTd>

                                        <SigiTd>
                                            <p className="text-ink text-[13px]">
                                                {fila.ultimo_acceso_en ? `Último: ${fila.ultimo_acceso_en}` : 'Sin ingresos'}
                                            </p>
                                            {fila.cierre_forzado_en && (
                                                <p className="text-mute mt-0.5 text-[12px]">Corte forzado: {fila.cierre_forzado_en}</p>
                                            )}
                                        </SigiTd>

                                        <SigiTd className="text-right">
                                            <div className="inline-flex flex-wrap items-center justify-end gap-1">
                                                {puedeAsignarRoles && (
                                                    <SigiButton variant="ghost" icon={Shield} onClick={() => setUsuarioRolesId(fila.id)}>
                                                        Roles
                                                    </SigiButton>
                                                )}

                                                {puedeCredenciales && (
                                                    <SigiButton variant="ghost" icon={KeyRound} onClick={() => setUsuarioCredenciales(fila)}>
                                                        Credenciales
                                                    </SigiButton>
                                                )}

                                                {puedeForzarCierre && !esCuentaPropia && (
                                                    <SigiButton
                                                        variant="ghost"
                                                        icon={LogOut}
                                                        onClick={() => setUsuarioCierreForzado(fila)}
                                                        title="Cerrar sesiones abiertas de inmediato"
                                                    >
                                                        Cerrar sesión
                                                    </SigiButton>
                                                )}

                                                {puedeGestionarUsuarios &&
                                                    !esCuentaPropia &&
                                                    (estaBloqueado ? (
                                                        <SigiButton
                                                            variant="ghost"
                                                            icon={Unlock}
                                                            onClick={() =>
                                                                setAccionEstado({
                                                                    usuario: fila,
                                                                    modo: 'desbloquear',
                                                                })
                                                            }
                                                        >
                                                            Desbloquear
                                                        </SigiButton>
                                                    ) : (
                                                        <SigiButton
                                                            variant="ghost"
                                                            icon={Lock}
                                                            onClick={() => setAccionEstado({ usuario: fila, modo: 'bloquear' })}
                                                        >
                                                            Bloquear
                                                        </SigiButton>
                                                    ))}
                                            </div>
                                        </SigiTd>
                                    </tr>
                                );
                            })
                        )}
                    </tbody>
                </SigiTable>

                <SigiPagination
                    currentPage={usuarios.current_page}
                    lastPage={usuarios.last_page}
                    from={usuarios.from}
                    to={usuarios.to}
                    total={usuarios.total}
                    links={usuarios.links}
                />
            </section>

            <ModalCrearUsuario open={crearAbierto} onClose={() => setCrearAbierto(false)} catalogoRoles={catalogoRoles} />

            <ModalCredencialesUsuario usuario={usuarioCredenciales} onClose={() => setUsuarioCredenciales(null)} />

            <ModalRolesHistorialUsuario usuario={usuarioRolesActual} catalogoRoles={catalogoRoles} onClose={() => setUsuarioRolesId(null)} />

            <ModalEstadoUsuario accion={accionEstado} onClose={() => setAccionEstado(null)} />

            <SigiConfirmModal
                open={usuarioCierreForzado !== null}
                onClose={() => setUsuarioCierreForzado(null)}
                onConfirm={ejecutarForzarCierre}
                loading={forzandoCierre}
                tone="warning"
                icon={LogOut}
                title="Forzar cierre de sesión"
                confirmLabel="Sí, cerrar sesiones"
                description={
                    usuarioCierreForzado ? (
                        <span>
                            Se cerrarán de inmediato todas las sesiones activas de <strong>{usuarioCierreForzado.nombre_encargado}</strong> (
                            {usuarioCierreForzado.usuario}).
                        </span>
                    ) : undefined
                }
            />
        </SigiLayout>
    );
}
