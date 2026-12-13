import { PageTitle } from '@/components/shell/page-title';
import AppLayout from '@/layouts/app-layout';
import type { ReactNode } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';

type Absence = {
    absence_id: string;
    employee_id: string;
    employee_name: string;
    employee_code: string;
    department_name: string | null;
    position_title: string | null;
    absence_date: string;
    absence_type: string;
    days: number;
    status: string;
    auto_detected: number;
    penalty_applied: number;
    deducted_amount: number;
    payroll_period_id: string | null;
    related_leave_request_id: string | null;
};

type Props = {
    absences: Absence[];
    scope: 'all' | 'department' | 'own';
    currentEmployeeId: string;
    canDetect: boolean;
    canManage: boolean;
    deciding: Absence | null;
    creating: boolean;
    leaveTypes: Record<string, string>;
    employeeOptions: Record<string, string>;
    filters: Record<string, string>;
    statuses: string[];
    types: Record<string, string>;
    stats: { employees: number; scheduled: number; attendance: number; minutes: number };
};

const page = '/hr3/time-attendance/absence-management';

function url(query: Record<string, string>): string {
    const params = new URLSearchParams(Object.entries(query).filter(([, value]) => value !== ''));
    const search = params.toString();
    return `${page}${search ? `?${search}` : ''}`;
}

