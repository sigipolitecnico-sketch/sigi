import { useAppearance } from '@/hooks/use-appearance';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { Head, Link, usePage } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, ChevronRight, Lock, Menu, Moon, Sun, X } from 'lucide-react';
import React, { ReactNode, useEffect, useState } from 'react';
import { SigiAlert } from './SigiAlert';
import { coincidirSubItem, construirModulosVisibles, extraerPathname, ModuloClave, SigiSidebar } from './SigiSidebar';

const STORAGE_SIDEBAR_KEY = 'sigi_sidebar_compacto';

export interface SigiSubBreadcrumb {
    label: string;
    onBackToSection?: () => void;
    sectionHref?: string;
}

export interface SigiLayoutProps {
    title?: string;
    moduloActual?: ModuloClave;
    esModuloAnual?: boolean;
    subBreadcrumb?: SigiSubBreadcrumb | null;
    children: ReactNode;
}

export function SigiLayout({ title, moduloActual, esModuloAnual = false, subBreadcrumb = null, children }: SigiLayoutProps) {
    const [menuMovilAbierto, setMenuMovilAbierto] = useState(false);
    const [sidebarCompacto, setSidebarCompacto] = useState<boolean>(() => {
        if (typeof window === 'undefined') {
            return false;
        }
        try {
            return window.localStorage.getItem(STORAGE_SIDEBAR_KEY) === '1';
        } catch {
            return false;
        }
    });

    const { contexto, flash, can, canAny } = useSigiPermisos();
    const { appearance, toggleAppearance } = useAppearance();
    const { url } = usePage();
    const currentPath = extraerPathname(url);

    useEffect(() => {
        try {
            window.localStorage.setItem(STORAGE_SIDEBAR_KEY, sidebarCompacto ? '1' : '0');
        } catch {
            // Ignorar entornos sin almacenamiento local
        }
    }, [sidebarCompacto]);

    const mostrarAvisoSinAnio = esModuloAnual && !contexto.anio_actual;
    const mostrarAvisoAnioCerrado = esModuloAnual && contexto.anio_cerrado;
    const puedeRegularizarCerrado = can('talleres.pagos.regularizar_cerrado');

    const modulos = construirModulosVisibles(can, canAny);
    const modItem = modulos.find((m) => m.clave === moduloActual);
    const subItem = modItem?.subItems.filter((s) => s.visible).find((s) => coincidirSubItem(s, currentPath));
    const mostrarSubEnMiga = Boolean(subItem) && extraerPathname(subItem!.href) !== extraerPathname(modItem?.href ?? '');

    return (
        <>
            {title && <Head title={title} />}

            <div
                style={
                    {
                        '--sigi-sidebar-w': sidebarCompacto ? '60px' : '248px',
                        '--sigi-top-h': '0px',
                    } as React.CSSProperties
                }
                className="bg-shell text-ink min-h-screen lg:flex"
            >
                {/* Drawer móvil */}
                {menuMovilAbierto && (
                    <div
                        className="fixed inset-0 z-50 flex bg-black/60 backdrop-blur-[1px] lg:hidden print:hidden"
                        onClick={() => setMenuMovilAbierto(false)}
                    >
                        <div className="border-line bg-shell relative h-full border-r shadow-xl" onClick={(e) => e.stopPropagation()}>
                            <button
                                type="button"
                                onClick={() => setMenuMovilAbierto(false)}
                                aria-label="Cerrar menú"
                                className="text-mute hover:bg-tint hover:text-ink absolute top-3.5 right-2.5 z-10 flex h-8 w-8 items-center justify-center rounded-lg"
                            >
                                <X size={18} strokeWidth={1.75} />
                            </button>
                            <SigiSidebar
                                moduloActual={moduloActual}
                                mostrarAnio={esModuloAnual}
                                compacto={false}
                                onNavigate={() => setMenuMovilAbierto(false)}
                            />
                        </div>
                    </div>
                )}

                {/* Sidebar en escritorio con botón de 3 rayas arriba */}
                <div className="hidden lg:sticky lg:top-0 lg:block lg:h-screen print:hidden">
                    <SigiSidebar
                        moduloActual={moduloActual}
                        mostrarAnio={esModuloAnual}
                        compacto={sidebarCompacto}
                        onToggleCollapse={() => setSidebarCompacto((v) => !v)}
                    />
                </div>

                {/* Panel principal enmarcado */}
                <main className="bg-page lg:border-line flex min-h-screen min-w-0 flex-1 flex-col lg:my-2 lg:mr-2 lg:min-h-[calc(100vh-16px)] lg:rounded-xl lg:border print:m-0 print:border-0">
                    {/* Barra superior: 3 rayas en móvil + Miga de pan limpia */}
                    <header className="border-line flex h-12 shrink-0 items-center justify-between gap-3 border-b px-4 lg:px-7 print:hidden">
                        <div className="flex min-w-0 items-center gap-2.5">
                            <button
                                type="button"
                                onClick={() => setMenuMovilAbierto(true)}
                                aria-label="Abrir menú"
                                className="text-ink/85 hover:bg-tint flex h-8 w-8 shrink-0 items-center justify-center rounded-lg lg:hidden"
                            >
                                <Menu size={20} strokeWidth={1.75} />
                            </button>

                            <nav aria-label="Ruta actual" className="flex min-w-0 items-center gap-1.5 text-[13px]">
                                {modItem ? (
                                    <>
                                        <Link
                                            href={modItem.href}
                                            className={`truncate transition-colors ${
                                                mostrarSubEnMiga || (title && !subItem) ? 'text-mute hover:text-ink' : 'text-ink font-medium'
                                            }`}
                                        >
                                            {modItem.etiqueta}
                                        </Link>
                                        {mostrarSubEnMiga && subItem && (
                                            <>
                                                <ChevronRight size={13} className="text-mute shrink-0" />
                                                {subBreadcrumb ? (
                                                    subBreadcrumb.onBackToSection ? (
                                                        <button
                                                            type="button"
                                                            onClick={subBreadcrumb.onBackToSection}
                                                            className="text-mute hover:text-ink cursor-pointer truncate transition-colors"
                                                        >
                                                            {subItem.etiqueta}
                                                        </button>
                                                    ) : (
                                                        <Link
                                                            href={subBreadcrumb.sectionHref ?? subItem.href}
                                                            className="text-mute hover:text-ink truncate transition-colors"
                                                        >
                                                            {subItem.etiqueta}
                                                        </Link>
                                                    )
                                                ) : (
                                                    <span className="text-ink truncate font-medium">{subItem.etiqueta}</span>
                                                )}
                                            </>
                                        )}
                                        {subBreadcrumb && (
                                            <>
                                                <ChevronRight size={13} className="text-mute shrink-0" />
                                                <span className="text-ink truncate font-medium">{subBreadcrumb.label}</span>
                                            </>
                                        )}
                                        {!subItem && !subBreadcrumb && title && title !== modItem.etiqueta && (
                                            <>
                                                <ChevronRight size={13} className="text-mute shrink-0" />
                                                <span className="text-ink truncate font-medium">{title}</span>
                                            </>
                                        )}
                                    </>
                                ) : (
                                    <span className="text-ink truncate font-medium">{title ?? 'SIGI'}</span>
                                )}
                            </nav>
                        </div>

                        <div className="flex shrink-0 items-center gap-2">
                            {esModuloAnual && contexto.anio_actual && (
                                <span className="bg-tint text-mute hidden items-center gap-1.5 rounded-md px-2.5 py-1 text-[11.5px] font-medium sm:inline-flex">
                                    <span
                                        aria-hidden="true"
                                        className={`h-1.5 w-1.5 rounded-full ${contexto.anio_cerrado ? 'bg-[#F5A623]' : 'bg-[#10B981]'}`}
                                    />
                                    <span>
                                        Año {contexto.anio_actual.anio}
                                        {contexto.anio_cerrado ? ' · Cerrado' : ''}
                                    </span>
                                </span>
                            )}

                            <button
                                type="button"
                                onClick={toggleAppearance}
                                title={appearance === 'dark' ? 'Modo claro' : 'Modo oscuro'}
                                aria-label={appearance === 'dark' ? 'Modo claro' : 'Modo oscuro'}
                                className="text-mute hover:bg-tint hover:text-ink flex h-8 w-8 items-center justify-center rounded-lg transition-colors"
                            >
                                {appearance === 'dark' ? <Sun size={16} strokeWidth={1.75} /> : <Moon size={16} strokeWidth={1.75} />}
                            </button>
                        </div>
                    </header>

                    {/* Contenido del panel */}
                    <div className="mx-auto w-full max-w-[1440px] flex-1 space-y-6 px-4 py-6 lg:px-8 lg:py-7 print:max-w-none print:p-0">
                        {mostrarAvisoSinAnio && (
                            <SigiAlert tone="pendiente" icon={AlertCircle} title="Sin año escolar registrado">
                                Planifique y active primero el periodo vigente desde Administración → Años y Estructura.
                            </SigiAlert>
                        )}

                        {mostrarAvisoAnioCerrado && (
                            <SigiAlert tone="pendiente" icon={Lock} title={`Año escolar ${contexto.anio_actual?.anio ?? ''} cerrado · Solo lectura`}>
                                {puedeRegularizarCerrado
                                    ? 'Como Subdirectora de Talleres únicamente está habilitada la regularización de cuotas pendientes en deuda.'
                                    : 'Los registros de este año escolar son únicamente de consulta.'}
                            </SigiAlert>
                        )}

                        {flash?.exito && (
                            <SigiAlert tone="ok" icon={CheckCircle2}>
                                {flash.exito}
                            </SigiAlert>
                        )}

                        {flash?.error && (
                            <SigiAlert tone="deuda" icon={AlertCircle}>
                                {flash.error}
                            </SigiAlert>
                        )}

                        {children}
                    </div>
                </main>
            </div>
        </>
    );
}
