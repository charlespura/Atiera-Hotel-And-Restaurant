import { positionsOf } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Requisition = {
    requisition_id: string; department_id: string; department_name: string | null; position_id: string;
    position_title: string | null; contract_name: string | null; slots: number; reason: string;
    salary_min: number | string | null; salary_max: number | string | null; needed_by: string | null;
    justification: string | null; requested_by: string; requester_name: string | null; requester_username: string | null;
    created_at: string; status: 'Pending' | 'Approved' | 'Rejected' | 'Cancelled'; review_note: string | null;
    budget_override_reason: string | null; posting_count: number;
};
type BudgetLine = { account: string; name: string; need: number; available: number; budget: number; ok: boolean };
type BudgetCheck = { ok: boolean; lines: BudgetLine[]; need: number; monthly: number; months: number };
type Choice = { department_id: string; name: string };
type Position = { position_id: string; label: string; department_id: string | null };
type Contract = { contract_type_id: string; name: string };
type Props = {
    status: string; counts: Record<string, number>; requisitions: Requisition[]; budgetChecks: Record<string, BudgetCheck>;
    canCreate: boolean; canApprove: boolean; canOverrideBudget: boolean; canManagePostings: boolean; createScope: string;
    canManageContracts: boolean; myUserId: string; myDepartment: string | null; myDepartmentId: string; departments: Choice[];
    positions: Position[]; contracts: Contract[]; probationaryContractTypeId: string | null;
};

const base = '/hr1/recruitment/requisitions';
const control = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
const date = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', month: 'short', day: 'numeric', year: 'numeric' });
const statuses = ['Pending', 'Approved', 'Rejected', 'Cancelled'];

function dateLabel(value: string | null) {
    if (!value || value.startsWith('0000')) return '—';
    return date.format(new Date(value.slice(0, 10) + 'T00:00:00+08:00'));
}

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return <label className="grid gap-1.5 text-sm font-medium"><span>{label}</span>{children}<InputError message={error} /></label>;
}

function RequestForm({ props }: { props: Props }) {
    const form = useForm({
        department_id: '', position_id: '', slots: '1', salary_min: '', salary_max: '',
        contract_type_id: props.probationaryContractTypeId ?? '', reason: 'New', needed_by: '', justification: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base, { preserveScroll: true, onSuccess: () => form.reset('position_id', 'salary_min', 'salary_max', 'needed_by', 'justification') });
    }

    return <Card>
        <CardHeader><CardTitle>New manpower request</CardTitle></CardHeader>
        <CardContent>
            <form className="space-y-3" onSubmit={submit}>
                {props.createScope === 'all' ? <Field label="Department" error={form.errors.department_id}>
                    <select className={control} required value={form.data.department_id} onChange={(e) => { const department = e.target.value; const fits = positionsOf(props.positions, department, (p) => p.department_id).some((p) => p.position_id === form.data.position_id); form.setData((data) => ({ ...data, department_id: department, position_id: fits ? data.position_id : '' })); }}>
                        <option value="">Select department</option>
                        {props.departments.map((item) => <option key={item.department_id} value={item.department_id}>{item.name}</option>)}
                    </select>
                </Field> : <Field label="Department">
                    <Input value={props.myDepartment ?? 'Your department is not set'} disabled />
                </Field>}
                <Field label="Position" error={form.errors.position_id}>
                    <select className={control} required value={form.data.position_id} onChange={(e) => form.setData('position_id', e.target.value)}>
                        <option value="">Select position</option>
                        {positionsOf(props.positions, props.createScope === 'all' ? form.data.department_id : props.myDepartmentId, (p) => p.department_id).map((item) => <option key={item.position_id} value={item.position_id}>{item.label}</option>)}
                    </select>
                </Field>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="Slots" error={form.errors.slots}><Input type="number" min={1} max={50} required value={form.data.slots} onChange={(e) => form.setData('slots', e.target.value)} /></Field>
                    <Field label="Reason" error={form.errors.reason}>
                        <select className={control} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)}>
                            <option>New</option><option>Replacement</option>
                        </select>
                    </Field>
                </div>
                <Field label="Employment type" error={form.errors.contract_type_id}>
                    <select className={control} value={form.data.contract_type_id} onChange={(e) => form.setData('contract_type_id', e.target.value)}>
                        <option value="">Any</option>
                        {props.contracts.map((item) => <option key={item.contract_type_id} value={item.contract_type_id}>{item.name}</option>)}
                    </select>
                </Field>
                {props.canManageContracts && <a className="text-sm underline underline-offset-4" href="/shared/employee/contract-type.php">Manage employment types</a>}
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="Monthly salary from" error={form.errors.salary_min}><Input type="number" min={0} step="0.01" value={form.data.salary_min} onChange={(e) => form.setData('salary_min', e.target.value)} /></Field>
                    <Field label="Monthly salary to" error={form.errors.salary_max}><Input type="number" min={0} step="0.01" value={form.data.salary_max} onChange={(e) => form.setData('salary_max', e.target.value)} /></Field>
                </div>
                <Field label="Needed by" error={form.errors.needed_by}><Input type="date" value={form.data.needed_by} onChange={(e) => form.setData('needed_by', e.target.value)} /></Field>
                <Field label="Justification" error={form.errors.justification}><textarea className="min-h-24 w-full rounded-md border bg-background px-3 py-2 text-sm" maxLength={2000} value={form.data.justification} onChange={(e) => form.setData('justification', e.target.value)} placeholder="Why is this headcount needed?" /></Field>
                <Button disabled={form.processing}>Send for approval</Button>
            </form>
        </CardContent>
    </Card>;
}

