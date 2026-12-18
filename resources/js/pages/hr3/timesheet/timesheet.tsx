import { t as translate } from '@/lib/i18n';
import { DataTable, ExportLinks, FlashMessage, positionsOf } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';

type Option = { value: string; label: string; department?: string };

type Row = {
    timesheet_id: string;
    schedule_id: string | null;
    employee_name: string;
    department_name: string | null;
    position_title: string | null;
    period_start: string;
    period_end: string | null;
    total_hours: number;
    overtime_hours: number;
    undertime_hours: number;
    break_hours: number;
    status: string;
    remarks: string | null;
};

type Props = {
    scope: 'all' | 'department' | 'own';
    canEdit: boolean;
    filters: {
        employee_name: string;
        department: string;
        position: string;
        status: string;
        start_date: string;
        end_date: string;
    };
    requestedId: string;
    departments: Option[];
    positions: Option[];
    rows: Row[];
    stats: {
        count: number;
        totalHours: number;
        overtime: number;
        pending: number;
    };
};

const page = '/hr3/timesheet/timesheet';

function dateLabel(value: string) {
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);
    return new Intl.DateTimeFormat('en-PH', {
        dateStyle: 'medium',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(year, month - 1, day)));
}

/** "8h 30m", as the legacy page prints total hours. */
function hm(value: number) {
    const hours = Math.floor(value);
    const minutes = Math.round((value - hours) * 60);
    return `${hours}h ${String(minutes).padStart(2, '0')}m`;
}

function decide(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const submitter =
        event.nativeEvent instanceof SubmitEvent
            ? event.nativeEvent.submitter
            : null;
    const decision =
        submitter instanceof HTMLButtonElement ? submitter.value : '';
    const question =
        submitter instanceof HTMLButtonElement
            ? submitter.dataset.confirm
            : undefined;
    if (question && !window.confirm(question)) return;
    const data = new FormData(form);
    const text = (value: FormDataEntryValue | null) =>
        typeof value === 'string' ? value : '';
    const ids = data.getAll('timesheet_ids[]').map(text);
    const single = data.get('timesheet_id');
    router.post(
        page + window.location.search,
        {
            decision,
            review_note: text(data.get('review_note')),
            ...(single
                ? { timesheet_id: text(single) }
                : { timesheet_ids: ids }),
        },
        { preserveScroll: true },
    );
}

function filter(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const query: Record<string, string> = {};
    new FormData(event.currentTarget).forEach((value, key) => {
        if (typeof value === 'string' && value !== '') query[key] = value;
    });
    router.get(page, query);
}

function exportHref(type: string) {
    const query = new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search);
    query.set('export', type);
    return `${page}?${query.toString()}`;
}

