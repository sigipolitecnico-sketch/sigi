import {
    ModuloClave,
    SigiAlert,
    SigiButton,
    SigiCodeBadge,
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
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { AnioResumen, RegularizacionAnioAnteriorResumen, TallerResumen } from '@/modules/GestionTalleres/types/talleres';
import { Link } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, FileStack, UserPlus } from 'lucide-react';

interface ListadoTalleresProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    talleres: TallerResumen[];
    metricas: {
        talleres_visibles: number;
        estudiantes_inscritos: number;
        pendientes_asignacion: number;
        trasladados_retirados?: number;
        con_pago?: number;
        pago_completo?: number;
        pago_parcial?: number;
        sin_registro?: number;
        estudiantes_con_deuda: number;
        monto_recaudado: number;
        recaudado_anios_anteriores?: number;
        regularizaciones_anteriores?: RegularizacionAnioAnteriorResumen[];
    };
}

export default function ListadoIndex({ moduloActual, anioSeleccionado, talleres, metricas }: ListadoTalleresProps) {
    const { can, puedeEditarAnio } = useSigiPermisos();
    const puedeRegistrarPagos =
        (puedeEditarAnio(false) && can('talleres.pagos.registrar')) || (puedeEditarAnio(true) && can('talleres.pagos.regularizar_cerrado'));

    const conPago = metricas.con_pago ?? 0;
    const pagoCompleto = metricas.pago_completo ?? 0;
    const pagoParcial = metricas.pago_parcial ?? 0;
    const sinRegistro = metricas.sin_registro ?? metricas.estudiantes_con_deuda;
    const recaudadoAnteriores = metricas.recaudado_anios_anteriores ?? 0;
    const regularizaciones = metricas.regularizaciones_anteriores ?? [];

    return (
        <SigiLayout title="Talleres y Pagos" moduloActual={moduloActual} esModuloAnual>
            <SigiPageHeader
                backHref={route('talleres.index')}
                backLabel="Inicio de Talleres"
                title="Talleres y Pagos"
                actions={
                    <>
                        {puedeEditarAnio(false) && can('talleres.asignar_taller') && (
                            <Link href={route('talleres.asignacion.index')}>
                                <SigiButton variant="secondary" icon={UserPlus}>
                                    Asignación Inicial ({metricas.pendientes_asignacion})
                                </SigiButton>
                            </Link>
                        )}
                        {can('talleres.deudores.ver') && (
                            <Link href={route('talleres.deudores.index')}>
                                <SigiButton variant="primary" icon={AlertTriangle}>
                                    Deudores
                                </SigiButton>
                            </Link>
                        )}
                    </>
                }
            />

            {puedeEditarAnio(false) && can('talleres.asignar_taller') && metricas.pendientes_asignacion > 0 && (
                <SigiAlert tone="pendiente" icon={UserPlus} title={`${metricas.pendientes_asignacion} alumno(s) pendientes de asignación inicial`}>
                    <Link href={route('talleres.asignacion.index')}>
                        <SigiButton variant="primary" icon={UserPlus}>
                            Asignar talleres
                        </SigiButton>
                    </Link>
                </SigiAlert>
            )}

            <SigiMetricRow
                items={[
                    {
                        label: 'Total recaudado',
                        value: `S/ ${metricas.monto_recaudado.toFixed(2)}`,
                        detail: recaudadoAnteriores > 0 ? `Incluye S/ ${recaudadoAnteriores.toFixed(2)} de años anteriores` : undefined,
                        tone: 'ok',
                    },
                    {
                        label: 'Estudiantes inscritos',
                        value: metricas.estudiantes_inscritos,
                        detail: `${metricas.talleres_visibles} taller(es) activos`,
                        tone: 'info',
                    },
                    {
                        label: 'Con pago',
                        value: conPago,
                        detail: pagoParcial > 0 ? `${pagoCompleto} pagó · ${pagoParcial} parcial` : `${pagoCompleto} al día`,
                        tone: 'ok',
                    },
                    {
                        label: 'Sin registro',
                        value: sinRegistro,
                        tone: sinRegistro > 0 ? 'pendiente' : 'default',
                    },
                ]}
            />

            {regularizaciones.length > 0 && (
                <div className="border-line bg-surface flex flex-wrap items-center gap-2 rounded-xl border px-4 py-3 text-[13px]">
                    <span className="text-ink font-medium">Regularizaciones de años anteriores en caja:</span>
                    {regularizaciones.map((reg) => (
                        <SigiCodeBadge key={reg.anio_correspondiente}>
                            Año {reg.anio_correspondiente}: {reg.cantidad} pago(s) · S/ {reg.monto.toFixed(2)}
                        </SigiCodeBadge>
                    ))}
                </div>
            )}

            <SigiTable>
                <SigiThead>
                    <tr>
                        <SigiTh>Código</SigiTh>
                        <SigiTh>Taller Técnico</SigiTh>
                        <SigiTh className="text-right">Inscritos</SigiTh>
                        <SigiTh className="text-right">Con pago</SigiTh>
                        <SigiTh className="text-right">Sin registro</SigiTh>
                        <SigiTh className="text-right">Total recaudado</SigiTh>
                        <SigiTh className="text-right">Acciones</SigiTh>
                    </tr>
                </SigiThead>
                <tbody>
                    {talleres.length === 0 ? (
                        <SigiEmptyRow colSpan={7}>Sin talleres vigentes para el año {anioSeleccionado.anio}.</SigiEmptyRow>
                    ) : (
                        talleres.map((t) => {
                            const parcialTaller = t.pago_parcial_count ?? 0;
                            const conPagoTaller = t.con_pago_count ?? t.al_dia_count ?? 0;
                            const sinRegTaller = t.sin_registro_count ?? 0;

                            return (
                                <tr key={t.id} className="hover:bg-tint/50">
                                    <SigiTd>
                                        <SigiCodeBadge>{t.codigo}</SigiCodeBadge>
                                    </SigiTd>
                                    <SigiTd>
                                        <p className="text-ink font-medium">{t.nombre}</p>
                                        {!t.activo && <p className="text-pend text-[12px]">Inactivo</p>}
                                    </SigiTd>
                                    <SigiTd className="text-right font-mono text-[13px]">{t.inscritos_count ?? 0}</SigiTd>
                                    <SigiTd className="text-right">
                                        <div className="inline-flex flex-col items-end">
                                            <SigiStatusText tone={conPagoTaller > 0 ? 'ok' : 'neutral'}>{conPagoTaller}</SigiStatusText>
                                            {parcialTaller > 0 && <span className="text-pend text-[11px]">{parcialTaller} parcial</span>}
                                        </div>
                                    </SigiTd>
                                    <SigiTd className="text-right">
                                        <SigiStatusText tone={sinRegTaller > 0 ? 'pendiente' : 'neutral'}>{sinRegTaller}</SigiStatusText>
                                    </SigiTd>
                                    <SigiTd className="text-ink text-right font-mono text-[13px] font-medium">
                                        S/ {(t.monto_recaudado ?? 0).toFixed(2)}
                                    </SigiTd>
                                    <SigiTd className="text-right">
                                        <div className="inline-flex flex-wrap justify-end gap-1.5">
                                            {puedeRegistrarPagos && (
                                                <Link href={route('talleres.modo-lote', t.id)}>
                                                    <SigiButton variant="secondary" icon={FileStack}>
                                                        Lote PDF
                                                    </SigiButton>
                                                </Link>
                                            )}
                                            <Link href={route('talleres.show', t.id)}>
                                                <SigiButton variant="primary" icon={ArrowRight}>
                                                    Abrir
                                                </SigiButton>
                                            </Link>
                                        </div>
                                    </SigiTd>
                                </tr>
                            );
                        })
                    )}
                </tbody>
            </SigiTable>
        </SigiLayout>
    );
}
