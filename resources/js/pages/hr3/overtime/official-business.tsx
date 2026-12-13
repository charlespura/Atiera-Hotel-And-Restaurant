import { PageTitle } from '@/components/shell/page-title';
import AppLayout from '@/layouts/app-layout';
import type { ReactNode } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

type DayContext = {
    shift: { code: string; start: string; end: string } | null;
    clock: {
        first_in: string;
        last_out: string | null;
        worked: number | null;
    } | null;
    future: boolean;
};

type RequestRow = {
    request_id: string;
    employee_id: string;
    work_date: string;
    start_at: string;
    end_at: string;
    span: string;
    hours: number;
    destination: string;
    purpose: string;
    whole_day: number;
    filed_late: number;
    status: string;
    review_note: string | null;
    name?: string;
    department_name?: string | null;
    context?: DayContext;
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
};

const page = '/hr3/overtime/official-business';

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

export default function OfficialBusiness(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string } }>()
        .props.flash;

    return (
        <>
            <Head title="Official business" />
            <div className="space-y-6">
                <header>
                    <PageTitle title="Official business" fallback />
                    <p className="mt-1 text-sm text-muted-foreground">
                        Request work-related travel and review submissions in
                        your approval scope.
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
                                                    {' '}
                                                    <p>
                                                        {dateLabel(
                                                            item.work_date,
                                                        )}{' '}
                                                        ·{' '}
                                                        <strong>
                                                            {item.whole_day
                                                                ? 'Whole day'
                                                                : hoursLabel(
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
                                                        Destination:
                                                    </strong>{' '}
                                                    {item.destination}
                                                    <br />
                                                    <strong>
                                                        Purpose:
                                                    </strong>{' '}
                                                    {item.purpose}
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
                                    My requests
                                </h2>
                                {props.mine.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        No official business filed yet.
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
                                                    ·{' '}
                                                    {item.whole_day
                                                        ? 'Whole day'
                                                        : `${item.span} · ${hoursLabel(item.hours)}`}
                                                </p>
                                                <p className="text-sm">
                                                    {item.destination} —{' '}
                                                    {item.purpose}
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
                                                    className="flex gap-2"
                                                    data-confirm="Cancel this official business request?"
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
                                            {item.whole_day
                                                ? 'Whole day'
                                                : hoursLabel(item.hours)}{' '}
                                            · {item.status}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {item.destination} — {item.purpose}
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
                                File official business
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
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        name="whole_day"
                                        value="1"
                                    />{' '}
                                    Whole day
                                </label>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <label className="block space-y-1 text-sm">
                                        <span>From</span>
                                        <input
                                            className="w-full rounded-md border px-3 py-2"
                                            type="time"
                                            name="start_time"
                                        />
                                    </label>
                                    <label className="block space-y-1 text-sm">
                                        <span>To</span>
                                        <input
                                            className="w-full rounded-md border px-3 py-2"
                                            type="time"
                                            name="end_time"
                                        />
                                        <small className="text-muted-foreground">
                                            End earlier than start means the
                                            next day.
                                        </small>
                                    </label>
                                </div>
                                <label className="block space-y-1 text-sm">
                                    <span>Destination</span>
                                    <input
                                        className="w-full rounded-md border px-3 py-2"
                                        name="destination"
                                        maxLength={200}
                                        required
                                    />
                                </label>
                                <label className="block space-y-1 text-sm">
                                    <span>Purpose</span>
                                    <textarea
                                        className="w-full rounded-md border px-3 py-2"
                                        name="purpose"
                                        rows={2}
                                        maxLength={500}
                                        required
                                    />
                                </label>
                                <p className="text-sm text-muted-foreground">
                                    Approved official business is not counted as
                                    absent, late or undertime, and payroll does
                                    not deduct it. File before you go; in an
                                    emergency, file within 7 days.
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

OfficialBusiness.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