function RequisitionActions({ row, budget, props }: { row: Requisition; budget?: BudgetCheck; props: Props }) {
    const form = useForm({ decision: 'approve', note: '', budget_reason: '' });
    const own = row.requested_by === props.myUserId;
    const path = base + '/' + row.requisition_id;
    if (row.status === 'Pending' && props.canApprove && !own) {
        function decide(decision: 'approve' | 'reject') {
            form.transform((data) => ({ ...data, decision }));
            const overBudget = decision === 'approve' && !!budget && !budget.ok && props.canOverrideBudget;
            form.post(path + (overBudget ? '/review-over-budget' : '/review'), { preserveScroll: true });
        }

        return <div className="min-w-56 space-y-2">
            {budget && (budget.need > 0
                ? <p className="text-xs text-muted-foreground">FIN budget: {budget.ok ? 'within salaries budget' : <><strong className="text-destructive">over</strong> · {money.format(Math.max(0, budget.lines.find((line) => !line.ok)?.available ?? 0))} available; needs {money.format(budget.need)} for about {budget.months} month(s), including 13th month.</>}</p>
                : <p className="text-xs text-muted-foreground">No salary range, so no budget check.</p>)}
            <Input aria-label="Review note" maxLength={500} placeholder="Note (optional)" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
            {budget && !budget.ok && props.canOverrideBudget && <Input aria-label="Budget override reason" maxLength={500} placeholder="Reason to approve over budget" value={form.data.budget_reason} onChange={(e) => form.setData('budget_reason', e.target.value)} />}
            <div className="flex flex-wrap gap-2">
                <Button type="button" size="sm" disabled={form.processing} onClick={() => decide('approve')}>Approve</Button>
                <Button type="button" size="sm" variant="outline" disabled={form.processing} onClick={() => decide('reject')}>Reject</Button>
            </div>
            <InputError message={form.errors.note ?? form.errors.budget_reason} />
        </div>;
    }
    if (row.status === 'Pending' && own) {
        return <div className="space-y-2"><p className="text-xs text-muted-foreground">Waiting for approval</p>
            <Button type="button" size="sm" variant="outline" onClick={() => router.post(path + '/cancel', {}, { preserveScroll: true })}>Cancel</Button></div>;
    }
    if (row.status === 'Approved' && props.canManagePostings) {
        return <Link className="text-sm font-medium text-primary underline underline-offset-4" href={'/hr1/recruitment/postings?requisition=' + encodeURIComponent(row.requisition_id)}>
            {Number(row.posting_count) ? 'View posting' : 'Create job posting'}
        </Link>;
    }
    return <span className="text-muted-foreground">—</span>;
}

