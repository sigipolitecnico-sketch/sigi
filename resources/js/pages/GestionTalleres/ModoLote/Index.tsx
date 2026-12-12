import { ModuloClave, SigiButton, SigiInput, SigiLayout, SigiPageHeader, SigiSelect } from '@/components/sigi';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { PestanaAsignarVouchersPdf } from '@/modules/GestionTalleres/components/PestanaAsignarVouchersPdf';
import { FilaConceptoAlumno, PestanaMarcarPagosMasivos } from '@/modules/GestionTalleres/components/PestanaMarcarPagosMasivos';
import { conceptoAplicaAGrado, ConteoPorSeccion, useFiltroGradoSeccion } from '@/modules/GestionTalleres/hooks/use-filtro-grado-seccion';
import {
    AnioResumen,
    ConceptoPagoItem,
    GradoOpcion,
    InscripcionTallerFila,
    PagoEstudianteItem,
    SeccionOpcion,
    TallerResumen,
} from '@/modules/GestionTalleres/types/talleres';
import { router } from '@inertiajs/react';
import { CheckSquare, FileStack } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';

interface ModoLoteProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    taller: TallerResumen;
    talleresVisibles: TallerResumen[];
    grados: GradoOpcion[];
    secciones: SeccionOpcion[];
    conceptos: ConceptoPagoItem[];
    inscripciones: InscripcionTallerFila[];
    alumnosPorSeccion: ConteoPorSeccion;
    fechaHoy: string;
}

type ClavePestanaLote = 'masivo' | 'pdf';

