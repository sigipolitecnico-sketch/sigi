import { LucideIcon } from 'lucide-react';
import { ButtonHTMLAttributes, forwardRef } from 'react';

export type SigiButtonVariant = 'primary' | 'secondary' | 'ghost' | 'danger';

export interface SigiButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: SigiButtonVariant;
    icon?: LucideIcon;
    loading?: boolean;
}

const variantClasses: Record<SigiButtonVariant, string> = {
    primary: 'bg-ink text-page border border-ink px-3.5 py-2 hover:opacity-90',
    secondary: 'bg-surface text-ink border border-line px-3.5 py-2 hover:bg-tint hover:border-line-strong',
    ghost: 'bg-transparent text-mute border border-transparent px-2.5 py-1.5 hover:bg-tint hover:text-ink',
    danger: 'bg-debt-soft text-debt border border-debt-line px-3.5 py-2 hover:opacity-90',
};

export const SigiButton = forwardRef<HTMLButtonElement, SigiButtonProps>(function SigiButton(
    { variant = 'primary', icon: Icon, loading = false, disabled, className = '', children, type = 'button', ...props },
    ref,
) {
    const isDisabled = disabled || loading;

    return (
        <button
            ref={ref}
            type={type}
            disabled={isDisabled}
            className={`inline-flex items-center justify-center gap-2 rounded-lg text-[13px] leading-tight font-medium transition-all select-none disabled:cursor-not-allowed disabled:opacity-50 ${variantClasses[variant]} ${className}`.trim()}
            {...props}
        >
            {Icon && (
                <Icon
                    size={15}
                    strokeWidth={1.75}
                    className={variant === 'primary' ? 'text-page' : variant === 'danger' ? 'text-debt' : 'text-mute'}
                />
            )}
            {children}
        </button>
    );
});
