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
    SigiStatusText,
    SigiTable,
    SigiTd,
    SigiTh,
    SigiThead,
} from '@/components/sigi';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { DestinatarioWhatsapp, ModalRecordatorioWhatsapp } from '@/modules/GestionTalleres/components/ModalRecordatorioWhatsapp';
import { ConteoPorSeccion, sumarConteos, useFiltroGradoSeccion } from '@/modules/GestionTalleres/hooks/use-filtro-grado-seccion';
import { AnioResumen, DeudorTallerFila, GradoOpcion, SeccionOpcion, TallerResumen } from '@/modules/GestionTalleres/types/talleres';
import { Link, router } from '@inertiajs/react';
import { Download, Eye, FileSpreadsheet, FileText, MessageSquareShare, Search } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

interface DeudoresIndexProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    talleresVisibles: TallerResumen[];
    grados: GradoOpcion[];
    secciones: SeccionOpcion[];
    filtros: {
        buscar: string;
        taller_id: string;
        grado_id: string;
        seccion_id: string;
    };
    totales: {
        deudores: number;
        sin_registro?: number;
        pago_parcial?: number;
        conceptos_adeudados: number;
        monto_pendiente: number;
    };
    deudores: DeudorTallerFila[];
    alumnosPorTallerSeccion: Record<string, ConteoPorSeccion>;
}

