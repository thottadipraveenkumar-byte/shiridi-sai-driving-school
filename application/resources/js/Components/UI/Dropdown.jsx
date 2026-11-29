import { useEffect, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';

export default function Dropdown({
    trigger,
    items = [],
    align = 'right',
    className = '',
    menuWidth = 'w-56',
}) {
    const [open, setOpen] = useState(false);
    const containerRef = useRef(null);

    useEffect(() => {
        if (!open) return;
        const handleClickOutside = (e) => {
            if (containerRef.current && !containerRef.current.contains(e.target)) {
                setOpen(false);
            }
        };
        const handleEscape = (e) => {
            if (e.key === 'Escape') setOpen(false);
        };
        document.addEventListener('mousedown', handleClickOutside);
        document.addEventListener('keydown', handleEscape);
        return () => {
            document.removeEventListener('mousedown', handleClickOutside);
            document.removeEventListener('keydown', handleEscape);
        };
    }, [open]);

    return (
        <div ref={containerRef} className={`relative inline-block text-left ${className}`}>
            <div onClick={() => setOpen((prev) => !prev)}>{trigger({ open })}</div>

            {open && (
                <div
                    role="menu"
                    className={`absolute z-40 mt-2 ${menuWidth} ${
                        align === 'left' ? 'left-0' : 'right-0'
                    } rounded-[var(--radius-card)] border border-[var(--color-border)] bg-[var(--color-surface)] py-1 shadow-md`}
                >
                    {items.map((item, idx) => {
                        if (item.divider) {
                            return (
                                <div
                                    key={`div-${idx}`}
                                    role="separator"
                                    className="my-1 border-t border-[var(--color-border)]"
                                />
                            );
                        }
                        const Icon = item.icon;
                        const baseClass = `flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-sm transition-colors cursor-pointer ${
                            item.danger
                                ? 'text-[var(--color-danger)] hover:bg-[var(--color-danger-soft)]'
                                : 'text-[var(--color-ink)] hover:bg-[var(--color-surface-muted)]'
                        }`;

                        if (item.href) {
                            return (
                                <Link
                                    key={item.label}
                                    href={item.href}
                                    role="menuitem"
                                    onClick={() => setOpen(false)}
                                    className={baseClass}
                                >
                                    {Icon && <Icon className="h-4 w-4 shrink-0 opacity-75" aria-hidden="true" />}
                                    <span>{item.label}</span>
                                </Link>
                            );
                        }

                        return (
                            <button
                                key={item.label}
                                type="button"
                                role="menuitem"
                                disabled={item.disabled}
                                onClick={() => {
                                    setOpen(false);
                                    item.onClick?.();
                                }}
                                className={`${baseClass} disabled:opacity-50 disabled:cursor-not-allowed`}
                            >
                                {Icon && <Icon className="h-4 w-4 shrink-0 opacity-75" aria-hidden="true" />}
                                <span>{item.label}</span>
                            </button>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
