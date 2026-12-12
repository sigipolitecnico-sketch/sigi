import {
    ModuloClave,
    SigiAlert,
    SigiButton,
    SigiCodeBadge,
    SigiConfirmModal,
    SigiEmptyRow,
    SigiInput,
    SigiLayout,
    SigiModal,
    SigiPageHeader,
    SigiSelect,
    SigiStatusText,
    SigiTable,
    SigiTd,
    SigiTextarea,
    SigiTh,
    SigiThead,
} from '@/components/sigi';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import {
    AnioEscolarResumen,
    AsignacionJefeItem,
    JefeElegibleItem,
    SeccionAdministracionClave,
    TallerAdminItem,
} from '@/modules/Administracion/types/administracion';
import { router, useForm } from '@inertiajs/react';
import { CalendarOff, Edit3, Lock, Plus, Power, RotateCcw, UserCheck } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface IndexTalleresProps {
    moduloActual: ModuloClave;
    seccionActiva: SeccionAdministracionClave;
    talleres: TallerAdminItem[];
    aniosEscolares: AnioEscolarResumen[];
    anioAsignacion: AnioEscolarResumen | null;
    asignacionesVigentes: AsignacionJefeItem[];
    historialAsignaciones: AsignacionJefeItem[];
    jefesElegibles: JefeElegibleItem[];
}

