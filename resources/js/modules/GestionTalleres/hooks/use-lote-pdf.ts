import { degrees, PDFDocument } from 'pdf-lib';
import { useCallback, useRef, useState } from 'react';

interface PdfJsPagina {
    rotate: number;
    getViewport: (opts: { scale: number; rotation: number }) => { width: number; height: number };
    render: (opts: { canvasContext: CanvasRenderingContext2D; viewport: unknown; canvas: HTMLCanvasElement }) => { promise: Promise<void> };
}

interface PdfJsDocumento {
    numPages: number;
    getPage: (numero: number) => Promise<PdfJsPagina>;
}

interface FuentePdfCargada {
    id: string;
    archivoNombre: string;
    pdfBytes: Uint8Array;
    docPdfJs: PdfJsDocumento;
}

export interface HojaPdfBandeja {
    uid: string;
    fuenteId: string;
    archivoNombre: string;
    numeroPagina: number;
    esCopia: boolean;
    rotacion: number;
    miniaturaUrl: string;
}

async function renderizarPaginaADataUrl(doc: PdfJsDocumento, numeroPagina: number, rotacionExtra: number, anchoObjetivo = 340): Promise<string> {
    const pagina = await doc.getPage(numeroPagina);
    const rotacionTotal = ((((pagina.rotate ?? 0) + rotacionExtra) % 360) + 360) % 360;
    const viewportBase = pagina.getViewport({ scale: 1, rotation: rotacionTotal });
    const escala = Math.min(1.8, Math.max(0.45, anchoObjetivo / Math.max(viewportBase.width, 1)));
    const viewport = pagina.getViewport({ scale: escala, rotation: rotacionTotal });

    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.floor(viewport.width));
    canvas.height = Math.max(1, Math.floor(viewport.height));

    const ctx = canvas.getContext('2d');
    if (!ctx) {
        throw new Error('No se pudo inicializar el lienzo para previsualizar el PDF.');
    }

    await pagina.render({
        canvasContext: ctx,
        viewport,
        canvas,
    }).promise;

    return canvas.toDataURL('image/jpeg', 0.85);
}

