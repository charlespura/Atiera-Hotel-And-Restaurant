import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { DataTable, Field, FlashMessage, Panel, Select, StatusBadge, linkClass, RowAction, FormModal } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type LoanType = {
    loan_type_id: string;
    name: string;
    category: string;
    agency: string;
    account_code: string;
    account_name: string;
    is_active: number | string;
    used: number | string;
};
type Account = {
    account_code: string;
    name: string;
    type: string;
    is_active: number | string;
};
type Props = {
    types: LoanType[];
    editing: Partial<LoanType> | null;
    editingUsed: number;
    accounts: Account[];
};

const base = '/hr4/loans/types';

function TypeForm({
    type,
    used,
    accounts,
}: {
    type: Partial<LoanType>;
    used: number;
    accounts: Account[];
}) {
    const locked = used > 0;
    const form = useForm({
        action: 'save',
        loan_type_id: type.loan_type_id ?? '',
        name: type.name ?? '',
        category: type.category ?? 'Company',
        agency: type.agency && type.agency !== 'None' ? type.agency : '',
        account_code: type.account_code ?? '1120',
        is_active: Number(type.is_active ?? 1) ? '1' : '',
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    return (
        <Panel
            title={
                type.loan_type_id
                    ? `Edit loan type: ${type.name}`
                    : 'Add loan type'
            }
            actions={
                <Link className={linkClass} href={base}>
                    {translate("Close")}</Link>
            }
        >
            <form onSubmit={submit} className="space-y-4">
                <Field label={translate("Type name")}>
                    <Input
                        required
                        maxLength={100}
                        readOnly={locked}
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
                <Field label={translate("Workflow")}>
                    <Select
                        disabled={locked}
                        options={['Company', 'Government']}
                        value={form.data.category}
                        onChange={(e) =>
                            form.setData('category', e.target.value)
                        }
                    />
                </Field>
                <Field label="Agency (government loans)">
                    <Input
                        maxLength={100}
                        readOnly={locked}
                        placeholder="SSS, Pag-IBIG, or agency name"
                        value={form.data.agency}
                        onChange={(e) => form.setData('agency', e.target.value)}
                    />
                    <small className="font-normal text-muted-foreground">
                        Use the agency’s exact name. SSS and Pag-IBIG go to
                        their own remittance lists; other agencies go to Other
                        loans.
                    </small>
                </Field>
                <Field label="Payroll account">
                    <Select
                        required
                        disabled={locked}
                        options={accounts.map((account) => ({
                            value: account.account_code,
                            label: `${account.account_code} · ${account.name} (${account.type})${Number(account.is_active) ? '' : ' · inactive'}`,
                        }))}
                        value={form.data.account_code}
                        onChange={(e) =>
                            form.setData('account_code', e.target.value)
                        }
                    />
                    <small className="font-normal text-muted-foreground">
                        Company loans require a non-cash Asset receivable
                        account; government deductions require a Liability
                        account.
                    </small>
                </Field>
                {locked && (
                    <p className="text-sm text-muted-foreground">
                        This type is already used. Its name, workflow and
                        account mapping are locked so payroll and posted records
                        keep their meaning.
                    </p>
                )}
                <label className="flex items-center gap-2 text-sm">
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
                    Active (offered for new loans)
                </label>
                <Button disabled={form.processing}>Save loan type</Button>
            </form>
        </Panel>
    );
}

function remove(type: LoanType) {
    if (
        window.confirm(
            `Remove ${type.name}? A type used by loans is deactivated instead of deleted.`,
        )
    ) {
        router.post(
            base,
            { action: 'delete', loan_type_id: type.loan_type_id },
            { preserveScroll: true },
        );
    }
}

export default function LoanTypes({
    types,
    editing,
    editingUsed,
    accounts,
}: Props) {
    return (
        <>
            <Head title={translate("Loan types")} />
            <div className="space-y-4">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <PageTitle title={translate("Loan types")} fallback />
                        <p className="text-sm text-muted-foreground">
                            Configure the workflow, agency and payroll account
                            for each type
                        </p>
                    </div>
                    <Button asChild>
                        <Link href={`${base}?edit=new`}>Add loan type</Link>
                    </Button>
                </header>
                <FlashMessage />
                <div className="hr-split hr-split-form">
                    <DataTable
                        label={translate("Loan types")}
                        rows={types}
                        rowKey={(type) => type.loan_type_id}
                        empty="No loan types yet."
                        columns={[
                            {
                                label: translate("Type"),
                                cell: (type) => (
                                    <Link
                                        className={linkClass}
                                        href={`${base}?edit=${type.loan_type_id}`}
                                    >
                                        <strong>{type.name}</strong>
                                    </Link>
                                ),
                            },
                            {
                                label: translate("Workflow"),
                                cell: (type) => type.category,
                            },
                            {
                                label: translate("Agency"),
                                cell: (type) =>
                                    type.agency === 'None' ? '—' : type.agency,
                            },
                            {
                                label: 'Payroll account',
                                cell: (type) =>
                                    `${type.account_code} · ${type.account_name}`,
                            },
                            {
                                label: translate("Status"),
                                cell: (type) => (
                                    <StatusBadge
                                        status={
                                            Number(type.is_active)
                                                ? 'Active'
                                                : 'Inactive'
                                        }
                                    />
                                ),
                            },
                            {
                                label: translate("Loans"),
                                numeric: true,
                                cell: (type) => Number(type.used),
                            },
                            {
                                label: translate("Actions"),
                                cell: (type) => (
                                    <RowAction kind="delete"
                                        onClick={() => remove(type)} />
                                ),
                            },
                        ]}
                    />
                    {editing !== null && (
                        <FormModal onClose={() => router.visit(base, { preserveScroll: true })}><TypeForm
                            key={editing.loan_type_id ?? 'new'}
                            type={editing}
                            used={editingUsed}
                            accounts={accounts}
                        /></FormModal>
                    )}
                    {(
                        <Panel title="How loan types work">
                            <ol className="hr-timeline">
                                <li>
                                    Company types are employee requests, HR
                                    approvals and FIN payouts.
                                </li>
                                <li>
                                    Government types are entered by Payroll and
                                    deducted from payslips.
                                </li>
                                <li>
                                    SSS and Pag-IBIG use their agency lists;
                                    other agencies appear in Other loans with
                                    their agency name.
                                </li>
                                <li>
                                    Account mapping controls where payroll
                                    deductions post; used types keep their
                                    mapping.
                                </li>
                                <li>
                                    Deleting a type in use deactivates it and
                                    keeps old loans intact.
                                </li>
                            </ol>
                        </Panel>
                    )}
                </div>
            </div>
        </>
    );
}

LoanTypes.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
