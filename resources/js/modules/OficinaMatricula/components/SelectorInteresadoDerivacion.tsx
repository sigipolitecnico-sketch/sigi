import { SigiCodeBadge, SigiInput, SigiLiveSearch } from '@/components/sigi';
import { sigiFetch } from '@/lib/sigi-fetch';
import { useState } from 'react';
import { ApoderadoResumen, PersonalOpcionLookup } from '../types/oficina';

export type ModoInteresado = 'personal' | 'apoderado' | 'texto';

interface SelectorInteresadoDerivacionProps {
    modo: ModoInteresado;
    personalId: number | '';
    apoderadoId: number | '';
    textoLibre: string;
    etiquetaSeleccionada: string;
    errores: Partial<Record<string, string>>;
    onModoChange: (nuevoModo: ModoInteresado) => void;
    onPersonalSelect: (persona: PersonalOpcionLookup) => void;
    onApoderadoSelect: (apoderado: ApoderadoResumen) => void;
    onTextoChange: (texto: string) => void;
}

export function SelectorInteresadoDerivacion({
    modo,
    personalId,
    apoderadoId,
    textoLibre,
    etiquetaSeleccionada,
    errores,
    onModoChange,
    onPersonalSelect,
    onApoderadoSelect,
    onTextoChange,
}: SelectorInteresadoDerivacionProps) {
    const [termino, setTermino] = useState('');

    const cambiarModo = (nuevo: ModoInteresado) => {
        setTermino('');
        onModoChange(nuevo);
    };

    return (
        <div className="border-line bg-page space-y-3.5 rounded-[4px] border p-4 sm:p-5">
            <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <span className="text-ink text-[13px] font-medium">Interesado / Remitente (exactamente uno) *</span>
                <div className="border-line bg-surface inline-flex rounded-[4px] border p-1">
                    {(
                        [
                            ['personal', 'Personal I.E.'],
                            ['apoderado', 'Apoderado'],
                            ['texto', 'Externo / Libre'],
                        ] as const
                    ).map(([clave, etiqueta]) => {
                        const activo = modo === clave;
                        return (
                            <button
                                key={clave}
                                type="button"
                                onClick={() => cambiarModo(clave)}
                                className={`rounded-[3px] px-3.5 py-1.5 text-[13px] font-medium transition-colors ${
                                    activo ? 'bg-wine text-wine-ink' : 'text-mute hover:text-ink'
                                }`}
                            >
                                {etiqueta}
                            </button>
                        );
                    })}
                </div>
            </div>

            {errores.interesado_modo && <p className="text-debt text-[12px]">{errores.interesado_modo}</p>}

            {modo === 'texto' ? (
                <SigiInput
                    label="Nombre completo o institución externa *"
                    value={textoLibre}
                    onChange={(e) => onTextoChange(e.target.value)}
                    placeholder="Ej. UGEL Arequipa Norte / Exalumno Juan Pérez..."
                    error={errores.interesado_texto}
                />
            ) : (
                <div className="space-y-2.5">
                    {((modo === 'personal' && personalId !== '') || (modo === 'apoderado' && apoderadoId !== '')) && (
                        <div className="border-line bg-surface flex items-center justify-between rounded-[4px] border px-3.5 py-2.5 text-[13px]">
                            <div>
                                <span className="text-mute">Seleccionado: </span>
                                <span className="text-ink font-medium">{etiquetaSeleccionada}</span>
                            </div>
                            <SigiCodeBadge>{modo === 'personal' ? `Personal #${personalId}` : `Apoderado #${apoderadoId}`}</SigiCodeBadge>
                        </div>
                    )}

                    {modo === 'personal' ? (
                        <SigiLiveSearch<PersonalOpcionLookup>
                            label="Buscar trabajador de la institución"
                            value={termino}
                            onChange={setTermino}
                            placeholder="Escriba DNI, apellidos o nombres para ver sugerencias..."
                            error={errores.interesado_personal_id}
                            fetchSuggestions={async (q, signal) => {
                                const resp = await sigiFetch(`${route('oficina.derivaciones.personal')}?q=${encodeURIComponent(q)}`, { signal });
                                if (!resp.ok) return [];
                                const data = (await resp.json()) as { personal?: PersonalOpcionLookup[] };
                                return data.personal ?? [];
                            }}
                            getItemKey={(p) => p.id}
                            onSelect={(p) => {
                                onPersonalSelect(p);
                                setTermino('');
                            }}
                            renderItem={(p) => (
                                <>
                                    <div className="min-w-0">
                                        <p className="text-ink font-medium">{p.nombre_completo}</p>
                                        {p.cargo && <p className="text-mute text-[12px]">{p.cargo}</p>}
                                    </div>
                                    {p.dni && <SigiCodeBadge>{p.dni}</SigiCodeBadge>}
                                </>
                            )}
                        />
                    ) : (
                        <SigiLiveSearch<ApoderadoResumen>
                            label="Buscar apoderado registrado"
                            value={termino}
                            onChange={setTermino}
                            placeholder="Escriba DNI o apellidos del apoderado..."
                            error={errores.interesado_apoderado_id}
                            fetchSuggestions={async (q, signal) => {
                                const resp = await sigiFetch(`${route('oficina.apoderados.buscar')}?q=${encodeURIComponent(q)}`, { signal });
                                if (!resp.ok) return [];
                                const data = (await resp.json()) as { apoderados?: ApoderadoResumen[] };
                                return data.apoderados ?? [];
                            }}
                            getItemKey={(a) => a.id}
                            onSelect={(a) => {
                                onApoderadoSelect(a);
                                setTermino('');
                            }}
                            renderItem={(a) => (
                                <>
                                    <div className="min-w-0">
                                        <p className="text-ink font-medium">{a.nombre_completo}</p>
                                        {a.telefono && <p className="text-mute text-[12px]">Tel. {a.telefono}</p>}
                                    </div>
                                    {a.numero_documento && <SigiCodeBadge>{a.numero_documento}</SigiCodeBadge>}
                                </>
                            )}
                        />
                    )}
                </div>
            )}
        </div>
    );
}