export default function Timesheets(props: Props) {
    const { stats, filters, canEdit } = props;
    const [department, setDepartment] = useState(filters.department);
    const positions = positionsOf(props.positions, props.scope === 'all' ? department : '', (option) => option.department);
    const periodNote =
        filters.start_date && filters.end_date
            ? `${dateLabel(filters.start_date)} – ${dateLabel(filters.end_date)}`
            : 'Selected timesheet';
    const average = stats.count ? stats.totalHours / stats.count : 0;

    return (
        <>
            <Head title={translate("Timesheets")} />
            <div className="space-y-6">
                <header className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <PageTitle title={props.scope === 'own'
                                ? translate("My timesheets")
                                : translate("Timesheets")} fallback />
                        <p className="mt-1 text-sm text-muted-foreground">
                            {props.scope === 'own'
                                ? translate("Made from your attendance and approved leave")
                                : translate("Review and approve daily timesheets")}
                        </p>
                    </div>
                    <ExportLinks report="timesheet_report" links={[['PDF', exportHref('pdf')], ['Excel', exportHref('excel')]]} />
                </header>

                <FlashMessage />

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Stat
                        label={translate("Timesheets")}
                        value={String(stats.count)}
                        note={periodNote}
                    />
                    <Stat
                        label={translate("Total hours")}
                        value={`${stats.totalHours.toFixed(1)}h`}
                        note={translate("Average :value1 h a day", { value1: average.toFixed(1) })}
                    />
                    <Stat
                        label={translate("Pending")}
                        value={String(stats.pending)}
                        note={canEdit ? translate("Waiting for a decision") : translate("In review")}
                    />
                    <Stat
                        label={translate("Overtime")}
                        value={`${stats.overtime.toFixed(1)}h`}
                        note={translate("In these timesheets")}
                    />
                </section>

                <section className="hr-card space-y-4">
                    <form
                        onSubmit={filter}
                        className="flex flex-wrap items-end gap-3 text-sm"
                    >
                        {canEdit && (
                            <>
                                <label className="space-y-1">
                                    <span className="block">{translate("Employee")}</span>
                                    <input
                                        className="hr-input"
                                        type="search"
                                        name="employee_name"
                                        placeholder={translate("Name")}
                                        defaultValue={filters.employee_name}
                                    />
                                </label>
                                {props.scope === 'all' && (
                                    <label className="space-y-1">
                                        <span className="block">
                                            {translate("Department")}</span>
                                        <select
                                            className="hr-input"
                                            name="department"
                                            defaultValue={filters.department}
                                            onChange={(event) => setDepartment(event.target.value)}
                                        >
                                            <option value="">
                                                {translate("All departments")}</option>
                                            {props.departments.map((option) => (
                                                <option
                                                    key={option.value}
                                                    value={option.value}
                                                >
                                                    {option.label}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                )}
                                <label className="space-y-1">
                                    <span className="block">{translate("Position")}</span>
                                    <select
                                        key={department}
                                        className="hr-input"
                                        name="position"
                                        defaultValue={positions.some((option) => option.value === filters.position) ? filters.position : ''}
                                    >
                                        <option value="">{positions.length ? translate("All positions") : translate("No positions available")}</option>
                                        {positions.map((option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            </>
                        )}
                        <label className="space-y-1">
                            <span className="block">{translate("Status")}</span>
                            <select
                                className="hr-input"
                                name="status"
                                defaultValue={filters.status}
                            >
                                <option value="">{translate("All")}</option>
                                <option value="Pending">{translate("Pending")}</option>
                                <option value="Approved">{translate("Approved")}</option>
                                <option value="Rejected">{translate("Rejected")}</option>
                            </select>
                        </label>
                        <label className="space-y-1">
                            <span className="block">{translate("From")}</span>
                            <input
                                className="hr-input"
                                type="date"
                                name="start_date"
                                defaultValue={filters.start_date}
                            />
                        </label>
                        <label className="space-y-1">
                            <span className="block">{translate("To")}</span>
                            <input
                                className="hr-input"
                                type="date"
                                name="end_date"
                                defaultValue={filters.end_date}
                            />
                        </label>
                        <button className="ui-button ui-button-secondary">
                            {translate("Show")}</button>
                        <a className="ui-button ui-button-secondary" href={page}>
                            {translate("Last 31 days")}</a>
                    </form>

                    {canEdit && (
                        <form
                            id="bulkDecide"
                            onSubmit={decide}
                            className="flex flex-wrap gap-2"
                        >
                            <input
                                className="hr-input min-w-64 flex-1"
                                name="review_note"
                                maxLength={255}
                                placeholder={translate("Review note for the ticked (optional)")}
                                aria-label={translate("Review note")}
                            />
                            <button
                                className="ui-button ui-button-secondary"
                                value="Approved"
                                data-confirm="Approve the ticked timesheets? Only Pending timesheets you may decide are changed; the rest are skipped."
                            >
                                {translate("Approve ticked")}</button>
                            <button
                                className="ui-button ui-button-secondary"
                                value="Rejected"
                                data-confirm="Reject the ticked timesheets? Only Pending timesheets you may decide are changed; the rest are skipped."
                            >
                                {translate("Reject ticked")}</button>
                        </form>
                    )}

                    <DataTable<(typeof props.rows)[number]>
                        label={translate("Timesheets")}
                        rows={props.rows}
                        rowKey={(row) => row.timesheet_id}
                        empty={translate("No timesheets for these filters.")}
                        rowClass={(row) => props.requestedId !== '' && (row.timesheet_id === props.requestedId || row.schedule_id === props.requestedId) ? 'bg-muted' : undefined}
                        columns={[
                            ...(canEdit ? [{
                                label: '',
                                cell: (row: (typeof props.rows)[number]) => row.status === 'Pending' ? <input
                                    type="checkbox"
                                    name="timesheet_ids[]"
                                    form="bulkDecide"
                                    value={row.timesheet_id}
                                    aria-label={translate("Tick the timesheet of :value1", { value1: row.employee_name })}
                                /> : null,
                            }] : []),
                            { label: translate("Employee"), sort: (row) => row.employee_name, cell: (row) => <>
                                <strong>{row.employee_name}</strong><br />
                                <small className="text-muted-foreground">{row.department_name ?? translate("N/A")}  {translate("·")} {row.position_title ?? translate("N/A")}</small>
                            </> },
                            { label: translate("Period"), sort: (row) => row.period_start, cell: (row) => <span className="whitespace-nowrap">{dateLabel(row.period_start)}{row.period_end && row.period_end !== row.period_start ? ` – ${dateLabel(row.period_end)}` : ''}</span> },
                            { label: translate("Total hours"), numeric: true, sort: (row) => row.total_hours, cell: (row) => <strong>{hm(row.total_hours)}</strong> },
                            { label: translate("Overtime"), numeric: true, sort: (row) => row.overtime_hours, cell: (row) => `${row.overtime_hours.toFixed(2)} h` },
                            { label: translate("Undertime"), numeric: true, sort: (row) => row.undertime_hours, cell: (row) => `${row.undertime_hours.toFixed(2)} h` },
                            { label: translate("Break"), numeric: true, sort: (row) => row.break_hours, cell: (row) => `${row.break_hours.toFixed(2)} h` },
                            { label: translate("Status"), cell: (row) => row.status },
                            { label: translate("Remarks"), cell: (row) => row.remarks ? row.remarks : '—' },
                            ...(canEdit ? [{
                                label: '',
                                cell: (row: (typeof props.rows)[number]) => {
                                    if (row.status !== 'Pending') {
                                        return <span className="text-muted-foreground">—</span>;
                                    }
                                    const summary = `${row.employee_name}, ${dateLabel(row.period_start)}: ${hm(row.total_hours)}.`;
                                    return <form onSubmit={decide} className="flex gap-2">
                                        <input type="hidden" name="timesheet_id" value={row.timesheet_id} />
                                        <button className="ui-button ui-button-secondary" value="Approved" data-confirm={translate("Approve this timesheet? :value1", { value1: summary })}>{translate("Approve")}</button>
                                        <button className="ui-button ui-button-secondary" value="Rejected" data-confirm={translate("Reject this timesheet? :value1", { value1: summary })}>{translate("Reject")}</button>
                                    </form>;
                                },
                            }] : []),
                        ]}
                    />
                    {props.scope === 'own' && (
                        <p className="text-sm text-muted-foreground">
                            {translate("Total hours worked:")}{' '}
                            <strong>{hm(stats.totalHours)}</strong>
                        </p>
                    )}
                </section>
            </div>
        </>
    );
}

function Stat({
    label,
    value,
    note,
}: {
    label: string;
    value: string;
    note: string;
}) {
    return (
        <div className="hr-stat">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="text-2xl font-semibold">{value}</p>
            <p className="text-xs text-muted-foreground">{note}</p>
        </div>
    );
}

Timesheets.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
