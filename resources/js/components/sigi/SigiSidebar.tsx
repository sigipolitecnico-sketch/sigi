import { useAppearance } from '@/hooks/use-appearance';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeftRight,
    BookOpen,
    CalendarRange,
    Check,
    ChevronRight,
    ChevronsUpDown,
    ClipboardList,
    FileSpreadsheet,
    GraduationCap,
    Home,
    LayoutGrid,
    LogOut,
    LucideIcon,
    Menu,
    Moon,
    MoreVertical,
    Send,
    Settings,
    SlidersHorizontal,
    Sun,
    UserCheck,
    UserMinus,
    UserPlus,
    UserRound,
    Users,
    Wrench,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

export type ModuloClave = 'panel' | 'administracion' | 'personal' | 'oficina' | 'talleres';

export interface SubItemMenu {
    clave: string;
    etiqueta: string;
    href: string;
    matchExact?: boolean;
    matchPrefixes?: string[];
    icono: LucideIcon;
    visible: boolean;
}

export interface ItemMenuModulo {
    clave: ModuloClave;
    etiqueta: string;
    href: string;
    icono: LucideIcon;
    visible: boolean;
    subItems: SubItemMenu[];
}

const etiquetasEstadoAnio: Record<string, string> = {
    activo: 'Activo',
    planificado: 'Planificado',
    cerrado: 'Cerrado',
};

export function extraerPathname(hrefOrUrl: string): string {
    try {
        if (hrefOrUrl.startsWith('http://') || hrefOrUrl.startsWith('https://')) {
            return new URL(hrefOrUrl).pathname.replace(/\/+$/, '') || '/';
        }
    } catch {
        // continuar con limpieza simple
    }
    const sinQuery = hrefOrUrl.split('?')[0]?.split('#')[0] ?? '/';
    return sinQuery.replace(/\/+$/, '') || '/';
}

