import { SigiCodeBadge, SigiStatusText } from '@/components/sigi';
import { router } from '@inertiajs/react';
import { ChevronRight, Search, X } from 'lucide-react';
import { KeyboardEvent, useEffect, useId, useMemo, useRef, useState } from 'react';

export interface EstudianteBuscadorHistorial {
    estudiante_id: number;
    nombre_completo: string;
    tipo_documento: string | null;
    numero_documento: string | null;
    codigo_siagie: string | null;
    grado: string;
    seccion: string;
    taller_codigo: string;
    taller_nombre: string;
    ultimo_anio: number;
    apoderado_nombre: string | null;
    apoderado_telefono: string | null;
    deuda_historica: number;
}

interface BuscadorHistorialEstudianteProps {
    estudiantes: EstudianteBuscadorHistorial[];
}

export function BuscadorHistorialEstudiante({ estudiantes }: BuscadorHistorialEstudianteProps) {
    const inputId = useId();
    const [consulta, setConsulta] = useState('');
    const [abierto, setAbierto] = useState(false);
    const [indiceActivo, setIndiceActivo] = useState(-1);
    const blurTimerRef = useRef<number | null>(null);

    useEffect(() => {
        return () => {
            if (blurTimerRef.current !== null) {
                window.clearTimeout(blurTimerRef.current);
            }
        };
    }, []);

    const consultaLimpia = consulta.trim().toLowerCase();

    const sugerencias = useMemo(() => {
        if (consultaLimpia === '') {
            return [];
        }

        return estudiantes
            .filter((e) => {
                const texto = [
                    e.nombre_completo,
                    e.numero_documento ?? '',
                    e.codigo_siagie ?? '',
                    `${e.grado} ${e.seccion}`,
                    e.taller_codigo,
                    e.taller_nombre,
                    e.apoderado_nombre ?? '',
                    e.apoderado_telefono ?? '',
                    String(e.ultimo_anio),
                ]
                    .join(' ')
                    .toLowerCase();

                return texto.includes(consultaLimpia);
            })
            .slice(0, 10);
    }, [consultaLimpia, estudiantes]);

    const mostrarPanel = abierto && consultaLimpia !== '';

    const irAlPerfil = (estudianteId: number) => {
        setAbierto(false);
        setIndiceActivo(-1);
        router.visit(route('talleres.estudiantes.historial', estudianteId));
    };

    const manejarKeyDown = (e: KeyboardEvent<HTMLInputElement>) => {
        if (!mostrarPanel) {
            return;
        }

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setIndiceActivo((prev) => (sugerencias.length === 0 ? -1 : (prev + 1) % sugerencias.length));
            return;
        }

        if (e.key === 'ArrowUp') {
            e.preventDefault();
            setIndiceActivo((prev) => (sugerencias.length === 0 ? -1 : prev <= 0 ? sugerencias.length - 1 : prev - 1));
            return;
        }

        if (e.key === 'Escape') {
            setAbierto(false);
            setIndiceActivo(-1);
            return;
        }

        if (e.key === 'Enter' && sugerencias.length > 0) {
            e.preventDefault();
            const indice = indiceActivo >= 0 && indiceActivo < sugerencias.length ? indiceActivo : 0;
            irAlPerfil(sugerencias[indice].estudiante_id);
        }
    };

    return (
        <section aria-label="Buscador de perfil de alumno" className="border-line bg-surface rounded-2xl border p-4 shadow-2xs">
            <label htmlFor={inputId} className="text-ink mb-2 block text-[13.5px] font-medium">
                Buscar alumno
            </label>

            <div className="relative">
                <Search
                    size={17}
                    strokeWidth={1.6}
                    aria-hidden="true"
                    className="text-mute pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2"
                />
                <input
                    id={inputId}
                    type="text"
                    value={consulta}
                    autoComplete="off"
                    onFocus={() => {
                        if (blurTimerRef.current !== null) {
                            window.clearTimeout(blurTimerRef.current);
                        }
                        setAbierto(true);
                    }}
                    onBlur={() => {
                        blurTimerRef.current = window.setTimeout(() => {
                            setAbierto(false);
                            setIndiceActivo(-1);
                        }, 170);
                    }}
                    onChange={(e) => {
                        setConsulta(e.target.value);
                        setAbierto(true);
                        setIndiceActivo(-1);
                    }}
                    onKeyDown={manejarKeyDown}
                    placeholder="Apellidos, nombres, DNI, SIAGIE, grado o taller..."
                    className="border-line bg-page text-ink placeholder:text-mute focus:border-wine w-full rounded-xl border py-2.5 pr-10 pl-10 text-[14px] transition-colors focus:outline-none"
                />

                {consulta !== '' && (
                    <button
                        type="button"
                        aria-label="Limpiar búsqueda"
                        onMouseDown={(e) => e.preventDefault()}
                        onClick={() => {
                            setConsulta('');
                            setIndiceActivo(-1);
                        }}
                        className="text-mute hover:bg-tint hover:text-ink absolute top-1/2 right-2.5 -translate-y-1/2 rounded-lg p-1"
                    >
                        <X size={16} strokeWidth={1.75} />
                    </button>
                )}

                {mostrarPanel && (
                    <div className="border-line bg-surface absolute top-full right-0 left-0 z-40 mt-1.5 max-h-96 overflow-y-auto rounded-xl border shadow-lg">
                        {sugerencias.length === 0 ? (
                            <p className="text-mute px-4 py-3 text-[13px]">Sin coincidencias.</p>
                        ) : (
                            <ul className="divide-line divide-y">
                                {sugerencias.map((est, idx) => {
                                    const activo = idx === indiceActivo;
                                    const etiquetaTaller = est.taller_codigo === 'SIN' ? 'Sin taller' : `${est.taller_codigo} · ${est.taller_nombre}`;

                                    return (
                                        <li key={est.estudiante_id}>
                                            <button
                                                type="button"
                                                onMouseEnter={() => setIndiceActivo(idx)}
                                                onMouseDown={(e) => {
                                                    e.preventDefault();
                                                    irAlPerfil(est.estudiante_id);
                                                }}
                                                className={`flex w-full items-center justify-between gap-4 px-4 py-3 text-left transition-colors ${
                                                    activo ? 'bg-tint' : 'hover:bg-tint/70'
                                                }`}
                                            >
                                                <div className="min-w-0 space-y-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="text-ink truncate text-[14px] font-medium">{est.nombre_completo}</span>
                                                        <SigiCodeBadge>
                                                            {est.grado} {est.seccion}
                                                        </SigiCodeBadge>
                                                        <SigiCodeBadge>{etiquetaTaller}</SigiCodeBadge>
                                                    </div>
                                                    <div className="text-mute flex flex-wrap items-center gap-3 text-[12px]">
                                                        {est.numero_documento && (
                                                            <span className="font-mono">
                                                                {(est.tipo_documento ?? 'DOC').toUpperCase()} {est.numero_documento}
                                                            </span>
                                                        )}
                                                        {est.codigo_siagie && <span className="font-mono">SIAGIE {est.codigo_siagie}</span>}
                                                    </div>
                                                </div>

                                                <div className="flex shrink-0 items-center gap-2.5">
                                                    {est.deuda_historica > 0 ? (
                                                        <SigiStatusText tone="deuda">Debe S/ {est.deuda_historica.toFixed(2)}</SigiStatusText>
                                                    ) : (
                                                        <SigiStatusText tone="ok">Al día</SigiStatusText>
                                                    )}
                                                    <ChevronRight size={16} strokeWidth={1.75} className="text-mute" />
                                                </div>
                                            </button>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </div>
                )}
            </div>
        </section>
    );
}
