import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

const base = '/hr3/shift/req-shift';

type RequestRow = {
    request_id: string;
    employee_id: string;
    employee_name: string;
    department: string | null;
    request_date: string;
    request_type: string;
    request_behavior: string | null;
    shift_id: string | null;
    shift_code: string | null;
    shift_name: string | null;
    start_time: string | null;
    end_time: string | null;
    other_date: string | null;
    swap_employee_id: string | null;
    swap_name: string | null;
    peer_status: string | null;
    status: string;
    notes: string | null;
    review_note: string | null;
    created_at: string;
    approved_at: string | null;
    canPeer: boolean;
    canReview: boolean;
    waitsForPeer: boolean;
    canCancel: boolean;
};
type RequestType = { type_name: string; behavior_key: string | null };
type Shift = {
    shift_id: string;
    shift_code: string;
    shift_name: string;
    start_time: string;
    end_time: string;
};
type Employee = {
    employee_id: string;
    name: string;
    department: string | null;
};
type Tab = { label: string; count: number | null };
type Props = {
    counts: { pending: number; approved: number; rejected: number };
    coworkers: { employee_id: string; name: string }[];
    csrfToken: string;
    employees: Employee[];
    employeeId: string;
    isApprover: boolean;
    maxDate: string;
    minDate: string;
    requestTypes: RequestType[];
    rows: RequestRow[];
    shifts: Shift[];
    tab: string;
    tabs: Record<string, Tab>;
    view: RequestRow | null;
};

function dateLabel(date: string | null): string {
    if (!date) return '—';
    return new Intl.DateTimeFormat('en', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    }).format(new Date(`${date}T12:00:00`));
}

function typeLabel(name: string, behavior: string | null): string {
    const key = behavior || name.toLowerCase().trim().replaceAll(' ', '_');
    return (
        (
            {
                day_off: 'Change of rest day',
                swap: 'Swap with a co-worker',
                extra_shift: 'Extra shift',
                half_day: 'Half day',
            } as Record<string, string>
        )[key] || name
    );
}

function shiftLabel(row: RequestRow): string {
    if (!row.shift_id) return '—';
    const times =
        row.start_time && row.end_time
            ? ` (${row.start_time.slice(0, 5)} – ${row.end_time.slice(0, 5)})`
            : '';
    return `${row.shift_code || ''} ${row.shift_name || ''}${times}`.trim();
}

function confirmCancel(event: FormEvent<HTMLFormElement>) {
    if (
        !window.confirm(
            'Cancel this pending shift request? Decided requests are kept for the record.',
        )
    ) {
        event.preventDefault();
    }
}

function HiddenRequestFields({
    csrfToken,
    requestId,
    tab,
    backToList = true,
}: {
    csrfToken: string;
    requestId: string;
    tab: string;
    backToList?: boolean;
}) {
    return (
        <>
            <input type="hidden" name="_token" value={csrfToken} />
            <input type="hidden" name="request_id" value={requestId} />
            {backToList && <input type="hidden" name="back" value="list" />}
            <input type="hidden" name="tab" value={tab} />
        </>
    );
}

