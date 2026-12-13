import { Head, Link, useForm, usePage } from '@inertiajs/react';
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
        <CardHeader><CardTitle>Set a budget for {year}</CardTitle></CardHeader>
        <CardContent className="space-y-4">
            <form onSubmit={save} className="space-y-3">
                <Field label="Department" error={form.errors.department_id}>
                    <select className={selectClass} value={form.data.department_id} onChange={(event) => form.setData('department_id', event.target.value)} required>
                        <option value="">Choose a department</option>
                        {departments.map((department) => <option key={department.department_id} value={department.department_id}>{department.name}</option>)}
                    </select>
                </Field>
                <Field label="Account" error={form.errors.account_code}>
                    <select className={selectClass} value={form.data.account_code} onChange={(event) => form.setData('account_code', event.target.value)} required>
                        <option value="">Choose an account</option>
                        {accounts.map((account) => <option key={account.account_code} value={account.account_code}>{account.account_code} {account.name}</option>)}
                    </select>
                </Field>
                <Field label="Amount for the year" error={form.errors.amount}>
                    <Input type="number" min="0" step="0.01" value={form.data.amount} onChange={(event) => form.setData('amount', event.target.value)} required />
                </Field>
                <Field label="Notes" error={form.errors.notes}>
                    <Input maxLength={255} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                </Field>
                <Button disabled={form.processing}>Save budget</Button>
            </form>
            <Button type="button" variant="outline" disabled={copy.processing} onClick={() => copy.post(base + '/copy')}>
                Copy {year - 1} budgets into {year}
            </Button>
        </CardContent>
    </Card>;
}

function BudgetTable({ children }: { children: ReactNode }) {
    return <div className="ui-table-scroll overflow-x-auto">
        <table className="ui-table w-full text-sm [&_td]:border-b [&_td]:px-3 [&_td]:py-2 [&_th]:border-b [&_th]:px-3 [&_th]:py-2">
            {children}
        </table>
    </div>;
}

function BudgetRows({ rows, year }: Pick<Props, 'rows' | 'year'>) {
    return <BudgetTable>
        <thead><tr>
            <th>Department</th><th>Account</th>
            <th className="text-right">Budget</th><th className="text-right">Committed</th>
            <th className="text-right">Spent</th><th className="text-right">Left</th><th>Used</th>
        </tr></thead>
        <tbody>
            {rows.map((row) => {
                const left = remaining(row);
                const used = Number(row.budget) > 0 ? Math.round((Number(row.committed) + Number(row.actual)) / Number(row.budget) * 100) : 100;
                const href = base + '?' + new URLSearchParams({ year: String(year), department: row.department_id, account: row.account_code });
                return <tr key={row.department_id + '/' + row.account_code}>
                    <td>{row.department_name ?? 'Unknown'}</td>
                    <td><Link className={linkClass} href={href}>{row.account_code} {row.account_name}</Link></td>
                    <td className="text-right tabular-nums">{money(row.budget)}</td>
                    <td className="text-right tabular-nums">{money(row.committed)}</td>
                    <td className="text-right tabular-nums">{money(row.actual)}</td>
                    <td className="text-right tabular-nums">{money(left)} {left < 0 && <Badge variant="destructive">Over budget</Badge>}</td>
                    <td>{used}%</td>
                </tr>;
            })}
            {rows.length === 0 && <tr><td colSpan={7}>No budgets for {year} yet.</td></tr>}
        </tbody>
    </BudgetTable>;
}

export default function Budgets(props: Props) {
    const { year, years, canManage, allDepartments, rows, totals, detail, overrides } = props;
    const { flash } = usePage<{ flash: { success?: string; info?: string; danger?: string } }>().props;
    const cards: [string, Amount][] = [
        ['Budget ' + year, totals.budget], ['Committed', totals.committed], ['Spent', totals.actual], ['Left', remaining(totals)],
    ];

    return <AppLayout breadcrumbs={[{ title: 'Budgets', href: base }]}>
        <Head title={'Budgets ' + year} />
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="hr-card-title" style={{ margin: 0 }}>Budgets {year}{!allDepartments && <span className="ml-2 text-sm font-normal text-muted-foreground">Your department</span>}</h2>
                <nav aria-label="Budget year" className="flex gap-2">
                    {years.map((option) => <Button key={option} asChild variant={option === year ? 'default' : 'outline'} size="sm">
                        <Link href={base + '?year=' + option} aria-current={option === year ? 'page' : undefined}>{option}</Link>
                    </Button>)}
                </nav>
            </div>
            {(flash?.success || flash?.info || flash?.danger) && <p role={flash.danger ? 'alert' : 'status'} className={flash.danger ? 'text-destructive' : 'text-sm'}>
                {flash.danger || flash.success || flash.info}
            </p>}
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {cards.map(([label, amount]) => <Card key={label} className="gap-2 py-4">
                    <CardHeader><CardTitle className="text-sm text-muted-foreground">{label}</CardTitle></CardHeader>
                    <CardContent className="text-lg font-semibold tabular-nums">{money(amount)}</CardContent>
                </Card>)}
            </div>
            <div className={'grid items-start gap-4 ' + (canManage ? 'xl:grid-cols-[minmax(0,1fr)_320px]' : '')}>
                <div className="min-w-0 space-y-4">
                    <Card><CardHeader><CardTitle>Department and account budgets</CardTitle></CardHeader>
                        <CardContent><BudgetRows rows={rows} year={year} /></CardContent>
                    </Card>
                    {detail && <Card>
                        <CardHeader><CardTitle>Usage for {detail.account}</CardTitle></CardHeader>
                        <CardContent><BudgetTable>
                            <thead><tr><th>Record</th><th>Kind</th><th className="text-right">Amount</th><th>When</th></tr></thead>
                            <tbody>
                                {detail.rows.map((usage) => <tr key={usage.usage_id}>
                                    <td><a className={linkClass} href={usage.source_url}>{usage.source_label}</a></td>
                                    <td>{usage.kind}</td><td className="text-right tabular-nums">{money(usage.amount)}</td><td>{usage.created_at}</td>
                                </tr>)}
                                {detail.rows.length === 0 && <tr><td colSpan={4}>Nothing has used this budget yet.</td></tr>}
                            </tbody>
                        </BudgetTable></CardContent>
                    </Card>}
                    <Card>
                        <CardHeader><CardTitle>Approved over budget</CardTitle></CardHeader>
                        <CardContent><BudgetTable>
                            <thead><tr><th>When</th><th>Department and account</th><th className="text-right">Needed</th><th className="text-right">Left then</th><th>Reason</th></tr></thead>
                            <tbody>
                                {overrides.map((override) => <tr key={override.override_id}>
                                    <td>{override.created_at}<span className="block text-muted-foreground">{override.username}</span></td>
                                    <td>{override.department_name} {override.account_code}
                                        <a className={'block ' + linkClass} href={override.source_url}>{override.source_label}</a>
                                    </td>
                                    <td className="text-right tabular-nums">{money(override.amount)}</td>
                                    <td className="text-right tabular-nums">{money(override.available)}</td>
                                    <td className="whitespace-normal">{override.reason}</td>
                                </tr>)}
                                {overrides.length === 0 && <tr><td colSpan={5}>No over-budget approvals.</td></tr>}
                            </tbody>
                        </BudgetTable></CardContent>
                    </Card>
                </div>
                {canManage && <BudgetForm key={[year, props.selectedDepartment, props.selectedAccount].join('/')} {...props} />}
            </div>
        </div>
    </AppLayout>;
}
