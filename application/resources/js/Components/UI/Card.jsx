export function Card({ className = '', children }) {
    return (
        <section
            className={`rounded-[var(--radius-card)] border border-[var(--color-border)] bg-[var(--color-surface)] shadow-xs ${className}`}
        >
            {children}
        </section>
    );
}

export function CardHeader({ title, description, action, className = '' }) {
    return (
        <div
            className={`flex flex-wrap items-start justify-between gap-3 border-b border-[var(--color-border)] px-5 py-4 ${className}`}
        >
            <div className="min-w-0">
                {title && <h2 className="text-base font-semibold text-[var(--color-ink)]">{title}</h2>}
                {description && (
                    <p className="mt-0.5 text-sm text-[var(--color-ink-secondary)]">{description}</p>
                )}
            </div>
            {action && <div className="shrink-0">{action}</div>}
        </div>
    );
}

export function CardBody({ className = '', children }) {
    return <div className={`px-5 py-4 ${className}`}>{children}</div>;
}

export function CardFooter({ className = '', children }) {
    return (
        <div
            className={`border-t border-[var(--color-border)] bg-[var(--color-canvas)] px-5 py-3 rounded-b-[var(--radius-card)] ${className}`}
        >
            {children}
        </div>
    );
}
