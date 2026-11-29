import { forwardRef, useId } from 'react';

const Checkbox = forwardRef(function Checkbox(
    { id: providedId, label, description, error, className = '', ...props },
    ref
) {
    const generatedId = useId();
    const id = providedId || generatedId;

    return (
        <div className={className}>
            <div className="flex items-start gap-2.5">
                <input
                    ref={ref}
                    id={id}
                    type="checkbox"
                    aria-invalid={error ? 'true' : undefined}
                    className="mt-0.5 h-4 w-4 rounded border-[var(--color-border-strong)] text-[var(--color-brand)] accent-[var(--color-brand)] cursor-pointer disabled:cursor-not-allowed disabled:opacity-50"
                    {...props}
                />
                {(label || description) && (
                    <div className="text-sm leading-5">
                        {label && (
                            <label
                                htmlFor={id}
                                className="font-medium text-[var(--color-ink)] cursor-pointer select-none"
                            >
                                {label}
                            </label>
                        )}
                        {description && (
                            <p className="text-xs text-[var(--color-ink-muted)] mt-0.5">
                                {description}
                            </p>
                        )}
                    </div>
                )}
            </div>
            {error && (
                <p role="alert" className="mt-1 text-xs font-medium text-[var(--color-danger)]">
                    {error}
                </p>
            )}
        </div>
    );
});

export default Checkbox;
