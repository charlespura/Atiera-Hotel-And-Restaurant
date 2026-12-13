import { PageTitle } from '@/components/shell/page-title';
import AppLayout from '@/layouts/app-layout';
import type { ReactNode } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

type RequestRow = {
    request_id: string;
    employee_id: string;
    work_date: string;
    start_at: string;
    end_at: string;
    span: string;
    hours: number;
    reason: string;
    filed_late: number;
    status: string;
    review_note: string | null;
    name?: string;
    department_name?: string | null;
    clocked_ot?: number | null;
    context?: DayContext;
};

type DayContext = {
    shift: { code: string; start: string; end: string } | null;
    clock: {
        first_in: string;
        last_out: string | null;
        worked: number | null;
    } | null;
    future: boolean;
};

type Props = {
    canRequest: boolean;
    canApprove: boolean;
    employeeId: string;
    workDate: string;
    today: string;
    minDate: string;
    maxDate: string;
    mine: RequestRow[];
    queue: RequestRow[];
    decided: RequestRow[];
    myMonth: number;
    multiplier: number;
    approvalNeeded: boolean;
};

const page = '/hr3/overtime/requests';

function post(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;
    const submitter =
        event.nativeEvent instanceof SubmitEvent
            ? event.nativeEvent.submitter
            : null;
    const data: Record<string, string> = {};
    new FormData(form).forEach((value, key) => {
        if (typeof value === 'string') data[key] = value;
    });
    if (
        (submitter instanceof HTMLButtonElement ||
            submitter instanceof HTMLInputElement) &&
        submitter.name
    ) {
        data[submitter.name] = submitter.value;
    }
    router.post(page + window.location.search, data, { preserveScroll: true });
}

function dateLabel(value: string) {
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);
    return new Intl.DateTimeFormat('en-PH', {
        dateStyle: 'medium',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(year, month - 1, day)));
}

function timeLabel(value: string | null | undefined) {
    if (!value) return 'still in';
    const match = value.match(/[ T](\d{2}):(\d{2})/);
    if (!match) return value;
    const hour = Number(match[1]);
    return `${hour % 12 || 12}:${match[2]} ${hour < 12 ? 'AM' : 'PM'}`;
}

function hoursLabel(hours: number) {
    return `${Number(hours)
        .toFixed(2)
        .replace(/\.?0+$/, '')} h`;
}

function DayContext({ context }: { context?: DayContext }) {
    if (!context) return null;
    const shift = context.shift
        ? `Shift ${context.shift.code} ${timeLabel(` ${context.shift.start}`)}–${timeLabel(` ${context.shift.end}`)}`
        : 'No shift scheduled';
    return (
        <span>
            {shift}
            {context.clock ? (
                <>
                    <br />
                    Clocked {timeLabel(context.clock.first_in)}–
                    {timeLabel(context.clock.last_out)}
                    {context.clock.worked !== null
                        ? ` · ${hoursLabel(context.clock.worked)} worked`
                        : ''}
                </>
            ) : (
                <>
                    <br />
                    {context.future ? 'Not worked yet' : 'No clock-in that day'}
                </>
            )}
        </span>
    );
}

