// Small building blocks shared by the migrated department pages (the legacy hr-* classes and helpers).
import { Link, usePage } from '@inertiajs/react';
import type { ReactNode, SelectHTMLAttributes } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { cn } from '@/lib/utils';

const TONES: Record<string, string[]> = {
    success: ['Approved', 'Success', 'Active', 'Verified', 'Completed', 'Hired', 'Accepted', 'Released', 'Published', 'Cleared', 'Present', 'Ready now', 'Done', 'Regularize', 'Hire', 'Ready', 'Acknowledged', 'Inside',
        'Accredited', 'Received', 'Paid', 'Posted', 'Matched', 'In use', 'Within budget', 'Good', 'Billed / Closed', 'Confirmed', 'Checked in', 'Checked out', 'Clean', 'Inspected',
        'Available', 'Served', 'Seated', 'Charged to room', 'Resolved', 'Fixed', 'Claimed', 'Shipped'],
    warning: ['Pending', 'Not verified', 'Submitted', 'Due', 'Pending Approval', 'Screening', 'Scheduled', 'Computed', 'Clearance', 'Enrolled', 'Invited', 'Assessment', 'Hold', 'Medium', '1-2 years', 'Required', 'Conflict', 'Expected', 'Filed late', 'Self-review', 'Manager review',
        'Budget check', 'Pending approval', 'Partially received', 'Partially issued', 'Partially paid', 'Unpaid', 'In progress', 'Under repair', 'Low stock', 'Fair', 'Dirty',
        'For Approval', 'Requested', 'Reopened', 'No PO', 'Preparing', 'Inquiry', 'Under maintenance', 'Reported', 'For disposal'],
    danger: ['Rejected', 'Declined', 'Terminated', 'Failed', 'Absent', 'Cancelled', 'Expired', 'No-show', 'Withdrawn', 'Returned', 'High', 'Reject', 'Do not regularize', 'Overdue',
        'Blacklisted', 'Urgent', 'Over budget', 'Out of stock', 'Poor', 'Lost', 'Out of order', 'Out of service'],
    info: ['New', 'Shortlisted', 'Interview', 'Offer', 'Sent', 'Open', 'Draft', 'Low', '3+ years', 'Goal setting', 'Issued', 'Ordered', 'In storage', 'Repair', 'Preventive',
        'Approved - Pending Confirmation', 'Confirmed / Endorsed', 'Initiated', 'Endorsed', 'Dispatched', 'On trip', 'Booked', 'Explained'],
    purple: ['Filled', 'Closed', 'Waived', 'Archived', 'Left', 'Disposed', 'Inactive', 'Void', 'Dismissed', 'Stopped', 'Not found'],
};
const LABELS: Record<string, string> = {
    'Pending Approval': 'Pending', 'Pending approval': 'Pending', Request: 'Requested', Done: 'Completed', sent: 'Sent', failed: 'Failed', pending: 'Pending',
};
const TONE_CLASS: Record<string, string> = {
    success: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200',
    warning: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200',
    danger: 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200',
    info: 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-200',
    purple: 'border-violet-200 bg-violet-50 text-violet-800 dark:border-violet-900 dark:bg-violet-950 dark:text-violet-200',
    neutral: 'border-border bg-muted text-muted-foreground',
};

/** hr_badge(): the status word with the same colour family as the legacy pages. */
export function StatusBadge({ status }: { status: string | null | undefined }) {
    const label = LABELS[status ?? ''] ?? (status ?? '');
    const tone = Object.keys(TONES).find((name) => TONES[name].includes(label)) ?? 'neutral';
    return <span className={cn('inline-flex items-center rounded-md border px-1.5 py-0.5 text-xs font-medium whitespace-nowrap', TONE_CLASS[tone])}>{label || '—'}</span>;
}

export const selectClass = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
export const linkClass = 'font-medium underline underline-offset-4';

export function Field({ label, error, children, className }: { label: ReactNode; error?: string; children: ReactNode; className?: string }) {
    return <label className={cn('grid gap-1.5 text-sm font-medium', className)}>
        <span>{label}</span>{children}<InputError message={error} />
    </label>;
}

export type Option = string | { value: string; label: string };

export function Select({ options, blank, ...props }: { options: Option[]; blank?: string } & SelectHTMLAttributes<HTMLSelectElement>) {
    return <select className={selectClass} {...props}>
        {blank !== undefined && <option value="">{blank}</option>}
        {options.map((option) => typeof option === 'string'
            ? <option key={option} value={option}>{option}</option>
            : <option key={option.value} value={option.value}>{option.label}</option>)}
    </select>;
}

export function Panel({ title, children, className, actions }: { title?: ReactNode; children: ReactNode; className?: string; actions?: ReactNode }) {
    return <Card className={cn('min-w-0', className)}>
        {title && <CardHeader className="flex flex-row items-center justify-between gap-2"><CardTitle>{title}</CardTitle>{actions}</CardHeader>}
        <CardContent className="space-y-4">{children}</CardContent>
    </Card>;
}

export function Stat({ label, value, detail }: { label: string; value: ReactNode; detail?: ReactNode }) {
    return <Card className="gap-2 py-4">
        <CardHeader><CardTitle className="text-sm text-muted-foreground">{label}</CardTitle></CardHeader>
        <CardContent>
            <p className="text-lg font-semibold tabular-nums">{value}</p>
            {detail && <p className="text-sm text-muted-foreground">{detail}</p>}
        </CardContent>
    </Card>;
}

