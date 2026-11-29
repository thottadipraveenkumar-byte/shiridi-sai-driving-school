import { useEffect, useId, useRef } from 'react';
import { X } from 'lucide-react';

const MAX_WIDTHS = {
    sm: 'max-w-md',
    md: 'max-w-lg',
    lg: 'max-w-2xl',
};

export default function Dialog({
    open,
    onClose,
    title,
    description,
    size = 'md',
    footer,
    children,
}) {
    const titleId = useId();
    const descId = useId();
    const panelRef = useRef(null);
    const previousFocusRef = useRef(null);

    useEffect(() => {
        if (!open) return;
        previousFocusRef.current = document.activeElement;
        panelRef.current?.focus();

        const handleKeyDown = (e) => {
            if (e.key === 'Escape') {
                onClose?.();
            }
        };
        document.addEventListener('keydown', handleKeyDown);
        document.body.style.overflow = 'hidden';

        return () => {
            document.removeEventListener('keydown', handleKeyDown);
            document.body.style.overflow = '';
            previousFocusRef.current?.focus?.();
        };
    }, [open, onClose]);

    if (!open) return null;

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div
                aria-hidden="true"
                onClick={() => onClose?.()}
                className="fixed inset-0 bg-slate-900/40 backdrop-blur-[1px] transition-opacity"
            />
            <div
                ref={panelRef}
                role="dialog"
                aria-modal="true"
                aria-labelledby={title ? titleId : undefined}
                aria-describedby={description ? descId : undefined}
                tabIndex={-1}
                className={`relative z-10 w-full ${
                    MAX_WIDTHS[size] || MAX_WIDTHS.md
                } rounded-[var(--radius-card)] border border-[var(--color-border)] bg-[var(--color-surface)] shadow-lg outline-none`}
            >
                <div className="flex items-start justify-between gap-4 border-b border-[var(--color-border)] px-5 py-4">
                    <div>
                        {title && (
                            <h2 id={titleId} className="text-base font-semibold text-[var(--color-ink)]">
                                {title}
                            </h2>
                        )}
                        {description && (
                            <p id={descId} className="mt-1 text-sm text-[var(--color-ink-secondary)]">
                                {description}
                            </p>
                        )}
                    </div>
                    <button
                        type="button"
                        onClick={() => onClose?.()}
                        aria-label="Close dialog"
                        className="rounded-md p-1 text-[var(--color-ink-muted)] hover:bg-[var(--color-surface-muted)] hover:text-[var(--color-ink)] cursor-pointer"
                    >
                        <X className="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>
                <div className="px-5 py-4 text-sm text-[var(--color-ink)]">{children}</div>
                {footer && (
                    <div className="flex flex-wrap items-center justify-end gap-2 border-t border-[var(--color-border)] bg-[var(--color-canvas)] px-5 py-3 rounded-b-[var(--radius-card)]">
                        {footer}
                    </div>
                )}
            </div>
        </div>
    );
}
