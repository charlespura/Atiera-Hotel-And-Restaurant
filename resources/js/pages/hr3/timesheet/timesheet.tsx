import { Head, router, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';

type Option = { value: string; label: string };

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
    const flash = usePage<{ flash?: { success?: string; danger?: string } }>()
        .props.flash;
    const { stats, filters, canEdit } = props;
    const periodNote =
        filters.start_date && filters.end_date
            ? `${dateLabel(filters.start_date)} – ${dateLabel(filters.end_date)}`
            : 'Selected timesheet';
    const average = stats.count ? stats.totalHours / stats.count : 0;

    return (
        <>
            <Head title="Timesheets" />
            <main className="mx-auto max-w-7xl space-y-6 p-6">
                <header className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            {props.scope === 'own'
                                ? 'My timesheets'
                                : 'Timesheets'}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {props.scope === 'own'
                                ? 'Made from your attendance and approved leave'
                                : 'Review and approve daily timesheets'}
                        </p>
                    </div>
                    <div className="flex gap-2 text-sm">
                        <a
                            className="rounded-md border px-3 py-2"
                            href={exportHref('pdf')}
                        >
                            PDF
                        </a>
                        <a
                            className="rounded-md border px-3 py-2"
                            href={exportHref('excel')}
                        >
                            Excel
                        </a>
                        <a
                            className="rounded-md border px-3 py-2"
                            href={exportHref('csv')}
                        >
                            CSV
                        </a>
                    </div>
                </header>

                {(flash?.success || flash?.danger) && (
                    <p
                        className="rounded border p-3 text-sm"
                        role={flash.danger ? 'alert' : 'status'}
                    >
                        {flash.danger || flash.success}
                    </p>
                )}

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Stat
                        label="Timesheets"
                        value={String(stats.count)}
                        note={periodNote}
                    />
                    <Stat
                        label="Total hours"
                        value={`${stats.totalHours.toFixed(1)}h`}
                        note={`Average ${average.toFixed(1)}h a day`}
                    />
                    <Stat
                        label="Pending"
                        value={String(stats.pending)}
                        note={canEdit ? 'Waiting for a decision' : 'In review'}
                    />
                    <Stat
                        label="Overtime"
                        value={`${stats.overtime.toFixed(1)}h`}
                        note="In these timesheets"
                    />
                </section>

                <section className="space-y-4 rounded-lg border p-5">
                    <form
                        onSubmit={filter}
                        className="flex flex-wrap items-end gap-3 text-sm"
                    >
                        {canEdit && (
                            <>
                                <label className="space-y-1">
                                    <span className="block">Employee</span>
                                    <input
                                        className="rounded-md border px-3 py-2"
                                        type="search"
                                        name="employee_name"
                                        placeholder="Name"
                                        defaultValue={filters.employee_name}
                                    />
                                </label>
                                {props.scope === 'all' && (
                                    <label className="space-y-1">
                                        <span className="block">
                                            Department
                                        </span>
                                        <select
                                            className="rounded-md border px-3 py-2"
                                            name="department"
                                            defaultValue={filters.department}
                                        >
                                            <option value="">
                                                All departments
                                            </option>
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
                                    <span className="block">Position</span>
                                    <select
                                        className="rounded-md border px-3 py-2"
                                        name="position"
                                        defaultValue={filters.position}
                                    >
                                        <option value="">All positions</option>
                                        {props.positions.map((option) => (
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
                            <span className="block">Status</span>
                            <select
                                className="rounded-md border px-3 py-2"
                                name="status"
                                defaultValue={filters.status}
                            >
                                <option value="">All</option>
                                <option value="Pending">Pending</option>
                                <option value="Approved">Approved</option>
                                <option value="Rejected">Rejected</option>
                            </select>
                        </label>
                        <label className="space-y-1">
                            <span className="block">From</span>
                            <input
                                className="rounded-md border px-3 py-2"
                                type="date"
                                name="start_date"
                                defaultValue={filters.start_date}
                            />
                        </label>
                        <label className="space-y-1">
                            <span className="block">To</span>
                            <input
                                className="rounded-md border px-3 py-2"
                                type="date"
                                name="end_date"
                                defaultValue={filters.end_date}
                            />
                        </label>
                        <button className="rounded-md border px-4 py-2">
                            Show
                        </button>
                        <a className="rounded-md border px-4 py-2" href={page}>
                            Last 31 days
                        </a>
                    </form>

                    {canEdit && (
                        <form
                            id="bulkDecide"
                            onSubmit={decide}
                            className="flex flex-wrap gap-2"
                        >
                            <input
                                className="min-w-64 flex-1 rounded-md border px-3 py-2 text-sm"
                                name="review_note"
                                maxLength={255}
                                placeholder="Review note for the ticked (optional)"
                                aria-label="Review note"
                            />
                            <button
                                className="rounded-md border px-3 py-2 text-sm"
                                value="Approved"
                                data-confirm="Approve the ticked timesheets? Only Pending timesheets you may decide are changed; the rest are skipped."
                            >
                                Approve ticked
                            </button>
                            <button
                                className="rounded-md border px-3 py-2 text-sm"
                                value="Rejected"
                                data-confirm="Reject the ticked timesheets? Only Pending timesheets you may decide are changed; the rest are skipped."
                            >
                                Reject ticked
                            </button>
                        </form>
                    )}

                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="text-muted-foreground">
                                <tr>
                                    {canEdit && <th className="p-2" />}
                                    <th className="p-2">Employee</th>
                                    <th className="p-2">Period</th>
                                    <th className="p-2 text-right">
                                        Total hours
                                    </th>
                                    <th className="p-2 text-right">Overtime</th>
                                    <th className="p-2 text-right">
                                        Undertime
                                    </th>
                                    <th className="p-2 text-right">Break</th>
                                    <th className="p-2">Status</th>
                                    <th className="p-2">Remarks</th>
                                    {canEdit && <th className="p-2" />}
                                </tr>
                            </thead>
                            <tbody>
                                {props.rows.length === 0 && (
                                    <tr>
                                        <td
                                            className="p-4 text-muted-foreground"
                                            colSpan={canEdit ? 10 : 8}
                                        >
                                            No timesheets for these filters.
                                        </td>
                                    </tr>
                                )}
                                {props.rows.map((row) => {
                                    const pending = row.status === 'Pending';
                                    const highlighted =
                                        props.requestedId !== '' &&
                                        (row.timesheet_id ===
                                            props.requestedId ||
                                            row.schedule_id ===
                                                props.requestedId);
                                    const summary = `${row.employee_name}, ${dateLabel(row.period_start)}: ${hm(row.total_hours)}.`;
                                    return (
                                        <tr
                                            key={row.timesheet_id}
                                            className={`border-t ${highlighted ? 'bg-muted' : ''}`}
                                        >
                                            {canEdit && (
                                                <td className="p-2">
                                                    {pending && (
                                                        <input
                                                            type="checkbox"
                                                            name="timesheet_ids[]"
                                                            form="bulkDecide"
                                                            value={
                                                                row.timesheet_id
                                                            }
                                                            aria-label={`Tick the timesheet of ${row.employee_name}`}
                                                        />
                                                    )}
                                                </td>
                                            )}
                                            <td className="p-2">
                                                <strong>
                                                    {row.employee_name}
                                                </strong>
                                                <br />
                                                <small className="text-muted-foreground">
                                                    {row.department_name ??
                                                        'N/A'}{' '}
                                                    ·{' '}
                                                    {row.position_title ??
                                                        'N/A'}
                                                </small>
                                            </td>
                                            <td className="p-2 whitespace-nowrap">
                                                {dateLabel(row.period_start)}
                                                {row.period_end &&
                                                row.period_end !==
                                                    row.period_start
                                                    ? ` – ${dateLabel(row.period_end)}`
                                                    : ''}
                                            </td>
                                            <td className="p-2 text-right">
                                                <strong>
                                                    {hm(row.total_hours)}
                                                </strong>
                                            </td>
                                            <td className="p-2 text-right">
                                                {row.overtime_hours.toFixed(2)}{' '}
                                                h
                                            </td>
                                            <td className="p-2 text-right">
                                                {row.undertime_hours.toFixed(2)}{' '}
                                                h
                                            </td>
                                            <td className="p-2 text-right">
                                                {row.break_hours.toFixed(2)} h
                                            </td>
                                            <td className="p-2">
                                                {row.status}
                                            </td>
                                            <td className="p-2">
                                                {row.remarks
                                                    ? row.remarks
                                                    : '—'}
                                            </td>
                                            {canEdit && (
                                                <td className="p-2">
                                                    {pending ? (
                                                        <form
                                                            onSubmit={decide}
                                                            className="flex gap-2"
                                                        >
                                                            <input
                                                                type="hidden"
                                                                name="timesheet_id"
                                                                value={
                                                                    row.timesheet_id
                                                                }
                                                            />
                                                            <button
                                                                className="rounded-md border px-2 py-1"
                                                                value="Approved"
                                                                data-confirm={`Approve this timesheet? ${summary}`}
                                                            >
                                                                Approve
                                                            </button>
                                                            <button
                                                                className="rounded-md border px-2 py-1"
                                                                value="Rejected"
                                                                data-confirm={`Reject this timesheet? ${summary}`}
                                                            >
                                                                Reject
                                                            </button>
                                                        </form>
                                                    ) : (
                                                        <span className="text-muted-foreground">
                                                            —
                                                        </span>
                                                    )}
                                                </td>
                                            )}
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                    {props.scope === 'own' && (
                        <p className="text-sm text-muted-foreground">
                            Total hours worked:{' '}
                            <strong>{hm(stats.totalHours)}</strong>
                        </p>
                    )}
                </section>
            </main>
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
        <div className="rounded-lg border p-4">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="text-2xl font-semibold">{value}</p>
            <p className="text-xs text-muted-foreground">{note}</p>
        </div>
    );
}

Timesheets.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
