import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import {
    DataTable,
    Field,
    FlashMessage,
    Panel,
    Select,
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
        <Panel title="Propose an adjustment">
            <form onSubmit={submit} className="space-y-4">
                <Field label="Employee">
                    <Select
                        required
                        blank="Select employee…"
                        options={employees}
                        value={form.data.employee_id}
                        onChange={(e) =>
                            form.setData('employee_id', e.target.value)
                        }
                    />
                </Field>
                <Field label="New monthly salary">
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
                <Field label="Effective date">
                    <Input
                        type="date"
                        value={form.data.effective_date}
                        onChange={(e) =>
                            form.setData('effective_date', e.target.value)
                        }
                    />
                </Field>
                <Field label="Reason">
                    <textarea
                        className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                        rows={2}
                        required
                        maxLength={500}
                        placeholder="Annual merit increase, rating 4/5"
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                    />
                </Field>
                <Button disabled={form.processing}>Propose</Button>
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
            <Head title="Salary adjustments" />
            <main className="space-y-4 p-4 md:p-6">
                <header>
                    <h1 className="text-2xl font-semibold">
                        Salary adjustments
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Merit increases and corrections; approval updates the
                        employee's salary for payroll.
                    </p>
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
                        label="Salary adjustments"
                        rows={rows}
                        rowKey={(row) => row.adjustment_id}
                        empty="No salary adjustments yet."
                        columns={[
                            {
                                label: 'Employee',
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
                                label: 'Current → proposed',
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
                                label: 'Reason',
                                cell: (row) => (
                                    <>
                                        {row.reason}
                                        <br />
                                        <small className="text-muted-foreground">
                                            by {row.requester}
                                        </small>
                                    </>
                                ),
                            },
                            {
                                label: 'Effective',
                                cell: (row) => date(row.effective_date),
                            },
                            {
                                label: 'Status',
                                cell: (row) => (
                                    <StatusBadge status={row.status} />
                                ),
                            },
                            {
                                label: 'Actions',
                                cell: (row) =>
                                    row.status === 'Pending' &&
                                    canApprove &&
                                    row.requested_by !== me ? (
                                        <div className="flex gap-2">
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    decide(row, 'approve')
                                                }
                                            >
                                                Approve
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="destructive"
                                                onClick={() =>
                                                    decide(row, 'reject')
                                                }
                                            >
                                                Reject
                                            </Button>
                                        </div>
                                    ) : null,
                            },
                        ]}
                    />
                    {canPropose && (
                        <ProposeForm employees={employees} today={today} />
                    )}
                </div>
            </main>
        </>
    );
}

SalaryAdjustments.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
