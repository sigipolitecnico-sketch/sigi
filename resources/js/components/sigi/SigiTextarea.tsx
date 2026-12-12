import { forwardRef, TextareaHTMLAttributes, useCallback, useEffect, useId, useRef } from 'react';

export interface SigiTextareaProps extends TextareaHTMLAttributes<HTMLTextAreaElement> {
    label?: string;
    error?: string;
    hint?: string;
}

/**
 * Textarea institucional sin tirador de deformación manual y con crecimiento vertical automático.
 */
export const SigiTextarea = forwardRef<HTMLTextAreaElement, SigiTextareaProps>(function SigiTextarea(
    { label, error, hint, id, rows = 3, className = '', onChange, value, defaultValue, ...props },
    forwardedRef,
) {
    const generatedId = useId();
    const textareaId = id ?? generatedId;
    const innerRef = useRef<HTMLTextAreaElement | null>(null);

    const setRefs = useCallback(
        (node: HTMLTextAreaElement | null) => {
            innerRef.current = node;
            if (typeof forwardedRef === 'function') {
                forwardedRef(node);
            } else if (forwardedRef) {
                forwardedRef.current = node;
            }
        },
        [forwardedRef],
    );

    const ajustarAltura = useCallback(() => {
        const el = innerRef.current;
        if (!el) return;
        const alturaMinima = Math.max(rows, 3) * 26 + 20;
        el.style.height = 'auto';
        el.style.height = `${Math.max(el.scrollHeight, alturaMinima)}px`;
    }, [rows]);

    useEffect(() => {
        ajustarAltura();
    }, [value, defaultValue, ajustarAltura]);

    return (
        <div className="flex flex-col gap-1.5">
            {label && (
                <label htmlFor={textareaId} className="text-ink text-[13px] font-medium">
                    {label}
                </label>
            )}
            <textarea
                ref={setRefs}
                id={textareaId}
                rows={Math.max(rows, 3)}
                value={value}
                defaultValue={defaultValue}
                onChange={(e) => {
                    ajustarAltura();
                    onChange?.(e);
                }}
                aria-invalid={error ? true : undefined}
                className={`bg-surface text-ink placeholder:text-mute focus:border-wine w-full resize-none overflow-hidden rounded-lg border px-3.5 py-2.5 text-[14px] leading-relaxed transition-colors focus:outline-none ${
                    error ? 'border-debt' : 'border-line'
                } ${className}`.trim()}
                {...props}
            />
            {hint && !error && <p className="text-mute text-[12px]">{hint}</p>}
            {error && <p className="text-debt text-[12px]">{error}</p>}
        </div>
    );
});
