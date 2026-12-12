import { Link } from '@inertiajs/react';
import { ArrowLeft, LucideIcon } from 'lucide-react';
import { ReactNode } from 'react';

export interface SigiPageHeaderProps {
    eyebrow?: string;
    title: string;
    subtitle?: string;
    actions?: ReactNode;
    icon?: LucideIcon;
    backHref?: string;
    onBack?: () => void;
    backLabel?: string;
}

export function SigiPageHeader({ eyebrow, title, subtitle, actions, backHref, onBack, backLabel = 'Volver' }: SigiPageHeaderProps) {
    const tieneRetorno = Boolean(onBack || backHref);

    return (
        <header className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between print:hidden">
            <div className="min-w-0 space-y-1">
                {tieneRetorno && (
                    <div>
                        {onBack ? (
                            <button
                                type="button"
                                onClick={onBack}
                                className="text-mute hover:text-ink inline-flex cursor-pointer items-center gap-1.5 text-[12.5px] font-medium transition-colors"
                            >
                                <ArrowLeft size={14} strokeWidth={1.75} />
                                <span>{backLabel}</span>
                            </button>
                        ) : (
                            <Link
                                href={backHref!}
                                className="text-mute hover:text-ink inline-flex items-center gap-1.5 text-[12.5px] font-medium transition-colors"
                            >
                                <ArrowLeft size={14} strokeWidth={1.75} />
                                <span>{backLabel}</span>
                            </Link>
                        )}
                    </div>
                )}

                {eyebrow && !tieneRetorno && <p className="text-mute text-[12px] font-medium">{eyebrow}</p>}

                <h1 className="text-ink text-[22px] leading-tight font-semibold tracking-tight sm:text-[24px]">{title}</h1>

                {subtitle && <p className="text-mute max-w-2xl text-[13px] leading-relaxed">{subtitle}</p>}
            </div>

            {actions && <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div>}
        </header>
    );
}
