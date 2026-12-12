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
import { AnioEscolarResumen, GradoItem, SeccionAdministracionClave, SeccionItem } from '@/modules/Administracion/types/administracion';
import { router, useForm } from '@inertiajs/react';
import { CheckCircle2, Edit3, Layers, Lock, Play, Plus } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface IndexEstructuraProps {
    moduloActual: ModuloClave;
    seccionActiva: SeccionAdministracionClave;
    aniosEscolares: AnioEscolarResumen[];
    anioEstructura: AnioEscolarResumen | null;
    grados: GradoItem[];
    secciones: SeccionItem[];
}

export default function IndexEstructura({ moduloActual, aniosEscolares, anioEstructura, grados, secciones }: IndexEstructuraProps) {
    const { can } = useSigiPermisos();
    const puedeAnios = can('administracion.anios.gestionar');
    const puedeEstructura = can('administracion.estructura.gestionar');

    const [modalPlanificar, setModalPlanificar] = useState(false);
    const [anioAActivar, setAnioAActivar] = useState<AnioEscolarResumen | null>(null);
    const [activandoAnio, setActivandoAnio] = useState(false);
    const [anioACerrar, setAnioACerrar] = useState<AnioEscolarResumen | null>(null);
    const [gradoEnEdicion, setGradoEnEdicion] = useState<GradoItem | null>(null);
    const [seccionEnEdicion, setSeccionEnEdicion] = useState<SeccionItem | null>(null);

    const anioActivoActual = aniosEscolares.find((a) => a.estado === 'activo') ?? null;
    const hayAnioActivo = anioActivoActual !== null;
    const anioSeleccionadoCerrado = anioEstructura?.estado === 'cerrado';
    const anioMaximoRegistrado = aniosEscolares.reduce((max, a) => Math.max(max, a.anio), 0);

    const puedeCerrarseAnio = (a: AnioEscolarResumen): boolean => {
        if (a.estado === 'activo') {
            return true;
        }
        if (a.estado === 'planificado') {
            return anioActivoActual !== null ? a.anio < anioActivoActual.anio : a.anio < anioMaximoRegistrado;
        }
        return false;
    };

    const formPlanificar = useForm<{
        anio: string;
        fecha_apertura: string;
        generar_secciones_base: boolean;
    }>({
        anio: String(aniosEscolares[0]?.anio ? aniosEscolares[0].anio + 1 : new Date().getFullYear()),
        fecha_apertura: '',
        generar_secciones_base: true,
    });

    const formCerrar = useForm<{ fecha_cierre: string; motivo: string }>({
        fecha_cierre: new Date().toISOString().slice(0, 10),
        motivo: '',
    });

    const formGrado = useForm<{ nombre: string; activo: boolean }>({
        nombre: '',
        activo: true,
    });

    const formNuevaSeccion = useForm<{ grado_id: number | ''; letra: string }>({
        grado_id: grados[0]?.id ?? '',
        letra: 'A',
    });

    const formLote = useForm<{ letra_hasta: string }>({
        letra_hasta: 'G',
    });

    const formEditarSeccion = useForm<{ letra: string; activo: boolean }>({
        letra: '',
        activo: true,
    });

    const cambiarAnioConsulta = (nuevoAnioId: string) => {
        router.get(route('administracion.estructura.index'), { anio_id: Number(nuevoAnioId) }, { preserveState: true, preserveScroll: true });
    };

    const submitPlanificar = (e: FormEvent) => {
        e.preventDefault();
        formPlanificar.post(route('administracion.anios.store'), {
            preserveScroll: true,
            onSuccess: () => setModalPlanificar(false),
        });
    };

    const ejecutarActivarAnio = () => {
        if (!anioAActivar) return;
        setActivandoAnio(true);
        router.post(
            route('administracion.anios.activar', anioAActivar.id),
            {},
            {
                preserveScroll: true,
                onSuccess: () => setAnioAActivar(null),
                onFinish: () => setActivandoAnio(false),
            },
        );
    };

    const ejecutarCerrarAnio = () => {
        if (!anioACerrar) return;
        formCerrar.post(route('administracion.anios.cerrar', anioACerrar.id), {
            preserveScroll: true,
            onSuccess: () => {
                setAnioACerrar(null);
                formCerrar.reset();
            },
        });
    };

    const abrirEditarGrado = (g: GradoItem) => {
        setGradoEnEdicion(g);
        formGrado.setData({ nombre: g.nombre, activo: g.activo });
        formGrado.clearErrors();
    };

    const submitGrado = (e: FormEvent) => {
        e.preventDefault();
        if (!gradoEnEdicion) return;
        formGrado.put(route('administracion.grados.update', gradoEnEdicion.id), {
            preserveScroll: true,
            onSuccess: () => setGradoEnEdicion(null),
        });
    };

    const submitCrearSeccion = (e: FormEvent) => {
        e.preventDefault();
        if (!anioEstructura) return;
        formNuevaSeccion.post(route('administracion.secciones.store', anioEstructura.id), {
            preserveScroll: true,
            onSuccess: () => formNuevaSeccion.setData('letra', ''),
        });
    };

    const submitGenerarLote = (e: FormEvent) => {
        e.preventDefault();
        if (!anioEstructura) return;
        formLote.post(route('administracion.secciones.lote', anioEstructura.id), {
            preserveScroll: true,
        });
    };

    const abrirEditarSeccion = (s: SeccionItem) => {
        setSeccionEnEdicion(s);
        formEditarSeccion.setData({ letra: s.letra, activo: s.activo });
        formEditarSeccion.clearErrors();
    };

    const submitEditarSeccion = (e: FormEvent) => {
        e.preventDefault();
        if (!anioEstructura || !seccionEnEdicion) return;
        formEditarSeccion.put(route('administracion.secciones.update', [anioEstructura.id, seccionEnEdicion.id]), {
            preserveScroll: true,
            onSuccess: () => setSeccionEnEdicion(null),
        });
    };

    return (
        <SigiLayout title="Años y Estructura" moduloActual={moduloActual} esModuloAnual={false}>
            <SigiPageHeader
                backHref={route('administracion.index')}
                backLabel="Administración"
                title="Años y Estructura"
                actions={
                    puedeAnios ? (
                        <SigiButton variant="primary" icon={Plus} onClick={() => setModalPlanificar(true)}>
                            Planificar año escolar
                        </SigiButton>
                    ) : undefined
                }
            />

            {/* 1. Ciclo de Anios Escolares */}
            <section className="space-y-3">
                <h2 className="text-ink text-[16px] font-semibold tracking-tight">Años Escolares</h2>

                <SigiTable>
                    <SigiThead>
                        <tr>
                            <SigiTh>Año</SigiTh>
                            <SigiTh>Estado</SigiTh>
                            <SigiTh>Apertura / Cierre</SigiTh>
                            <SigiTh>Estructura anual</SigiTh>
                            {puedeAnios && <SigiTh className="text-right">Acciones</SigiTh>}
                        </tr>
                    </SigiThead>
                    <tbody>
                        {aniosEscolares.length === 0 ? (
                            <SigiEmptyRow colSpan={puedeAnios ? 5 : 4}>No existen años escolares registrados.</SigiEmptyRow>
                        ) : (
                            aniosEscolares.map((a) => (
                                <tr key={a.id} className="hover:bg-tint/50">
                                    <SigiTd>
                                        <span className="text-ink font-mono text-[15px] font-semibold">{a.anio}</span>
                                    </SigiTd>
                                    <SigiTd>
                                        {a.estado === 'activo' && <SigiStatusText tone="ok">Activo</SigiStatusText>}
                                        {a.estado === 'planificado' && <SigiStatusText tone="pendiente">Planificado</SigiStatusText>}
                                        {a.estado === 'cerrado' && <SigiStatusText tone="neutral">Cerrado</SigiStatusText>}
                                    </SigiTd>
                                    <SigiTd className="text-mute text-[13px]">
                                        <p>Apertura: {a.fecha_apertura ?? '—'}</p>
                                        {a.fecha_cierre && <p>Cierre: {a.fecha_cierre}</p>}
                                    </SigiTd>
                                    <SigiTd className="text-mute text-[13px]">
                                        {a.secciones_activas_count} secciones activas · {a.jefes_vigentes_count} talleres con Jefe
                                    </SigiTd>
                                    {puedeAnios && (
                                        <SigiTd className="text-right">
                                            <div className="inline-flex flex-wrap items-center justify-end gap-1.5">
                                                {a.estado === 'planificado' && (
                                                    <SigiButton
                                                        variant="secondary"
                                                        icon={Play}
                                                        disabled={hayAnioActivo}
                                                        title={
                                                            hayAnioActivo
                                                                ? 'Cierre primero el año activo actual antes de activar este periodo'
                                                                : 'Activar como año vigente'
                                                        }
                                                        onClick={() => setAnioAActivar(a)}
                                                    >
                                                        Activar
                                                    </SigiButton>
                                                )}
                                                {puedeCerrarseAnio(a) && (
                                                    <SigiButton variant="danger" icon={Lock} onClick={() => setAnioACerrar(a)}>
                                                        Cerrar año
                                                    </SigiButton>
                                                )}
                                                <SigiButton variant="ghost" onClick={() => cambiarAnioConsulta(String(a.id))}>
                                                    Secciones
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

            {/* 2. Catalogo de Grados (1ro a 5to) */}
            <section className="space-y-3">
                <h2 className="text-ink text-[16px] font-semibold tracking-tight">Grados (1.º a 5.º)</h2>

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    {grados.map((g) => (
                        <div key={g.id} className="border-line bg-surface flex items-center justify-between rounded-xl border px-4 py-3">
                            <div>
                                <div className="flex items-center gap-2">
                                    <SigiCodeBadge>{g.numero}.º</SigiCodeBadge>
                                    <span className="text-ink font-medium">{g.nombre}</span>
                                </div>
                                <div className="mt-1">
                                    <SigiStatusText tone={g.activo ? 'ok' : 'neutral'}>{g.activo ? 'Activo' : 'Inactivo'}</SigiStatusText>
                                </div>
                            </div>
                            {puedeEstructura && <SigiButton variant="ghost" icon={Edit3} onClick={() => abrirEditarGrado(g)} title="Editar grado" />}
                        </div>
                    ))}
                </div>
            </section>

            {/* 3. Secciones configurables por Anio */}
            <section className="space-y-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <h2 className="text-ink text-[16px] font-semibold tracking-tight">Secciones · Año {anioEstructura?.anio ?? '—'}</h2>

                    {aniosEscolares.length > 0 && (
                        <div className="w-full sm:w-56">
                            <SigiSelect
                                label="Año en consulta"
                                value={anioEstructura?.id ?? ''}
                                onChange={(e) => cambiarAnioConsulta(e.target.value)}
                                options={aniosEscolares.map((a) => ({
                                    value: a.id,
                                    label: `${a.anio} (${a.estado})`,
                                }))}
                            />
                        </div>
                    )}
                </div>

                {anioSeleccionadoCerrado && (
                    <SigiAlert tone="pendiente" icon={Lock} title={`Año ${anioEstructura?.anio} cerrado`}>
                        Las secciones de un año escolar cerrado son de solo lectura.
                    </SigiAlert>
                )}

                {puedeEstructura && anioEstructura && !anioSeleccionadoCerrado && (
                    <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                        <form onSubmit={submitCrearSeccion} className="border-line bg-surface flex flex-wrap items-end gap-3 rounded-xl border p-4">
                            <div className="min-w-[140px] flex-1">
                                <SigiSelect
                                    label="Grado"
                                    value={formNuevaSeccion.data.grado_id}
                                    onChange={(e) => formNuevaSeccion.setData('grado_id', Number(e.target.value))}
                                    options={grados.map((g) => ({
                                        value: g.id,
                                        label: `${g.nombre} (${g.numero}.º)`,
                                    }))}
                                    error={formNuevaSeccion.errors.grado_id}
                                />
                            </div>
                            <div className="w-24">
                                <SigiInput
                                    label="Letra (A–Z)"
                                    mono
                                    maxLength={1}
                                    value={formNuevaSeccion.data.letra}
                                    onChange={(e) => formNuevaSeccion.setData('letra', e.target.value.toUpperCase())}
                                    error={formNuevaSeccion.errors.letra}
                                    required
                                />
                            </div>
                            <SigiButton type="submit" variant="primary" icon={Plus} loading={formNuevaSeccion.processing}>
                                Agregar sección
                            </SigiButton>
                        </form>

                        <form onSubmit={submitGenerarLote} className="border-line bg-surface flex flex-wrap items-end gap-3 rounded-xl border p-4">
                            <div className="flex-1">
                                <SigiSelect
                                    label="Habilitar rango A hasta letra en 1.º–5.º"
                                    value={formLote.data.letra_hasta}
                                    onChange={(e) => formLote.setData('letra_hasta', e.target.value)}
                                    options={['D', 'E', 'F', 'G', 'H', 'I', 'J'].map((l) => ({
                                        value: l,
                                        label: `Secciones A hasta ${l}`,
                                    }))}
                                    error={formLote.errors.letra_hasta}
                                />
                            </div>
                            <SigiButton type="submit" variant="secondary" icon={Layers} loading={formLote.processing}>
                                Generar lote
                            </SigiButton>
                        </form>
                    </div>
                )}

                <div className="space-y-3">
                    {grados.map((g) => {
                        const delGrado = secciones.filter((s) => s.grado_id === g.id);
                        return (
                            <div key={g.id} className="border-line bg-surface rounded-xl border p-4">
                                <div className="border-line flex items-center justify-between border-b pb-2.5">
                                    <div className="flex items-center gap-2">
                                        <SigiCodeBadge>{g.nombre}</SigiCodeBadge>
                                        <span className="text-mute text-[13px]">
                                            {delGrado.filter((s) => s.activo).length} activa(s) de {delGrado.length}
                                        </span>
                                    </div>
                                </div>

                                {delGrado.length === 0 ? (
                                    <p className="text-mute pt-3 text-[13px]">Sin secciones configuradas para este grado.</p>
                                ) : (
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        {delGrado.map((sec) => (
                                            <div
                                                key={sec.id}
                                                className="border-line bg-page inline-flex items-center gap-2 rounded-lg border px-3 py-1.5"
                                            >
                                                <SigiCodeBadge>{sec.letra}</SigiCodeBadge>
                                                <SigiStatusText tone={sec.activo ? 'ok' : 'neutral'}>
                                                    {sec.activo ? 'Activa' : 'Inactiva'}
                                                </SigiStatusText>
                                                {puedeEstructura && !anioSeleccionadoCerrado && (
                                                    <button
                                                        type="button"
                                                        onClick={() => abrirEditarSeccion(sec)}
                                                        className="text-mute hover:bg-tint hover:text-ink rounded-md p-1"
                                                        title={`Editar sección ${g.nombre} ${sec.letra}`}
                                                    >
                                                        <Edit3 size={15} strokeWidth={1.6} />
                                                    </button>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>
            </section>

            {/* Modal Planificar Anio */}
            <SigiModal
                open={modalPlanificar}
                onClose={() => setModalPlanificar(false)}
                title="Planificar nuevo año escolar"
                footer={
                    <>
                        <SigiButton variant="secondary" onClick={() => setModalPlanificar(false)}>
                            Cancelar
                        </SigiButton>
                        <SigiButton type="submit" form="form-planificar-anio" icon={CheckCircle2} loading={formPlanificar.processing}>
                            Guardar año
                        </SigiButton>
                    </>
                }
            >
                <form id="form-planificar-anio" onSubmit={submitPlanificar} className="space-y-4">
                    <SigiInput
                        label="Año escolar (2000–2100) *"
                        type="number"
                        mono
                        min={2000}
                        max={2100}
                        value={formPlanificar.data.anio}
                        onChange={(e) => formPlanificar.setData('anio', e.target.value)}
                        error={formPlanificar.errors.anio}
                        required
                    />
                    <SigiInput
                        label="Fecha estimada de apertura (opcional)"
                        type="date"
                        value={formPlanificar.data.fecha_apertura}
                        onChange={(e) => formPlanificar.setData('fecha_apertura', e.target.value)}
                        error={formPlanificar.errors.fecha_apertura}
                    />
                    <label className="border-line bg-page text-ink flex cursor-pointer items-center gap-2.5 rounded-lg border px-3 py-2.5 text-[13px]">
                        <input
                            type="checkbox"
                            checked={formPlanificar.data.generar_secciones_base}
                            onChange={(e) => formPlanificar.setData('generar_secciones_base', e.target.checked)}
                            className="accent-wine"
                        />
                        <span>Crear automáticamente secciones iniciales A–G en 1.º a 5.º</span>
                    </label>
                </form>
            </SigiModal>

            {/* Confirmacion Activar Anio */}
            <SigiConfirmModal
                open={anioAActivar !== null}
                onClose={() => setAnioAActivar(null)}
                onConfirm={ejecutarActivarAnio}
                loading={activandoAnio}
                tone="info"
                icon={Play}
                title={`Activar año escolar ${anioAActivar?.anio ?? ''}`}
                confirmLabel="Sí, activar año"
                description={
                    anioAActivar ? (
                        <span>
                            El año <strong>{anioAActivar.anio}</strong> pasará a ser el único periodo activo para matrículas y gestión de talleres.
                        </span>
                    ) : undefined
                }
            />

            {/* Confirmacion Cerrar Anio (accion critica irreversible) */}
            <SigiConfirmModal
                open={anioACerrar !== null}
                onClose={() => setAnioACerrar(null)}
                onConfirm={ejecutarCerrarAnio}
                loading={formCerrar.processing}
                tone="danger"
                icon={Lock}
                title={`Cerrar definitivamente el año ${anioACerrar?.anio ?? ''}`}
                confirmLabel="Sí, cerrar año escolar"
                description="Al cerrar el año escolar quedará en modo solo lectura permanente en todos los módulos anuales (excepto regularización de deuda por la Subdirectora de Talleres)."
            >
                <div className="space-y-3">
                    <SigiInput
                        label="Fecha oficial de cierre *"
                        type="date"
                        value={formCerrar.data.fecha_cierre}
                        onChange={(e) => formCerrar.setData('fecha_cierre', e.target.value)}
                        error={formCerrar.errors.fecha_cierre}
                        required
                    />
                    <SigiTextarea
                        label="Observación o resolución de cierre (opcional)"
                        rows={2}
                        placeholder="Ej. Clausura del año académico..."
                        value={formCerrar.data.motivo}
                        onChange={(e) => formCerrar.setData('motivo', e.target.value)}
                        error={formCerrar.errors.motivo}
                    />
                </div>
            </SigiConfirmModal>

            {/* Modal Editar Grado */}
            <SigiModal
                open={gradoEnEdicion !== null}
                onClose={() => setGradoEnEdicion(null)}
                title={`Editar grado ${gradoEnEdicion?.numero ?? ''}.º`}
                footer={
                    <>
                        <SigiButton variant="secondary" onClick={() => setGradoEnEdicion(null)}>
                            Cancelar
                        </SigiButton>
                        <SigiButton type="submit" form="form-editar-grado" loading={formGrado.processing}>
                            Guardar cambios
                        </SigiButton>
                    </>
                }
            >
                <form id="form-editar-grado" onSubmit={submitGrado} className="space-y-4">
                    <SigiInput
                        label="Denominación corta *"
                        value={formGrado.data.nombre}
                        onChange={(e) => formGrado.setData('nombre', e.target.value)}
                        error={formGrado.errors.nombre}
                        required
                    />
                    <label className="border-line bg-page text-ink flex cursor-pointer items-center gap-2.5 rounded-lg border px-3 py-2.5 text-[13px]">
                        <input
                            type="checkbox"
                            checked={formGrado.data.activo}
                            onChange={(e) => formGrado.setData('activo', e.target.checked)}
                            className="accent-wine"
                        />
                        <span>Grado habilitado</span>
                    </label>
                </form>
            </SigiModal>

            {/* Modal Editar Seccion */}
            <SigiModal
                open={seccionEnEdicion !== null}
                onClose={() => setSeccionEnEdicion(null)}
                title={seccionEnEdicion ? `Editar sección ${seccionEnEdicion.grado_nombre} ${seccionEnEdicion.letra}` : 'Editar sección'}
                footer={
                    <>
                        <SigiButton variant="secondary" onClick={() => setSeccionEnEdicion(null)}>
                            Cancelar
                        </SigiButton>
                        <SigiButton type="submit" form="form-editar-seccion" loading={formEditarSeccion.processing}>
                            Guardar sección
                        </SigiButton>
                    </>
                }
            >
                <form id="form-editar-seccion" onSubmit={submitEditarSeccion} className="space-y-4">
                    <SigiInput
                        label="Letra de sección (A–Z) *"
                        mono
                        maxLength={1}
                        value={formEditarSeccion.data.letra}
                        onChange={(e) => formEditarSeccion.setData('letra', e.target.value.toUpperCase())}
                        error={formEditarSeccion.errors.letra}
                        required
                    />
                    <label className="border-line bg-page text-ink flex cursor-pointer items-center gap-2.5 rounded-lg border px-3 py-2.5 text-[13px]">
                        <input
                            type="checkbox"
                            checked={formEditarSeccion.data.activo}
                            onChange={(e) => formEditarSeccion.setData('activo', e.target.checked)}
                            className="accent-wine"
                        />
                        <span>Sección activa en este año escolar</span>
                    </label>
                </form>
            </SigiModal>
        </SigiLayout>
    );
}
