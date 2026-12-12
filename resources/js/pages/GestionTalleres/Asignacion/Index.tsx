import {
    ModuloClave,
    SigiButton,
    SigiCodeBadge,
    SigiEmptyRow,
    SigiHubCard,
    SigiLayout,
    SigiLiveSearch,
    SigiPageHeader,
    SigiSelect,
    SigiTable,
    SigiTd,
    SigiTh,
    SigiThead,
} from '@/components/sigi';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { AnioResumen, EstudiantePendienteTaller, GradoOpcion, SeccionOpcion, TallerResumen } from '@/modules/GestionTalleres/types/talleres';
import { router } from '@inertiajs/react';
import { ArrowRightLeft, Check, GraduationCap } from 'lucide-react';
import { useMemo, useState } from 'react';

interface AsignacionIndexProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    talleresActivos: TallerResumen[];
    grados: GradoOpcion[];
    secciones: SeccionOpcion[];
    pendientes: EstudiantePendienteTaller[];
    fechaHoy: string;
}

type GrupoAsignacion = 'primeros' | 'otros' | null;

const etiquetaTipoMatricula: Record<string, string> = {
    nuevo: 'Nuevo ingresante',
    traslado: 'Traslado externo',
    ratificacion: 'Sin taller previo',
};

export default function Index({ moduloActual, anioSeleccionado, talleresActivos, grados, secciones, pendientes, fechaHoy }: AsignacionIndexProps) {
    const { puedeEditarAnio, can } = useSigiPermisos();
    const puedeAsignar = puedeEditarAnio(false) && can('talleres.asignar_taller');

    const [grupoActivo, setGrupoActivo] = useState<GrupoAsignacion>(() => {
        if (typeof window !== 'undefined') {
            const param = new URLSearchParams(window.location.search).get('grupo');
            if (param === 'primeros' || param === 'otros') {
                return param;
            }
        }
        return null;
    });
    const [buscar, setBuscar] = useState('');
    const [gradoId, setGradoId] = useState('');
    const [seccionId, setSeccionId] = useState('');
    const [seleccionPorAlumno, setSeleccionPorAlumno] = useState<Record<number, string>>({});
    const [asignandoId, setAsignandoId] = useState<number | null>(null);

    const pendientesPrimeros = useMemo(() => pendientes.filter((est) => est.grado_numero === 1), [pendientes]);
    const pendientesOtros = useMemo(() => pendientes.filter((est) => est.grado_numero !== 1), [pendientes]);

    const baseGrupo = useMemo(() => {
        if (grupoActivo === 'primeros') return pendientesPrimeros;
        if (grupoActivo === 'otros') return pendientesOtros;
        return [];
    }, [grupoActivo, pendientesPrimeros, pendientesOtros]);

    const gradosGrupo = useMemo(() => {
        if (grupoActivo === 'primeros') return grados.filter((g) => g.numero === 1);
        if (grupoActivo === 'otros') return grados.filter((g) => g.numero !== 1);
        return grados;
    }, [grados, grupoActivo]);

    const seccionesFiltradas = useMemo(() => {
        const base = grupoActivo === 'primeros' ? secciones.filter((s) => s.grado_numero === 1) : secciones.filter((s) => s.grado_numero !== 1);
        if (!gradoId) return base;
        return base.filter((s) => String(s.grado_id) === gradoId);
    }, [secciones, grupoActivo, gradoId]);

    const filtrados = useMemo(() => {
        const termino = buscar.trim().toLowerCase();
        return baseGrupo.filter((est) => {
            if (gradoId && String(est.grado_id) !== gradoId) return false;
            if (seccionId && String(est.seccion_id) !== seccionId) return false;
            if (!termino) return true;

            return (
                est.nombre_completo.toLowerCase().includes(termino) ||
                (est.numero_documento ?? '').toLowerCase().includes(termino) ||
                (est.codigo_siagie ?? '').includes(termino)
            );
        });
    }, [baseGrupo, buscar, gradoId, seccionId]);

    const abrirGrupo = (grupo: GrupoAsignacion) => {
        setGrupoActivo(grupo);
        setBuscar('');
        setGradoId('');
        setSeccionId('');
    };

    const asignarTaller = (estudianteId: number) => {
        const tallerElegido = seleccionPorAlumno[estudianteId] ?? (talleresActivos[0]?.id ? String(talleresActivos[0].id) : '');
        if (!tallerElegido) return;

        setAsignandoId(estudianteId);
        router.post(
            route('talleres.inscripciones.store'),
            {
                anio_escolar_id: anioSeleccionado.id,
                estudiante_id: estudianteId,
                taller_id: Number(tallerElegido),
                fecha_asignacion: fechaHoy,
            },
            {
                preserveScroll: true,
                onFinish: () => setAsignandoId(null),
            },
        );
    };

    if (grupoActivo === null) {
        return (
            <SigiLayout title="Asignación Inicial" moduloActual={moduloActual} esModuloAnual>
                <SigiPageHeader backHref={route('talleres.index')} backLabel="Inicio de Talleres" title="Asignación Inicial" />

                <div className="flex min-h-[calc(100dvh-230px)] flex-col items-center justify-center py-4">
                    <div className="mx-auto grid w-full max-w-[660px] grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-5">
                        <SigiHubCard
                            title="Primeros (1ro)"
                            caption="Nuevos ingresantes a 1.° de secundaria"
                            icon={GraduationCap}
                            tone="info"
                            badge={pendientesPrimeros.length}
                            onClick={() => abrirGrupo('primeros')}
                        />
                        <SigiHubCard
                            title="Traslados y otros grados"
                            caption="Ingresantes de 2.° a 5.° sin taller"
                            icon={ArrowRightLeft}
                            tone="pend"
                            badge={pendientesOtros.length}
                            onClick={() => abrirGrupo('otros')}
                        />
                    </div>
                </div>
            </SigiLayout>
        );
    }

    const tituloGrupo = grupoActivo === 'primeros' ? 'Primeros (1.° de secundaria)' : 'Traslados y nuevos de otros grados (2.° a 5.°)';

    return (
        <SigiLayout
            title={tituloGrupo}
            moduloActual={moduloActual}
            esModuloAnual
            subBreadcrumb={{
                label: grupoActivo === 'primeros' ? 'Primeros (1ro)' : 'Otros grados (2do a 5to)',
                onBackToSection: () => abrirGrupo(null),
            }}
        >
            <SigiPageHeader onBack={() => abrirGrupo(null)} backLabel="Asignación Inicial" title={tituloGrupo} />

            <div
                className={`border-line bg-surface grid grid-cols-1 gap-4 rounded-xl border p-4 shadow-2xs sm:grid-cols-2 ${
                    grupoActivo === 'otros' ? 'lg:grid-cols-4' : 'lg:grid-cols-3'
                }`}
            >
                <div className="sm:col-span-2">
                    <SigiLiveSearch<EstudiantePendienteTaller>
                        label="Buscar estudiante"
                        value={buscar}
                        onChange={setBuscar}
                        placeholder="Apellidos, nombres, documento o SIAGIE..."
                        items={baseGrupo}
                        filterItem={(est, q) => {
                            const m = q.toLowerCase();
                            return (
                                est.nombre_completo.toLowerCase().includes(m) ||
                                (est.numero_documento ?? '').toLowerCase().includes(m) ||
                                (est.codigo_siagie ?? '').includes(m) ||
                                `${est.grado} ${est.seccion}`.toLowerCase().includes(m)
                            );
                        }}
                        getItemKey={(est) => est.matricula_id}
                        onSelect={(est) => setBuscar(est.numero_documento ?? est.nombre_completo)}
                        renderItem={(est) => (
                            <>
                                <div className="min-w-0">
                                    <p className="text-ink font-medium">{est.nombre_completo}</p>
                                    <p className="text-mute text-[12px]">
                                        {est.grado} {est.seccion}
                                        {est.numero_documento ? ` · ${est.numero_documento}` : ''}
                                    </p>
                                </div>
                                <SigiCodeBadge>
                                    {est.grado} {est.seccion}
                                </SigiCodeBadge>
                            </>
                        )}
                    />
                </div>
                {grupoActivo === 'otros' && (
                    <SigiSelect
                        label="Grado"
                        value={gradoId}
                        onChange={(e) => {
                            setGradoId(e.target.value);
                            setSeccionId('');
                        }}
                        options={[{ value: '', label: '2.° a 5.° grado' }, ...gradosGrupo.map((g) => ({ value: String(g.id), label: g.nombre }))]}
                    />
                )}
                <SigiSelect
                    label="Sección"
                    value={seccionId}
                    onChange={(e) => setSeccionId(e.target.value)}
                    options={[
                        { value: '', label: 'Todas las secciones' },
                        ...seccionesFiltradas.map((s) => ({
                            value: String(s.id),
                            label: `${s.grado} ${s.letra}`,
                        })),
                    ]}
                />
            </div>

            <SigiTable>
                <SigiThead>
                    <tr>
                        <SigiTh>Grado / Sec.</SigiTh>
                        <SigiTh>Estudiante</SigiTh>
                        <SigiTh>Identificación</SigiTh>
                        <SigiTh>Condición</SigiTh>
                        <SigiTh>Taller Técnico a Asignar</SigiTh>
                        <SigiTh className="text-right">Acción</SigiTh>
                    </tr>
                </SigiThead>
                <tbody>
                    {filtrados.length === 0 ? (
                        <SigiEmptyRow colSpan={6}>Sin estudiantes pendientes de asignación inicial en este grupo.</SigiEmptyRow>
                    ) : (
                        filtrados.map((est) => {
                            const valorActual =
                                seleccionPorAlumno[est.estudiante_id] ?? (talleresActivos[0]?.id ? String(talleresActivos[0].id) : '');

                            return (
                                <tr key={est.matricula_id} className="hover:bg-tint/50">
                                    <SigiTd className="text-ink font-medium">
                                        {est.grado} {est.seccion}
                                    </SigiTd>
                                    <SigiTd>
                                        <p className="text-ink font-medium">{est.nombre_completo}</p>
                                        {est.apoderado && (
                                            <p className="text-mute text-[12px]">
                                                Apoderado: {est.apoderado}
                                                {est.apoderado_telefono ? ` · ${est.apoderado_telefono}` : ''}
                                            </p>
                                        )}
                                    </SigiTd>
                                    <SigiTd>
                                        <div className="flex flex-col items-start gap-1">
                                            {est.numero_documento ? (
                                                <SigiCodeBadge>
                                                    {(est.tipo_documento ?? '').toUpperCase()} {est.numero_documento}
                                                </SigiCodeBadge>
                                            ) : (
                                                <span className="text-mute text-[12px]">Sin documento</span>
                                            )}
                                            {est.codigo_siagie && <SigiCodeBadge>SIAGIE {est.codigo_siagie}</SigiCodeBadge>}
                                        </div>
                                    </SigiTd>
                                    <SigiTd className="text-mute text-[13px]">
                                        {etiquetaTipoMatricula[est.tipo_matricula] ?? est.tipo_matricula}
                                    </SigiTd>
                                    <SigiTd>
                                        <div className="min-w-[230px]">
                                            <SigiSelect
                                                aria-label={`Seleccionar taller para ${est.nombre_completo}`}
                                                disabled={!puedeAsignar || talleresActivos.length === 0}
                                                value={valorActual}
                                                onChange={(e) =>
                                                    setSeleccionPorAlumno((prev) => ({
                                                        ...prev,
                                                        [est.estudiante_id]: e.target.value,
                                                    }))
                                                }
                                                options={talleresActivos.map((t) => ({
                                                    value: String(t.id),
                                                    label: `${t.codigo} · ${t.nombre}`,
                                                }))}
                                            />
                                        </div>
                                    </SigiTd>
                                    <SigiTd className="text-right">
                                        {puedeAsignar ? (
                                            <SigiButton
                                                variant="primary"
                                                icon={Check}
                                                loading={asignandoId === est.estudiante_id}
                                                disabled={talleresActivos.length === 0}
                                                onClick={() => asignarTaller(est.estudiante_id)}
                                            >
                                                Asignar
                                            </SigiButton>
                                        ) : (
                                            <span className="text-mute text-[12px]">Solo lectura</span>
                                        )}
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
