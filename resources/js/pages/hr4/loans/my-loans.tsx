import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import {
    DataTable,
    Field,
    FlashMessage,
    Panel,
    Select,
    Stat,
    Stats,
    StatusBadge,
} from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { date, money } from '@/lib/format';
import type { Amount } from '@/lib/format';

type Loan = {
    loan_id: string;
    loan_no: string;
    loan_type: string;
    reference_no: string | null;
    created_at: string;
    review_note: string | null;
    principal: Amount;
    installment: Amount;
    installments: number | string;
    balance: Amount;
    status: string;
    schedule: [number, number, number][];
};
type Props = {
    loans: Loan[];
    owed: number;
    limits: { max_amount: number; max_installments: number };
    companyLoanTypes: string[];
    hasEmployee: boolean;
    hasOpenCompany: boolean;
};

const base = '/hr4/loans/my-loans';

function RequestForm({
    types,
    limits,
}: {
    types: string[];
    limits: Props['limits'];
}) {
    const form = useForm({
        action: 'request',
        loan_type: types[0] ?? '',
        amount: '',
        installments: '2',
        reason: '',
    });
    const amount = parseFloat(form.data.amount);
    const count = parseInt(form.data.installments, 10);
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, {
            preserveScroll: true,
            onSuccess: () => form.reset('amount', 'reason'),
        });
    }
    return (
        <form onSubmit={submit} className="space-y-4">
            <Field label={translate("Type")} error={form.errors.loan_type}>
                <Select
                    required
                    options={types}
                    value={form.data.loan_type}
                    onChange={(e) => form.setData('loan_type', e.target.value)}
                />
            </Field>
            <Field label={translate("Amount")} error={form.errors.amount}>
                <Input
                    type="number"
                    required
                    min={500}
                    max={limits.max_amount}
                    step="0.01"
                    value={form.data.amount}
                    onChange={(e) => form.setData('amount', e.target.value)}
                />
            </Field>
            <Field label={translate("Pay back over (payrolls)")} error={form.errors.installments}>
                <Input
                    type="number"
                    required
                    min={1}
                    max={limits.max_installments}
                    value={form.data.installments}
                    onChange={(e) =>
                        form.setData('installments', e.target.value)
                    }
                />
                <small className="font-normal text-muted-foreground">
                    {translate("Payroll is twice a month: 2 payrolls = 1 month.")}</small>
            </Field>
            <p className="text-sm text-muted-foreground" aria-live="polite">
                {amount > 0 && count > 0
                    ? translate("About :value1 per payroll.", { value1: money(Math.ceil((amount * 100) / count) / 100) })
                    : ''}
            </p>
            <Field label={translate("What is it for?")} error={form.errors.reason}>
                <textarea
                    className="hr-input min-h-16 bg-transparent font-normal"
                    rows={2}
                    maxLength={500}
                    required
                    placeholder={translate("For example: hospital bill of a family member")}
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
            </Field>
            <p className="text-sm text-muted-foreground">
                {translate("No interest. HR approves, then Finance pays it out. Each payroll deducts the same amount until it is paid; if you leave, what is left comes off your final pay.")}</p>
            <Button disabled={form.processing}>{translate("Send to HR")}</Button>
        </form>
    );
}

function cancel(loan: Loan) {
    if (window.confirm(translate("Cancel this request?"))) {
        router.post(
            base,
            { action: 'cancel', loan_id: loan.loan_id },
            { preserveScroll: true },
        );
    }
}

