import { PageTitle } from '@/components/shell/page-title';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';

type PeriodOption = { start: string; label: string; state: string };

type ChecklistItem = {
    label: string;
    count: number;
    blocking: boolean;
    link: string;
    hint: string;
};

type Cutoff = {
    status: string;
    closed_by: string | null;
    closed_at: string | null;
    override_reason: string | null;
    reopened_by: string | null;
    reopened_at: string | null;
    reopen_reason: string | null;
};

type Props = {
    periods: PeriodOption[];
    departments: { department_id: string; name: string }[];
    departmentId: string | null;
    start: string;
    end: string;
    label: string;
    year: string;
    cutoff: Cutoff | null;
    closed: boolean;
    checklist: ChecklistItem[];
    blocking: number;
    ended: boolean;
    closableFrom: string;
    closableFromShort: string;
    payroll: { name: string; status: string } | null;
    payrollFinal: boolean;
    hr: boolean;
    canRefresh: boolean;
};

const page = '/hr3/timesheet/cutoff';
const input = 'mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm';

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
            <p className="mt-1 text-2xl font-semibold">{value}</p>
            <p className="mt-1 text-xs text-muted-foreground">{note}</p>
        </div>
    );
}

export default function Cutoff(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string } }>()
        .props.flash;
    const [override, setOverride] = useState('');
    const [reason, setReason] = useState('');
    const { cutoff, closed, payroll, label } = props;

    const filter = (start: string, department: string | null) =>
        router.get(
            page,
            Object.fromEntries(
                Object.entries({ start, department: department ?? '' }).filter(
                    ([, value]) => value !== '',
                ),
            ),
            { preserveScroll: true },
        );

    const post = (action: string, extra: Record<string, string> = {}) =>
        router.post(
            page,
            {
                action,
                start: props.start,
                department: props.departmentId ?? '',
                ...extra,
            },
            { preserveScroll: true },
        );

    const close = (event: FormEvent) => {
        event.preventDefault();
        if (
            !window.confirm(
                `Close the cut-off ${label}? Its HR3 records become final.`,
            )
        )
            return;
        post('close', { override });
    };

    const reopen = (event: FormEvent) => {
        event.preventDefault();
        if (
            !window.confirm(
                `Reopen the cut-off ${label}? Payroll is told to wait.`,
            )
        )
            return;
        post('reopen', { reason });
    };

    const status = closed
        ? 'Closed'
        : props.payrollFinal
          ? 'Final'
          : props.ended
            ? 'Open'
            : 'In progress';
    const statusNote = closed
        ? `By ${cutoff?.closed_by ?? 'HR'}, ${cutoff?.closed_at ?? ''}`
        : props.payrollFinal
          ? `The payroll for these dates is ${payroll?.status.toLowerCase()}`
          : props.ended
            ? 'Ready to close when the list is clear'
            : `Can be closed from ${props.closableFromShort}`;

    return (
        <>
            <Head title="Close the cut-off" />
            <div className="space-y-6">
                <header>
                    <PageTitle title="Close the cut-off" fallback />
                    <p className="mt-1 text-sm text-muted-foreground">
                        Hand the attendance of a 15-day period to payroll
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

                <section className="flex flex-wrap gap-4 rounded-lg border p-4">
                    <label className="text-sm font-medium">
                        Cut-off
                        <select
                            className={input}
                            value={props.start}
                            onChange={(event) =>
                                filter(event.target.value, props.departmentId)
                            }
                        >
                            {props.periods.map((period) => (
                                <option key={period.start} value={period.start}>
                                    {period.label} · {period.state}
                                </option>
                            ))}
                        </select>
                    </label>
                    {props.departments.length > 0 && (
                        <label className="text-sm font-medium">
                            Department
                            <select
                                className={input}
                                value={props.departmentId ?? ''}
                                onChange={(event) =>
                                    filter(
                                        props.start,
                                        event.target.value || null,
                                    )
                                }
                            >
                                <option value="">Everyone</option>
                                {props.departments.map((department) => (
                                    <option
                                        key={department.department_id}
                                        value={department.department_id}
                                    >
                                        {department.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                </section>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Stat
                        label="Cut-off"
                        value={label}
                        note={`${props.year} · same dates as payroll`}
                    />
                    <Stat label="Status" value={status} note={statusNote} />
                    <Stat
                        label="Open items"
                        value={String(props.blocking)}
                        note={
                            props.departmentId
                                ? 'In this department'
                                : 'Company-wide'
                        }
                    />
                    <Stat
                        label="Payroll"
                        value={payroll?.status ?? 'Not created'}
                        note={payroll?.name ?? 'HR4 creates the period'}
                    />
                </section>

                {closed && cutoff?.override_reason ? (
                    <p className="rounded border p-3 text-sm" role="status">
                        Closed with open items: {cutoff.override_reason}
                    </p>
                ) : (
                    cutoff?.status === 'Reopened' && (
                        <p className="rounded border p-3 text-sm" role="status">
                            Reopened by {cutoff.reopened_by ?? 'HR'} on{' '}
                            {cutoff.reopened_at}: {cutoff.reopen_reason}
                        </p>
                    )
                )}

                <section className="space-y-4 rounded-lg border p-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="font-semibold">Checklist</h2>
                            <p className="text-sm text-muted-foreground">
                                Everything here must be decided before payroll
                                can trust the period
                            </p>
                        </div>
                        {!closed && props.canRefresh && (
                            <button
                                type="button"
                                className="rounded-md border px-3 py-1.5 text-sm"
                                onClick={() => post('refresh')}
                            >
                                Check again
                            </button>
                        )}
                    </div>
                    <div className="ui-table-scroll overflow-x-auto">
                        <table className="ui-table w-full text-left text-sm">
                            <thead className="text-muted-foreground">
                                <tr>
                                    <th className="p-2">Item</th>
                                    <th className="p-2 text-right">Count</th>
                                    <th className="p-2">Stops the cut-off?</th>
                                    <th className="p-2" />
                                </tr>
                            </thead>
                            <tbody>
                                {props.checklist.map((item) => (
                                    <tr key={item.label} className="border-t">
                                        <td className="p-2">
                                            <strong>{item.label}</strong>
                                            {item.hint !== '' && (
                                                <>
                                                    <br />
                                                    <small className="text-muted-foreground">
                                                        {item.hint}
                                                    </small>
                                                </>
                                            )}
                                        </td>
                                        <td className="p-2 text-right">
                                            {item.count}
                                        </td>
                                        <td className="p-2">
                                            {item.blocking
                                                ? item.count
                                                    ? 'Yes'
                                                    : 'Clear'
                                                : 'No, a warning'}
                                        </td>
                                        <td className="p-2">
                                            {item.count > 0 && (
                                                <a
                                                    className="underline"
                                                    href={item.link}
                                                >
                                                    Open
                                                </a>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                {props.hr && (
                    <section className="space-y-3 rounded-lg border p-5">
                        {!closed && props.payrollFinal ? (
                            <p className="text-sm text-muted-foreground">
                                The payroll for {label} is already{' '}
                                {payroll?.status.toLowerCase()}, so its HR3
                                records are final. Nothing to close.
                            </p>
                        ) : !closed ? (
                            <>
                                <h2 className="font-semibold">
                                    Close the cut-off{' '}
                                    <small className="font-normal text-muted-foreground">
                                        Company-wide, by HR
                                    </small>
                                </h2>
                                {!props.ended ? (
                                    <p className="text-sm text-muted-foreground">
                                        The period is still running. It can be
                                        closed from {props.closableFrom}.
                                    </p>
                                ) : (
                                    <>
                                        <p className="text-sm">
                                            Closing makes {label} final in HR3:
                                            attendance, schedules, leave,
                                            absences and requests on these dates
                                            no longer change, and payroll is
                                            told it can compute.{' '}
                                            {props.departmentId && (
                                                <strong>
                                                    The list above is one
                                                    department: closing checks
                                                    everyone.
                                                </strong>
                                            )}
                                        </p>
                                        <form
                                            className="max-w-xl space-y-3"
                                            onSubmit={close}
                                        >
                                            {(props.blocking > 0 ||
                                                props.departmentId) && (
                                                <label className="block text-sm font-medium">
                                                    Reason to close with open
                                                    items
                                                    <textarea
                                                        className={input}
                                                        rows={2}
                                                        maxLength={500}
                                                        value={override}
                                                        placeholder="Only when items cannot wait, for example: payroll must be released today; the 2 overtime requests go to the next period"
                                                        onChange={(event) =>
                                                            setOverride(
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                    <small className="font-normal text-muted-foreground">
                                                        Pending timesheets are
                                                        then not paid in this
                                                        payroll.
                                                    </small>
                                                </label>
                                            )}
                                            <button
                                                type="submit"
                                                className="rounded-md bg-primary px-3 py-2 text-sm text-primary-foreground"
                                            >
                                                Close the cut-off
                                            </button>
                                        </form>
                                    </>
                                )}
                            </>
                        ) : (
                            <>
                                <h2 className="font-semibold">
                                    Reopen the cut-off{' '}
                                    <small className="font-normal text-muted-foreground">
                                        Only until the payroll for these dates
                                        is approved
                                    </small>
                                </h2>
                                <form
                                    className="max-w-xl space-y-3"
                                    onSubmit={reopen}
                                >
                                    <label className="block text-sm font-medium">
                                        Reason
                                        <textarea
                                            className={input}
                                            rows={2}
                                            maxLength={500}
                                            required
                                            value={reason}
                                            placeholder="For example: a sick leave certificate came in late"
                                            onChange={(event) =>
                                                setReason(event.target.value)
                                            }
                                        />
                                    </label>
                                    <button
                                        type="submit"
                                        className="rounded-md border px-3 py-2 text-sm"
                                    >
                                        Reopen
                                    </button>
                                </form>
                            </>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

Cutoff.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
