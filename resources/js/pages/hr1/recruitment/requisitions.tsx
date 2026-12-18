import { t as translate } from '@/lib/i18n';
import { FlashMessage, DataTable, Pills, StatusBadge } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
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

function Field({ label, error, children }: { label: ReactNode; error?: string; children: ReactNode }) {
    return <label className="grid gap-1.5 text-sm font-medium"><span>{label}</span>{children}<InputError message={error} /></label>;
}

function RequestForm({ props }: { props: Props }) {
    const form = useForm({
        department_id: '', position_id: '', slots: '1', salary_min: '', salary_max: '',
        contract_type_id: props.probationaryContractTypeId ?? '', reason: 'New', needed_by: '', justification: '',
    });

    const departmentId = props.createScope === 'all' ? form.data.department_id : props.myDepartmentId;
    const positions = props.positions.filter((p) => departmentId && p.department_id === departmentId);
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base, { preserveScroll: true, onSuccess: () => form.reset('position_id', 'salary_min', 'salary_max', 'needed_by', 'justification') });
    }

    return <Card>
        <CardHeader><CardTitle>{translate("New manpower request")}</CardTitle></CardHeader>
        <CardContent>
            <form className="space-y-3" onSubmit={submit}>
                {props.createScope === 'all' ? <Field label={translate("Department")} error={form.errors.department_id}>
                    <select className={control} required value={form.data.department_id} onChange={(e) => { const department = e.target.value; form.setData((data) => ({ ...data, department_id: department, position_id: '' })); }}>
                        <option value="">{translate("Select department")}</option>
                        {props.departments.map((item) => <option key={item.department_id} value={item.department_id}>{item.name}</option>)}
                    </select>
                </Field> : <Field label={translate("Department")}>
                    <Input value={props.myDepartment ?? 'Your department is not set'} disabled />
                </Field>}
                <Field label={translate("Position")} error={form.errors.position_id}>
                    <select className={control} required disabled={!departmentId} value={form.data.position_id} onChange={(e) => form.setData('position_id', e.target.value)}>
                        <option value="">{!departmentId ? translate("Select department first") : positions.length ? translate("Select position") : translate("No positions available")}</option>
                        {positions.map((item) => <option key={item.position_id} value={item.position_id}>{item.label}</option>)}
                    </select>
                </Field>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label={translate("Slots")} error={form.errors.slots}><Input type="number" min={1} max={50} required value={form.data.slots} onChange={(e) => form.setData('slots', e.target.value)} /></Field>
                    <Field label={translate("Reason")} error={form.errors.reason}>
                        <select className={control} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)}>
                            <option>{translate("New")}</option><option>{translate("Replacement")}</option>
                        </select>
                    </Field>
                </div>
                <Field label={<>{translate("Employment type")}{props.canManageContracts && <>  {translate("·")} <a className="hr-link" href="/shared/employee/contract-type">{translate("Manage types")}</a></>}</>} error={form.errors.contract_type_id}>
                    <select className={control} value={form.data.contract_type_id} onChange={(e) => form.setData('contract_type_id', e.target.value)}>
                        <option value="">{translate("Any")}</option>
                        {props.contracts.map((item) => <option key={item.contract_type_id} value={item.contract_type_id}>{item.name}</option>)}
                    </select>
                </Field>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label={translate("Monthly salary from")} error={form.errors.salary_min}><Input type="number" min={0} step="0.01" value={form.data.salary_min} onChange={(e) => form.setData('salary_min', e.target.value)} /></Field>
                    <Field label={translate("Monthly salary to")} error={form.errors.salary_max}><Input type="number" min={0} step="0.01" value={form.data.salary_max} onChange={(e) => form.setData('salary_max', e.target.value)} /></Field>
                </div>
                <Field label={translate("Needed by")} error={form.errors.needed_by}><Input type="date" value={form.data.needed_by} onChange={(e) => form.setData('needed_by', e.target.value)} /></Field>
                <Field label={translate("Justification")} error={form.errors.justification}><textarea className="hr-input min-h-24 w-full" maxLength={2000} value={form.data.justification} onChange={(e) => form.setData('justification', e.target.value)} placeholder={translate("Why is this headcount needed?")} /></Field>
                <Button disabled={form.processing}>{translate("Send for approval")}</Button>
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
                ? <p className="text-xs text-muted-foreground">{translate("FIN budget:")} {budget.ok ? translate("within salaries budget") : <><strong className="text-destructive">{translate("over")}</strong>  {translate("·")} {money.format(Math.max(0, budget.lines.find((line) => !line.ok)?.available ?? 0))}  {translate("available; needs")} {money.format(budget.need)}  {translate("for about")} {budget.months}  {translate("month(s), including 13th month.")}</>}</p>
                : <p className="text-xs text-muted-foreground">{translate("No salary range, so no budget check.")}</p>)}
            <Input aria-label={translate("Review note")} maxLength={500} placeholder={translate("Note (optional)")} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
            {budget && !budget.ok && props.canOverrideBudget && <Input aria-label={translate("Budget override reason")} maxLength={500} placeholder={translate("Reason to approve over budget")} value={form.data.budget_reason} onChange={(e) => form.setData('budget_reason', e.target.value)} />}
            <div className="flex flex-wrap gap-2">
                <Button type="button" size="sm" disabled={form.processing} onClick={() => decide('approve')}>{translate("Approve")}</Button>
                <Button type="button" size="sm" variant="outline" disabled={form.processing} onClick={() => decide('reject')}>{translate("Reject")}</Button>
            </div>
            <InputError message={form.errors.note ?? form.errors.budget_reason} />
        </div>;
    }
    if (row.status === 'Pending' && own) {
        return <div className="space-y-2"><p className="text-xs text-muted-foreground">{translate("Waiting for approval")}</p>
            <Button type="button" size="sm" variant="outline" onClick={() => router.post(path + '/cancel', {}, { preserveScroll: true })}>{translate("Cancel")}</Button></div>;
    }
    if (row.status === 'Approved' && props.canManagePostings) {
        return <Link className="text-sm font-medium text-primary underline underline-offset-4" href={'/hr1/recruitment/postings?requisition=' + encodeURIComponent(row.requisition_id)}>
            {Number(row.posting_count) ? translate("View posting") : translate("Create job posting")}
        </Link>;
    }
    return <span className="text-muted-foreground">—</span>;
}

