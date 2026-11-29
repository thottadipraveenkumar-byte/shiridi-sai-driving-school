import Breadcrumbs from '../Components/UI/Breadcrumbs';

export default function PageHeader({
    title,
    subtitle,
    breadcrumbs = [],
    actions,
    className = '',
}) {
    return (
        <header className={`mb-6 ${className}`}>
            {breadcrumbs.length > 0 && <Breadcrumbs items={breadcrumbs} className="mb-2" />}
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="min-w-0">
                    <h1 className="text-[22px] leading-[30px] font-semibold tracking-tight text-[var(--color-ink)]">
                        {title}
                    </h1>
                    {subtitle && (
                        <p className="mt-1 text-sm text-[var(--color-ink-secondary)]">{subtitle}</p>
                    )}
                </div>
                {actions && <div className="flex flex-wrap items-center gap-2 shrink-0">{actions}</div>}
            </div>
        </header>
    );
}
