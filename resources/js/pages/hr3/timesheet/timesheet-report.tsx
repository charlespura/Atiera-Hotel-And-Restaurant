import { PageTitle } from '@/components/shell/page-title';
import { Head, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';

type Option = { value: string; label: string };

type Row = {
    timesheet_id: string;
    period_start: string;
    period_end: string | null;
    total_hours: number;
    overtime_hours: number;
    undertime_hours: number;
    break_hours: number;
    status: string;
};

type Props = {
    employees: Option[];
    filters: { employee_id: string; start_date: string; end_date: string };
    selectedName: string;
    rows: Row[];
    stats: {
        totalHours: number;
        overtime: number;
        undertime: number;
        approved: number;
    };
};

const page = '/hr3/timesheet/timesheet-report';

/** "Dec 3, 2026", as legacy hr_date() prints a date. */
function dateLabel(value: string) {
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);
    return new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(year, month - 1, day)));
}

/** "8h 05m", as the legacy report prints hours. */
function hm(value: number) {
    const hours = Math.floor(value);
    const minutes = Math.round((value - hours) * 60);
    return `${hours}h ${String(minutes).padStart(2, '0')}m`;
}

function show(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const query: Record<string, string> = {};
    new FormData(event.currentTarget).forEach((value, key) => {
        if (typeof value === 'string' && value !== '') query[key] = value;
    });
    router.get(page, query);
}

export default function TimesheetReport(props: Props) {
    const { filters, rows, stats } = props;
    const selected = filters.employee_id !== '';
    const rangeNote =
        filters.start_date || filters.end_date
            ? `${filters.start_date ? dateLabel(filters.start_date) : 'Start'} – ${filters.end_date ? dateLabel(filters.end_date) : 'today'}`
            : 'All dates';

    return (
        <>
            <Head title="Timesheet report" />
            <div className="space-y-6">
                <header>
                    <PageTitle title="Timesheet report" fallback />
                    <p className="mt-1 text-sm text-muted-foreground">
                        One employee's timesheets for a date range, with the
                        totals
                    </p>
                </header>

                {selected && (
                    <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <Stat
                            label="Total hours"
                            value={hm(stats.totalHours)}
                            note={`${rows.length} timesheet(s)`}
                        />
                        <Stat
                            label="Overtime"
                            value={`${stats.overtime.toFixed(1)}h`}
                            note={rangeNote}
                        />
                        <Stat
                            label="Undertime"
                            value={`${stats.undertime.toFixed(1)}h`}
                            note={rangeNote}
                        />
                        <Stat
                            label="Approved"
                            value={`${stats.approved} / ${rows.length}`}
                            note="Timesheets approved"
                        />
                    </section>
                )}

                <section className="space-y-4 rounded-lg border p-5">
                    <div>
                        <h2 className="font-semibold">
                            {selected
                                ? props.selectedName || 'Timesheet records'
                                : 'Timesheet report'}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {selected
                                ? rangeNote
                                : 'Pick an employee and a date range'}
                        </p>
                    </div>
                    <form
                        onSubmit={show}
                        className="flex flex-wrap items-end gap-3 text-sm"
                    >
                        <label className="space-y-1">
                            <span className="block">Employee</span>
                            <select
                                className="rounded-md border px-3 py-2"
                                name="employee_id"
                                defaultValue={filters.employee_id}
                                required
                            >
                                <option value="">Select employee…</option>
                                {props.employees.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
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
                            Show report
                        </button>
                    </form>

                    {selected ? (
                        <>
                            <div className="ui-table-scroll overflow-x-auto">
                                <table className="ui-table w-full text-left text-sm">
                                    <thead className="text-muted-foreground">
                                        <tr>
                                            <th className="p-2">Period</th>
                                            <th className="p-2 text-right">
                                                Total hours
                                            </th>
                                            <th className="p-2 text-right">
                                                Overtime
                                            </th>
                                            <th className="p-2 text-right">
                                                Undertime
                                            </th>
                                            <th className="p-2 text-right">
                                                Break
                                            </th>
                                            <th className="p-2">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {rows.length === 0 && (
                                            <tr>
                                                <td
                                                    className="p-4 text-muted-foreground"
                                                    colSpan={6}
                                                >
                                                    No timesheets found for this
                                                    employee and dates.
                                                </td>
                                            </tr>
                                        )}
                                        {rows.map((row) => (
                                            <tr
                                                key={row.timesheet_id}
                                                className="border-t"
                                            >
                                                <td className="p-2 whitespace-nowrap">
                                                    {dateLabel(
                                                        row.period_start,
                                                    )}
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
                                                    {row.overtime_hours.toFixed(
                                                        2,
                                                    )}{' '}
                                                    h
                                                </td>
                                                <td className="p-2 text-right">
                                                    {row.undertime_hours.toFixed(
                                                        2,
                                                    )}{' '}
                                                    h
                                                </td>
                                                <td className="p-2 text-right">
                                                    {row.break_hours.toFixed(2)}{' '}
                                                    h
                                                </td>
                                                <td className="p-2">
                                                    {row.status}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            {rows.length > 0 && (
                                <p className="text-sm text-muted-foreground">
                                    Total hours worked:{' '}
                                    <strong>{hm(stats.totalHours)}</strong>
                                </p>
                            )}
                        </>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            No employee selected. Choose an employee and a date
                            range above, then select Show report.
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
        <div className="rounded-lg border p-4">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="text-2xl font-semibold">{value}</p>
            <p className="text-xs text-muted-foreground">{note}</p>
        </div>
    );
}

TimesheetReport.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
