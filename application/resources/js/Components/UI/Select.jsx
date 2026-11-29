import { forwardRef, useId } from 'react';
import { ChevronDown } from 'lucide-react';
import FieldWrapper from './FieldWrapper';

const Select = forwardRef(function Select(
    {
        id: providedId,
        label,
        required = false,
        hint,
        error,
        options = [],
        placeholder,
        className = '',
        wrapperClassName = '',
        children,
        ...props
    },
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
            <div className="relative">
                <select
                    ref={ref}
                    id={id}
                    required={required}
                    aria-invalid={error ? 'true' : undefined}
                    aria-describedby={describedBy}
                    className={`block h-9 w-full appearance-none rounded-[var(--radius-control)] border bg-[var(--color-surface)] pl-3 pr-9 text-sm text-[var(--color-ink)] transition-colors duration-150 disabled:bg-[var(--color-surface-muted)] disabled:text-[var(--color-ink-muted)] disabled:cursor-not-allowed ${
                        error
                            ? 'border-[var(--color-danger)] focus:border-[var(--color-danger)]'
                            : 'border-[var(--color-border-strong)] focus:border-[var(--color-brand)]'
                    } ${className}`}
                    {...props}
                >
                    {placeholder && (
                        <option value="" disabled>
                            {placeholder}
                        </option>
                    )}
                    {options.map((opt) => (
                        <option key={opt.value} value={opt.value} disabled={opt.disabled}>
                            {opt.label}
                        </option>
                    ))}
                    {children}
                </select>
                <ChevronDown
                    aria-hidden="true"
                    className="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[var(--color-ink-muted)]"
                />
            </div>
        </FieldWrapper>
    );
});

export default Select;
