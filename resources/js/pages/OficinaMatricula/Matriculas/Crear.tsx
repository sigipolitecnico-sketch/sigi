import {
    ModuloClave,
    SigiAlert,
    SigiButton,
    SigiCodeBadge,
    SigiInput,
    SigiLayout,
    SigiPageHeader,
    SigiSelect,
    SigiTextarea,
} from '@/components/sigi';
import { useSigiPermisos } from '@/hooks/use-sigi-permisos';
import { sigiFetch } from '@/lib/sigi-fetch';
import { CamposEstudianteYApoderado } from '@/modules/OficinaMatricula/components/CamposEstudianteYApoderado';
import { AnioResumen, EstudianteAutollenado, GradoOpcion, RespuestaAutollenado, SeccionOpcion } from '@/modules/OficinaMatricula/types/oficina';
import { Link, useForm } from '@inertiajs/react';
import { AlertCircle, Save, UserCheck, X } from 'lucide-react';
import { FormEvent, useEffect, useMemo, useRef, useState } from 'react';

interface CrearMatriculaProps {
    moduloActual: ModuloClave;
    anioSeleccionado: AnioResumen;
    grados: GradoOpcion[];
    secciones: SeccionOpcion[];
    fechaHoy: string;
}

export default function Crear({ moduloActual, anioSeleccionado, grados, secciones, fechaHoy }: CrearMatriculaProps) {
    const { puedeEditarAnio } = useSigiPermisos();
    const editable = puedeEditarAnio();

    const primerGrado = grados[0]?.id ? String(grados[0].id) : '';
    const [gradoFiltro, setGradoFiltro] = useState(primerGrado);

    const seccionesDelGrado = useMemo(() => {
        if (!gradoFiltro) return secciones;
        return secciones.filter((s) => String(s.grado_id) === gradoFiltro);
    }, [secciones, gradoFiltro]);

    const form = useForm({
        estudiante_id: '' as number | '',
        anio_escolar_id: anioSeleccionado.id,
        seccion_id: seccionesDelGrado[0]?.id ?? 0,
        tipo: 'nuevo',
        fecha_matricula: fechaHoy,
        observacion: '',
        apellido_paterno: '',
        apellido_materno: '',
        nombres: '',
        tipo_documento: 'dni',
        numero_documento: '',
        codigo_siagie: '',
        direccion: '',
        apoderado_id: '' as number | '',
        apoderado_apellidos: '',
        apoderado_nombres: '',
        apoderado_tipo_documento: 'dni',
        apoderado_numero_documento: '',
        apoderado_telefono: '',
    });

    const cambiarGrado = (nuevoGradoId: string) => {
        setGradoFiltro(nuevoGradoId);
        const primera = secciones.find((s) => String(s.grado_id) === nuevoGradoId);
        form.setData('seccion_id', primera?.id ?? 0);
    };

    // ---- Autollenado por documento o código SIAGIE (datos ya registrados en SIGI, sin RENIEC) ----
    const [fichaExistente, setFichaExistente] = useState<EstudianteAutollenado | null>(null);
    const [avisoAutollenado, setAvisoAutollenado] = useState<string | null>(null);
    const ultimaConsulta = useRef('');

    const documentoCompleto = (tipo: string, numero: string): boolean => {
        const limpio = numero.trim();
        if (tipo === 'dni') return /^\d{8}$/.test(limpio);
        return tipo !== '' && limpio.length >= 4;
    };

    useEffect(() => {
        if (!editable) return;
        const doc = documentoCompleto(form.data.tipo_documento, form.data.numero_documento) ? form.data.numero_documento.trim() : '';
        const siagie = /^\d{14}$/.test(form.data.codigo_siagie.trim()) ? form.data.codigo_siagie.trim() : '';
        const clave = `${doc}|${siagie}`;
        if (clave === '|' || clave === ultimaConsulta.current) return;

        const controlador = new AbortController();
        const temporizador = window.setTimeout(async () => {
            ultimaConsulta.current = clave;
            try {
                const params = new URLSearchParams({ numero_documento: doc, codigo_siagie: siagie });
                const resp = await sigiFetch(`${route('oficina.matriculas.autollenado')}?${params.toString()}`, { signal: controlador.signal });
                if (!resp.ok) return;
                const json = (await resp.json()) as RespuestaAutollenado;
                if (json.error) {
                    setAvisoAutollenado(json.error);
                    return;
                }
                if (!json.encontrado || !json.estudiante) {
                    setAvisoAutollenado(null);
                    return;
                }
                aplicarFicha(json.estudiante);
            } catch {
                // búsqueda cancelada: no hacer nada
            }
        }, 450);

        return () => {
            window.clearTimeout(temporizador);
            controlador.abort();
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [form.data.tipo_documento, form.data.numero_documento, form.data.codigo_siagie, editable]);

    const aplicarFicha = (est: EstudianteAutollenado) => {
        if (form.data.estudiante_id === est.id) return;
        const apo = est.apoderado;
        const sugerida = secciones.find((sec) => sec.id === est.seccion_sugerida_id);
        if (sugerida) setGradoFiltro(String(sugerida.grado_id));

        form.setData((prev) => ({
            ...prev,
            estudiante_id: est.id,
            tipo: 'ratificacion',
            seccion_id: sugerida?.id ?? prev.seccion_id,
            apellido_paterno: est.apellido_paterno ?? '',
            apellido_materno: est.apellido_materno ?? '',
            nombres: est.nombres ?? '',
            tipo_documento: est.tipo_documento ?? prev.tipo_documento,
            numero_documento: est.numero_documento ?? prev.numero_documento,
            codigo_siagie: est.codigo_siagie ?? prev.codigo_siagie,
            direccion: est.direccion ?? '',
            apoderado_id: apo?.id ?? '',
            apoderado_apellidos: apo?.apellidos ?? '',
            apoderado_nombres: apo?.nombres ?? '',
            apoderado_tipo_documento: apo?.tipo_documento ?? 'dni',
            apoderado_numero_documento: apo?.numero_documento ?? '',
            apoderado_telefono: apo?.telefono ?? '',
        }));
        setFichaExistente(est);
        setAvisoAutollenado(
            est.ya_matriculado_en_anio && est.matricula_actual
                ? `Este estudiante ya tiene matrícula en ${anioSeleccionado.anio} (${est.matricula_actual.grado} ${est.matricula_actual.letra}).`
                : est.curso_quinto
                  ? `Este estudiante cursó 5to en ${est.ultima_matricula?.anio ?? 'un año anterior'}: si no está repitiendo, ya egresó y no corresponde matricularlo.`
                  : null,
        );
    };

    const registrarComoNuevo = () => {
        form.setData((prev) => ({ ...prev, estudiante_id: '', tipo: 'nuevo' }));
        setFichaExistente(null);
        setAvisoAutollenado(null);
    };

    const enviar = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('oficina.matriculas.store'));
    };

    const erroresTexto = form.errors as Partial<Record<string, string>>;

    return (
        <SigiLayout
            title="Nueva Matrícula"
            moduloActual={moduloActual}
            esModuloAnual
            subBreadcrumb={{
                label: 'Nueva Matrícula',
                sectionHref: route('oficina.matriculas.index'),
            }}
        >
            <SigiPageHeader backHref={route('oficina.matriculas.index')} backLabel="Matrículas" title="Nueva Matrícula" />

            {secciones.length === 0 && (
                <SigiAlert tone="pendiente" icon={AlertCircle} title="Sin secciones activas configuradas">
                    Solicite al Administrador configurar las secciones activas del año {anioSeleccionado.anio} antes de matricular.
                </SigiAlert>
            )}

            {fichaExistente && (
                <SigiAlert tone="info" icon={UserCheck} title="Estudiante ya registrado en SIGI: datos completados">
                    <div className="flex flex-wrap items-center gap-2">
                        <span>{fichaExistente.nombre_completo}</span>
                        <SigiCodeBadge>Ficha #{fichaExistente.id}</SigiCodeBadge>
                        {fichaExistente.ultima_matricula && (
                            <SigiCodeBadge>
                                {fichaExistente.ultima_matricula.anio ?? ''} · {fichaExistente.ultima_matricula.grado}{' '}
                                {fichaExistente.ultima_matricula.letra}
                            </SigiCodeBadge>
                        )}
                        {editable && (
                            <button
                                type="button"
                                onClick={registrarComoNuevo}
                                className="border-line text-mute hover:bg-tint hover:text-ink inline-flex items-center gap-1 rounded-[4px] border px-2 py-1 text-[12px]"
                            >
                                <X size={14} strokeWidth={1.5} />
                                No es este alumno
                            </button>
                        )}
                    </div>
                </SigiAlert>
            )}

            {avisoAutollenado && (
                <SigiAlert tone="pendiente" icon={AlertCircle}>
                    {avisoAutollenado}
                </SigiAlert>
            )}

            {erroresTexto.estudiante_id && (
                <SigiAlert tone="deuda" icon={AlertCircle}>
                    {erroresTexto.estudiante_id}
                </SigiAlert>
            )}

            <form onSubmit={enviar} className="space-y-6">
                <section className="border-line bg-surface space-y-4 rounded-xl border p-5">
                    <div className="border-line border-b pb-3">
                        <h2 className="text-ink text-[16px] font-semibold tracking-tight">Ubicación académica en {anioSeleccionado.anio}</h2>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-4">
                        <SigiSelect
                            label="Condición *"
                            value={form.data.tipo}
                            onChange={(e) => form.setData('tipo', e.target.value)}
                            options={[
                                ...(form.data.estudiante_id !== '' ? [{ value: 'ratificacion', label: 'Continuador' }] : []),
                                { value: 'nuevo', label: 'Nuevo ingresante' },
                                { value: 'traslado', label: 'Traslado externo' },
                            ]}
                            error={erroresTexto.tipo}
                            disabled={!editable}
                        />
                        <SigiSelect
                            label="Grado *"
                            value={gradoFiltro}
                            onChange={(e) => cambiarGrado(e.target.value)}
                            options={grados.map((g) => ({ value: String(g.id), label: g.nombre }))}
                            disabled={!editable || grados.length === 0}
                        />
                        <SigiSelect
                            label="Sección *"
                            value={form.data.seccion_id}
                            onChange={(e) => form.setData('seccion_id', Number(e.target.value))}
                            options={seccionesDelGrado.map((s) => ({
                                value: s.id,
                                label: `${s.grado} · Sección ${s.letra}`,
                            }))}
                            error={erroresTexto.seccion_id}
                            disabled={!editable || seccionesDelGrado.length === 0}
                        />
                        <SigiInput
                            type="date"
                            label="Fecha de matrícula *"
                            value={form.data.fecha_matricula}
                            onChange={(e) => form.setData('fecha_matricula', e.target.value)}
                            error={erroresTexto.fecha_matricula}
                            disabled={!editable}
                            required
                        />
                    </div>

                    <SigiTextarea
                        label="Observación (opcional)"
                        rows={2}
                        value={form.data.observacion}
                        onChange={(e) => form.setData('observacion', e.target.value)}
                        placeholder="Documentos pendientes de entrega, resolución de traslado, etc."
                        error={erroresTexto.observacion}
                        disabled={!editable}
                    />
                </section>

                <CamposEstudianteYApoderado
                    data={form.data}
                    errors={erroresTexto}
                    disabled={!editable}
                    onChange={(campo, valor) => form.setData((prev) => ({ ...prev, [campo]: valor }))}
                />

                {editable && (
                    <div className="border-line flex items-center justify-end gap-3 border-t pt-4">
                        <Link href={route('oficina.matriculas.index')}>
                            <SigiButton variant="secondary">Cancelar</SigiButton>
                        </Link>
                        <SigiButton type="submit" variant="primary" icon={Save} loading={form.processing} disabled={secciones.length === 0}>
                            Confirmar matrícula
                        </SigiButton>
                    </div>
                )}
            </form>
        </SigiLayout>
    );
}