export default function AbsenceManagement(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string } }>().props.flash;
    const form = useForm({
        action: '',
        absence_id: '',
        decision: 'unexcused',
        leave_type_id: '',
        reason: '',
        employee_id: '',
        absence_date: '',
        start_date: '',
        end_date: '',
    });

    function submit(event: FormEvent<HTMLFormElement>, action: string, extra: Partial<typeof form.data> = {}) {
        event.preventDefault();
        form.transform((data) => ({ ...data, ...extra, action }));
        form.post(window.location.pathname + window.location.search);
    }

    const filters = props.filters;

    return (
        <>
            <Head title="Absences" />
            <div className="space-y-6">
                <header>
                    <PageTitle title="Absences" fallback />
                    <p className="mt-1 text-sm text-muted-foreground">
                        {props.scope === 'department' ? 'Your department' : props.scope === 'own' ? 'Your attendance' : 'All departments'}
                    </p>
                </header>
                {(flash?.success || flash?.danger) && (
                    <p className="rounded border p-3 text-sm" role={flash.danger ? 'alert' : 'status'}>
                        {flash.danger || flash.success}
                    </p>
                )}

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        ['Active employees', props.stats.employees],
                        ['Scheduled today', props.stats.scheduled],
                        ['Clocked in today', props.stats.attendance],
                        ['Hours worked today', (props.stats.minutes / 60).toFixed(2)],
                    ].map(([label, value]) => (
                        <article key={String(label)} className="rounded-lg border p-4">
                            <p className="text-sm text-muted-foreground">{label}</p>
                            <p className="mt-2 text-2xl font-semibold">{value}</p>
                        </article>
                    ))}
                </section>

                <div className={`grid items-start gap-6 ${props.canManage || props.canDetect ? 'xl:grid-cols-[minmax(0,1fr)_22rem]' : ''}`}>
                    <section className="space-y-4 rounded-lg border p-5">
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                            <h2 className="text-lg font-medium">Absence records</h2>
                            <span className="text-sm text-muted-foreground">{props.absences.length} record(s)</span>
                        </div>
                        <form method="get" action={page} className="flex flex-wrap items-end gap-3">
                            <label className="space-y-1 text-sm">
                                <span className="block">Employee</span>
                                <input className="rounded-md border px-3 py-2" type="search" name="employee_id" placeholder="Name or ID" defaultValue={filters.employee_id} />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span className="block">From</span>
                                <input className="rounded-md border px-3 py-2" type="date" name="date_from" defaultValue={filters.date_from} />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span className="block">To</span>
                                <input className="rounded-md border px-3 py-2" type="date" name="date_to" defaultValue={filters.date_to} />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span className="block">Status</span>
                                <select className="rounded-md border px-3 py-2" name="status" defaultValue={filters.status}>
                                    <option value="">All statuses</option>
                                    {props.statuses.map((status) => <option key={status}>{status}</option>)}
                                </select>
                            </label>
                            <label className="space-y-1 text-sm">
                                <span className="block">Type</span>
                                <select className="rounded-md border px-3 py-2" name="absence_type" defaultValue={filters.absence_type}>
                                    <option value="">All types</option>
                                    {Object.entries(props.types).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                </select>
                            </label>
                            <label className="space-y-1 text-sm">
                                <span className="block">Source</span>
                                <select className="rounded-md border px-3 py-2" name="auto_detected" defaultValue={filters.auto_detected}>
                                    <option value="">All</option>
                                    <option value="1">Auto-detected</option>
                                    <option value="0">Manual</option>
                                </select>
                            </label>
                            <button className="rounded-md bg-primary px-4 py-2 text-primary-foreground" type="submit">Apply filter</button>
                            <a className="rounded-md border px-4 py-2" href={page}>Clear</a>
                        </form>

                        <div className="ui-table-scroll overflow-x-auto">
                            <table className="ui-table w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className="p-2">Date</th>
                                        <th className="p-2">Employee</th>
                                        <th className="p-2">Department</th>
                                        <th className="p-2">Type</th>
                                        <th className="p-2">Status</th>
                                        <th className="p-2">Source</th>
                                        <th className="p-2">Penalty</th>
                                        <th className="p-2 text-right">Deduction</th>
                                        {props.canManage && <th className="p-2">Actions</th>}
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.absences.map((row) => (
                                        <tr key={row.absence_id} className="border-b">
                                            <td className="whitespace-nowrap p-2">
                                                {row.absence_date}
                                                {row.related_leave_request_id && <small className="block text-green-700">Has leave</small>}
                                            </td>
                                            <td className="p-2">
                                                <strong>{row.employee_name || 'Unknown'}</strong>
                                                <small className="block text-muted-foreground">
                                                    {row.position_title || '—'} · ID: {row.employee_code || row.employee_id}
                                                </small>
                                            </td>
                                            <td className="p-2">{row.department_name || '—'}</td>
                                            <td className="p-2">{props.types[row.absence_type] || row.absence_type}</td>
                                            <td className="p-2">{row.status}</td>
                                            <td className="p-2">{row.auto_detected ? 'Auto' : 'Manual'}</td>
                                            <td className="p-2">{row.penalty_applied ? 'Yes' : 'No'}</td>
                                            <td className="p-2 text-right">₱{Number(row.deducted_amount || 0).toFixed(2)}</td>
                                            {props.canManage && (
                                                <td className="whitespace-nowrap p-2">
                                                    <a className="mr-2 underline" href={url({ ...filters, decide: row.absence_id })}>Decide</a>
                                                    {!row.payroll_period_id && row.employee_id !== props.currentEmployeeId && <a className="underline" href={`/hr3/time-attendance/corrections.php?for=1&employee=${encodeURIComponent(row.employee_id)}&date=${row.absence_date}#correctionForm`}>Fix</a>}
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                    {props.absences.length === 0 && (
                                        <tr><td className="p-3 text-muted-foreground" colSpan={props.canManage ? 9 : 8}>No absence records found.</td></tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    {(props.canManage || props.canDetect) && (
                        <aside className="space-y-4 rounded-lg border p-5">
                            {props.deciding ? (
                                <>
                                    <div className="flex justify-between gap-2">
                                        <h2 className="text-lg font-medium">Decide the absence</h2>
                                        <a className="underline" href={url(filters)}>Close</a>
                                    </div>
                                    <p className="text-sm text-muted-foreground">
                                        {props.deciding.employee_name}, {props.deciding.absence_date} · {props.deciding.absence_type} · {props.deciding.status}
                                    </p>
                                    <form onSubmit={(event) => submit(event, 'decide', { absence_id: props.deciding?.absence_id ?? '' })} className="space-y-3">
                                        <label className="block space-y-1 text-sm">
                                            <span>Decision</span>
                                            <select className="w-full rounded-md border px-3 py-2" value={form.data.decision} onChange={(event) => form.setData('decision', event.target.value)}>
                                                <option value="unexcused">Unexcused: deducted in next payroll</option>
                                                <option value="excused">Excused: no deduction</option>
                                                <option value="leave">Cover with leave: uses leave balance</option>
                                            </select>
                                        </label>
                                        <label className="block space-y-1 text-sm">
                                            <span>Leave type</span>
                                            <select className="w-full rounded-md border px-3 py-2" value={form.data.leave_type_id} onChange={(event) => form.setData('leave_type_id', event.target.value)}>
                                                <option value="">Choose a leave type</option>
                                                {Object.entries(props.leaveTypes).map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                                            </select>
                                        </label>
                                        <label className="block space-y-1 text-sm">
                                            <span>Reason</span>
                                            <textarea className="w-full rounded-md border px-3 py-2" maxLength={500} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} />
                                        </label>
                                        {form.errors.reason && <p className="text-sm text-destructive">{form.errors.reason}</p>}
                                        {form.errors.absence_id && <p className="text-sm text-destructive">{form.errors.absence_id}</p>}
                                        {form.errors.decision && <p className="text-sm text-destructive">{form.errors.decision}</p>}
                                        {form.errors.leave_type_id && <p className="text-sm text-destructive">{form.errors.leave_type_id}</p>}
                                        <p className="text-sm text-muted-foreground">The amount is worked out by payroll. Deducted absences and closed cut-offs are final.</p>
                                        <button className="rounded-md bg-primary px-4 py-2 text-primary-foreground" type="submit" disabled={form.processing}>
                                            Save decision
                                        </button>
                                    </form>
                                </>
                            ) : props.creating ? (
                                <>
                                    <div className="flex justify-between gap-2">
                                        <h2 className="text-lg font-medium">Add a manual absence</h2>
                                        <a className="underline" href={url(filters)}>Close</a>
                                    </div>
                                    <form onSubmit={(event) => submit(event, 'create')} className="space-y-3">
                                        <label className="block space-y-1 text-sm">
                                            <span>Employee</span>
                                            <select className="w-full rounded-md border px-3 py-2" value={form.data.employee_id} onChange={(event) => form.setData('employee_id', event.target.value)} required>
                                                <option value="">Select employee…</option>
                                                {Object.entries(props.employeeOptions).map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                                            </select>
                                        </label>
                                        {form.errors.employee_id && <p className="text-sm text-destructive">{form.errors.employee_id}</p>}
                                        <label className="block space-y-1 text-sm">
                                            <span>Absence date</span>
                                            <input className="w-full rounded-md border px-3 py-2" type="date" value={form.data.absence_date} onChange={(event) => form.setData('absence_date', event.target.value)} required />
                                        </label>
                                        {form.errors.absence_date && <p className="text-sm text-destructive">{form.errors.absence_date}</p>}
                                        <label className="block space-y-1 text-sm">
                                            <span>Reason</span>
                                            <textarea className="w-full rounded-md border px-3 py-2" rows={3} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} />
                                        </label>
                                        <p className="text-sm text-muted-foreground">Only a scheduled shift with no clock-in can be recorded.</p>
                                        <button className="rounded-md bg-primary px-4 py-2 text-primary-foreground" type="submit" disabled={form.processing}>Record absence</button>
                                    </form>
                                </>
                            ) : (
                                <>
                                    {props.canDetect && (
                                        <>
                                            <h2 className="text-lg font-medium">Run absence detection</h2>
                                            <p className="text-sm text-muted-foreground">Up to 92 days. A shift must have ended without a clock-in.</p>
                                            <form onSubmit={(event) => submit(event, 'detect')} className="space-y-3">
                                                <label className="block space-y-1 text-sm">
                                                    <span>Start date</span>
                                                    <input className="w-full rounded-md border px-3 py-2" type="date" value={form.data.start_date} onChange={(event) => form.setData('start_date', event.target.value)} required />
                                                </label>
                                                {form.errors.start_date && <p className="text-sm text-destructive">{form.errors.start_date}</p>}
                                                <label className="block space-y-1 text-sm">
                                                    <span>End date</span>
                                                    <input className="w-full rounded-md border px-3 py-2" type="date" value={form.data.end_date} onChange={(event) => form.setData('end_date', event.target.value)} required />
                                                </label>
                                                {form.errors.end_date && <p className="text-sm text-destructive">{form.errors.end_date}</p>}
                                                <button className="rounded-md bg-primary px-4 py-2 text-primary-foreground" type="submit" disabled={form.processing}>Run detection now</button>
                                            </form>
                                        </>
                                    )}
                                    {props.canManage && <a className="block rounded-md border px-4 py-2 text-center" href={url({ ...filters, new: '1' })}>+ Add manual absence</a>}
                                </>
                            )}
                        </aside>
                    )}
                </div>
            </div>
        </>
    );
}

AbsenceManagement.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
