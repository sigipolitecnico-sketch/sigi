import { ReactNode } from 'react';

export interface SigiCodeBadgeProps {
    children: ReactNode;
    className?: string;
}

/**
 * Recuadro para códigos institucionales (DNI/documento, SIAGIE, código patrimonial,
 * código único, código de taller y N.º de voucher) en JetBrains Mono.
 */
export function SigiCodeBadge({ children, className = '' }: SigiCodeBadgeProps) {
    return (
        <span
            className={`border-line bg-tint/60 text-ink inline-block rounded-md border px-2 py-0.5 font-mono text-[12px] leading-[1.4] font-medium ${className}`.trim()}
        >
            {children}
        </span>
    );
}
