import { t as translate } from '@/lib/i18n';
import { DataTable, FlashMessage } from '@/components/erp';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Amount = number | string;
type Budget = {
    department_id: string;
    department_name: string | null;
    account_code: string;
    account_name: string | null;
    budget: Amount;
    committed: Amount;
    actual: Amount;
};
type Source = {
    source_label: string;
    source_url: string;
    amount: Amount;
    created_at: string;
};
type Usage = Source & { usage_id: string; kind: 'Committed' | 'Actual' };
type Override = Source & {
    override_id: string;
    department_name: string | null;
    username: string | null;
    account_code: string;
    available: Amount;
    reason: string;
};
type Props = {
    year: number;
    years: number[];
    canManage: boolean;
    allDepartments: boolean;
    rows: Budget[];
    totals: Pick<Budget, 'budget' | 'committed' | 'actual'>;
    detail: { account: string; rows: Usage[] } | null;
    overrides: Override[];
    departments: { department_id: string; name: string }[];
    accounts: { account_code: string; name: string }[];
    selectedDepartment: string;
    selectedAccount: string;
};

const base = '/fin/financials/budgets';
const selectClass = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const linkClass = 'font-medium underline underline-offset-4';
const currency = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
const money = (amount: Amount) => currency.format(Number(amount));
const remaining = (row: Props['totals']) => Math.round((Number(row.budget) - Number(row.committed) - Number(row.actual)) * 100) / 100;

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return <label className="grid gap-1.5 text-sm font-medium">
        <span>{label}</span>{children}<InputError message={error} />
    </label>;
}

function BudgetForm({ year, departments, accounts, selectedDepartment, selectedAccount }: Props) {
    const form = useForm({
        year,
        department_id: selectedDepartment,
        account_code: selectedAccount || (accounts.some((account) => account.account_code === '5000') ? '5000' : ''),
        amount: '',
        notes: '',
    });
    const copy = useForm({ year });

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base, { onSuccess: () => form.reset('amount', 'notes') });
    }

    return <Card>
        <CardHeader><CardTitle>{translate("Set a budget for")} {year}</CardTitle></CardHeader>
        <CardContent className="space-y-4">
            <form onSubmit={save} className="space-y-3">
                <Field label={translate("Department")} error={form.errors.department_id}>
                    <select className={selectClass} value={form.data.department_id} onChange={(event) => form.setData('department_id', event.target.value)} required>
                        <option value="">{translate("Choose a department")}</option>
                        {departments.map((department) => <option key={department.department_id} value={department.department_id}>{department.name}</option>)}
                    </select>
                </Field>
                <Field label={translate("Account")} error={form.errors.account_code}>
                    <select className={selectClass} value={form.data.account_code} onChange={(event) => form.setData('account_code', event.target.value)} required>
                        <option value="">{translate("Choose an account")}</option>
                        {accounts.map((account) => <option key={account.account_code} value={account.account_code}>{account.account_code} {account.name}</option>)}
                    </select>
                </Field>
                <Field label={translate("Amount for the year")} error={form.errors.amount}>
                    <Input type="number" min="0" step="0.01" value={form.data.amount} onChange={(event) => form.setData('amount', event.target.value)} required />
                </Field>
                <Field label={translate("Notes")} error={form.errors.notes}>
                    <Input maxLength={255} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                </Field>
                <Button disabled={form.processing}>{translate("Save budget")}</Button>
            </form>
            <Button type="button" variant="outline" disabled={copy.processing} onClick={() => copy.post(base + '/copy')}>
                {translate("Copy")} {year - 1}  {translate("budgets into")} {year}
            </Button>
        </CardContent>
    </Card>;
}

function BudgetRows({ rows, year }: Pick<Props, 'rows' | 'year'>) {
    return <DataTable<Budget>
        label={translate("Department and account budgets")}
        rows={rows}
        rowKey={(row) => row.department_id + '/' + row.account_code}
        empty={translate("No budgets for :value1 yet.", { value1: year })}
        columns={[
            { label: translate("Department"), cell: (row) => row.department_name ?? 'Unknown' },
            { label: translate("Account"), sort: (row) => row.account_code, cell: (row) => <Link className={linkClass} href={base + '?' + new URLSearchParams({ year: String(year), department: row.department_id, account: row.account_code })}>{row.account_code} {row.account_name}</Link> },
            { label: translate("Budget"), numeric: true, sort: (row) => Number(row.budget), cell: (row) => <span className="tabular-nums">{money(row.budget)}</span> },
            { label: translate("Committed"), numeric: true, sort: (row) => Number(row.committed), cell: (row) => <span className="tabular-nums">{money(row.committed)}</span> },
            { label: translate("Spent"), numeric: true, sort: (row) => Number(row.actual), cell: (row) => <span className="tabular-nums">{money(row.actual)}</span> },
            { label: translate("Left"), numeric: true, sort: (row) => remaining(row), cell: (row) => <span className="tabular-nums">{money(remaining(row))} {remaining(row) < 0 && <Badge variant="destructive">{translate("Over budget")}</Badge>}</span> },
            { label: translate("Used"), sort: (row) => used(row), cell: (row) => used(row) + '%' },
        ]}
    />;
}

