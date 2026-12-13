import { PageTitle } from '@/components/shell/page-title';
import AppLayout from '@/layouts/app-layout';
import type { ReactNode } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Attendance = {
    attendance_id: string;
    work_date: string;
    employee_id: string;
    employee_code: string | null;
    first_name: string;
    last_name: string;
    department_name: string | null;
    position: string | null;
    clock_in: string | null;
    clock_out: string | null;
    break_in: string | null;
    break_out: string | null;
    break_violation: number;
    break_over_minutes: number | null;
    hours_worked: number | null;
    hours_label: string;
    remarks: string | null;
    status: string;
    clock_in_photo: string | null;
    clock_out_photo: string | null;
};

type Mine = {
    attendance_id: string;
    work_date: string;
    clock_in: string | null;
    clock_out: string | null;
    break_in: string | null;
    break_out: string | null;
    hours_worked: number | null;
    remarks: string | null;
};

type Props = {
    scope: 'all' | 'department' | 'own';
    employeeId: string;
    employeeName: string;
    canEnterForOthers: boolean;
    stats: {
        employees: number;
        scheduled: number;
        attendance: number;
        hours: number;
    } | null;
    latest: Record<string, string | number | null>;
    workedSeconds: number;
    mine: Mine[];
    from: string;
    to: string;
    filter: string;
    search: string;
    records: Attendance[];
    page: number;
    lastPage: number;
    total: number;
};

const filters = [
    ['all', 'All'],
    ['late', 'Late'],
    ['missing_clock_out', 'Missing clock-out'],
    ['break_violation', 'Break violations'],
    ['no_photo', 'No photo'],
];

function time(value: string | null | undefined): string {
    if (!value) return '—';
    const date = new Date(value.replace(' ', 'T'));
    return Number.isNaN(date.getTime())
        ? value
        : date.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
}

function duration(seconds: number): string {
    const minutes = Math.max(0, Math.floor(seconds / 60));
    return `${Math.floor(minutes / 60)}h ${minutes % 60}m`;
}

