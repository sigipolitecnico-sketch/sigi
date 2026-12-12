import {
    ModuloClave,
    SigiButton,
    SigiCodeBadge,
    SigiConfirmModal,
    SigiEmptyRow,
    SigiInput,
    SigiLayout,
    SigiLiveSearch,
    SigiMetricRow,
    SigiModal,
    SigiPageHeader,
    SigiSearchableSelect,
    SigiSelect,
    SigiStatusText,
    SigiTable,
    SigiTd,
    SigiTextarea,
    SigiTh,
    SigiThead,
} from '@/components/sigi';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { AnioResumen, EstudianteSalidaTaller, GradoOpcion, SeccionOpcion, TallerResumen } from '@/modules/GestionTalleres/types/talleres';
import { Link, router, useForm } from '@inertiajs/react';
import { Edit3, Eye, RotateCcw, UserMinus } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

interface TrasladadosRetiradosProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    talleresActivos: TallerResumen[];
    grados: GradoOpcion[];
    secciones: SeccionOpcion[];
    salidas: EstudianteSalidaTaller[];
    activosElegibles: EstudianteSalidaTaller[];
    resumen: {
        total: number;
        trasladados: number;
        retirados: number;
        sin_taller: number;
    };
    fechaHoy: string;
}

export default function Index({
    moduloActual,
    anioSeleccionado,
    talleresActivos,
    grados,
    secciones,
    salidas,
    activosElegibles,
    resumen,
    fechaHoy,
}: TrasladadosRetiradosProps) {
    const { can, puedeEditarAnio } = useSigiPermisos();
    const editable = puedeEditarAnio(false) && (can('talleres.asignar_taller') || can('talleres.cambiar_taller'));
    const puedeFicha = can('talleres.ficha_deudas');

    const [buscar, setBuscar] = useState('');
    const [situacionFiltro, setSituacionFiltro] = useState('todos');
    const [gradoId, setGradoId] = useState('');
    const [seccionId, setSeccionId] = useState('');

    const [modalNuevaSalida, setModalNuevaSalida] = useState(false);
    const [confirmarSalidaAbierto, setConfirmarSalidaAbierto] = useState(false);

    const [editandoTaller, setEditandoTaller] = useState<EstudianteSalidaTaller | null>(null);
    const [reactivando, setReactivando] = useState<EstudianteSalidaTaller | null>(null);
    const [motivoReactivacion, setMotivoReactivacion] = useState('');
    const [procesandoReactivacion, setProcesandoReactivacion] = useState(false);

    const formSalida = useForm<{
        matricula_id: string;
        situacion: '' | 'trasladado' | 'retirado';
        fecha_salida: string;
        taller_id: string;
        motivo: string;
    }>({
        matricula_id: '',
        situacion: '',
        fecha_salida: fechaHoy,
        taller_id: '',
        motivo: '',
    });

    const formTaller = useForm<{
        taller_id: string;
    }>({
        taller_id: '',
    });

    const seccionesFiltradas = useMemo(() => {
        if (!gradoId) return secciones;
        return secciones.filter((s) => String(s.grado_id) === gradoId);
    }, [secciones, gradoId]);

    const salidasFiltradas = useMemo(() => {
        const q = buscar.trim().toLowerCase();
        return salidas.filter((s) => {
            if (situacionFiltro !== 'todos' && s.estado_matricula !== situacionFiltro) return false;
            if (gradoId && String(s.grado_id) !== gradoId) return false;
            if (seccionId && String(s.seccion_id) !== seccionId) return false;
            if (!q) return true;
            return (
                s.nombre_completo.toLowerCase().includes(q) ||
                (s.numero_documento ?? '').toLowerCase().includes(q) ||
                (s.codigo_siagie ?? '').includes(q) ||
                s.taller_nombre.toLowerCase().includes(q)
            );
        });
    }, [salidas, situacionFiltro, gradoId, seccionId, buscar]);

    const opcionesElegibles = useMemo(
        () =>
            activosElegibles.map((est) => ({
                value: String(est.matricula_id),
                label: `${est.nombre_completo} (${est.grado} ${est.seccion}${est.taller_codigo ? ` · ${est.taller_codigo}` : ''})`,
                keywords: `${est.numero_documento ?? ''} ${est.codigo_siagie ?? ''} ${est.taller_nombre}`,
            })),
        [activosElegibles],
    );

    const alumnoElegidoSalida = useMemo(
        () => activosElegibles.find((e) => String(e.matricula_id) === formSalida.data.matricula_id) ?? null,
        [activosElegibles, formSalida.data.matricula_id],
    );

    const abrirModalNuevaSalida = () => {
        formSalida.clearErrors();
        formSalida.setData({
            matricula_id: '',
            situacion: '',
            fecha_salida: fechaHoy,
            taller_id: '',
            motivo: '',
        });
        setModalNuevaSalida(true);
    };

    const seleccionarAlumnoSalida = (matId: string) => {
        const encontrado = activosElegibles.find((e) => String(e.matricula_id) === matId);
        formSalida.setData({
            ...formSalida.data,
            matricula_id: matId,
            taller_id: encontrado?.taller_id ? String(encontrado.taller_id) : '',
        });
    };

    const preValidarSalida = (e: FormEvent) => {
        e.preventDefault();
        if (!formSalida.data.matricula_id || !formSalida.data.fecha_salida) return;
        if (!formSalida.data.situacion) {
            formSalida.setError('situacion', 'Elija si el estudiante fue trasladado o retirado.');
            return;
        }
        setConfirmarSalidaAbierto(true);
    };

    const ejecutarSalida = () => {
        formSalida.post(route('talleres.trasladados-retirados.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setConfirmarSalidaAbierto(false);
                setModalNuevaSalida(false);
            },
            onError: () => {
                setConfirmarSalidaAbierto(false);
            },
        });
    };

    const abrirEditarTaller = (fila: EstudianteSalidaTaller) => {
        setEditandoTaller(fila);
        formTaller.clearErrors();
        formTaller.setData('taller_id', fila.taller_id ? String(fila.taller_id) : '');
    };

    const guardarTallerOpcional = (e: FormEvent) => {
        e.preventDefault();
        if (!editandoTaller) return;
        router.put(
            route('talleres.trasladados-retirados.taller', editandoTaller.matricula_id),
            {
                taller_id: formTaller.data.taller_id ? Number(formTaller.data.taller_id) : null,
            },
            {
                preserveScroll: true,
                onSuccess: () => setEditandoTaller(null),
            },
        );
    };

    const ejecutarReactivacion = () => {
        if (!reactivando) return;
        setProcesandoReactivacion(true);
        router.post(
            route('talleres.trasladados-retirados.reactivar', reactivando.matricula_id),
            {
                motivo: motivoReactivacion.trim() || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setReactivando(null);
                    setMotivoReactivacion('');
                },
                onFinish: () => setProcesandoReactivacion(false),
            },
        );
    };

    return (
        <SigiLayout title="Trasladados y Retirados" moduloActual={moduloActual} esModuloAnual>
            <SigiPageHeader
                backHref={route('talleres.index')}
                backLabel="Inicio de Talleres"
                title="Trasladados y Retirados"
                actions={
                    editable ? (
                        <SigiButton variant="primary" icon={UserMinus} onClick={abrirModalNuevaSalida}>
                            Registrar traslado o retiro
                        </SigiButton>
                    ) : undefined
                }
            />

            <SigiMetricRow
                items={[
                    {
                        label: 'Total salidas',
                        value: resumen.total,
                        tone: resumen.total > 0 ? 'pendiente' : 'default',
                    },
                    {
                        label: 'Trasladados',
                        value: resumen.trasladados,
                        tone: 'info',
                    },
                    {
                        label: 'Retirados',
                        value: resumen.retirados,
                        tone: 'pendiente',
                    },
                    {
                        label: 'Sin taller registrado',
                        value: resumen.sin_taller,
                        tone: 'default',
                    },
                ]}
            />

            <div className="border-line bg-surface grid grid-cols-1 gap-4 rounded-xl border p-4 shadow-2xs sm:grid-cols-2 lg:grid-cols-5">
                <div className="sm:col-span-2">
                    <SigiLiveSearch<EstudianteSalidaTaller>
                        label="Buscar estudiante"
                        value={buscar}
                        onChange={setBuscar}
                        placeholder="Apellidos, nombres, DNI, SIAGIE o taller..."
                        items={salidas}
                        filterItem={(s, q) => {
                            const m = q.toLowerCase();
                            return (
                                s.nombre_completo.toLowerCase().includes(m) ||
                                (s.numero_documento ?? '').toLowerCase().includes(m) ||
                                (s.codigo_siagie ?? '').includes(m) ||
                                s.taller_nombre.toLowerCase().includes(m)
                            );
                        }}
                        getItemKey={(s) => s.matricula_id}
                        onSelect={(s) => setBuscar(s.numero_documento ?? s.nombre_completo)}
                        renderItem={(s) => (
                            <>
                                <div className="min-w-0">
                                    <p className="text-ink font-medium">{s.nombre_completo}</p>
                                    <p className="text-mute text-[12px]">
                                        {s.grado} {s.seccion} · {s.taller_nombre}
                                    </p>
                                </div>
                                <SigiCodeBadge>{s.estado_matricula.toUpperCase()}</SigiCodeBadge>
                            </>
                        )}
                    />
                </div>
                <SigiSelect
                    label="Situación"
                    value={situacionFiltro}
                    onChange={(e) => setSituacionFiltro(e.target.value)}
                    options={[
                        { value: 'todos', label: 'Trasladados y retirados' },
                        { value: 'trasladado', label: 'Solo trasladados' },
                        { value: 'retirado', label: 'Solo retirados' },
                    ]}
                />
                <SigiSelect
                    label="Grado"
                    value={gradoId}
                    onChange={(e) => {
                        setGradoId(e.target.value);
                        setSeccionId('');
                    }}
                    options={[{ value: '', label: 'Todos los grados' }, ...grados.map((g) => ({ value: String(g.id), label: g.nombre }))]}
                />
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
                        <SigiTh>Situación</SigiTh>
                        <SigiTh>Fecha</SigiTh>
                        <SigiTh>Taller (opcional)</SigiTh>
                        <SigiTh className="text-right">Acciones</SigiTh>
                    </tr>
                </SigiThead>
                <tbody>
                    {salidasFiltradas.length === 0 ? (
                        <SigiEmptyRow colSpan={6}>
                            No hay estudiantes trasladados ni retirados para los filtros seleccionados en el año {anioSeleccionado.anio}.
                        </SigiEmptyRow>
                    ) : (
                        salidasFiltradas.map((s) => (
                            <tr key={s.matricula_id} className="hover:bg-tint/50">
                                <SigiTd className="text-ink font-medium">
                                    {s.grado} {s.seccion}
                                </SigiTd>
                                <SigiTd>
                                    <p className="text-ink font-medium">{s.nombre_completo}</p>
                                    <div className="mt-1 flex flex-wrap gap-1">
                                        {s.numero_documento && (
                                            <SigiCodeBadge>
                                                {(s.tipo_documento ?? 'DOC').toUpperCase()} {s.numero_documento}
                                            </SigiCodeBadge>
                                        )}
                                        {s.codigo_siagie && <SigiCodeBadge>SIAGIE {s.codigo_siagie}</SigiCodeBadge>}
                                    </div>
                                </SigiTd>
                                <SigiTd>
                                    <SigiStatusText tone={s.estado_matricula === 'trasladado' ? 'info' : 'pendiente'}>
                                        {s.estado_matricula === 'trasladado' ? 'Trasladado' : 'Retirado'}
                                    </SigiStatusText>
                                    {s.motivo_salida && (
                                        <p className="text-mute mt-0.5 max-w-[220px] truncate text-[12px]" title={s.motivo_salida}>
                                            {s.motivo_salida}
                                        </p>
                                    )}
                                </SigiTd>
                                <SigiTd className="text-mute font-mono text-[12px]">{s.fecha_salida ?? '—'}</SigiTd>
                                <SigiTd>
                                    {s.taller_id ? (
                                        <SigiCodeBadge>
                                            {s.taller_codigo ? `${s.taller_codigo} · ` : ''}
                                            {s.taller_nombre}
                                        </SigiCodeBadge>
                                    ) : (
                                        <span className="text-mute text-[13px]">Sin taller registrado</span>
                                    )}
                                </SigiTd>
                                <SigiTd className="text-right">
                                    <div className="inline-flex flex-wrap justify-end gap-1">
                                        {puedeFicha && (
                                            <Link href={route('talleres.estudiantes.historial', s.estudiante_id)}>
                                                <SigiButton variant="ghost" icon={Eye}>
                                                    Historial
                                                </SigiButton>
                                            </Link>
                                        )}
                                        {editable && (
                                            <>
                                                <SigiButton variant="ghost" icon={Edit3} onClick={() => abrirEditarTaller(s)}>
                                                    Taller
                                                </SigiButton>
                                                <SigiButton
                                                    variant="secondary"
                                                    icon={RotateCcw}
                                                    onClick={() => {
                                                        setMotivoReactivacion('');
                                                        setReactivando(s);
                                                    }}
                                                >
                                                    Reactivar
                                                </SigiButton>
                                            </>
                                        )}
                                    </div>
                                </SigiTd>
                            </tr>
                        ))
                    )}
                </tbody>
            </SigiTable>

            {/* Modal Registrar nueva salida */}
            <SigiModal
                open={modalNuevaSalida}
                onClose={() => setModalNuevaSalida(false)}
                title="Registrar Traslado o Retiro"
                maxWidthClass="max-w-2xl"
                footer={
                    <>
                        <SigiButton variant="secondary" onClick={() => setModalNuevaSalida(false)}>
                            Cancelar
                        </SigiButton>
                        <SigiButton type="submit" form="form-salida-taller" variant="primary" disabled={!formSalida.data.matricula_id}>
                            Continuar
                        </SigiButton>
                    </>
                }
            >
                <form id="form-salida-taller" onSubmit={preValidarSalida} className="space-y-4">
                    <SigiSearchableSelect
                        label="Estudiante activo *"
                        value={formSalida.data.matricula_id}
                        onChange={seleccionarAlumnoSalida}
                        options={opcionesElegibles}
                        placeholder="Buscar por apellidos, nombres, DNI o SIAGIE..."
                        searchPlaceholder="Escriba nombre, DNI o SIAGIE..."
                        error={formSalida.errors.matricula_id}
                    />

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <SigiSelect
                            label="Situación *"
                            value={formSalida.data.situacion}
                            onChange={(e) => {
                                formSalida.setData('situacion', e.target.value as '' | 'trasladado' | 'retirado');
                                formSalida.clearErrors('situacion');
                            }}
                            error={formSalida.errors.situacion}
                            options={[
                                { value: '', label: 'Elija trasladado o retirado...' },
                                { value: 'trasladado', label: 'Trasladado' },
                                { value: 'retirado', label: 'Retirado' },
                            ]}
                        />
                        <SigiInput
                            label="Fecha de traslado o retiro *"
                            type="date"
                            value={formSalida.data.fecha_salida}
                            onChange={(e) => formSalida.setData('fecha_salida', e.target.value)}
                            error={formSalida.errors.fecha_salida}
                            required
                        />
                    </div>

                    <SigiSelect
                        label="Taller (opcional)"
                        value={formSalida.data.taller_id}
                        onChange={(e) => formSalida.setData('taller_id', e.target.value)}
                        error={formSalida.errors.taller_id}
                        options={[
                            { value: '', label: 'Sin taller registrado' },
                            ...talleresActivos.map((t) => ({
                                value: String(t.id),
                                label: `${t.codigo} · ${t.nombre}`,
                            })),
                        ]}
                    />

                    <SigiTextarea
                        label="Observación / motivo (opcional)"
                        rows={2}
                        value={formSalida.data.motivo}
                        onChange={(e) => formSalida.setData('motivo', e.target.value)}
                        placeholder="Ej. Resolución de traslado emitida / retiro reportado en SIAGIE..."
                        error={formSalida.errors.motivo}
                    />
                </form>
            </SigiModal>

            {/* Confirmacion llamativa antes de registrar traslado o retiro */}
            <SigiConfirmModal
                open={confirmarSalidaAbierto}
                onClose={() => setConfirmarSalidaAbierto(false)}
                onConfirm={ejecutarSalida}
                loading={formSalida.processing}
                tone="warning"
                title={`Confirmar ${formSalida.data.situacion === 'trasladado' ? 'traslado' : 'retiro'} de estudiante`}
                confirmLabel="Sí, registrar salida"
                description={
                    alumnoElegidoSalida ? (
                        <span>
                            <strong>{alumnoElegidoSalida.nombre_completo}</strong> ({alumnoElegidoSalida.grado} {alumnoElegidoSalida.seccion}) pasará
                            a estado <strong>{formSalida.data.situacion === 'trasladado' ? 'Trasladado' : 'Retirado'}</strong> en Oficina y Matrícula
                            y dejará de figurar en las listas activas de talleres y módulos.
                        </span>
                    ) : undefined
                }
            />

            {/* Modal Editar taller opcional de un estudiante ya trasladado/retirado */}
            <SigiModal
                open={Boolean(editandoTaller)}
                onClose={() => setEditandoTaller(null)}
                title="Actualizar Taller Registrado"
                subtitle={editandoTaller ? `${editandoTaller.nombre_completo} (${editandoTaller.grado} ${editandoTaller.seccion})` : undefined}
                maxWidthClass="max-w-lg"
                footer={
                    <>
                        <SigiButton variant="secondary" onClick={() => setEditandoTaller(null)}>
                            Cancelar
                        </SigiButton>
                        <SigiButton type="submit" form="form-taller-salida" variant="primary">
                            Guardar taller
                        </SigiButton>
                    </>
                }
            >
                <form id="form-taller-salida" onSubmit={guardarTallerOpcional} className="space-y-4">
                    <SigiSelect
                        label="Taller del estudiante (opcional)"
                        value={formTaller.data.taller_id}
                        onChange={(e) => formTaller.setData('taller_id', e.target.value)}
                        options={[
                            { value: '', label: 'Sin taller registrado' },
                            ...talleresActivos.map((t) => ({
                                value: String(t.id),
                                label: `${t.codigo} · ${t.nombre}`,
                            })),
                        ]}
                    />
                </form>
            </SigiModal>

            {/* Confirmacion llamativa para revertir/reactivar estudiante */}
            <SigiConfirmModal
                open={Boolean(reactivando)}
                onClose={() => setReactivando(null)}
                onConfirm={ejecutarReactivacion}
                loading={procesandoReactivacion}
                tone="info"
                title="Reactivar matrícula del estudiante"
                confirmLabel="Sí, reactivar estudiante"
                description={
                    reactivando ? (
                        <span>
                            <strong>{reactivando.nombre_completo}</strong> volverá a estado <strong>Matriculado</strong> en el año{' '}
                            {anioSeleccionado.anio} y reaparecerá en las listas activas.
                        </span>
                    ) : undefined
                }
            >
                <SigiInput
                    label="Motivo de reactivación (opcional)"
                    value={motivoReactivacion}
                    onChange={(e) => setMotivoReactivacion(e.target.value)}
                    placeholder="Ej. Corrección de registro / retorno autorizado..."
                />
            </SigiConfirmModal>
        </SigiLayout>
    );
}
