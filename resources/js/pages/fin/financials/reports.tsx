import { t as translate } from '@/lib/i18n';
import { DataTable } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { date } from '@/lib/format';

type Money = number | string;
type Account = { account_code: string; name: string };
type StatementRow = Account & { cents: number };
type TrialRow = Account & { type: string; debit: number; credit: number };
type AgingRow = { name: string; current?: number; d30?: number; d60?: number; d90?: number; over?: number; total: number };
type Withholding = { supplier_id: string; name: string; tin: string | null; payments: number; base: Money; withheld: Money };

/** App\Core1\Hotel\SeniorPwdDiscount::report(): one bill with the discount and who got it. */
type SeniorPwdSale = {
    bill_type: string;
    bill_id: string;
    bill_no: string;
    sale_date: string;
    net: Money;
    vat: Money;
    discount: Money;
    people: { kind: string; full_name: string; id_no: string }[];
};

type Summary = {
    tab: 'summary';
    cash: Money;
    receivables: Money;
    payables: Money;
    stock: Money;
    revenue: Money;
    expenses: Money;
    netIncome: Money;
    toApprove: number;
    toRelease: number;
    budgetChecks: number;
    drafts: number;
    vouchers: { payee_type: string; count: number; amount: Money }[];
};
type Report =
    | Summary
    | { tab: 'trial'; rows: TrialRow[]; debit: number; credit: number; matched: boolean }
    | { tab: 'income'; revenue: StatementRow[]; expenses: StatementRow[]; revenueTotal: number; expenseTotal: number; netIncome: number }
    | { tab: 'balance'; assets: StatementRow[]; liabilities: StatementRow[]; equity: StatementRow[]; assetTotal: number; liabilityTotal: number; earnings: number; liabilitiesAndEquity: number; matched: boolean }
    | { tab: 'aging'; receivables: AgingRow[]; payables: AgingRow[] }
    | { tab: 'senior_pwd'; showIds: boolean; rows: SeniorPwdSale[]; net: number; vat: number; discount: number }
    | { tab: 'tax'; inputVat: number; outputVat: number; netVat: number; withholding: Withholding[]; totalWithheld: number };
type Props = {
    tabs: Record<Report['tab'], string>;
    report: Report;
    from: string;
    to: string;
    department: string;
    departments: { department_id: string; name: string }[];
    canOpenPayments: boolean;
};

const base = '/fin/financials/reports';
const currency = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
const money = (amount: Money) => currency.format(Number(amount));
const muted = 'text-sm text-muted-foreground print:text-black';

function PeriodFilter({ report, from, to, department, departments }: Props) {
    const { tab } = report;
    const range = tab === 'income' || tab === 'tax' || tab === 'senior_pwd';

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const query = new URLSearchParams();
        for (const [key, value] of new FormData(event.currentTarget)) {
            if (typeof value === 'string' && value) {
                query.set(key, value);
            }
        }
        router.get(base + '?' + query);
    }

    return <form onSubmit={submit} className="flex flex-wrap items-end gap-3 print:hidden">
        <input type="hidden" name="tab" value={tab} />
        {range && <label className="grid gap-1 text-sm">{translate("From")}<Input type="date" name="from" defaultValue={from} /></label>}
        <label className="grid gap-1 text-sm">{range ? translate("To") : translate("As of")}<Input type="date" name="to" defaultValue={to} /></label>
        {tab === 'income' && <label className="grid gap-1 text-sm">{translate("Department")}<select name="department" defaultValue={department} className="hr-input h-9">
                <option value="">{translate("All departments")}</option>
                {departments.map((item) => <option key={item.department_id} value={item.department_id}>{item.name}</option>)}
            </select>
        </label>}
        <Button type="submit">{translate("Show")}</Button>
        <Button type="button" variant="outline" onClick={() => window.print()}>{translate("Print")}</Button>
    </form>;
}

