import { ModuloClave, SigiHubCard, SigiHubTone, SigiLayout, SigiPageHeader } from '@/components/sigi';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { BuscadorHistorialEstudiante, EstudianteBuscadorHistorial } from '@/modules/GestionTalleres/components/BuscadorHistorialEstudiante';
import { AnioResumen, TallerResumen } from '@/modules/GestionTalleres/types/talleres';
import { AlertTriangle, ArrowLeftRight, BookOpen, FileSpreadsheet, LucideIcon, SlidersHorizontal, UserMinus, UserPlus, Wrench } from 'lucide-react';

interface GestionTalleresIndexProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    talleres: TallerResumen[];
    buscadorEstudiantes: EstudianteBuscadorHistorial[];
    metricas: {
        talleres_visibles: number;
        estudiantes_inscritos: number;
        pendientes_asignacion: number;
        trasladados_retirados?: number;
        estudiantes_con_deuda: number;
        monto_recaudado: number;
    };
}

interface ApartadoTalleresCard {
    clave: string;
    titulo: string;
    href: string;
    icono: LucideIcon;
    tono: SigiHubTone;
    badge?: string | number;
    visible: boolean;
}

export default function Index({ moduloActual, buscadorEstudiantes = [], metricas }: GestionTalleresIndexProps) {
    const { can, canAny } = useSigiPermisos();

    const apartados: ApartadoTalleresCard[] = [
        {
            clave: 'listado',
            titulo: 'Talleres y Pagos',
            href: route('talleres.listado'),
            icono: Wrench,
            tono: 'info',
            badge: metricas.talleres_visibles > 0 ? metricas.talleres_visibles : undefined,
            visible: canAny(['talleres.ver_todos', 'talleres.ver_asignados']),
        },
        {
            clave: 'asignacion',
            titulo: 'Asignación Inicial',
            href: route('talleres.asignacion.index'),
            icono: UserPlus,
            tono: 'pend',
            badge: metricas.pendientes_asignacion > 0 ? metricas.pendientes_asignacion : undefined,
            visible: can('talleres.asignar_taller'),
        },
        {
            clave: 'cambios',
            titulo: 'Cambios de Taller',
            href: route('talleres.cambios.index'),
            icono: ArrowLeftRight,
            tono: 'violet',
            visible: can('talleres.cambiar_taller'),
        },
        {
            clave: 'conceptos',
            titulo: 'Conceptos',
            href: route('talleres.conceptos.index'),
            icono: SlidersHorizontal,
            tono: 'ok',
            visible: can('talleres.conceptos.gestionar'),
        },
        {
            clave: 'modulos',
            titulo: 'Módulos',
            href: route('talleres.modulos.index'),
            icono: BookOpen,
            tono: 'info',
            visible: can('talleres.modulo_formativo.gestionar'),
        },
        {
            clave: 'importar',
            titulo: 'Importar Estudiantes',
            href: route('talleres.importar.index'),
            icono: FileSpreadsheet,
            tono: 'ok',
            visible: can('talleres.asignar_taller'),
        },
        {
            clave: 'salidas',
            titulo: 'Trasladados y Retirados',
            href: route('talleres.trasladados-retirados.index'),
            icono: UserMinus,
            tono: 'pend',
            badge: (metricas.trasladados_retirados ?? 0) > 0 ? metricas.trasladados_retirados : undefined,
            visible: canAny(['talleres.asignar_taller', 'talleres.cambiar_taller']),
        },
        {
            clave: 'deudores',
            titulo: 'Deudores',
            href: route('talleres.deudores.index'),
            icono: AlertTriangle,
            tono: 'wine',
            badge: metricas.estudiantes_con_deuda > 0 ? metricas.estudiantes_con_deuda : undefined,
            visible: can('talleres.deudores.ver'),
        },
    ];

    const apartadosVisibles = apartados.filter((a) => a.visible);

    return (
        <SigiLayout title="Gestión de Talleres" moduloActual={moduloActual} esModuloAnual>
            <div className="mx-auto w-full max-w-[980px] space-y-7 py-2">
                <SigiPageHeader title="Gestión de Talleres" />

                {can('talleres.ficha_deudas') && <BuscadorHistorialEstudiante estudiantes={buscadorEstudiantes} />}

                <section aria-label="Apartados de Gestión de Talleres" className="flex flex-wrap justify-center gap-4 sm:gap-5">
                    {apartadosVisibles.map((item) => (
                        <div key={item.clave} className="w-[calc(50%-8px)] sm:w-[226px]">
                            <SigiHubCard title={item.titulo} href={item.href} icon={item.icono} tone={item.tono} badge={item.badge} />
                        </div>
                    ))}
                </section>
            </div>
        </SigiLayout>
    );
}
