import {
    ModuloClave,
    SigiButton,
    SigiCodeBadge,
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
import { ModalEditarMatricula } from '@/modules/OficinaMatricula/components/ModalEditarMatricula';
import { ModalEstadoMatricula, ModoAccionMatricula } from '@/modules/OficinaMatricula/components/ModalEstadoMatricula';
import { AnioResumen, GradoOpcion, MatriculaFila, PaginadoSigi, SeccionOpcion } from '@/modules/OficinaMatricula/types/oficina';
import { Link, router } from '@inertiajs/react';
import { Download, Edit3, FileSpreadsheet, FileText, Plus, RotateCcw, Search, Upload, UserMinus } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

interface MatriculasIndexProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    grados: GradoOpcion[];
    secciones: SeccionOpcion[];
    filtros: {
        buscar: string;
        grado_id: string;
        seccion_id: string;
        estado: string;
        tipo: string;
    };
    metricas: {
        matriculados: number;
        ratificaciones: number;
        nuevos_traslados: number;
        trasladados_retirados: number;
    };
    matriculas: PaginadoSigi<MatriculaFila>;
}

const etiquetaTipo: Record<string, string> = {
    nuevo: 'Nuevo ingresante',
    ratificacion: 'Continuador',
    traslado: 'Traslado externo',
};

const ESTADO_POR_DEFECTO = 'matriculado';
const TIPO_POR_DEFECTO = 'todos';

