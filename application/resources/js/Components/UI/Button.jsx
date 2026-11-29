import { forwardRef } from 'react';
import { Loader2 } from 'lucide-react';

const VARIANT_CLASSES = {
    primary:
        'bg-[var(--color-brand)] text-white hover:bg-[var(--color-brand-hover)] border border-transparent shadow-xs',
    secondary:
        'bg-[var(--color-surface-muted)] text-[var(--color-ink)] hover:bg-slate-200 border border-transparent',
    outline:
        'bg-[var(--color-surface)] text-[var(--color-ink)] hover:bg-[var(--color-surface-muted)] border border-[var(--color-border-strong)] shadow-xs',
    ghost: 'bg-transparent text-[var(--color-ink-secondary)] hover:bg-[var(--color-surface-muted)] hover:text-[var(--color-ink)] border border-transparent',
    danger: 'bg-[var(--color-danger)] text-white hover:bg-red-700 border border-transparent shadow-xs',
};

const SIZE_CLASSES = {
    sm: 'h-8 px-3 text-xs gap-1.5',
    md: 'h-9 px-4 text-sm gap-2',
    lg: 'h-11 px-5 text-sm gap-2',
};

const Button = forwardRef(function Button(
    {
        type = 'button',
        variant = 'primary',
        size = 'md',
        loading = false,
        disabled = false,
        className = '',
        children,
        ...props
    },
    ref
) {
    const isDisabled = disabled || loading;

    return (
        <button
            ref={ref}
            type={type}
            disabled={isDisabled}
            aria-busy={loading || undefined}
            className={`inline-flex items-center justify-center rounded-[var(--radius-control)] font-medium transition-colors duration-150 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed ${
                VARIANT_CLASSES[variant] || VARIANT_CLASSES.primary
            } ${SIZE_CLASSES[size] || SIZE_CLASSES.md} ${className}`}
            {...props}
        >
            {loading && <Loader2 className="h-4 w-4 animate-spin shrink-0" aria-hidden="true" />}
            {children}
        </button>
    );
});

export default Button;
