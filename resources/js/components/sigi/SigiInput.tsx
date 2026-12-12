import { forwardRef, InputHTMLAttributes, useId } from 'react';

export interface SigiInputProps extends InputHTMLAttributes<HTMLInputElement> {
    label?: string;
    error?: string;
    hint?: string;
    mono?: boolean;
}

export const SigiInput = forwardRef<HTMLInputElement, SigiInputProps>(function SigiInput(
    { label, error, hint, mono = false, id, className = '', ...props },
    ref,
) {
    const generatedId = useId();
    const inputId = id ?? generatedId;

    return (
        <div className="flex flex-col gap-1.5">
            {label && (
                <label htmlFor={inputId} className="text-ink text-[13px] font-medium">
                    {label}
                </label>
            )}
            <input
                ref={ref}
                id={inputId}
                aria-invalid={error ? true : undefined}
                className={`bg-surface text-ink placeholder:text-mute focus:border-wine w-full rounded-lg border px-3.5 py-2 text-[14px] transition-colors focus:outline-none ${
                    error ? 'border-debt' : 'border-line'
                } ${mono ? 'font-mono text-[13px]' : 'font-sans'} ${className}`.trim()}
                {...props}
            />
            {hint && !error && <p className="text-mute text-[12px]">{hint}</p>}
            {error && <p className="text-debt text-[12px]">{error}</p>}
        </div>
    );
});
