import { AlertTriangle, Inbox, Loader2 } from 'lucide-react';
import Button from './Button';

export function Spinner({ size = 'md', label = 'Loading', className = '' }) {
    const sizes = { sm: 'h-4 w-4', md: 'h-6 w-6', lg: 'h-8 w-8' };
    return (
        <span role="status" aria-label={label} className={`inline-flex items-center ${className}`}>
            <Loader2
                className={`animate-spin text-[var(--color-brand)] ${sizes[size] || sizes.md}`}
                aria-hidden="true"
            />
        </span>
    );
}

export function Skeleton({ className = 'h-4 w-full' }) {
    return (
        <div
            aria-hidden="true"
            className={`animate-pulse rounded-md bg-slate-200/80 ${className}`}
        />
    );
}

export function LoadingState({ title = 'Loading…', description }) {
    return (
        <div
            role="status"
            className="flex flex-col items-center justify-center px-6 py-12 text-center"
        >
            <Spinner size="lg" label={title} />
            <p className="mt-3 text-sm font-medium text-[var(--color-ink)]">{title}</p>
            {description && (
                <p className="mt-1 text-xs text-[var(--color-ink-muted)]">{description}</p>
            )}
        </div>
    );
}

export function EmptyState({
    icon: Icon = Inbox,
    title = 'No data available',
    description,
    action,
}) {
    return (
        <div className="flex flex-col items-center justify-center px-6 py-12 text-center">
            <div className="flex h-11 w-11 items-center justify-center rounded-full bg-[var(--color-surface-muted)] text-[var(--color-ink-muted)]">
                <Icon className="h-5 w-5" aria-hidden="true" />
            </div>
            <h3 className="mt-3 text-sm font-semibold text-[var(--color-ink)]">{title}</h3>
            {description && (
                <p className="mt-1 max-w-sm text-sm text-[var(--color-ink-secondary)]">
                    {description}
                </p>
            )}
            {action && <div className="mt-4">{action}</div>}
        </div>
    );
}

export function ErrorState({
    title = 'Unable to load content',
    description = 'Something went wrong while retrieving this view. Please try again.',
    onRetry,
    retryLabel = 'Try again',
}) {
    return (
        <div
            role="alert"
            className="flex flex-col items-center justify-center px-6 py-12 text-center"
        >
            <div className="flex h-11 w-11 items-center justify-center rounded-full bg-[var(--color-danger-soft)] text-[var(--color-danger)]">
                <AlertTriangle className="h-5 w-5" aria-hidden="true" />
            </div>
            <h3 className="mt-3 text-sm font-semibold text-[var(--color-ink)]">{title}</h3>
            <p className="mt-1 max-w-sm text-sm text-[var(--color-ink-secondary)]">{description}</p>
            {onRetry && (
                <Button variant="outline" size="sm" onClick={onRetry} className="mt-4">
                    {retryLabel}
                </Button>
            )}
        </div>
    );
}