export default function Index({
    moduloActual,
    anioSeleccionado,
    talleresVisibles,
    grados,
    secciones,
    filtros,
    totales,
    deudores,
    alumnosPorTallerSeccion,
}: DeudoresIndexProps) {
    const { can, puedeEditarAnio } = useSigiPermisos();
    const puedeExportar = can('talleres.deudores.exportar');
    const puedeFicha = can('talleres.ficha_deudas');
    const puedeWhatsapp = puedeEditarAnio(false) && can('talleres.whatsapp');

    const [buscar, setBuscar] = useState(filtros.buscar);
    const [tallerId, setTallerId] = useState(filtros.taller_id);
    const [gradoId, setGradoId] = useState(filtros.grado_id);
    const [seccionId, setSeccionId] = useState(filtros.seccion_id);
    const [destinatarioWa, setDestinatarioWa] = useState<DestinatarioWhatsapp | null>(null);

    // Grados y secciones con alumnos en el taller elegido (o en todos los talleres que ve el usuario).
    const conteo = useMemo(
        () => sumarConteos(alumnosPorTallerSeccion, tallerId ? [tallerId] : talleresVisibles.map((t) => String(t.id))),
        [alumnosPorTallerSeccion, tallerId, talleresVisibles],
    );
    const { opcionesGrado, opcionesSeccion } = useFiltroGradoSeccion(grados, secciones, conteo, gradoId, seccionId);

    const aplicarFiltros = (e?: FormEvent, overrides?: Partial<typeof filtros>) => {
        e?.preventDefault();
        router.get(
            route('talleres.deudores.index'),
            {
                buscar: overrides?.buscar ?? buscar,
                taller_id: overrides?.taller_id ?? tallerId,
                grado_id: overrides?.grado_id ?? gradoId,
                seccion_id: overrides?.seccion_id ?? seccionId,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const queryExportacion = useMemo(() => {
        const params = new URLSearchParams();
        params.set('anio_escolar_id', String(anioSeleccionado.id));
        if (tallerId) params.set('taller_id', tallerId);
        if (gradoId) params.set('grado_id', gradoId);
        if (seccionId) params.set('seccion_id', seccionId);
        if (buscar.trim()) params.set('buscar', buscar.trim());
        return params.toString();
    }, [anioSeleccionado.id, tallerId, gradoId, seccionId, buscar]);

    const sinRegistroCount = totales.sin_registro ?? deudores.filter((d) => d.estado_cuenta !== 'pago_parcial').length;
    const pagoParcialCount = totales.pago_parcial ?? deudores.filter((d) => d.estado_cuenta === 'pago_parcial').length;

    return (
        <SigiLayout title="Deudores" moduloActual={moduloActual} esModuloAnual>
            <SigiPageHeader
                backHref={route('talleres.index')}
                backLabel="Inicio de Talleres"
                title="Deudores"
                actions={
                    puedeExportar ? (
                        <>
                            <a href={`${route('talleres.deudores.exportar.excel')}?${queryExportacion}`}>
                                <SigiButton variant="secondary" icon={FileSpreadsheet}>
                                    Excel
                                </SigiButton>
                            </a>
                            <a href={`${route('talleres.deudores.exportar.pdf')}?${queryExportacion}`}>
                                <SigiButton variant="primary" icon={Download}>
                                    PDF
                                </SigiButton>
                            </a>
                        </>
                    ) : undefined
                }
            />

            <SigiMetricRow
                items={[
                    {
                        label: 'Pendientes de pago',
                        value: totales.deudores,
                        tone: totales.deudores > 0 ? 'pendiente' : 'ok',
                    },
                    {
                        label: 'Sin registro',
                        value: sinRegistroCount,
                        tone: sinRegistroCount > 0 ? 'default' : 'ok',
                    },
                    {
                        label: 'Pago parcial',
                        value: pagoParcialCount,
                        tone: pagoParcialCount > 0 ? 'pendiente' : 'ok',
                    },
                ]}
            />

            <form
                onSubmit={aplicarFiltros}
                className="border-line bg-surface grid grid-cols-1 gap-4 rounded-xl border p-4 shadow-2xs sm:grid-cols-2 lg:grid-cols-6"
            >
                <div className="lg:col-span-2">
                    <SigiLiveSearch<DeudorTallerFila>
                        label="Buscar estudiante"
                        value={buscar}
                        onChange={setBuscar}
                        onClear={() => aplicarFiltros(undefined, { buscar: '' })}
                        placeholder="Apellidos, nombres, DNI o SIAGIE..."
                        items={deudores}
                        filterItem={(d, q) => {
                            const m = q.toLowerCase();
                            return (
                                d.nombre_completo.toLowerCase().includes(m) ||
                                (d.numero_documento ?? '').toLowerCase().includes(m) ||
                                (d.codigo_siagie ?? '').includes(m) ||
                                d.taller_nombre.toLowerCase().includes(m) ||
                                `${d.grado} ${d.seccion}`.toLowerCase().includes(m)
                            );
                        }}
                        getItemKey={(d) => d.inscripcion_id}
                        onSelect={(d) => {
                            const criterio = d.numero_documento ?? d.nombre_completo;
                            setBuscar(criterio);
                            aplicarFiltros(undefined, { buscar: criterio });
                        }}
                        renderItem={(d) => (
                            <>
                                <div className="min-w-0">
                                    <p className="text-ink font-medium">{d.nombre_completo}</p>
                                    <p className="text-mute text-[12px]">
                                        {d.grado} {d.seccion} · {d.taller_codigo} ({d.taller_nombre})
                                    </p>
                                </div>
                                <SigiStatusText tone={d.estado_cuenta === 'pago_parcial' ? 'pendiente' : 'neutral'}>
                                    {d.estado_cuenta === 'pago_parcial' ? 'Pago parcial' : 'Sin registro'}
                                </SigiStatusText>
                            </>
                        )}
                    />
                </div>
                <SigiSelect
                    label="Taller Técnico"
                    value={tallerId}
                    onChange={(e) => {
                        const nuevo = e.target.value;
                        setTallerId(nuevo);
                        // Al cambiar de taller, el grado/sección elegidos pueden no existir en el nuevo.
                        setGradoId('');
                        setSeccionId('');
                        aplicarFiltros(undefined, { taller_id: nuevo, grado_id: '', seccion_id: '' });
                    }}
                    options={[
                        { value: '', label: 'Todos los talleres' },
                        ...talleresVisibles.map((t) => ({
                            value: String(t.id),
                            label: `${t.codigo} · ${t.nombre}`,
                        })),
                    ]}
                />
                <SigiSelect
                    label="Grado"
                    value={gradoId}
                    onChange={(e) => {
                        const nuevo = e.target.value;
                        setGradoId(nuevo);
                        setSeccionId('');
                        aplicarFiltros(undefined, { grado_id: nuevo, seccion_id: '' });
                    }}
                    options={opcionesGrado}
                />
                <SigiSelect
                    label="Sección"
                    value={seccionId}
                    onChange={(e) => {
                        const nueva = e.target.value;
                        setSeccionId(nueva);
                        aplicarFiltros(undefined, { seccion_id: nueva });
                    }}
                    options={opcionesSeccion}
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
                        <SigiTh>Taller</SigiTh>
                        <SigiTh>Grado / Sec.</SigiTh>
                        <SigiTh>Estudiante</SigiTh>
                        <SigiTh>Conceptos</SigiTh>
                        <SigiTh>Estado</SigiTh>
                        <SigiTh>Apoderado</SigiTh>
                        <SigiTh className="text-right">Acciones</SigiTh>
                    </tr>
                </SigiThead>
                <tbody>
                    {deudores.length === 0 ? (
                        <SigiEmptyRow colSpan={7}>No existen estudiantes pendientes de pago para los criterios seleccionados.</SigiEmptyRow>
                    ) : (
                        deudores.map((d) => {
                            const esParcial = d.estado_cuenta === 'pago_parcial';
                            return (
                                <tr key={d.inscripcion_id} className="hover:bg-tint/50">
                                    <SigiTd>
                                        <SigiCodeBadge>{d.taller_codigo}</SigiCodeBadge>
                                        <p className="text-ink mt-1 text-[13px]">{d.taller_nombre}</p>
                                    </SigiTd>
                                    <SigiTd className="text-ink font-medium">
                                        {d.grado} {d.seccion}
                                    </SigiTd>
                                    <SigiTd>
                                        <p className="text-ink font-medium">{d.nombre_completo}</p>
                                        <div className="mt-1 flex flex-wrap gap-1">
                                            {d.numero_documento && (
                                                <SigiCodeBadge>
                                                    {(d.tipo_documento ?? '').toUpperCase()} {d.numero_documento}
                                                </SigiCodeBadge>
                                            )}
                                            {d.codigo_siagie && <SigiCodeBadge>SIAGIE {d.codigo_siagie}</SigiCodeBadge>}
                                        </div>
                                    </SigiTd>
                                    <SigiTd className="text-ink text-[13px]">
                                        {d.conceptos_adeudados.length > 0 ? (
                                            <div className="space-y-1">
                                                {d.conceptos_adeudados.map((ca) => (
                                                    <div key={ca.pago_id} className="flex flex-wrap items-center gap-1.5">
                                                        <span className="text-ink font-medium">{ca.nombre}</span>
                                                        {ca.estado === 'parcial' ? (
                                                            <span className="text-mute font-mono text-[12px]">
                                                                (Abonó: S/ {ca.monto_pagado.toFixed(2)} · Saldo: S/ {ca.saldo_pendiente.toFixed(2)})
                                                            </span>
                                                        ) : (
                                                            <span className="text-mute font-mono text-[12px]">(S/ {ca.monto.toFixed(2)})</span>
                                                        )}
                                                    </div>
                                                ))}
                                            </div>
                                        ) : (
                                            d.conceptos_resumen
                                        )}
                                    </SigiTd>
                                    <SigiTd>
                                        <SigiStatusText tone={esParcial ? 'pendiente' : 'neutral'}>
                                            {esParcial ? 'Pago parcial' : 'Sin registro'}
                                        </SigiStatusText>
                                    </SigiTd>
                                    <SigiTd>
                                        {d.apoderado_nombre ? (
                                            <div>
                                                <p className="text-ink text-[13px]">{d.apoderado_nombre}</p>
                                                {d.apoderado_telefono && <p className="text-mute font-mono text-[12px]">{d.apoderado_telefono}</p>}
                                            </div>
                                        ) : (
                                            <span className="text-mute">—</span>
                                        )}
                                    </SigiTd>
                                    <SigiTd className="text-right">
                                        <div className="inline-flex flex-wrap justify-end gap-1">
                                            {puedeFicha && (
                                                <>
                                                    <Link href={route('talleres.estudiantes.historial', d.estudiante_id)}>
                                                        <SigiButton variant="ghost" icon={Eye}>
                                                            Historial
                                                        </SigiButton>
                                                    </Link>
                                                    <a href={route('talleres.estudiantes.ficha-deudas', d.estudiante_id)}>
                                                        <SigiButton variant="ghost" icon={FileText}>
                                                            PDF
                                                        </SigiButton>
                                                    </a>
                                                </>
                                            )}
                                            {puedeWhatsapp && (
                                                <SigiButton
                                                    variant="secondary"
                                                    icon={MessageSquareShare}
                                                    onClick={() =>
                                                        setDestinatarioWa({
                                                            estudiante_id: d.estudiante_id,
                                                            nombre_completo: d.nombre_completo,
                                                            grado: d.grado,
                                                            seccion: d.seccion,
                                                            taller_nombre: d.taller_nombre,
                                                            conceptos_resumen: d.conceptos_resumen,
                                                            monto_pendiente: d.monto_pendiente,
                                                            apoderado_nombre: d.apoderado_nombre,
                                                            apoderado_telefono: d.apoderado_telefono,
                                                            comunicaciones_count: d.comunicaciones_count,
                                                        })
                                                    }
                                                >
                                                    WhatsApp ({d.comunicaciones_count})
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

            <ModalRecordatorioWhatsapp
                anioEscolarId={anioSeleccionado.id}
                anioNumero={anioSeleccionado.anio}
                destinatario={destinatarioWa}
                onClose={() => setDestinatarioWa(null)}
            />
        </SigiLayout>
    );
}
