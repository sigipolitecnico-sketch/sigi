import {
    ModuloClave,
    SigiButton,
    SigiCodeBadge,
    SigiEmptyRow,
    SigiInput,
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
import { ModalAnularDerivacion, ModalDerivacionDocumento } from '@/modules/OficinaMatricula/components/ModalDerivacionDocumento';
import { AnioResumen, DerivacionDocumentoFila, PaginadoSigi } from '@/modules/OficinaMatricula/types/oficina';
import { router } from '@inertiajs/react';
import { Ban, Download, Edit3, FileSpreadsheet, Plus, RotateCcw, Search } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

interface DerivacionesIndexProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    filtros: {
        buscar: string;
        estado: string;
        fecha_desde: string;
        fecha_hasta: string;
    };
    metricas: {
        total_vigentes: number;
        derivados: number;
        pendientes_derivar: number;
        anulados: number;
    };
    derivaciones: PaginadoSigi<DerivacionDocumentoFila>;
    fechaHoy: string;
}

const ESTADO_POR_DEFECTO = 'vigentes';

export default function Index({ moduloActual, anioSeleccionado, filtros, metricas, derivaciones, fechaHoy }: DerivacionesIndexProps) {
    const { can, puedeEditarAnio } = useSigiPermisos();
    const editable = puedeEditarAnio();

    const [buscar, setBuscar] = useState(filtros.buscar);
    const [estado, setEstado] = useState(filtros.estado || ESTADO_POR_DEFECTO);
    const [fechaDesde, setFechaDesde] = useState(filtros.fecha_desde ?? '');
    const [fechaHasta, setFechaHasta] = useState(filtros.fecha_hasta ?? '');

    const [modalAbierto, setModalAbierto] = useState(false);
    const [derivacionEditar, setDerivacionEditar] = useState<DerivacionDocumentoFila | null>(null);
    const [derivacionAnular, setDerivacionAnular] = useState<DerivacionDocumentoFila | null>(null);

    const hayFiltrosActivos = buscar.trim() !== '' || estado !== ESTADO_POR_DEFECTO || fechaDesde !== '' || fechaHasta !== '';

    const aplicarFiltros = (e?: FormEvent, overrides?: Partial<typeof filtros>) => {
        e?.preventDefault();
        router.get(
            route('oficina.derivaciones.index'),
            {
                buscar: overrides?.buscar ?? buscar,
                estado: overrides?.estado ?? estado,
                fecha_desde: overrides?.fecha_desde ?? fechaDesde,
                fecha_hasta: overrides?.fecha_hasta ?? fechaHasta,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const limpiarFiltros = () => {
        setBuscar('');
        setEstado(ESTADO_POR_DEFECTO);
        setFechaDesde('');
        setFechaHasta('');
        router.get(
            route('oficina.derivaciones.index'),
            {
                buscar: '',
                estado: ESTADO_POR_DEFECTO,
                fecha_desde: '',
                fecha_hasta: '',
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const parametrosExportacion = useMemo(() => {
        const params = new URLSearchParams();
        params.set('anio_escolar_id', String(anioSeleccionado.id));
        if (buscar.trim() !== '') params.set('buscar', buscar.trim());
        params.set('estado', estado);
        if (fechaDesde) params.set('fecha_desde', fechaDesde);
        if (fechaHasta) params.set('fecha_hasta', fechaHasta);
        return params.toString();
    }, [anioSeleccionado.id, buscar, estado, fechaDesde, fechaHasta]);

    return (
        <SigiLayout title="Derivación" moduloActual={moduloActual} esModuloAnual>
            <SigiPageHeader
                backHref={route('oficina.index')}
                backLabel="Oficina y Matrícula"
                title="Derivación de Documentos"
                actions={
                    editable && can('derivacion.registrar') ? (
                        <SigiButton
                            variant="primary"
                            icon={Plus}
                            onClick={() => {
                                setDerivacionEditar(null);
                                setModalAbierto(true);
                            }}
                        >
                            Registrar documento
                        </SigiButton>
                    ) : undefined
                }
            />

            <SigiMetricRow
                items={[
                    {
                        label: 'Registros vigentes',
                        value: metricas.total_vigentes,
                        detail: `Correlativo ${anioSeleccionado.anio}`,
                    },
                    {
                        label: 'Con destino derivado',
                        value: metricas.derivados,
                        detail: 'Trámite despachado',
                    },
                    {
                        label: 'Pendientes de derivar',
                        value: metricas.pendientes_derivar,
                        detail: 'En espera de oficina o fecha',
                        tone: metricas.pendientes_derivar > 0 ? 'pendiente' : 'default',
                    },
                    {
                        label: 'Anulados con motivo',
                        value: metricas.anulados,
                        detail: 'Conservados en auditoría',
                    },
                ]}
            />

            <form onSubmit={aplicarFiltros} className="border-line bg-surface space-y-4 rounded-[4px] border p-5">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-12">
                    <div className="sm:col-span-2 lg:col-span-5">
                        <SigiLiveSearch<DerivacionDocumentoFila>
                            label="Buscar por correlativo, documento, interesado, asunto o destino"
                            value={buscar}
                            onChange={setBuscar}
                            onClear={() => aplicarFiltros(undefined, { buscar: '' })}
                            placeholder="Ej. 12, FUT, Dirección, apellidos..."
                            fetchSuggestions={async (q, signal) => {
                                const params = new URLSearchParams({
                                    q,
                                    estado,
                                    fecha_desde: fechaDesde,
                                    fecha_hasta: fechaHasta,
                                });
                                const resp = await sigiFetch(`${route('oficina.derivaciones.sugerencias')}?${params.toString()}`, { signal });
                                if (!resp.ok) return [];
                                const json = (await resp.json()) as { sugerencias?: DerivacionDocumentoFila[] };
                                return json.sugerencias ?? [];
                            }}
                            getItemKey={(d) => d.id}
                            onSelect={(d) => {
                                const criterio = String(d.numero);
                                setBuscar(criterio);
                                aplicarFiltros(undefined, { buscar: criterio });
                            }}
                            renderItem={(d) => (
                                <>
                                    <div className="min-w-0">
                                        <p className="text-ink font-medium">
                                            {d.documento} — {d.interesado_nombre}
                                        </p>
                                        <p className="text-mute truncate text-[12px]">
                                            {d.asunto}
                                            {d.destino ? ` · Destino: ${d.destino}` : ''}
                                        </p>
                                    </div>
                                    <SigiCodeBadge>N.º {d.correlativo}</SigiCodeBadge>
                                </>
                            )}
                        />
                    </div>

                    <div className="sm:col-span-2 lg:col-span-3">
                        <SigiSelect
                            label="Estado"
                            value={estado}
                            onChange={(e) => {
                                const v = e.target.value;
                                setEstado(v);
                                aplicarFiltros(undefined, { estado: v });
                            }}
                            options={[
                                { value: 'vigentes', label: 'Todos los vigentes (sin anulados)' },
                                { value: 'derivados', label: 'Solo derivados / despachados' },
                                { value: 'pendientes_derivar', label: 'Pendientes de derivar' },
                                { value: 'anuladas', label: 'Solo anulados' },
                                { value: 'todas', label: 'Todo el libro anual' },
                            ]}
                        />
                    </div>

                    <div className="lg:col-span-2">
                        <SigiInput
                            type="date"
                            label="Desde"
                            value={fechaDesde}
                            onChange={(e) => {
                                const v = e.target.value;
                                setFechaDesde(v);
                                aplicarFiltros(undefined, { fecha_desde: v });
                            }}
                        />
                    </div>

                    <div className="lg:col-span-2">
                        <SigiInput
                            type="date"
                            label="Hasta"
                            value={fechaHasta}
                            onChange={(e) => {
                                const v = e.target.value;
                                setFechaHasta(v);
                                aplicarFiltros(undefined, { fecha_hasta: v });
                            }}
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

                    {can('derivacion.ver') && (
                        <div className="flex flex-wrap items-center gap-2">
                            <a href={`${route('oficina.derivaciones.exportar.excel')}?${parametrosExportacion}`}>
                                <SigiButton type="button" variant="secondary" icon={FileSpreadsheet}>
                                    Exportar Excel
                                </SigiButton>
                            </a>
                            <a href={`${route('oficina.derivaciones.exportar.pdf')}?${parametrosExportacion}`}>
                                <SigiButton type="button" variant="secondary" icon={Download}>
                                    Imprimir PDF / Cargo
                                </SigiButton>
                            </a>
                        </div>
                    )}
                </div>
            </form>

            <SigiTable>
                <SigiThead>
                    <tr>
                        <SigiTh>N.º</SigiTh>
                        <SigiTh>Ingreso / Documento</SigiTh>
                        <SigiTh>Interesado</SigiTh>
                        <SigiTh>Asunto</SigiTh>
                        <SigiTh>Destino / Derivación</SigiTh>
                        <SigiTh className="text-right">Acciones</SigiTh>
                    </tr>
                </SigiThead>
                <tbody>
                    {derivaciones.data.length === 0 ? (
                        <SigiEmptyRow colSpan={6}>No hay derivaciones de documentos registradas para este filtro.</SigiEmptyRow>
                    ) : (
                        derivaciones.data.map((d) => (
                            <tr key={d.id} className="hover:bg-tint">
                                <SigiTd>
                                    <SigiCodeBadge>{d.correlativo}</SigiCodeBadge>
                                </SigiTd>
                                <SigiTd>
                                    <p className="text-ink font-medium">{d.documento}</p>
                                    <p className="text-mute text-[12px]">
                                        {d.tipo_documento} · {d.fecha_ingreso}
                                    </p>
                                </SigiTd>
                                <SigiTd>
                                    <p className="text-ink font-medium">{d.interesado_nombre}</p>
                                    <p className="text-mute text-[12px]">{d.interesado_detalle}</p>
                                </SigiTd>
                                <SigiTd>
                                    <p className="text-ink max-w-xs">{d.asunto}</p>
                                    {d.observacion && <p className="text-mute mt-0.5 text-[12px]">Obs.: {d.observacion}</p>}
                                    {d.anulada && d.motivo_anulacion && <p className="text-debt mt-0.5 text-[12px]">Anulado: {d.motivo_anulacion}</p>}
                                </SigiTd>
                                <SigiTd>
                                    {d.anulada ? (
                                        <SigiStatusText tone="deuda">Anulado</SigiStatusText>
                                    ) : d.destino && d.fecha_derivacion ? (
                                        <div>
                                            <p className="text-ink font-medium">{d.destino}</p>
                                            <p className="text-mute text-[12px]">{d.fecha_derivacion}</p>
                                        </div>
                                    ) : d.destino ? (
                                        <div>
                                            <p className="text-ink font-medium">{d.destino}</p>
                                            <SigiStatusText tone="pendiente" className="text-[12px]">
                                                Sin fecha de derivación
                                            </SigiStatusText>
                                        </div>
                                    ) : (
                                        <SigiStatusText tone="pendiente">Pendiente de derivar</SigiStatusText>
                                    )}
                                </SigiTd>
                                <SigiTd className="text-right">
                                    {editable && !d.anulada && can('derivacion.editar') && (
                                        <div className="inline-flex justify-end gap-1">
                                            <SigiButton
                                                variant="ghost"
                                                icon={Edit3}
                                                onClick={() => {
                                                    setDerivacionEditar(d);
                                                    setModalAbierto(true);
                                                }}
                                            >
                                                Editar
                                            </SigiButton>
                                            <SigiButton variant="ghost" icon={Ban} onClick={() => setDerivacionAnular(d)}>
                                                Anular
                                            </SigiButton>
                                        </div>
                                    )}
                                </SigiTd>
                            </tr>
                        ))
                    )}
                </tbody>
            </SigiTable>

            <SigiPagination
                currentPage={derivaciones.current_page}
                lastPage={derivaciones.last_page}
                from={derivaciones.from}
                to={derivaciones.to}
                total={derivaciones.total}
                links={derivaciones.links}
            />

            <ModalDerivacionDocumento
                abierto={modalAbierto}
                anioEscolarId={anioSeleccionado.id}
                fechaHoy={fechaHoy}
                derivacionEditar={derivacionEditar}
                onClose={() => {
                    setModalAbierto(false);
                    setDerivacionEditar(null);
                }}
            />

            <ModalAnularDerivacion derivacion={derivacionAnular} onClose={() => setDerivacionAnular(null)} />
        </SigiLayout>
    );
}
