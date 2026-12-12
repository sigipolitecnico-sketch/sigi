import { ChevronDown } from 'lucide-react';
import { forwardRef, SelectHTMLAttributes, useId } from 'react';

export interface SigiSelectOption {
    value: string | number;
    label: string;
}

export interface SigiSelectProps extends SelectHTMLAttributes<HTMLSelectElement> {
    label?: string;
    options: SigiSelectOption[];
    error?: string;
    hint?: string;
}

export const SigiSelect = forwardRef<HTMLSelectElement, SigiSelectProps>(function SigiSelect(
    { label, options, error, hint, id, className = '', ...props },
    ref,
) {
    const generatedId = useId();
    const selectId = id ?? generatedId;

    return (
        <div className="flex flex-col gap-1.5">
            {label && (
                <label htmlFor={selectId} className="text-ink text-[13px] font-medium">
                    {label}
                </label>
            )}
            <div className="relative">
                <select
                    ref={ref}
                    id={selectId}
                    aria-invalid={error ? true : undefined}
                    className={`bg-surface text-ink focus:border-wine w-full appearance-none rounded-lg border py-2 pr-9 pl-3.5 text-[14px] transition-colors focus:outline-none disabled:cursor-not-allowed disabled:opacity-60 ${
                        error ? 'border-debt' : 'border-line'
                    } ${className}`.trim()}
                    {...props}
                >
                    {options.map((opt) => (
                        <option key={String(opt.value)} value={opt.value}>
                            {opt.label}
                        </option>
                    ))}
                </select>
                <ChevronDown
                    size={16}
                    strokeWidth={1.75}
                    aria-hidden="true"
                    className="text-mute pointer-events-none absolute top-1/2 right-2.5 -translate-y-1/2"
                />
            </div>
            {hint && !error && <p className="text-mute text-[12px]">{hint}</p>}
            {error && <p className="text-debt text-[12px]">{error}</p>}
        </div>
    );
});
