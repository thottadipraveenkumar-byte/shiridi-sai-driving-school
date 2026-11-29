import { useId, useRef, useState } from 'react';

export default function Tabs({ tabs = [], defaultTab, value, onChange, className = '' }) {
    const baseId = useId();
    const [internalTab, setInternalTab] = useState(defaultTab || tabs[0]?.id);
    const activeId = value !== undefined ? value : internalTab;
    const tabRefs = useRef([]);

    const selectTab = (id) => {
        if (value === undefined) setInternalTab(id);
        onChange?.(id);
    };

    const handleKeyDown = (e, index) => {
        if (!tabs.length) return;
        let nextIndex = null;
        if (e.key === 'ArrowRight') nextIndex = (index + 1) % tabs.length;
        else if (e.key === 'ArrowLeft') nextIndex = (index - 1 + tabs.length) % tabs.length;
        else if (e.key === 'Home') nextIndex = 0;
        else if (e.key === 'End') nextIndex = tabs.length - 1;

        if (nextIndex !== null) {
            e.preventDefault();
            const target = tabs[nextIndex];
            if (!target.disabled) {
                selectTab(target.id);
                tabRefs.current[nextIndex]?.focus();
            }
        }
    };

    const activeTab = tabs.find((t) => t.id === activeId) || tabs[0];

    return (
        <div className={className}>
            <div
                role="tablist"
                aria-orientation="horizontal"
                className="flex flex-wrap gap-1 border-b border-[var(--color-border)]"
            >
                {tabs.map((tab, index) => {
                    const selected = tab.id === activeId;
                    return (
                        <button
                            key={tab.id}
                            ref={(el) => (tabRefs.current[index] = el)}
                            id={`${baseId}-tab-${tab.id}`}
                            role="tab"
                            type="button"
                            aria-selected={selected}
                            aria-controls={`${baseId}-panel-${tab.id}`}
                            tabIndex={selected ? 0 : -1}
                            disabled={tab.disabled}
                            onClick={() => selectTab(tab.id)}
                            onKeyDown={(e) => handleKeyDown(e, index)}
                            className={`relative -mb-px inline-flex items-center gap-2 border-b-2 px-3.5 py-2.5 text-sm font-medium transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed ${
                                selected
                                    ? 'border-[var(--color-brand)] text-[var(--color-ink)]'
                                    : 'border-transparent text-[var(--color-ink-secondary)] hover:text-[var(--color-ink)] hover:border-slate-300'
                            }`}
                        >
                            {tab.label}
                            {tab.badge !== undefined && (
                                <span className="rounded-full bg-[var(--color-surface-muted)] px-2 py-0.5 text-xs tabular-nums text-[var(--color-ink-secondary)]">
                                    {tab.badge}
                                </span>
                            )}
                        </button>
                    );
                })}
            </div>
            {activeTab && (
                <div
                    id={`${baseId}-panel-${activeTab.id}`}
                    role="tabpanel"
                    aria-labelledby={`${baseId}-tab-${activeTab.id}`}
                    className="pt-4"
                >
                    {activeTab.content}
                </div>
            )}
        </div>
    );
}