export function Stats({ children }: { children: ReactNode }) {
    return <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{children}</div>;
}

/** A table with a header row and an empty message. Cells in `numeric` columns are right-aligned. */
export function DataTable<Row>({ label, columns, rows, rowKey, empty, footer }: {
    label: string;
    columns: { label: string; numeric?: boolean; cell: (row: Row) => ReactNode }[];
    rows: Row[];
    rowKey: (row: Row) => string;
    empty: string;
    footer?: ReactNode;
}) {
    return <div className="overflow-x-auto rounded-lg border">
        <table aria-label={label} className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
            <thead className="border-b bg-muted/40"><tr>
                {columns.map((column) => <th key={column.label} scope="col" className={column.numeric ? 'text-right' : ''}>{column.label}</th>)}
            </tr></thead>
            <tbody>
                {rows.map((row) => <tr key={rowKey(row)} className="border-b align-top last:border-0">
                    {columns.map((column) => <td key={column.label} className={column.numeric ? 'text-right tabular-nums' : ''}>{column.cell(row)}</td>)}
                </tr>)}
                {rows.length === 0 && <tr><td colSpan={columns.length} className="text-muted-foreground">{empty}</td></tr>}
            </tbody>
            {footer && <tfoot className="border-t font-semibold">{footer}</tfoot>}
        </table>
    </div>;
}

export function Tabs({ tabs, current, href, label }: { tabs: Record<string, string>; current: string; href: (tab: string) => string; label: string }) {
    if (Object.keys(tabs).length < 2) {
        return null;
    }
    return <nav className="flex flex-wrap gap-2" aria-label={label}>
        {Object.entries(tabs).map(([key, title]) => <Button key={key} asChild size="sm" variant={key === current ? 'default' : 'outline'}>
            <Link href={href(key)} aria-current={key === current ? 'page' : undefined}>{title}</Link>
        </Button>)}
    </nav>;
}

type Flash = { success?: string; info?: string; warning?: string; danger?: string };

/** The message the last action left (hr_flash). */
export function FlashMessage() {
    const { flash } = usePage<{ flash?: Flash }>().props;
    const text = flash?.danger || flash?.warning || flash?.success || flash?.info;
    if (!text) {
        return null;
    }
    const tone = flash?.danger ? 'danger' : flash?.warning ? 'warning' : flash?.success ? 'success' : 'info';
    return <p role={tone === 'danger' ? 'alert' : 'status'} className={cn('rounded-md border px-3 py-2 text-sm', TONE_CLASS[tone])}>{text}</p>;
}

export function Notice({ tone = 'warning', children }: { tone?: 'warning' | 'info' | 'danger' | 'success'; children: ReactNode }) {
    return <div className={cn('rounded-md border px-3 py-2 text-sm', TONE_CLASS[tone])}>{children}</div>;
}

export function Details({ items }: { items: [ReactNode, ReactNode][] }) {
    return <dl className="grid grid-cols-[max-content_1fr] gap-x-4 gap-y-1 text-sm">
        {items.map(([term, value], index) => <div key={index} className="contents"><dt className="text-muted-foreground">{term}</dt><dd>{value}</dd></div>)}
    </dl>;
}

export function Page({ title, children }: { title: string; children: ReactNode }) {
    return <div className="space-y-4 p-4 md:p-6">
        <h1 className="text-2xl font-semibold">{title}</h1>
        {children}
    </div>;
}

/** Previous / next links for a server-paged list. `href` builds the address of a page. */
export function Pager({ page, pages, total, href }: { page: number; pages: number; total: number; href: (page: number) => string }) {
    if (pages < 2) {
        return <p className="text-sm text-muted-foreground">{total} in all</p>;
    }
    return <nav className="flex items-center gap-3 text-sm" aria-label="Pages">
        {page > 1 ? <Link className={linkClass} href={href(page - 1)} preserveScroll>← Newer</Link> : <span className="text-muted-foreground">← Newer</span>}
        <span>Page {page} of {pages} · {total} in all</span>
        {page < pages ? <Link className={linkClass} href={href(page + 1)} preserveScroll>Older →</Link> : <span className="text-muted-foreground">Older →</span>}
    </nav>;
}

/** Query string from the non-empty values. */
export function query(values: Record<string, string | number | null | undefined>): string {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(values)) {
        if (value !== null && value !== undefined && value !== '') {
            params.set(key, String(value));
        }
    }
    const text = params.toString();
    return text ? '?' + text : '';
}

/** hr-pills: a row of filter links; the one whose value is `current` is highlighted. */
export function Pills({ label, items, current }: { label: string; items: { value: string; label: string; href: string; count?: number }[]; current: string }) {
    return <nav aria-label={label} className="flex flex-wrap gap-2">
        {items.map((item) => <Link key={item.value || 'all'} href={item.href} preserveScroll aria-current={current === item.value ? 'page' : undefined}
            className={cn('rounded-full border px-3 py-1 text-sm', current === item.value ? 'bg-primary text-primary-foreground' : 'hover:bg-muted')}>
            {item.label}{item.count !== undefined && <span className="ml-1.5 tabular-nums opacity-70">{item.count}</span>}
        </Link>)}
    </nav>;
}