export default function OvertimeRequests(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string } }>()
        .props.flash;

    return (
        <>
            <Head title="Overtime requests" />
            <div className="space-y-6">
                <header>
                    <PageTitle title="Overtime" fallback />
                    <p className="mt-1 text-sm text-muted-foreground">
                        Request overtime, review your hours, and approve
                        requests in your scope.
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

                <div className="grid gap-6 xl:grid-cols-2">
                    <div className="space-y-6">
                        {props.canApprove && (
                            <section className="space-y-4 rounded-lg border p-5">
                                <h2 className="text-lg font-medium">
                                    Waiting for your approval{' '}
                                    <span className="text-sm text-muted-foreground">
                                        ({props.queue.length})
                                    </span>
                                </h2>
                                {props.queue.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        Nothing waiting for you.
                                    </p>
                                ) : (
                                    props.queue.map((item) => (
                                        <article
                                            key={item.request_id}
                                            className="space-y-3 border-t pt-4"
                                        >
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                <div>
                                                    <p className="font-medium">
                                                        {item.name}
                                                    </p>
                                                    <p className="text-sm text-muted-foreground">
                                                        {item.department_name ||
                                                            ''}
                                                    </p>
                                                </div>
                                                <div>
                                                    <p>
                                                        {dateLabel(
                                                            item.work_date,
                                                        )}{' '}
                                                        ·{' '}
                                                        <strong>
                                                            {hoursLabel(
                                                                item.hours,
                                                            )}
                                                        </strong>
                                                    </p>
                                                    <p className="text-sm text-muted-foreground">
                                                        {item.span}
                                                        {item.filed_late
                                                            ? ' · Filed late'
                                                            : ''}
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="grid gap-3 text-sm sm:grid-cols-2">
                                                <p>
                                                    <strong>
                                                        Clocked overtime:
                                                    </strong>{' '}
                                                    {item.clocked_ot == null
                                                        ? item.work_date >
                                                          props.today
                                                            ? 'Not worked yet'
                                                            : 'No timesheet yet'
                                                        : hoursLabel(
                                                              item.clocked_ot,
                                                          )}
                                                    {item.clocked_ot != null &&
                                                    item.clocked_ot + 0.01 <
                                                        item.hours
                                                        ? ' · Conflict: asks more than the clock shows'
                                                        : ''}
                                                </p>
                                                <p>
                                                    <strong>
                                                        Shift / clock:
                                                    </strong>{' '}
                                                    <DayContext
                                                        context={item.context}
                                                    />
                                                </p>
                                            </div>
                                            <p className="text-sm">
                                                <strong>Reason:</strong>{' '}
                                                {item.reason}
                                            </p>
                                            <form
                                                onSubmit={post}
                                                className="flex flex-wrap gap-2"
                                            >
                                                <input
                                                    type="hidden"
                                                    name="request_id"
                                                    value={item.request_id}
                                                />
                                                <input
                                                    className="min-w-52 flex-1 rounded-md border px-3 py-2 text-sm"
                                                    name="review_note"
                                                    maxLength={500}
                                                    placeholder="Note (needed to reject)"
                                                    aria-label={`Note for ${item.name}`}
                                                />
                                                <button
                                                    className="rounded-md border px-3 py-2 text-sm"
                                                    name="action"
                                                    value="approve"
                                                >
                                                    Approve
                                                </button>
                                                <button
                                                    className="rounded-md border px-3 py-2 text-sm"
                                                    name="action"
                                                    value="reject"
                                                >
                                                    Reject
                                                </button>
                                            </form>
                                        </article>
                                    ))
                                )}
                            </section>
                        )}

                        {props.canRequest && (
                            <section className="space-y-4 rounded-lg border p-5">
                                <h2 className="text-lg font-medium">
                                    My overtime{' '}
                                    <span className="text-sm text-muted-foreground">
                                        Approved this month:{' '}
                                        {hoursLabel(props.myMonth)}
                                    </span>
                                </h2>
                                {props.mine.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        No overtime filed yet.
                                    </p>
                                ) : (
                                    props.mine.map((item) => (
                                        <article
                                            key={item.request_id}
                                            className="flex flex-wrap items-start justify-between gap-3 border-t pt-4"
                                        >
                                            <div>
                                                <p className="font-medium">
                                                    {dateLabel(item.work_date)}{' '}
                                                    · {item.span}
                                                </p>
                                                <p className="text-sm">
                                                    {hoursLabel(item.hours)} ·{' '}
                                                    {item.reason}
                                                </p>
                                                {item.review_note && (
                                                    <p className="text-sm text-muted-foreground">
                                                        Approver:{' '}
                                                        {item.review_note}
                                                    </p>
                                                )}
                                                <p className="text-xs text-muted-foreground">
                                                    {item.status}
                                                </p>
                                            </div>
                                            {item.status === 'Pending' && (
                                                <form
                                                    onSubmit={post}
                                                    data-confirm="Cancel this overtime request?"
                                                >
                                                    <input
                                                        type="hidden"
                                                        name="action"
                                                        value="cancel"
                                                    />
                                                    <input
                                                        type="hidden"
                                                        name="request_id"
                                                        value={item.request_id}
                                                    />
                                                    <button className="rounded-md border px-3 py-2 text-sm">
                                                        Cancel
                                                    </button>
                                                </form>
                                            )}
                                        </article>
                                    ))
                                )}
                            </section>
                        )}

                        {props.decided.length > 0 && (
                            <section className="space-y-4 rounded-lg border p-5">
                                <h2 className="text-lg font-medium">
                                    Decided in the last 30 days
                                </h2>
                                {props.decided.map((item) => (
                                    <article
                                        key={item.request_id}
                                        className="border-t pt-3 text-sm"
                                    >
                                        <p>
                                            <strong>{item.name}</strong> ·{' '}
                                            {dateLabel(item.work_date)} ·{' '}
                                            {hoursLabel(item.hours)} ·{' '}
                                            {item.status}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {item.review_note || '—'}
                                        </p>
                                    </article>
                                ))}
                            </section>
                        )}
                    </div>

                    {props.canRequest && props.employeeId && (
                        <aside className="h-fit space-y-4 rounded-lg border p-5">
                            <h2 className="text-lg font-medium">
                                File overtime
                            </h2>
                            <form onSubmit={post} className="space-y-3">
                                <input
                                    type="hidden"
                                    name="action"
                                    value="request"
                                />
                                <label className="block space-y-1 text-sm">
                                    <span>Date</span>
                                    <input
                                        className="w-full rounded-md border px-3 py-2"
                                        type="date"
                                        name="work_date"
                                        required
                                        min={props.minDate}
                                        max={props.maxDate}
                                        defaultValue={props.workDate}
                                    />
                                </label>
                                <label className="block space-y-1 text-sm">
                                    <span>From</span>
                                    <input
                                        className="w-full rounded-md border px-3 py-2"
                                        type="time"
                                        name="start_time"
                                        required
                                    />
                                </label>
                                <label className="block space-y-1 text-sm">
                                    <span>To</span>
                                    <input
                                        className="w-full rounded-md border px-3 py-2"
                                        type="time"
                                        name="end_time"
                                        required
                                    />
                                    <small className="text-muted-foreground">
                                        An end time earlier than the start means
                                        the next day.
                                    </small>
                                </label>
                                <label className="block space-y-1 text-sm">
                                    <span>Reason</span>
                                    <textarea
                                        className="w-full rounded-md border px-3 py-2"
                                        name="reason"
                                        rows={2}
                                        maxLength={500}
                                        required
                                        placeholder="For example: banquet for 200 guests ran late"
                                    />
                                </label>
                                <p className="text-sm text-muted-foreground">
                                    File before you work overtime. In an
                                    emergency, file within 7 days; it is marked
                                    filed late.{' '}
                                    {props.approvalNeeded
                                        ? 'Payroll pays only approved overtime, '
                                        : 'Overtime is paid '}
                                    at {Math.round(props.multiplier * 100)}% of
                                    your hourly rate.
                                </p>
                                <button className="rounded-md border px-4 py-2">
                                    Send for approval
                                </button>
                            </form>
                        </aside>
                    )}
                </div>
            </div>
        </>
    );
}

OvertimeRequests.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