function StatCards({ items }: { items: { label: string; value: ReactNode; detail?: string }[] }) {
    return <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {items.map(({ label, value, detail }) => <Card key={label} className="gap-2 py-4 print:shadow-none">
            <CardHeader><CardTitle className="text-sm text-muted-foreground print:text-black">{label}</CardTitle></CardHeader>
            <CardContent>
                <p className="text-lg font-semibold tabular-nums">{value}</p>
                {detail && <p className={muted}>{detail}</p>}
            </CardContent>
        </Card>)}
    </div>;
}

function ReportTable({ title, columns, rows, footer, empty }: {
    title?: string;
    columns: { label: string; numeric?: boolean }[];
    rows: { id: string; cells: ReactNode[] }[];
    footer?: ReactNode[];
    empty: string;
}) {
    return <section className="min-w-0 space-y-2">
        {title && <h2 className="text-lg font-semibold">{title}</h2>}
        <div className="ui-table-scroll overflow-x-auto rounded-lg border print:overflow-visible">
            <table aria-label={title} className="ui-table w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                <thead className="border-b bg-muted/40"><tr>
                    {columns.map(({ label, numeric }) => <th key={label} scope="col" className={numeric ? 'text-right' : ''}>{label}</th>)}
                </tr></thead>
                <tbody>
                    {rows.map(({ id, cells }) => <tr key={id} className="border-b last:border-0 print:break-inside-avoid">
                        {cells.map((cell, index) => <td key={columns[index].label} className={columns[index].numeric ? 'text-right tabular-nums' : ''}>{cell}</td>)}
                    </tr>)}
                    {rows.length === 0 && <tr><td colSpan={columns.length}>{empty}</td></tr>}
                </tbody>
                {footer && <tfoot className="border-t"><tr>
                    {footer.map((cell, index) => index === 0
                        ? <th key={columns[index].label} scope="row" className="text-left">{cell}</th>
                        : <td key={columns[index].label} className={columns[index].numeric ? 'text-right font-semibold tabular-nums' : ''}>{cell}</td>)}
                </tr></tfoot>}
            </table>
        </div>
    </section>;
}

function accountLabel(row: Account): string {
    return row.account_code + ' ' + row.name;
}

function StatementTable({ title, rows, total, totalLabel, extra = [] }: {
    title: string;
    rows: StatementRow[];
    total?: number;
    totalLabel?: string;
    extra?: { id: string; cells: ReactNode[] }[];
}) {
    return <ReportTable
        title={title}
        columns={[{ label: translate("Account") }, { label: translate("Amount"), numeric: true }]}
        rows={[...rows.map((row) => ({ id: row.account_code, cells: [accountLabel(row), money(row.cents / 100)] })), ...extra]}
        footer={total === undefined ? undefined : [totalLabel, money(total)]}
        empty={translate("No posted entries.")}
    />;
}

function AgingTable({ title, rows }: { title: string; rows: AgingRow[] }) {
    const buckets = {
        current: 'Not yet due', d30: '1–30 days', d60: '31–60', d90: '61–90', over: 'Over 90', total: 'Total',
    } as const;
    return <ReportTable
        title={title}
        columns={[{ label: translate("Name") }, ...Object.values(buckets).map((label) => ({ label, numeric: true }))]}
        rows={rows.map((row) => ({
            id: row.name,
            cells: [row.name, ...(Object.keys(buckets) as (keyof typeof buckets)[]).map((key) => row[key] === undefined ? '—' : money(row[key]))],
        }))}
        empty={translate("Nothing outstanding.")}
    />;
}

function MatchBadge({ matched }: { matched: boolean }) {
    return <Badge variant={matched ? 'secondary' : 'destructive'}>{matched ? translate("Matched") : translate("Not balanced")}</Badge>;
}

