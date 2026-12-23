import { tk, t as translate } from '@/lib/i18n';
// Small building blocks shared by the department pages. They print main's classes (hr-card, hr-stat, hr-badge,
// hr-field, ui-table, module-nav, hr-alert, hr-kv, hr-pills in public/assets/css), so pages look like main.
import { Link, router, usePage } from '@inertiajs/react';
import { Check, Eye, Pencil, Trash2, X } from 'lucide-react';
import { Children } from 'react';
import type { ButtonHTMLAttributes, ReactNode, SelectHTMLAttributes } from 'react';
import InputError from '@/components/input-error';
import { ServerSearchBox } from './server-search';
import type { ServerSearch } from './server-search';
import { useFrameShowsMessage } from '@/components/shell/frame-message';
import { PageTitle } from '@/components/shell/page-title';
import { isBlank, PAGE_SIZES, SMALL, pageNumbers, sortable, textOf, useTableControls } from '@/hooks/use-table-controls';
import { cn } from '@/lib/utils';

const TONES: Record<string, string[]> = {
    success: [tk('Approved'), tk('Success'), tk('Active'), tk('Verified'), tk('Completed'), tk('Hired'), tk('Accepted'), tk('Released'), tk('Published'), tk('Cleared'), tk('Present'), tk('Ready now'), tk('Done'), tk('Regularize'), tk('Hire'), tk('Ready'), tk('Acknowledged'), tk('Inside'),
        tk('Accredited'), tk('Received'), tk('Paid'), tk('Posted'), tk('Matched'), tk('In use'), tk('Within budget'), tk('Good'), tk('Billed / Closed'), tk('Confirmed'), tk('Checked in'), tk('Checked out'), tk('Clean'), tk('Inspected'),
        tk('Available'), tk('Served'), tk('Seated'), tk('Charged to room'), tk('Resolved'), tk('Fixed'), tk('Claimed'), tk('Shipped'), tk('Finished')],
    warning: [tk('Pending'), tk('Not verified'), tk('Submitted'), tk('Due'), tk('Pending Approval'), tk('Screening'), tk('Scheduled'), tk('Computed'), tk('Clearance'), tk('Enrolled'), tk('Invited'), tk('Assessment'), tk('Hold'), tk('Medium'), tk('1-2 years'), tk('Required'), tk('Conflict'), tk('Expected'), tk('Filed late'), tk('Self-review'), tk('Manager review'),
        tk('Budget check'), tk('Pending approval'), tk('Partially received'), tk('Partially issued'), tk('Partially paid'), tk('Unpaid'), tk('In progress'), tk('Under repair'), tk('Low stock'), tk('Fair'), tk('Dirty'),
        tk('For Approval'), tk('Requested'), tk('Reopened'), tk('No PO'), tk('Preparing'), tk('Inquiry'), tk('Under maintenance'), tk('Reported'), tk('For disposal')],
    danger: [tk('Rejected'), tk('Declined'), tk('Terminated'), tk('Failed'), tk('Absent'), tk('Cancelled'), tk('Expired'), tk('No-show'), tk('Withdrawn'), tk('Returned'), tk('High'), tk('Reject'), tk('Do not regularize'), tk('Overdue'),
        tk('Blacklisted'), tk('Urgent'), tk('Over budget'), tk('Out of stock'), tk('Poor'), tk('Lost'), tk('Out of order'), tk('Out of service')],
    info: [tk('New'), tk('Shortlisted'), tk('Interview'), tk('Offer'), tk('Sent'), tk('Open'), tk('Draft'), tk('Low'), tk('3+ years'), tk('Goal setting'), tk('Issued'), tk('Ordered'), tk('In storage'), tk('Repair'), tk('Preventive'),
        tk('Approved - Pending Confirmation'), tk('Confirmed / Endorsed'), tk('Initiated'), tk('Endorsed'), tk('Dispatched'), tk('On trip'), tk('Booked'), tk('Explained')],
    purple: [tk('Filled'), tk('Closed'), tk('Waived'), tk('Archived'), tk('Left'), tk('Disposed'), tk('Inactive'), tk('Void'), tk('Dismissed'), tk('Stopped'), tk('Not found')],
};
const LABELS: Record<string, string> = {
    'Pending Approval': 'Pending', 'Pending approval': 'Pending', Request: 'Requested', Done: 'Completed', sent: 'Sent', failed: 'Failed', pending: 'Pending',
};
/** hr_badge(): the status word with the same colour family as main (hr-badge-*). */
export function StatusBadge({ status }: { status: string | null | undefined }) {
    const label = LABELS[status ?? ''] ?? (status ?? '');
    const tone = Object.keys(TONES).find((name) => TONES[name].includes(label)) ?? 'neutral';
    return <span className={`hr-badge hr-badge-${tone}`}>{translate(label, undefined, 'status') || '—'}</span>;
}

