import { t as translate } from '@/lib/i18n';
import { EmployeePicker } from '@/components/erp/employee-picker';
import { FlashMessage, DataTable } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import AppLayout from '@/layouts/app-layout';
import type { ReactNode } from 'react';
import { Head, useForm } from '@inertiajs/react';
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
            <Head title={translate("Absences")} />
            <div className="space-y-6">
                <header>
                    <PageTitle title={translate("Absences")} fallback />
                    <p className="mt-1 text-sm text-muted-foreground">
                        {props.scope === 'department' ? translate("Your department") : props.scope === 'own' ? translate("Your attendance") : translate("All departments")}
                    </p>
                </header>
                <FlashMessage />

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        ['Active employees', props.stats.employees],
                        ['Scheduled today', props.stats.scheduled],
                        ['Clocked in today', props.stats.attendance],
                        ['Hours worked today', (props.stats.minutes / 60).toFixed(2)],
                    ].map(([label, value]) => (
                        <article key={String(label)} className="hr-stat">
                            <p className="text-sm text-muted-foreground">{label}</p>
                            <p className="mt-2 text-2xl font-semibold">{value}</p>
                        </article>
                    ))}
                </section>

                <div className={`grid items-start gap-6 ${props.canManage || props.canDetect ? 'xl:grid-cols-[minmax(0,1fr)_22rem]' : ''}`}>
                    <section className="hr-card space-y-4">
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                            <h2 className="text-lg font-medium">{translate("Absence records")}</h2>
                            <span className="text-sm text-muted-foreground">{props.absences.length}  {translate("record(s)")}</span>
                        </div>
                        <form method="get" action={page} className="flex flex-wrap items-end gap-3">
                            <label className="space-y-1 text-sm">
                                <span className="block">{translate("Employee")}</span>
                                <input className="hr-input" type="search" name="employee_id" placeholder={translate("Name or ID")} defaultValue={filters.employee_id} />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span className="block">{translate("From")}</span>
                                <input className="hr-input" type="date" name="date_from" defaultValue={filters.date_from} />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span className="block">{translate("To")}</span>
                                <input className="hr-input" type="date" name="date_to" defaultValue={filters.date_to} />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span className="block">{translate("Status")}</span>
                                <select className="hr-input" name="status" defaultValue={filters.status}>
                                    <option value="">{translate("All statuses")}</option>
                                    {props.statuses.map((status) => <option key={status}>{status}</option>)}
                                </select>
                            </label>
                            <label className="space-y-1 text-sm">
                                <span className="block">{translate("Type")}</span>
                                <select className="hr-input" name="absence_type" defaultValue={filters.absence_type}>
                                    <option value="">{translate("All types")}</option>
                                    {Object.entries(props.types).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                </select>
                            </label>
                            <label className="space-y-1 text-sm">
                                <span className="block">{translate("Source")}</span>
                                <select className="hr-input" name="auto_detected" defaultValue={filters.auto_detected}>
                                    <option value="">{translate("All")}</option>
                                    <option value="1">{translate("Auto-detected")}</option>
                                    <option value="0">{translate("Manual")}</option>
                                </select>
                            </label>
                            <button className="ui-button ui-button-primary" type="submit">{translate("Apply filter")}</button>
                            <a className="ui-button ui-button-secondary" href={page}>{translate("Clear")}</a>
                        </form>

                        <DataTable label={translate("Records")} rows={props.absences} rowKey={(row) => String(row.absence_id)} empty={translate("No absence records found.")} columns={[
    { label: translate("Date"), cell: (row) => <>{row.absence_date}
                                                {row.related_leave_request_id && <small className="block text-green-700">{translate("Has leave")}</small>}</> },
    { label: translate("Employee"), cell: (row) => <><strong>{row.employee_name || translate("Unknown")}</strong>
                                                <small className="block text-muted-foreground">
                                                    {row.position_title || '—'}  {translate("· ID:")} {row.employee_code || row.employee_id}
                                                </small></> },
    { label: translate("Department"), cell: (row) => row.department_name || '—' },
    { label: translate("Type"), cell: (row) => props.types[row.absence_type] || row.absence_type },
    { label: translate("Status"), cell: (row) => row.status },
    { label: translate("Source"), cell: (row) => row.auto_detected ? 'Auto' : 'Manual' },
    { label: translate("Penalty"), cell: (row) => row.penalty_applied ? 'Yes' : 'No' },
    { label: translate("Deduction"), numeric: true, cell: (row) => <>₱{Number(row.deducted_amount || 0).toFixed(2)}</> },
    ...(props.canManage ? [{ label: translate("Actions"), cell: (row: NonNullable<typeof props.absences>[number]) => <><a className="mr-2 underline" href={url({ ...filters, decide: row.absence_id })}>{translate("Decide")}</a>
                                                    {!row.payroll_period_id && row.employee_id !== props.currentEmployeeId && <a className="underline" href={`/hr3/time-attendance/corrections.php?for=1&employee=${encodeURIComponent(row.employee_id)}&date=${row.absence_date}#correctionForm`}>{translate("Fix")}</a>}</> }] : []),
]} />
                    </section>

                    {(props.canManage || props.canDetect) && (
                        <aside className="hr-card space-y-4">
                            {props.deciding ? (
                                <>
                                    <div className="flex justify-between gap-2">
                                        <h2 className="text-lg font-medium">{translate("Decide the absence")}</h2>
                                        <a className="underline" href={url(filters)}>{translate("Close")}</a>
                                    </div>
                                    <p className="text-sm text-muted-foreground">
                                        {props.deciding.employee_name}, {props.deciding.absence_date}  {translate("·")} {props.deciding.absence_type}  {translate("·")} {props.deciding.status}
                                    </p>
                                    <form onSubmit={(event) => submit(event, 'decide', { absence_id: props.deciding?.absence_id ?? '' })} className="space-y-3">
                                        <label className="block space-y-1 text-sm">
                                            <span>{translate("Decision")}</span>
                                            <select className="hr-input w-full" value={form.data.decision} onChange={(event) => form.setData('decision', event.target.value)}>
                                                <option value="unexcused">{translate("Unexcused: deducted in next payroll")}</option>
                                                <option value="excused">{translate("Excused: no deduction")}</option>
                                                <option value="leave">{translate("Cover with leave: uses leave balance")}</option>
                                            </select>
                                        </label>
                                        <label className="block space-y-1 text-sm">
                                            <span>{translate("Leave type")}</span>
                                            <select className="hr-input w-full" value={form.data.leave_type_id} onChange={(event) => form.setData('leave_type_id', event.target.value)}>
                                                <option value="">{translate("Choose a leave type")}</option>
                                                {Object.entries(props.leaveTypes).map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                                            </select>
                                        </label>
                                        <label className="block space-y-1 text-sm">
                                            <span>{translate("Reason")}</span>
                                            <textarea className="hr-input w-full" maxLength={500} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} />
                                        </label>
                                        {form.errors.reason && <p className="text-sm text-destructive">{form.errors.reason}</p>}
                                        {form.errors.absence_id && <p className="text-sm text-destructive">{form.errors.absence_id}</p>}
                                        {form.errors.decision && <p className="text-sm text-destructive">{form.errors.decision}</p>}
                                        {form.errors.leave_type_id && <p className="text-sm text-destructive">{form.errors.leave_type_id}</p>}
                                        <p className="text-sm text-muted-foreground">{translate("The amount is worked out by payroll. Deducted absences and closed cut-offs are final.")}</p>
                                        <button className="ui-button ui-button-primary" type="submit" disabled={form.processing}>
                                            {translate("Save decision")}</button>
                                    </form>
                                </>
                            ) : props.creating ? (
                                <>
                                    <div className="flex justify-between gap-2">
                                        <h2 className="text-lg font-medium">{translate("Add a manual absence")}</h2>
                                        <a className="underline" href={url(filters)}>{translate("Close")}</a>
                                    </div>
                                    <form onSubmit={(event) => submit(event, 'create')} className="space-y-3">
                                        <label className="block space-y-1 text-sm">
                                            <span>{translate("Employee")}</span>
                                            <EmployeePicker required options={props.employeeOptions} value={form.data.employee_id} onChange={(id) => form.setData('employee_id', id)} />
                                        </label>
                                        {form.errors.employee_id && <p className="text-sm text-destructive">{form.errors.employee_id}</p>}
                                        <label className="block space-y-1 text-sm">
                                            <span>{translate("Absence date")}</span>
                                            <input className="hr-input w-full" type="date" value={form.data.absence_date} onChange={(event) => form.setData('absence_date', event.target.value)} required />
                                        </label>
                                        {form.errors.absence_date && <p className="text-sm text-destructive">{form.errors.absence_date}</p>}
                                        <label className="block space-y-1 text-sm">
                                            <span>{translate("Reason")}</span>
                                            <textarea className="hr-input w-full" rows={3} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} />
                                        </label>
                                        <p className="text-sm text-muted-foreground">{translate("Only a scheduled shift with no clock-in can be recorded.")}</p>
                                        <button className="ui-button ui-button-primary" type="submit" disabled={form.processing}>{translate("Record absence")}</button>
                                    </form>
                                </>
                            ) : (
                                <>
                                    {props.canDetect && (
                                        <>
                                            <h2 className="text-lg font-medium">{translate("Run absence detection")}</h2>
                                            <p className="text-sm text-muted-foreground">{translate("Up to 92 days. A shift must have ended without a clock-in.")}</p>
                                            <form onSubmit={(event) => submit(event, 'detect')} className="space-y-3">
                                                <label className="block space-y-1 text-sm">
                                                    <span>{translate("Start date")}</span>
                                                    <input className="hr-input w-full" type="date" value={form.data.start_date} onChange={(event) => form.setData('start_date', event.target.value)} required />
                                                </label>
                                                {form.errors.start_date && <p className="text-sm text-destructive">{form.errors.start_date}</p>}
                                                <label className="block space-y-1 text-sm">
                                                    <span>{translate("End date")}</span>
                                                    <input className="hr-input w-full" type="date" value={form.data.end_date} onChange={(event) => form.setData('end_date', event.target.value)} required />
                                                </label>
                                                {form.errors.end_date && <p className="text-sm text-destructive">{form.errors.end_date}</p>}
                                                <button className="ui-button ui-button-primary" type="submit" disabled={form.processing}>{translate("Run detection now")}</button>
                                            </form>
                                        </>
                                    )}
                                    {props.canManage && <a className="ui-button ui-button-secondary block text-center" href={url({ ...filters, new: '1' })}>{translate("+ Add manual absence")}</a>}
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
