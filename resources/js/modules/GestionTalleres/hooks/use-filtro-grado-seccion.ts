import { useMemo } from 'react';
import { ConceptoPagoItem, GradoOpcion, SeccionOpcion } from '../types/talleres';

/** seccion_id => cantidad de alumnos (como llega del servidor: claves en texto). */
export type ConteoPorSeccion = Record<string, number>;

interface Opcion {
    value: string;
    label: string;
}

/**
 * Opciones de Grado y Sección que solo muestran lo que tiene alumnos en el taller (o talleres)
 * consultado, con la cantidad al lado. Si no hay conteo, se muestran todas.
 * Si el grado elegido ya no está disponible, se sigue mostrando para no dejar el filtro «en blanco».
 */
export function useFiltroGradoSeccion(
    grados: GradoOpcion[],
    secciones: SeccionOpcion[],
    conteo: ConteoPorSeccion | null,
    gradoId: string,
    seccionId: string,
): { opcionesGrado: Opcion[]; opcionesSeccion: Opcion[] } {
    return useMemo(() => {
        const alumnosDe = (s: SeccionOpcion) => (conteo ? (conteo[String(s.id)] ?? 0) : null);
        const seccionesConAlumnos = secciones.filter((s) => {
            const n = alumnosDe(s);
            return n === null || n > 0 || String(s.id) === seccionId;
        });

        const totalPorGrado = new Map<number, number>();
        for (const s of seccionesConAlumnos) {
            totalPorGrado.set(s.grado_id, (totalPorGrado.get(s.grado_id) ?? 0) + (alumnosDe(s) ?? 0));
        }

        const opcionesGrado: Opcion[] = [
            { value: '', label: 'Todos los grados' },
            ...grados
                .filter((g) => totalPorGrado.has(g.id) || String(g.id) === gradoId)
                .map((g) => ({
                    value: String(g.id),
                    label: conteo
                        ? `${g.nombre} · ${totalPorGrado.get(g.id) ?? 0} ${(totalPorGrado.get(g.id) ?? 0) === 1 ? 'alumno' : 'alumnos'}`
                        : g.nombre,
                })),
        ];

        const opcionesSeccion: Opcion[] = [
            { value: '', label: gradoId ? 'Todas las secciones' : 'Todas (elija un grado para acotar)' },
            ...seccionesConAlumnos
                .filter((s) => !gradoId || String(s.grado_id) === gradoId)
                .sort((a, b) => a.grado_numero - b.grado_numero || a.letra.localeCompare(b.letra))
                .map((s) => {
                    const n = alumnosDe(s);
                    return { value: String(s.id), label: n === null ? `${s.grado} ${s.letra}` : `${s.grado} ${s.letra} · ${n}` };
                }),
        ];

        return { opcionesGrado, opcionesSeccion };
    }, [grados, secciones, conteo, gradoId, seccionId]);
}

/** Suma conteos de varios talleres (p. ej. «Todos los talleres» en Deudores). */
export function sumarConteos(porTaller: Record<string, ConteoPorSeccion>, tallerIds: string[]): ConteoPorSeccion {
    const total: ConteoPorSeccion = {};
    for (const id of tallerIds) {
        for (const [seccion, n] of Object.entries(porTaller[id] ?? {})) {
            total[seccion] = (total[seccion] ?? 0) + n;
        }
    }
    return total;
}

/** Un concepto sin grados configurados aplica a todos. */
export function conceptoAplicaAGrado(concepto: ConceptoPagoItem, gradoId: string): boolean {
    if (!gradoId) return true;
    const ids = concepto.grado_ids ?? [];
    return ids.length === 0 || ids.includes(Number(gradoId));
}