export function construirModulosVisibles(can: (permiso: string) => boolean, canAny: (permisos: string[]) => boolean): ItemMenuModulo[] {
    const safeRoute = (name: string, fallback: string): string => {
        try {
            return route(name);
        } catch {
            return fallback;
        }
    };

    const modulos: ItemMenuModulo[] = [
        {
            clave: 'administracion',
            etiqueta: 'Administración',
            href: safeRoute('administracion.index', '/administracion'),
            icono: Settings,
            visible: can('administracion.usuarios.gestionar'),
            subItems: [
                {
                    clave: 'admin-inicio',
                    etiqueta: 'Inicio',
                    href: safeRoute('administracion.index', '/administracion'),
                    matchExact: true,
                    icono: Home,
                    visible: can('administracion.usuarios.gestionar'),
                },
                {
                    clave: 'admin-usuarios',
                    etiqueta: 'Usuarios y Roles',
                    href: safeRoute('administracion.usuarios.index', '/administracion/usuarios'),
                    icono: Users,
                    visible: can('administracion.usuarios.gestionar'),
                },
                {
                    clave: 'admin-estructura',
                    etiqueta: 'Años y Estructura',
                    href: safeRoute('administracion.estructura.index', '/administracion/estructura'),
                    icono: CalendarRange,
                    visible: canAny(['administracion.anios.gestionar', 'administracion.estructura.gestionar']),
                },
                {
                    clave: 'admin-talleres',
                    etiqueta: 'Catálogo de Talleres',
                    href: safeRoute('administracion.talleres.index', '/administracion/talleres'),
                    icono: Wrench,
                    visible: canAny(['administracion.talleres.catalogo', 'administracion.jefes.asignar']),
                },
            ],
        },
        {
            clave: 'personal',
            etiqueta: 'Gestión de Personal',
            href: safeRoute('personal.index', '/personal'),
            icono: Users,
            visible: can('personal.ver'),
            subItems: [
                {
                    clave: 'personal-directorio',
                    etiqueta: 'Directorio',
                    href: safeRoute('personal.index', '/personal'),
                    matchExact: true,
                    icono: Users,
                    visible: can('personal.ver'),
                },
                {
                    clave: 'personal-crear',
                    etiqueta: 'Nueva Ficha',
                    href: safeRoute('personal.create', '/personal/crear'),
                    icono: UserPlus,
                    visible: can('personal.gestionar'),
                },
                {
                    clave: 'personal-importar',
                    etiqueta: 'Importar Excel',
                    href: safeRoute('personal.importar.index', '/personal/importar'),
                    icono: FileSpreadsheet,
                    visible: can('personal.importar'),
                },
            ],
        },
        {
            clave: 'oficina',
            etiqueta: 'Oficina y Matrícula',
            href: safeRoute('oficina.index', '/oficina'),
            icono: GraduationCap,
            visible: canAny(['matricula.ver', 'derivacion.ver']),
            subItems: [
                {
                    clave: 'oficina-inicio',
                    etiqueta: 'Inicio',
                    href: safeRoute('oficina.index', '/oficina'),
                    matchExact: true,
                    icono: Home,
                    visible: can('matricula.ver'),
                },
                {
                    clave: 'oficina-matriculas',
                    etiqueta: 'Matrículas',
                    href: safeRoute('oficina.matriculas.index', '/oficina/matriculas'),
                    matchPrefixes: ['/oficina/matriculas'],
                    icono: ClipboardList,
                    visible: can('matricula.ver'),
                },
                {
                    clave: 'oficina-nueva-matricula',
                    etiqueta: 'Nueva matrícula',
                    href: safeRoute('oficina.matriculas.create', '/oficina/matriculas/crear'),
                    icono: UserCheck,
                    visible: can('matricula.crear'),
                },
                {
                    clave: 'oficina-estudiantes',
                    etiqueta: 'Estudiantes',
                    href: safeRoute('oficina.estudiantes.index', '/oficina/estudiantes'),
                    icono: Users,
                    visible: can('matricula.ver'),
                },
                {
                    clave: 'oficina-derivaciones',
                    etiqueta: 'Derivación',
                    href: safeRoute('oficina.derivaciones.index', '/oficina/derivaciones'),
                    icono: Send,
                    visible: can('derivacion.ver'),
                },
                {
                    clave: 'oficina-importar',
                    etiqueta: 'Importar SIAGIE',
                    href: safeRoute('oficina.nominas.importar.index', '/oficina/nominas/importar'),
                    icono: FileSpreadsheet,
                    visible: can('matricula.importar'),
                },
            ],
        },
        {
            clave: 'talleres',
            etiqueta: 'Gestión de Talleres',
            href: safeRoute('talleres.index', '/talleres'),
            icono: Wrench,
            visible: canAny(['talleres.ver_todos', 'talleres.ver_asignados']),
            subItems: [
                {
                    clave: 'talleres-inicio',
                    etiqueta: 'Inicio',
                    href: safeRoute('talleres.index', '/talleres'),
                    matchExact: true,
                    icono: LayoutGrid,
                    visible: canAny(['talleres.ver_todos', 'talleres.ver_asignados']),
                },
                {
                    clave: 'talleres-listado',
                    etiqueta: 'Talleres y Pagos',
                    href: safeRoute('talleres.listado', '/talleres/listado'),
                    icono: Wrench,
                    visible: canAny(['talleres.ver_todos', 'talleres.ver_asignados']),
                },
                {
                    clave: 'talleres-asignacion',
                    etiqueta: 'Asignación Inicial',
                    href: safeRoute('talleres.asignacion.index', '/talleres/asignacion'),
                    icono: UserPlus,
                    visible: can('talleres.asignar_taller'),
                },
                {
                    clave: 'talleres-cambios',
                    etiqueta: 'Cambios de Taller',
                    href: safeRoute('talleres.cambios.index', '/talleres/cambios'),
                    icono: ArrowLeftRight,
                    visible: can('talleres.cambiar_taller'),
                },
                {
                    clave: 'talleres-conceptos',
                    etiqueta: 'Conceptos',
                    href: safeRoute('talleres.conceptos.index', '/talleres/conceptos'),
                    icono: SlidersHorizontal,
                    visible: can('talleres.conceptos.gestionar'),
                },
                {
                    clave: 'talleres-modulos',
                    etiqueta: 'Módulos',
                    href: safeRoute('talleres.modulos.index', '/talleres/modulos'),
                    icono: BookOpen,
                    visible: can('talleres.modulo_formativo.gestionar'),
                },
                {
                    clave: 'talleres-importar',
                    etiqueta: 'Importar Estudiantes',
                    href: safeRoute('talleres.importar.index', '/talleres/importar'),
                    icono: FileSpreadsheet,
                    visible: can('talleres.asignar_taller'),
                },
                {
                    clave: 'talleres-salidas',
                    etiqueta: 'Trasladados y Retirados',
                    href: safeRoute('talleres.trasladados-retirados.index', '/talleres/trasladados-retirados'),
                    icono: UserMinus,
                    visible: canAny(['talleres.asignar_taller', 'talleres.cambiar_taller']),
                },
                {
                    clave: 'talleres-deudores',
                    etiqueta: 'Deudores',
                    href: safeRoute('talleres.deudores.index', '/talleres/deudores'),
                    icono: AlertTriangle,
                    visible: can('talleres.deudores.ver'),
                },
            ],
        },
    ];

    return modulos.filter((i) => i.visible);
}