function ReportBody({ report, from, to, department, canOpenPayments }: Props) {
    switch (report.tab) {
        case 'summary':
            return <>
                <StatCards items={[
                    { label: translate("Cash and bank"), value: money(report.cash) },
                    { label: translate("Receivables"), value: money(report.receivables), detail: translate("Unpaid customer invoices") },
                    { label: translate("Payables"), value: money(report.payables), detail: translate("Unpaid supplier bills after withholding") },
                    { label: translate("Stock value"), value: money(report.stock), detail: translate("LOG1 storerooms at average cost") },
                    { label: translate("Revenue this month"), value: money(report.revenue) },
                    { label: translate("Expenses this month"), value: money(report.expenses) },
                    { label: translate("Net income this month"), value: money(report.netIncome) },
                    {
                        label: translate("Waiting in FIN"), value: report.toApprove + report.toRelease + report.budgetChecks + report.drafts,
                        detail: report.toApprove + ' to approve · ' + report.toRelease + ' to release · ' + report.budgetChecks + ' budget checks · ' + report.drafts + ' drafts',
                    },
                ]} />
                <ReportTable title={translate("Approved payments waiting for release")}
                    columns={[{ label: translate("Payee type") }, { label: translate("Vouchers"), numeric: true }, { label: translate("Amount"), numeric: true }]}
                    rows={report.vouchers.map((voucher) => ({ id: voucher.payee_type, cells: [voucher.payee_type, voucher.count, money(voucher.amount)] }))}
                    empty={translate("Nothing waiting.")}
                />
                {canOpenPayments && <a className="hr-link inline-block print:hidden" href="/fin/financials/payables.php">{translate("Go to payments")}</a>}
            </>;
        case 'trial':
            return <>
                <ReportTable title={translate("Trial balance")}
                    columns={[{ label: translate("Account") }, { label: translate("Type") }, { label: translate("Debit"), numeric: true }, { label: translate("Credit"), numeric: true }]}
                    rows={report.rows.map((row) => ({ id: row.account_code, cells: [accountLabel(row), row.type, row.debit ? money(row.debit) : '', row.credit ? money(row.credit) : ''] }))}
                    footer={[<>{translate("Total")} <MatchBadge matched={report.matched} /></>, '', money(report.debit), money(report.credit)]}
                    empty={translate("No posted entries yet.")}
                />
                <p className={muted}>{translate("As of")} {to}</p>
            </>;
        case 'income':
            return <>
                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <StatementTable title={translate("Revenue")} rows={report.revenue} totalLabel="Total revenue" total={report.revenueTotal} />
                    <StatementTable title={translate("Expenses")} rows={report.expenses} totalLabel="Total expenses" total={report.expenseTotal} />
                </div>
                <p className="font-semibold tabular-nums">{report.netIncome >= 0 ? translate("Net income") : translate("Net loss")} <span className="ml-2">{money(report.netIncome)}</span></p>
                <p className={muted}>{from}  {translate("to")} {to}  {translate("·")} {department ? translate("Lines posted with the selected department") : translate("Whole hotel")}</p>
            </>;
        case 'balance':
            return <>
                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <StatementTable title={translate("Assets")} rows={report.assets} totalLabel="Total assets" total={report.assetTotal} />
                    <div className="space-y-4">
                        <StatementTable title={translate("Liabilities")} rows={report.liabilities} totalLabel="Total liabilities" total={report.liabilityTotal} />
                        <StatementTable title={translate("Equity")} rows={report.equity} totalLabel="Total liabilities and equity" total={report.liabilitiesAndEquity}
                            extra={[{ id: 'earnings', cells: ['Earnings to date', money(report.earnings)] }]} />
                    </div>
                </div>
                <p className={muted}>{translate("As of")} {to} <MatchBadge matched={report.matched} /></p>
            </>;
        case 'aging':
            return <>
                <AgingTable title={translate("Receivables (customers)")} rows={report.receivables} />
                <AgingTable title={translate("Payables (suppliers)")} rows={report.payables} />
            </>;
        case 'senior_pwd':
            return <SeniorPwdReport report={report} from={from} to={to} />;
        case 'tax':
            return <>
                <p className={muted}>{from}  {translate("to")} {to}</p>
                <StatCards items={[
                    { label: translate("Output VAT (sales)"), value: money(report.outputVat) },
                    { label: translate("Input VAT (purchases)"), value: money(report.inputVat) },
                    { label: report.netVat >= 0 ? 'VAT payable' : 'Excess input VAT', value: money(Math.abs(report.netVat)), detail: translate("BIR 2550Q") },
                ]} />
                <ReportTable title={translate("Expanded withholding tax per supplier")}
                    columns={[{ label: translate("Supplier") }, { label: 'TIN' }, { label: translate("Payments"), numeric: true }, { label: translate("Income payment"), numeric: true }, { label: translate("Tax withheld"), numeric: true }]}
                    rows={report.withholding.map((row) => ({ id: row.supplier_id, cells: [row.name, row.tin ?? 'Missing', row.payments, money(row.base), money(row.withheld)] }))}
                    footer={['Total withheld', '', '', '', money(report.totalWithheld)]}
                    empty={translate("No tax withheld in this period.")}
                />
                <p className={muted}>{translate("Issue a BIR 2307 to each supplier. The total goes to the 1601-EQ.")}</p>
            </>;
    }
}

