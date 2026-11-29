/**
 * Temporary BrandMark placeholder for Sri Shiridi Sai Driving School.
 * Encapsulated here so official logo artwork can replace it in one place
 * without modifying any layout or navigation component.
 */
export default function BrandMark({ compact = false, className = '' }) {
    return (
        <div className={`inline-flex items-center gap-2.5 select-none ${className}`}>
            <span
                aria-hidden="true"
                className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[var(--color-brand)] text-xs font-bold tracking-wider text-white ring-1 ring-inset ring-white/10"
            >
                <span className="text-[var(--color-accent-soft)]">SSS</span>
            </span>
            {!compact && (
                <div className="min-w-0 leading-tight">
                    <span className="block truncate text-sm font-semibold text-[var(--color-ink)]">
                        Sri Shiridi Sai
                    </span>
                    <span className="block truncate text-[11px] font-medium text-[var(--color-ink-muted)]">
                        Driving School
                    </span>
                </div>
            )}
        </div>
    );
}
