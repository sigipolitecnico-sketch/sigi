import { SigiButton, SigiConfirmModal, SigiInput, SigiModal, SigiTextarea } from '@/components/sigi';
import { useForm } from '@inertiajs/react';
import { AlertTriangle, Save } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';
import { DerivacionDocumentoFila } from '../types/oficina';
import { ModoInteresado, SelectorInteresadoDerivacion } from './SelectorInteresadoDerivacion';

interface ModalDerivacionDocumentoProps {
    abierto: boolean;
    anioEscolarId: number;
    fechaHoy: string;
    derivacionEditar: DerivacionDocumentoFila | null;
    onClose: () => void;
}

export function ModalDerivacionDocumento({ abierto, anioEscolarId, fechaHoy, derivacionEditar, onClose }: ModalDerivacionDocumentoProps) {
    const [etiquetaInteresado, setEtiquetaInteresado] = useState('');

    const form = useForm<{
        anio_escolar_id: number;
        fecha_ingreso: string;
        documento: string;
        interesado_modo: ModoInteresado;
        interesado_personal_id: number | '';
        interesado_apoderado_id: number | '';
        interesado_texto: string;
        tipo_documento: string;
        asunto: string;
        destino: string;
        fecha_derivacion: string;
        observacion: string;
    }>({
        anio_escolar_id: anioEscolarId,
        fecha_ingreso: fechaHoy,
        documento: '',
        interesado_modo: 'texto',
        interesado_personal_id: '',
        interesado_apoderado_id: '',
        interesado_texto: '',
        tipo_documento: 'FUT',
        asunto: '',
        destino: '',
        fecha_derivacion: '',
        observacion: '',
    });

    useEffect(() => {
        if (!abierto) return;

        if (derivacionEditar) {
            form.setData({
                anio_escolar_id: derivacionEditar.anio_escolar_id,
                fecha_ingreso: derivacionEditar.fecha_ingreso ?? fechaHoy,
                documento: derivacionEditar.documento,
                interesado_modo: derivacionEditar.interesado_modo,
                interesado_personal_id: derivacionEditar.interesado_personal_id ?? '',
                interesado_apoderado_id: derivacionEditar.interesado_apoderado_id ?? '',
                interesado_texto: derivacionEditar.interesado_texto ?? '',
                tipo_documento: derivacionEditar.tipo_documento,
                asunto: derivacionEditar.asunto,
                destino: derivacionEditar.destino ?? '',
                fecha_derivacion: derivacionEditar.fecha_derivacion ?? '',
                observacion: derivacionEditar.observacion ?? '',
            });
            setEtiquetaInteresado(derivacionEditar.interesado_nombre);
        } else {
            form.setData({
                anio_escolar_id: anioEscolarId,
                fecha_ingreso: fechaHoy,
                documento: '',
                interesado_modo: 'texto',
                interesado_personal_id: '',
                interesado_apoderado_id: '',
                interesado_texto: '',
                tipo_documento: 'FUT',
                asunto: '',
                destino: '',
                fecha_derivacion: '',
                observacion: '',
            });
            setEtiquetaInteresado('');
        }
        form.clearErrors();
    }, [abierto, derivacionEditar, anioEscolarId, fechaHoy]);

    const enviar = (e: FormEvent) => {
        e.preventDefault();
        if (derivacionEditar) {
            form.put(route('oficina.derivaciones.update', derivacionEditar.id), {
                preserveScroll: true,
                onSuccess: () => onClose(),
            });
        } else {
            form.post(route('oficina.derivaciones.store'), {
                preserveScroll: true,
                onSuccess: () => onClose(),
            });
        }
    };

    return (
        <SigiModal
            open={abierto}
            onClose={onClose}
            maxWidthClass="max-w-4xl"
            title={derivacionEditar ? `Editar derivación N.º ${derivacionEditar.correlativo}` : 'Registrar ingreso y derivación de documento'}
            subtitle="El número correlativo anual se asigna automáticamente de forma única por año escolar."
            footer={
                <>
                    <SigiButton variant="secondary" onClick={onClose}>
                        Cancelar
                    </SigiButton>
                    <SigiButton type="submit" form="form-derivacion-doc" icon={Save} loading={form.processing}>
                        {derivacionEditar ? 'Guardar cambios' : 'Registrar documento'}
                    </SigiButton>
                </>
            }
        >
            <form id="form-derivacion-doc" onSubmit={enviar} className="space-y-6">
                <div className="grid grid-cols-1 gap-6 md:grid-cols-3">
                    <SigiInput
                        type="date"
                        label="Fecha de ingreso *"
                        value={form.data.fecha_ingreso}
                        onChange={(e) => form.setData('fecha_ingreso', e.target.value)}
                        error={form.errors.fecha_ingreso}
                        required
                    />
                    <SigiInput
                        label="Tipo de documento *"
                        value={form.data.tipo_documento}
                        onChange={(e) => form.setData('tipo_documento', e.target.value)}
                        placeholder="FUT, Oficio, Solicitud, Informe..."
                        error={form.errors.tipo_documento}
                        required
                    />
                    <SigiInput
                        label="Documento / Referencia *"
                        value={form.data.documento}
                        onChange={(e) => form.setData('documento', e.target.value)}
                        placeholder="Ej. FUT s/n o Oficio 042-UGEL"
                        error={form.errors.documento}
                        required
                    />
                </div>

                <SelectorInteresadoDerivacion
                    modo={form.data.interesado_modo}
                    personalId={form.data.interesado_personal_id}
                    apoderadoId={form.data.interesado_apoderado_id}
                    textoLibre={form.data.interesado_texto}
                    etiquetaSeleccionada={etiquetaInteresado}
                    errores={form.errors}
                    onModoChange={(nuevo) => {
                        form.setData((prev) => ({
                            ...prev,
                            interesado_modo: nuevo,
                            interesado_personal_id: '',
                            interesado_apoderado_id: '',
                            interesado_texto: '',
                        }));
                        setEtiquetaInteresado('');
                    }}
                    onPersonalSelect={(persona) => {
                        form.setData((prev) => ({
                            ...prev,
                            interesado_modo: 'personal',
                            interesado_personal_id: persona.id,
                            interesado_apoderado_id: '',
                            interesado_texto: '',
                        }));
                        setEtiquetaInteresado(persona.nombre_completo);
                    }}
                    onApoderadoSelect={(apo) => {
                        form.setData((prev) => ({
                            ...prev,
                            interesado_modo: 'apoderado',
                            interesado_apoderado_id: apo.id,
                            interesado_personal_id: '',
                            interesado_texto: '',
                        }));
                        setEtiquetaInteresado(apo.nombre_completo);
                    }}
                    onTextoChange={(txt) => form.setData('interesado_texto', txt)}
                />

                <SigiTextarea
                    label="Asunto *"
                    rows={3}
                    value={form.data.asunto}
                    onChange={(e) => form.setData('asunto', e.target.value)}
                    placeholder="Detalle completo del trámite, expediente o solicitud..."
                    error={form.errors.asunto}
                    required
                />

                <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                    <SigiInput
                        label="Oficina o área de destino"
                        value={form.data.destino}
                        onChange={(e) => form.setData('destino', e.target.value)}
                        placeholder="Ej. Dirección, Subdirección de Talleres, Archivo..."
                        error={form.errors.destino}
                    />
                    <SigiInput
                        type="date"
                        label="Fecha de derivación"
                        value={form.data.fecha_derivacion}
                        onChange={(e) => form.setData('fecha_derivacion', e.target.value)}
                        error={form.errors.fecha_derivacion}
                    />
                </div>

                <SigiTextarea
                    label="Observación"
                    rows={3}
                    value={form.data.observacion}
                    onChange={(e) => form.setData('observacion', e.target.value)}
                    placeholder="Folios adjuntos, cargos o indicaciones adicionales..."
                    error={form.errors.observacion}
                />
            </form>
        </SigiModal>
    );
}

