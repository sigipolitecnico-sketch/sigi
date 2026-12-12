import {
    ModuloClave,
    SigiButton,
    SigiCodeBadge,
    SigiEmptyRow,
    SigiLayout,
    SigiLiveSearch,
    SigiMetricRow,
    SigiPageHeader,
    SigiSelect,
    SigiTable,
    SigiTd,
    SigiTh,
    SigiThead,
} from '@/components/sigi';
import { AnioResumen, NominaEspecialidadEstudiante, SeccionOpcion } from '@/modules/GestionTalleres/types/talleres';
import { Link, router } from '@inertiajs/react';
import { Download, Eye, FileSpreadsheet, Search } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

interface ModuloDetalle {
    id: number;
    taller_id: number;
    taller_codigo: string;
    taller_nombre: string;
    grado_id: number;
    grado_numero: number;
    grado: string;
    nombre: string;
    descripcion: string | null;
    activo: boolean;
}

interface ModuloShowProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    modulo: ModuloDetalle;
    seccionesGrado: SeccionOpcion[];
    estudiantes: NominaEspecialidadEstudiante[];
    filtros: {
        seccion_id: string;
        buscar: string;
    };
}

export default function Show({ moduloActual, anioSeleccionado, modulo, seccionesGrado, estudiantes, filtros }: ModuloShowProps) {
    const [seccionId, setSeccionId] = useState(filtros.seccion_id);
    const [buscar, setBuscar] = useState(filtros.buscar);

    const aplicarFiltros = (e?: FormEvent, overrides?: Partial<typeof filtros>) => {
        e?.preventDefault();
        router.get(
            route('talleres.modulos.show', modulo.id),
            {
                seccion_id: overrides?.seccion_id ?? seccionId,
                buscar: overrides?.buscar ?? buscar,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const queryExportacion = useMemo(() => {
        const params = new URLSearchParams();
        if (seccionId) params.set('seccion_id', seccionId);
        if (buscar.trim()) params.set('buscar', buscar.trim());
        const qs = params.toString();
        return qs ? `?${qs}` : '';
    }, [seccionId, buscar]);

    const seccionesPresentes = useMemo(() => {
        const set = new Set(estudiantes.map((e) => e.seccion));
        return Array.from(set).sort();
    }, [estudiantes]);

    return (
        <SigiLayout
            title={`${modulo.grado} · ${modulo.taller_nombre}`}
            moduloActual={moduloActual}
            esModuloAnual
            subBreadcrumb={{
                label: `${modulo.grado} · ${modulo.taller_nombre}`,
                sectionHref: route('talleres.modulos.index', { taller_id: modulo.taller_id }),
            }}
        >
            <SigiPageHeader
                backHref={route('talleres.modulos.index', { taller_id: modulo.taller_id })}
                backLabel="Módulos"
                title={`${modulo.grado} · ${modulo.taller_nombre}`}
                subtitle={modulo.nombre}
                actions={
                    <>
                        <a href={`${route('talleres.modulos.exportar.excel', modulo.id)}${queryExportacion}`}>
                            <SigiButton variant="secondary" icon={FileSpreadsheet}>
                                Excel
                            </SigiButton>
                        </a>
                        <a href={`${route('talleres.modulos.exportar.pdf', modulo.id)}${queryExportacion}`}>
                            <SigiButton variant="primary" icon={Download}>
                                PDF
                            </SigiButton>
                        </a>
                    </>
                }
            />

            <SigiMetricRow
                items={[
                    {
                        label: 'Estudiantes activos',
                        value: estudiantes.length,
                        tone: 'ok',
                    },
                    {
                        label: 'Grado',
                        value: modulo.grado,
                        tone: 'info',
                    },
                    {
                        label: 'Secciones con inscritos',
                        value: seccionesPresentes.length > 0 ? seccionesPresentes.join(', ') : '—',
                        tone: 'default',
                    },
                ]}
            />

            <form onSubmit={aplicarFiltros} className="border-line bg-surface grid grid-cols-1 gap-4 rounded-xl border p-4 shadow-2xs sm:grid-cols-4">
                <div className="sm:col-span-2">
                    <SigiLiveSearch<NominaEspecialidadEstudiante>
                        label="Buscar estudiante"
                        value={buscar}
                        onChange={setBuscar}
                        onClear={() => aplicarFiltros(undefined, { buscar: '' })}
                        placeholder="Apellidos, nombres, documento o SIAGIE..."
                        items={estudiantes}
                        filterItem={(est, q) => {
                            const m = q.toLowerCase();
                            return (
                                est.nombre_completo.toLowerCase().includes(m) ||
                                est.numero_documento.toLowerCase().includes(m) ||
                                est.codigo_siagie.includes(m) ||
                                est.seccion.toLowerCase().includes(m)
                            );
                        }}
                        getItemKey={(est) => est.matricula_id}
                        onSelect={(est) => {
                            const criterio = est.numero_documento || est.nombre_completo;
                            setBuscar(criterio);
                            aplicarFiltros(undefined, { buscar: criterio });
                        }}
                        renderItem={(est) => (
                            <>
                                <div className="min-w-0">
                                    <p className="text-ink font-medium">{est.nombre_completo}</p>
                                    <p className="text-mute text-[12px]">
                                        {est.grado} {est.seccion}
                                        {est.numero_documento ? ` · ${est.numero_documento}` : ''}
                                    </p>
                                </div>
                                <SigiCodeBadge>
                                    {est.grado} {est.seccion}
                                </SigiCodeBadge>
                            </>
                        )}
                    />
                </div>
                <SigiSelect
                    label={`Sección de ${modulo.grado}`}
                    value={seccionId}
                    onChange={(e) => {
                        const nueva = e.target.value;
                        setSeccionId(nueva);
                        aplicarFiltros(undefined, { seccion_id: nueva });
                    }}
                    options={[
                        { value: '', label: 'Todas las secciones' },
                        ...seccionesGrado.map((s) => ({
                            value: String(s.id),
                            label: `${s.grado} ${s.letra}`,
                        })),
                    ]}
                />
                <div className="flex items-end">
                    <SigiButton type="submit" variant="secondary" icon={Search} className="w-full">
                        Filtrar
                    </SigiButton>
                </div>
            </form>

            <SigiTable>
                <SigiThead>
                    <tr>
                        <SigiTh className="w-14">N.º</SigiTh>
                        <SigiTh>Estudiante</SigiTh>
                        <SigiTh>Sección</SigiTh>
                        <SigiTh>Documento</SigiTh>
                        <SigiTh>Código SIAGIE</SigiTh>
                        <SigiTh className="text-right">Ficha</SigiTh>
                    </tr>
                </SigiThead>
                <tbody>
                    {estudiantes.length === 0 ? (
                        <SigiEmptyRow colSpan={6}>
                            No hay estudiantes activos inscritos en {modulo.taller_nombre} ({modulo.grado}) para el año {anioSeleccionado.anio}.
                        </SigiEmptyRow>
                    ) : (
                        estudiantes.map((est) => (
                            <tr key={est.matricula_id} className="hover:bg-tint/50">
                                <SigiTd className="text-mute font-mono text-[12px]">{est.item}</SigiTd>
                                <SigiTd className="text-ink font-medium">{est.nombre_completo}</SigiTd>
                                <SigiTd>
                                    <SigiCodeBadge>
                                        {est.grado} {est.seccion}
                                    </SigiCodeBadge>
                                </SigiTd>
                                <SigiTd>
                                    {est.numero_documento ? (
                                        <SigiCodeBadge>
                                            {est.tipo_documento ? `${est.tipo_documento} ` : ''}
                                            {est.numero_documento}
                                        </SigiCodeBadge>
                                    ) : (
                                        <span className="text-mute text-[12px]">—</span>
                                    )}
                                </SigiTd>
                                <SigiTd>
                                    {est.codigo_siagie ? (
                                        <SigiCodeBadge>{est.codigo_siagie}</SigiCodeBadge>
                                    ) : (
                                        <span className="text-mute text-[12px]">—</span>
                                    )}
                                </SigiTd>
                                <SigiTd className="text-right">
                                    <Link href={route('talleres.estudiantes.historial', est.estudiante_id)}>
                                        <SigiButton variant="ghost" icon={Eye}>
                                            Historial
                                        </SigiButton>
                                    </Link>
                                </SigiTd>
                            </tr>
                        ))
                    )}
                </tbody>
            </SigiTable>
        </SigiLayout>
    );
}