export function coincidirSubItem(sub: SubItemMenu, currentPath: string): boolean {
    const subPath = extraerPathname(sub.href);
    if (sub.matchExact) {
        if (currentPath === subPath) return true;
        if (sub.matchPrefixes?.some((p) => currentPath.startsWith(p))) return true;
        return false;
    }
    return currentPath === subPath || currentPath.startsWith(`${subPath}/`);
}

export interface SigiSidebarProps {
    moduloActual?: ModuloClave;
    compacto?: boolean;
    onNavigate?: () => void;
    onToggleCollapse?: () => void;
    /** Solo los módulos que dependen del año escolar (Oficina, Talleres) muestran el selector de año y su estado. */
    mostrarAnio?: boolean;
}

export function SigiSidebar({ moduloActual, compacto = false, onNavigate, onToggleCollapse, mostrarAnio = false }: SigiSidebarProps) {
    const { auth, contexto, can, canAny } = useSigiPermisos();
    const { appearance, toggleAppearance } = useAppearance();
    const { url } = usePage();
    const currentPath = extraerPathname(url);

    const [menuContextoAbierto, setMenuContextoAbierto] = useState(false);
    const [menuUsuarioAbierto, setMenuUsuarioAbierto] = useState(false);
    const [abiertosMap, setAbiertosMap] = useState<Record<string, boolean>>({});

    const contextoRef = useRef<HTMLDivElement | null>(null);
    const usuarioRef = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        const cerrarAlClicAfuera = (e: MouseEvent) => {
            if (contextoRef.current && !contextoRef.current.contains(e.target as Node)) {
                setMenuContextoAbierto(false);
            }
            if (usuarioRef.current && !usuarioRef.current.contains(e.target as Node)) {
                setMenuUsuarioAbierto(false);
            }
        };
        const cerrarConEscape = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                setMenuContextoAbierto(false);
                setMenuUsuarioAbierto(false);
            }
        };
        document.addEventListener('mousedown', cerrarAlClicAfuera);
        document.addEventListener('keydown', cerrarConEscape);
        return () => {
            document.removeEventListener('mousedown', cerrarAlClicAfuera);
            document.removeEventListener('keydown', cerrarConEscape);
        };
    }, []);

    const itemsVisibles = construirModulosVisibles(can, canAny);
    const rolesDisponibles = auth.roles_disponibles ?? [];
    const aniosEscolares = contexto.anios_escolares ?? [];

    const manejarCambioAnio = (nuevoAnioId: number) => {
        setMenuContextoAbierto(false);
        router.post(route('sesion.anio-escolar'), { anio_escolar_id: nuevoAnioId }, { preserveScroll: true, onSuccess: () => onNavigate?.() });
    };

    const manejarCambioRol = (nuevoRol: string) => {
        setMenuContextoAbierto(false);
        router.post(route('sesion.rol-activo'), { rol: nuevoRol }, { onSuccess: () => onNavigate?.() });
    };

    const manejarCerrarSesion = () => {
        setMenuUsuarioAbierto(false);
        router.post(route('logout'));
    };

    const iniciales = (auth.user?.usuario ?? 'SI').slice(0, 2).toUpperCase();
    const rolVisible = rolesDisponibles[0]?.nombre ?? auth.rol_activo_etiqueta ?? 'Sin rol';
    const resumenContexto =
        mostrarAnio && contexto.anio_actual
            ? `Año ${contexto.anio_actual.anio} · ${auth.rol_activo_etiqueta ?? rolVisible}`
            : (auth.rol_activo_etiqueta ?? rolVisible);

    const moduloActivoItem = itemsVisibles.find((m) => m.clave === moduloActual);
    const subItemsModuloActivo = (moduloActivoItem?.subItems ?? []).filter((s) => s.visible);

    const estaExpandido = (clave: ModuloClave): boolean => {
        if (clave in abiertosMap) {
            return abiertosMap[clave];
        }
        return moduloActual === clave || itemsVisibles.length === 1;
    };

    const alternarExpandido = (clave: ModuloClave) => {
        setAbiertosMap((prev) => ({
            ...prev,
            [clave]: !estaExpandido(clave),
        }));
    };

    const renderPopoverContexto = (posicionClase: string) => {
        if (!menuContextoAbierto) return null;

        return (
            <div
                role="dialog"
                aria-label={mostrarAnio ? 'Selector de año escolar y rol' : 'Selector de rol'}
                className={`border-line bg-surface absolute z-50 w-64 rounded-xl border p-1.5 shadow-lg ${posicionClase}`}
            >
                {mostrarAnio && (
                    <>
                        <div className="px-2 py-1.5">
                            <p className="text-mute text-[11px] font-medium">Año escolar</p>
                        </div>
                        {aniosEscolares.length > 0 ? (
                            <div className="space-y-0.5">
                                {aniosEscolares.map((a) => {
                                    const seleccionado = contexto.anio_actual?.id === a.id;
                                    return (
                                        <button
                                            key={a.id}
                                            type="button"
                                            onClick={() => manejarCambioAnio(a.id)}
                                            className={`flex w-full items-center justify-between rounded-lg px-2.5 py-1.5 text-left text-[13px] transition-colors ${
                                                seleccionado ? 'bg-tint text-ink font-medium' : 'text-mute hover:bg-tint/60 hover:text-ink'
                                            }`}
                                        >
                                            <span>
                                                Año {a.anio}{' '}
                                                <span className="text-mute text-[11.5px]">· {etiquetasEstadoAnio[a.estado] ?? a.estado}</span>
                                            </span>
                                            {seleccionado && <Check size={14} strokeWidth={2} className="text-ink" />}
                                        </button>
                                    );
                                })}
                            </div>
                        ) : (
                            <p className="text-mute px-2.5 py-1.5 text-[12.5px]">Sin años registrados</p>
                        )}

                        <div className="bg-line my-1.5 h-px" />
                    </>
                )}

                <div className="px-2 py-1">
                    <p className="text-mute text-[11px] font-medium">Rol activo</p>
                </div>
                {rolesDisponibles.length >= 2 ? (
                    <div className="space-y-0.5">
                        {rolesDisponibles.map((r) => {
                            const seleccionado = auth.rol_activo === r.codigo;
                            return (
                                <button
                                    key={r.codigo}
                                    type="button"
                                    onClick={() => manejarCambioRol(r.codigo)}
                                    className={`flex w-full items-center justify-between rounded-lg px-2.5 py-1.5 text-left text-[13px] transition-colors ${
                                        seleccionado ? 'bg-tint text-ink font-medium' : 'text-mute hover:bg-tint/60 hover:text-ink'
                                    }`}
                                >
                                    <span className="truncate pr-2">{r.nombre}</span>
                                    {seleccionado && <Check size={14} strokeWidth={2} className="text-ink shrink-0" />}
                                </button>
                            );
                        })}
                    </div>
                ) : (
                    <p className="text-ink px-2.5 py-1.5 text-[12.5px] font-medium">{rolVisible}</p>
                )}
            </div>
        );
    };

    // ---- MODO RIEL DE ÍCONOS LIMPIOS (60px): Botón 3 rayas arriba + íconos puros sin cajas ----
    if (compacto) {
        return (
            <aside className="bg-shell flex h-full w-[60px] shrink-0 flex-col items-center py-3 select-none">
                {/* Ícono de 3 rayas encima para desplegar la barra lateral */}
                {onToggleCollapse && (
                    <button
                        type="button"
                        onClick={onToggleCollapse}
                        title="Desplegar menú lateral"
                        aria-label="Desplegar menú lateral"
                        className="text-ink/85 hover:bg-tint hover:text-ink flex h-10 w-10 items-center justify-center rounded-xl transition-colors"
                    >
                        <Menu size={21} strokeWidth={1.75} />
                    </button>
                )}

                {/* Selector discreto de Año / Rol en ícono limpio */}
                <div ref={contextoRef} className="relative mt-2 flex flex-col items-center">
                    <button
                        type="button"
                        onClick={() => setMenuContextoAbierto((v) => !v)}
                        title={resumenContexto}
                        aria-label={mostrarAnio ? 'Cambiar año escolar o rol' : 'Cambiar rol'}
                        className="text-mute hover:bg-tint hover:text-ink flex h-10 w-10 items-center justify-center rounded-xl transition-colors"
                    >
                        {mostrarAnio ? <CalendarRange size={20} strokeWidth={1.65} /> : <UserRound size={20} strokeWidth={1.65} />}
                    </button>
                    {renderPopoverContexto('top-0 left-13')}
                </div>

                {/* Módulos principales — solo trazos limpios */}
                <nav aria-label="Módulos del sistema" className="mt-3 flex flex-col items-center gap-2">
                    {itemsVisibles.map((item) => {
                        const Icono = item.icono;
                        const activo = moduloActual === item.clave;

                        return (
                            <Link
                                key={item.clave}
                                href={item.href}
                                onClick={onNavigate}
                                title={item.etiqueta}
                                aria-label={item.etiqueta}
                                aria-current={activo ? 'page' : undefined}
                                className={`flex h-10 w-10 items-center justify-center rounded-xl transition-colors ${
                                    activo ? 'bg-tint text-ink' : 'text-mute hover:bg-tint/70 hover:text-ink'
                                }`}
                            >
                                <Icono size={21} strokeWidth={1.65} />
                            </Link>
                        );
                    })}
                </nav>

                {/* Secciones del módulo activo — íconos puros con buen aire */}
                {subItemsModuloActivo.length > 1 && (
                    <>
                        <div className="bg-line my-3 h-px w-6" />
                        <nav
                            aria-label="Secciones del módulo"
                            className="sigi-no-scrollbar flex min-h-0 flex-1 flex-col items-center gap-1.5 overflow-y-auto"
                        >
                            {subItemsModuloActivo.map((sub) => {
                                const SubIcono = sub.icono;
                                const subActivo = coincidirSubItem(sub, currentPath);

                                return (
                                    <Link
                                        key={sub.clave}
                                        href={sub.href}
                                        onClick={onNavigate}
                                        title={sub.etiqueta}
                                        aria-label={sub.etiqueta}
                                        className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl transition-colors ${
                                            subActivo ? 'bg-tint text-ink' : 'text-mute hover:bg-tint/70 hover:text-ink'
                                        }`}
                                    >
                                        <SubIcono size={20} strokeWidth={1.65} />
                                    </Link>
                                );
                            })}
                        </nav>
                    </>
                )}

                <div ref={usuarioRef} className="relative mt-auto flex flex-col items-center gap-1.5 pt-2">
                    <button
                        type="button"
                        onClick={() => setMenuUsuarioAbierto((v) => !v)}
                        title={auth.user?.usuario ?? 'Cuenta'}
                        aria-label="Menú de sesión"
                        className="border-line bg-surface text-ink hover:bg-tint flex h-8 w-8 items-center justify-center rounded-full border text-[11px] font-semibold transition-colors"
                    >
                        {iniciales}
                    </button>

                    {menuUsuarioAbierto && (
                        <div className="border-line bg-surface absolute bottom-0 left-13 z-50 w-52 rounded-xl border p-1.5 shadow-lg">
                            <div className="border-line border-b px-2.5 py-2">
                                <p className="text-ink truncate text-[13px] font-medium">{auth.user?.usuario ?? 'Usuario'}</p>
                                <p className="text-mute truncate text-[11.5px]">{rolVisible}</p>
                            </div>
                            <button
                                type="button"
                                onClick={() => {
                                    toggleAppearance();
                                    setMenuUsuarioAbierto(false);
                                }}
                                className="text-mute hover:bg-tint hover:text-ink mt-1 flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-[13px] transition-colors"
                            >
                                {appearance === 'dark' ? <Sun size={15} /> : <Moon size={15} />}
                                <span>{appearance === 'dark' ? 'Modo claro' : 'Modo oscuro'}</span>
                            </button>
                            <button
                                type="button"
                                onClick={manejarCerrarSesion}
                                className="text-debt hover:bg-debt-soft flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-[13px] transition-colors"
                            >
                                <LogOut size={15} />
                                <span>Cerrar sesión</span>
                            </button>
                        </div>
                    )}
                </div>
            </aside>
        );
    }

    // ---- MODO EXPANDIDO (248px): Tres rayas arriba + marca tipográfica limpia (cero cuadrado de color) ----
    return (
        <aside className="bg-shell flex h-full w-[248px] shrink-0 flex-col px-3 py-3 select-none">
            {/* Fila superior: Ícono de 3 rayas encima + Nombre tipográfico limpio */}
            <div className="flex items-center gap-2 px-0.5">
                {onToggleCollapse && (
                    <button
                        type="button"
                        onClick={onToggleCollapse}
                        title="Contraer barra lateral"
                        aria-label="Contraer barra lateral"
                        className="text-ink/85 hover:bg-tint hover:text-ink flex h-9 w-9 shrink-0 items-center justify-center rounded-xl transition-colors"
                    >
                        <Menu size={20} strokeWidth={1.75} />
                    </button>
                )}
                <Link href={route('home')} onClick={onNavigate} className="min-w-0 flex-1 truncate">
                    <span className="text-ink text-[14.5px] font-semibold tracking-tight">SIGI Politécnico</span>
                </Link>
            </div>

            {/* Selector minimalista de Año Escolar y Rol Activo (sin cajas de ícono) */}
            <div ref={contextoRef} className="relative mt-2.5">
                <button
                    type="button"
                    onClick={() => setMenuContextoAbierto((v) => !v)}
                    className="border-line bg-surface/60 hover:bg-tint flex w-full items-center justify-between gap-2 rounded-lg border px-3 py-2 text-left transition-colors"
                >
                    <span className="text-ink/90 truncate text-[12.5px] font-medium">{resumenContexto}</span>
                    <ChevronsUpDown size={14} strokeWidth={1.75} className="text-mute shrink-0" />
                </button>

                {renderPopoverContexto('top-full right-0 left-0 mt-1 w-auto')}
            </div>

            {/* Árbol de navegación limpio */}
            <nav aria-label="Módulos del sistema" className="sigi-no-scrollbar mt-4 min-h-0 flex-1 overflow-y-auto">
                <p className="text-mute px-2 pb-1.5 text-[11px] font-medium tracking-wide uppercase">Navegación</p>

                <ul className="space-y-0.5">
                    {itemsVisibles.map((item) => {
                        const Icono = item.icono;
                        const activo = moduloActual === item.clave;
                        const subs = item.subItems.filter((s) => s.visible);
                        const expandido = estaExpandido(item.clave);

                        return (
                            <li key={item.clave}>
                                <div className="flex items-center">
                                    <Link
                                        href={item.href}
                                        onClick={onNavigate}
                                        aria-current={activo ? 'page' : undefined}
                                        className={`flex min-w-0 flex-1 items-center gap-2.5 rounded-lg px-2.5 py-2 text-[13.5px] transition-colors ${
                                            activo ? 'bg-tint text-ink font-medium' : 'text-mute hover:bg-tint/70 hover:text-ink'
                                        }`}
                                    >
                                        <Icono size={18} strokeWidth={1.65} className={activo ? 'text-ink shrink-0' : 'text-mute shrink-0'} />
                                        <span className="truncate">{item.etiqueta}</span>
                                    </Link>

                                    {subs.length > 1 && (
                                        <button
                                            type="button"
                                            aria-label={`Alternar secciones de ${item.etiqueta}`}
                                            onClick={() => alternarExpandido(item.clave)}
                                            className="text-mute hover:bg-tint hover:text-ink ml-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-md transition-colors"
                                        >
                                            <ChevronRight
                                                size={14}
                                                strokeWidth={1.75}
                                                className={`transition-transform duration-150 ${expandido ? 'rotate-90' : ''}`}
                                            />
                                        </button>
                                    )}
                                </div>

                                {expandido && subs.length > 1 && (
                                    <ul className="border-line mt-0.5 mb-1.5 ml-4 space-y-0.5 border-l pl-2.5">
                                        {subs.map((sub) => {
                                            const subActivo = activo && coincidirSubItem(sub, currentPath);

                                            return (
                                                <li key={sub.clave}>
                                                    <Link
                                                        href={sub.href}
                                                        onClick={onNavigate}
                                                        aria-current={subActivo ? 'page' : undefined}
                                                        className={`block truncate rounded-md px-2.5 py-1.5 text-[13px] transition-colors ${
                                                            subActivo ? 'bg-tint text-ink font-medium' : 'text-mute hover:bg-tint/60 hover:text-ink'
                                                        }`}
                                                    >
                                                        {sub.etiqueta}
                                                    </Link>
                                                </li>
                                            );
                                        })}
                                    </ul>
                                )}
                            </li>
                        );
                    })}
                </ul>
            </nav>

            {/* Pie de usuario limpio (sin cambio de contraseña propia) */}
            <div ref={usuarioRef} className="border-line relative mt-2 border-t pt-2.5">
                <button
                    type="button"
                    onClick={() => setMenuUsuarioAbierto((v) => !v)}
                    className="hover:bg-tint flex w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left transition-colors"
                >
                    <span className="border-line bg-surface text-ink flex h-8 w-8 shrink-0 items-center justify-center rounded-full border text-[11.5px] font-semibold">
                        {iniciales}
                    </span>
                    <span className="min-w-0 flex-1">
                        <span className="text-ink block truncate text-[13px] leading-tight font-medium">{auth.user?.usuario ?? 'Usuario'}</span>
                        <span className="text-mute mt-0.5 block truncate text-[11.5px] leading-tight">{rolVisible}</span>
                    </span>
                    <MoreVertical size={15} strokeWidth={1.75} className="text-mute shrink-0" />
                </button>

                {menuUsuarioAbierto && (
                    <div className="border-line bg-surface absolute right-0 bottom-full left-0 z-50 mb-1.5 rounded-xl border p-1.5 shadow-lg">
                        <button
                            type="button"
                            onClick={() => {
                                toggleAppearance();
                                setMenuUsuarioAbierto(false);
                            }}
                            className="text-ink hover:bg-tint flex w-full items-center gap-2.5 rounded-lg px-2.5 py-1.5 text-[13px] transition-colors"
                        >
                            {appearance === 'dark' ? (
                                <Sun size={15} strokeWidth={1.75} className="text-mute" />
                            ) : (
                                <Moon size={15} strokeWidth={1.75} className="text-mute" />
                            )}
                            <span>{appearance === 'dark' ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'}</span>
                        </button>
                        <div className="bg-line my-1 h-px" />
                        <button
                            type="button"
                            onClick={manejarCerrarSesion}
                            className="text-debt hover:bg-debt-soft flex w-full items-center gap-2.5 rounded-lg px-2.5 py-1.5 text-[13px] transition-colors"
                        >
                            <LogOut size={15} strokeWidth={1.75} />
                            <span>Cerrar sesión</span>
                        </button>
                    </div>
                )}
            </div>
        </aside>
    );
}