export default function Index({ moduloActual, anioSeleccionado, grados, secciones, filtros, metricas, matriculas }: MatriculasIndexProps) {
    const { can, puedeEditarAnio } = useSigiPermisos();
    const editable = puedeEditarAnio();

    const [buscar, setBuscar] = useState(filtros.buscar);
    const [gradoId, setGradoId] = useState(filtros.grado_id);
    const [seccionId, setSeccionId] = useState(filtros.seccion_id);
    const [estado, setEstado] = useState(filtros.estado || ESTADO_POR_DEFECTO);
    const [tipo, setTipo] = useState(filtros.tipo || TIPO_POR_DEFECTO);

    const [matriculaEditar, setMatriculaEditar] = useState<MatriculaFila | null>(null);
    const [matriculaEstado, setMatriculaEstado] = useState<{ fila: MatriculaFila; modo: ModoAccionMatricula } | null>(null);

    const seccionesFiltradas = useMemo(() => {
        if (!gradoId) return secciones;
        return secciones.filter((s) => String(s.grado_id) === gradoId);
    }, [secciones, gradoId]);

    const hayFiltrosActivos =
        buscar.trim() !== '' || gradoId !== '' || seccionId !== '' || estado !== ESTADO_POR_DEFECTO || tipo !== TIPO_POR_DEFECTO;

    const aplicarFiltros = (e?: FormEvent, overrides?: Partial<typeof filtros>) => {
        e?.preventDefault();
        router.get(
            route('oficina.matriculas.index'),
            {
                buscar: overrides?.buscar ?? buscar,
                grado_id: overrides?.grado_id ?? gradoId,
                seccion_id: overrides?.seccion_id ?? seccionId,
                estado: overrides?.estado ?? estado,
                tipo: overrides?.tipo ?? tipo,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const limpiarFiltros = () => {
        setBuscar('');
        setGradoId('');
        setSeccionId('');
        setEstado(ESTADO_POR_DEFECTO);
        setTipo(TIPO_POR_DEFECTO);
        router.get(
            route('oficina.matriculas.index'),
            {
                buscar: '',
                grado_id: '',
                seccion_id: '',
                estado: ESTADO_POR_DEFECTO,
                tipo: TIPO_POR_DEFECTO,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const parametrosExportacion = useMemo(() => {
        const params = new URLSearchParams();
        params.set('anio_escolar_id', String(anioSeleccionado.id));
        if (gradoId) params.set('grado_id', gradoId);
        if (seccionId) params.set('seccion_id', seccionId);
        params.set('estado', estado);
        params.set('tipo', tipo);
        return params.toString();
    }, [anioSeleccionado.id, gradoId, seccionId, estado, tipo]);

    const hoy = new Date().toISOString().slice(0, 10);

    return (
        <SigiLayout title="Matrículas" moduloActual={moduloActual} esModuloAnual>
            <SigiPageHeader
                backHref={route('oficina.index')}
                backLabel="Oficina y Matrícula"
                title="Matrículas"
                actions={
                    <>
                        {editable && can('matricula.crear') && (
                            <>
                                <Link href={route('oficina.matriculas.create')}>
                                    <SigiButton variant="primary" icon={Plus}>
                                        Nueva matrícula
                                    </SigiButton>
                                </Link>
                            </>
                        )}
                        {editable && can('matricula.importar') && (
                            <Link href={route('oficina.nominas.importar.index')}>
                                <SigiButton variant="secondary" icon={Upload}>
                                    Importar SIAGIE
                                </SigiButton>
                            </Link>
                        )}
                    </>
                }
            />

            <SigiMetricRow
                items={[
                    {
                        label: 'Matriculados vigentes',
                        value: metricas.matriculados,
                        detail: `Año escolar ${anioSeleccionado.anio}`,
                    },
                    {
                        label: 'Continuadores',
                        value: metricas.ratificaciones,
                        detail: 'Continuidad de grados previos',
                    },
                    {
                        label: 'Nuevos y traslados',
                        value: metricas.nuevos_traslados,
                        detail: 'Ingresantes del periodo',
                    },
                    {
                        label: 'Trasladados / Retirados',
                        value: metricas.trasladados_retirados,
                        detail: 'Salidas registradas con respaldo',
                        tone: metricas.trasladados_retirados > 0 ? 'pendiente' : 'default',
                    },
                ]}
            />

            {/* Barra unica de filtros y emision de nominas */}
            <form onSubmit={aplicarFiltros} className="border-line bg-surface space-y-4 rounded-[4px] border p-5">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-12">
                    <div className="sm:col-span-2 lg:col-span-3">
                        <SigiLiveSearch<MatriculaFila>
                            label="Buscar estudiante"
                            value={buscar}
                            onChange={setBuscar}
                            onClear={() => aplicarFiltros(undefined, { buscar: '' })}
                            placeholder="Documento, SIAGIE o apellidos..."
                            fetchSuggestions={async (q, signal) => {
                                const params = new URLSearchParams({
                                    q,
                                    grado_id: gradoId,
                                    seccion_id: seccionId,
                                    estado: estado === 'matriculado' ? 'vigentes' : estado,
                                    tipo,
                                });
                                const resp = await sigiFetch(`${route('oficina.matriculas.sugerencias')}?${params.toString()}`, { signal });
                                if (!resp.ok) return [];
                                const json = (await resp.json()) as { sugerencias?: MatriculaFila[] };
                                return json.sugerencias ?? [];
                            }}
                            getItemKey={(m) => m.id}
                            onSelect={(m) => {
                                const criterio = m.estudiante.numero_documento ?? m.estudiante.codigo_siagie ?? m.estudiante.nombre_completo;
                                const estadoEfectivo = m.estado !== estado && estado === 'matriculado' ? 'vigentes' : estado;
                                setBuscar(criterio);
                                if (estadoEfectivo !== estado) {
                                    setEstado(estadoEfectivo);
                                }
                                aplicarFiltros(undefined, { buscar: criterio, estado: estadoEfectivo });
                            }}
                            renderItem={(m) => (
                                <>
                                    <div className="min-w-0">
                                        <p className="text-ink font-medium">{m.estudiante.nombre_completo}</p>
                                        <p className="text-mute text-[12px]">
                                            {m.grado} {m.letra}
                                            {m.apoderado ? ` · Apoderado: ${m.apoderado.nombre_completo}` : ''}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-2">
                                        {m.estado !== 'matriculado' && <SigiCodeBadge>{m.estado.toUpperCase()}</SigiCodeBadge>}
                                        {m.estudiante.numero_documento && <SigiCodeBadge>{m.estudiante.numero_documento}</SigiCodeBadge>}
                                        <SigiCodeBadge>
                                            {m.grado} {m.letra}
                                        </SigiCodeBadge>
                                    </div>
                                </>
                            )}
                        />
                    </div>

                    <div className="lg:col-span-2">
                        <SigiSelect
                            label="Grado"
                            value={gradoId}
                            onChange={(e) => {
                                const nuevoGrado = e.target.value;
                                setGradoId(nuevoGrado);
                                setSeccionId('');
                                aplicarFiltros(undefined, { grado_id: nuevoGrado, seccion_id: '' });
                            }}
                            options={[{ value: '', label: 'Todos los grados' }, ...grados.map((g) => ({ value: String(g.id), label: g.nombre }))]}
                        />
                    </div>

                    <div className="lg:col-span-2">
                        <SigiSelect
                            label="Sección"
                            value={seccionId}
                            onChange={(e) => {
                                const nuevaSec = e.target.value;
                                setSeccionId(nuevaSec);
                                aplicarFiltros(undefined, { seccion_id: nuevaSec });
                            }}
                            options={[
                                { value: '', label: 'Todas las secciones' },
                                ...seccionesFiltradas.map((s) => ({
                                    value: String(s.id),
                                    label: `${s.grado} ${s.letra}`,
                                })),
                            ]}
                        />
                    </div>

                    <div className="lg:col-span-3">
                        <SigiSelect
                            label="Situación en el año"
                            value={estado}
                            onChange={(e) => {
                                const nuevoEst = e.target.value;
                                setEstado(nuevoEst);
                                aplicarFiltros(undefined, { estado: nuevoEst });
                            }}
                            options={[
                                { value: 'matriculado', label: 'Matriculados activos (en aula)' },
                                { value: 'trasladado', label: 'Trasladados' },
                                { value: 'retirado', label: 'Retirados' },
                                { value: 'salidas', label: 'Trasladados y retirados' },
                                { value: 'vigentes', label: 'Todos menos los anulados' },
                                { value: 'anulada', label: 'Anuladas' },
                            ]}
                        />
                    </div>

                    <div className="lg:col-span-2">
                        <SigiSelect
                            label="Condición de ingreso"
                            value={tipo}
                            onChange={(e) => {
                                const nuevoTipo = e.target.value;
                                setTipo(nuevoTipo);
                                aplicarFiltros(undefined, { tipo: nuevoTipo });
                            }}
                            options={[
                                { value: 'todos', label: 'Todos los ingresos' },
                                { value: 'nuevo', label: 'Nuevo ingresante' },
                                { value: 'ratificacion', label: 'Continuador' },
                                { value: 'traslado', label: 'Traslado externo' },
                            ]}
                        />
                    </div>
                </div>

                <div className="border-line flex flex-wrap items-center justify-between gap-3 border-t pt-3.5">
                    <div className="flex flex-wrap items-center gap-2">
                        <SigiButton type="submit" variant="secondary" icon={Search}>
                            Filtrar
                        </SigiButton>
                        {hayFiltrosActivos && (
                            <SigiButton type="button" variant="ghost" icon={RotateCcw} onClick={limpiarFiltros}>
                                Limpiar filtros
                            </SigiButton>
                        )}
                    </div>

                    {can('matricula.exportar') && (
                        <div className="flex flex-wrap items-center gap-2">
                            <a href={`${route('oficina.nominas.exportar.excel')}?${parametrosExportacion}`}>
                                <SigiButton type="button" variant="secondary" icon={FileSpreadsheet}>
                                    Nómina Excel
                                </SigiButton>
                            </a>
                            <a href={`${route('oficina.nominas.exportar.pdf')}?${parametrosExportacion}`}>
                                <SigiButton type="button" variant="secondary" icon={Download}>
                                    Nómina PDF
                                </SigiButton>
                            </a>
                        </div>
                    )}
                </div>
            </form>

            <SigiTable>
                <SigiThead>
                    <tr>
                        <SigiTh>Grado / Sec.</SigiTh>
                        <SigiTh>Estudiante</SigiTh>
                        <SigiTh>Identificación / SIAGIE</SigiTh>
                        <SigiTh>Apoderado</SigiTh>
                        <SigiTh>Condición / Situación</SigiTh>
                        <SigiTh className="text-right">Acciones</SigiTh>
                    </tr>
                </SigiThead>
                <tbody>
                    {matriculas.data.length === 0 ? (
                        <SigiEmptyRow colSpan={6}>No se encontraron matrículas registradas con los criterios seleccionados.</SigiEmptyRow>
                    ) : (
                        matriculas.data.map((m) => {
                            const tonoEstado =
                                m.estado === 'anulada' ? 'deuda' : m.estado === 'trasladado' || m.estado === 'retirado' ? 'pendiente' : 'normal';

                            return (
                                <tr key={m.id} className="hover:bg-tint">
                                    <SigiTd>
                                        <span className="text-ink font-medium">
                                            {m.grado} {m.letra}
                                        </span>
                                        {m.fecha_matricula && <p className="text-mute text-[12px]">{m.fecha_matricula}</p>}
                                    </SigiTd>
                                    <SigiTd>
                                        <p className="text-ink font-medium">{m.estudiante.nombre_completo}</p>
                                        {m.estudiante.direccion && <p className="text-mute text-[12px]">{m.estudiante.direccion}</p>}
                                    </SigiTd>
                                    <SigiTd>
                                        <div className="flex flex-col items-start gap-1">
                                            {m.estudiante.numero_documento ? (
                                                <SigiCodeBadge>
                                                    {(m.estudiante.tipo_documento ?? '').toUpperCase()} {m.estudiante.numero_documento}
                                                </SigiCodeBadge>
                                            ) : (
                                                <span className="text-mute text-[12px]">Doc. pendiente</span>
                                            )}
                                            {m.estudiante.codigo_siagie && <SigiCodeBadge>SIAGIE {m.estudiante.codigo_siagie}</SigiCodeBadge>}
                                        </div>
                                    </SigiTd>
                                    <SigiTd>
                                        {m.apoderado ? (
                                            <div>
                                                <p className="text-ink">{m.apoderado.nombre_completo}</p>
                                                {m.apoderado.telefono && <p className="text-mute font-mono text-[12px]">{m.apoderado.telefono}</p>}
                                            </div>
                                        ) : (
                                            <span className="text-mute">—</span>
                                        )}
                                    </SigiTd>
                                    <SigiTd>
                                        <p className="text-ink text-[13px]">{etiquetaTipo[m.tipo] ?? m.tipo}</p>
                                        <SigiStatusText tone={tonoEstado} className="capitalize">
                                            {m.estado === 'anulada' ? 'Anulada (historial)' : m.estado}
                                        </SigiStatusText>
                                    </SigiTd>
                                    <SigiTd className="text-right">
                                        <div className="inline-flex flex-wrap justify-end gap-1">
                                            <Link href={route('oficina.estudiantes.edit', m.estudiante.id)}>
                                                <SigiButton variant="ghost" icon={FileText} title="Ver ficha única">
                                                    Ficha
                                                </SigiButton>
                                            </Link>

                                            {editable && m.estado === 'matriculado' && can('matricula.editar') && (
                                                <SigiButton
                                                    variant="ghost"
                                                    icon={Edit3}
                                                    title="Corregir sección, condición o fecha de matrícula"
                                                    onClick={() => setMatriculaEditar(m)}
                                                >
                                                    Editar
                                                </SigiButton>
                                            )}

                                            {editable && m.estado !== 'anulada' && can('matricula.trasladar_retirar') && (
                                                <SigiButton
                                                    variant="ghost"
                                                    icon={UserMinus}
                                                    title="Cuando el alumno sí se matriculó y luego se trasladó a otro colegio o dejó de asistir"
                                                    onClick={() => setMatriculaEstado({ fila: m, modo: 'salida' })}
                                                >
                                                    Trasladado / Retirado
                                                </SigiButton>
                                            )}
                                        </div>
                                    </SigiTd>
                                </tr>
                            );
                        })
                    )}
                </tbody>
            </SigiTable>

            <SigiPagination
                currentPage={matriculas.current_page}
                lastPage={matriculas.last_page}
                from={matriculas.from}
                to={matriculas.to}
                total={matriculas.total}
                links={matriculas.links}
            />

            <ModalEditarMatricula matricula={matriculaEditar} secciones={secciones} onClose={() => setMatriculaEditar(null)} />

            <ModalEstadoMatricula
                matricula={matriculaEstado?.fila ?? null}
                modo={matriculaEstado?.modo ?? null}
                fechaHoy={hoy}
                onClose={() => setMatriculaEstado(null)}
            />
        </SigiLayout>
    );
}
