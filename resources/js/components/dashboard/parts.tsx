import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Panel } from '@/components/erp';
import { intlLocale, t, tc } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { TabIcon } from '@/components/shell/tab-icon';
import type { Tone } from './types';

/* The dashboard's building blocks. They print the shared classes (hr-card, hr-badge) and the dash-* ones in
 * public/assets/css/dashboard.css, so colours and spacing are the same as on every other staff page. */

export const num = (value: number | string) =>
    Number(value).toFixed(1).replace(/\.0$/, '');
export const pct = (value: number | null) =>
    value === null ? '—' : `${num(value)}%`;
export const plural = (n: number, word: string) =>
    tc(`:count ${word}|:count ${word}s`, n);
export const capitalize = (text: string) =>
    text.charAt(0).toUpperCase() + text.slice(1);

/** A date as written in the data, with the parts asked for ("Wed, Dec 23"). */
export const day = (value: string, options: Intl.DateTimeFormatOptions) =>
    new Date(value.slice(0, 10) + 'T12:00:00').toLocaleDateString(
        intlLocale(),
        options,
    );
export const shortDay = (value: string) =>
    day(value, { month: 'short', day: 'numeric' });
export const weekDay = (value: string) =>
    day(value, { weekday: 'short', month: 'short', day: 'numeric' });

export function Section({
    id,
    title,
    icon: Glyph,
    note,
    actions,
    children,
}: {
    id: string;
    title: ReactNode;
    icon: LucideIcon;
    note?: ReactNode;
    actions?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section aria-labelledby={id}>
            <div className="dash-section-head">
                <div>
                    <h2 id={id} className="dash-section-title">
                        <Glyph aria-hidden="true" />
                        {title}
                    </h2>
                    {note && <p className="dash-section-note">{note}</p>}
                </div>
                {actions}
            </div>
            {children}
        </section>
    );
}

export function Card({
    title,
    aside,
    children,
    className,
}: {
    title: ReactNode;
    aside?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <Panel title={<h3>{title}</h3>} actions={aside} className={className}>
            {children}
        </Panel>
    );
}

export function CardLink({
    href,
    children,
}: {
    href: string | null;
    children: ReactNode;
}) {
    return href ? (
        <a className="hr-link" href={href}>
            {children}
        </a>
    ) : null;
}

export function Kpi({
    label,
    icon,
    value,
    note,
    href,
    extra,
    warn,
}: {
    label: string;
    icon: string;
    value: ReactNode;
    note: ReactNode;
    href?: string | null;
    extra?: ReactNode;
    warn?: boolean;
}) {
    const body = (
        <>
            <div className="dash-kpi-label">
                <TabIcon name={icon} />
                {label}
            </div>
            <div className="dash-kpi-value">{value}</div>
            <div className="dash-kpi-note">{note}</div>
            {extra}
        </>
    );
    const className = cn('dash-kpi', warn && 'is-warn');
    return href ? (
        <a href={href} className={className}>
            {body}
        </a>
    ) : (
        <div className={className}>{body}</div>
    );
}

export function Badge({ tone, children }: { tone: Tone; children: ReactNode }) {
    return <span className={`hr-badge hr-badge-${tone}`}>{children}</span>;
}

/** Initials, a day number or an icon in front of a list row. */
export function Avatar({
    children,
    tone,
}: {
    children: ReactNode;
    tone?: Tone;
}) {
    return (
        <span
            aria-hidden="true"
            className={cn('dash-avatar', tone && `tone-${tone}`)}
        >
            {children}
        </span>
    );
}

export function Bar({
    label,
    value,
    max,
    text,
}: {
    label: string;
    value: number;
    max: number;
    text: string;
}) {
    const width = Math.min(100, (value / Math.max(max, 0.01)) * 100);
    return (
        <div className="hr-bar-row">
            <span title={label}>{label}</span>
            <div className="hr-progress" role="img" aria-label={text}>
                <span style={{ width: `${width}%` }} />
            </div>
            <span>{num(value)}</span>
        </div>
    );
}

/** The same numbers as a chart, for people who cannot read the picture. */
export function ChartTable({ children }: { children: ReactNode }) {
    return (
        <details className="dash-more-rows">
            <summary>{t('Show as table')}</summary>
            <div className="ui-table-scroll mt-2 max-h-72 overflow-auto">
                <table className="ui-table">{children}</table>
            </div>
        </details>
    );
}

export { EmptyState, FilterPills, List, ListRow } from '@/components/erp';
