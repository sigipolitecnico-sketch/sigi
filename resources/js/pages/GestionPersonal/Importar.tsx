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
    SigiStatusText,
    SigiTable,
    SigiTd,
    SigiTh,
    SigiThead,
} from '@/components/sigi';
import { PrevisualizacionImportacionPersonal } from '@/modules/GestionPersonal/types/personal';
import { useForm } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Download, FileSpreadsheet, Upload } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';

interface ImportarPersonalProps {
    moduloActual: ModuloClave;
    previsualizacion: PrevisualizacionImportacionPersonal | null;
}

export default function Importar({ moduloActual, previsualizacion }: ImportarPersonalProps) {
    const [confirmacionAbierta, setConfirmacionAbierta] = useState(false);

    const formSubida = useForm<{ archivo: File | null }>({
        archivo: null,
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
        formSubida.post(route('personal.importar.previsualizar'), {
            forceFormData: true,
        });
    };

    const ejecutarConfirmar = () => {
        formConfirmacion.post(route('personal.importar.confirmar'), {
            onSuccess: () => setConfirmacionAbierta(false),
        });
    };

    const puedeConfirmar =
        previsualizacion !== null && previsualizacion.validas > 0 && (previsualizacion.con_errores === 0 || formConfirmacion.data.omitir_errores);

    return (
        <SigiLayout title="Importar Excel" moduloActual={moduloActual} esModuloAnual={false}>
            <SigiPageHeader
                backHref={route('personal.index')}
                backLabel="Gestión de Personal"
                title="Importar Personal desde Excel"
                actions={
                    <a href={route('personal.importar.plantilla')}>
                        <SigiButton variant="secondary" icon={Download}>
                            Plantilla .xlsx
                        </SigiButton>
                    </a>
                }
            />

            {/* Paso 1: Seleccion de archivo */}
            <form onSubmit={manejarPrevisualizar} className="border-line bg-surface space-y-4 rounded-xl border p-5">
                <div className="border-line flex flex-col gap-1 border-b pb-3">
                    <h2 className="text-ink text-[16px] font-semibold tracking-tight">Archivo Excel (.xlsx, .xls o .csv)</h2>
                    <p className="text-mute text-[13px]">
                        Columnas reconocidas:{' '}
                        <span className="text-ink font-mono text-[12px]">
                            dni, apellido_paterno, apellido_materno, nombres, cargo, especialidad, condicion_laboral, celular, aulas_a_cargo,
                            fecha_ingreso, areas_cursos
                        </span>
                        . Para carga horaria use el formato <span className="text-ink font-mono text-[12px]">Matemática:12; Tutoría:2</span>.
                    </p>
                </div>

                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex-1">
                        <input
                            type="file"
                            accept=".xlsx,.xls,.csv"
                            aria-label="Archivo Excel de personal"
                            onChange={(e) => formSubida.setData('archivo', e.target.files?.[0] ?? null)}
                            className="border-line bg-surface text-ink file:border-line file:bg-tint file:text-ink w-full rounded-[4px] border px-3 py-2 text-[14px] file:mr-3 file:rounded-[3px] file:border file:px-3 file:py-1 file:text-[13px] file:font-medium"
                        />
                        {formSubida.errors.archivo && <p className="text-debt mt-1.5 text-[12px]">{formSubida.errors.archivo}</p>}
                    </div>

                    <SigiButton type="submit" variant="primary" icon={Upload} loading={formSubida.processing} disabled={!formSubida.data.archivo}>
                        Analizar y previsualizar
                    </SigiButton>
                </div>
            </form>

            {/* Paso 2: Vista previa y validacion */}
            {previsualizacion && (
                <section className="space-y-6">
                    <SigiMetricRow
                        items={[
                            {
                                label: 'Filas leídas',
                                value: previsualizacion.total_filas,
                                detail: previsualizacion.nombre_archivo,
                            },
                            {
                                label: 'Nuevos registros',
                                value: previsualizacion.nuevos,
                                detail: 'Altas válidas detectadas',
                            },
                            {
                                label: 'Actualizaciones por DNI',
                                value: previsualizacion.actualizaciones,
                                detail: 'Coincidencias existentes en BD',
                            },
                            {
                                label: 'Filas con errores',
                                value: previsualizacion.con_errores,
                                detail: previsualizacion.con_errores === 0 ? 'Sin observaciones' : 'Revise el detalle antes de confirmar',
                                tone: previsualizacion.con_errores > 0 ? 'deuda' : 'default',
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
                            title={`Se detectaron ${previsualizacion.con_errores} fila(s) con observaciones`}
                        >
                            Puede corregir su hoja Excel y volver a analizarla, o marcar la casilla inferior para procesar únicamente las{' '}
                            {previsualizacion.validas} fila(s) válidas omitiendo las observadas.
                        </SigiAlert>
                    ) : (
                        previsualizacion.validas > 0 && (
                            <SigiAlert tone="info" icon={CheckCircle2} title="Archivo validado sin errores">
                                Todas las filas cumplen las reglas de integridad del padrón de Personal y están listas para confirmarse.
                            </SigiAlert>
                        )
                    )}

                    <SigiTable>
                        <SigiThead>
                            <tr>
                                <SigiTh>Fila</SigiTh>
                                <SigiTh>Operación</SigiTh>
                                <SigiTh>DNI</SigiTh>
                                <SigiTh>Apellidos y nombres</SigiTh>
                                <SigiTh>Cargo / Condición</SigiTh>
                                <SigiTh>Horas</SigiTh>
                                <SigiTh>Validación</SigiTh>
                            </tr>
                        </SigiThead>
                        <tbody>
                            {previsualizacion.filas.length === 0 ? (
                                <SigiEmptyRow colSpan={7}>El archivo no contiene filas con datos.</SigiEmptyRow>
                            ) : (
                                previsualizacion.filas.map((item) => {
                                    const nombre = `${item.datos.apellido_paterno}${
                                        item.datos.apellido_materno ? ` ${item.datos.apellido_materno}` : ''
                                    }, ${item.datos.nombres}`.trim();

                                    return (
                                        <tr key={item.fila} className="hover:bg-tint">
                                            <SigiTd>
                                                <SigiCodeBadge>{item.fila}</SigiCodeBadge>
                                            </SigiTd>
                                            <SigiTd>
                                                <SigiStatusText tone={item.accion === 'actualizar' ? 'pendiente' : 'normal'}>
                                                    {item.accion === 'actualizar' ? 'Actualizar' : 'Crear'}
                                                </SigiStatusText>
                                            </SigiTd>
                                            <SigiTd>
                                                {item.datos.dni ? (
                                                    <SigiCodeBadge>{item.datos.dni}</SigiCodeBadge>
                                                ) : (
                                                    <span className="text-mute">—</span>
                                                )}
                                            </SigiTd>
                                            <SigiTd>
                                                <p className="text-ink font-medium">{nombre || '—'}</p>
                                                {item.datos.especialidad && <p className="text-mute text-[12px]">{item.datos.especialidad}</p>}
                                            </SigiTd>
                                            <SigiTd>
                                                <p className="text-ink">{item.datos.cargo ?? '—'}</p>
                                                {item.datos.condicion_laboral && (
                                                    <p className="text-mute text-[12px] capitalize">{item.datos.condicion_laboral}</p>
                                                )}
                                            </SigiTd>
                                            <SigiTd>
                                                {item.incluye_areas_cursos ? (
                                                    <span className="text-ink font-mono text-[13px]">{item.horas_calculadas ?? 0} h</span>
                                                ) : (
                                                    <span className="text-mute text-[12px]">Sin cambio</span>
                                                )}
                                            </SigiTd>
                                            <SigiTd>
                                                {item.valido ? (
                                                    <SigiStatusText tone="normal">Válida</SigiStatusText>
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
                                        Importar únicamente las {previsualizacion.validas} fila(s) válidas y omitir las {previsualizacion.con_errores}{' '}
                                        observada(s)
                                    </span>
                                </label>
                            ) : (
                                <p className="text-mute text-[13px]">
                                    Se aplicarán {previsualizacion.nuevos} alta(s) y {previsualizacion.actualizaciones} actualización(es).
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
                title="Confirmar importación de personal"
                confirmLabel="Sí, aplicar importación"
                description={
                    previsualizacion ? (
                        <span>
                            Se registrarán <strong>{previsualizacion.nuevos}</strong> alta(s) y <strong>{previsualizacion.actualizaciones}</strong>{' '}
                            actualización(es) en el padrón de Personal.
                        </span>
                    ) : undefined
                }
            />
        </SigiLayout>
    );
}
