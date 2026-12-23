import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Short rows of people, guests or items inside a Panel; a table with columns is a DataTable. */
export function List({
    children,
    label,
}: {
    children: ReactNode;
    label?: string;
}) {
    return (
        <ul className="hr-list" aria-label={label}>
            {children}
        </ul>
    );
}

export function ListRow({
    lead,
    title,
    sub,
    end,
}: {
    lead?: ReactNode;
    title: ReactNode;
    sub?: ReactNode;
    end?: ReactNode;
}) {
    return (
        <li>
            {lead}
            <div className="hr-list-main">
                <div className="hr-list-title">{title}</div>
                {sub && <div className="hr-list-sub">{sub}</div>}
            </div>
            {end && <div className="hr-list-end">{end}</div>}
        </li>
    );
}

/** Buttons above a list that show one kind of row at a time. */
export function FilterPills<K extends string>({
    label,
    active,
    onChange,
    items,
}: {
    label: string;
    active: K;
    onChange: (key: K) => void;
    items: { key: K; label: string; count?: number }[];
}) {
    return (
        <div role="group" aria-label={label} className="hr-pills">
            {items.map((item) => (
                <button
                    key={item.key}
                    type="button"
                    aria-pressed={active === item.key}
                    onClick={() => onChange(item.key)}
                    className={cn(
                        'hr-pill',
                        active === item.key && 'is-active',
                    )}
                >
                    {item.label}
                    {item.count !== undefined && (
                        <span className="hr-count">{item.count}</span>
                    )}
                </button>
            ))}
        </div>
    );
}
