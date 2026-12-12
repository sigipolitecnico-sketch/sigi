import { ModuloClave, SigiAlert, SigiButton, SigiInput, SigiLayout, SigiPageHeader, SigiSelect, SigiTextarea } from '@/components/sigi';
import { EditorAreasCursos } from '@/modules/GestionPersonal/components/EditorAreasCursos';
import { AreaCursoItem, PersonalItem } from '@/modules/GestionPersonal/types/personal';
import { Link, useForm } from '@inertiajs/react';
import { AlertCircle, Save } from 'lucide-react';
import { FormEvent } from 'react';

interface FormularioPersonalProps {
    moduloActual: ModuloClave;
    modo: 'crear' | 'editar';
    ficha: PersonalItem | null;
}

type FormularioPersonalData = {
    dni: string;
    apellido_paterno: string;
    apellido_materno: string;
    nombres: string;
    celular: string;
    cargo: string;
    especialidad: string;
    condicion_laboral: string;
    fecha_ingreso: string;
    aulas_a_cargo: string;
    areas_cursos: AreaCursoItem[];
};

export default function Formulario({ moduloActual, modo, ficha }: FormularioPersonalProps) {
    const esEdicion = modo === 'editar' && ficha !== null;

    const { data, setData, post, put, processing, errors } = useForm<FormularioPersonalData>({
        dni: ficha?.dni ?? '',
        apellido_paterno: ficha?.apellido_paterno ?? '',
        apellido_materno: ficha?.apellido_materno ?? '',
        nombres: ficha?.nombres ?? '',
        celular: ficha?.celular ?? '',
        cargo: ficha?.cargo ?? '',
        especialidad: ficha?.especialidad ?? '',
        condicion_laboral: ficha?.condicion_laboral ?? '',
        fecha_ingreso: ficha?.fecha_ingreso ?? '',
        aulas_a_cargo: ficha?.aulas_a_cargo ?? '',
        areas_cursos:
            ficha?.areas_cursos.map((item) => ({
                id: item.id ?? null,
                nombre: item.nombre,
                horas: item.horas,
            })) ?? [],
    });

    const manejarEnvio = (e: FormEvent) => {
        e.preventDefault();

        if (esEdicion && ficha) {
            put(route('personal.update', ficha.id));
        } else {
            post(route('personal.store'));
        }
    };

    const titulo = esEdicion ? 'Editar Personal' : 'Registrar Personal';

    return (
        <SigiLayout
            title={titulo}
            moduloActual={moduloActual}
            esModuloAnual={false}
            subBreadcrumb={{
                label: esEdicion && ficha ? ficha.nombre_completo : 'Nueva Ficha',
                sectionHref: route('personal.index'),
            }}
        >
            <SigiPageHeader
                backHref={route('personal.index')}
                backLabel="Gestión de Personal"
                title={esEdicion && ficha ? ficha.nombre_completo : titulo}
            />

            {esEdicion && ficha && !ficha.activo && (
                <SigiAlert tone="deuda" icon={AlertCircle} title="Ficha actualmente en estado inactivo">
                    Fecha de cese registrada: {ficha.fecha_cese ?? '—'}.{ficha.motivo_inactivacion ? ` Motivo: ${ficha.motivo_inactivacion}` : ''}
                </SigiAlert>
            )}

            <form onSubmit={manejarEnvio} className="space-y-6">
                {/* Bloque 1: Identificacion y contacto */}
                <section className="border-line bg-surface space-y-4 rounded-xl border p-5">
                    <div className="border-line border-b pb-3">
                        <h2 className="text-ink text-[16px] font-semibold tracking-tight">Identificación y contacto</h2>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <SigiInput
                            label="DNI (opcional)"
                            mono
                            maxLength={8}
                            inputMode="numeric"
                            placeholder="8 dígitos"
                            hint="Déjelo en blanco si está por regularizar"
                            value={data.dni}
                            error={errors.dni}
                            onChange={(e) => setData('dni', e.target.value.replace(/[^0-9]/g, '').slice(0, 8))}
                        />

                        <SigiInput
                            label="Apellido paterno"
                            required
                            maxLength={60}
                            value={data.apellido_paterno}
                            error={errors.apellido_paterno}
                            onChange={(e) => setData('apellido_paterno', e.target.value)}
                        />

                        <SigiInput
                            label="Apellido materno"
                            maxLength={60}
                            value={data.apellido_materno}
                            error={errors.apellido_materno}
                            onChange={(e) => setData('apellido_materno', e.target.value)}
                        />

                        <SigiInput
                            label="Nombres"
                            required
                            maxLength={100}
                            value={data.nombres}
                            error={errors.nombres}
                            onChange={(e) => setData('nombres', e.target.value)}
                        />
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <SigiInput
                            label="Celular"
                            maxLength={20}
                            placeholder="Ej. 959123456"
                            value={data.celular}
                            error={errors.celular}
                            onChange={(e) => setData('celular', e.target.value)}
                        />

                        <SigiSelect
                            label="Condición laboral"
                            value={data.condicion_laboral}
                            error={errors.condicion_laboral}
                            onChange={(e) => setData('condicion_laboral', e.target.value)}
                            options={[
                                { value: '', label: 'Sin especificar' },
                                { value: 'nombrado', label: 'Nombrado' },
                                { value: 'contratado', label: 'Contratado' },
                            ]}
                        />

                        <SigiInput
                            type="date"
                            label="Fecha de ingreso"
                            value={data.fecha_ingreso}
                            error={errors.fecha_ingreso}
                            onChange={(e) => setData('fecha_ingreso', e.target.value)}
                        />
                    </div>
                </section>

                {/* Bloque 2: Cargo, especialidad y aulas */}
                <section className="border-line bg-surface space-y-4 rounded-xl border p-5">
                    <div className="border-line border-b pb-3">
                        <h2 className="text-ink text-[16px] font-semibold tracking-tight">Ubicación laboral y funciones</h2>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <SigiInput
                            label="Cargo"
                            maxLength={120}
                            placeholder="Ej. Docente, Jefe de Taller, Auxiliar de Educación, Oficinista"
                            value={data.cargo}
                            error={errors.cargo}
                            onChange={(e) => setData('cargo', e.target.value)}
                        />

                        <SigiInput
                            label="Especialidad"
                            maxLength={120}
                            placeholder="Ej. Mecánica Automotriz, Matemática, Ciencias Sociales"
                            value={data.especialidad}
                            error={errors.especialidad}
                            onChange={(e) => setData('especialidad', e.target.value)}
                        />
                    </div>

                    <SigiTextarea
                        label="Aulas o secciones a cargo (opcional, pensado para Auxiliares)"
                        rows={2}
                        placeholder="Ej. 1ro A, 1ro B, 2do A, 2do B"
                        value={data.aulas_a_cargo}
                        error={errors.aulas_a_cargo}
                        onChange={(e) => setData('aulas_a_cargo', e.target.value)}
                    />
                </section>

                {/* Bloque 3: Areas / cursos con recalculo automatico de total_horas */}
                <EditorAreasCursos
                    items={data.areas_cursos}
                    onChange={(nuevos) => setData('areas_cursos', nuevos)}
                    errors={errors as Record<string, string | undefined>}
                    disabled={processing}
                />

                <div className="border-line flex items-center justify-end gap-3 border-t pt-4">
                    <Link href={route('personal.index')}>
                        <SigiButton type="button" variant="secondary" disabled={processing}>
                            Cancelar
                        </SigiButton>
                    </Link>
                    <SigiButton type="submit" variant="primary" icon={Save} loading={processing}>
                        {esEdicion ? 'Guardar cambios' : 'Registrar personal'}
                    </SigiButton>
                </div>
            </form>
        </SigiLayout>
    );
}
