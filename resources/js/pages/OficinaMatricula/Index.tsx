import { ModuloClave, SigiHubCard, SigiHubTone, SigiLayout } from '@/components/sigi';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { AnioResumen } from '@/modules/OficinaMatricula/types/oficina';
import { ClipboardList, FileSpreadsheet, LucideIcon, Send, UserCheck, Users } from 'lucide-react';

interface OficinaPortadaProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    metricas: {
        matriculados: number;
        ratificaciones: number;
        nuevos_traslados: number;
        trasladados_retirados: number;
    };
}

export default function Index({ moduloActual, metricas }: OficinaPortadaProps) {
    const { can } = useSigiPermisos();

    const tarjetas: {
        key: string;
        title: string;
        href: string;
        icon: LucideIcon;
        tone: SigiHubTone;
        badge?: string | number;
    }[] = [
        ...(can('matricula.ver')
            ? [
                  {
                      key: 'matriculas',
                      title: 'Matrículas',
                      href: route('oficina.matriculas.index'),
                      icon: ClipboardList,
                      tone: 'info' as SigiHubTone,
                      badge: metricas.matriculados > 0 ? metricas.matriculados : undefined,
                  },
              ]
            : []),
        ...(can('matricula.crear')
            ? [
                  {
                      key: 'nueva-matricula',
                      title: 'Nueva matrícula',
                      href: route('oficina.matriculas.create'),
                      icon: UserCheck,
                      tone: 'ok' as SigiHubTone,
                  },
              ]
            : []),
        ...(can('matricula.ver')
            ? [
                  {
                      key: 'estudiantes',
                      title: 'Estudiantes',
                      href: route('oficina.estudiantes.index'),
                      icon: Users,
                      tone: 'violet' as SigiHubTone,
                  },
              ]
            : []),
        ...(can('matricula.importar')
            ? [
                  {
                      key: 'importar',
                      title: 'Importar SIAGIE',
                      href: route('oficina.nominas.importar.index'),
                      icon: FileSpreadsheet,
                      tone: 'pend' as SigiHubTone,
                  },
              ]
            : []),
        ...(can('derivacion.ver')
            ? [
                  {
                      key: 'derivaciones',
                      title: 'Derivación',
                      href: route('oficina.derivaciones.index'),
                      icon: Send,
                      tone: 'wine' as SigiHubTone,
                  },
              ]
            : []),
    ];

    return (
        <SigiLayout title="Oficina y Matrícula" moduloActual={moduloActual} esModuloAnual>
            <div className="flex min-h-[calc(100dvh-150px)] flex-col items-center justify-center py-4">
                <div className="mx-auto grid w-full max-w-[920px] grid-cols-2 gap-4 sm:grid-cols-3 sm:gap-5">
                    {tarjetas.map((t) => (
                        <SigiHubCard key={t.key} title={t.title} href={t.href} icon={t.icon} tone={t.tone} badge={t.badge} />
                    ))}
                </div>
            </div>
        </SigiLayout>
    );
}
