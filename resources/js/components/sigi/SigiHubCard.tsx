import { Link } from '@inertiajs/react';
import { LucideIcon } from 'lucide-react';

export type SigiHubTone = 'wine' | 'info' | 'ok' | 'pend' | 'violet';

export interface SigiHubCardProps {
    title: string;
    href?: string;
    onClick?: () => void;
    icon: LucideIcon;
    tone?: SigiHubTone;
    badge?: string | number;
    caption?: string;
}

const accentBottomLine: Record<SigiHubTone, string> = {
    info: 'from-[#0070F3]/25 via-[#0070F3]/5 to-transparent group-hover:border-b-[#0070F3]/60',
    wine: 'from-[#E5484D]/25 via-[#E5484D]/5 to-transparent group-hover:border-b-[#E5484D]/60',
    ok: 'from-[#10B981]/25 via-[#10B981]/5 to-transparent group-hover:border-b-[#10B981]/60',
    pend: 'from-[#F5A623]/25 via-[#F5A623]/5 to-transparent group-hover:border-b-[#F5A623]/60',
    violet: 'from-[#8B5CF6]/25 via-[#8B5CF6]/5 to-transparent group-hover:border-b-[#8B5CF6]/60',
};

/**
 * Botón grande limpio: ícono grande de trazo puro en el centro (cero caja cuadrada)
 * y título centrado debajo. Soporta navegación Inertia (href) o subvistas internas (onClick).
 */
export function SigiHubCard({ title, href, onClick, icon: Icon, tone = 'info', badge, caption }: SigiHubCardProps) {
    const mostrarBadge = badge !== undefined && badge !== null && badge !== '';
    const cardClasses = `group relative flex h-[176px] w-full cursor-pointer flex-col items-center justify-center gap-4 overflow-hidden rounded-2xl border border-line bg-surface px-5 text-center transition-all duration-150 hover:border-line-strong hover:bg-tint/40 ${accentBottomLine[tone]}`;

    const contenido = (
        <>
            <span
                aria-hidden="true"
                className={`pointer-events-none absolute inset-x-0 bottom-0 h-16 bg-gradient-to-t opacity-0 transition-opacity duration-200 group-hover:opacity-100 ${accentBottomLine[tone]}`}
            />

            {mostrarBadge && (
                <span className="bg-tint text-mute absolute top-3 right-3 rounded-[5px] px-2 py-0.5 font-mono text-[11px] font-medium tabular-nums">
                    {badge}
                </span>
            )}

            <Icon
                size={46}
                strokeWidth={1.45}
                className="text-ink/85 group-hover:text-ink relative z-10 transition-transform duration-150 group-hover:scale-105"
            />

            <span className="relative z-10 space-y-0.5">
                <span className="text-ink block text-[15px] leading-snug font-medium tracking-tight">{title}</span>
                {caption && <span className="text-mute block text-[12px]">{caption}</span>}
            </span>
        </>
    );

    if (onClick && !href) {
        return (
            <button type="button" onClick={onClick} className={cardClasses}>
                {contenido}
            </button>
        );
    }

    return (
        <Link href={href ?? '#'} onClick={onClick} className={cardClasses}>
            {contenido}
        </Link>
    );
}