/** The book of senior citizen and PWD sales the BIR asks for. The whole ID numbers show only when asked, and that is logged. */
function SeniorPwdReport({ report, from, to }: { report: Extract<Report, { tab: 'senior_pwd' }>; from: string; to: string }) {
    return <>
        <StatCards items={[
            { label: translate("Sales without VAT"), value: money(report.net) },
            { label: translate("VAT not charged"), value: money(report.vat) },
            { label: translate("20% discounts"), value: money(report.discount) },
        ]} />
        <DataTable
            label={translate("Senior citizen and PWD sales")}
            rows={report.rows}
            rowKey={(row) => row.bill_type + row.bill_id + row.sale_date}
            empty={translate("No senior citizen or PWD sales in this period.")}
            columns={[
                { label: translate("Name"), cell: (row) => row.people.map((person) => <div key={person.full_name}>{person.full_name}<div className="hr-muted">{translate(person.kind)} · {person.id_no}</div></div>) },
                { label: translate("Date"), sort: (row) => row.sale_date, cell: (row) => date(row.sale_date) },
                { label: translate("Bill"), cell: (row) => row.bill_no },
                { label: translate("Sale without VAT"), numeric: true, sort: (row) => Number(row.net), cell: (row) => money(row.net) },
                { label: translate("VAT not charged"), numeric: true, sort: (row) => Number(row.vat), cell: (row) => money(row.vat) },
                { label: translate("20% discount"), numeric: true, sort: (row) => Number(row.discount), cell: (row) => money(row.discount) },
            ]}
        />
        {!report.showIds && report.rows.length > 0 && <p className={muted}>
            <Link className="hr-link print:hidden" href={base + '?' + new URLSearchParams({ tab: 'senior_pwd', from, to, ids: '1' })}>{translate("Show the whole ID numbers")}</Link>{' '}
            {translate("The audit trail records who looked at them.")}
        </p>}
    </>;
}

export default function Reports(props: Props) {
    const { report, tabs, from, to, department } = props;
    const title = tabs[report.tab];

    return <AppLayout breadcrumbs={[{ title: translate("Financial reports"), href: base }]}>
        <Head title={title + ' | Financial reports'} />
        <div className="fin-report space-y-4 print:p-0">
            <PageTitle title={translate("Financial reports")} fallback />
            {/* The module tabs are in main's tab row above the page (components/shell). */}
            {report.tab !== 'summary' && report.tab !== 'aging' && <PeriodFilter key={[report.tab, from, to, department].join('/')} {...props} />}
            <ReportBody {...props} />
        </div>
    </AppLayout>;
}
