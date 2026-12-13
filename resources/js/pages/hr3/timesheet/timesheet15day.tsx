import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';

type Period = {
    start: string;
    end: string;
    status: string;
    timesheets: number;
    people: number;
    pending: number;
    hours: number;
};

type EmployeeRow = {
    employee_name: string;
    department_name: string | null;
    position_title: string | null;
    total_hours: number;
    overtime: number;
    undertime: number;
    days_worked: number;
    status: string;
};

type Props = {
    scope: 'all' | 'department' | 'own';
    canEdit: boolean;
    periods: Period[];
    detail: Period | null;
    detailRows: EmployeeRow[];
    current: { start: string; end: string; status: string | null };
};

const page = '/hr3/timesheet/timesheet15day';

function parts(value: string) {
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);
    return new Date(Date.UTC(year, month - 1, day));
}

function format(date: Date, options: Intl.DateTimeFormatOptions) {
    return new Intl.DateTimeFormat('en-US', {
        ...options,
        timeZone: 'UTC',
    }).format(date);
}

/** "Dec 1 – 15, 2026", "Dec 16, 2026 – Jan 15, 2027", as the legacy page labels a period. */
function periodLabel(start: string, end: string) {
    const s = parts(start);
    const e = parts(end);
    const sameYear = s.getUTCFullYear() === e.getUTCFullYear();
    const sameMonth = sameYear && s.getUTCMonth() === e.getUTCMonth();
    const first = format(
        s,
        sameYear
            ? { month: 'short', day: 'numeric' }
            : { month: 'short', day: 'numeric', year: 'numeric' },
    );
    const last = sameMonth
        ? `${e.getUTCDate()}, ${e.getUTCFullYear()}`
        : format(e, { month: 'short', day: 'numeric', year: 'numeric' });
    return `${first} – ${last}`;
}

function days(period: Period) {
    return (
        Math.round(
            (parts(period.end).getTime() - parts(period.start).getTime()) /
                86400000,
        ) + 1
    );
}

function DecideButtons({
    period,
    back,
}: {
    period: Period;
    back: 'list' | 'detail';
}) {
    const label = periodLabel(period.start, period.end);
    const send = (action: 'Approved' | 'Rejected') => {
        const verb = action === 'Approved' ? 'Approve' : 'Reject';
        const question = `${verb} ${label}?\n\nEvery Pending timesheet in this period that you may decide is ${action.toLowerCase()}. Your own and payroll-approved dates are skipped.`;
        if (!window.confirm(question)) return;
        router.post(
            page,
            {
                timesheet_action: action,
                period_start_15: period.start,
                period_end_15: period.end,
                back,
            },
            { preserveScroll: true },
        );
    };
    return (
        <>
            <button
                type="button"
                className="rounded-md border px-2 py-1"
                onClick={() => send('Approved')}
            >
                Approve
            </button>
            <button
                type="button"
                className="rounded-md border px-2 py-1"
                onClick={() => send('Rejected')}
            >
                Reject
            </button>
        </>
    );
}

