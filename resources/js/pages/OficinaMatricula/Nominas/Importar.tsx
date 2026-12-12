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
import { AnioResumen, PrevisualizacionImportacionNomina, SeccionOpcion } from '@/modules/OficinaMatricula/types/oficina';
import { useForm } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Download, FileSpreadsheet, Upload } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';

interface ImportarNominaProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    secciones: SeccionOpcion[];
    previsualizacion: PrevisualizacionImportacionNomina | null;
}

const etiquetaAccion: Record<string, string> = {
    crear_y_matricular: 'Crear ficha y matricular',
    matricular_existente: 'Matricular ficha existente',
    actualizar_ficha: 'Actualizar ficha (ya matriculado)',
    actualizar_y_mover_seccion: 'Actualizar ficha y cambiar de sección',
};

export default function Importar({ moduloActual, anioSeleccionado, secciones, previsualizacion }: ImportarNominaProps) {
    const { puedeEditarAnio } = useSigiPermisos();
    const editable = puedeEditarAnio();
    const [confirmacionAbierta, setConfirmacionAbierta] = useState(false);

    const formSubida = useForm<{
        archivo: File | null;
        anio_escolar_id: number;
        seccion_defecto_id: string;
    }>({
        archivo: null,
        anio_escolar_id: anioSeleccionado.id,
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
        formSubida.post(route('oficina.nominas.importar.previsualizar'), {
            forceFormData: true,
        });
    };

    const ejecutarConfirmar = () => {
        formConfirmacion.post(route('oficina.nominas.importar.confirmar'), {
            onSuccess: () => setConfirmacionAbierta(false),
        });
    };

    const puedeConfirmar =
        editable &&
        previsualizacion !== null &&
        previsualizacion.validas > 0 &&
        (previsualizacion.con_errores === 0 || formConfirmacion.data.omitir_errores);

    return (
        <SigiLayout title="Importar SIAGIE" moduloActual={moduloActual} esModuloAnual>
            <SigiPageHeader
                backHref={route('oficina.index')}
                backLabel="Oficina y Matrícula"
                title="Importar SIAGIE"
                actions={
                    <a href={route('oficina.nominas.plantilla')}>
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
                            Archivo Excel SIAGIE o plantilla SIGI (.xlsx, .xls, .csv) *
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
                        label="Sección por defecto (opcional)"
                        value={formSubida.data.seccion_defecto_id}
                        onChange={(e) => formSubida.setData('seccion_defecto_id', e.target.value)}
                        options={[
                            { value: '', label: 'Autodetectar grado y sección del Excel' },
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
                        Previsualizar nómina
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
                                label: 'Nuevas matrículas',
                                value: previsualizacion.nuevas_matriculas,
                                tone: 'ok',
                            },
                            {
                                label: 'Actualización de fichas',
                                value: previsualizacion.actualizaciones_ficha,
                                detail:
                                    previsualizacion.reubicaciones_seccion > 0
                                        ? `Incluye ${previsualizacion.reubicaciones_seccion} cambio(s) de sección`
                                        : undefined,
                                tone: previsualizacion.reubicaciones_seccion > 0 ? 'pendiente' : 'default',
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
                        <SigiAlert tone="pendiente" icon={AlertCircle} title={`${previsualizacion.con_errores} fila(s) con errores de validación`}>
                            Corrija el archivo o confirme procesar únicamente las {previsualizacion.validas} fila(s) válidas.
                        </SigiAlert>
                    ) : (
                        previsualizacion.validas > 0 && (
                            <SigiAlert tone="info" icon={CheckCircle2} title="Nómina validada sin observaciones">
                                Lista para registrar y matricular estudiantes en Oficina del año {anioSeleccionado.anio}.
                            </SigiAlert>
                        )
                    )}

                    <SigiTable>
                        <SigiThead>
                            <tr>
                                <SigiTh>Fila</SigiTh>
                                <SigiTh>Operación</SigiTh>
                                <SigiTh>Sección</SigiTh>
                                <SigiTh>Estudiante</SigiTh>
                                <SigiTh>Documento / SIAGIE</SigiTh>
                                <SigiTh>Validación</SigiTh>
                            </tr>
                        </SigiThead>
                        <tbody>
                            {previsualizacion.filas.length === 0 ? (
                                <SigiEmptyRow colSpan={6}>El archivo no contiene filas con datos.</SigiEmptyRow>
                            ) : (
                                previsualizacion.filas.map((item) => {
                                    const nombre = `${item.datos.apellido_paterno}${
                                        item.datos.apellido_materno ? ` ${item.datos.apellido_materno}` : ''
                                    }, ${item.datos.nombres}`.trim();
                                    const estadoMat = item.datos.estado_matricula ?? 'matriculado';

                                    return (
                                        <tr key={item.fila} className="hover:bg-tint/50">
                                            <SigiTd>
                                                <SigiCodeBadge>{item.fila}</SigiCodeBadge>
                                            </SigiTd>
                                            <SigiTd>
                                                <SigiStatusText
                                                    tone={
                                                        estadoMat !== 'matriculado' ||
                                                        item.accion === 'actualizar_ficha' ||
                                                        item.accion === 'actualizar_y_mover_seccion'
                                                            ? 'pendiente'
                                                            : 'ok'
                                                    }
                                                >
                                                    {item.operacion_etiqueta ?? etiquetaAccion[item.accion] ?? item.accion}
                                                </SigiStatusText>
                                            </SigiTd>
                                            <SigiTd className="text-ink font-medium">
                                                {item.accion === 'actualizar_y_mover_seccion' && item.seccion_anterior_etiqueta ? (
                                                    <span>
                                                        <span className="text-mute font-normal line-through">{item.seccion_anterior_etiqueta}</span> →{' '}
                                                        <span>{item.grado_etiqueta}</span>
                                                    </span>
                                                ) : (
                                                    item.grado_etiqueta
                                                )}
                                            </SigiTd>
                                            <SigiTd>
                                                <p className="text-ink font-medium">{nombre || '—'}</p>
                                                <div className="mt-0.5 flex flex-wrap items-center gap-1.5">
                                                    <span className="text-mute text-[12px] capitalize">{item.datos.tipo}</span>
                                                    {estadoMat !== 'matriculado' && <SigiCodeBadge>{estadoMat.toUpperCase()}</SigiCodeBadge>}
                                                </div>
                                            </SigiTd>
                                            <SigiTd>
                                                <div className="flex flex-col items-start gap-1">
                                                    {item.datos.numero_documento ? (
                                                        <SigiCodeBadge>
                                                            {(item.datos.tipo_documento ?? '').toUpperCase()} {item.datos.numero_documento}
                                                        </SigiCodeBadge>
                                                    ) : (
                                                        <span className="text-mute text-[12px]">Sin documento</span>
                                                    )}
                                                    {item.datos.codigo_siagie && <SigiCodeBadge>SIAGIE {item.datos.codigo_siagie}</SigiCodeBadge>}
                                                </div>
                                            </SigiTd>
                                            <SigiTd>
                                                {item.valido ? (
                                                    <SigiStatusText tone="ok">Válida</SigiStatusText>
                                                ) : (
                                                    <ul className="text-debt space-y-0.5 text-[12px]">
                                                        {item.errores.map((err, i) => (
                                                            <li key={i}>{err}</li>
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
                                        Procesar únicamente las {previsualizacion.validas} fila(s) válidas omitiendo las{' '}
                                        {previsualizacion.con_errores} observada(s)
                                    </span>
                                </label>
                            ) : (
                                <p className="text-mute text-[13px]">
                                    Se confirmarán {previsualizacion.nuevas_matriculas} matrícula(s) y {previsualizacion.actualizaciones_ficha}{' '}
                                    actualización(es) en Oficina.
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
                onConfirm={ejecutarConfirmar}
                loading={formConfirmacion.processing}
                tone="info"
                title="Confirmar importación de matrículas en Oficina"
                confirmLabel="Sí, confirmar matrículas"
                description={
                    previsualizacion ? (
                        <span>
                            Se registrarán y actualizarán <strong>{previsualizacion.validas}</strong> matrícula(s) válidas en Oficina para el año{' '}
                            <strong>{anioSeleccionado.anio}</strong>.
                        </span>
                    ) : undefined
                }
            />
        </SigiLayout>
    );
}