export default function Index({
    moduloActual,
    anioSeleccionado,
    taller,
    talleresVisibles,
    grados,
    secciones,
    conceptos,
    inscripciones: inscripcionesIniciales,
    alumnosPorSeccion,
}: ModoLoteProps) {
    const { anioCerrado, can } = useSigiPermisos();
    const puedeCorregir = !anioCerrado && can('talleres.pagos.corregir');

    const primerConceptoSugerido = useMemo(() => {
        const activo = conceptos.find((c) => c.activo);
        return activo ? String(activo.id) : conceptos[0] ? String(conceptos[0].id) : '';
    }, [conceptos]);

    const [pestanaActiva, setPestanaActiva] = useState<ClavePestanaLote>('masivo');
    const [conceptoId, setConceptoId] = useState<string>(primerConceptoSugerido);
    const [gradoFiltro, setGradoFiltro] = useState<string>('');
    const [seccionFiltro, setSeccionFiltro] = useState<string>('');
    const [buscarAlumno, setBuscarAlumno] = useState<string>('');

    const [alumnos, setAlumnos] = useState<InscripcionTallerFila[]>(inscripcionesIniciales);

    useEffect(() => {
        setAlumnos(inscripcionesIniciales);
    }, [inscripcionesIniciales]);

    useEffect(() => {
        setConceptoId(primerConceptoSugerido);
        setGradoFiltro('');
        setSeccionFiltro('');
    }, [taller.id, primerConceptoSugerido]);

    const conceptoActual = useMemo(() => conceptos.find((c) => String(c.id) === conceptoId) ?? null, [conceptos, conceptoId]);

    const { opcionesGrado, opcionesSeccion } = useFiltroGradoSeccion(grados, secciones, alumnosPorSeccion, gradoFiltro, seccionFiltro);

    // Solo los conceptos que se cobran al grado elegido (p. ej. «Guía 3ro a 5to» no aparece en 1ro).
    const conceptosDelGrado = useMemo(() => conceptos.filter((c) => conceptoAplicaAGrado(c, gradoFiltro)), [conceptos, gradoFiltro]);

    const cambiarGrado = (nuevoGrado: string) => {
        setGradoFiltro(nuevoGrado);
        setSeccionFiltro('');
        const actual = conceptos.find((c) => String(c.id) === conceptoId);
        if (!actual || !conceptoAplicaAGrado(actual, nuevoGrado)) {
            const primero =
                conceptos.find((c) => c.activo && conceptoAplicaAGrado(c, nuevoGrado)) ?? conceptos.find((c) => conceptoAplicaAGrado(c, nuevoGrado));
            setConceptoId(primero ? String(primero.id) : '');
        }
    };

    const alcanceConcepto = conceptoActual
        ? (conceptoActual.grado_ids ?? []).length > 0
            ? `Se cobra solo a: ${conceptoActual.alcance_etiqueta}`
            : 'Se cobra a todos los grados'
        : null;

    const filasConceptoFiltradas: FilaConceptoAlumno[] = useMemo(() => {
        if (!conceptoActual) return [];

        const q = buscarAlumno.trim().toLowerCase();
        const resultado: FilaConceptoAlumno[] = [];

        for (const alumno of alumnos) {
            if (gradoFiltro && String(alumno.grado_id) !== gradoFiltro) continue;
            if (seccionFiltro && String(alumno.seccion_id) !== seccionFiltro) continue;

            if (q) {
                const coincide =
                    alumno.nombre_completo.toLowerCase().includes(q) ||
                    (alumno.numero_documento ?? '').toLowerCase().includes(q) ||
                    (alumno.codigo_siagie ?? '').includes(q) ||
                    `${alumno.grado} ${alumno.seccion}`.toLowerCase().includes(q);
                if (!coincide) continue;
            }

            const pago = alumno.pagos.find((p) => p.concepto_pago_id === conceptoActual.id);
            if (!pago) continue;

            resultado.push({ alumno, pago });
        }

        return resultado;
    }, [alumnos, conceptoActual, gradoFiltro, seccionFiltro, buscarAlumno]);

    const aplicarPagosActualizadosLocal = useCallback((pagosActualizados: PagoEstudianteItem[]) => {
        const mapa = new Map<number, PagoEstudianteItem>();
        for (const p of pagosActualizados) {
            mapa.set(p.id, p);
        }

        setAlumnos((prev) =>
            prev.map((ins) => {
                const tieneAlguno = ins.pagos.some((p) => mapa.has(p.id));
                if (!tieneAlguno) return ins;

                const nuevosPagos = ins.pagos.map((p) => mapa.get(p.id) ?? p);
                const pagadoTotal = nuevosPagos.reduce((acc, p) => {
                    if (p.estado === 'pagado') return acc + (p.monto_pagado ?? p.monto);
                    if (p.estado === 'parcial') return acc + (p.monto_pagado ?? 0);
                    return acc;
                }, 0);
                const pendienteTotal = nuevosPagos.reduce((acc, p) => {
                    if (p.estado === 'deuda' || p.estado === 'parcial') {
                        return acc + p.saldo_pendiente;
                    }
                    return acc;
                }, 0);

                return {
                    ...ins,
                    pagos: nuevosPagos,
                    tiene_deuda: pendienteTotal > 0,
                    tiene_parcial: nuevosPagos.some((p) => p.estado === 'parcial'),
                    monto_pagado_total: Number(pagadoTotal.toFixed(2)),
                    monto_pendiente_total: Number(pendienteTotal.toFixed(2)),
                };
            }),
        );
    }, []);

    const conteoPendientesConcepto = useMemo(
        () => filasConceptoFiltradas.filter(({ pago }) => pago.estado === 'deuda' || pago.estado === 'parcial').length,
        [filasConceptoFiltradas],
    );

    const conteoSinVoucherAbonados = useMemo(
        () => filasConceptoFiltradas.filter(({ pago }) => (pago.estado === 'pagado' || pago.estado === 'parcial') && !pago.tiene_evidencia).length,
        [filasConceptoFiltradas],
    );

    return (
        <SigiLayout title={`Lote PDF · ${taller.nombre}`} moduloActual={moduloActual} esModuloAnual>
            <SigiPageHeader backHref={route('talleres.show', taller.id)} backLabel="Volver al taller" title={`${taller.codigo} · ${taller.nombre}`} />

            <section className="border-line bg-surface space-y-4 rounded-xl border p-4 shadow-2xs">
                {/* Orden de embudo: taller → grado → sección → concepto que corresponde a ese grado */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-12">
                    <div className="lg:col-span-4">
                        <SigiSelect
                            label="1. Taller técnico"
                            value={String(taller.id)}
                            disabled={talleresVisibles.length <= 1}
                            onChange={(e) => router.get(route('talleres.modo-lote', Number(e.target.value)))}
                            options={
                                talleresVisibles.length > 0
                                    ? talleresVisibles.map((tv) => ({
                                          value: String(tv.id),
                                          label: `${tv.codigo} · ${tv.nombre}`,
                                      }))
                                    : [{ value: String(taller.id), label: `${taller.codigo} · ${taller.nombre}` }]
                            }
                        />
                    </div>
                    <div className="lg:col-span-4">
                        <SigiSelect label="2. Grado" value={gradoFiltro} onChange={(e) => cambiarGrado(e.target.value)} options={opcionesGrado} />
                    </div>
                    <div className="lg:col-span-4">
                        <SigiSelect
                            label="3. Sección"
                            value={seccionFiltro}
                            onChange={(e) => setSeccionFiltro(e.target.value)}
                            options={opcionesSeccion}
                        />
                    </div>
                </div>

                <div className="border-line grid grid-cols-1 gap-4 border-t pt-4 sm:grid-cols-2 lg:grid-cols-12">
                    <div className="lg:col-span-7">
                        <SigiSelect
                            label={gradoFiltro ? '4. Concepto de pago (solo los de este grado)' : '4. Concepto de pago'}
                            value={conceptoId}
                            disabled={conceptosDelGrado.length === 0}
                            onChange={(e) => setConceptoId(e.target.value)}
                            options={
                                conceptosDelGrado.length === 0
                                    ? [{ value: '', label: gradoFiltro ? 'Este grado no tiene conceptos de pago' : 'Sin conceptos configurados' }]
                                    : conceptosDelGrado.map((c) => ({
                                          value: String(c.id),
                                          label: `${c.nombre} · S/ ${c.monto.toFixed(2)}${!c.activo ? ' (inactivo)' : ''}`,
                                      }))
                            }
                        />
                        {alcanceConcepto && <p className="text-mute mt-1.5 text-[12px]">{alcanceConcepto}</p>}
                    </div>
                    <div className="lg:col-span-5">
                        <SigiInput
                            label="Buscar estudiante"
                            value={buscarAlumno}
                            onChange={(e) => setBuscarAlumno(e.target.value)}
                            placeholder="Apellidos, DNI o SIAGIE..."
                        />
                    </div>
                </div>
            </section>

            <div className="border-line flex flex-wrap items-center gap-2 border-b pb-3">
                <SigiButton
                    type="button"
                    variant={pestanaActiva === 'masivo' ? 'primary' : 'secondary'}
                    icon={CheckSquare}
                    onClick={() => setPestanaActiva('masivo')}
                >
                    Pagos en Lista ({conteoPendientesConcepto})
                </SigiButton>
                <SigiButton
                    type="button"
                    variant={pestanaActiva === 'pdf' ? 'primary' : 'secondary'}
                    icon={FileStack}
                    onClick={() => setPestanaActiva('pdf')}
                >
                    Vouchers PDF ({conteoSinVoucherAbonados})
                </SigiButton>
            </div>

            {pestanaActiva === 'masivo' ? (
                <PestanaMarcarPagosMasivos
                    tallerId={taller.id}
                    anioEscolarId={anioSeleccionado.id}
                    anioCerrado={anioCerrado}
                    puedeCorregir={puedeCorregir}
                    concepto={conceptoActual}
                    filasConcepto={filasConceptoFiltradas}
                    onPagosActualizados={aplicarPagosActualizadosLocal}
                />
            ) : (
                <PestanaAsignarVouchersPdf
                    tallerId={taller.id}
                    tallerNombre={taller.nombre}
                    anioEscolarId={anioSeleccionado.id}
                    anioCerrado={anioCerrado}
                    puedeCorregir={puedeCorregir}
                    concepto={conceptoActual}
                    filasConcepto={filasConceptoFiltradas}
                    onPagosActualizados={aplicarPagosActualizadosLocal}
                    onIrAPestanaMasiva={() => setPestanaActiva('masivo')}
                />
            )}
        </SigiLayout>
    );
}