export default function MyLoans({
    loans,
    owed,
    limits,
    companyLoanTypes,
    hasEmployee,
    hasOpenCompany,
}: Props) {
    const active = loans.filter((loan) => loan.status === 'Active').length;
    return (
        <>
            <Head title={translate("My loans")} />
            <div className="space-y-4">
                <header>
                    <PageTitle title={translate("My loans and cash advances")} fallback />
                    <p className="text-sm text-muted-foreground">
                        {translate("Government loans are added by Payroll from the agency billing")}</p>
                </header>
                <FlashMessage />
                <Stats>
                    <Stat
                        label={translate("Still to pay")}
                        value={money(owed)}
                        detail={translate("Active loans, after released payrolls")}
                    />
                    <Stat
                        label={translate("You can borrow up to")}
                        value={money(limits.max_amount)}
                        detail={translate("No interest · up to :value1 payrolls", { value1: limits.max_installments })}
                    />
                    <Stat
                        label={translate("Loans")}
                        value={`${active} active`}
                        detail={translate(":value1 in total", { value1: loans.length })}
                    />
                </Stats>
                <div className="hr-split hr-split-form">
                    <DataTable
                        label={translate("My loans")}
                        rows={loans}
                        rowKey={(loan) => loan.loan_id}
                        empty={translate("No loans or cash advances.")}
                        columns={[
                            {
                                label: translate("Loan"),
                                cell: (loan) => (
                                    <>
                                        <strong>{loan.loan_type}</strong>
                                        <small className="block text-muted-foreground">
                                            {loan.loan_no}
                                            {loan.reference_no
                                                ? ` · ${loan.reference_no}`
                                                : ''}{' '}
                                            {translate("·")} {date(loan.created_at)}
                                        </small>
                                        {loan.review_note && (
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
                                label: translate("Per payroll"),
                                numeric: true,
                                cell: (loan) => (
                                    <>
                                        {money(loan.installment)}
                                        <small className="block text-muted-foreground">
                                            {Number(loan.installments)}{' '}
                                            {translate("payroll(s)")}</small>
                                    </>
                                ),
                            },
                            {
                                label: translate("Balance"),
                                numeric: true,
                                cell: (loan) =>
                                    ['Rejected', 'Cancelled'].includes(
                                        loan.status,
                                    )
                                        ? '—'
                                        : money(loan.balance),
                            },
                            {
                                label: translate("Status"),
                                cell: (loan) => (
                                    <>
                                        <StatusBadge status={loan.status} />
                                        {loan.status === 'Approved' && (
                                            <small className="block text-muted-foreground">
                                                {translate("Waiting for Finance to pay it out")}</small>
                                        )}
                                    </>
                                ),
                            },
                            {
                                label: translate("Actions"),
                                cell: (loan) =>
                                    loan.status === 'Pending' ? (
                                        <Button
                                            size="sm"
                                            variant="destructive"
                                            onClick={() => cancel(loan)}
                                        >
                                            {translate("Cancel")}</Button>
                                    ) : loan.status === 'Active' ? (
                                        <details>
                                            <summary className="cursor-pointer text-sm underline">
                                                {translate("Schedule")}</summary>
                                            <table className="ui-table mt-2 text-sm">
                                                <thead>
                                                    <tr>
                                                        <th className="pr-3 text-left">
                                                            {translate("Payroll")}</th>
                                                        <th className="pr-3 text-right">
                                                            {translate("Deducted")}</th>
                                                        <th className="text-right">
                                                            {translate("Left after")}</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {loan.schedule.map(
                                                        ([
                                                            n,
                                                            amount,
                                                            after,
                                                        ]) => (
                                                            <tr key={n}>
                                                                <td className="pr-3">
                                                                    {translate("Next")}{' '}
                                                                    {n === 1
                                                                        ? ''
                                                                        : `+${n - 1}`}
                                                                </td>
                                                                <td className="pr-3 text-right tabular-nums">
                                                                    {money(
                                                                        amount,
                                                                    )}
                                                                </td>
                                                                <td className="text-right tabular-nums">
                                                                    {money(
                                                                        after,
                                                                    )}
                                                                </td>
                                                            </tr>
                                                        ),
                                                    )}
                                                </tbody>
                                            </table>
                                        </details>
                                    ) : null,
                            },
                        ]}
                    />
                    <Panel title={translate("Ask for a cash advance or loan")}>
                        {!hasEmployee ? (
                            <p className="text-sm text-muted-foreground">
                                {translate("Your account is not linked to an employee record. Please contact HR.")}</p>
                        ) : hasOpenCompany ? (
                            <p className="text-sm text-muted-foreground">
                                {translate("You already have a company loan that is waiting or not yet paid. You can ask again once it is paid.")}</p>
                        ) : companyLoanTypes.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {translate("There are no active company loan types available. Please contact HR.")}</p>
                        ) : (
                            <RequestForm
                                types={companyLoanTypes}
                                limits={limits}
                            />
                        )}
                    </Panel>
                </div>
            </div>
        </>
    );
}

MyLoans.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
