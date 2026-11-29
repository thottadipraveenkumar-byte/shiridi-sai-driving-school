import { useId } from 'react';

export default function RadioGroup({
    name,
    label,
    options = [],
    value,
    onChange,
    error,
    required = false,
    className = '',
}) {
    const groupId = useId();

    return (
        <fieldset className={`space-y-2 ${className}`}>
            {label && (
                <legend className="text-sm font-medium text-[var(--color-ink)]">
                    {label}
                    {required && (
                        <span className="ml-1 text-[var(--color-danger)]" aria-hidden="true">
                            *
                        </span>
                    )}
                </legend>
            )}
            <div className="space-y-2">
                {options.map((opt) => {
                    const optionId = `${groupId}-${opt.value}`;
                    return (
                        <div key={opt.value} className="flex items-start gap-2.5">
                            <input
                                id={optionId}
                                name={name}
                                type="radio"
                                value={opt.value}
                                checked={value === opt.value}
                                onChange={() => onChange?.(opt.value)}
                                disabled={opt.disabled}
                                className="mt-0.5 h-4 w-4 border-[var(--color-border-strong)] accent-[var(--color-brand)] cursor-pointer disabled:cursor-not-allowed disabled:opacity-50"
                            />
                            <div className="text-sm leading-5">
                                <label
                                    htmlFor={optionId}
                                    className="font-medium text-[var(--color-ink)] cursor-pointer select-none"
                                >
                                    {opt.label}
                                </label>
                                {opt.description && (
                                    <p className="text-xs text-[var(--color-ink-muted)] mt-0.5">
                                        {opt.description}
                                    </p>
                                )}
                            </div>
                        </div>
                    );
                })}
            </div>
            {error && (
                <p role="alert" className="text-xs font-medium text-[var(--color-danger)]">
                    {error}
                </p>
            )}
        </fieldset>
    );
}
