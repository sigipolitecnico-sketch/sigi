import {
    ModuloClave,
    SigiButton,
    SigiCodeBadge,
    SigiEmptyRow,
    SigiLayout,
    SigiPageHeader,
    SigiStatusText,
    SigiTable,
    SigiTd,
    SigiTh,
    SigiThead,
} from '@/components/sigi';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { CamposEstudianteYApoderado } from '@/modules/OficinaMatricula/components/CamposEstudianteYApoderado';
import { FichaEstudianteCompleta } from '@/modules/OficinaMatricula/types/oficina';
import { useForm } from '@inertiajs/react';
import { Printer, Save } from 'lucide-react';
import { FormEvent } from 'react';

interface EditarEstudianteProps {
    moduloActual: ModuloClave;
    ficha: FichaEstudianteCompleta;
}

export default function Editar({ moduloActual, ficha }: EditarEstudianteProps) {
    const { can, puedeEditarAnio } = useSigiPermisos();
    const editable = puedeEditarAnio() && can('matricula.editar');

    const form = useForm({
        apellido_paterno: ficha.apellido_paterno,
        apellido_materno: ficha.apellido_materno ?? '',
        nombres: ficha.nombres,
        tipo_documento: ficha.tipo_documento ?? '',
        numero_documento: ficha.numero_documento ?? '',
        codigo_siagie: ficha.codigo_siagie ?? '',
        direccion: ficha.direccion ?? '',
        apoderado_id: (ficha.apoderado?.id ?? '') as number | '',
        apoderado_apellidos: ficha.apoderado?.apellidos ?? '',
        apoderado_nombres: ficha.apoderado?.nombres ?? '',
        apoderado_tipo_documento: ficha.apoderado?.tipo_documento ?? '',
        apoderado_numero_documento: ficha.apoderado?.numero_documento ?? '',
        apoderado_telefono: ficha.apoderado?.telefono ?? '',
    });

    const guardar = (e: FormEvent) => {
        e.preventDefault();
        form.put(route('oficina.estudiantes.update', ficha.id), {
            preserveScroll: true,
        });
    };

    const erroresTexto = form.errors as Partial<Record<string, string>>;

    return (
        <SigiLayout
            title={ficha.nombre_completo}
            moduloActual={moduloActual}
            esModuloAnual
            subBreadcrumb={{
                label: ficha.nombre_completo,
                sectionHref: route('oficina.estudiantes.index'),
            }}
        >
            <SigiPageHeader
                backHref={route('oficina.estudiantes.index')}
                backLabel="Estudiantes"
                title={ficha.nombre_completo}
                actions={
                    can('matricula.ver') || can('matricula.exportar') ? (
                        <a href={route('oficina.estudiantes.ficha.pdf', ficha.id)}>
                            <SigiButton type="button" variant="secondary" icon={Printer}>
                                Ficha PDF
                            </SigiButton>
                        </a>
                    ) : undefined
                }
            />

            <form onSubmit={guardar} className="space-y-6">
                <CamposEstudianteYApoderado
                    data={form.data}
                    errors={erroresTexto}
                    disabled={!editable}
                    onChange={(campo, valor) => form.setData((prev) => ({ ...prev, [campo]: valor }))}
                />

                {editable && (
                    <div className="flex justify-end">
                        <SigiButton type="submit" variant="primary" icon={Save} loading={form.processing}>
                            Guardar cambios en la ficha
                        </SigiButton>
                    </div>
                )}
            </form>

            {/* Historial anual de matriculas */}
            <section className="space-y-3 pt-2">
                <h2 className="text-ink text-[16px] font-semibold tracking-tight">Trayectoria de matrículas por año escolar</h2>

                <SigiTable>
                    <SigiThead>
                        <tr>
                            <SigiTh>Año</SigiTh>
                            <SigiTh>Grado y sección</SigiTh>
                            <SigiTh>Condición</SigiTh>
                            <SigiTh>Fecha</SigiTh>
                            <SigiTh>Estado</SigiTh>
                            <SigiTh>Detalle / Observación</SigiTh>
                        </tr>
                    </SigiThead>
                    <tbody>
                        {ficha.historial_matriculas.length === 0 ? (
                            <SigiEmptyRow colSpan={6}>Sin matrículas registradas.</SigiEmptyRow>
                        ) : (
                            ficha.historial_matriculas.map((m) => (
                                <tr key={m.id} className="hover:bg-tint">
                                    <SigiTd>
                                        <SigiCodeBadge>{m.anio ?? m.anio_escolar_id}</SigiCodeBadge>
                                    </SigiTd>
                                    <SigiTd className="text-ink font-medium">
                                        {m.grado} {m.letra}
                                    </SigiTd>
                                    <SigiTd className="capitalize">{m.tipo}</SigiTd>
                                    <SigiTd>{m.fecha_matricula ?? '—'}</SigiTd>
                                    <SigiTd>
                                        <SigiStatusText
                                            tone={m.estado === 'anulada' ? 'deuda' : m.estado === 'matriculado' ? 'normal' : 'pendiente'}
                                            className="capitalize"
                                        >
                                            {m.estado}
                                        </SigiStatusText>
                                    </SigiTd>
                                    <SigiTd className="text-mute text-[13px]">
                                        {m.motivo_anulacion ? `Anulada: ${m.motivo_anulacion}` : (m.observacion ?? '—')}
                                    </SigiTd>
                                </tr>
                            ))
                        )}
                    </tbody>
                </SigiTable>
            </section>
        </SigiLayout>
    );
}
