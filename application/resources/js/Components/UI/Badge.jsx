const BADGE_VARIANTS = {
    neutral: 'bg-[var(--color-surface-muted)] text-[var(--color-ink-secondary)] ring-slate-200',
    success: 'bg-[var(--color-success-soft)] text-[var(--color-success-ink)] ring-emerald-200',
    warning: 'bg-[var(--color-warning-soft)] text-[var(--color-warning-ink)] ring-amber-200',
    danger: 'bg-[var(--color-danger-soft)] text-[var(--color-danger-ink)] ring-red-200',
    info: 'bg-[var(--color-info-soft)] text-[var(--color-info-ink)] ring-blue-200',
};

export default function Badge({ variant = 'neutral', dot = false, className = '', children }) {
    return (
        <span
            className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${
                BADGE_VARIANTS[variant] || BADGE_VARIANTS.neutral
            } ${className}`}
        >
            {dot && (
                <span
                    aria-hidden="true"
                    className="h-1.5 w-1.5 rounded-full bg-current opacity-80"
                />
            )}
            {children}
        </span>
    );
}
