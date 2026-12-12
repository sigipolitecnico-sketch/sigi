import { Check, ChevronDown, Search, X } from 'lucide-react';
import { KeyboardEvent, useEffect, useId, useMemo, useRef, useState } from 'react';

export interface SigiSearchableOption {
    value: string | number;
    label: string;
    keywords?: string;
}

export interface SigiSearchableSelectProps {
    label?: string;
    options: SigiSearchableOption[];
    value: string | number;
    onChange: (value: string) => void;
    placeholder?: string;
    searchPlaceholder?: string;
    emptyMessage?: string;
    allowEmpty?: boolean;
    emptyOptionLabel?: string;
    disabled?: boolean;
    error?: string;
    hint?: string;
    id?: string;
}

function normalizarBusqueda(texto: string): string {
    return texto
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();
}

/**
 * Lista desplegable con buscador integrado conectada a catálogos institucionales (ej. Ambientes).
 * Ignora tildes, mayúsculas y espacios dobles al filtrar, e impide texto libre fuera del catálogo.
 */
export function SigiSearchableSelect({
    label,
    options,
    value,
    onChange,
    placeholder = 'Seleccione una opción...',
    searchPlaceholder = 'Buscar en la lista...',
    emptyMessage = 'No se encontraron coincidencias.',
    allowEmpty = false,
    emptyOptionLabel = 'Todos / Sin selección',
    disabled = false,
    error,
    hint,
    id,
}: SigiSearchableSelectProps) {
    const generatedId = useId();
    const triggerId = id ?? generatedId;

    const [abierto, setAbierto] = useState(false);
    const [busqueda, setBusqueda] = useState('');
    const [indiceActivo, setIndiceActivo] = useState(0);

    const contenedorRef = useRef<HTMLDivElement | null>(null);
    const inputRef = useRef<HTMLInputElement | null>(null);

    const valorActualStr = value === null || value === undefined ? '' : String(value);

    const opcionSeleccionada = useMemo(() => options.find((opt) => String(opt.value) === valorActualStr) ?? null, [options, valorActualStr]);

    const opcionesFiltradas = useMemo(() => {
        const consulta = normalizarBusqueda(busqueda);
        if (consulta === '') {
            return options;
        }
        return options.filter((opt) => {
            const base = normalizarBusqueda(`${opt.label} ${opt.keywords ?? ''}`);
            return base.includes(consulta);
        });
    }, [options, busqueda]);

    useEffect(() => {
        if (!abierto) {
            return;
        }

        const timer = window.setTimeout(() => {
            inputRef.current?.focus();
        }, 10);

        const manejarClickFuera = (e: MouseEvent) => {
            if (contenedorRef.current && !contenedorRef.current.contains(e.target as Node)) {
                setAbierto(false);
                setBusqueda('');
            }
        };

        document.addEventListener('mousedown', manejarClickFuera);
        return () => {
            window.clearTimeout(timer);
            document.removeEventListener('mousedown', manejarClickFuera);
        };
    }, [abierto]);

    useEffect(() => {
        setIndiceActivo(0);
    }, [busqueda]);

    const seleccionar = (nuevoValor: string | number) => {
        onChange(String(nuevoValor));
        setAbierto(false);
        setBusqueda('');
    };

    const manejarKeyDown = (e: KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'Escape') {
            e.preventDefault();
            setAbierto(false);
            setBusqueda('');
            return;
        }
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setIndiceActivo((prev) => (opcionesFiltradas.length === 0 ? 0 : (prev + 1) % opcionesFiltradas.length));
            return;
        }
        if (e.key === 'ArrowUp') {
            e.preventDefault();
            setIndiceActivo((prev) => (opcionesFiltradas.length === 0 ? 0 : prev <= 0 ? opcionesFiltradas.length - 1 : prev - 1));
            return;
        }
        if (e.key === 'Enter') {
            e.preventDefault();
            const elegida = opcionesFiltradas[indiceActivo];
            if (elegida) {
                seleccionar(elegida.value);
            }
        }
    };

    return (
        <div ref={contenedorRef} className="relative flex flex-col gap-1.5">
            {label && (
                <label htmlFor={triggerId} className="text-ink text-[13px] font-medium">
                    {label}
                </label>
            )}

            <button
                id={triggerId}
                type="button"
                disabled={disabled}
                aria-haspopup="listbox"
                aria-expanded={abierto}
                aria-invalid={error ? true : undefined}
                onClick={() => {
                    if (!disabled) {
                        setAbierto((prev) => !prev);
                    }
                }}
                className={`bg-surface focus:border-wine flex w-full items-center justify-between gap-2 rounded-lg border py-2 pr-2.5 pl-3.5 text-left text-[14px] transition-colors focus:outline-none disabled:cursor-not-allowed disabled:opacity-60 ${
                    error ? 'border-debt' : 'border-line'
                }`}
            >
                <span className={`truncate ${opcionSeleccionada ? 'text-ink' : 'text-mute'}`}>
                    {opcionSeleccionada ? opcionSeleccionada.label : allowEmpty && valorActualStr === '' ? emptyOptionLabel : placeholder}
                </span>

                <ChevronDown
                    size={16}
                    strokeWidth={1.75}
                    aria-hidden="true"
                    className={`text-mute shrink-0 transition-transform ${abierto ? 'rotate-180' : ''}`}
                />
            </button>

            {abierto && !disabled && (
                <div role="listbox" className="border-line bg-surface absolute top-full right-0 left-0 z-50 mt-1 overflow-hidden rounded-xl border">
                    <div className="border-line flex items-center gap-2 border-b px-3 py-2">
                        <Search size={14} strokeWidth={1.75} className="text-mute shrink-0" />
                        <input
                            ref={inputRef}
                            type="text"
                            value={busqueda}
                            onChange={(e) => setBusqueda(e.target.value)}
                            onKeyDown={manejarKeyDown}
                            placeholder={searchPlaceholder}
                            className="text-ink placeholder:text-mute w-full bg-transparent text-[13px] focus:outline-none"
                        />
                        {busqueda !== '' && (
                            <button type="button" onClick={() => setBusqueda('')} aria-label="Limpiar búsqueda" className="text-mute hover:text-ink">
                                <X size={14} strokeWidth={1.75} />
                            </button>
                        )}
                    </div>

                    <div className="max-h-56 overflow-y-auto py-1">
                        {allowEmpty && busqueda.trim() === '' && (
                            <button
                                type="button"
                                onClick={() => seleccionar('')}
                                className={`hover:bg-tint flex w-full items-center justify-between px-3.5 py-2 text-left text-[13px] transition-colors ${
                                    valorActualStr === '' ? 'text-ink font-medium' : 'text-mute'
                                }`}
                            >
                                <span>{emptyOptionLabel}</span>
                                {valorActualStr === '' && <Check size={14} strokeWidth={1.75} className="text-ink" />}
                            </button>
                        )}

                        {opcionesFiltradas.length === 0 ? (
                            <p className="text-mute px-3.5 py-3 text-[12.5px]">{emptyMessage}</p>
                        ) : (
                            opcionesFiltradas.map((opt, idx) => {
                                const seleccionado = String(opt.value) === valorActualStr;
                                const activo = idx === indiceActivo;
                                return (
                                    <button
                                        key={String(opt.value)}
                                        type="button"
                                        role="option"
                                        aria-selected={seleccionado}
                                        onMouseEnter={() => setIndiceActivo(idx)}
                                        onClick={() => seleccionar(opt.value)}
                                        className={`flex w-full items-center justify-between gap-2 px-3.5 py-2 text-left text-[13px] transition-colors ${
                                            activo ? 'bg-tint text-ink' : 'text-ink hover:bg-tint/70'
                                        } ${seleccionado ? 'font-medium' : ''}`}
                                    >
                                        <span className="truncate">{opt.label}</span>
                                        {seleccionado && <Check size={14} strokeWidth={1.75} className="text-ink shrink-0" />}
                                    </button>
                                );
                            })
                        )}
                    </div>
                </div>
            )}

            {hint && !error && <p className="text-mute text-[12px]">{hint}</p>}
            {error && <p className="text-debt text-[12px]">{error}</p>}
        </div>
    );
}
