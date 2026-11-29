import { ChevronLeft, ChevronRight } from 'lucide-react';
import Button from './Button';

export default function Pagination({
    currentPage = 1,
    totalPages = 1,
    totalItems,
    onPageChange,
    className = '',
}) {
    if (totalPages <= 1 && !totalItems) return null;

    const pages = [];
    for (let i = 1; i <= totalPages; i++) {
        if (i === 1 || i === totalPages || Math.abs(i - currentPage) <= 1) {
            pages.push(i);
        } else if (pages[pages.length - 1] !== '...') {
            pages.push('...');
        }
    }

    return (
        <nav
            aria-label="Pagination"
            className={`flex flex-wrap items-center justify-between gap-3 text-sm ${className}`}
        >
            <p className="text-xs text-[var(--color-ink-muted)] tabular-nums">
                Page <span className="font-medium text-[var(--color-ink)]">{currentPage}</span> of{' '}
                <span className="font-medium text-[var(--color-ink)]">{totalPages}</span>
                {typeof totalItems === 'number' && ` (${totalItems} total)`}
            </p>
            <div className="flex items-center gap-1">
                <Button
                    variant="outline"
                    size="sm"
                    disabled={currentPage <= 1}
                    onClick={() => onPageChange?.(currentPage - 1)}
                    aria-label="Previous page"
                >
                    <ChevronLeft className="h-4 w-4" aria-hidden="true" />
                    <span className="hidden sm:inline">Previous</span>
                </Button>
                {pages.map((p, idx) =>
                    p === '...' ? (
                        <span key={`ellipsis-${idx}`} className="px-2 text-xs text-[var(--color-ink-muted)]">
                            …
                        </span>
                    ) : (
                        <button
                            key={p}
                            type="button"
                            onClick={() => onPageChange?.(p)}
                            aria-current={p === currentPage ? 'page' : undefined}
                            className={`h-8 min-w-8 rounded-[var(--radius-control)] px-2.5 text-xs font-medium tabular-nums transition-colors cursor-pointer ${
                                p === currentPage
                                    ? 'bg-[var(--color-brand)] text-white'
                                    : 'text-[var(--color-ink-secondary)] hover:bg-[var(--color-surface-muted)]'
                            }`}
                        >
                            {p}
                        </button>
                    )
                )}
                <Button
                    variant="outline"
                    size="sm"
                    disabled={currentPage >= totalPages}
                    onClick={() => onPageChange?.(currentPage + 1)}
                    aria-label="Next page"
                >
                    <span className="hidden sm:inline">Next</span>
                    <ChevronRight className="h-4 w-4" aria-hidden="true" />
                </Button>
            </div>
        </nav>
    );
}