export function useBandejaPdf() {
    const fuentesRef = useRef<Map<string, FuentePdfCargada>>(new Map());
    const secuenciaRef = useRef<number>(1);

    const [hojas, setHojas] = useState<HojaPdfBandeja[]>([]);
    const [cargandoPdf, setCargandoPdf] = useState<boolean>(false);
    const [errorPdf, setErrorPdf] = useState<string | null>(null);

    const generarUid = (prefijo: string): string => {
        const actual = secuenciaRef.current;
        secuenciaRef.current += 1;
        return `${prefijo}_${Date.now()}_${actual}`;
    };

    const cargarArchivosPdf = useCallback(async (archivosEntrada: FileList | File[]) => {
        const lista = Array.from(archivosEntrada).filter((f) => f.type === 'application/pdf' || f.name.toLowerCase().endsWith('.pdf'));

        if (lista.length === 0) {
            setErrorPdf('Seleccione uno o más archivos en formato PDF.');
            return;
        }

        setErrorPdf(null);
        setCargandoPdf(true);

        try {
            const pdfjs = await import('pdfjs-dist');
            pdfjs.GlobalWorkerOptions.workerSrc = new URL('pdfjs-dist/build/pdf.worker.min.mjs', import.meta.url).toString();

            const nuevasHojas: HojaPdfBandeja[] = [];

            for (const archivo of lista) {
                const buffer = await archivo.arrayBuffer();
                const copiaParaPdfLib = new Uint8Array(buffer.slice(0));
                const copiaParaPdfJs = new Uint8Array(buffer.slice(0));

                const tarea = pdfjs.getDocument({ data: copiaParaPdfJs });
                const doc = (await tarea.promise) as unknown as PdfJsDocumento;

                const fuenteId = generarUid('pdf');
                fuentesRef.current.set(fuenteId, {
                    id: fuenteId,
                    archivoNombre: archivo.name,
                    pdfBytes: copiaParaPdfLib,
                    docPdfJs: doc,
                });

                for (let num = 1; num <= doc.numPages; num++) {
                    const miniaturaUrl = await renderizarPaginaADataUrl(doc, num, 0, 340);
                    nuevasHojas.push({
                        uid: generarUid('hoja'),
                        fuenteId,
                        archivoNombre: archivo.name,
                        numeroPagina: num,
                        esCopia: false,
                        rotacion: 0,
                        miniaturaUrl,
                    });
                }
            }

            setHojas((prev) => [...prev, ...nuevasHojas]);
        } catch {
            setErrorPdf('No se pudo procesar uno de los archivos PDF. Verifique que el documento sea válido.');
        } finally {
            setCargandoPdf(false);
        }
    }, []);

    const rotarHoja = useCallback(async (uid: string, deltaGrados: 90 | -90) => {
        let objetivo: HojaPdfBandeja | undefined;
        setHojas((prev) => {
            objetivo = prev.find((h) => h.uid === uid);
            if (!objetivo) return prev;
            const nuevaRot = (((objetivo.rotacion + deltaGrados) % 360) + 360) % 360;
            return prev.map((h) => (h.uid === uid ? { ...h, rotacion: nuevaRot } : h));
        });

        // Re-renderiza la miniatura con la nueva orientacion
        const hojaActual = objetivo;
        if (!hojaActual) return;
        const fuente = fuentesRef.current.get(hojaActual.fuenteId);
        if (!fuente) return;

        const nuevaRotacion = (((hojaActual.rotacion + deltaGrados) % 360) + 360) % 360;
        try {
            const nuevaMiniatura = await renderizarPaginaADataUrl(fuente.docPdfJs, hojaActual.numeroPagina, nuevaRotacion, 340);
            setHojas((prev) => prev.map((h) => (h.uid === uid && h.rotacion === nuevaRotacion ? { ...h, miniaturaUrl: nuevaMiniatura } : h)));
        } catch {
            // Conserva la miniatura previa si falla la regeneracion
        }
    }, []);

    const duplicarHoja = useCallback((uid: string): string | null => {
        let nuevoUidGenerado: string | null = null;
        setHojas((prev) => {
            const idx = prev.findIndex((h) => h.uid === uid);
            if (idx === -1) return prev;
            const original = prev[idx];
            const nuevoUid = `copia_${Date.now()}_${secuenciaRef.current++}`;
            nuevoUidGenerado = nuevoUid;
            const copia: HojaPdfBandeja = {
                ...original,
                uid: nuevoUid,
                esCopia: true,
            };
            const siguiente = [...prev];
            siguiente.splice(idx + 1, 0, copia);
            return siguiente;
        });
        return nuevoUidGenerado;
    }, []);

    const quitarHoja = useCallback((uid: string) => {
        setHojas((prev) => prev.filter((h) => h.uid !== uid));
    }, []);

    const quitarHojasPorUids = useCallback((uids: string[]) => {
        if (uids.length === 0) return;
        const conjunto = new Set(uids);
        setHojas((prev) => prev.filter((h) => !conjunto.has(h.uid)));
    }, []);

    const limpiarBandeja = useCallback(() => {
        fuentesRef.current.clear();
        setHojas([]);
        setErrorPdf(null);
    }, []);

    const renderizarHojaEnCanvas = useCallback(async (hoja: HojaPdfBandeja, canvas: HTMLCanvasElement) => {
        const fuente = fuentesRef.current.get(hoja.fuenteId);
        if (!fuente) return;

        const pagina = await fuente.docPdfJs.getPage(hoja.numeroPagina);
        const rotacionTotal = ((((pagina.rotate ?? 0) + hoja.rotacion) % 360) + 360) % 360;
        const viewportBase = pagina.getViewport({ scale: 1, rotation: rotacionTotal });
        const anchoObjetivo = 1040;
        const escala = Math.min(2.4, Math.max(1.0, anchoObjetivo / Math.max(viewportBase.width, 1)));
        const viewport = pagina.getViewport({ scale: escala, rotation: rotacionTotal });

        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        canvas.width = Math.max(1, Math.floor(viewport.width));
        canvas.height = Math.max(1, Math.floor(viewport.height));

        await pagina.render({
            canvasContext: ctx,
            viewport,
            canvas,
        }).promise;
    }, []);

    const recortarLoteHojasComoPdf = useCallback(async (asignadas: { pagoId: number; hoja: HojaPdfBandeja }[]): Promise<Map<number, File>> => {
        const cacheOrigen = new Map<string, PDFDocument>();
        const resultado = new Map<number, File>();

        for (const { pagoId, hoja } of asignadas) {
            const fuente = fuentesRef.current.get(hoja.fuenteId);
            if (!fuente) {
                throw new Error(`No se encontró en memoria el archivo PDF ${hoja.archivoNombre}.`);
            }

            let docOrigen = cacheOrigen.get(hoja.fuenteId);
            if (!docOrigen) {
                docOrigen = await PDFDocument.load(fuente.pdfBytes);
                cacheOrigen.set(hoja.fuenteId, docOrigen);
            }

            const destino = await PDFDocument.create();
            const [paginaCopiada] = await destino.copyPages(docOrigen, [hoja.numeroPagina - 1]);

            if (hoja.rotacion !== 0) {
                const anguloPrevio = paginaCopiada.getRotation().angle;
                paginaCopiada.setRotation(degrees((anguloPrevio + hoja.rotacion) % 360));
            }

            destino.addPage(paginaCopiada);
            const bytesCortados = await destino.save();
            const baseLimpia = fuente.archivoNombre.replace(/\.pdf$/i, '').slice(0, 80) || 'voucher';

            const archivoIndividual = new File([new Uint8Array(bytesCortados)], `${baseLimpia}_pag_${hoja.numeroPagina}.pdf`, {
                type: 'application/pdf',
            });

            resultado.set(pagoId, archivoIndividual);
        }

        return resultado;
    }, []);

    return {
        hojas,
        cargandoPdf,
        errorPdf,
        cargarArchivosPdf,
        rotarHoja,
        duplicarHoja,
        quitarHoja,
        quitarHojasPorUids,
        limpiarBandeja,
        renderizarHojaEnCanvas,
        recortarLoteHojasComoPdf,
    };
}
