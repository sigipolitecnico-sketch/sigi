import { ReactNode } from 'react';

export type SigiSemanticTone = 'normal' | 'ok' | 'deuda' | 'pendiente' | 'info' | 'neutral';
export type SigiStatusTone = SigiSemanticTone;

export interface SigiStatusTextProps {
    tone?: SigiSemanticTone;
    children: ReactNode;
    className?: string;
}

const badgeStyles: Record<SigiSemanticTone, string> = {
    normal: 'bg-[#10B981]/14 text-[#047857] dark:bg-[#10B981]/16 dark:text-[#34D399]',
    ok: 'bg-[#10B981]/14 text-[#047857] dark:bg-[#10B981]/16 dark:text-[#34D399]',
    pendiente: 'bg-[#F5A623]/16 text-[#B45309] dark:bg-[#F5A623]/16 dark:text-[#FBBF24]',
    deuda: 'bg-[#E5484D]/14 text-[#B91C1C] dark:bg-[#E5484D]/18 dark:text-[#FF6B6E]',
    info: 'bg-[#0070F3]/13 text-[#0061D5] dark:bg-[#0070F3]/18 dark:text-[#52A8FF]',
    neutral: 'bg-tint text-mute',
};

/**
 * Etiqueta rectangular compacta estilo Vercel Observability (sin óvalo, sin borde y sin punto).
 */
export function SigiStatusText({ tone = 'normal', children, className = '' }: SigiStatusTextProps) {
    const style = badgeStyles[tone] ?? badgeStyles.normal;

    return (
        <span
            className={`inline-flex items-center rounded-[5px] px-2 py-0.5 text-[11.5px] leading-snug font-medium whitespace-nowrap ${style} ${className}`.trim()}
        >
            {children}
        </span>
    );
}
