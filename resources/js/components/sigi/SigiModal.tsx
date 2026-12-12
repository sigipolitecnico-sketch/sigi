import { ArrowLeft } from 'lucide-react';
import { ReactNode, useEffect } from 'react';
import { SigiButton } from './SigiButton';

export interface SigiModalProps {
    open: boolean;
    onClose: () => void;
    title: string;
    subtitle?: string;
    children: ReactNode;
    footer?: ReactNode;
    maxWidthClass?: string;
}

/**
 * Vista amplia de formulario institucional: cubre el área de trabajo principal sin doble scroll
 * y conserva intacto el estado de la pantalla anterior al pulsar Volver o Escape.
 */
export function SigiModal({ open, onClose, title, subtitle, children, footer }: SigiModalProps) {
    useEffect(() => {
        if (!open) {
            return;
        }

        const prevOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const handleKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                onClose();
            }
        };
        window.addEventListener('keydown', handleKey);

        return () => {
            document.body.style.overflow = prevOverflow;
            window.removeEventListener('keydown', handleKey);
        };
    }, [open, onClose]);

    if (!open) {
        return null;
    }

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-label={title}
            className="bg-page text-ink fixed inset-0 z-40 overflow-y-auto lg:top-[var(--sigi-top-h,0px)] lg:left-[var(--sigi-sidebar-w,0px)]"
        >
            <div className="mx-auto w-full max-w-[1360px] space-y-5 px-5 py-6 lg:px-10 lg:py-8">
                <header className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <h2 className="text-ink text-[22px] leading-tight font-semibold tracking-tight sm:text-[24px]">{title}</h2>
                        {subtitle && <p className="text-mute max-w-3xl text-[13.5px]">{subtitle}</p>}
                    </div>

                    <div className="shrink-0">
                        <SigiButton type="button" variant="secondary" icon={ArrowLeft} onClick={onClose}>
                            Volver
                        </SigiButton>
                    </div>
                </header>

                <div className="border-line bg-surface overflow-hidden rounded-xl border shadow-xs">
                    <div className="p-6 sm:p-8">{children}</div>

                    {footer && (
                        <div className="border-line bg-tint/50 flex flex-wrap items-center justify-end gap-2.5 border-t px-6 py-4 sm:px-8">
                            {footer}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