interface ModalAnularDerivacionProps {
    derivacion: DerivacionDocumentoFila | null;
    onClose: () => void;
}

export function ModalAnularDerivacion({ derivacion, onClose }: ModalAnularDerivacionProps) {
    const form = useForm({ motivo: '' });

    useEffect(() => {
        if (derivacion) {
            form.setData({ motivo: '' });
            form.clearErrors();
        }
    }, [derivacion]);

    const ejecutar = () => {
        if (!derivacion) return;

        form.post(route('oficina.derivaciones.anular', derivacion.id), {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <SigiConfirmModal
            open={derivacion !== null}
            onClose={onClose}
            onConfirm={ejecutar}
            loading={form.processing}
            confirmDisabled={!form.data.motivo.trim()}
            tone="danger"
            icon={AlertTriangle}
            title="Anular derivación de documento"
            confirmLabel="Sí, anular derivación"
            description={
                derivacion ? (
                    <span>
                        El correlativo <strong>N.º {derivacion.correlativo}</strong> ({derivacion.documento}) quedará anulado conservando el registro
                        en el libro anual.
                    </span>
                ) : undefined
            }
        >
            <SigiTextarea
                label="Motivo obligatorio de anulación *"
                rows={2}
                value={form.data.motivo}
                onChange={(e) => form.setData('motivo', e.target.value)}
                error={form.errors.motivo}
                required
            />
        </SigiConfirmModal>
    );
}
