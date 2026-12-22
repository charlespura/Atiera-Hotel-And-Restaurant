import { t as translate } from '@/lib/i18n';
import { EmployeePicker } from '@/components/erp/employee-picker';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { DataTable, Field, FlashMessage, Panel, Select, StatusBadge, linkClass, RowActionLink, FormModal } from '@/components/erp';
import type { Option } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Amount = number | string;
type Plan = {
    plan_id: string;
    name: string;
    provider: string | null;
    type: string;
    coverage: string | null;
    employee_share: Amount;
    employer_share: Amount;
    is_active: number | string;
    members: number | string;
};
type Enrollment = {
    enrollment_id: string;
    employee: string;
    plan_name: string;
    dependents: number | string;
    requested_at: string;
    status: string;
};
type Props = {
    plans: Plan[];
    types: string[];
    planTypes: string[];
    editing: Partial<Plan> | null;
    enrollments: Enrollment[];
    employees: Option[];
    canManageTypes: boolean;
};

const base = '/hr4/benefits/plans';
const peso = new Intl.NumberFormat('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});
const money = (amount: Amount) => '₱' + peso.format(Number(amount));
const date = (value: string) =>
    new Date(value.replace(' ', 'T')).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });

function PlanForm({
    plan,
    types,
    planTypes,
    canManageTypes,
}: {
    plan: Partial<Plan>;
    types: string[];
    planTypes: string[];
    canManageTypes: boolean;
}) {
    const form = useForm({
        action: 'save_plan',
        plan_id: plan.plan_id ?? '',
        name: plan.name ?? '',
        provider: plan.provider ?? '',
        type: plan.type ?? types[0] ?? '',
        coverage: plan.coverage ?? '',
        employee_share: String(plan.employee_share ?? '0'),
        employer_share: String(plan.employer_share ?? '0'),
        is_active: Number(plan.is_active ?? 1) ? '1' : '',
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    const typeLabel = canManageTypes ? (
        <>
            {translate("Type ·")}{' '}
            <a className={linkClass} href="/hr4/benefits/types">
                {translate("Manage types")}</a>
        </>
    ) : (
        'Type'
    );
    return (
        <Panel
            title={plan.plan_id ? translate("Edit plan: :value1", { value1: plan.name }) : translate("Add plan")}
            actions={
                <Link className={linkClass} href={base}>
                    {translate("Close")}</Link>
            }
        >
            <form onSubmit={submit} className="grid gap-4 md:grid-cols-2">
                <Field label={translate("Name")} className="md:col-span-2">
                    <Input
                        required
                        maxLength={128}
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
                <Field label={translate("Provider")}>
                    <Input
                        maxLength={128}
                        value={form.data.provider}
                        onChange={(e) =>
                            form.setData('provider', e.target.value)
                        }
                    />
                </Field>
                <Field label={typeLabel}>
                    <Select
                        required
                        options={planTypes}
                        value={form.data.type}
                        onChange={(e) => form.setData('type', e.target.value)}
                    />
                    {types.length === 0 && (
                        <small className="text-muted-foreground">
                            {translate("No active types are configured.")}</small>
                    )}
                </Field>
                <Field label={translate("Coverage")} className="md:col-span-2">
                    <textarea
                        className="hr-input w-full"
                        rows={2}
                        value={form.data.coverage}
                        onChange={(e) =>
                            form.setData('coverage', e.target.value)
                        }
                    />
                </Field>
                <Field label={translate("Employee share / month")}>
                    <Input
                        type="number"
                        step="0.01"
                        min="0"
                        value={form.data.employee_share}
                        onChange={(e) =>
                            form.setData('employee_share', e.target.value)
                        }
                    />
                </Field>
                <Field label={translate("Employer share / month")}>
                    <Input
                        type="number"
                        step="0.01"
                        min="0"
                        value={form.data.employer_share}
                        onChange={(e) =>
                            form.setData('employer_share', e.target.value)
                        }
                    />
                </Field>
                <label className="flex items-center gap-2 text-sm md:col-span-2">
                    <input
                        type="checkbox"
                        checked={form.data.is_active === '1'}
                        onChange={(e) =>
                            form.setData(
                                'is_active',
                                e.target.checked ? '1' : '',
                            )
                        }
                    />
                    {translate("Open for enrollment")}</label>
                {form.errors.name && (
                    <p
                        role="alert"
                        className="text-sm text-destructive md:col-span-2"
                    >
                        {form.errors.name}
                    </p>
                )}
                <div className="md:col-span-2">
                    <Button disabled={form.processing}>{translate("Save")}</Button>
                </div>
            </form>
        </Panel>
    );
}

function EnrollForm({
    plans,
    employees,
}: {
    plans: Plan[];
    employees: Option[];
}) {
    const form = useForm({
        action: 'enroll',
        employee_id: '',
        plan_id: '',
        dependents: '0',
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }
    return (
        <Panel title={translate("Enroll an employee")}>
            <form onSubmit={submit} className="space-y-4">
                <Field label={translate("Employee")}>
                    <EmployeePicker required options={employees} value={form.data.employee_id} onChange={(id) => form.setData('employee_id', id)} />
                </Field>
                <Field label={translate("Plan")}>
                    <Select
                        required
                        blank=""
                        options={plans
                            .filter((plan) => Number(plan.is_active))
                            .map((plan) => ({
                                value: plan.plan_id,
                                label: plan.name,
                            }))}
                        value={form.data.plan_id}
                        onChange={(e) =>
                            form.setData('plan_id', e.target.value)
                        }
                    />
                </Field>
                <Field label={translate("Dependents")}>
                    <Input
                        type="number"
                        min="0"
                        max="10"
                        value={form.data.dependents}
                        onChange={(e) =>
                            form.setData('dependents', e.target.value)
                        }
                    />
                </Field>
                <Button disabled={form.processing}>{translate("Enroll (active now)")}</Button>
            </form>
        </Panel>
    );
}

function decide(
    enrollment: Enrollment,
    action: 'approve' | 'reject' | 'cancel',
) {
    router.post(
        base,
        { action, enrollment_id: enrollment.enrollment_id },
        { preserveScroll: true },
    );
}

export default function BenefitPlans({
    plans,
    types,
    planTypes,
    editing,
    enrollments,
    employees,
    canManageTypes,
}: Props) {
    return (
        <>
            <Head title={translate("Benefit plans")} />
            <div className="space-y-4">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <PageTitle title={translate("HMO and benefit plans")} fallback />
                        <p className="text-sm text-muted-foreground">
                            {translate("Employee share is deducted from payroll (half per semi-monthly payslip).")}</p>
                    </div>
                    <Button asChild>
                        <Link href={`${base}?edit=new`}>{translate("Add plan")}</Link>
                    </Button>
                </header>
                <FlashMessage />
                {editing !== null && (
                    <FormModal onClose={() => router.visit(base, { preserveScroll: true })}><PlanForm
                        key={editing.plan_id ?? 'new'}
                        plan={editing}
                        types={types}
                        planTypes={planTypes}
                        canManageTypes={canManageTypes}
                    /></FormModal>
                )}
                <div className="hr-split hr-split-form">
                    <div className="min-w-0 space-y-4">
                        <DataTable
                            label={translate("Plans")}
                            rows={plans}
                            rowKey={(plan) => plan.plan_id}
                            empty={translate("No plans yet.")}
                            columns={[
                                {
                                    label: translate("Plan"),
                                    cell: (plan) => (
                                        <>
                                            <strong>{plan.name}</strong>{' '}
                                            {!Number(plan.is_active) && (
                                                <StatusBadge status="Archived" />
                                            )}
                                            <br />
                                            <small className="text-muted-foreground">
                                                {plan.provider}  {translate("·")}{' '}
                                                {plan.coverage}
                                            </small>
                                        </>
                                    ),
                                },
                                { label: translate("Type"), cell: (plan) => plan.type },
                                {
                                    label: translate("Employee / employer per month"),
                                    numeric: true,
                                    cell: (plan) =>
                                        `${money(plan.employee_share)} / ${money(plan.employer_share)}`,
                                },
                                {
                                    label: translate("Members"),
                                    numeric: true,
                                    cell: (plan) => Number(plan.members),
                                },
                                {
                                    label: translate("Actions"),
                                    cell: (plan) => (
                                        <RowActionLink kind="edit" label={translate("Edit :value1", { value1: plan.name })} href={`${base}?edit=${plan.plan_id}`} />
                                    ),
                                },
                            ]}
                        />
                        <h2 className="text-lg font-semibold">{translate("Enrollments")}</h2>
                        <DataTable
                            label={translate("Enrollments")}
                            rows={enrollments}
                            rowKey={(row) => row.enrollment_id}
                            empty={translate("No enrollments yet.")}
                            columns={[
                                {
                                    label: translate("Employee"),
                                    cell: (row) => row.employee,
                                },
                                { label: translate("Plan"), cell: (row) => row.plan_name },
                                {
                                    label: translate("Dependents"),
                                    numeric: true,
                                    cell: (row) => Number(row.dependents),
                                },
                                {
                                    label: translate("Requested"),
                                    cell: (row) => date(row.requested_at),
                                },
                                {
                                    label: translate("Status"),
                                    cell: (row) => (
                                        <StatusBadge status={row.status} />
                                    ),
                                },
                                {
                                    label: translate("Actions"),
                                    cell: (row) =>
                                        row.status === 'Pending' ? (
                                            <div className="flex gap-2">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        decide(row, 'approve')
                                                    }
                                                >
                                                    {translate("Approve")}</Button>
                                                <Button
                                                    size="sm"
                                                    variant="destructive"
                                                    onClick={() =>
                                                        decide(row, 'reject')
                                                    }
                                                >
                                                    {translate("Reject")}</Button>
                                            </div>
                                        ) : row.status === 'Active' ? (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    decide(row, 'cancel')
                                                }
                                            >
                                                {translate("Cancel")}</Button>
                                        ) : null,
                                },
                            ]}
                        />
                    </div>
                    <EnrollForm plans={plans} employees={employees} />
                </div>
            </div>
        </>
    );
}

BenefitPlans.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