const ROW_ICONS = { edit: Pencil, delete: Trash2, view: Eye, approve: Check, reject: X };

/** main's row action in a table: an icon button (ui-action ui-action-edit / -delete … ui-action-icon) with its name for screen readers. */
export function RowAction({ kind, label, className, ...props }: { kind: keyof typeof ROW_ICONS; label?: string } & ButtonHTMLAttributes<HTMLButtonElement>) {
    const Icon = ROW_ICONS[kind];
    const text = label ?? translate(kind[0].toUpperCase() + kind.slice(1));
    return <button type="button" className={cn('ui-action ui-action-icon', `ui-action-${kind}`, className)} aria-label={text} title={text} {...props}>
        <Icon aria-hidden="true" /><span className="ui-action-label">{text}</span>
    </button>;
}

/** RowAction as a link (an Edit that opens the edit form by address). */
export function RowActionLink({ kind, label, href, className, preserveScroll = false }: { kind: keyof typeof ROW_ICONS; label?: string; href: string; className?: string; preserveScroll?: boolean }) {
    const Icon = ROW_ICONS[kind];
    const text = label ?? translate(kind[0].toUpperCase() + kind.slice(1));
    return <Link href={href} preserveScroll={preserveScroll} className={cn('ui-action ui-action-icon', `ui-action-${kind}`, className)} aria-label={text} title={text}>
        <Icon aria-hidden="true" /><span className="ui-action-label">{text}</span>
    </Link>;
}

/**
 * main's export bar for a report the server builds (?export=…): "🔒 Export  PDF  Excel", the same look as the bar the
 * frame puts above each table (components/shell/table-export-bars.tsx). The files open as plain downloads.
 */
export function ExportLinks({ links, level, report, newTab = false }: {
    report: 'shift_report' | 'timesheet_report' | 'diagnostics';
    links: [label: string, href: string][];
    level?: string;
    newTab?: boolean;
}) {
    const { tableExport } = usePage<{ tableExport?: { level: string } | null }>().props;
    const locked = (level ?? tableExport?.level) !== 'none';
    return <div className="hr-export-bar">
        <span className="hr-export-label" title={locked ? translate("Files are locked with a one-time password shown after export") : translate("Download this report")}>{locked ? translate("🔒 Export") : translate("Export")}</span>
        {links.map(([label, href]) => <a key={label} href={href} data-identity="export this report" data-report={report} data-reload="" className="ui-button ui-button-secondary hr-export-button"
            target={newTab ? '_blank' : undefined} rel={newTab ? 'noopener' : undefined} title={translate('Download as :format', { format: label })}>{label}</a>)}
    </div>;
}

/** An empty department means all positions in search filters only. */
export function positionsOf<T>(items: T[], departmentId: string | null | undefined, department: (item: T) => string | null | undefined): T[] {
    if (!departmentId) {
        return items;
    }
    return items.filter((item) => department(item) === departmentId);
}