function used(row: Budget) {
    return Number(row.budget) > 0 ? Math.round((Number(row.committed) + Number(row.actual)) / Number(row.budget) * 100) : 100;
}

export default function Budgets(props: Props) {
    const { year, years, canManage, allDepartments, rows, totals, detail, overrides } = props;
    const cards: [string, Amount][] = [
        ['Budget ' + year, totals.budget], ['Committed', totals.committed], ['Spent', totals.actual], ['Left', remaining(totals)],
    ];

    return <AppLayout breadcrumbs={[{ title: translate("Budgets"), href: base }]}>
        <Head title={'Budgets ' + year} />
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="hr-card-title" style={{ margin: 0 }}>{translate("Budgets")} {year}{!allDepartments && <span className="ml-2 text-sm font-normal text-muted-foreground">{translate("Your department")}</span>}</h2>
                <nav aria-label={translate("Budget year")} className="flex gap-2">
                    {years.map((option) => <Button key={option} asChild variant={option === year ? 'default' : 'outline'} size="sm">
                        <Link href={base + '?year=' + option} aria-current={option === year ? 'page' : undefined}>{option}</Link>
                    </Button>)}
                </nav>
            </div>
            <FlashMessage />
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {cards.map(([label, amount]) => <Card key={label} className="gap-2 py-4">
                    <CardHeader><CardTitle className="text-sm text-muted-foreground">{label}</CardTitle></CardHeader>
                    <CardContent className="text-lg font-semibold tabular-nums">{money(amount)}</CardContent>
                </Card>)}
            </div>
            <div className={'grid items-start gap-4 ' + (canManage ? 'xl:grid-cols-[minmax(0,1fr)_320px]' : '')}>
                <div className="min-w-0 space-y-4">
                    <Card><CardHeader><CardTitle>{translate("Department and account budgets")}</CardTitle></CardHeader>
                        <CardContent><BudgetRows rows={rows} year={year} /></CardContent>
                    </Card>
                    {detail && <Card>
                        <CardHeader><CardTitle>{translate("Usage for")} {detail.account}</CardTitle></CardHeader>
                        <CardContent><DataTable<Usage>
                            label={translate("Budget usage")}
                            rows={detail.rows}
                            rowKey={(usage) => usage.usage_id}
                            empty={translate("Nothing has used this budget yet.")}
                            columns={[
                                { label: translate("Record"), sort: (usage) => usage.source_label, cell: (usage) => <a className={linkClass} href={usage.source_url}>{usage.source_label}</a> },
                                { label: translate("Kind"), cell: (usage) => usage.kind },
                                { label: translate("Amount"), numeric: true, sort: (usage) => Number(usage.amount), cell: (usage) => <span className="tabular-nums">{money(usage.amount)}</span> },
                                { label: translate("When"), cell: (usage) => usage.created_at },
                            ]}
                        /></CardContent>
                    </Card>}
                    <Card>
                        <CardHeader><CardTitle>{translate("Approved over budget")}</CardTitle></CardHeader>
                        <CardContent><DataTable<Override>
                            label={translate("Approved over budget")}
                            rows={overrides}
                            rowKey={(override) => override.override_id}
                            empty={translate("No over-budget approvals.")}
                            columns={[
                                { label: translate("When"), sort: (override) => override.created_at, cell: (override) => <>{override.created_at}<span className="block text-muted-foreground">{override.username}</span></> },
                                { label: translate("Department and account"), sort: (override) => `${override.department_name} ${override.account_code}`, cell: (override) => <>{override.department_name} {override.account_code}
                                    <a className={'block ' + linkClass} href={override.source_url}>{override.source_label}</a></> },
                                { label: translate("Needed"), numeric: true, sort: (override) => Number(override.amount), cell: (override) => <span className="tabular-nums">{money(override.amount)}</span> },
                                { label: translate("Left then"), numeric: true, sort: (override) => Number(override.available), cell: (override) => <span className="tabular-nums">{money(override.available)}</span> },
                                { label: translate("Reason"), cell: (override) => override.reason },
                            ]}
                        /></CardContent>
                    </Card>
                </div>
                {canManage && <BudgetForm key={[year, props.selectedDepartment, props.selectedAccount].join('/')} {...props} />}
            </div>
        </div>
    </AppLayout>;
}