export default function RequestShift(props: Props) {
    const {
        counts,
        coworkers,
        csrfToken,
        employees,
        employeeId,
        isApprover,
        maxDate,
        minDate,
        requestTypes,
        rows,
        shifts,
        tab,
        tabs,
        view,
    } = props;

    return (
        <>
            <Head title="Shift requests" />
            <div className="space-y-6">
                <header>
                    <PageTitle title="Shift requests" fallback />
                    <p className="text-sm text-muted-foreground">
                        Request a shift change, an extra shift, or a co-worker
                        swap.
                    </p>
                </header>

                {view ? (
                    <section className="hr-split">
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    {typeLabel(
                                        view.request_type,
                                        view.request_behavior,
                                    )}{' '}
                                    · {view.employee_name}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <Link className="text-sm underline" href={base}>
                                    Back to shift requests
                                </Link>
                                <dl className="grid grid-cols-[8rem_1fr] gap-x-4 gap-y-3 text-sm">
                                    <dt className="text-muted-foreground">
                                        Status
                                    </dt>
                                    <dd>{view.status}</dd>
                                    <dt className="text-muted-foreground">
                                        Employee
                                    </dt>
                                    <dd>
                                        {view.employee_name}
                                        {view.department
                                            ? ` · ${view.department}`
                                            : ''}
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        Request date
                                    </dt>
                                    <dd>{dateLabel(view.request_date)}</dd>
                                    <dt className="text-muted-foreground">
                                        Type
                                    </dt>
                                    <dd>
                                        {typeLabel(
                                            view.request_type,
                                            view.request_behavior,
                                        )}
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        Shift
                                    </dt>
                                    <dd>{shiftLabel(view)}</dd>
                                    {view.other_date && (
                                        <>
                                            <dt className="text-muted-foreground">
                                                Work instead
                                            </dt>
                                            <dd>
                                                {dateLabel(view.other_date)}
                                            </dd>
                                        </>
                                    )}
                                    {view.swap_employee_id && (
                                        <>
                                            <dt className="text-muted-foreground">
                                                Swap with
                                            </dt>
                                            <dd>
                                                {view.swap_name || 'Co-worker'}{' '}
                                                ·{' '}
                                                {view.peer_status?.toLowerCase()}
                                            </dd>
                                        </>
                                    )}
                                    <dt className="text-muted-foreground">
                                        Notes
                                    </dt>
                                    <dd>{view.notes || '—'}</dd>
                                    <dt className="text-muted-foreground">
                                        Submitted
                                    </dt>
                                    <dd>{view.created_at}</dd>
                                    {view.approved_at && (
                                        <>
                                            <dt className="text-muted-foreground">
                                                Decided
                                            </dt>
                                            <dd>{view.approved_at}</dd>
                                        </>
                                    )}
                                    {view.review_note && (
                                        <>
                                            <dt className="text-muted-foreground">
                                                Decision note
                                            </dt>
                                            <dd>{view.review_note}</dd>
                                        </>
                                    )}
                                </dl>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader>
                                <CardTitle>Decision</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {view.canPeer && (
                                    <form
                                        method="post"
                                        action={base}
                                        className="flex flex-wrap gap-2"
                                    >
                                        <HiddenRequestFields
                                            csrfToken={csrfToken}
                                            requestId={view.request_id}
                                            tab={tab}
                                            backToList={false}
                                        />
                                        <Button
                                            name="action"
                                            value="peer_accept"
                                        >
                                            Accept swap
                                        </Button>
                                        <Button
                                            name="action"
                                            value="peer_decline"
                                            variant="outline"
                                        >
                                            Decline
                                        </Button>
                                    </form>
                                )}
                                {view.canReview &&
                                    (view.waitsForPeer ? (
                                        <p className="text-sm text-muted-foreground">
                                            Waiting for the co-worker to accept.
                                        </p>
                                    ) : (
                                        <form
                                            method="post"
                                            action={base}
                                            className="space-y-2"
                                        >
                                            <HiddenRequestFields
                                                csrfToken={csrfToken}
                                                requestId={view.request_id}
                                                tab={tab}
                                                backToList={false}
                                            />
                                            <Input
                                                name="review_note"
                                                maxLength={500}
                                                placeholder="Note (optional)"
                                                aria-label="Note for this decision"
                                            />
                                            <div className="flex gap-2">
                                                <Button
                                                    name="action"
                                                    value="approve"
                                                >
                                                    Approve
                                                </Button>
                                                <Button
                                                    name="action"
                                                    value="reject"
                                                    variant="outline"
                                                >
                                                    Reject
                                                </Button>
                                            </div>
                                        </form>
                                    ))}
                                {view.canCancel && (
                                    <form
                                        method="post"
                                        action={base}
                                        onSubmit={confirmCancel}
                                    >
                                        <HiddenRequestFields
                                            csrfToken={csrfToken}
                                            requestId={view.request_id}
                                            tab={tab}
                                            backToList={false}
                                        />
                                        <Button
                                            name="action"
                                            value="cancel"
                                            variant="destructive"
                                        >
                                            Cancel request
                                        </Button>
                                    </form>
                                )}
                                {!view.canPeer &&
                                    !view.canReview &&
                                    !view.canCancel && (
                                        <p className="text-sm text-muted-foreground">
                                            {view.status === 'pending'
                                                ? 'Waiting for the approver.'
                                                : `This request was ${view.status}. Decided requests are kept for the record.`}
                                        </p>
                                    )}
                            </CardContent>
                        </Card>
                    </section>
                ) : (
                    <>
                        <section className="grid gap-4 sm:grid-cols-3">
                            {[
                                [
                                    'Pending',
                                    counts.pending,
                                    isApprover
                                        ? 'Waiting for a decision'
                                        : 'Your requests in review',
                                ],
                                [
                                    'Approved',
                                    counts.approved,
                                    'Applied to the schedule',
                                ],
                                [
                                    'Rejected',
                                    counts.rejected,
                                    'Kept for the record',
                                ],
                            ].map(([label, count, note]) => (
                                <Card key={String(label)}>
                                    <CardHeader>
                                        <CardTitle>{label}</CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <div className="text-2xl font-semibold">
                                            {count}
                                        </div>
                                        <p className="text-sm text-muted-foreground">
                                            {note}
                                        </p>
                                    </CardContent>
                                </Card>
                            ))}
                        </section>

                        <section className="hr-split hr-split-form">
                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        {tabs[tab]?.label || 'My requests'}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <nav
                                        aria-label="Shift request tabs"
                                        className="flex flex-wrap gap-2"
                                    >
                                        {Object.entries(tabs).map(
                                            ([key, item]) => (
                                                <Link
                                                    key={key}
                                                    href={`${base}?tab=${key}`}
                                                    className={`rounded border px-3 py-1.5 text-sm ${tab === key ? 'border-primary bg-primary/10' : 'border-border'}`}
                                                >
                                                    {item.label}
                                                    {item.count !== null
                                                        ? ` · ${item.count}`
                                                        : ''}
                                                </Link>
                                            ),
                                        )}
                                    </nav>
                                    {tab !== 'mine' && (
                                        <form
                                            id="bulkCancel"
                                            method="post"
                                            action={base}
                                            onSubmit={confirmCancel}
                                        >
                                            <input
                                                type="hidden"
                                                name="_token"
                                                value={csrfToken}
                                            />
                                            <input
                                                type="hidden"
                                                name="action"
                                                value="cancel"
                                            />
                                            <input
                                                type="hidden"
                                                name="back"
                                                value="list"
                                            />
                                            <input
                                                type="hidden"
                                                name="tab"
                                                value={tab}
                                            />
                                            <Button
                                                type="submit"
                                                variant="outline"
                                            >
                                                Cancel ticked
                                            </Button>
                                        </form>
                                    )}
                                    <div className="ui-table-scroll overflow-x-auto">
                                        <table className="ui-table w-full min-w-[800px] text-left text-sm">
                                            <thead>
                                                <tr className="border-b">
                                                    {tab !== 'mine' && (
                                                        <th className="p-2">
                                                            Select
                                                        </th>
                                                    )}
                                                    {[
                                                        'Employee',
                                                        'Request date',
                                                        'Type',
                                                        'Shift',
                                                        'Details',
                                                        'Status',
                                                        'Submitted',
                                                        'Actions',
                                                    ].map((heading) => (
                                                        <th
                                                            key={heading}
                                                            className="p-2"
                                                        >
                                                            {heading}
                                                        </th>
                                                    ))}
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {rows.map((row) => (
                                                    <tr
                                                        key={row.request_id}
                                                        className="border-b"
                                                    >
                                                        {tab !== 'mine' && (
                                                            <td className="p-2">
                                                                {row.status.toLowerCase() ===
                                                                    'pending' && (
                                                                    <input
                                                                        type="checkbox"
                                                                        name="request_ids[]"
                                                                        form="bulkCancel"
                                                                        value={
                                                                            row.request_id
                                                                        }
                                                                        aria-label={`Select ${row.employee_name}'s request`}
                                                                    />
                                                                )}
                                                            </td>
                                                        )}
                                                        <td className="p-2">
                                                            <Link
                                                                className="underline"
                                                                href={`${base}?id=${encodeURIComponent(row.request_id)}`}
                                                            >
                                                                <strong>
                                                                    {
                                                                        row.employee_name
                                                                    }
                                                                </strong>
                                                            </Link>
                                                            {row.department && (
                                                                <small className="block text-muted-foreground">
                                                                    {
                                                                        row.department
                                                                    }
                                                                </small>
                                                            )}
                                                        </td>
                                                        <td className="p-2">
                                                            {dateLabel(
                                                                row.request_date,
                                                            )}
                                                        </td>
                                                        <td className="p-2">
                                                            {typeLabel(
                                                                row.request_type,
                                                                row.request_behavior,
                                                            )}
                                                        </td>
                                                        <td className="p-2">
                                                            {shiftLabel(row)}
                                                        </td>
                                                        <td className="max-w-64 p-2">
                                                            {row.other_date && (
                                                                <span>
                                                                    Works
                                                                    instead on{' '}
                                                                    {dateLabel(
                                                                        row.other_date,
                                                                    )}{' '}
                                                                    ·{' '}
                                                                </span>
                                                            )}
                                                            {row.swap_employee_id && (
                                                                <span>
                                                                    Swap with{' '}
                                                                    {row.swap_name ||
                                                                        'co-worker'}{' '}
                                                                    (
                                                                    {row.peer_status?.toLowerCase()}
                                                                    ) ·{' '}
                                                                </span>
                                                            )}
                                                            {row.notes || '—'}
                                                            {row.review_note && (
                                                                <small className="block text-muted-foreground">
                                                                    Note:{' '}
                                                                    {
                                                                        row.review_note
                                                                    }
                                                                </small>
                                                            )}
                                                        </td>
                                                        <td className="p-2">
                                                            {row.status}
                                                        </td>
                                                        <td className="p-2">
                                                            {row.created_at}
                                                        </td>
                                                        <td className="p-2">
                                                            <div className="flex flex-wrap gap-2">
                                                                {row.canPeer && (
                                                                    <form
                                                                        method="post"
                                                                        action={
                                                                            base
                                                                        }
                                                                        className="flex gap-1"
                                                                    >
                                                                        <HiddenRequestFields
                                                                            csrfToken={
                                                                                csrfToken
                                                                            }
                                                                            requestId={
                                                                                row.request_id
                                                                            }
                                                                            tab={
                                                                                tab
                                                                            }
                                                                        />
                                                                        <Button
                                                                            name="action"
                                                                            value="peer_accept"
                                                                            size="sm"
                                                                        >
                                                                            Accept
                                                                        </Button>
                                                                        <Button
                                                                            name="action"
                                                                            value="peer_decline"
                                                                            size="sm"
                                                                            variant="outline"
                                                                        >
                                                                            Decline
                                                                        </Button>
                                                                    </form>
                                                                )}
                                                                {row.canReview &&
                                                                    (row.waitsForPeer ? (
                                                                        <span className="text-xs text-muted-foreground">
                                                                            Waiting
                                                                            for
                                                                            co-worker
                                                                        </span>
                                                                    ) : (
                                                                        <form
                                                                            method="post"
                                                                            action={
                                                                                base
                                                                            }
                                                                            className="flex flex-wrap gap-1"
                                                                        >
                                                                            <HiddenRequestFields
                                                                                csrfToken={
                                                                                    csrfToken
                                                                                }
                                                                                requestId={
                                                                                    row.request_id
                                                                                }
                                                                                tab={
                                                                                    tab
                                                                                }
                                                                            />
                                                                            <Input
                                                                                name="review_note"
                                                                                maxLength={
                                                                                    500
                                                                                }
                                                                                placeholder="Note"
                                                                                aria-label="Note for this decision"
                                                                                className="h-8 w-24"
                                                                            />
                                                                            <Button
                                                                                name="action"
                                                                                value="approve"
                                                                                size="sm"
                                                                            >
                                                                                Approve
                                                                            </Button>
                                                                            <Button
                                                                                name="action"
                                                                                value="reject"
                                                                                size="sm"
                                                                                variant="outline"
                                                                            >
                                                                                Reject
                                                                            </Button>
                                                                        </form>
                                                                    ))}
                                                                {row.canCancel && (
                                                                    <form
                                                                        method="post"
                                                                        action={
                                                                            base
                                                                        }
                                                                        onSubmit={
                                                                            confirmCancel
                                                                        }
                                                                    >
                                                                        <HiddenRequestFields
                                                                            csrfToken={
                                                                                csrfToken
                                                                            }
                                                                            requestId={
                                                                                row.request_id
                                                                            }
                                                                            tab={
                                                                                tab
                                                                            }
                                                                        />
                                                                        <Button
                                                                            name="action"
                                                                            value="cancel"
                                                                            variant="outline"
                                                                            size="sm"
                                                                        >
                                                                            Cancel
                                                                        </Button>
                                                                    </form>
                                                                )}
                                                            </div>
                                                        </td>
                                                    </tr>
                                                ))}
                                                {rows.length === 0 && (
                                                    <tr>
                                                        <td
                                                            className="p-5 text-muted-foreground"
                                                            colSpan={
                                                                tab === 'mine'
                                                                    ? 8
                                                                    : 9
                                                            }
                                                        >
                                                            {tab === 'approve'
                                                                ? 'Nothing waiting for your decision.'
                                                                : 'No shift requests yet.'}
                                                        </td>
                                                    </tr>
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        New shift request{' '}
                                        <span className="block text-sm font-normal text-muted-foreground">
                                            Swaps need the co-worker’s OK first
                                        </span>
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        method="post"
                                        action={base}
                                        className="space-y-4"
                                    >
                                        <input
                                            type="hidden"
                                            name="_token"
                                            value={csrfToken}
                                        />
                                        <input
                                            type="hidden"
                                            name="action"
                                            value="file"
                                        />
                                        {isApprover && (
                                            <label className="block space-y-1 text-sm">
                                                <span>Employee</span>
                                                <select
                                                    name="employee_id"
                                                    required
                                                    defaultValue={employeeId}
                                                    className="block w-full rounded border bg-background p-2"
                                                >
                                                    <option value="">
                                                        Select employee
                                                    </option>
                                                    {employees.map(
                                                        (employee) => (
                                                            <option
                                                                key={
                                                                    employee.employee_id
                                                                }
                                                                value={
                                                                    employee.employee_id
                                                                }
                                                            >
                                                                {employee.name}{' '}
                                                                ·{' '}
                                                                {employee.department ||
                                                                    'No department'}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </label>
                                        )}
                                        <label className="block space-y-1 text-sm">
                                            <span>Request date</span>
                                            <Input
                                                type="date"
                                                name="request_date"
                                                min={minDate}
                                                max={maxDate}
                                                required
                                            />
                                        </label>
                                        <label className="block space-y-1 text-sm">
                                            <span>Request type{isApprover && <> · <Link className="hr-link" href="/shared/settings/configurable-types?group=shift_request_type">Manage types</Link></>}</span>
                                            <select
                                                name="request_type"
                                                required
                                                defaultValue=""
                                                className="block w-full rounded border bg-background p-2"
                                            >
                                                <option value="">
                                                    Select type
                                                </option>
                                                {requestTypes.map((type) => (
                                                    <option
                                                        key={type.type_name}
                                                        value={type.type_name}
                                                    >
                                                        {typeLabel(
                                                            type.type_name,
                                                            type.behavior_key,
                                                        )}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        <label className="block space-y-1 text-sm">
                                            <span>
                                                Shift (extra shift, or day
                                                worked instead)
                                            </span>
                                            <select
                                                name="shift_id"
                                                defaultValue=""
                                                className="block w-full rounded border bg-background p-2"
                                            >
                                                <option value="">
                                                    No shift
                                                </option>
                                                {shifts.map((shift) => (
                                                    <option
                                                        key={shift.shift_id}
                                                        value={shift.shift_id}
                                                    >
                                                        {shift.shift_code}{' '}
                                                        {shift.shift_name} (
                                                        {shift.start_time.slice(
                                                            0,
                                                            5,
                                                        )}{' '}
                                                        –{' '}
                                                        {shift.end_time.slice(
                                                            0,
                                                            5,
                                                        )}
                                                        )
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        <label className="block space-y-1 text-sm">
                                            <span>
                                                Work instead on (change of rest
                                                day, same week)
                                            </span>
                                            <Input
                                                type="date"
                                                name="other_date"
                                                min={minDate}
                                                max={maxDate}
                                            />
                                        </label>
                                        <label className="block space-y-1 text-sm">
                                            <span>Swap with</span>
                                            <select
                                                name="swap_employee_id"
                                                defaultValue=""
                                                className="block w-full rounded border bg-background p-2"
                                            >
                                                <option value="">
                                                    Select co-worker
                                                </option>
                                                {coworkers.map((coworker) => (
                                                    <option
                                                        key={
                                                            coworker.employee_id
                                                        }
                                                        value={
                                                            coworker.employee_id
                                                        }
                                                    >
                                                        {coworker.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        <label className="block space-y-1 text-sm">
                                            <span>Notes</span>
                                            <textarea
                                                name="notes"
                                                rows={3}
                                                maxLength={1000}
                                                placeholder="Reason or details for the approver"
                                                className="block w-full rounded border bg-background p-2"
                                            />
                                        </label>
                                        <p className="text-xs text-muted-foreground">
                                            To be absent without working another
                                            day, file leave instead.
                                            {isApprover
                                                ? ' A request you file for someone else is approved at once.'
                                                : ''}
                                        </p>
                                        <Button type="submit">
                                            Submit request
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        </section>
                    </>
                )}
            </div>
        </>
    );
}

RequestShift.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
