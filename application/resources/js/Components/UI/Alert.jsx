import { AlertCircle, CheckCircle2, Info, AlertTriangle, X } from 'lucide-react';

const ALERT_STYLES = {
    info: {
        container: 'bg-[var(--color-info-soft)] border-blue-200 text-[var(--color-info-ink)]',
        Icon: Info,
    },
    success: {
        container: 'bg-[var(--color-success-soft)] border-emerald-200 text-[var(--color-success-ink)]',
        Icon: CheckCircle2,
    },
    warning: {
        container: 'bg-[var(--color-warning-soft)] border-amber-200 text-[var(--color-warning-ink)]',
        Icon: AlertTriangle,
    },
    danger: {
        container: 'bg-[var(--color-danger-soft)] border-red-200 text-[var(--color-danger-ink)]',
        Icon: AlertCircle,
    },
};

export default function Alert({ variant = 'info', title, onDismiss, className = '', children }) {
    const config = ALERT_STYLES[variant] || ALERT_STYLES.info;
    const Icon = config.Icon;

    return (
        <div
            role={variant === 'danger' ? 'alert' : 'status'}
            className={`flex items-start gap-3 rounded-[var(--radius-card)] border px-4 py-3 text-sm ${config.container} ${className}`}
        >
            <Icon className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            <div className="min-w-0 flex-1">
                {title && <p className="font-semibold">{title}</p>}
                {children && <div className={title ? 'mt-0.5 opacity-95' : ''}>{children}</div>}
            </div>
            {onDismiss && (
                <button
                    type="button"
                    onClick={onDismiss}
                    aria-label="Dismiss alert"
                    className="rounded p-0.5 opacity-70 hover:opacity-100 cursor-pointer"
                >
                    <X className="h-4 w-4" aria-hidden="true" />
                </button>
            )}
        </div>
    );
}