export default function CutoffReview(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string } }>()
        .props.flash;
    const { canEdit, detail } = props;
    const pendingPeriods = props.periods.filter(
        (period) => period.pending > 0,
    ).length;

    return (
        <>
            <Head title="Cut-off review" />
            <div className="space-y-6">
                <header>
                    <PageTitle title="Cut-off review" fallback />
                    <p className="mt-1 text-sm text-muted-foreground">
                        Semi-monthly pay periods: the 1st to the 15th, and the
                        16th to the end of the month
                    </p>
                </header>

                {(flash?.success || flash?.danger) && (
                    <p
                        className="rounded border p-3 text-sm"
                        role={flash.danger ? 'alert' : 'status'}
                    >
                        {flash.danger || flash.success}
                    </p>
                )}

                {detail ? (
                    <>
                        <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Stat
                                label="Employees"
                                value={String(props.detailRows.length)}
                                note={periodLabel(detail.start, detail.end)}
                            />
                            <Stat
                                label="Timesheets"
                                value={String(detail.timesheets)}
                                note="In this period"
                            />
                            <Stat
                                label="Pending"
                                value={String(detail.pending)}
                                note={
                                    canEdit
                                        ? 'Waiting for a decision'
                                        : 'In review'
                                }
                            />
                            <Stat
                                label="Total hours"
                                value={`${detail.hours.toFixed(1)}h`}
                                note="All timesheets in the period"
                            />
                        </section>
                        <section className="space-y-4 rounded-lg border p-5">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 className="font-semibold">
                                    {periodLabel(detail.start, detail.end)}
                                </h2>
                                <Link className="text-sm underline" href={page}>
                                    All periods
                                </Link>
                            </div>
                            {canEdit && detail.pending > 0 && (
                                <div className="flex gap-2 text-sm">
                                    <DecideButtons
                                        period={detail}
                                        back="detail"
                                    />
                                </div>
                            )}
                            <div className="ui-table-scroll overflow-x-auto">
                                <table className="ui-table w-full text-left text-sm">
                                    <thead className="text-muted-foreground">
                                        <tr>
                                            <th className="p-2">Employee</th>
                                            <th className="p-2">Department</th>
                                            <th className="p-2">Position</th>
                                            <th className="p-2 text-right">
                                                Days worked
                                            </th>
                                            <th className="p-2 text-right">
                                                Total hours
                                            </th>
                                            <th className="p-2 text-right">
                                                Overtime
                                            </th>
                                            <th className="p-2 text-right">
                                                Undertime
                                            </th>
                                            <th className="p-2">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {props.detailRows.length === 0 && (
                                            <tr>
                                                <td
                                                    className="p-4 text-muted-foreground"
                                                    colSpan={8}
                                                >
                                                    No employee records found
                                                    for this period.
                                                </td>
                                            </tr>
                                        )}
                                        {props.detailRows.map((row, index) => (
                                            <tr
                                                key={`${row.employee_name}-${index}`}
                                                className="border-t"
                                            >
                                                <td className="p-2">
                                                    <strong>
                                                        {row.employee_name}
                                                    </strong>
                                                </td>
                                                <td className="p-2">
                                                    {row.department_name ??
                                                        'N/A'}
                                                </td>
                                                <td className="p-2">
                                                    {row.position_title ??
                                                        'N/A'}
                                                </td>
                                                <td className="p-2 text-right">
                                                    {row.days_worked} days
                                                </td>
                                                <td className="p-2 text-right">
                                                    {row.total_hours.toFixed(2)}{' '}
                                                    hrs
                                                </td>
                                                <td className="p-2 text-right">
                                                    {row.overtime.toFixed(2)}{' '}
                                                    hrs
                                                </td>
                                                <td className="p-2 text-right">
                                                    {row.undertime.toFixed(2)}{' '}
                                                    hrs
                                                </td>
                                                <td className="p-2">
                                                    {row.status}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </>
                ) : (
                    <>
                        <section className="grid gap-3 sm:grid-cols-3">
                            <Stat
                                label="Pay periods"
                                value={String(props.periods.length)}
                                note={
                                    {
                                        all: 'All departments',
                                        department: 'My department',
                                        own: 'My timesheets',
                                    }[props.scope]
                                }
                            />
                            <Stat
                                label="With pending timesheets"
                                value={String(pendingPeriods)}
                                note={
                                    canEdit
                                        ? 'Waiting for a decision'
                                        : 'In review'
                                }
                            />
                            <Stat
                                label="This period"
                                value={props.current.status ?? '—'}
                                note={periodLabel(
                                    props.current.start,
                                    props.current.end,
                                )}
                            />
                        </section>
                        <section className="space-y-4 rounded-lg border p-5">
                            <div>
                                <h2 className="font-semibold">Pay periods</h2>
                                <p className="text-sm text-muted-foreground">
                                    Approving or rejecting a period applies to
                                    its Pending timesheets. Open a period to
                                    review employee hours first.
                                </p>
                            </div>
                            <div className="ui-table-scroll overflow-x-auto">
                                <table className="ui-table w-full text-left text-sm">
                                    <thead className="text-muted-foreground">
                                        <tr>
                                            <th className="p-2">Period</th>
                                            <th className="p-2 text-right">
                                                Employees
                                            </th>
                                            <th className="p-2 text-right">
                                                Timesheets
                                            </th>
                                            <th className="p-2 text-right">
                                                Pending
                                            </th>
                                            <th className="p-2 text-right">
                                                Total hours
                                            </th>
                                            <th className="p-2">Status</th>
                                            <th className="p-2" />
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {props.periods.length === 0 && (
                                            <tr>
                                                <td
                                                    className="p-4 text-muted-foreground"
                                                    colSpan={7}
                                                >
                                                    No timesheet periods yet.
                                                    Periods appear here when
                                                    timesheet records are
                                                    available.
                                                </td>
                                            </tr>
                                        )}
                                        {props.periods.map((period) => (
                                            <tr
                                                key={period.start}
                                                className="border-t"
                                            >
                                                <td className="p-2">
                                                    <Link
                                                        className="underline"
                                                        href={`${page}?period=${period.start}`}
                                                    >
                                                        <strong>
                                                            {periodLabel(
                                                                period.start,
                                                                period.end,
                                                            )}
                                                        </strong>
                                                    </Link>
                                                    <br />
                                                    <small className="text-muted-foreground">
                                                        {days(period)} calendar
                                                        days
                                                    </small>
                                                </td>
                                                <td className="p-2 text-right">
                                                    {period.people}
                                                </td>
                                                <td className="p-2 text-right">
                                                    {period.timesheets}
                                                </td>
                                                <td className="p-2 text-right">
                                                    {period.pending}
                                                </td>
                                                <td className="p-2 text-right">
                                                    {period.hours.toFixed(1)}h
                                                </td>
                                                <td className="p-2">
                                                    {period.status ===
                                                    'Mixed' ? (
                                                        <span title="This period contains more than one approval status">
                                                            Mixed
                                                        </span>
                                                    ) : (
                                                        period.status
                                                    )}
                                                </td>
                                                <td className="p-2">
                                                    <div className="flex gap-2">
                                                        <Link
                                                            className="rounded-md border px-2 py-1"
                                                            href={`${page}?period=${period.start}`}
                                                        >
                                                            View
                                                        </Link>
                                                        {canEdit &&
                                                            period.pending >
                                                                0 && (
                                                                <DecideButtons
                                                                    period={
                                                                        period
                                                                    }
                                                                    back="list"
                                                                />
                                                            )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </>
                )}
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

CutoffReview.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