export default function Requisitions(props: Props) {
    return <>
        <Head title={translate("Manpower requisitions")} />
        <div className="space-y-5">
            <header><PageTitle title={translate("Manpower requisitions")} fallback /></header>
            <FlashMessage />
            {props.canCreate && <RequestForm props={props} />}
            <Card>
                <CardHeader><CardTitle>{translate("Manpower requests")}</CardTitle><p>{translate("Step 1 of hiring: a department asks for headcount")}</p></CardHeader>
                <CardContent className="space-y-4">
                    <Pills label={translate("Filter requisitions")} current={props.status} items={[
                        { value: '', label: translate("All"), href: base },
                        ...statuses.map((item) => ({ value: item, label: item, count: props.counts[item] ?? 0, href: base + '?status=' + encodeURIComponent(item) })),
                    ]} />
                    <DataTable label={translate("Manpower requests")} rows={props.requisitions} rowKey={(row) => row.requisition_id} empty={translate("No manpower requests here.")} columns={[
                        { label: translate("Position"), cell: (row) => <><strong>{row.position_title ?? translate("Position")}</strong><br /><span className="text-xs text-muted-foreground">{row.reason}  {translate("·")} {row.contract_name ?? translate("Any contract")}{row.needed_by ? ' · needed by ' + dateLabel(row.needed_by) : ''}</span>
                            {row.justification && <p className="mt-1 max-w-xs text-xs">{row.justification}</p>}</>, sort: (row) => row.position_title ?? '' },
                        { label: translate("Department"), cell: (row) => row.department_name ?? '—' },
                        { label: translate("Slots"), numeric: true, cell: (row) => row.slots },
                        { label: translate("Salary range"), cell: (row) => <span className="whitespace-nowrap">{row.salary_min ? money.format(Number(row.salary_min)) + ' – ' + money.format(Number(row.salary_max ?? row.salary_min)) : '—'}</span>, sort: (row) => Number(row.salary_min ?? 0) },
                        { label: translate("Requested by"), cell: (row) => <>{row.requester_name?.trim() || row.requester_username || '—'}<br /><span className="text-xs text-muted-foreground">{dateLabel(row.created_at)}</span></>, sort: (row) => row.created_at },
                        { label: translate("Status"), cell: (row) => <><StatusBadge status={row.status} />
                            {row.review_note && <p className="mt-1 text-xs text-muted-foreground">{row.review_note}</p>}
                            {row.budget_override_reason && <p className="mt-1 text-xs text-muted-foreground">{translate("Over budget:")} {row.budget_override_reason}</p>}</>, sort: (row) => row.status },
                        { label: translate("Actions"), cell: (row) => <RequisitionActions row={row} budget={props.budgetChecks[row.requisition_id]} props={props} /> },
                    ]} />
                </CardContent>
            </Card>
        </div>
    </>;
}

Requisitions.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
