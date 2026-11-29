import { createContext, useCallback, useContext, useState } from 'react';
import { AlertCircle, CheckCircle2, Info, AlertTriangle, X } from 'lucide-react';

const ToastContext = createContext(null);

const TOAST_ICONS = {
    info: Info,
    success: CheckCircle2,
    warning: AlertTriangle,
    danger: AlertCircle,
};

const TOAST_ACCENT = {
    info: 'text-[var(--color-info)]',
    success: 'text-[var(--color-success)]',
    warning: 'text-[var(--color-warning)]',
    danger: 'text-[var(--color-danger)]',
};

export function ToastProvider({ children }) {
    const [toasts, setToasts] = useState([]);

    const dismiss = useCallback((id) => {
        setToasts((prev) => prev.filter((t) => t.id !== id));
    }, []);

    const toast = useCallback(
        ({ title, description, variant = 'info', duration = 4500 }) => {
            const id = `${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
            setToasts((prev) => [...prev, { id, title, description, variant }]);
            if (duration > 0) {
                setTimeout(() => dismiss(id), duration);
            }
            return id;
        },
        [dismiss]
    );

    return (
        <ToastContext.Provider value={{ toast, dismiss }}>
            {children}
            <div
                aria-live="polite"
                aria-atomic="false"
                className="pointer-events-none fixed bottom-4 right-4 z-50 flex w-full max-w-sm flex-col gap-2 px-4 sm:px-0"
            >
                {toasts.map((item) => {
                    const Icon = TOAST_ICONS[item.variant] || Info;
                    return (
                        <div
                            key={item.id}
                            role="status"
                            className="pointer-events-auto flex items-start gap-3 rounded-[var(--radius-card)] border border-[var(--color-border)] bg-[var(--color-surface)] p-4 shadow-md"
                        >
                            <Icon
                                className={`mt-0.5 h-4 w-4 shrink-0 ${TOAST_ACCENT[item.variant] || TOAST_ACCENT.info}`}
                                aria-hidden="true"
                            />
                            <div className="min-w-0 flex-1 text-sm">
                                {item.title && (
                                    <p className="font-semibold text-[var(--color-ink)]">{item.title}</p>
                                )}
                                {item.description && (
                                    <p className="mt-0.5 text-xs text-[var(--color-ink-secondary)]">
                                        {item.description}
                                    </p>
                                )}
                            </div>
                            <button
                                type="button"
                                onClick={() => dismiss(item.id)}
                                aria-label="Dismiss notification"
                                className="rounded p-0.5 text-[var(--color-ink-muted)] hover:text-[var(--color-ink)] cursor-pointer"
                            >
                                <X className="h-4 w-4" aria-hidden="true" />
                            </button>
                        </div>
                    );
                })}
            </div>
        </ToastContext.Provider>
    );
}

export function useToast() {
    const ctx = useContext(ToastContext);
    if (!ctx) {
        throw new Error('useToast must be used inside a ToastProvider');
    }
    return ctx;
}
