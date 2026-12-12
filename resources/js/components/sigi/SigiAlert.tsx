import { LucideIcon } from 'lucide-react';
import { ReactNode } from 'react';

export interface SigiAlertProps {
    tone?: 'info' | 'ok' | 'pendiente' | 'deuda';
    icon?: LucideIcon;
    title?: string;
    children: ReactNode;
    className?: string;
}

export function SigiAlert({ tone = 'info', icon: Icon, title, children, className = '' }: SigiAlertProps) {
    const toneStyles = {
        info: 'border-info-line bg-info-soft text-ink',
        ok: 'border-ok-line bg-ok-soft text-ink',
        pendiente: 'border-pend-line bg-pend-soft text-ink',
        deuda: 'border-debt-line bg-debt-soft text-debt',
    }[tone];

    const iconColor = tone === 'deuda' ? 'text-debt' : tone === 'pendiente' ? 'text-pend' : tone === 'ok' ? 'text-ok' : 'text-info';

    return (
        <div className={`flex items-start gap-3 rounded-xl border px-4 py-3.5 text-[13.5px] ${toneStyles} ${className}`.trim()}>
            {Icon && <Icon size={18} strokeWidth={1.75} className={`mt-0.5 shrink-0 ${iconColor}`} />}
            <div className="min-w-0 flex-1 space-y-0.5">
                {title && <p className="text-ink font-semibold">{title}</p>}
                <div className={tone === 'deuda' ? 'text-debt' : 'text-mute'}>{children}</div>
            </div>
        </div>
    );
}
