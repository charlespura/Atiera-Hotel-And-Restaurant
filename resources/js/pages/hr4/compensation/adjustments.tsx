import { t as translate } from '@/lib/i18n';
import { EmployeePicker } from '@/components/erp/employee-picker';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import {
    DataTable,
    Field,
    FlashMessage,
    Panel,
    StatusBadge,
} from '@/components/erp';
import type { Option } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Amount = number | string;
type Adjustment = {
    adjustment_id: string;
    name: string;
    position_title: string | null;
    grade: string | null;
    current_salary: Amount;
    proposed_salary: Amount;
    min_salary: Amount | null;
    max_salary: Amount | null;
    reason: string;
    requester: string | null;
    requested_by: string | null;
    effective_date: string;
    status: string;
};
type Props = {
    rows: Adjustment[];
    me: string;
    canPropose: boolean;
    canApprove: boolean;
    employees: Option[];
    today: string;
};

const base = '/hr4/compensation/adjustments';
const peso = new Intl.NumberFormat('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});
const money = (amount: Amount) => '₱' + peso.format(Number(amount));
const date = (value: string) =>
    new Date(value + 'T00:00:00').toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });

/** The change in percent, to one decimal (0 when there was no salary before), and whether it leaves the grade range. */
function change(row: Adjustment) {
    const current = Number(row.current_salary);
    const proposed = Number(row.proposed_salary);
    const pct =
        current > 0
            ? Math.round(((proposed - current) / current) * 1000) / 10
            : 0;
    const outside =
        Number(row.min_salary) > 0 &&
        (proposed < Number(row.min_salary) ||
            proposed > Number(row.max_salary));
    return `${pct >= 0 ? '+' : ''}${pct}%${outside ? ' · outside grade range' : ''}`;
}

function ProposeForm({
    employees,
    today,
}: {
    employees: Option[];
    today: string;
}) {
    const form = useForm({
        action: 'propose',
        employee_id: '',
        proposed_salary: '',
        effective_date: today,
        reason: '',
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }
    return (
        <Panel title={translate("Propose an adjustment")}>
            <form onSubmit={submit} className="space-y-4">
                <Field label={translate("Employee")}>
                    <EmployeePicker required options={employees} value={form.data.employee_id} onChange={(id) => form.setData('employee_id', id)} />
                </Field>
                <Field label={translate("New monthly salary")}>
                    <Input
                        required
                        type="number"
                        step="0.01"
                        min="1"
                        value={form.data.proposed_salary}
                        onChange={(e) =>
                            form.setData('proposed_salary', e.target.value)
                        }
                    />
                </Field>
                <Field label={translate("Effective date")}>
                    <Input
                        type="date"
                        value={form.data.effective_date}
                        onChange={(e) =>
                            form.setData('effective_date', e.target.value)
                        }
                    />
                </Field>
                <Field label={translate("Reason")}>
                    <textarea
                        className="hr-input w-full"
                        rows={2}
                        required
                        maxLength={500}
                        placeholder={translate("Annual merit increase, rating 4/5")}
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                    />
                </Field>
                <Button disabled={form.processing}>{translate("Propose")}</Button>
            </form>
        </Panel>
    );
}

function decide(row: Adjustment, action: 'approve' | 'reject') {
    router.post(
        base,
        { action, adjustment_id: row.adjustment_id },
        { preserveScroll: true },
    );
}

export default function SalaryAdjustments({
    rows,
    me,
    canPropose,
    canApprove,
    employees,
    today,
}: Props) {
    return (
        <>
            <Head title={translate("Salary adjustments")} />
            <div className="space-y-4">
                <header>
                    <PageTitle title={translate("Salary adjustments")} fallback />
                    <p className="text-sm text-muted-foreground">
                        {translate("Merit increases and corrections; approval updates the employee's salary for payroll.")}</p>
                </header>
                <FlashMessage />
                <div
                    className={
                        canPropose
                            ? 'grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]'
                            : ''
                    }
                >
                    <DataTable
                        label={translate("Salary adjustments")}
                        rows={rows}
                        rowKey={(row) => row.adjustment_id}
                        empty={translate("No salary adjustments yet.")}
                        columns={[
                            {
                                label: translate("Employee"),
                                cell: (row) => (
                                    <>
                                        {row.name}
                                        <br />
                                        <small className="text-muted-foreground">
                                            {row.position_title}
                                            {row.grade ? ` · ${row.grade}` : ''}
                                        </small>
                                    </>
                                ),
                            },
                            {
                                label: translate("Current → proposed"),
                                numeric: true,
                                cell: (row) => (
                                    <>
                                        {money(row.current_salary)} →{' '}
                                        <strong>
                                            {money(row.proposed_salary)}
                                        </strong>
                                        <br />
                                        <small className="text-muted-foreground">
                                            {change(row)}
                                        </small>
                                    </>
                                ),
                            },
                            {
                                label: translate("Reason"),
                                cell: (row) => (
                                    <>
                                        {row.reason}
                                        <br />
                                        <small className="text-muted-foreground">
                                            {translate("by")} {row.requester}
                                        </small>
                                    </>
                                ),
                            },
                            {
                                label: translate("Effective"),
                                cell: (row) => date(row.effective_date),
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
                                    row.status === 'Pending' &&
                                    canApprove &&
                                    row.requested_by !== me ? (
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
                                    ) : null,
                            },
                        ]}
                    />
                    {canPropose && (
                        <ProposeForm employees={employees} today={today} />
                    )}
                </div>
            </div>
        </>
    );
}

SalaryAdjustments.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
