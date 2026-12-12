import {
    ModuloClave,
    SigiAlert,
    SigiButton,
    SigiCodeBadge,
    SigiEmptyRow,
    SigiInput,
    SigiLayout,
    SigiModal,
    SigiPageHeader,
    SigiSelect,
    SigiStatusText,
    SigiTable,
    SigiTd,
    SigiTh,
    SigiThead,
} from '@/components/sigi';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { AnioResumen, ConceptoPagoItem, GradoOpcion, TallerResumen } from '@/modules/GestionTalleres/types/talleres';
import { router, useForm } from '@inertiajs/react';
import { Edit3, Plus } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface ConceptosIndexProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    talleresVisibles: TallerResumen[];
    taller: TallerResumen | null;
    grados: GradoOpcion[];
    conceptos: ConceptoPagoItem[];
}

export default function Index({ moduloActual, anioSeleccionado, talleresVisibles, taller, grados, conceptos }: ConceptosIndexProps) {
    const { can, puedeEditarAnio } = useSigiPermisos();
    const puedeGestionar = puedeEditarAnio(false) && can('talleres.conceptos.gestionar');

    const [modalAbierto, setModalAbierto] = useState(false);
    const [conceptoEditando, setConceptoEditando] = useState<ConceptoPagoItem | null>(null);

    const form = useForm<{
        anio_escolar_id: number;
        taller_id: number;
        nombre: string;
        monto: string;
        orden: string;
        activo: boolean;
        grado_ids: number[];
    }>({
        anio_escolar_id: anioSeleccionado.id,
        taller_id: taller?.id ?? 0,
        nombre: '',
        monto: '',
        orden: String(conceptos.length + 1),
        activo: true,
        grado_ids: [],
    });

    const toggleGrado = (gradoId: number) => {
        const actual = form.data.grado_ids;
        form.setData('grado_ids', actual.includes(gradoId) ? actual.filter((id) => id !== gradoId) : [...actual, gradoId]);
    };

    const abrirNuevo = () => {
        if (!taller) return;
        setConceptoEditando(null);
        form.clearErrors();
        form.setData({
            anio_escolar_id: anioSeleccionado.id,
            taller_id: taller.id,
            nombre: '',
            monto: '',
            orden: String(conceptos.length + 1),
            activo: true,
            grado_ids: [],
        });
        setModalAbierto(true);
    };

    const abrirEditar = (c: ConceptoPagoItem) => {
        if (!taller) return;
        setConceptoEditando(c);
        form.clearErrors();
        form.setData({
            anio_escolar_id: anioSeleccionado.id,
            taller_id: taller.id,
            nombre: c.nombre,
            monto: c.monto.toFixed(2),
            orden: String(c.orden),
            activo: c.activo,
            grado_ids: c.grado_ids ?? [],
        });
        setModalAbierto(true);
    };

    const guardar = (e: FormEvent) => {
        e.preventDefault();
        if (conceptoEditando) {
            form.put(route('talleres.conceptos.update', conceptoEditando.id), {
                preserveScroll: true,
                onSuccess: () => setModalAbierto(false),
            });
        } else {
            form.post(route('talleres.conceptos.store'), {
                preserveScroll: true,
                onSuccess: () => setModalAbierto(false),
            });
        }
    };

    return (
        <SigiLayout title="Conceptos" moduloActual={moduloActual} esModuloAnual>
            <SigiPageHeader
                backHref={route('talleres.index')}
                backLabel="Inicio de Talleres"
                title="Conceptos"
                actions={
                    <>
                        {talleresVisibles.length > 0 && taller && (
                            <div className="w-72">
                                <SigiSelect
                                    aria-label="Seleccionar taller"
                                    value={String(taller.id)}
                                    onChange={(e) =>
                                        router.get(route('talleres.conceptos.index'), {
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
                                Nuevo concepto
                            </SigiButton>
                        )}
                    </>
                }
            />

            {!taller ? (
                <SigiAlert tone="pendiente">No existen talleres activos para configurar conceptos en el año {anioSeleccionado.anio}.</SigiAlert>
            ) : (
                <SigiTable>
                    <SigiThead>
                        <tr>
                            <SigiTh>Orden</SigiTh>
                            <SigiTh>Concepto</SigiTh>
                            <SigiTh>Grados</SigiTh>
                            <SigiTh className="text-right">Monto (S/)</SigiTh>
                            <SigiTh>Estado</SigiTh>
                            {puedeGestionar && <SigiTh className="text-right">Acción</SigiTh>}
                        </tr>
                    </SigiThead>
                    <tbody>
                        {conceptos.length === 0 ? (
                            <SigiEmptyRow colSpan={puedeGestionar ? 6 : 5}>
                                Sin conceptos de pago definidos para {taller.nombre} en el año {anioSeleccionado.anio}.
                            </SigiEmptyRow>
                        ) : (
                            conceptos.map((c) => (
                                <tr key={c.id} className="hover:bg-tint/50">
                                    <SigiTd className="text-mute font-mono text-[12px]">{c.orden}</SigiTd>
                                    <SigiTd className="text-ink font-medium">{c.nombre}</SigiTd>
                                    <SigiTd>
                                        <SigiCodeBadge>{c.alcance_etiqueta ?? 'Todo el taller'}</SigiCodeBadge>
                                    </SigiTd>
                                    <SigiTd className="text-ink text-right font-mono text-[13px]">S/ {c.monto.toFixed(2)}</SigiTd>
                                    <SigiTd>
                                        <SigiStatusText tone={c.activo ? 'ok' : 'neutral'}>{c.activo ? 'Activo' : 'Inactivo'}</SigiStatusText>
                                    </SigiTd>
                                    {puedeGestionar && (
                                        <SigiTd className="text-right">
                                            <SigiButton variant="ghost" icon={Edit3} onClick={() => abrirEditar(c)}>
                                                Editar
                                            </SigiButton>
                                        </SigiTd>
                                    )}
                                </tr>
                            ))
                        )}
                    </tbody>
                </SigiTable>
            )}

            <SigiModal
                open={modalAbierto}
                onClose={() => setModalAbierto(false)}
                title={conceptoEditando ? 'Editar Concepto de Pago' : 'Nuevo Concepto de Pago'}
                subtitle={taller ? `${taller.codigo} · ${taller.nombre}` : undefined}
                maxWidthClass="max-w-3xl"
                footer={
                    <>
                        <SigiButton variant="secondary" onClick={() => setModalAbierto(false)}>
                            Cancelar
                        </SigiButton>
                        <SigiButton type="submit" form="form-concepto-pago" variant="primary" loading={form.processing}>
                            Guardar concepto
                        </SigiButton>
                    </>
                }
            >
                <form id="form-concepto-pago" onSubmit={guardar} className="space-y-5">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div className="sm:col-span-2">
                            <SigiInput
                                label="Nombre del concepto (opcional)"
                                value={form.data.nombre}
                                onChange={(e) => form.setData('nombre', e.target.value)}
                                placeholder="Ej. Cuota de Materiales (si queda vacío: Cuota de Taller)"
                                error={form.errors.nombre}
                            />
                        </div>
                        <SigiInput
                            label="Monto (S/) *"
                            type="number"
                            step="0.01"
                            min="0"
                            mono
                            value={form.data.monto}
                            onChange={(e) => form.setData('monto', e.target.value)}
                            error={form.errors.monto}
                            required
                        />
                    </div>

                    <div className="border-line bg-page space-y-2 rounded-lg border p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-ink text-[13px] font-medium">
                                Grados a los que aplica (opcional · vacío = todos los grados del taller)
                            </p>
                            {form.data.grado_ids.length > 0 && (
                                <button type="button" onClick={() => form.setData('grado_ids', [])} className="text-wine text-[12px] hover:underline">
                                    Aplicar a todos los grados
                                </button>
                            )}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {grados.map((g) => {
                                const marcado = form.data.grado_ids.includes(g.id);
                                return (
                                    <label
                                        key={g.id}
                                        className={`inline-flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-1.5 text-[13px] transition-colors ${
                                            marcado ? 'border-wine bg-tint text-wine font-medium' : 'border-line bg-surface text-ink hover:bg-tint'
                                        }`}
                                    >
                                        <input type="checkbox" checked={marcado} onChange={() => toggleGrado(g.id)} className="accent-wine h-4 w-4" />
                                        <span>{g.nombre}</span>
                                    </label>
                                );
                            })}
                        </div>
                    </div>

                    <div className="grid grid-cols-1 items-center gap-4 sm:grid-cols-2">
                        <SigiInput
                            label="Orden (opcional)"
                            type="number"
                            min="1"
                            mono
                            value={form.data.orden}
                            onChange={(e) => form.setData('orden', e.target.value)}
                            error={form.errors.orden}
                        />
                        <label className="text-ink mt-5 flex items-center gap-2.5 text-[14px]">
                            <input
                                type="checkbox"
                                checked={form.data.activo}
                                onChange={(e) => form.setData('activo', e.target.checked)}
                                className="accent-wine h-4 w-4"
                            />
                            <span>Concepto activo</span>
                        </label>
                    </div>
                </form>
            </SigiModal>
        </SigiLayout>
    );
}
