import { AlertTriangle, CheckCircle2, Info, LucideIcon } from 'lucide-react';
import { ReactNode, useEffect } from 'react';
import { SigiButton } from './SigiButton';

export type SigiConfirmTone = 'danger' | 'warning' | 'info' | 'ok';

export interface SigiConfirmModalProps {
    open: boolean;
    onClose: () => void;
    onConfirm: () => void;
    title: string;
    description?: ReactNode;
    children?: ReactNode;
    confirmLabel?: string;
    cancelLabel?: string;
    tone?: SigiConfirmTone;
    icon?: LucideIcon;
    loading?: boolean;
    confirmDisabled?: boolean;
}

const topBarClasses: Record<SigiConfirmTone, string> = {
    danger: 'bg-[#E5484D]',
    warning: 'bg-[#F5A623]',
    info: 'bg-[#0070F3]',
    ok: 'bg-[#10B981]',
};

const borderClasses: Record<SigiConfirmTone, string> = {
    danger: 'border-debt-line',
    warning: 'border-pend-line',
    info: 'border-info-line',
    ok: 'border-ok-line',
};

const iconColorClasses: Record<SigiConfirmTone, string> = {
    danger: 'text-debt',
    warning: 'text-pend',
    info: 'text-info',
    ok: 'text-ok',
};

const defaultIcons: Record<SigiConfirmTone, LucideIcon> = {
    danger: AlertTriangle,
    warning: AlertTriangle,
    info: Info,
    ok: CheckCircle2,
};

/**
 * Ventana modal centrada y llamativa para confirmación de acciones críticas o cambios de estado.
 * Cumple SISTEMA_DISENO.md: ícono de trazo puro sin caja de color alrededor, contraste alto y foco claro.
 */
export function SigiConfirmModal({
    open,
    onClose,
    onConfirm,
    title,
    description,
    children,
    confirmLabel = 'Confirmar acción',
    cancelLabel = 'Cancelar',
    tone = 'warning',
    icon,
    loading = false,
    confirmDisabled = false,
}: SigiConfirmModalProps) {
    useEffect(() => {
        if (!open) {
            return;
        }

        const handleKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape' && !loading) {
                e.stopPropagation();
                onClose();
            }
        };
        window.addEventListener('keydown', handleKey);

        return () => {
            window.removeEventListener('keydown', handleKey);
        };
    }, [open, onClose, loading]);

    if (!open) {
        return null;
    }

    const IconComponent = icon ?? defaultIcons[tone];

    return (
        <div
            role="alertdialog"
            aria-modal="true"
            aria-label={title}
            className="fixed inset-0 z-50 flex items-center justify-center bg-black/65 p-4 backdrop-blur-[2px]"
            onClick={() => {
                if (!loading) {
                    onClose();
                }
            }}
        >
            <div
                className={`bg-surface text-ink relative w-full max-w-[500px] overflow-hidden rounded-2xl border-2 ${borderClasses[tone]}`}
                onClick={(e) => e.stopPropagation()}
            >
                <div aria-hidden="true" className={`h-1.5 w-full ${topBarClasses[tone]}`} />

                <div className="space-y-4 p-6 sm:p-7">
                    <div className="flex flex-col items-center gap-3 text-center">
                        <IconComponent size={38} strokeWidth={1.6} aria-hidden="true" className={iconColorClasses[tone]} />
                        <h3 className="text-ink text-[18px] leading-snug font-semibold tracking-tight sm:text-[19px]">{title}</h3>
                        {description && <div className="text-mute text-[13.5px] leading-relaxed">{description}</div>}
                    </div>

                    {children && <div className="space-y-3 pt-1 text-left text-[13px]">{children}</div>}

                    <div className="border-line flex flex-col-reverse items-stretch justify-center gap-2.5 border-t pt-4 sm:flex-row sm:items-center">
                        <SigiButton type="button" variant="secondary" disabled={loading} onClick={onClose} className="sm:min-w-[130px]">
                            {cancelLabel}
                        </SigiButton>

                        <SigiButton
                            type="button"
                            variant={tone === 'danger' ? 'danger' : 'primary'}
                            loading={loading}
                            disabled={confirmDisabled || loading}
                            onClick={onConfirm}
                            className="sm:min-w-[160px]"
                        >
                            {confirmLabel}
                        </SigiButton>
                    </div>
                </div>
            </div>
        </div>
    );
}