export default function Requisitions(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string; warning?: string; info?: string } }>().props.flash;
    const message = flash?.danger ?? flash?.success ?? flash?.warning ?? flash?.info;
    return <>
        <Head title="Manpower requisitions" />
        <div className="space-y-5">
            <header><p className="text-sm text-muted-foreground">HR1 · Talent Acquisition</p><PageTitle title="Manpower requisitions" fallback />
                <p className="mt-1 text-sm text-muted-foreground">Step 1 of hiring: a department requests headcount for approval.</p></header>
            {message && <p role={flash?.danger ? 'alert' : 'status'} className="rounded-md border bg-muted p-3 text-sm">{message}</p>}
            <nav className="flex flex-wrap gap-2 border-b pb-3" aria-label="Filter requisitions">
                <Link href={base} className={'rounded-md px-3 py-2 text-sm ' + (!props.status ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted')}>All</Link>
                {statuses.map((item) => <Link key={item} href={base + '?status=' + encodeURIComponent(item)} className={'rounded-md px-3 py-2 text-sm ' + (props.status === item ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted')}>
                    {item} · {props.counts[item] ?? 0}
                </Link>)}
            </nav>
            <div className={props.canCreate ? 'grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(20rem,1fr)]' : ''}>
                <Card>
                    <CardHeader><CardTitle>Manpower requests</CardTitle></CardHeader>
                    <CardContent className="overflow-x-auto p-0">
                        <table className="ui-table w-full min-w-[850px] text-left text-sm">
                            <thead className="border-b bg-muted/50 text-muted-foreground"><tr>
                                <th className="p-3">Position</th><th className="p-3">Department</th><th className="p-3">Slots</th>
                                <th className="p-3">Salary range</th><th className="p-3">Requested by</th><th className="p-3">Status</th><th className="p-3">Actions</th>
                            </tr></thead>
                            <tbody>
                                {props.requisitions.map((row) => <tr key={row.requisition_id} className="border-b align-top last:border-0">
                                    <td className="p-3"><strong>{row.position_title ?? 'Position'}</strong><br /><span className="text-xs text-muted-foreground">{row.reason} · {row.contract_name ?? 'Any contract'}{row.needed_by ? ' · needed by ' + dateLabel(row.needed_by) : ''}</span>
                                        {row.justification && <p className="mt-1 max-w-xs text-xs">{row.justification}</p>}</td>
                                    <td className="p-3">{row.department_name ?? '—'}</td><td className="p-3 tabular-nums">{row.slots}</td>
                                    <td className="p-3 whitespace-nowrap">{row.salary_min ? money.format(Number(row.salary_min)) + ' – ' + money.format(Number(row.salary_max ?? row.salary_min)) : '—'}</td>
                                    <td className="p-3">{row.requester_name?.trim() || row.requester_username || '—'}<br /><span className="text-xs text-muted-foreground">{dateLabel(row.created_at)}</span></td>
                                    <td className="p-3"><Badge variant={row.status === 'Rejected' || row.status === 'Cancelled' ? 'destructive' : 'secondary'}>{row.status}</Badge>
                                        {row.review_note && <p className="mt-1 text-xs text-muted-foreground">{row.review_note}</p>}
                                        {row.budget_override_reason && <p className="mt-1 text-xs text-muted-foreground">Over budget: {row.budget_override_reason}</p>}</td>
                                    <td className="p-3"><RequisitionActions row={row} budget={props.budgetChecks[row.requisition_id]} props={props} /></td>
                                </tr>)}
                                {props.requisitions.length === 0 && <tr><td colSpan={7} className="p-8 text-center text-muted-foreground">No manpower requests here.</td></tr>}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
                {props.canCreate && <RequestForm props={props} />}
            </div>
        </div>
    </>;
}

Requisitions.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
