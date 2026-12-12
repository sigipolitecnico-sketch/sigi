import { SigiButton, SigiInput, SigiModal, SigiTextarea } from '@/components/sigi';
import { normalizarRutaLocal, sigiFetch } from '@/lib/sigi-fetch';
import { router } from '@inertiajs/react';
import { FileText, MessageSquareShare } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';

export interface DestinatarioWhatsapp {
    estudiante_id: number;
    nombre_completo: string;
    grado: string;
    seccion: string;
    taller_nombre: string;
    conceptos_resumen: string;
    monto_pendiente: number;
    apoderado_nombre: string | null;
    apoderado_telefono: string | null;
    comunicaciones_count: number;
}

interface ModalRecordatorioWhatsappProps {
    anioEscolarId: number;
    anioNumero: number;
    destinatario: DestinatarioWhatsapp | null;
    onClose: () => void;
}

const MARCADOR_HISTORIAL = '--- HISTORIAL DE TALLERES Y PAGOS ---';

export function ModalRecordatorioWhatsapp({ anioEscolarId, anioNumero, destinatario, onClose }: ModalRecordatorioWhatsappProps) {
    const [telefono, setTelefono] = useState('');
    const [asunto, setAsunto] = useState('');
    const [mensaje, setMensaje] = useState('');
    const [adjuntarHistorial, setAdjuntarHistorial] = useState(false);
    const [cargandoHistorial, setCargandoHistorial] = useState(false);
    const [textoHistorialCache, setTextoHistorialCache] = useState<string | null>(null);
    const [enviando, setEnviando] = useState(false);
    const [errorTexto, setErrorTexto] = useState<string | null>(null);

    useEffect(() => {
        if (!destinatario) return;

        setErrorTexto(null);
        setAdjuntarHistorial(false);
        setCargandoHistorial(false);
        setTextoHistorialCache(null);
        setTelefono(destinatario.apoderado_telefono ?? '');

        const tieneDeuda = destinatario.monto_pendiente > 0;
        setAsunto(
            tieneDeuda
                ? `Recordatorio de cuota de Taller Técnico ${anioNumero} - I.E. Politécnico R.S.L.G.`
                : `Citación / Comunicación de Taller Técnico ${anioNumero} - I.E. Politécnico R.S.L.G.`,
        );

        const saludo = destinatario.apoderado_nombre
            ? `Estimado(a) apoderado(a) ${destinatario.apoderado_nombre}:`
            : 'Estimado padre/madre de familia:';

        const cuerpo = tieneDeuda
            ? [
                  saludo,
                  `Le saludamos de la Subdirección de Talleres de la I.E. Politécnico Rafael Santiago Loayza Guevara para recordarle que el estudiante ${destinatario.nombre_completo} (${destinatario.grado} "${destinatario.seccion}" - Taller de ${destinatario.taller_nombre}) mantiene pendiente:`,
                  `- ${destinatario.conceptos_resumen || 'Cuota de taller'}`,
                  `Monto total pendiente: S/ ${destinatario.monto_pendiente.toFixed(2)}.`,
                  'Agradeceremos acercarse a regularizar o remitir el comprobante correspondiente. Muchas gracias.',
              ].join('\n')
            : [
                  saludo,
                  `Le saludamos de la Subdirección de Talleres de la I.E. Politécnico Rafael Santiago Loayza Guevara con relación al estudiante ${destinatario.nombre_completo} (${destinatario.grado} "${destinatario.seccion}" - Taller de ${destinatario.taller_nombre}).`,
                  'Agradeceremos acercarse a la Subdirección de Talleres para coordinar asuntos relacionados con su formación técnica. Muchas gracias.',
              ].join('\n');

        setMensaje(cuerpo);
    }, [destinatario, anioNumero]);

    if (!destinatario) {
        return null;
    }

    const alternarAdjuntarHistorial = async (marcado: boolean) => {
        setAdjuntarHistorial(marcado);

        if (!marcado) {
            setMensaje((actual) => {
                const idx = actual.indexOf(MARCADOR_HISTORIAL);
                if (idx === -1) return actual;
                return actual.slice(0, idx).trimEnd();
            });
            return;
        }

        if (textoHistorialCache) {
            setMensaje((actual) => (actual.includes(MARCADOR_HISTORIAL) ? actual : `${actual.trimEnd()}\n\n${textoHistorialCache}`));
            return;
        }

        setCargandoHistorial(true);
        try {
            const resp = await sigiFetch(route('talleres.whatsapp.resumen-historial', destinatario.estudiante_id));
            if (resp.ok) {
                const data = (await resp.json()) as { texto?: string };
                if (data.texto) {
                    setTextoHistorialCache(data.texto);
                    setMensaje((actual) => (actual.includes(MARCADOR_HISTORIAL) ? actual : `${actual.trimEnd()}\n\n${data.texto}`));
                }
            }
        } catch {
            // Si falla la vista previa, el servidor igualmente adjuntara el resumen al enviar
        } finally {
            setCargandoHistorial(false);
        }
    };

    const descargarArchivoSilencioso = (urlDescarga: string) => {
        const enlace = document.createElement('a');
        enlace.href = normalizarRutaLocal(urlDescarga);
        enlace.download = '';
        enlace.style.display = 'none';
        document.body.appendChild(enlace);
        enlace.click();
        document.body.removeChild(enlace);
    };

    const confirmarYAbrirWhatsapp = async (e: FormEvent) => {
        e.preventDefault();
        setEnviando(true);
        setErrorTexto(null);

        try {
            const resp = await sigiFetch(route('talleres.whatsapp.store'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    anio_escolar_id: anioEscolarId,
                    estudiante_id: destinatario.estudiante_id,
                    telefono_destino: telefono,
                    asunto,
                    mensaje,
                    adjuntar_historial: adjuntarHistorial,
                }),
            });

            const data = (await resp.json()) as {
                whatsapp_url?: string;
                ficha_pdf_url?: string | null;
                message?: string;
                errors?: Record<string, string[]>;
            };

            if (!resp.ok) {
                const primerError = data.errors ? Object.values(data.errors).flat()[0] : data.message;
                setErrorTexto(primerError ?? 'No se pudo registrar la comunicación.');
                return;
            }

            if (adjuntarHistorial && data.ficha_pdf_url) {
                descargarArchivoSilencioso(data.ficha_pdf_url);
            }

            if (data.whatsapp_url) {
                window.open(data.whatsapp_url, '_blank', 'noopener,noreferrer');
            }

            router.reload();
            onClose();
        } catch {
            setErrorTexto('Error de conexión al registrar la comunicación.');
        } finally {
            setEnviando(false);
        }
    };

    const urlFichaPdf = normalizarRutaLocal(route('talleres.estudiantes.ficha-deudas', destinatario.estudiante_id));

    return (
        <SigiModal
            open={Boolean(destinatario)}
            onClose={onClose}
            title="Recordatorio al Apoderado por WhatsApp"
            subtitle={`${destinatario.nombre_completo} · Comunicaciones previas en el año: ${destinatario.comunicaciones_count}`}
            maxWidthClass="max-w-4xl"
            footer={
                <>
                    <SigiButton variant="secondary" onClick={onClose}>
                        Cancelar
                    </SigiButton>
                    <SigiButton type="submit" form="form-whatsapp-taller" variant="primary" icon={MessageSquareShare} loading={enviando}>
                        {adjuntarHistorial ? 'Descargar PDF y abrir WhatsApp' : 'Registrar y abrir WhatsApp'}
                    </SigiButton>
                </>
            }
        >
            <form id="form-whatsapp-taller" onSubmit={(e) => void confirmarYAbrirWhatsapp(e)} className="space-y-5">
                <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <SigiInput
                        label="Teléfono móvil del apoderado (Perú +51 automático)"
                        mono
                        value={telefono}
                        onChange={(e) => setTelefono(e.target.value)}
                        placeholder="Ej. 959123456"
                        hint={
                            destinatario.apoderado_nombre
                                ? `Apoderado en ficha: ${destinatario.apoderado_nombre}`
                                : 'Sin apoderado en ficha; ingrese el celular de contacto.'
                        }
                        required
                    />

                    <SigiInput label="Asunto" value={asunto} onChange={(e) => setAsunto(e.target.value)} required />
                </div>

                <div className="border-line bg-tint rounded-[4px] border p-3">
                    <div className="flex flex-wrap items-start justify-between gap-2">
                        <label className="text-ink flex cursor-pointer items-start gap-2.5 text-[13px]">
                            <input
                                type="checkbox"
                                checked={adjuntarHistorial}
                                disabled={cargandoHistorial}
                                onChange={(e) => void alternarAdjuntarHistorial(e.target.checked)}
                                className="border-line accent-wine focus:outline-wine mt-0.5 h-4 w-4 rounded-[3px] border focus:outline-2 focus:outline-offset-2"
                            />
                            <span>
                                <span className="font-medium">Adjuntar historial del estudiante</span>
                                <span className="text-mute mt-0.5 block text-[12px]">
                                    {cargandoHistorial
                                        ? 'Cargando resumen histórico de talleres y pagos...'
                                        : 'Inserta el desglose por años en el mensaje y descarga automáticamente la Ficha PDF para adjuntarla en el chat de WhatsApp.'}
                                </span>
                            </span>
                        </label>

                        <a
                            href={urlFichaPdf}
                            target="_blank"
                            rel="noreferrer"
                            className="border-line bg-surface text-ink hover:bg-page inline-flex items-center gap-1.5 rounded-[4px] border px-2.5 py-1 text-[12px] font-medium"
                        >
                            <FileText size={16} strokeWidth={1.5} className="text-mute" />
                            Ficha PDF
                        </a>
                    </div>
                </div>

                <SigiTextarea
                    label="Mensaje editable"
                    rows={adjuntarHistorial ? 10 : 6}
                    value={mensaje}
                    onChange={(e) => setMensaje(e.target.value)}
                    required
                />

                {errorTexto && <p className="text-debt text-[12px]">{errorTexto}</p>}
            </form>
        </SigiModal>
    );
}
