import { forwardRef, useId } from 'react';
import FieldWrapper from './FieldWrapper';

const Input = forwardRef(function Input(
    { id: providedId, label, required = false, hint, error, className = '', wrapperClassName = '', ...props },
    ref
) {
    const generatedId = useId();
    const id = providedId || generatedId;
    const describedBy = error ? `${id}-error` : hint ? `${id}-hint` : undefined;

    return (
        <FieldWrapper
            id={id}
            label={label}
            required={required}
            hint={hint}
            error={error}
            className={wrapperClassName}
        >
            <input
                ref={ref}
                id={id}
                required={required}
                aria-invalid={error ? 'true' : undefined}
                aria-describedby={describedBy}
                className={`block w-full rounded-[var(--radius-control)] border bg-[var(--color-surface)] px-3 py-2 text-sm text-[var(--color-ink)] placeholder:text-[var(--color-ink-muted)] transition-colors duration-150 disabled:bg-[var(--color-surface-muted)] disabled:text-[var(--color-ink-muted)] disabled:cursor-not-allowed ${
                    error
                        ? 'border-[var(--color-danger)] focus:border-[var(--color-danger)]'
                        : 'border-[var(--color-border-strong)] focus:border-[var(--color-brand)]'
                } ${className}`}
                {...props}
            />
        </FieldWrapper>
    );
});

export default Input;
