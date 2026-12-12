import { SigiButton, SigiInput } from '@/components/sigi';
import { Plus, Trash2 } from 'lucide-react';
import { AreaCursoItem } from '../types/personal';

export interface EditorAreasCursosProps {
    items: AreaCursoItem[];
    onChange: (items: AreaCursoItem[]) => void;
    errors?: Record<string, string | undefined>;
    disabled?: boolean;
}

export function EditorAreasCursos({ items, onChange, errors = {}, disabled = false }: EditorAreasCursosProps) {
    const totalHoras = items.reduce((acc, item) => acc + (Number.isFinite(Number(item.horas)) ? Math.max(0, Number(item.horas)) : 0), 0);

    const agregarFila = () => {
        onChange([...items, { id: null, nombre: '', horas: 2 }]);
    };

    const actualizarFila = (indice: number, parcial: Partial<AreaCursoItem>) => {
        const copia = items.map((fila, idx) => (idx === indice ? { ...fila, ...parcial } : fila));
        onChange(copia);
    };

    const quitarFila = (indice: number) => {
        onChange(items.filter((_, idx) => idx !== indice));
    };

    return (
        <div className="border-line bg-surface space-y-4 rounded-xl border p-5">
            <div className="border-line flex flex-col gap-3 border-b pb-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 className="text-ink text-[16px] font-semibold tracking-tight">Áreas o cursos a cargo y carga horaria</h3>
                </div>

                <div className="flex items-center gap-4">
                    <div className="text-right">
                        <p className="text-mute text-[11px] font-medium tracking-wide uppercase">Total calculado</p>
                        <p className="text-ink font-mono text-[22px] leading-none font-semibold">{totalHoras} h</p>
                    </div>
                    <SigiButton type="button" variant="secondary" icon={Plus} onClick={agregarFila} disabled={disabled}>
                        Agregar área / curso
                    </SigiButton>
                </div>
            </div>

            {items.length === 0 ? (
                <p className="text-mute py-3 text-[13px]">Sin áreas ni cursos registrados actualmente (carga horaria: 0 horas).</p>
            ) : (
                <div className="space-y-3">
                    {items.map((item, idx) => {
                        const errorNombre = errors[`areas_cursos.${idx}.nombre`];
                        const errorHoras = errors[`areas_cursos.${idx}.horas`];

                        return (
                            <div
                                key={item.id ? `id-${item.id}` : `row-${idx}`}
                                className="grid grid-cols-1 items-start gap-3 sm:grid-cols-[1fr_130px_auto]"
                            >
                                <SigiInput
                                    label={idx === 0 ? 'Nombre del área, curso o responsabilidad' : undefined}
                                    placeholder="Ej. Educación para el Trabajo, Matemática, Tutoría"
                                    value={item.nombre}
                                    disabled={disabled}
                                    error={errorNombre}
                                    onChange={(e) => actualizarFila(idx, { nombre: e.target.value })}
                                />
                                <SigiInput
                                    type="number"
                                    min={0}
                                    max={60}
                                    mono
                                    label={idx === 0 ? 'Horas' : undefined}
                                    value={String(item.horas ?? 0)}
                                    disabled={disabled}
                                    error={errorHoras}
                                    onChange={(e) =>
                                        actualizarFila(idx, {
                                            horas: e.target.value === '' ? 0 : Math.max(0, parseInt(e.target.value, 10) || 0),
                                        })
                                    }
                                />
                                <div className={idx === 0 ? 'sm:pt-[25px]' : ''}>
                                    <SigiButton
                                        type="button"
                                        variant="ghost"
                                        icon={Trash2}
                                        disabled={disabled}
                                        onClick={() => quitarFila(idx)}
                                        aria-label={`Quitar fila ${idx + 1}`}
                                    >
                                        Quitar
                                    </SigiButton>
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