export default function AttendanceLog(props: Props) {
    const form = useForm({ action: '' });
    const own = props.scope === 'own';

    function submitBreak(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/hr3/time-attendance/time');
    }

    function filterUrl(filter: string, page = 1): string {
        const query = new URLSearchParams({
            from: props.from,
            to: props.to,
            filter,
            q: props.search,
            page: String(page),
        });
        return `/hr3/time-attendance/time?${query.toString()}`;
    }

    return (
        <>
            <Head title="Attendance log" />
            <div className="space-y-6">
                <header>
                    <PageTitle title="Time and attendance" fallback />
                    <p className="mt-1 text-sm text-muted-foreground">
                        {own
                            ? 'Your attendance records and break actions.'
                            : 'Attendance records for the employees in your authorized scope.'}
                    </p>
                </header>

                {own ? (
                    <>
                        <section className="grid gap-4 md:grid-cols-3">
                            <article className="rounded-lg border p-4">
                                <h2 className="text-sm text-muted-foreground">
                                    Today’s status
                                </h2>
                                <p className="mt-2 text-xl font-semibold">
                                    {props.latest.clock_in
                                        ? props.latest.clock_out
                                            ? 'Clocked out'
                                            : 'Clocked in'
                                        : 'Not clocked in'}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {props.latest.clock_in
                                        ? `In at ${time(String(props.latest.clock_in))}`
                                        : 'Latest attendance'}
                                </p>
                            </article>
                            <article className="rounded-lg border p-4">
                                <h2 className="text-sm text-muted-foreground">
                                    Hours worked
                                </h2>
                                <p className="mt-2 text-xl font-semibold">
                                    {duration(props.workedSeconds)}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    Latest attendance, less the break
                                </p>
                            </article>
                            <article className="rounded-lg border p-4">
                                <h2 className="text-sm text-muted-foreground">
                                    Break
                                </h2>
                                <p className="mt-2 text-xl font-semibold">
                                    {props.latest.break_in &&
                                    !props.latest.break_out
                                        ? 'On break'
                                        : props.latest.break_out
                                          ? 'Taken'
                                          : 'Not taken'}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {props.latest.break_in &&
                                    !props.latest.break_out
                                        ? `Since ${time(String(props.latest.break_in))}`
                                        : 'Latest attendance'}
                                </p>
                            </article>
                        </section>

                        <section className="rounded-lg border p-5">
                            <h2 className="mb-1 text-lg font-medium">
                                My attendance
                            </h2>
                            <p className="mb-4 text-sm text-muted-foreground">
                                Break in and break out while you are clocked in.
                            </p>
                            <form
                                onSubmit={submitBreak}
                                className="mb-4 flex gap-2"
                            >
                                {!props.latest.break_in &&
                                    props.latest.clock_in &&
                                    !props.latest.clock_out && (
                                        <button
                                            className="rounded-md border px-3 py-2"
                                            type="submit"
                                            onClick={() =>
                                                form.setData(
                                                    'action',
                                                    'break_in',
                                                )
                                            }
                                            disabled={form.processing}
                                        >
                                            Break in
                                        </button>
                                    )}
                                {props.latest.break_in &&
                                    !props.latest.break_out &&
                                    !props.latest.clock_out && (
                                        <button
                                            className="rounded-md border px-3 py-2"
                                            type="submit"
                                            onClick={() =>
                                                form.setData(
                                                    'action',
                                                    'break_out',
                                                )
                                            }
                                            disabled={form.processing}
                                        >
                                            Break out
                                        </button>
                                    )}
                            </form>
                            {form.errors.action && (
                                <p className="mb-3 text-sm text-destructive">
                                    {form.errors.action}
                                </p>
                            )}
                            <div className="ui-table-scroll overflow-x-auto">
                                <table className="ui-table w-full text-left text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="p-2">Work date</th>
                                            <th className="p-2">Clock in</th>
                                            <th className="p-2">Clock out</th>
                                            <th className="p-2">Break in</th>
                                            <th className="p-2">Break out</th>
                                            <th className="p-2">
                                                Hours worked
                                            </th>
                                            <th className="p-2">Remarks</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {props.mine.map((row) => (
                                            <tr
                                                key={row.attendance_id}
                                                className="border-b"
                                            >
                                                <td className="p-2">
                                                    {row.work_date}
                                                </td>
                                                <td className="p-2">
                                                    {time(row.clock_in)}
                                                </td>
                                                <td className="p-2">
                                                    {time(row.clock_out)}
                                                </td>
                                                <td className="p-2">
                                                    {time(row.break_in)}
                                                </td>
                                                <td className="p-2">
                                                    {time(row.break_out)}
                                                </td>
                                                <td className="p-2">
                                                    {row.hours_worked === null
                                                        ? '—'
                                                        : duration(
                                                              row.hours_worked *
                                                                  3600,
                                                          )}
                                                </td>
                                                <td className="p-2">
                                                    {row.remarks || '—'}
                                                </td>
                                            </tr>
                                        ))}
                                        {props.mine.length === 0 && (
                                            <tr>
                                                <td
                                                    className="p-3 text-muted-foreground"
                                                    colSpan={7}
                                                >
                                                    No attendance records found.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </>
                ) : (
                    <>
                        {props.stats && (
                            <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                                {[
                                    [
                                        'Employees',
                                        props.stats.employees,
                                        props.scope === 'department'
                                            ? 'In your department'
                                            : 'All departments',
                                    ],
                                    [
                                        'Scheduled today',
                                        props.stats.scheduled,
                                        new Date().toLocaleDateString(),
                                    ],
                                    [
                                        'Attendance today',
                                        props.stats.attendance,
                                        'Clock-ins on today’s schedule',
                                    ],
                                    [
                                        'Hours worked today',
                                        props.stats.hours,
                                        'Recorded so far',
                                    ],
                                ].map(([label, value, note]) => (
                                    <article
                                        key={String(label)}
                                        className="rounded-lg border p-4"
                                    >
                                        <p className="text-sm text-muted-foreground">
                                            {label}
                                        </p>
                                        <p className="mt-2 text-2xl font-semibold">
                                            {value}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {note}
                                        </p>
                                    </article>
                                ))}
                            </section>
                        )}
                        {props.canEnterForOthers && (
                            <p className="rounded-md border border-blue-200 bg-blue-50 p-3 text-sm">
                                To fix clock times, use{' '}
                                <a
                                    className="underline"
                                    href="/hr3/time-attendance/corrections.php?for=1#correctionForm"
                                >
                                    Corrections → File for an employee
                                </a>
                                .
                            </p>
                        )}
                        <section className="space-y-4 rounded-lg border p-5">
                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                <h2 className="text-lg font-medium">
                                    Attendance records
                                </h2>
                                <span className="text-sm text-muted-foreground">
                                    {props.total} record(s)
                                </span>
                            </div>
                            <form
                                method="get"
                                action="/hr3/time-attendance/time"
                                className="flex flex-wrap items-end gap-3"
                            >
                                <label className="space-y-1 text-sm">
                                    <span className="block">From</span>
                                    <input
                                        className="rounded-md border px-3 py-2"
                                        type="date"
                                        name="from"
                                        defaultValue={props.from}
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span className="block">To</span>
                                    <input
                                        className="rounded-md border px-3 py-2"
                                        type="date"
                                        name="to"
                                        defaultValue={props.to}
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span className="block">Search</span>
                                    <input
                                        className="rounded-md border px-3 py-2"
                                        name="q"
                                        defaultValue={props.search}
                                        placeholder="Employee name or ID"
                                    />
                                </label>
                                <input
                                    type="hidden"
                                    name="filter"
                                    value={props.filter}
                                />
                                <button
                                    className="rounded-md bg-primary px-4 py-2 text-primary-foreground"
                                    type="submit"
                                >
                                    Show
                                </button>
                                <a
                                    className="rounded-md border px-4 py-2"
                                    href="/hr3/time-attendance/time"
                                >
                                    Last 31 days
                                </a>
                                <a
                                    className="rounded-md border px-4 py-2"
                                    href={`/hr3/time-attendance/employee-attendance-report?${new URLSearchParams({ start: props.from, end: props.to })}`}
                                >
                                    Export PDF
                                </a>
                            </form>
                            <nav
                                className="flex flex-wrap gap-2"
                                aria-label="Filter attendance records"
                            >
                                {filters.map(([value, label]) => (
                                    <a
                                        key={value}
                                        aria-current={
                                            props.filter === value
                                                ? 'page'
                                                : undefined
                                        }
                                        className={`rounded-md border px-3 py-2 text-sm ${props.filter === value ? 'bg-muted font-medium' : ''}`}
                                        href={filterUrl(value)}
                                    >
                                        {label}
                                    </a>
                                ))}
                            </nav>
                            <div className="ui-table-scroll overflow-x-auto">
                                <table className="ui-table w-full text-left text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="p-2">Employee</th>
                                            <th className="p-2">Date</th>
                                            <th className="p-2">Time</th>
                                            <th className="p-2">Break</th>
                                            <th className="p-2">Hours</th>
                                            <th className="p-2">Status</th>
                                            <th className="p-2">Photos</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {props.records.map((row) => (
                                            <tr
                                                key={row.attendance_id}
                                                className="border-b"
                                            >
                                                <td className="p-2">
                                                    <strong>
                                                        {row.first_name}{' '}
                                                        {row.last_name}
                                                    </strong>
                                                    <small className="block text-muted-foreground">
                                                        {[
                                                            row.position,
                                                            row.department_name,
                                                            row.employee_code,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' · ')}
                                                    </small>
                                                    {row.remarks && (
                                                        <details className="mt-1">
                                                            <summary>
                                                                Remarks
                                                            </summary>
                                                            {row.remarks}
                                                        </details>
                                                    )}
                                                </td>
                                                <td className="p-2 whitespace-nowrap">
                                                    {row.work_date}
                                                </td>
                                                <td className="p-2 whitespace-nowrap">
                                                    {time(row.clock_in)} →{' '}
                                                    {time(row.clock_out)}
                                                </td>
                                                <td className="p-2 whitespace-nowrap">
                                                    {row.break_in ||
                                                    row.break_out
                                                        ? `${time(row.break_in)} → ${time(row.break_out)}`
                                                        : '—'}
                                                </td>
                                                <td className="p-2 whitespace-nowrap">
                                                    {row.hours_label}
                                                </td>
                                                <td className="p-2 whitespace-nowrap">
                                                    {row.status}
                                                </td>
                                                <td className="p-2 whitespace-nowrap">
                                                    {[
                                                        row.clock_in_photo,
                                                        row.clock_out_photo,
                                                    ]
                                                        .filter(Boolean)
                                                        .map((photo, index) => (
                                                            <a
                                                                className="mr-2 underline"
                                                                key={photo}
                                                                href={
                                                                    photo ??
                                                                    undefined
                                                                }
                                                                target="_blank"
                                                                rel="noreferrer"
                                                            >
                                                                {index === 0
                                                                    ? 'In photo'
                                                                    : 'Out photo'}
                                                            </a>
                                                        ))}
                                                    {!row.clock_in_photo &&
                                                        !row.clock_out_photo &&
                                                        '—'}
                                                </td>
                                            </tr>
                                        ))}
                                        {props.records.length === 0 && (
                                            <tr>
                                                <td
                                                    className="p-3 text-muted-foreground"
                                                    colSpan={7}
                                                >
                                                    No attendance records found
                                                    for these dates.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                            {props.lastPage > 1 && (
                                <div className="flex items-center justify-between">
                                    <a
                                        className="rounded-md border px-3 py-2"
                                        href={filterUrl(
                                            props.filter,
                                            Math.max(1, props.page - 1),
                                        )}
                                    >
                                        Previous
                                    </a>
                                    <span className="text-sm text-muted-foreground">
                                        Page {props.page} of {props.lastPage}
                                    </span>
                                    <a
                                        className="rounded-md border px-3 py-2"
                                        href={filterUrl(
                                            props.filter,
                                            Math.min(
                                                props.lastPage,
                                                props.page + 1,
                                            ),
                                        )}
                                    >
                                        Next
                                    </a>
                                </div>
                            )}
                        </section>
                    </>
                )}
            </div>
        </>
    );
}

AttendanceLog.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