export const selectClass = 'hr-input';
export const linkClass = 'hr-link';
/** Smaller grey text beside or under the main one. */
export const muted = 'hr-muted';

export function Field({ label, error, children, className }: { label: ReactNode; error?: string; children: ReactNode; className?: string }) {
    return <label className={cn('hr-field', className)}>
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

/** main's page section: <section class="hr-card"> with an hr-card-title row (title and its buttons). */
export function Panel({ title, children, className, actions }: { title?: ReactNode; children: ReactNode; className?: string; actions?: ReactNode }) {
    return <section className={cn('hr-card', className)}>
        {(title || actions) && <div className="hr-card-title"><span>{title}</span>{actions && <div className="hr-actions">{actions}</div>}</div>}
        <div className="space-y-4">{children}</div>
    </section>;
}

/** erp_stat(): label, value and an optional note. With `href` the whole tile is a link (`current`: the page it opens is this one). */
export function Stat({ label, value, detail, href, current }: { label: string; value: ReactNode; detail?: ReactNode; href?: string; current?: boolean }) {
    const content = <>
        <div className="hr-stat-label">{label}</div>
        <div className="hr-stat-value">{value}</div>
        {detail && <div className="hr-stat-note">{detail}</div>}
    </>;
    return href
        ? <Link className={cn('hr-stat hr-stat-link', current && 'is-current')} href={href} aria-current={current ? 'page' : undefined}>{content}</Link>
        : <div className="hr-stat">{content}</div>;
}

/** The stat row: hr-grid with as many columns as stats (2, 3 or 4), like main's pages. */
export function Stats({ children }: { children: ReactNode }) {
    const count = Children.toArray(children).length;
    return <div className={`hr-grid hr-grid-${Math.min(4, Math.max(2, count))}`}>{children}</div>;
}

type Column<Row> = {
    label: string;
    numeric?: boolean;
    cell: (row: Row) => ReactNode;
    /** The value to sort and search on, when the cell's text is not it. */
    sort?: (row: Row) => string | number | null | undefined;
};

/**
 * main's list table: ui-table inside ui-table-scroll, with DataTables' controls (search, page size, sorting, pager)
 * in DataTables' own markup so components.css styles it like main. A small table hides what it does not need: one
 * page → no page-size menu or pager; five rows or fewer → no search box. Cells in `numeric` columns are right-aligned.
 * On a phone a table of four columns or more shows each row as a card (ui-table-cards): put what names the row first.
 */
export type ServerPages = { page: number; pages: number; total: number; href: (page: number) => string; perPage?: { size: number; href: (size: number) => string }; search?: ServerSearch };

export function DataTable<Row>({ filters, label, columns, rows, rowKey, empty, footer, server, id, rowClass }: {
    label: string;
    filters?: ReactNode;
    columns: Column<Row>[];
    rows: Row[];
    rowKey: (row: Row) => string;
    empty: string;
    footer?: ReactNode;
    /** The server pages this list: show all its rows and one pager (the server's), not a second one. */
    server?: ServerPages;
    /** The table's id, for main's page CSS that targets one table (e.g. #attendanceTable's status colours). */
    id?: string;
    /** An extra class for one row (e.g. the row a link pointed at). */
    rowClass?: (row: Row) => string | undefined;
}) {
    const values = (row: Row) => columns.map((column) => {
        const value = column.sort ? column.sort(row) : textOf(column.cell(row));
        return value === null || value === undefined ? '' : String(value).replace(/\s+/g, ' ').trim();
    });
    const table = useTableControls(rows, values);
    const singlePage = server ? false : table.total <= Math.min(SMALL, table.pageSize);
    const tiny = !filters && !server?.search && table.total <= 5 && table.search === '' && (!server || server.pages < 2);
    const visible = server ? table.rows : table.visible;
    const end = table.start + table.visible.length;

    return <div className="ui-table-scroll">
        <div className={cn('dt-container', singlePage && 'hr-dt-single-page', tiny && 'hr-dt-tiny')}>
            <div className="dt-layout-row">
                <div className="dt-layout-cell dt-layout-start">
                    {filters}
                    {server?.perPage && <div className="dt-length">
                        <label>
                            <select className="dt-input" aria-label={translate("Rows per page")} value={server.perPage.size} onChange={(event) => router.get(server.perPage!.href(Number(event.target.value)), {}, { preserveScroll: true })}>
                                {PAGE_SIZES.map((size) => <option key={size} value={size}>{size}</option>)}
                            </select>
                            {' '}{translate("per page")}</label>
                    </div>}
                    {!server && <div className="dt-length">
                        <label>
                            <select className="dt-input" aria-label={translate("Rows per page")} value={table.pageSize} onChange={(event) => table.setPageSize(Number(event.target.value))}>
                                {PAGE_SIZES.map((size) => <option key={size} value={size}>{size}</option>)}
                            </select>
                            {' '}{translate("per page")}</label>
                    </div>}
                </div>
                <div className="dt-layout-cell dt-layout-end">
                    {server?.search ? <div className="dt-search"><ServerSearchBox {...server.search} /></div> : <div className="dt-search">
                        <label>
                            {translate("Search records")}<input type="search" className="dt-input" placeholder={translate("Search records…")} value={table.search} onChange={(event) => table.setSearch(event.target.value)} />
                        </label>
                    </div>}
                </div>
            </div>
            <div className="dt-layout-row dt-layout-table">
                <div className="dt-layout-cell">
                    <table id={id} aria-label={label} className={cn('ui-table dataTable', columns.length > 3 && 'ui-table-cards')}>
                        <thead><tr>
                            {columns.map((column, index) => {
                                if (!sortable(column.label)) {
                                    return <th key={column.label || index} scope="col" className="ui-table-actions-heading">{column.label}</th>;
                                }
                                const direction = table.sort?.column === index ? table.sort.direction : null;
                                return <th
                                    key={column.label || index}
                                    scope="col"
                                    className={cn('dt-orderable-asc dt-orderable-desc', direction && `dt-ordering-${direction}`, column.numeric && 'hr-num dt-type-numeric')}
                                    aria-sort={direction === 'asc' ? 'ascending' : direction === 'desc' ? 'descending' : undefined}
                                    tabIndex={0}
                                    onClick={() => table.toggleSort(index)}
                                    onKeyDown={(event) => {
                                        if (event.key === 'Enter' || event.key === ' ') {
                                            event.preventDefault();
                                            table.toggleSort(index);
                                        }
                                    }}
                                >
                                    <div className="dt-column-header"><span className="dt-column-title">{column.label}</span><span className="dt-column-order" /></div>
                                </th>;
                            })}
                        </tr></thead>
                        <tbody>
                            {visible.map((row) => <tr key={rowKey(row)} className={rowClass?.(row)}>
                                {columns.map((column, index) => {
                                    const cell = column.cell(row);
                                    return <td key={column.label || index} data-label={sortable(column.label) ? column.label : undefined} data-blank={isBlank(cell) || undefined} className={column.numeric ? 'hr-num' : undefined}>{cell}</td>;
                                })}
                            </tr>)}
                            {visible.length === 0 && <tr><td colSpan={columns.length} className="dt-empty hr-empty">{table.total === 0 ? empty : translate("No matching records found.")}</td></tr>}
                        </tbody>
                        {footer && <tfoot>{footer}</tfoot>}
                    </table>
                </div>
            </div>
            {server ? <ServerPager {...server} /> : <div className="dt-layout-row">
                <div className="dt-layout-cell dt-layout-start">
                    <div className="dt-info" aria-live="polite">
                        {table.filtered === 0 ? translate("No records to show") : translate('Showing :from to :to of :total records', { from: table.start + 1, to: end, total: table.filtered })}
                        {table.filtered !== table.total && translate(' (filtered from :total)', { total: table.total })}
                    </div>
                </div>
                <div className="dt-layout-cell dt-layout-end">
                    <PageButtons page={table.page} pages={table.pages} onPage={table.setPage} />
                </div>
            </div>}
        </div>
    </div>;
}

/** The pager row of a server-paged DataTable: "Page 1 of 18 · 895 in all" and links to the other pages. */
function ServerPager({ page, pages, total, href }: ServerPages) {
    const link = (target: number, text: ReactNode, labelText: string, current = false) => <Link key={labelText} href={href(target)} preserveScroll
        className={cn('dt-paging-button', current && 'current')} aria-label={labelText} aria-current={current ? 'page' : undefined}>{text}</Link>;
    const off = (text: string, labelText: string) => <span key={labelText} className="dt-paging-button disabled" aria-label={labelText}>{text}</span>;
    return <div className="dt-layout-row">
        <div className="dt-layout-cell dt-layout-start"><div className="dt-info" aria-live="polite">{translate('Page :page of :pages · :total in all', { page, pages, total })}</div></div>
        <div className="dt-layout-cell dt-layout-end">{pages > 1 && <div className="dt-paging"><nav aria-label={translate("Pages")}>
            {page > 1 ? link(page - 1, '‹', translate('Previous page')) : off('‹', translate('Previous page'))}
            {pageNumbers(page, pages).map((number, index) => number === null
                ? <span key={`gap-${index}`} className="dt-paging-button ellipsis" aria-hidden="true">…</span>
                : link(number, number, translate('Page :page', { page: number }), number === page))}
            {page < pages ? link(page + 1, '›', translate('Next page')) : off('›', translate('Next page'))}
        </nav></div>}</div>
    </div>;
}

/** DataTables' pager markup: previous, numbers with gaps, next. */
function PageButtons({ page, pages, onPage }: { page: number; pages: number; onPage: (page: number) => void }) {
    const button = (target: number, text: ReactNode, labelText: string, disabled = false, current = false) => <button
        key={labelText}
        type="button"
        className={cn('dt-paging-button', current && 'current', disabled && 'disabled')}
        aria-label={labelText}
        aria-current={current ? 'page' : undefined}
        disabled={disabled}
        onClick={() => onPage(target)}
    >{text}</button>;
    return <div className="dt-paging">
        <nav aria-label={translate("Pages")}>
            {button(page - 1, '‹', translate('Previous page'), page <= 1)}
            {pageNumbers(page, pages).map((number, index) => number === null
                ? <span key={`gap-${index}`} className="dt-paging-button ellipsis" aria-hidden="true">…</span>
                : button(number, number, translate('Page :page', { page: number }), false, number === page))}
            {button(page + 1, '›', translate('Next page'), page >= pages)}
        </nav>
    </div>;
}

export function Tabs({ tabs, current, href, label }: { tabs: Record<string, string>; current: string; href: (tab: string) => string; label: string }) {
    if (Object.keys(tabs).length < 2) {
        return null;
    }
    return <nav className="module-nav relative flex flex-wrap" aria-label={label}>
        {Object.entries(tabs).map(([key, title]) => <Link key={key} href={href(key)} className={key === current ? 'nav-link is-active' : 'nav-link'}
            aria-current={key === current ? 'page' : undefined}>{title}</Link>)}
    </nav>;
}

type Flash = { success?: string; info?: string; warning?: string; danger?: string };

/** The message the last action left (hr_flash), on pages outside the staff frame; the frame shows it itself. */
export function FlashMessage() {
    const { flash } = usePage<{ flash?: Flash }>().props;
    const shownByFrame = useFrameShowsMessage();
    const text = shownByFrame ? null : flash?.danger || flash?.warning || flash?.success || flash?.info;
    if (!text) {
        return null;
    }
    const tone = flash?.danger ? 'danger' : flash?.warning ? 'warning' : flash?.success ? 'success' : 'info';
    return <div role={tone === 'danger' ? 'alert' : 'status'} className={`hr-alert hr-alert-${tone}`}>{text}</div>;
}

/** A form's field errors from the server, for forms that do not show them beside each input. */
export function FormErrors({ errors }: { errors: Partial<Record<string, string>> }) {
    const messages = Object.values(errors).filter((message): message is string => Boolean(message));
    if (messages.length === 0) {
        return null;
    }
    return <div role="alert" className="hr-alert hr-alert-danger">{messages.join(' ')}</div>;
}

/** "Nothing here yet" for a list that is not a DataTable (a DataTable has its own `empty` text). */
export function EmptyState({ children }: { children: ReactNode }) {
    return <p className="hr-empty-state">{children}</p>;
}

export function Notice({ tone = 'warning', children }: { tone?: 'warning' | 'info' | 'danger' | 'success'; children: ReactNode }) {
    return <div className={`hr-alert hr-alert-${tone}`}>{children}</div>;
}

export function Details({ items }: { items: [ReactNode, ReactNode][] }) {
    return <dl className="hr-kv">
        {items.map(([term, value], index) => <div key={index} className="contents"><dt>{term}</dt><dd>{value}</dd></div>)}
    </dl>;
}

/** A page's content. main's frame (components/shell) prints the heading and padding; `title` names the heading only
 * when main's list has none for this page. */
export function Page({ title, children }: { title: string; children: ReactNode }) {
    return <div className="space-y-6">
        <PageTitle title={title} fallback />
        {children}
    </div>;
}

/** Previous / next links for a server-paged list. `href` builds the address of a page. */
export function Pager({ page, pages, total, href }: { page: number; pages: number; total: number; href: (page: number) => string }) {
    if (pages < 2) {
        return <p className="dt-info">{total}  {translate("in all")}</p>;
    }
    const link = (target: number, text: ReactNode, labelText: string, current = false) => <Link key={labelText} href={href(target)} preserveScroll
        className={cn('dt-paging-button', current && 'current')} aria-label={labelText} aria-current={current ? 'page' : undefined}>{text}</Link>;
    const off = (text: string, labelText: string) => <span key={labelText} className="dt-paging-button disabled" aria-label={labelText}>{text}</span>;
    return <div className="dt-container flex flex-wrap items-center justify-between gap-2">
        <p className="dt-info">{translate("Page")} {page}  {translate("of")} {pages}  {translate("·")} {total}  {translate("in all")}</p>
        <div className="dt-paging"><nav aria-label={translate("Pages")}>
            {page > 1 ? link(page - 1, '‹', 'Newer') : off('‹', 'Newer')}
            {pageNumbers(page, pages).map((number, index) => number === null
                ? <span key={`gap-${index}`} className="dt-paging-button ellipsis" aria-hidden="true">…</span>
                : link(number, number, translate('Page :page', { page: number }), number === page))}
            {page < pages ? link(page + 1, '›', 'Older') : off('›', 'Older')}
        </nav></div>
    </div>;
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
    return <nav aria-label={label} className="hr-pills">
        {items.map((item) => <Link key={item.value || 'all'} href={item.href} preserveScroll aria-current={current === item.value ? 'page' : undefined}
            className={cn('hr-pill', current === item.value && 'is-active')}>
            {item.label}{item.count !== undefined && <span className="hr-count">{item.count}</span>}
        </Link>)}
    </nav>;
}

export { FormModal, ModalFooter, wasRefused } from './form-modal';
export { FilterPills, List, ListRow } from './list';
export { StepForm, Steps } from './steps';

/** main's " · Manage types" beside a field label, for people whose role has the permission that manages the list. */
export function ManageTypesLink({ href, permission, label = 'Manage types' }: { href: string; permission: string; label?: string }) {
    const { auth } = usePage<{ auth: { permissions?: string[] } }>().props;
    if (!auth.permissions?.includes(permission)) {
        return null;
    }
    return <>  {translate("·")} <Link className="hr-link" href={href}>{label}</Link></>;
}
