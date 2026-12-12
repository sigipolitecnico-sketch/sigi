import { SigiCodeBadge, SigiInput, SigiLiveSearch, SigiSelect } from '@/components/sigi';
import { sigiFetch } from '@/lib/sigi-fetch';
import { X } from 'lucide-react';
import { useState } from 'react';
import { ApoderadoResumen } from '../types/oficina';

export interface ValoresEstudianteYApoderado {
    apellido_paterno: string;
    apellido_materno: string;
    nombres: string;
    tipo_documento: string;
    numero_documento: string;
    codigo_siagie: string;
    direccion: string;
    apoderado_id: number | '';
    apoderado_apellidos: string;
    apoderado_nombres: string;
    apoderado_tipo_documento: string;
    apoderado_numero_documento: string;
    apoderado_telefono: string;
}

interface CamposEstudianteYApoderadoProps {
    data: ValoresEstudianteYApoderado;
    errors: Partial<Record<string, string>>;
    disabled?: boolean;
    onChange: <K extends keyof ValoresEstudianteYApoderado>(campo: K, valor: ValoresEstudianteYApoderado[K]) => void;
}

const opcionesTipoDocumento = [
    { value: '', label: 'Sin documento / Pendiente' },
    { value: 'dni', label: 'DNI (8 dígitos)' },
    { value: 'ce', label: 'Carné de Extranjería (CE)' },
    { value: 'pasaporte', label: 'Pasaporte' },
    { value: 'otro', label: 'Otro documento (4 a 15 caract.)' },
];

