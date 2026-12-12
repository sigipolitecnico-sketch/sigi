import { ModuloClave, SigiHubCard, SigiHubTone, SigiLayout } from '@/components/sigi';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { CalendarRange, LucideIcon, Users, Wrench } from 'lucide-react';

interface AdministracionPortadaProps {
    moduloActual: ModuloClave;
    resumen: {
        usuarios_activos: number;
        anio_activo: number | null;
        talleres_activos: number;
    };
}

export default function Index({ moduloActual, resumen }: AdministracionPortadaProps) {
    const { canAny } = useSigiPermisos();

    const tarjetas: {
        key: string;
        title: string;
        href: string;
        icon: LucideIcon;
        tone: SigiHubTone;
        badge?: string | number;
    }[] = [
        {
            key: 'usuarios',
            title: 'Usuarios y Roles',
            href: route('administracion.usuarios.index'),
            icon: Users,
            tone: 'info',
            badge: resumen.usuarios_activos > 0 ? resumen.usuarios_activos : undefined,
        },
        ...(canAny(['administracion.anios.gestionar', 'administracion.estructura.gestionar'])
            ? [
                  {
                      key: 'estructura',
                      title: 'Años y Estructura',
                      href: route('administracion.estructura.index'),
                      icon: CalendarRange,
                      tone: 'ok' as SigiHubTone,
                      badge: resumen.anio_activo ?? undefined,
                  },
              ]
            : []),
        ...(canAny(['administracion.talleres.catalogo', 'administracion.jefes.asignar'])
            ? [
                  {
                      key: 'talleres',
                      title: 'Catálogo de Talleres',
                      href: route('administracion.talleres.index'),
                      icon: Wrench,
                      tone: 'violet' as SigiHubTone,
                      badge: resumen.talleres_activos > 0 ? resumen.talleres_activos : undefined,
                  },
              ]
            : []),
    ];

    return (
        <SigiLayout title="Administración" moduloActual={moduloActual} esModuloAnual={false}>
            <div className="flex min-h-[calc(100dvh-150px)] flex-col items-center justify-center py-4">
                <div className="mx-auto grid w-full max-w-[660px] grid-cols-2 gap-4 sm:gap-5">
                    {tarjetas.map((t) => (
                        <SigiHubCard key={t.key} title={t.title} href={t.href} icon={t.icon} tone={t.tone} badge={t.badge} />
                    ))}
                </div>
            </div>
        </SigiLayout>
    );
}
