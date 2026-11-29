export default function FieldWrapper({
    id,
    label,
    required = false,
    hint,
    error,
    className = '',
    children,
}) {
    const hintId = hint ? `${id}-hint` : undefined;
    const errorId = error ? `${id}-error` : undefined;

    return (
        <div className={`space-y-1.5 ${className}`}>
            {label && (
                <label
                    htmlFor={id}
                    className="block text-sm font-medium text-[var(--color-ink)]"
                >
                    {label}
                    {required && (
                        <span className="ml-1 text-[var(--color-danger)]" aria-hidden="true">
                            *
                        </span>
                    )}
                </label>
            )}
            {children}
            {error ? (
                <p id={errorId} role="alert" className="text-xs font-medium text-[var(--color-danger)]">
                    {error}
                </p>
            ) : (
                hint && (
                    <p id={hintId} className="text-xs text-[var(--color-ink-muted)]">
                        {hint}
                    </p>
                )
            )}
        </div>
    );
}
