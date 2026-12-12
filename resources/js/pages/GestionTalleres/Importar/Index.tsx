import {
    ModuloClave,
    SigiAlert,
    SigiButton,
    SigiCodeBadge,
    SigiConfirmModal,
    SigiEmptyRow,
    SigiLayout,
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
import {
    AnioResumen,
    FilaPrevisualizacionImportacionTalleres,
    PrevisualizacionImportacionTalleres,
    SeccionOpcion,
    TallerResumen,
} from '@/modules/GestionTalleres/types/talleres';
import { useForm } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Download, FileSpreadsheet, Upload } from 'lucide-react';
import { FormEvent, useEffect, useMemo, useState } from 'react';

interface ImportarTalleresProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    talleresActivos: TallerResumen[];
    secciones: SeccionOpcion[];
    previsualizacion: PrevisualizacionImportacionTalleres | null;
}

export default function Index({ moduloActual, anioSeleccionado, secciones, previsualizacion }: ImportarTalleresProps) {
    const { puedeEditarAnio, can } = useSigiPermisos();
    const editable = puedeEditarAnio(false) && can('talleres.asignar_taller');

    const [confirmacionAbierta, setConfirmacionAbierta] = useState(false);

    const formSubida = useForm<{
        archivo: File | null;
        seccion_defecto_id: string;
    }>({
        archivo: null,
        seccion_defecto_id: '',
    });

    const formConfirmacion = useForm<{
        lote_id: string;
        omitir_errores: boolean;
    }>({
        lote_id: previsualizacion?.lote_id ?? '',
        omitir_errores: false,
    });

    useEffect(() => {
        formConfirmacion.setData({
            lote_id: previsualizacion?.lote_id ?? '',
            omitir_errores: false,
        });
    }, [previsualizacion?.lote_id]);

    const manejarPrevisualizar = (e: FormEvent) => {
        e.preventDefault();
        formSubida.post(route('talleres.importar.previsualizar'), {
            forceFormData: true,
        });
    };

    const ejecutarConfirmacion = () => {
        formConfirmacion.post(route('talleres.importar.confirmar'), {
            onSuccess: () => setConfirmacionAbierta(false),
        });
    };

    const grupos = useMemo(() => {
        if (!previsualizacion) {
            return {
                nuevos: [] as FilaPrevisualizacionImportacionTalleres[],
                actualizaciones: [] as FilaPrevisualizacionImportacionTalleres[],
                errores: [] as FilaPrevisualizacionImportacionTalleres[],
            };
        }
        return {
            nuevos: previsualizacion.filas.filter((f) => f.valido && f.grupo === 'nuevo'),
            actualizaciones: previsualizacion.filas.filter(
                (f) => f.valido && (f.grupo === 'cambio_taller' || f.grupo === 'salida' || f.grupo === 'sin_cambios'),
            ),
            errores: previsualizacion.filas.filter((f) => !f.valido),
        };
    }, [previsualizacion]);

    const puedeConfirmar =
        editable &&
        previsualizacion !== null &&
        previsualizacion.validas > 0 &&
        (previsualizacion.con_errores === 0 || formConfirmacion.data.omitir_errores);

    const renderTablaFilas = (filas: FilaPrevisualizacionImportacionTalleres[], vacioTexto: string) => (
        <SigiTable>
            <SigiThead>
                <tr>
                    <SigiTh className="w-16">Fila</SigiTh>
                    <SigiTh>Operación</SigiTh>
                    <SigiTh>Sección</SigiTh>
                    <SigiTh>Estudiante</SigiTh>
                    <SigiTh>Documento / SIAGIE</SigiTh>
                    <SigiTh>Taller</SigiTh>
                    <SigiTh>Validación</SigiTh>
                </tr>
            </SigiThead>
            <tbody>
                {filas.length === 0 ? (
                    <SigiEmptyRow colSpan={7}>{vacioTexto}</SigiEmptyRow>
                ) : (
                    filas.map((item) => {
                        const nombre = `${item.datos.apellido_paterno}${
                            item.datos.apellido_materno ? ` ${item.datos.apellido_materno}` : ''
                        }, ${item.datos.nombres}`.trim();

                        return (
                            <tr key={item.fila} className="hover:bg-tint/50">
                                <SigiTd>
                                    <SigiCodeBadge>{item.fila}</SigiCodeBadge>
                                </SigiTd>
                                <SigiTd>
                                    <SigiStatusText
                                        tone={
                                            !item.valido
                                                ? 'deuda'
                                                : item.grupo === 'salida' || item.grupo === 'cambio_taller'
                                                  ? 'pendiente'
                                                  : item.grupo === 'sin_cambios'
                                                    ? 'neutral'
                                                    : 'ok'
                                        }
                                    >
                                        {item.operacion_etiqueta}
                                    </SigiStatusText>
                                </SigiTd>
                                <SigiTd className="text-ink font-medium">{item.grado_etiqueta}</SigiTd>
                                <SigiTd>
                                    <p className="text-ink font-medium">{nombre || '—'}</p>
                                    {item.datos.estado_matricula !== 'matriculado' && (
                                        <div className="mt-0.5">
                                            <SigiCodeBadge>{item.datos.estado_matricula.toUpperCase()}</SigiCodeBadge>
                                        </div>
                                    )}
                                </SigiTd>
                                <SigiTd>
                                    <div className="flex flex-col items-start gap-1">
                                        {item.datos.numero_documento ? (
                                            <SigiCodeBadge>
                                                {(item.datos.tipo_documento ?? 'DOC').toUpperCase()} {item.datos.numero_documento}
                                            </SigiCodeBadge>
                                        ) : (
                                            <span className="text-mute text-[12px]">Sin documento</span>
                                        )}
                                        {item.datos.codigo_siagie && <SigiCodeBadge>SIAGIE {item.datos.codigo_siagie}</SigiCodeBadge>}
                                    </div>
                                </SigiTd>
                                <SigiTd>
                                    {item.taller_anterior_nombre && item.taller_anterior_nombre !== item.taller_destino_nombre ? (
                                        <span className="text-[13px]">
                                            <span className="text-mute line-through">{item.taller_anterior_nombre}</span> →{' '}
                                            <strong className="text-ink">{item.taller_destino_nombre}</strong>
                                        </span>
                                    ) : (
                                        <span className="text-ink text-[13px] font-medium">{item.taller_destino_nombre}</span>
                                    )}
                                    {item.datos.modulo_formativo && (
                                        <p className="text-mute mt-0.5 max-w-[240px] truncate text-[11px]" title={item.datos.modulo_formativo}>
                                            {item.datos.modulo_formativo}
                                        </p>
                                    )}
                                </SigiTd>
                                <SigiTd>
                                    {item.valido ? (
                                        <SigiStatusText tone="ok">Válida</SigiStatusText>
                                    ) : (
                                        <ul className="text-debt space-y-0.5 text-[12px]">
                                            {item.errores.map((err, idx) => (
                                                <li key={idx}>{err}</li>
                                            ))}
                                        </ul>
                                    )}
                                </SigiTd>
                            </tr>
                        );
                    })
                )}
            </tbody>
        </SigiTable>
    );

    return (
        <SigiLayout title="Importar Estudiantes" moduloActual={moduloActual} esModuloAnual>
            <SigiPageHeader
                backHref={route('talleres.index')}
                backLabel="Inicio de Talleres"
                title="Importar Estudiantes"
                actions={
                    <a href={route('talleres.importar.plantilla')}>
                        <SigiButton variant="secondary" icon={Download}>
                            Plantilla .xlsx
                        </SigiButton>
                    </a>
                }
            />

            <form onSubmit={manejarPrevisualizar} className="border-line bg-surface space-y-4 rounded-xl border p-5 shadow-2xs">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div className="sm:col-span-2">
                        <label className="text-ink mb-1.5 block text-[13px] font-medium">
                            Reporte SIAGIE de especialidad ocupacional o plantilla SIGI (.xlsx, .xls, .csv) *
                        </label>
                        <input
                            type="file"
                            accept=".xlsx,.xls,.csv"
                            disabled={!editable}
                            onChange={(e) => formSubida.setData('archivo', e.target.files?.[0] ?? null)}
                            className="border-line bg-surface text-ink file:border-line file:bg-tint file:text-ink w-full rounded-lg border px-3 py-2 text-[14px] file:mr-3 file:rounded-md file:border file:px-3 file:py-1 file:text-[13px] file:font-medium"
                        />
                        {formSubida.errors.archivo && <p className="text-debt mt-1.5 text-[12px]">{formSubida.errors.archivo}</p>}
                    </div>

                    <SigiSelect
                        label="Sección por defecto (si no figura en el archivo)"
                        value={formSubida.data.seccion_defecto_id}
                        onChange={(e) => formSubida.setData('seccion_defecto_id', e.target.value)}
                        options={[
                            { value: '', label: 'Autodetectar del reporte SIAGIE / Excel' },
                            ...secciones.map((s) => ({
                                value: String(s.id),
                                label: `${s.grado} · Sección ${s.letra}`,
                            })),
                        ]}
                        disabled={!editable}
                    />
                </div>

                <div className="flex justify-end">
                    <SigiButton
                        type="submit"
                        variant="primary"
                        icon={Upload}
                        loading={formSubida.processing}
                        disabled={!editable || !formSubida.data.archivo}
                    >
                        Previsualizar importación
                    </SigiButton>
                </div>
            </form>

            {previsualizacion && (
                <section className="space-y-6">
                    <SigiMetricRow
                        items={[
                            {
                                label: 'Filas analizadas',
                                value: previsualizacion.total_filas,
                                detail: previsualizacion.nombre_archivo,
                            },
                            {
                                label: 'Nuevas asignaciones',
                                value: previsualizacion.nuevas_asignaciones,
                                tone: 'ok',
                            },
                            {
                                label: 'Cambios y salidas',
                                value: previsualizacion.cambios_taller + previsualizacion.salidas_sincronizadas,
                                detail: `${previsualizacion.cambios_taller} cambio(s) · ${previsualizacion.salidas_sincronizadas} salida(s)`,
                                tone: previsualizacion.cambios_taller + previsualizacion.salidas_sincronizadas > 0 ? 'pendiente' : 'default',
                            },
                            {
                                label: 'Con observaciones',
                                value: previsualizacion.con_errores,
                                tone: previsualizacion.con_errores > 0 ? 'deuda' : 'ok',
                            },
                        ]}
                    />

                    {formConfirmacion.errors.lote_id && (
                        <SigiAlert tone="deuda" icon={AlertCircle}>
                            {formConfirmacion.errors.lote_id}
                        </SigiAlert>
                    )}

                    {previsualizacion.con_errores > 0 ? (
                        <SigiAlert
                            tone="pendiente"
                            icon={AlertCircle}
                            title={`${previsualizacion.con_errores} fila(s) presentan errores o conflictos`}
                        >
                            Corrija el archivo o confirme procesar únicamente las {previsualizacion.validas} fila(s) válidas.
                        </SigiAlert>
                    ) : (
                        previsualizacion.validas > 0 && (
                            <SigiAlert tone="info" icon={CheckCircle2} title="Archivo validado sin conflictos">
                                Listo para sincronizar matrículas, talleres y módulos formativos del año {anioSeleccionado.anio}.
                            </SigiAlert>
                        )
                    )}

                    {grupos.errores.length > 0 && (
                        <div className="space-y-2">
                            <h3 className="text-debt text-[15px] font-semibold">Con error o conflicto ({grupos.errores.length})</h3>
                            {renderTablaFilas(grupos.errores, 'Sin errores.')}
                        </div>
                    )}

                    {grupos.nuevos.length > 0 && (
                        <div className="space-y-2">
                            <h3 className="text-ink text-[15px] font-semibold">Nuevas asignaciones de taller ({grupos.nuevos.length})</h3>
                            {renderTablaFilas(grupos.nuevos, 'Sin nuevas asignaciones.')}
                        </div>
                    )}

                    {grupos.actualizaciones.length > 0 && (
                        <div className="space-y-2">
                            <h3 className="text-ink text-[15px] font-semibold">
                                Cambios de taller, salidas y existentes ({grupos.actualizaciones.length})
                            </h3>
                            {renderTablaFilas(grupos.actualizaciones, 'Sin actualizaciones.')}
                        </div>
                    )}

                    <div className="border-line bg-surface flex flex-col gap-4 rounded-xl border p-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            {previsualizacion.con_errores > 0 && previsualizacion.validas > 0 ? (
                                <label className="text-ink inline-flex cursor-pointer items-center gap-2.5 text-[14px]">
                                    <input
                                        type="checkbox"
                                        checked={formConfirmacion.data.omitir_errores}
                                        onChange={(e) => formConfirmacion.setData('omitir_errores', e.target.checked)}
                                        className="accent-wine h-4 w-4"
                                    />
                                    <span>
                                        Importar únicamente las {previsualizacion.validas} fila(s) válidas omitiendo las{' '}
                                        {previsualizacion.con_errores} con error
                                    </span>
                                </label>
                            ) : (
                                <p className="text-mute text-[13px]">
                                    Se aplicarán {previsualizacion.validas} registro(s) válidos en el año {anioSeleccionado.anio}.
                                </p>
                            )}
                        </div>

                        <SigiButton
                            type="button"
                            variant="primary"
                            icon={FileSpreadsheet}
                            disabled={!puedeConfirmar}
                            onClick={() => setConfirmacionAbierta(true)}
                        >
                            Confirmar importación ({previsualizacion.validas})
                        </SigiButton>
                    </div>
                </section>
            )}

            <SigiConfirmModal
                open={confirmacionAbierta}
                onClose={() => setConfirmacionAbierta(false)}
                onConfirm={ejecutarConfirmacion}
                loading={formConfirmacion.processing}
                tone="info"
                title="Confirmar importación masiva de estudiantes"
                confirmLabel="Sí, aplicar importación"
                description={
                    previsualizacion ? (
                        <span>
                            Se procesarán <strong>{previsualizacion.validas}</strong> fila(s) válidas en el año{' '}
                            <strong>{anioSeleccionado.anio}</strong> ({previsualizacion.nuevas_asignaciones} asignación(es),{' '}
                            {previsualizacion.cambios_taller} cambio(s) de taller y {previsualizacion.salidas_sincronizadas} salida(s)).
                        </span>
                    ) : undefined
                }
            />
        </SigiLayout>
    );
}
