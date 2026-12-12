import {
    ModuloClave,
    SigiButton,
    SigiCodeBadge,
    SigiEmptyRow,
    SigiLayout,
    SigiLiveSearch,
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
import { FichaEstudianteCompleta, PaginadoSigi } from '@/modules/OficinaMatricula/types/oficina';
import { Link, router } from '@inertiajs/react';
import { FileText, Printer, RotateCcw, Search } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface EstudiantesIndexProps {
    moduloActual: ModuloClave;
    filtros: {
        buscar: string;
        estado: string;
    };
    estudiantes: PaginadoSigi<FichaEstudianteCompleta>;
}

export default function Index({ moduloActual, filtros, estudiantes }: EstudiantesIndexProps) {
    const { can } = useSigiPermisos();
    const puedeImprimirFicha = can('matricula.ver') || can('matricula.exportar');

    const [buscar, setBuscar] = useState(filtros.buscar);
    const [estado, setEstado] = useState(filtros.estado);

    const hayFiltrosActivos = buscar.trim() !== '' || estado !== 'todos';

    const filtrar = (e?: FormEvent, nuevoEstado?: string, nuevoBuscar?: string) => {
        e?.preventDefault();
        router.get(
            route('oficina.estudiantes.index'),
            {
                buscar: nuevoBuscar ?? buscar,
                estado: nuevoEstado ?? estado,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const limpiarFiltros = () => {
        setBuscar('');
        setEstado('todos');
        router.get(route('oficina.estudiantes.index'), { buscar: '', estado: 'todos' }, { preserveState: true, preserveScroll: true });
    };

    return (
        <SigiLayout title="Estudiantes" moduloActual={moduloActual} esModuloAnual>
            <SigiPageHeader backHref={route('oficina.index')} backLabel="Oficina y Matrícula" title="Estudiantes" />

            <form onSubmit={filtrar} className="border-line bg-surface flex flex-col gap-4 rounded-[4px] border p-5 sm:flex-row sm:items-end">
                <div className="flex-1">
                    <SigiLiveSearch<FichaEstudianteCompleta>
                        label="Buscar en todo el padrón"
                        value={buscar}
                        onChange={setBuscar}
                        onClear={() => filtrar(undefined, estado, '')}
                        placeholder="Documento, código SIAGIE o apellidos y nombres..."
                        fetchSuggestions={async (q, signal) => {
                            const params = new URLSearchParams({ q, estado });
                            const resp = await sigiFetch(`${route('oficina.estudiantes.sugerencias')}?${params.toString()}`, { signal });
                            if (!resp.ok) return [];
                            const json = (await resp.json()) as { sugerencias?: FichaEstudianteCompleta[] };
                            return json.sugerencias ?? [];
                        }}
                        getItemKey={(est) => est.id}
                        onSelect={(est) => {
                            const criterio = est.numero_documento ?? est.codigo_siagie ?? est.nombre_completo;
                            setBuscar(criterio);
                            filtrar(undefined, estado, criterio);
                        }}
                        renderItem={(est) => (
                            <>
                                <div className="min-w-0">
                                    <p className="text-ink font-medium">{est.nombre_completo}</p>
                                    <p className="text-mute text-[12px]">
                                        {est.matricula_anio_actual
                                            ? `${est.matricula_anio_actual.grado} ${est.matricula_anio_actual.letra}`
                                            : 'Sin matrícula en año actual'}
                                        {est.apoderado ? ` · ${est.apoderado.nombre_completo}` : ''}
                                    </p>
                                </div>
                                <div className="flex shrink-0 items-center gap-2">
                                    {est.numero_documento && <SigiCodeBadge>{est.numero_documento}</SigiCodeBadge>}
                                    <SigiCodeBadge>#{est.id}</SigiCodeBadge>
                                </div>
                            </>
                        )}
                    />
                </div>
                <div className="w-full sm:w-56">
                    <SigiSelect
                        label="Situación general"
                        value={estado}
                        onChange={(e) => {
                            const v = e.target.value;
                            setEstado(v);
                            filtrar(undefined, v);
                        }}
                        options={[
                            { value: 'todos', label: 'Todos los estudiantes' },
                            { value: 'activo', label: 'Activos' },
                            { value: 'trasladado', label: 'Trasladados' },
                            { value: 'retirado', label: 'Retirados' },
                            { value: 'salidas', label: 'Trasladados y retirados' },
                        ]}
                    />
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <SigiButton type="submit" variant="secondary" icon={Search}>
                        Buscar
                    </SigiButton>
                    {hayFiltrosActivos && (
                        <SigiButton type="button" variant="ghost" icon={RotateCcw} onClick={limpiarFiltros}>
                            Limpiar filtros
                        </SigiButton>
                    )}
                </div>
            </form>

            <SigiTable>
                <SigiThead>
                    <tr>
                        <SigiTh>ID</SigiTh>
                        <SigiTh>Apellidos y nombres</SigiTh>
                        <SigiTh>Documento / SIAGIE</SigiTh>
                        <SigiTh>Apoderado / Teléfono</SigiTh>
                        <SigiTh>Matrícula año seleccionado</SigiTh>
                        <SigiTh>Estado</SigiTh>
                        <SigiTh className="text-right">Acciones</SigiTh>
                    </tr>
                </SigiThead>
                <tbody>
                    {estudiantes.data.length === 0 ? (
                        <SigiEmptyRow colSpan={7}>No hay fichas de estudiantes con los filtros indicados.</SigiEmptyRow>
                    ) : (
                        estudiantes.data.map((e) => (
                            <tr key={e.id} className="hover:bg-tint">
                                <SigiTd>
                                    <SigiCodeBadge>#{e.id}</SigiCodeBadge>
                                </SigiTd>
                                <SigiTd>
                                    <p className="text-ink font-medium">{e.nombre_completo}</p>
                                    {e.direccion && <p className="text-mute text-[12px]">{e.direccion}</p>}
                                </SigiTd>
                                <SigiTd>
                                    <div className="flex flex-col items-start gap-1">
                                        {e.numero_documento ? (
                                            <SigiCodeBadge>
                                                {(e.tipo_documento ?? '').toUpperCase()} {e.numero_documento}
                                            </SigiCodeBadge>
                                        ) : (
                                            <span className="text-mute text-[12px]">Sin documento</span>
                                        )}
                                        {e.codigo_siagie && <SigiCodeBadge>SIAGIE {e.codigo_siagie}</SigiCodeBadge>}
                                    </div>
                                </SigiTd>
                                <SigiTd>
                                    {e.apoderado ? (
                                        <div>
                                            <p className="text-ink">{e.apoderado.nombre_completo}</p>
                                            {e.apoderado.telefono && <p className="text-mute font-mono text-[12px]">{e.apoderado.telefono}</p>}
                                        </div>
                                    ) : (
                                        <span className="text-mute">—</span>
                                    )}
                                </SigiTd>
                                <SigiTd>
                                    {e.matricula_anio_actual ? (
                                        <span className="text-ink font-medium">
                                            {e.matricula_anio_actual.grado} {e.matricula_anio_actual.letra}
                                        </span>
                                    ) : (
                                        <span className="text-mute text-[12px]">Sin matrícula en el año</span>
                                    )}
                                </SigiTd>
                                <SigiTd>
                                    <SigiStatusText tone={e.estado === 'activo' ? 'normal' : 'pendiente'} className="capitalize">
                                        {e.estado}
                                    </SigiStatusText>
                                </SigiTd>
                                <SigiTd className="text-right">
                                    <div className="inline-flex flex-wrap justify-end gap-1">
                                        {puedeImprimirFicha && (
                                            <a href={route('oficina.estudiantes.ficha.pdf', e.id)}>
                                                <SigiButton type="button" variant="ghost" icon={Printer} title="Descargar Ficha de Padrón en PDF">
                                                    Ficha PDF
                                                </SigiButton>
                                            </a>
                                        )}
                                        <Link href={route('oficina.estudiantes.edit', e.id)}>
                                            <SigiButton variant="ghost" icon={FileText}>
                                                Ver / Editar
                                            </SigiButton>
                                        </Link>
                                    </div>
                                </SigiTd>
                            </tr>
                        ))
                    )}
                </tbody>
            </SigiTable>

            <SigiPagination
                currentPage={estudiantes.current_page}
                lastPage={estudiantes.last_page}
                from={estudiantes.from}
                to={estudiantes.to}
                total={estudiantes.total}
                links={estudiantes.links}
            />
        </SigiLayout>
    );
}
