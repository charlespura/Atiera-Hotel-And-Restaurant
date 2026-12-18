import { t as translate } from '@/lib/i18n';
import { EmployeePicker } from '@/components/erp/employee-picker';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import {
    DataTable,
    Field,
    FlashMessage,
    Panel,
    Pills,
    Select,
    Stat,
    Stats,
    StatusBadge,
    linkClass,
    query,
} from '@/components/erp';
import type { Option } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { date, money } from '@/lib/format';
import type { Amount } from '@/lib/format';

type Loan = {
    loan_id: string;
    loan_no: string;
    loan_type: string;
    employee_id: string;
    name: string;
    employee_code: string | null;
    department_name: string | null;
    salary_amount: Amount;
    reference_no: string | null;
    review_note: string | null;
    reason: string | null;
    created_at: string;
    principal: Amount;
    paid: Amount;
    installment: Amount;
    installments: number | string;
    status: string;
};
type Props = {
    queue: Loan[];
    approved: Loan[];
    all: Loan[];
    show: string;
    outstanding: { company: number; government: number };
    me: { employee_id: string | null };
    canApprove: boolean;
    canManage: boolean;
    canManageTypes: boolean;
    governmentLoanTypes: string[];
    employees: Option[];
    today: string;
};

const base = '/hr4/loans/requests';

function Decision({
    loan,
    own,
    url,
}: {
    loan: Loan;
    own: boolean;
    url: string;
}) {
    const [note, setNote] = useState('');
    const send = (action: string) =>
        router.post(
            url,
            { action, loan_id: loan.loan_id, note },
            { preserveScroll: true },
        );
    return (
        <div className="flex flex-wrap items-center gap-2">
            <Input
                className="min-w-40"
                maxLength={500}
                placeholder={translate("Note (needed to reject)")}
                aria-label={`Note for ${loan.name}`}
                value={note}
                onChange={(e) => setNote(e.target.value)}
            />
            <Button
                size="sm"
                disabled={own}
                title={own ? 'Your own loan' : undefined}
                onClick={() => send('approve')}
            >
                {translate("Approve")}</Button>
            <Button
                size="sm"
                variant="destructive"
                onClick={() => send('reject')}
            >
                {translate("Reject")}</Button>
        </div>
    );
}

function Stop({ loan, url }: { loan: Loan; url: string }) {
    const [note, setNote] = useState('');
    function submit(event: FormEvent) {
        event.preventDefault();
        router.post(
            url,
            { action: 'stop', loan_id: loan.loan_id, note },
            { preserveScroll: true },
        );
    }
    return (
        <details>
            <summary className="cursor-pointer text-sm underline">Stop</summary>
            <form
                onSubmit={submit}
                className="mt-2 flex flex-wrap items-center gap-2"
            >
                <Input
                    className="min-w-48"
                    maxLength={500}
                    required
                    placeholder="Why (e.g. paid in full at the cashier)"
                    aria-label="Why deductions stop"
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                />
                <Button size="sm" variant="destructive">
                    Stop deductions
                </Button>
            </form>
        </details>
    );
}