export default function IndexTalleres({
    moduloActual,
    talleres,
    aniosEscolares,
    anioAsignacion,
    asignacionesVigentes,
    historialAsignaciones,
    jefesElegibles,
}: IndexTalleresProps) {
    const { can } = useSigiPermisos();
    const puedeCatalogo = can('administracion.talleres.catalogo');
    const puedeJefes = can('administracion.jefes.asignar');

    const [modalTaller, setModalTaller] = useState<'crear' | TallerAdminItem | null>(null);
    const [tallerAlternarEstado, setTallerAlternarEstado] = useState<TallerAdminItem | null>(null);
    const [cambiandoEstadoTaller, setCambiandoEstadoTaller] = useState(false);
    const [modalAsignar, setModalAsignar] = useState<{ tallerId?: number } | null>(null);
    const [asignacionAFinalizar, setAsignacionAFinalizar] = useState<AsignacionJefeItem | null>(null);

    const talleresActivos = talleres.filter((t) => t.activo);
    const anioCerrado = anioAsignacion?.estado === 'cerrado';

    const formTaller = useForm<{ codigo: string; nombre: string; activo: boolean }>({
        codigo: '',
        nombre: '',
        activo: true,
    });

    const formAsignar = useForm<{
        taller_id: number | '';
        usuario_id: number | '';
        fecha_inicio: string;
        motivo: string;
    }>({
        taller_id: talleresActivos[0]?.id ?? '',
        usuario_id: jefesElegibles[0]?.usuario_id ?? '',
        fecha_inicio: new Date().toISOString().slice(0, 10),
        motivo: '',
    });

    const formFinalizar = useForm<{ fecha_fin: string; motivo: string }>({
        fecha_fin: new Date().toISOString().slice(0, 10),
        motivo: '',
    });

    const abrirCrearTaller = () => {
        setModalTaller('crear');
        formTaller.setData({ codigo: '', nombre: '', activo: true });
        formTaller.clearErrors();
    };

    const abrirEditarTaller = (t: TallerAdminItem) => {
        setModalTaller(t);
        formTaller.setData({ codigo: t.codigo, nombre: t.nombre, activo: t.activo });
        formTaller.clearErrors();
    };

    const submitTaller = (e: FormEvent) => {
        e.preventDefault();
        if (modalTaller === 'crear') {
            formTaller.post(route('administracion.talleres.store'), {
                preserveScroll: true,
                onSuccess: () => setModalTaller(null),
            });
        } else if (modalTaller !== null) {
            formTaller.put(route('administracion.talleres.update', modalTaller.id), {
                preserveScroll: true,
                onSuccess: () => setModalTaller(null),
            });
        }
    };

    const ejecutarAlternarEstadoTaller = () => {
        if (!tallerAlternarEstado) return;
        setCambiandoEstadoTaller(true);
        router.post(
            route('administracion.talleres.estado', tallerAlternarEstado.id),
            { activo: !tallerAlternarEstado.activo },
            {
                preserveScroll: true,
                onSuccess: () => setTallerAlternarEstado(null),
                onFinish: () => setCambiandoEstadoTaller(false),
            },
        );
    };

    const cambiarAnioConsulta = (id: string) => {
        router.get(route('administracion.talleres.index'), { anio_id: Number(id) }, { preserveState: true, preserveScroll: true });
    };

    const abrirModalAsignar = (tallerPreseleccionado?: number) => {
        setModalAsignar({ tallerId: tallerPreseleccionado });
        formAsignar.setData({
            taller_id: tallerPreseleccionado ?? talleresActivos[0]?.id ?? '',
            usuario_id: jefesElegibles[0]?.usuario_id ?? '',
            fecha_inicio: new Date().toISOString().slice(0, 10),
            motivo: '',
        });
        formAsignar.clearErrors();
    };

    const submitAsignarJefe = (e: FormEvent) => {
        e.preventDefault();
        if (!anioAsignacion) return;
        formAsignar.post(route('administracion.jefes.store', anioAsignacion.id), {
            preserveScroll: true,
            onSuccess: () => setModalAsignar(null),
        });
    };

    const ejecutarFinalizarAsignacion = () => {
        if (!anioAsignacion || !asignacionAFinalizar) return;
        formFinalizar.post(route('administracion.jefes.finalizar', [anioAsignacion.id, asignacionAFinalizar.id]), {
            preserveScroll: true,
            onSuccess: () => {
                setAsignacionAFinalizar(null);
                formFinalizar.reset();
            },
        });
    };

    return (
        <SigiLayout title="Catálogo de Talleres" moduloActual={moduloActual} esModuloAnual={false}>
            <SigiPageHeader
                backHref={route('administracion.index')}
                backLabel="Administración"
                title="Catálogo de Talleres"
                actions={
                    puedeCatalogo ? (
                        <SigiButton variant="primary" icon={Plus} onClick={abrirCrearTaller}>
                            Nuevo taller
                        </SigiButton>
                    ) : undefined
                }
            />

            {/* 1. Catalogo de Talleres */}
            <section className="space-y-3">
                <h2 className="text-ink text-[16px] font-semibold tracking-tight">Talleres Técnicos</h2>

                <SigiTable>
                    <SigiThead>
                        <tr>
                            <SigiTh>Código</SigiTh>
                            <SigiTh>Nombre del taller</SigiTh>
                            <SigiTh>Asignaciones registradas</SigiTh>
                            <SigiTh>Estado</SigiTh>
                            {puedeCatalogo && <SigiTh className="text-right">Acciones</SigiTh>}
                        </tr>
                    </SigiThead>
                    <tbody>
                        {talleres.length === 0 ? (
                            <SigiEmptyRow colSpan={puedeCatalogo ? 5 : 4}>No se han registrado talleres en el catálogo.</SigiEmptyRow>
                        ) : (
                            talleres.map((t) => (
                                <tr key={t.id} className="hover:bg-tint/50">
                                    <SigiTd>
                                        <SigiCodeBadge>{t.codigo}</SigiCodeBadge>
                                    </SigiTd>
                                    <SigiTd className="text-ink font-medium">{t.nombre}</SigiTd>
                                    <SigiTd className="text-mute">{t.asignaciones_historicas_count} periodo(s) asignados</SigiTd>
                                    <SigiTd>
                                        <SigiStatusText tone={t.activo ? 'ok' : 'neutral'}>{t.activo ? 'Activo' : 'Inactivo'}</SigiStatusText>
                                    </SigiTd>
                                    {puedeCatalogo && (
                                        <SigiTd className="text-right">
                                            <div className="inline-flex items-center justify-end gap-1">
                                                <SigiButton variant="ghost" icon={Edit3} onClick={() => abrirEditarTaller(t)}>
                                                    Renombrar
                                                </SigiButton>
                                                <SigiButton
                                                    variant="ghost"
                                                    icon={t.activo ? Power : RotateCcw}
                                                    onClick={() => setTallerAlternarEstado(t)}
                                                >
                                                    {t.activo ? 'Desactivar' : 'Activar'}
                                                </SigiButton>
                                            </div>
                                        </SigiTd>
                                    )}
                                </tr>
                            ))
                        )}
                    </tbody>
                </SigiTable>
            </section>

            {/* 2. Asignacion Anual de Jefes de Taller */}
            <section className="space-y-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <h2 className="text-ink text-[16px] font-semibold tracking-tight">Jefes de Taller · Año {anioAsignacion?.anio ?? '—'}</h2>

                    <div className="flex flex-wrap items-end gap-2">
                        {aniosEscolares.length > 0 && (
                            <div className="w-52">
                                <SigiSelect
                                    label="Año escolar"
                                    value={anioAsignacion?.id ?? ''}
                                    onChange={(e) => cambiarAnioConsulta(e.target.value)}
                                    options={aniosEscolares.map((a) => ({
                                        value: a.id,
                                        label: `${a.anio} (${a.estado})`,
                                    }))}
                                />
                            </div>
                        )}
                        {puedeJefes && anioAsignacion && !anioCerrado && (
                            <SigiButton
                                variant="secondary"
                                icon={UserCheck}
                                onClick={() => abrirModalAsignar()}
                                disabled={jefesElegibles.length === 0 || talleresActivos.length === 0}
                            >
                                Asignar Jefe
                            </SigiButton>
                        )}
                    </div>
                </div>

                {anioCerrado && (
                    <SigiAlert tone="pendiente" icon={Lock} title={`Año ${anioAsignacion?.anio} cerrado`}>
                        Las asignaciones de Jefes de Taller de un año cerrado son de solo lectura.
                    </SigiAlert>
                )}

                {jefesElegibles.length === 0 && !anioCerrado && (
                    <SigiAlert tone="info">
                        No hay usuarios activos con el rol <SigiCodeBadge>jefe_taller</SigiCodeBadge>. Asígnelo primero en{' '}
                        <strong>Usuarios y Roles</strong>.
                    </SigiAlert>
                )}

                <SigiTable>
                    <SigiThead>
                        <tr>
                            <SigiTh>Taller</SigiTh>
                            <SigiTh>Jefe de Taller vigente</SigiTh>
                            <SigiTh>Desde</SigiTh>
                            <SigiTh>Observación</SigiTh>
                            {puedeJefes && !anioCerrado && <SigiTh className="text-right">Acciones</SigiTh>}
                        </tr>
                    </SigiThead>
                    <tbody>
                        {asignacionesVigentes.length === 0 ? (
                            <SigiEmptyRow colSpan={puedeJefes && !anioCerrado ? 5 : 4}>
                                Ningún taller tiene Jefe vigente asignado en el año {anioAsignacion?.anio ?? ''}.
                            </SigiEmptyRow>
                        ) : (
                            asignacionesVigentes.map((asig) => (
                                <tr key={asig.id} className="hover:bg-tint/50">
                                    <SigiTd>
                                        <div className="flex items-center gap-2">
                                            <SigiCodeBadge>{asig.taller_codigo}</SigiCodeBadge>
                                            <span className="text-ink font-medium">{asig.taller_nombre}</span>
                                        </div>
                                    </SigiTd>
                                    <SigiTd>
                                        <p className="text-ink font-medium">{asig.jefe_nombre}</p>
                                        <p className="text-mute mt-0.5 text-[12px]">
                                            Usuario: <span className="font-mono">{asig.usuario_login}</span>
                                            {asig.jefe_dni && ` · DNI ${asig.jefe_dni}`}
                                        </p>
                                    </SigiTd>
                                    <SigiTd className="text-mute font-mono text-[13px]">{asig.fecha_inicio ?? '—'}</SigiTd>
                                    <SigiTd className="text-mute text-[13px]">{asig.motivo ?? '—'}</SigiTd>
                                    {puedeJefes && !anioCerrado && (
                                        <SigiTd className="text-right">
                                            <div className="inline-flex items-center justify-end gap-1">
                                                <SigiButton variant="ghost" icon={UserCheck} onClick={() => abrirModalAsignar(asig.taller_id)}>
                                                    Reasignar
                                                </SigiButton>
                                                <SigiButton
                                                    variant="ghost"
                                                    icon={CalendarOff}
                                                    onClick={() => {
                                                        setAsignacionAFinalizar(asig);
                                                        formFinalizar.setData({
                                                            fecha_fin: new Date().toISOString().slice(0, 10),
                                                            motivo: '',
                                                        });
                                                    }}
                                                >
                                                    Finalizar
                                                </SigiButton>
                                            </div>
                                        </SigiTd>
                                    )}
                                </tr>
                            ))
                        )}
                    </tbody>
                </SigiTable>

                {historialAsignaciones.length > 0 && (
                    <div className="space-y-2 pt-2">
                        <h3 className="text-mute text-[14px] font-medium">Asignaciones cerradas en el año {anioAsignacion?.anio}</h3>
                        <SigiTable>
                            <SigiThead>
                                <tr>
                                    <SigiTh>Taller</SigiTh>
                                    <SigiTh>Jefe anterior</SigiTh>
                                    <SigiTh>Periodo</SigiTh>
                                    <SigiTh>Motivo / Nota</SigiTh>
                                </tr>
                            </SigiThead>
                            <tbody>
                                {historialAsignaciones.map((h) => (
                                    <tr key={h.id} className="hover:bg-tint/50">
                                        <SigiTd>
                                            <SigiCodeBadge>{h.taller_codigo}</SigiCodeBadge> <span className="text-ink ml-1">{h.taller_nombre}</span>
                                        </SigiTd>
                                        <SigiTd>{h.jefe_nombre}</SigiTd>
                                        <SigiTd className="text-mute font-mono text-[12px]">
                                            {h.fecha_inicio} → {h.fecha_fin}
                                        </SigiTd>
                                        <SigiTd className="text-mute text-[13px]">{h.motivo ?? '—'}</SigiTd>
                                    </tr>
                                ))}
                            </tbody>
                        </SigiTable>
                    </div>
                )}
            </section>

            {/* Modal Crear/Editar Taller */}
            <SigiModal
                open={modalTaller !== null}
                onClose={() => setModalTaller(null)}
                title={modalTaller === 'crear' ? 'Registrar taller técnico' : 'Actualizar taller del catálogo'}
                footer={
                    <>
                        <SigiButton variant="secondary" onClick={() => setModalTaller(null)}>
                            Cancelar
                        </SigiButton>
                        <SigiButton type="submit" form="form-taller" loading={formTaller.processing}>
                            Guardar taller
                        </SigiButton>
                    </>
                }
            >
                <form id="form-taller" onSubmit={submitTaller} className="space-y-4">
                    <SigiInput
                        label="Código institucional único *"
                        mono
                        placeholder="Ej. ELEC, CARP, COMP"
                        value={formTaller.data.codigo}
                        onChange={(e) => formTaller.setData('codigo', e.target.value.toUpperCase())}
                        error={formTaller.errors.codigo}
                        required
                    />
                    <SigiInput
                        label="Nombre oficial de la especialidad / taller *"
                        placeholder="Ej. Computación e Informática"
                        value={formTaller.data.nombre}
                        onChange={(e) => formTaller.setData('nombre', e.target.value)}
                        error={formTaller.errors.nombre}
                        required
                    />
                </form>
            </SigiModal>

            {/* Confirmacion Activar/Desactivar Taller */}
            <SigiConfirmModal
                open={tallerAlternarEstado !== null}
                onClose={() => setTallerAlternarEstado(null)}
                onConfirm={ejecutarAlternarEstadoTaller}
                loading={cambiandoEstadoTaller}
                tone={tallerAlternarEstado?.activo ? 'warning' : 'ok'}
                icon={tallerAlternarEstado?.activo ? Power : RotateCcw}
                title={
                    tallerAlternarEstado?.activo
                        ? `Desactivar taller ${tallerAlternarEstado.nombre}`
                        : `Activar taller ${tallerAlternarEstado?.nombre ?? ''}`
                }
                confirmLabel={tallerAlternarEstado?.activo ? 'Sí, desactivar' : 'Sí, activar'}
                description={
                    tallerAlternarEstado?.activo
                        ? 'El taller dejará de ofrecerse para nuevas asignaciones conservando todo su historial de años anteriores.'
                        : 'El taller volverá a estar disponible en el catálogo activo.'
                }
            />

            {/* Modal Asignar/Reasignar Jefe */}
            <SigiModal
                open={modalAsignar !== null}
                onClose={() => setModalAsignar(null)}
                title={`Asignar Jefe de Taller · Año ${anioAsignacion?.anio ?? ''}`}
                footer={
                    <>
                        <SigiButton variant="secondary" onClick={() => setModalAsignar(null)}>
                            Cancelar
                        </SigiButton>
                        <SigiButton type="submit" form="form-asignar-jefe" icon={UserCheck} loading={formAsignar.processing}>
                            Guardar asignación
                        </SigiButton>
                    </>
                }
            >
                <form id="form-asignar-jefe" onSubmit={submitAsignarJefe} className="space-y-4">
                    <SigiSelect
                        label="Taller activo *"
                        value={formAsignar.data.taller_id}
                        onChange={(e) => formAsignar.setData('taller_id', Number(e.target.value))}
                        options={talleresActivos.map((t) => ({
                            value: t.id,
                            label: `${t.codigo} · ${t.nombre}`,
                        }))}
                        error={formAsignar.errors.taller_id}
                    />
                    <SigiSelect
                        label="Usuario con rol Jefe de Taller *"
                        value={formAsignar.data.usuario_id}
                        onChange={(e) => formAsignar.setData('usuario_id', Number(e.target.value))}
                        options={jefesElegibles.map((j) => ({
                            value: j.usuario_id,
                            label: `${j.nombre_completo} (${j.usuario})`,
                        }))}
                        error={formAsignar.errors.usuario_id}
                    />
                    <SigiInput
                        label="Fecha de inicio de funciones *"
                        type="date"
                        value={formAsignar.data.fecha_inicio}
                        onChange={(e) => formAsignar.setData('fecha_inicio', e.target.value)}
                        error={formAsignar.errors.fecha_inicio}
                        required
                    />
                    <SigiTextarea
                        label="Motivo o referencia (opcional)"
                        rows={2}
                        placeholder="Ej. Cuadro de distribución de horas..."
                        value={formAsignar.data.motivo}
                        onChange={(e) => formAsignar.setData('motivo', e.target.value)}
                        error={formAsignar.errors.motivo}
                    />
                </form>
            </SigiModal>

            {/* Confirmacion Finalizar Asignacion */}
            <SigiConfirmModal
                open={asignacionAFinalizar !== null}
                onClose={() => setAsignacionAFinalizar(null)}
                onConfirm={ejecutarFinalizarAsignacion}
                loading={formFinalizar.processing}
                tone="warning"
                icon={CalendarOff}
                title="Finalizar asignación vigente"
                confirmLabel="Sí, finalizar periodo"
                description={
                    asignacionAFinalizar ? (
                        <span>
                            Se cerrará el periodo de <strong>{asignacionAFinalizar.jefe_nombre}</strong> a cargo de{' '}
                            <strong>{asignacionAFinalizar.taller_nombre}</strong>.
                        </span>
                    ) : undefined
                }
            >
                <div className="space-y-3">
                    <SigiInput
                        label="Fecha de fin *"
                        type="date"
                        value={formFinalizar.data.fecha_fin}
                        onChange={(e) => formFinalizar.setData('fecha_fin', e.target.value)}
                        error={formFinalizar.errors.fecha_fin}
                        required
                    />
                    <SigiTextarea
                        label="Motivo de conclusión (opcional)"
                        rows={2}
                        value={formFinalizar.data.motivo}
                        onChange={(e) => formFinalizar.setData('motivo', e.target.value)}
                        error={formFinalizar.errors.motivo}
                    />
                </div>
            </SigiConfirmModal>
        </SigiLayout>
    );
}
