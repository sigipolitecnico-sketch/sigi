import {
    ModuloClave,
    SigiAlert,
    SigiButton,
    SigiCodeBadge,
    SigiEmptyRow,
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
import { AnioResumen, GradoOpcion, ModuloFormativoItem, TallerResumen } from '@/modules/GestionTalleres/types/talleres';
import { Link, router, useForm } from '@inertiajs/react';
import { Edit3, Plus, Users } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface ModulosIndexProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    talleresVisibles: TallerResumen[];
    taller: TallerResumen | null;
    grados: GradoOpcion[];
    modulosFormativos: ModuloFormativoItem[];
}

export default function Index({ moduloActual, anioSeleccionado, talleresVisibles, taller, grados, modulosFormativos }: ModulosIndexProps) {
    const { can, puedeEditarAnio } = useSigiPermisos();
    const puedeGestionar = puedeEditarAnio(false) && can('talleres.modulo_formativo.gestionar');

    const [modalAbierto, setModalAbierto] = useState(false);
    const [moduloEditando, setModuloEditando] = useState<ModuloFormativoItem | null>(null);

    const form = useForm<{
        anio_escolar_id: number;
        taller_id: number;
        grado_id: string;
        nombre: string;
        descripcion: string;
        activo: boolean;
    }>({
        anio_escolar_id: anioSeleccionado.id,
        taller_id: taller?.id ?? 0,
        grado_id: grados[0]?.id ? String(grados[0].id) : '',
        nombre: '',
        descripcion: '',
        activo: true,
    });

    const abrirNuevo = () => {
        if (!taller) return;
        setModuloEditando(null);
        form.clearErrors();
        form.setData({
            anio_escolar_id: anioSeleccionado.id,
            taller_id: taller.id,
            grado_id: grados[0]?.id ? String(grados[0].id) : '',
            nombre: '',
            descripcion: '',
            activo: true,
        });
        setModalAbierto(true);
    };

    const abrirEditar = (m: ModuloFormativoItem) => {
        if (!taller) return;
        setModuloEditando(m);
        form.clearErrors();
        form.setData({
            anio_escolar_id: anioSeleccionado.id,
            taller_id: taller.id,
            grado_id: String(m.grado_id),
            nombre: m.nombre,
            descripcion: m.descripcion ?? '',
            activo: m.activo,
        });
        setModalAbierto(true);
    };

    const guardar = (e: FormEvent) => {
        e.preventDefault();
        if (moduloEditando) {
            form.put(route('talleres.modulos.update', moduloEditando.id), {
                preserveScroll: true,
                onSuccess: () => setModalAbierto(false),
            });
        } else {
            form.post(route('talleres.modulos.store'), {
                preserveScroll: true,
                onSuccess: () => setModalAbierto(false),
            });
        }
    };

    return (
        <SigiLayout title="Módulos" moduloActual={moduloActual} esModuloAnual>
            <SigiPageHeader
                backHref={route('talleres.index')}
                backLabel="Inicio de Talleres"
                title="Módulos"
                actions={
                    <>
                        {talleresVisibles.length > 0 && taller && (
                            <div className="w-72">
                                <SigiSelect
                                    aria-label="Seleccionar taller"
                                    value={String(taller.id)}
                                    onChange={(e) =>
                                        router.get(route('talleres.modulos.index'), {
                                            taller_id: e.target.value,
                                        })
                                    }
                                    options={talleresVisibles.map((tv) => ({
                                        value: String(tv.id),
                                        label: `${tv.codigo} · ${tv.nombre}`,
                                    }))}
                                />
                            </div>
                        )}
                        {taller && puedeGestionar && (
                            <SigiButton variant="primary" icon={Plus} onClick={abrirNuevo}>
                                Registrar módulo
                            </SigiButton>
                        )}
                    </>
                }
            />

            {!taller ? (
                <SigiAlert tone="pendiente">
                    No existen talleres activos para registrar módulos formativos en el año {anioSeleccionado.anio}.
                </SigiAlert>
            ) : (
                <SigiTable>
                    <SigiThead>
                        <tr>
                            <SigiTh>Grado</SigiTh>
                            <SigiTh>Módulo Formativo</SigiTh>
                            <SigiTh className="text-right">Estudiantes activos</SigiTh>
                            <SigiTh>Estado</SigiTh>
                            <SigiTh className="text-right">Acciones</SigiTh>
                        </tr>
                    </SigiThead>
                    <tbody>
                        {modulosFormativos.length === 0 ? (
                            <SigiEmptyRow colSpan={5}>
                                Sin módulos formativos registrados para {taller.nombre} en el año {anioSeleccionado.anio}.
                            </SigiEmptyRow>
                        ) : (
                            modulosFormativos.map((m) => (
                                <tr key={m.id} className="hover:bg-tint/50">
                                    <SigiTd className="text-ink font-medium">{m.grado}</SigiTd>
                                    <SigiTd>
                                        <Link
                                            href={route('talleres.modulos.show', m.id)}
                                            className="text-ink hover:text-wine font-medium hover:underline"
                                        >
                                            {m.nombre}
                                        </Link>
                                        {m.descripcion && <p className="text-mute mt-0.5 text-[12px]">{m.descripcion}</p>}
                                    </SigiTd>
                                    <SigiTd className="text-right">
                                        <SigiCodeBadge>{m.estudiantes_activos_count ?? 0} activos</SigiCodeBadge>
                                    </SigiTd>
                                    <SigiTd>
                                        <SigiStatusText tone={m.activo ? 'ok' : 'neutral'}>{m.activo ? 'Vigente' : 'Inactivo'}</SigiStatusText>
                                    </SigiTd>
                                    <SigiTd className="text-right">
                                        <div className="inline-flex flex-wrap justify-end gap-1.5">
                                            <Link href={route('talleres.modulos.show', m.id)}>
                                                <SigiButton variant="secondary" icon={Users}>
                                                    Ver nómina
                                                </SigiButton>
                                            </Link>
                                            {puedeGestionar && (
                                                <SigiButton variant="ghost" icon={Edit3} onClick={() => abrirEditar(m)}>
                                                    Editar
                                                </SigiButton>
                                            )}
                                        </div>
                                    </SigiTd>
                                </tr>
                            ))
                        )}
                    </tbody>
                </SigiTable>
            )}

            <SigiModal
                open={modalAbierto}
                onClose={() => setModalAbierto(false)}
                title={moduloEditando ? 'Editar Módulo Formativo' : 'Registrar Módulo Formativo'}
                subtitle={taller ? `${taller.codigo} · ${taller.nombre}` : undefined}
                maxWidthClass="max-w-3xl"
                footer={
                    <>
                        <SigiButton variant="secondary" onClick={() => setModalAbierto(false)}>
                            Cancelar
                        </SigiButton>
                        <SigiButton type="submit" form="form-modulo-formativo" variant="primary" loading={form.processing}>
                            Guardar módulo
                        </SigiButton>
                    </>
                }
            >
                <form id="form-modulo-formativo" onSubmit={guardar} className="space-y-4">
                    <SigiSelect
                        label="Grado *"
                        value={form.data.grado_id}
                        onChange={(e) => form.setData('grado_id', e.target.value)}
                        error={form.errors.grado_id}
                        options={grados.map((g) => ({ value: String(g.id), label: g.nombre }))}
                    />
                    <SigiTextarea
                        label="Denominación del módulo formativo *"
                        rows={3}
                        maxLength={500}
                        value={form.data.nombre}
                        onChange={(e) => form.setData('nombre', e.target.value)}
                        placeholder="Ej. Mantenimiento preventivo y correctivo de dispositivos de protección en instalaciones eléctricas..."
                        hint={`${form.data.nombre.length}/500 caracteres`}
                        error={form.errors.nombre}
                        required
                    />
                    <SigiTextarea
                        label="Descripción / competencias (opcional)"
                        value={form.data.descripcion}
                        onChange={(e) => form.setData('descripcion', e.target.value)}
                        error={form.errors.descripcion}
                    />
                    <label className="text-ink flex items-center gap-2.5 text-[14px]">
                        <input
                            type="checkbox"
                            checked={form.data.activo}
                            onChange={(e) => form.setData('activo', e.target.checked)}
                            className="accent-wine h-4 w-4"
                        />
                        <span>Módulo formativo vigente</span>
                    </label>
                </form>
            </SigiModal>
        </SigiLayout>
    );
}