function GovernmentForm({
    manageTypes,
    types,
    employees,
    today,
    url,
}: {
    manageTypes: ReactNode;
    types: string[];
    employees: Option[];
    today: string;
    url: string;
}) {
    const form = useForm({
        action: 'add_government',
        employee_id: '',
        loan_type: types[0] ?? '',
        reference_no: '',
        monthly_amortization: '',
        months: '24',
        start_date: today,
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(url, {
            preserveScroll: true,
            onSuccess: () =>
                form.reset(
                    'employee_id',
                    'reference_no',
                    'monthly_amortization',
                ),
        });
    }
    return (
        <form onSubmit={submit} className="space-y-4">
            <Field label={<>{translate("Loan type")}{manageTypes && <> · {manageTypes}</>}</>} error={form.errors.loan_type}>
                <Select
                    required
                    options={types}
                    value={form.data.loan_type}
                    onChange={(e) => form.setData('loan_type', e.target.value)}
                />
            </Field>
            <Field label={translate("Employee")} error={form.errors.employee_id}>
                <EmployeePicker required options={employees} value={form.data.employee_id} onChange={(id) => form.setData('employee_id', id)} />
            </Field>
            <Field label={translate("Loan number")} error={form.errors.reference_no}>
                <Input
                    required
                    maxLength={40}
                    placeholder="From the agency billing"
                    value={form.data.reference_no}
                    onChange={(e) =>
                        form.setData('reference_no', e.target.value)
                    }
                />
            </Field>
            <Field label="Monthly amortization" error={form.errors.monthly_amortization}>
                <Input
                    type="number"
                    required
                    min={1}
                    step="0.01"
                    value={form.data.monthly_amortization}
                    onChange={(e) =>
                        form.setData('monthly_amortization', e.target.value)
                    }
                />
            </Field>
            <Field label="Months still to pay" error={form.errors.months}>
                <Input
                    type="number"
                    required
                    min={1}
                    max={60}
                    value={form.data.months}
                    onChange={(e) => form.setData('months', e.target.value)}
                />
            </Field>
            <Field label="First payroll ending on or after" error={form.errors.start_date}>
                <Input
                    type="date"
                    required
                    value={form.data.start_date}
                    onChange={(e) => form.setData('start_date', e.target.value)}
                />
            </Field>
            <p className="text-sm text-muted-foreground">
                Half of the monthly amortization is deducted from each
                semi-monthly payroll. SSS and Pag-IBIG types appear on their
                agency remittance reports; other agencies appear in Other loan
                remittances.
            </p>
            <Button disabled={form.processing}>Add to payroll</Button>
        </form>
    );
}

export default function LoanRequests(props: Props) {
    const {
        queue,
        approved,
        all,
        show,
        outstanding,
        me,
        canApprove,
        canManage,
        canManageTypes,
        governmentLoanTypes,
        employees,
        today,
    } = props;
    const url = base + query({ show: show === 'open' ? '' : show });
    const cancel = (loan: Loan) => {
        if (
            window.confirm(
                'Cancel this approved loan? Its FIN payment voucher is voided.',
            )
        ) {
            router.post(
                url,
                { action: 'cancel', loan_id: loan.loan_id },
                { preserveScroll: true },
            );
        }
    };
    const manageTypes = canManageTypes && (
        <Link className={linkClass} href="/hr4/loans/types">
            {translate("Manage types")}</Link>
    );
    return (
        <>
            <Head title={translate("Loans and cash advances")} />
            <div className="space-y-4">
                <PageTitle title={translate("Loans and cash advances")} fallback />
                <FlashMessage />
                <Stats>
                    <Stat label={translate("Waiting for approval")} value={queue.length} />
                    <Stat
                        label="Waiting for Finance"
                        value={approved.length}
                        detail="Approved, not paid out yet"
                    />
                    <Stat
                        label="Owed to the company"
                        value={money(outstanding.company)}
                        detail="Active company loan types"
                    />
                    <Stat
                        label="Government loans"
                        value={money(outstanding.government)}
                        detail="Still to deduct and remit"
                    />
                </Stats>
                <div
                    className={
                        canManage
                            ? 'grid gap-4 lg:grid-cols-[minmax(0,1fr)_24rem]'
                            : 'grid gap-4'
                    }
                >
                    <div className="min-w-0 space-y-4">
                        {canApprove && (
                            <Panel
                                title={`Waiting for your approval · ${queue.length} request(s)`}
                            >
                                <DataTable
                                    label={translate("Waiting for your approval")}
                                    rows={queue}
                                    rowKey={(loan) => loan.loan_id}
                                    empty={translate("Nothing waiting for you.")}
                                    columns={[
                                        {
                                            label: translate("Employee"),
                                            cell: (loan) => (
                                                <>
                                                    <strong>{loan.name}</strong>
                                                    <small className="block text-muted-foreground">
                                                        {loan.department_name ??
                                                            ''}{' '}
                                                        · salary{' '}
                                                        {money(
                                                            loan.salary_amount,
                                                        )}
                                                    </small>
                                                </>
                                            ),
                                        },
                                        {
                                            label: translate("Loan"),
                                            cell: (loan) => (
                                                <>
                                                    {loan.loan_type}
                                                    <small className="block text-muted-foreground">
                                                        {loan.loan_no} ·{' '}
                                                        {date(loan.created_at)}
                                                    </small>
                                                </>
                                            ),
                                        },
                                        {
                                            label: translate("Amount"),
                                            numeric: true,
                                            cell: (loan) =>
                                                money(loan.principal),
                                        },
                                        {
                                            label: 'Repayment',
                                            cell: (loan) =>
                                                `${money(loan.installment)} × ${Number(loan.installments)} payroll(s)`,
                                        },
                                        {
                                            label: translate("Reason"),
                                            cell: (loan) => loan.reason,
                                        },
                                        {
                                            label: translate("Decision"),
                                            cell: (loan) => (
                                                <Decision
                                                    loan={loan}
                                                    own={
                                                        loan.employee_id ===
                                                        me.employee_id
                                                    }
                                                    url={url}
                                                />
                                            ),
                                        },
                                    ]}
                                />
                            </Panel>
                        )}
                        {canApprove && approved.length > 0 && (
                            <Panel title="Approved, waiting for Finance">
                                <p className="text-sm text-muted-foreground">
                                    Released in FIN → Payments; deductions start
                                    after that
                                </p>
                                <DataTable
                                    label="Approved, waiting for Finance"
                                    rows={approved}
                                    rowKey={(loan) => loan.loan_id}
                                    empty=""
                                    columns={[
                                        {
                                            label: translate("Employee"),
                                            cell: (loan) => loan.name,
                                        },
                                        {
                                            label: translate("Loan"),
                                            cell: (loan) =>
                                                `${loan.loan_type} · ${loan.loan_no}`,
                                        },
                                        {
                                            label: translate("Amount"),
                                            numeric: true,
                                            cell: (loan) =>
                                                money(loan.principal),
                                        },
                                        {
                                            label: translate("Actions"),
                                            cell: (loan) => (
                                                <Button
                                                    size="sm"
                                                    variant="destructive"
                                                    onClick={() => cancel(loan)}
                                                >
                                                    {translate("Cancel")}</Button>
                                            ),
                                        },
                                    ]}
                                />
                            </Panel>
                        )}
                        <Panel title={translate("Loans")}>
                            <Pills
                                label="Show loans"
                                current={show}
                                items={[
                                    ['open', 'Active'],
                                    ['closed', 'Closed'],
                                    ['all', 'All'],
                                ].map(([value, label]) => ({
                                    value,
                                    label,
                                    href: base + query({ show: value }),
                                }))}
                            />
                            <DataTable
                                label={translate("Loans")}
                                rows={all}
                                rowKey={(loan) => loan.loan_id}
                                empty={
                                    show === 'open'
                                        ? 'No active loans.'
                                        : 'No loans here.'
                                }
                                columns={[
                                    {
                                        label: translate("Employee"),
                                        cell: (loan) => (
                                            <>
                                                {loan.name}
                                                <small className="block text-muted-foreground">
                                                    {loan.employee_code} ·{' '}
                                                    {loan.department_name ?? ''}
                                                </small>
                                            </>
                                        ),
                                    },
                                    {
                                        label: translate("Loan"),
                                        cell: (loan) => (
                                            <>
                                                {loan.loan_type}
                                                <small className="block text-muted-foreground">
                                                    {loan.loan_no}
                                                    {loan.reference_no
                                                        ? ` · ${loan.reference_no}`
                                                        : ''}
                                                </small>
                                                {loan.review_note &&
                                                    [
                                                        'Stopped',
                                                        'Paid',
                                                        'Rejected',
                                                        'Cancelled',
                                                    ].includes(loan.status) && (
                                                        <small className="block text-muted-foreground">
                                                            {loan.review_note}
                                                        </small>
                                                    )}
                                            </>
                                        ),
                                    },
                                    {
                                        label: translate("Amount"),
                                        numeric: true,
                                        cell: (loan) => money(loan.principal),
                                    },
                                    {
                                        label: translate("Paid"),
                                        numeric: true,
                                        cell: (loan) => money(loan.paid),
                                    },
                                    {
                                        label: translate("Balance"),
                                        numeric: true,
                                        cell: (loan) => (
                                            <strong>
                                                {money(
                                                    Math.max(
                                                        0,
                                                        Number(loan.principal) -
                                                            Number(loan.paid),
                                                    ),
                                                )}
                                            </strong>
                                        ),
                                    },
                                    {
                                        label: translate("Per payroll"),
                                        numeric: true,
                                        cell: (loan) => money(loan.installment),
                                    },
                                    {
                                        label: translate("Status"),
                                        cell: (loan) => (
                                            <StatusBadge status={loan.status} />
                                        ),
                                    },
                                    {
                                        label: translate("Actions"),
                                        cell: (loan) =>
                                            loan.status === 'Active' &&
                                            canManage ? (
                                                <Stop loan={loan} url={url} />
                                            ) : null,
                                    },
                                ]}
                            />
                        </Panel>
                    </div>
                    {canManage && (
                        <Panel title="Add a government loan">
                            {governmentLoanTypes.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No active government loan types are
                                    configured.{' '}
                                    {manageTypes ||
                                        'Ask a company-wide payroll manager to add one.'}
                                </p>
                            ) : (
                                <GovernmentForm
                                    manageTypes={manageTypes}
                                    types={governmentLoanTypes}
                                    employees={employees}
                                    today={today}
                                    url={url}
                                />
                            )}
                        </Panel>
                    )}
                </div>
            </div>
        </>
    );
}

LoanRequests.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
