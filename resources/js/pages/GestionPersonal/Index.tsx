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
import { ModalCargaHorariaPersonal } from '@/modules/GestionPersonal/components/ModalCargaHorariaPersonal';
import { ModalInactivarPersonal } from '@/modules/GestionPersonal/components/ModalInactivarPersonal';
import { PaginatedPersonal, PersonalFiltros, PersonalItem, PersonalMetricas } from '@/modules/GestionPersonal/types/personal';
import { Link, router } from '@inertiajs/react';
import { Clock, Edit3, FileSpreadsheet, Plus, RotateCcw, Search, UserMinus } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface IndexPersonalProps {
    moduloActual: ModuloClave;
    filtros: PersonalFiltros;
    metricas: PersonalMetricas;
    personal: PaginatedPersonal;
}

const etiquetasCondicion: Record<string, string> = {
    nombrado: 'Nombrado',
    contratado: 'Contratado',
};

export default function Index({ moduloActual, filtros, metricas, personal }: IndexPersonalProps) {
    const { can } = useSigiPermisos();
    const puedeGestionar = can('personal.gestionar');
    const puedeImportar = can('personal.importar');

    const [buscar, setBuscar] = useState(filtros.buscar ?? '');
    const [estado, setEstado] = useState(filtros.estado ?? 'todos');
    const [condicion, setCondicion] = useState(filtros.condicion ?? 'todas');

    const [personaAInactivar, setPersonaAInactivar] = useState<PersonalItem | null>(null);
    const [personaCargaHoraria, setPersonaCargaHoraria] = useState<PersonalItem | null>(null);

    const aplicarFiltros = (nuevoBuscar: string, nuevoEstado: string, nuevaCondicion: string) => {
        router.get(
            route('personal.index'),
            {
                buscar: nuevoBuscar.trim() !== '' ? nuevoBuscar.trim() : undefined,
                estado: nuevoEstado !== 'todos' ? nuevoEstado : undefined,
                condicion: nuevaCondicion !== 'todas' ? nuevaCondicion : undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const manejarBusqueda = (e: FormEvent) => {
        e.preventDefault();
        aplicarFiltros(buscar, estado, condicion);
    };

    const limpiarFiltros = () => {
        setBuscar('');
        setEstado('todos');
        setCondicion('todas');
        router.get(route('personal.index'), {}, { preserveState: true, preserveScroll: true, replace: true });
    };

    const manejarReactivar = (persona: PersonalItem) => {
        router.post(route('personal.reactivar', persona.id), {}, { preserveScroll: true });
    };

    return (
        <SigiLayout title="Gestión de Personal" moduloActual={moduloActual} esModuloAnual={false}>
            <SigiPageHeader
                title="Gestión de Personal"
                actions={
                    <>
                        {puedeImportar && (
                            <Link href={route('personal.importar.index')}>
                                <SigiButton variant="secondary" icon={FileSpreadsheet}>
                                    Importar Excel
                                </SigiButton>
                            </Link>
                        )}
                        {puedeGestionar && (
                            <Link href={route('personal.create')}>
                                <SigiButton variant="primary" icon={Plus}>
                                    Registrar personal
                                </SigiButton>
                            </Link>
                        )}
                    </>
                }
            />

            <SigiMetricRow
                items={[
                    {
                        label: 'Personal activo',
                        value: metricas.total_activos,
                        detail: `${metricas.inactivos} en archivo inactivo`,
                    },
                    {
                        label: 'Nombrados activos',
                        value: metricas.nombrados_activos,
                        detail: 'Plaza orgánica vigente',
                    },
                    {
                        label: 'Contratados activos',
                        value: metricas.contratados_activos,
                        detail: 'Contrato vigente',
                    },
                    {
                        label: 'DNI pendiente',
                        value: metricas.sin_dni_activos,
                        detail: 'Activos por regularizar documento',
                        tone: metricas.sin_dni_activos > 0 ? 'pendiente' : 'default',
                    },
                ]}
            />

            {/* Barra de filtros y busqueda con sugerencias rapidas en vivo */}
            <form
                onSubmit={manejarBusqueda}
                className="border-line bg-surface grid grid-cols-1 items-end gap-4 rounded-[4px] border p-5 sm:grid-cols-2 lg:grid-cols-[1fr_190px_200px_auto]"
            >
                <SigiLiveSearch<PersonalItem>
                    label="Buscar en el padrón"
                    placeholder="Apellidos, nombres, DNI, cargo o especialidad..."
                    value={buscar}
                    onChange={setBuscar}
                    onClear={() => aplicarFiltros('', estado, condicion)}
                    fetchSuggestions={async (q, signal) => {
                        const params = new URLSearchParams({ q, estado, condicion });
                        const resp = await sigiFetch(`${route('personal.sugerencias')}?${params.toString()}`, {
                            signal,
                        });
                        if (!resp.ok) return [];
                        const json = (await resp.json()) as { sugerencias?: PersonalItem[] };
                        return json.sugerencias ?? [];
                    }}
                    getItemKey={(p) => p.id}
                    onSelect={(p) => {
                        const criterio = p.dni ?? p.nombre_completo;
                        setBuscar(criterio);
                        aplicarFiltros(criterio, estado, condicion);
                    }}
                    renderItem={(p) => (
                        <>
                            <div className="min-w-0">
                                <p className="text-ink font-medium">{p.nombre_completo}</p>
                                <p className="text-mute text-[12px]">
                                    {[p.cargo, p.especialidad].filter(Boolean).join(' · ') || 'Personal institucional'}
                                </p>
                            </div>
                            <div className="flex shrink-0 items-center gap-2">
                                {p.dni && <SigiCodeBadge>{p.dni}</SigiCodeBadge>}
                                <SigiStatusText tone={p.activo ? 'normal' : 'deuda'}>{p.activo ? 'Activo' : 'Inactivo'}</SigiStatusText>
                            </div>
                        </>
                    )}
                />

                <SigiSelect
                    label="Estado"
                    value={estado}
                    onChange={(e) => {
                        const valor = e.target.value;
                        setEstado(valor);
                        aplicarFiltros(buscar, valor, condicion);
                    }}
                    options={[
                        { value: 'todos', label: 'Todos los estados' },
                        { value: 'activos', label: 'Solo activos' },
                        { value: 'inactivos', label: 'Solo inactivos' },
                    ]}
                />

                <SigiSelect
                    label="Condición laboral"
                    value={condicion}
                    onChange={(e) => {
                        const valor = e.target.value;
                        setCondicion(valor);
                        aplicarFiltros(buscar, estado, valor);
                    }}
                    options={[
                        { value: 'todas', label: 'Todas las condiciones' },
                        { value: 'nombrado', label: 'Nombrado' },
                        { value: 'contratado', label: 'Contratado' },
                    ]}
                />

                <div className="flex items-center gap-2">
                    <SigiButton type="submit" variant="secondary" icon={Search}>
                        Filtrar
                    </SigiButton>
                    {(buscar !== '' || estado !== 'todos' || condicion !== 'todas') && (
                        <SigiButton type="button" variant="ghost" onClick={limpiarFiltros}>
                            Limpiar
                        </SigiButton>
                    )}
                </div>
            </form>

            {/* Tabla principal del directorio */}
            <section className="space-y-4">
                <SigiTable>
                    <SigiThead>
                        <tr>
                            <SigiTh>Trabajador</SigiTh>
                            <SigiTh>DNI</SigiTh>
                            <SigiTh>Cargo y especialidad</SigiTh>
                            <SigiTh>Condición</SigiTh>
                            <SigiTh>Áreas / Cursos y horas</SigiTh>
                            <SigiTh>Estado</SigiTh>
                            {puedeGestionar && <SigiTh className="text-right">Acciones</SigiTh>}
                        </tr>
                    </SigiThead>
                    <tbody>
                        {personal.data.length === 0 ? (
                            <SigiEmptyRow colSpan={puedeGestionar ? 7 : 6}>
                                No se encontraron fichas de personal con los criterios seleccionados.
                            </SigiEmptyRow>
                        ) : (
                            personal.data.map((fila) => (
                                <tr key={fila.id} className="hover:bg-tint">
                                    <SigiTd>
                                        <p className="text-ink font-medium">{fila.nombre_completo}</p>
                                        <div className="text-mute mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[12px]">
                                            {fila.celular && <span>Cel. {fila.celular}</span>}
                                            {fila.fecha_ingreso && <span>Ingreso: {fila.fecha_ingreso}</span>}
                                            {fila.aulas_a_cargo && <span>Aulas: {fila.aulas_a_cargo}</span>}
                                        </div>
                                    </SigiTd>

                                    <SigiTd>
                                        {fila.dni ? (
                                            <SigiCodeBadge>{fila.dni}</SigiCodeBadge>
                                        ) : (
                                            <SigiStatusText tone="pendiente">Sin DNI</SigiStatusText>
                                        )}
                                    </SigiTd>

                                    <SigiTd>
                                        <p className="text-ink">{fila.cargo ?? '—'}</p>
                                        {fila.especialidad && <p className="text-mute mt-0.5 text-[12px]">{fila.especialidad}</p>}
                                    </SigiTd>

                                    <SigiTd>
                                        {fila.condicion_laboral ? (
                                            <span className="text-ink">{etiquetasCondicion[fila.condicion_laboral] ?? fila.condicion_laboral}</span>
                                        ) : (
                                            <span className="text-mute">—</span>
                                        )}
                                    </SigiTd>

                                    <SigiTd>
                                        <div className="space-y-1">
                                            <p className="text-ink font-mono text-[13px] font-medium">{fila.total_horas} h</p>
                                            {fila.areas_cursos.length > 0 ? (
                                                <p className="text-mute max-w-xs text-[12px] leading-snug">
                                                    {fila.areas_cursos.map((a) => `${a.nombre} (${a.horas}h)`).join(' · ')}
                                                </p>
                                            ) : (
                                                <p className="text-mute text-[12px]">Sin áreas asignadas</p>
                                            )}
                                        </div>
                                    </SigiTd>

                                    <SigiTd>
                                        {fila.activo ? (
                                            <SigiStatusText tone="normal">Activo</SigiStatusText>
                                        ) : (
                                            <div>
                                                <SigiStatusText tone="deuda">Inactivo</SigiStatusText>
                                                {fila.fecha_cese && <p className="text-mute mt-0.5 text-[12px]">Cese: {fila.fecha_cese}</p>}
                                            </div>
                                        )}
                                    </SigiTd>

                                    {puedeGestionar && (
                                        <SigiTd className="text-right">
                                            <div className="inline-flex flex-wrap items-center justify-end gap-1">
                                                <SigiButton
                                                    variant="ghost"
                                                    icon={Clock}
                                                    onClick={() => setPersonaCargaHoraria(fila)}
                                                    title="Gestionar áreas y carga horaria"
                                                >
                                                    Horas
                                                </SigiButton>

                                                <Link href={route('personal.edit', fila.id)}>
                                                    <SigiButton variant="ghost" icon={Edit3}>
                                                        Editar
                                                    </SigiButton>
                                                </Link>

                                                {fila.activo ? (
                                                    <SigiButton variant="ghost" icon={UserMinus} onClick={() => setPersonaAInactivar(fila)}>
                                                        Inactivar
                                                    </SigiButton>
                                                ) : (
                                                    <SigiButton variant="ghost" icon={RotateCcw} onClick={() => manejarReactivar(fila)}>
                                                        Reactivar
                                                    </SigiButton>
                                                )}
                                            </div>
                                        </SigiTd>
                                    )}
                                </tr>
                            ))
                        )}
                    </tbody>
                </SigiTable>

                <SigiPagination
                    currentPage={personal.current_page}
                    lastPage={personal.last_page}
                    from={personal.from}
                    to={personal.to}
                    total={personal.total}
                    links={personal.links}
                />
            </section>

            <ModalInactivarPersonal personal={personaAInactivar} onClose={() => setPersonaAInactivar(null)} />
            <ModalCargaHorariaPersonal personal={personaCargaHoraria} onClose={() => setPersonaCargaHoraria(null)} />
        </SigiLayout>
    );
}
