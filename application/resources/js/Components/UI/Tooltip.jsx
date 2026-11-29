import { useId, useState } from 'react';

export default function Tooltip({ content, position = 'top', className = '', children }) {
    const [visible, setVisible] = useState(false);
    const id = useId();

    const posClasses =
        position === 'bottom'
            ? 'top-full mt-2 left-1/2 -translate-x-1/2'
            : 'bottom-full mb-2 left-1/2 -translate-x-1/2';

    return (
        <span
            className={`relative inline-flex ${className}`}
            onMouseEnter={() => setVisible(true)}
            onMouseLeave={() => setVisible(false)}
            onFocus={() => setVisible(true)}
            onBlur={() => setVisible(false)}
        >
            <span aria-describedby={visible ? id : undefined} className="inline-flex">
                {children}
            </span>
            {visible && content && (
                <span
                    id={id}
                    role="tooltip"
                    className={`pointer-events-none absolute z-40 whitespace-nowrap rounded-md bg-[var(--color-ink)] px-2.5 py-1 text-xs font-medium text-white shadow-sm ${posClasses}`}
                >
                    {content}
                </span>
            )}
        </span>
    );
}
