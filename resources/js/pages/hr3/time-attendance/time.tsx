import { t as translate } from '@/lib/i18n';
import { DataTable } from '@/components/erp';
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
    perPage: number;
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

    function filterUrl(filter: string, page = 1, per = props.perPage): string {
        const query = new URLSearchParams({
            from: props.from,
            to: props.to,
            filter,
            q: props.search,
            page: String(page),
            per: String(per),
        });
        return `/hr3/time-attendance/time?${query.toString()}`;
    }

    return (
        <>
            <Head title={translate("Attendance log")} />
            <div className="space-y-6">
                <header>
                    <PageTitle title={translate("Time and attendance")} fallback />
                    <p className="mt-1 text-sm text-muted-foreground">
                        {own
                            ? translate("Your attendance records and break actions.")
                            : translate("Attendance records for the employees in your authorized scope.")}
                    </p>
                </header>

                {own ? (
                    <>
                        <section className="hr-grid hr-grid-3">
                            <article className="hr-stat">
                                <h2 className="hr-stat-label">
                                    {translate("Today’s status")}</h2>
                                <p className="hr-stat-value">
                                    {props.latest.clock_in
                                        ? props.latest.clock_out
                                            ? translate("Clocked out")
                                            : translate("Clocked in")
                                        : translate("Not clocked in")}
                                </p>
                                <p className="hr-stat-note">
                                    {props.latest.clock_in
                                        ? translate("In at :value1", { value1: time(String(props.latest.clock_in)) })
                                        : translate("Latest attendance")}
                                </p>
                            </article>
                            <article className="hr-stat">
                                <h2 className="hr-stat-label">
                                    {translate("Hours worked")}</h2>
                                <p className="hr-stat-value">
                                    {duration(props.workedSeconds)}
                                </p>
                                <p className="hr-stat-note">
                                    {translate("Latest attendance, less the break")}</p>
                            </article>
                            <article className="hr-stat">
                                <h2 className="hr-stat-label">
                                    {translate("Break")}</h2>
                                <p className="hr-stat-value">
                                    {props.latest.break_in &&
                                    !props.latest.break_out
                                        ? translate("On break")
                                        : props.latest.break_out
                                          ? translate("Taken")
                                          : translate("Not taken")}
                                </p>
                                <p className="hr-stat-note">
                                    {props.latest.break_in &&
                                    !props.latest.break_out
                                        ? translate("Since :value1", { value1: time(String(props.latest.break_in)) })
                                        : translate("Latest attendance")}
                                </p>
                            </article>
                        </section>

                        <section className="hr-card">
                            <h2 className="mb-1 text-lg font-medium">
                                {translate("My attendance")}</h2>
                            <p className="mb-4 text-sm text-muted-foreground">
                                {translate("Break in and break out while you are clocked in.")}</p>
                            <form
                                onSubmit={submitBreak}
                                className="mb-4 flex gap-2"
                            >
                                {!props.latest.break_in &&
                                    props.latest.clock_in &&
                                    !props.latest.clock_out && (
                                        <button
                                            className="ui-button ui-button-secondary"
                                            type="submit"
                                            onClick={() =>
                                                form.setData(
                                                    'action',
                                                    'break_in',
                                                )
                                            }
                                            disabled={form.processing}
                                        >
                                            {translate("Break in")}</button>
                                    )}
                                {props.latest.break_in &&
                                    !props.latest.break_out &&
                                    !props.latest.clock_out && (
                                        <button
                                            className="ui-button ui-button-secondary"
                                            type="submit"
                                            onClick={() =>
                                                form.setData(
                                                    'action',
                                                    'break_out',
                                                )
                                            }
                                            disabled={form.processing}
                                        >
                                            {translate("Break out")}</button>
                                    )}
                            </form>
                            {form.errors.action && (
                                <p className="mb-3 text-sm text-destructive">
                                    {form.errors.action}
                                </p>
                            )}
                            <DataTable label={translate("My attendance")} rows={props.mine} rowKey={(row) => String(row.attendance_id)} empty={translate("No attendance records found.")} columns={[
    { label: translate("Work date"), cell: (row) => row.work_date },
    { label: translate("Clock in"), cell: (row) => time(row.clock_in) },
    { label: translate("Clock out"), cell: (row) => time(row.clock_out) },
    { label: translate("Break in"), cell: (row) => time(row.break_in) },
    { label: translate("Break out"), cell: (row) => time(row.break_out) },
    { label: translate("Hours worked"), cell: (row) => row.hours_worked === null
                                                        ? '—'
                                                        : duration(
                                                              row.hours_worked *
                                                                  3600,
                                                          ) },
    { label: translate("Remarks"), cell: (row) => row.remarks || '—' },
]} />
                        </section>
                    </>
                ) : (
                    <>
                        {props.stats && (
                            <section className="hr-grid hr-grid-4">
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
                                        className="hr-stat"
                                    >
                                        <p className="hr-stat-label">
                                            {label}
                                        </p>
                                        <p className="hr-stat-value">
                                            {value}
                                        </p>
                                        <p className="hr-stat-note">
                                            {note}
                                        </p>
                                    </article>
                                ))}
                            </section>
                        )}
                        {props.canEnterForOthers && (
                            <p className="hr-alert hr-alert-info">
                                {translate("To fix clock times, use")}{' '}
                                <a
                                    className="underline"
                                    href="/hr3/time-attendance/corrections.php?for=1#correctionForm"
                                >
                                    {translate("Corrections → File for an employee")}</a>
                                .
                            </p>
                        )}
                        <section className="hr-card space-y-4">
                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                <h2 className="text-lg font-medium">
                                    {translate("Attendance records")}</h2>
                                <span className="text-sm text-muted-foreground">
                                    {props.total}  {translate("record(s)")}</span>
                            </div>
                            <form
                                method="get"
                                action="/hr3/time-attendance/time"
                                className="flex flex-wrap items-end gap-3"
                            >
                                <label className="space-y-1 text-sm">
                                    <span className="block">{translate("From")}</span>
                                    <input
                                        className="hr-input"
                                        type="date"
                                        name="from"
                                        defaultValue={props.from}
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span className="block">{translate("To")}</span>
                                    <input
                                        className="hr-input"
                                        type="date"
                                        name="to"
                                        defaultValue={props.to}
                                    />
                                </label>
                                <label className="space-y-1 text-sm">
                                    <span className="block">{translate("Search")}</span>
                                    <input
                                        className="hr-input"
                                        name="q"
                                        defaultValue={props.search}
                                        placeholder={translate("Employee name or ID")}
                                    />
                                </label>
                                <input
                                    type="hidden"
                                    name="filter"
                                    value={props.filter}
                                />
                                <button
                                    className="ui-button ui-button-primary"
                                    type="submit"
                                >
                                    {translate("Show")}</button>
                                <a
                                    className="ui-button ui-button-secondary"
                                    href="/hr3/time-attendance/time"
                                >
                                    {translate("Last 31 days")}</a>
                                <a
                                    className="ui-button ui-button-secondary"
                                    href={`/hr3/time-attendance/employee-attendance-report?${new URLSearchParams({ start: props.from, end: props.to })}`}
                                >
                                    {translate("Export PDF")}</a>
                            </form>
                            <nav
                                className="hr-pills"
                                aria-label={translate("Filter attendance records")}
                            >
                                {filters.map(([value, label]) => (
                                    <a
                                        key={value}
                                        aria-current={
                                            props.filter === value
                                                ? 'page'
                                                : undefined
                                        }
                                        className={`hr-pill${props.filter === value ? ' is-active' : ''}`}
                                        href={filterUrl(value)}
                                    >
                                        {label}
                                    </a>
                                ))}
                            </nav>
                            <DataTable server={{ page: props.page, pages: props.lastPage, total: props.total, href: (page) => filterUrl(props.filter, page), perPage: { size: props.perPage, href: (size) => filterUrl(props.filter, 1, size) } }} id="attendanceTable" label={translate("Attendance records")} rows={props.records} rowKey={(row) => String(row.attendance_id)} empty={translate("No attendance records found for these dates.")} columns={[
    { label: translate("Employee"), cell: (row) => <><strong>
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
                                                                {translate("Remarks")}</summary>
                                                            {row.remarks}
                                                        </details>
                                                    )}</> },
    { label: translate("Date"), cell: (row) => row.work_date },
    { label: translate("Time"), cell: (row) => <>{time(row.clock_in)} →{' '}
                                                    {time(row.clock_out)}</> },
    { label: translate("Break"), cell: (row) => row.break_in ||
                                                    row.break_out
                                                        ? `${time(row.break_in)} → ${time(row.break_out)}`
                                                        : '—' },
    { label: translate("Hours"), cell: (row) => row.hours_label },
    { label: translate("Status"), cell: (row) => { const tone = row.status === 'On time' ? 'success' : row.status === 'Working' ? 'info' : row.status === 'Missing out' ? 'danger' : 'warning'; return <span className={`hr-badge hr-badge-${tone}`}>{row.status}</span>; } },
    { label: translate("Photos"), cell: (row) => <>{[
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
                                                                    ? translate("In photo")
                                                                    : translate("Out photo")}
                                                            </a>
                                                        ))}
                                                    {!row.clock_in_photo &&
                                                        !row.clock_out_photo &&
                                                        '—'}</> },
]} />
                        </section>
                    </>
                )}
            </div>
        </>
    );
}

AttendanceLog.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
