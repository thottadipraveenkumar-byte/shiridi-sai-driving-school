import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';

export default function Breadcrumbs({ items = [], className = '' }) {
    if (!items.length) return null;

    return (
        <nav aria-label="Breadcrumb" className={className}>
            <ol className="flex flex-wrap items-center gap-1.5 text-xs text-[var(--color-ink-muted)]">
                {items.map((item, idx) => {
                    const isLast = idx === items.length - 1;
                    return (
                        <li key={`${item.label}-${idx}`} className="inline-flex items-center gap-1.5">
                            {idx > 0 && (
                                <ChevronRight
                                    className="h-3.5 w-3.5 text-slate-400 shrink-0"
                                    aria-hidden="true"
                                />
                            )}
                            {isLast || !item.href ? (
                                <span
                                    aria-current={isLast ? 'page' : undefined}
                                    className={
                                        isLast
                                            ? 'font-medium text-[var(--color-ink)]'
                                            : 'text-[var(--color-ink-muted)]'
                                    }
                                >
                                    {item.label}
                                </span>
                            ) : (
                                <Link
                                    href={item.href}
                                    className="hover:text-[var(--color-ink)] transition-colors"
                                >
                                    {item.label}
                                </Link>
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}
