import { EmptyState, Skeleton } from './States';

export default function Table({
    columns = [],
    rows = [],
    keyField = 'id',
    loading = false,
    emptyTitle = 'No records found',
    emptyDescription = 'There are no items to display.',
    emptyAction,
    caption,
    className = '',
}) {
    if (loading) {
        return (
            <div className="p-5 space-y-3" aria-busy="true" aria-label="Loading table data">
                <Skeleton className="h-8 w-full" />
                <Skeleton className="h-10 w-full" />
                <Skeleton className="h-10 w-full" />
                <Skeleton className="h-10 w-3/4" />
            </div>
        );
    }

    if (!rows.length) {
        return <EmptyState title={emptyTitle} description={emptyDescription} action={emptyAction} />;
    }

    return (
        <div className={`w-full overflow-x-auto ${className}`}>
            <table className="min-w-full border-collapse text-left text-sm">
                {caption && <caption className="sr-only">{caption}</caption>}
                <thead>
                    <tr className="border-b border-[var(--color-border)] bg-[var(--color-surface-muted)]">
                        {columns.map((col) => (
                            <th
                                key={col.key}
                                scope="col"
                                className={`px-4 py-3 text-xs font-semibold uppercase tracking-wider text-[var(--color-ink-secondary)] whitespace-nowrap ${
                                    col.align === 'right' ? 'text-right' : ''
                                } ${col.headerClassName || ''}`}
                            >
                                {col.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y divide-[var(--color-border)] bg-[var(--color-surface)]">
                    {rows.map((row, rowIndex) => (
                        <tr
                            key={row[keyField] ?? rowIndex}
                            className="hover:bg-slate-50/80 transition-colors duration-100"
                        >
                            {columns.map((col) => (
                                <td
                                    key={col.key}
                                    className={`px-4 py-3 text-[var(--color-ink)] align-middle ${
                                        col.align === 'right' ? 'text-right tabular-nums' : ''
                                    } ${col.numeric ? 'tabular-nums' : ''} ${col.cellClassName || ''}`}
                                >
                                    {col.render ? col.render(row) : row[col.key]}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
