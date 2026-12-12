import { Search, X } from 'lucide-react';
import { KeyboardEvent, ReactNode, useEffect, useId, useMemo, useRef, useState } from 'react';

export interface SigiLiveSearchProps<T> {
    label?: string;
    placeholder?: string;
    value: string;
    onChange: (nuevoValor: string) => void;
    onSelect: (item: T) => void;
    renderItem: (item: T, activo: boolean) => ReactNode;
    getItemKey: (item: T, index: number) => string | number;
    items?: T[];
    filterItem?: (item: T, consulta: string) => boolean;
    fetchSuggestions?: (consulta: string, signal: AbortSignal) => Promise<T[]>;
    minChars?: number;
    maxResults?: number;
    showInitialOnFocus?: boolean;
    onClear?: () => void;
    disabled?: boolean;
    autoFocus?: boolean;
    error?: string;
    hint?: string;
    emptyMessage?: string;
}

export function SigiLiveSearch<T>({
    label,
    placeholder = 'Escriba para buscar y ver sugerencias rápidas...',
    value,
    onChange,
    onSelect,
    renderItem,
    getItemKey,
    items,
    filterItem,
    fetchSuggestions,
    minChars = 1,
    maxResults = 10,
    showInitialOnFocus = false,
    onClear,
    disabled = false,
    autoFocus = false,
    error,
    hint,
    emptyMessage = 'Sin coincidencias rápidas para la búsqueda actual.',
}: SigiLiveSearchProps<T>) {
    const inputId = useId();
    const [abierto, setAbierto] = useState(false);
    const [indiceActivo, setIndiceActivo] = useState(-1);
    const [remotos, setRemotos] = useState<T[]>([]);
    const [cargando, setCargando] = useState(false);
    const blurTimerRef = useRef<number | null>(null);

    const esModoLocal = Array.isArray(items);
    const consultaLimpia = value.trim();

    const sugerenciasLocales = useMemo(() => {
        if (!esModoLocal || !items) {
            return [];
        }
        if (consultaLimpia === '') {
            return showInitialOnFocus ? items.slice(0, maxResults) : [];
        }
        if (consultaLimpia.length < minChars) {
            return [];
        }
        const filtradas = filterItem ? items.filter((it) => filterItem(it, consultaLimpia)) : items;
        return filtradas.slice(0, maxResults);
    }, [esModoLocal, items, consultaLimpia, showInitialOnFocus, maxResults, minChars, filterItem]);

    useEffect(() => {
        if (esModoLocal || !fetchSuggestions) {
            return;
        }

        if (consultaLimpia.length < minChars && !(showInitialOnFocus && abierto && consultaLimpia === '')) {
            setRemotos([]);
            setCargando(false);
            return;
        }

        const abortController = new AbortController();
        setCargando(true);

        const timer = window.setTimeout(async () => {
            try {
                const data = await fetchSuggestions(consultaLimpia, abortController.signal);
                if (!abortController.signal.aborted) {
                    setRemotos(data.slice(0, maxResults));
                }
            } catch {
                if (!abortController.signal.aborted) {
                    setRemotos([]);
                }
            } finally {
                if (!abortController.signal.aborted) {
                    setCargando(false);
                }
            }
        }, 160);

        return () => {
            window.clearTimeout(timer);
            abortController.abort();
        };
    }, [esModoLocal, fetchSuggestions, consultaLimpia, minChars, maxResults, showInitialOnFocus, abierto]);

    useEffect(() => {
        return () => {
            if (blurTimerRef.current !== null) {
                window.clearTimeout(blurTimerRef.current);
            }
        };
    }, []);

    const listaVisible = esModoLocal ? sugerenciasLocales : remotos;
    const cumpleMinimo = consultaLimpia.length >= minChars || (showInitialOnFocus && consultaLimpia === '' && listaVisible.length > 0);
    const mostrarPanel = abierto && !disabled && cumpleMinimo;

    const elegirItem = (item: T) => {
        setAbierto(false);
        setIndiceActivo(-1);
        onSelect(item);
    };

    const manejarKeyDown = (e: KeyboardEvent<HTMLInputElement>) => {
        if (!mostrarPanel) {
            if (e.key === 'ArrowDown' && cumpleMinimo) {
                setAbierto(true);
            }
            return;
        }

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setIndiceActivo((prev) => (listaVisible.length === 0 ? -1 : (prev + 1) % listaVisible.length));
            return;
        }

        if (e.key === 'ArrowUp') {
            e.preventDefault();
            setIndiceActivo((prev) => (listaVisible.length === 0 ? -1 : prev <= 0 ? listaVisible.length - 1 : prev - 1));
            return;
        }

        if (e.key === 'Escape') {
            setAbierto(false);
            setIndiceActivo(-1);
            return;
        }

        if (e.key === 'Enter' && indiceActivo >= 0 && indiceActivo < listaVisible.length) {
            e.preventDefault();
            elegirItem(listaVisible[indiceActivo]);
        }
    };

    return (
        <div className="relative flex flex-col gap-1.5">
            {label && (
                <label htmlFor={inputId} className="text-ink text-[13px] font-medium">
                    {label}
                </label>
            )}

            <div className="relative">
                <Search
                    size={16}
                    strokeWidth={1.5}
                    aria-hidden="true"
                    className="text-mute pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2"
                />
                <input
                    id={inputId}
                    type="text"
                    value={value}
                    disabled={disabled}
                    autoFocus={autoFocus}
                    autoComplete="off"
                    placeholder={placeholder}
                    aria-invalid={error ? true : undefined}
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
                        onChange(e.target.value);
                        setAbierto(true);
                        setIndiceActivo(-1);
                    }}
                    onKeyDown={manejarKeyDown}
                    className={`bg-surface text-ink placeholder:text-mute focus:border-wine w-full rounded-lg border py-2 pr-9 pl-10 text-[14px] transition-colors focus:outline-none disabled:cursor-not-allowed disabled:opacity-60 ${
                        error ? 'border-debt' : 'border-line'
                    }`}
                />

                {value !== '' && !disabled && (
                    <button
                        type="button"
                        aria-label="Limpiar búsqueda"
                        onMouseDown={(e) => e.preventDefault()}
                        onClick={() => {
                            onChange('');
                            setIndiceActivo(-1);
                            onClear?.();
                        }}
                        className="text-mute hover:bg-tint hover:text-ink absolute top-1/2 right-2.5 -translate-y-1/2 rounded-md p-1"
                    >
                        <X size={16} strokeWidth={1.75} />
                    </button>
                )}
            </div>

            {mostrarPanel && (
                <div className="border-line bg-surface absolute top-full right-0 left-0 z-40 mt-1.5 max-h-80 overflow-y-auto rounded-xl border shadow-md">
                    {cargando && listaVisible.length === 0 ? (
                        <p className="text-mute px-4 py-3 text-[13px]">Buscando coincidencias rápidas...</p>
                    ) : listaVisible.length === 0 ? (
                        <p className="text-mute px-4 py-3 text-[13px]">{emptyMessage}</p>
                    ) : (
                        <ul className="divide-line divide-y">
                            {listaVisible.map((item, idx) => {
                                const activo = idx === indiceActivo;
                                return (
                                    <li key={getItemKey(item, idx)}>
                                        <button
                                            type="button"
                                            onMouseDown={(e) => {
                                                e.preventDefault();
                                                elegirItem(item);
                                            }}
                                            onMouseEnter={() => setIndiceActivo(idx)}
                                            className={`flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left text-[13px] transition-colors ${
                                                activo ? 'bg-tint text-ink' : 'bg-surface text-ink hover:bg-tint'
                                            }`}
                                        >
                                            {renderItem(item, activo)}
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>
            )}

            {hint && !error && <p className="text-mute text-[12px]">{hint}</p>}
            {error && <p className="text-debt text-[12px]">{error}</p>}
        </div>
    );
}