export function CamposEstudianteYApoderado({ data, errors, disabled = false, onChange }: CamposEstudianteYApoderadoProps) {
    const [busquedaApoderado, setBusquedaApoderado] = useState('');

    const seleccionarApoderado = (apo: ApoderadoResumen) => {
        onChange('apoderado_id', apo.id);
        onChange('apoderado_apellidos', apo.apellidos);
        onChange('apoderado_nombres', apo.nombres);
        onChange('apoderado_tipo_documento', apo.tipo_documento ?? '');
        onChange('apoderado_numero_documento', apo.numero_documento ?? '');
        onChange('apoderado_telefono', apo.telefono ?? '');
        setBusquedaApoderado('');
    };

    const desvincularApoderadoSeleccionado = () => {
        onChange('apoderado_id', '');
    };

    return (
        <div className="space-y-6">
            {/* Datos del estudiante */}
            <section className="border-line bg-surface space-y-4 rounded-xl border p-5">
                <div className="border-line border-b pb-3">
                    <h2 className="text-ink text-[16px] font-semibold tracking-tight">Datos del estudiante</h2>
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <SigiInput
                        label="Apellido paterno *"
                        value={data.apellido_paterno}
                        onChange={(e) => onChange('apellido_paterno', e.target.value)}
                        error={errors.apellido_paterno}
                        disabled={disabled}
                        required
                    />
                    <SigiInput
                        label="Apellido materno"
                        value={data.apellido_materno}
                        onChange={(e) => onChange('apellido_materno', e.target.value)}
                        error={errors.apellido_materno}
                        disabled={disabled}
                    />
                    <SigiInput
                        label="Nombres *"
                        value={data.nombres}
                        onChange={(e) => onChange('nombres', e.target.value)}
                        error={errors.nombres}
                        disabled={disabled}
                        required
                    />
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <SigiSelect
                        label="Tipo de documento"
                        value={data.tipo_documento}
                        onChange={(e) => {
                            const nuevo = e.target.value;
                            onChange('tipo_documento', nuevo);
                            if (nuevo === '') {
                                onChange('numero_documento', '');
                            }
                        }}
                        options={opcionesTipoDocumento}
                        error={errors.tipo_documento}
                        disabled={disabled}
                    />
                    <SigiInput
                        label="N.º de documento"
                        mono
                        value={data.numero_documento}
                        onChange={(e) => onChange('numero_documento', e.target.value)}
                        placeholder={data.tipo_documento === 'dni' ? '8 dígitos exactos' : 'Opcional si no seleccionó tipo'}
                        error={errors.numero_documento}
                        disabled={disabled || data.tipo_documento === ''}
                    />
                    <SigiInput
                        label="Código SIAGIE (14 dígitos)"
                        mono
                        maxLength={14}
                        value={data.codigo_siagie}
                        onChange={(e) => onChange('codigo_siagie', e.target.value)}
                        placeholder="Opcional · 14 dígitos oficiales"
                        error={errors.codigo_siagie}
                        disabled={disabled}
                    />
                </div>

                <SigiInput
                    label="Dirección domiciliaria"
                    value={data.direccion}
                    onChange={(e) => onChange('direccion', e.target.value)}
                    placeholder="Av., calle, urbanización o referencia actual"
                    error={errors.direccion}
                    disabled={disabled}
                />
            </section>

            {/* Datos del apoderado */}
            <section className="border-line bg-surface space-y-4 rounded-xl border p-5">
                <div className="border-line flex flex-col gap-2 border-b pb-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 className="text-ink text-[16px] font-semibold tracking-tight">Padre, madre o apoderado</h2>
                    </div>
                    {data.apoderado_id !== '' && (
                        <div className="flex items-center gap-2">
                            <SigiCodeBadge>Ficha apoderado #{data.apoderado_id}</SigiCodeBadge>
                            {!disabled && (
                                <button
                                    type="button"
                                    onClick={desvincularApoderadoSeleccionado}
                                    className="border-line text-mute hover:bg-tint hover:text-ink inline-flex items-center gap-1 rounded-[4px] border px-2 py-1 text-[12px]"
                                >
                                    <X size={14} strokeWidth={1.5} />
                                    Nuevo apoderado
                                </button>
                            )}
                        </div>
                    )}
                </div>

                {!disabled && (
                    <div className="border-line bg-page rounded-[4px] border p-4">
                        <SigiLiveSearch<ApoderadoResumen>
                            label="Reutilizar apoderado ya registrado (hermanos en el colegio)"
                            value={busquedaApoderado}
                            onChange={setBusquedaApoderado}
                            placeholder="Escriba DNI o apellidos del apoderado para ver sugerencias..."
                            fetchSuggestions={async (q, signal) => {
                                const resp = await sigiFetch(`${route('oficina.apoderados.buscar')}?q=${encodeURIComponent(q)}`, { signal });
                                if (!resp.ok) return [];
                                const json = (await resp.json()) as { apoderados?: ApoderadoResumen[] };
                                return json.apoderados ?? [];
                            }}
                            getItemKey={(apo) => apo.id}
                            onSelect={seleccionarApoderado}
                            renderItem={(apo) => (
                                <>
                                    <div className="min-w-0">
                                        <p className="text-ink font-medium">{apo.nombre_completo}</p>
                                        {apo.telefono && <p className="text-mute text-[12px]">Tel. {apo.telefono}</p>}
                                    </div>
                                    <div className="flex shrink-0 items-center gap-2">
                                        {apo.numero_documento && (
                                            <SigiCodeBadge>
                                                {(apo.tipo_documento ?? '').toUpperCase()} {apo.numero_documento}
                                            </SigiCodeBadge>
                                        )}
                                    </div>
                                </>
                            )}
                        />
                    </div>
                )}

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <SigiInput
                        label="Apellidos del apoderado"
                        value={data.apoderado_apellidos}
                        onChange={(e) => onChange('apoderado_apellidos', e.target.value)}
                        error={errors.apoderado_apellidos}
                        disabled={disabled}
                    />
                    <SigiInput
                        label="Nombres del apoderado"
                        value={data.apoderado_nombres}
                        onChange={(e) => onChange('apoderado_nombres', e.target.value)}
                        error={errors.apoderado_nombres}
                        disabled={disabled}
                    />
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <SigiSelect
                        label="Tipo doc. apoderado"
                        value={data.apoderado_tipo_documento}
                        onChange={(e) => {
                            const nuevo = e.target.value;
                            onChange('apoderado_tipo_documento', nuevo);
                            if (nuevo === '') {
                                onChange('apoderado_numero_documento', '');
                            }
                        }}
                        options={opcionesTipoDocumento}
                        error={errors.apoderado_tipo_documento}
                        disabled={disabled}
                    />
                    <SigiInput
                        label="N.º doc. apoderado"
                        mono
                        value={data.apoderado_numero_documento}
                        onChange={(e) => onChange('apoderado_numero_documento', e.target.value)}
                        error={errors.apoderado_numero_documento}
                        disabled={disabled || data.apoderado_tipo_documento === ''}
                    />
                    <SigiInput
                        label="Teléfono / Celular (WhatsApp)"
                        mono
                        value={data.apoderado_telefono}
                        onChange={(e) => onChange('apoderado_telefono', e.target.value)}
                        placeholder="Ej. 959123456"
                        error={errors.apoderado_telefono}
                        disabled={disabled}
                    />
                </div>
            </section>
        </div>
    );
}
