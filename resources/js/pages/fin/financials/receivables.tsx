import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { DataTable, Details, Field, FlashMessage, Page, Panel, Select, StatusBadge, Tabs, linkClass, query } from '@/components/erp';
import type { Option } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { date, money } from '@/lib/format';
import type { Amount } from '@/lib/format';

type Invoice = {
    invoice_id: string;
    invoice_no: string;
    customer_id?: string;
    customer: string;
    customer_tin?: string | null;
    invoice_date: string;
    due_date: string;
    description: string;
    net_amount?: Amount;
    vat_amount?: Amount;
    total: Amount;
    paid_amount: Amount;
    status: string;
    source?: string;
};
type Customer = {
    customer_id: string;
    code: string;
    name: string;
    type: string;
    contact_person: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    tin: string | null;
    credit_limit: Amount;
    terms_days: number | string;
    is_active: number | string;
    balance: Amount;
};
type Collection = {
    collection_id: string;
    receipt_no: string;
    received_date: string;
    amount: Amount;
    method: string;
    reference_no: string | null;
    invoice_id?: string | null;
    invoice_no?: string | null;
    customer?: string;
    username?: string | null;
};
type View = {
    invoice: Invoice;
    lines: { line_id: string; description: string; account_code: string; account_name: string | null; department_name: string | null; amount: Amount }[];
    collections: Collection[];
};
type InvoicesData = { status: string; invoices: Invoice[]; revenueAccounts: Option[]; departments: Option[] };
type CustomersData = {
    customer: Customer | null;
    customerInvoices: Invoice[];
    customers: Customer[];
    editing: Customer | null;
    customerTypes: string[];
    canManageTypes: boolean;
};
type Props = {
    tabs: Record<string, string>;
    tab: 'invoices' | 'collections' | 'customers';
    today: string;
    view: View | null;
    data: Partial<InvoicesData & CustomersData & { collections: Collection[] }>;
    customers: Option[];
    cashAccounts: Option[];
    methods: string[];
};

const base = '/fin/financials/receivables';
const balanceOf = (i: Invoice) => Number(i.total) - Number(i.paid_amount);
const overdue = (i: Invoice, today: string) => balanceOf(i) > 0 && i.status !== 'Void' && i.due_date < today;

function CollectForm({ invoice, today, cashAccounts, methods }: { invoice: Invoice; today: string; cashAccounts: Option[]; methods: string[] }) {
    const balance = balanceOf(invoice).toFixed(2);
    const form = useForm({ invoice_id: invoice.invoice_id, customer_id: invoice.customer_id ?? '', amount: balance, method: 'Bank transfer', received_date: today, reference_no: '', deposit_account: '1010', notes: '' });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/collections', { preserveScroll: true });
    }

    return <form onSubmit={submit} className="space-y-3">
        <Field label="Amount"><Input type="number" min="0.01" step="0.01" max={balance} required value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} /></Field>
        <div className="grid grid-cols-2 gap-3">
            <Field label="Method"><Select options={methods} value={form.data.method} onChange={(e) => form.setData('method', e.target.value)} /></Field>
            <Field label="Date received"><Input type="date" max={today} value={form.data.received_date} onChange={(e) => form.setData('received_date', e.target.value)} /></Field>
        </div>
        <Field label="Reference (check / transfer no.)"><Input maxLength={64} value={form.data.reference_no} onChange={(e) => form.setData('reference_no', e.target.value)} /></Field>
        <Field label="Deposited to"><Select options={cashAccounts} value={form.data.deposit_account} onChange={(e) => form.setData('deposit_account', e.target.value)} /></Field>
        <Button disabled={form.processing}>Issue official receipt</Button>
    </form>;
}

function VoidForm({ invoice }: { invoice: Invoice }) {
    const form = useForm({ reason: '' });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (window.confirm('Void ' + invoice.invoice_no + '?')) {
            form.post(base + '/invoices/' + invoice.invoice_id + '/void', { preserveScroll: true });
        }
    }

    return <form onSubmit={submit} className="space-y-3">
        <Field label="Void reason"><Input maxLength={200} required value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></Field>
        <Button variant="destructive" disabled={form.processing}>Void invoice</Button>
    </form>;
}

function InvoicePage({ view, today, cashAccounts, methods }: { view: View; today: string; cashAccounts: Option[]; methods: string[] }) {
    const i = view.invoice;
    const balance = balanceOf(i);
    const open = i.status === 'Unpaid' || i.status === 'Partially paid';
    const sum = (label: string, value: Amount) => <tr className="border-t"><th colSpan={3} className="p-2 text-left">{label}</th><td className="p-2 text-right tabular-nums">{money(value)}</td></tr>;

    return <>
        <p><Link className={linkClass} href={base}>← Invoices</Link></p>
        <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_400px]">
            <Panel title={<>{i.invoice_no} <StatusBadge status={i.status} /> {overdue(i, today) && <StatusBadge status="Overdue" />}</>}>
                <p className="text-sm text-muted-foreground">{i.customer} · due {date(i.due_date)}</p>
                <p>{i.description} · {date(i.invoice_date)}{i.customer_tin ? ' · TIN ' + i.customer_tin : ''}</p>
                <DataTable label="Invoice lines" rows={view.lines} rowKey={(l) => l.line_id} empty="No lines." columns={[
                    { label: 'Description', cell: (l) => l.description },
                    { label: 'Revenue account', cell: (l) => l.account_code + ' ' + (l.account_name ?? '') },
                    { label: 'Department', cell: (l) => l.department_name ?? '' },
                    { label: 'Amount', numeric: true, cell: (l) => money(l.amount) },
                ]} footer={<>
                    {sum('Before VAT', i.net_amount)}
                    {sum('VAT', i.vat_amount)}
                    {sum('Total', i.total)}
                    {sum('Paid', i.paid_amount)}
                    {sum('Balance', balance)}
                </>} />
                <h3 className="font-semibold">Payments</h3>
                <div className="space-y-2">
                    {view.collections.map((c) => <div key={c.collection_id} className="rounded-md border p-3 text-sm">
                        <strong>{c.receipt_no} · {money(c.amount)}</strong>
                        <div className="text-muted-foreground">{date(c.received_date)} · {c.method}{c.reference_no ? ' · ' + c.reference_no : ''}</div>
                    </div>)}
                    {view.collections.length === 0 && <p className="text-sm text-muted-foreground">No payments yet.</p>}
                </div>
            </Panel>
            <div className="space-y-4">
                {open && <Panel title="Record payment"><CollectForm key={i.invoice_id + i.paid_amount} invoice={i} today={today} cashAccounts={cashAccounts} methods={methods} /></Panel>}
                {i.source !== 'Manual' && <p className="text-sm text-muted-foreground">From {i.source}: {i.source === 'Core 1 folio' ? 'a guest folio moved to this account' : 'a banquet billed in CORE2'}.</p>}
                {i.status === 'Unpaid' && Number(i.paid_amount) === 0 && i.source === 'Manual' && <Panel title="Void"><VoidForm invoice={i} /></Panel>}
            </div>
        </div>
    </>;
}

type Line = { description: string; account: string; amount: string; department_id: string };

function InvoiceForm({ data, customers, today }: { data: InvoicesData; customers: Option[]; today: string }) {
    const blank: Line = { description: '', account: '4000', amount: '', department_id: '' };
    const form = useForm({ customer_id: '', invoice_date: today, due_date: '', description: '', vat: '1', lines: [0, 1, 2].map(() => ({ ...blank })) });
    const setLine = (index: number, key: keyof Line, value: string) => form.setData('lines', form.data.lines.map((line, i) => i === index ? { ...line, [key]: value } : line));
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/invoices', { preserveScroll: true });
    }

    return <form onSubmit={submit} className="space-y-3">
        <Field label="Customer"><Select required blank="Select customer…" options={customers} value={form.data.customer_id} onChange={(e) => form.setData('customer_id', e.target.value)} /></Field>
        <div className="grid grid-cols-2 gap-3">
            <Field label="Invoice date"><Input type="date" required value={form.data.invoice_date} onChange={(e) => form.setData('invoice_date', e.target.value)} /></Field>
            <Field label="Due (blank: terms)"><Input type="date" value={form.data.due_date} onChange={(e) => form.setData('due_date', e.target.value)} /></Field>
        </div>
        <Field label="Description"><Input required maxLength={255} placeholder="For example: Corporate stay, Nov 20–22" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></Field>
        {form.data.lines.map((line, i) => <fieldset key={i} className="grid gap-2 rounded-md border p-3">
            <legend className="px-1 text-sm text-muted-foreground">Line {i + 1}</legend>
            <Input maxLength={255} placeholder="What was sold" aria-label={'Line ' + (i + 1) + ' description'} value={line.description} onChange={(e) => setLine(i, 'description', e.target.value)} />
            <div className="grid grid-cols-2 gap-2">
                <Select aria-label={'Line ' + (i + 1) + ' revenue account'} options={data.revenueAccounts} value={line.account} onChange={(e) => setLine(i, 'account', e.target.value)} />
                <Input type="number" min="0" step="0.01" placeholder="Before VAT" aria-label={'Line ' + (i + 1) + ' amount'} value={line.amount} onChange={(e) => setLine(i, 'amount', e.target.value)} />
            </div>
            <Select aria-label={'Line ' + (i + 1) + ' department'} blank="Select department…" options={data.departments} value={line.department_id} onChange={(e) => setLine(i, 'department_id', e.target.value)} />
        </fieldset>)}
        <Field label="VAT"><Select options={[{ value: '1', label: 'Add 12% VAT' }, { value: '0', label: 'VAT-exempt / zero-rated' }]} value={form.data.vat} onChange={(e) => form.setData('vat', e.target.value)} /></Field>
        <Button disabled={form.processing}>Record invoice</Button>
    </form>;
}

function Invoices({ data, customers, today }: { data: InvoicesData; customers: Option[]; today: string }) {
    const filters: [string, string][] = [['', 'Open and recent'], ['Unpaid', 'Unpaid'], ['Partially paid', 'Partially paid'], ['Paid', 'Paid'], ['Void', 'Void']];

    return <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_400px]">
        <Panel title="Receivables">
            <nav aria-label="Invoice status" className="flex flex-wrap gap-2">
                {filters.map(([value, label]) => <Link key={label} href={base + query({ tab: 'invoices', status: value })}
                    className={cn('rounded-full border px-3 py-1 text-sm', data.status === value ? 'bg-primary text-primary-foreground' : 'hover:bg-muted')}>{label}</Link>)}
            </nav>
            <DataTable label="Invoices" rows={data.invoices} rowKey={(i) => i.invoice_id} empty="No invoices here." columns={[
                { label: 'Invoice', cell: (i) => <><Link className={linkClass} href={base + query({ id: i.invoice_id })}><strong>{i.invoice_no}</strong></Link><br /><small className="text-muted-foreground">{date(i.invoice_date)} · {i.description}</small></> },
                { label: 'Customer', cell: (i) => i.customer },
                { label: 'Due', cell: (i) => <>{date(i.due_date)} {overdue(i, today) && <StatusBadge status="Overdue" />}</> },
                { label: 'Total', numeric: true, cell: (i) => money(i.total) },
                { label: 'Balance', numeric: true, cell: (i) => money(i.status === 'Void' ? 0 : balanceOf(i)) },
                { label: 'Status', cell: (i) => <StatusBadge status={i.status} /> },
            ]} />
        </Panel>
        <Panel title="New sales invoice"><InvoiceForm data={data} customers={customers} today={today} /></Panel>
    </div>;
}

function AdvanceForm({ customers, cashAccounts, methods }: { customers: Option[]; cashAccounts: Option[]; methods: string[] }) {
    const form = useForm({ tab: 'collections', customer_id: '', amount: '', method: 'Cash', reference_no: '', deposit_account: '1000', notes: '' });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/collections', { preserveScroll: true, onSuccess: () => form.reset() });
    }

    return <form onSubmit={submit} className="space-y-3">
        <p className="text-sm text-muted-foreground">For money received before an invoice exists (event deposits, prepaid stays). It is held in 2300 Guest deposits. Payments for invoices are recorded on the invoice.</p>
        <Field label="Customer"><Select required blank="Select customer…" options={customers} value={form.data.customer_id} onChange={(e) => form.setData('customer_id', e.target.value)} /></Field>
        <Field label="Amount"><Input type="number" min="0.01" step="0.01" required value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} /></Field>
        <Field label="Method"><Select options={methods} value={form.data.method} onChange={(e) => form.setData('method', e.target.value)} /></Field>
        <Field label="Reference"><Input maxLength={64} value={form.data.reference_no} onChange={(e) => form.setData('reference_no', e.target.value)} /></Field>
        <Field label="Deposited to"><Select options={cashAccounts} value={form.data.deposit_account} onChange={(e) => form.setData('deposit_account', e.target.value)} /></Field>
        <Field label="Notes"><Input maxLength={255} placeholder="For example: 50% deposit, wedding on Feb 14" value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} /></Field>
        <Button disabled={form.processing}>Issue official receipt</Button>
    </form>;
}

function Collections({ collections, customers, cashAccounts, methods }: { collections: Collection[]; customers: Option[]; cashAccounts: Option[]; methods: string[] }) {
    return <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_400px]">
        <Panel title="Receivables">
            <DataTable label="Collections" rows={collections} rowKey={(c) => c.collection_id} empty="No collections yet." columns={[
                { label: 'Receipt', cell: (c) => <><strong>{c.receipt_no}</strong><br /><small className="text-muted-foreground">{date(c.received_date)} · {c.username ?? ''}</small></> },
                { label: 'Customer', cell: (c) => c.customer },
                { label: 'For', cell: (c) => c.invoice_no ? <Link className={linkClass} href={base + query({ id: c.invoice_id })}>{c.invoice_no}</Link> : 'Advance payment / deposit' },
                { label: 'Method', cell: (c) => <>{c.method}{c.reference_no && <><br /><small className="text-muted-foreground">{c.reference_no}</small></>}</> },
                { label: 'Amount', numeric: true, cell: (c) => money(c.amount) },
            ]} />
        </Panel>
        <Panel title="Advance payment or deposit"><AdvanceForm customers={customers} cashAccounts={cashAccounts} methods={methods} /></Panel>
    </div>;
}

function CustomerForm({ editing, types, canManageTypes }: { editing: Customer | null; types: string[]; canManageTypes: boolean }) {
    const c = editing;
    const form = useForm({
        customer_id: c?.customer_id ?? '',
        name: c?.name ?? '',
        type: c?.type ?? (types.includes('Corporate') ? 'Corporate' : types[0] ?? ''),
        contact_person: c?.contact_person ?? '',
        email: c?.email ?? '',
        phone: c?.phone ?? '',
        address: c?.address ?? '',
        tin: c?.tin ?? '',
        credit_limit: String(c?.credit_limit ?? '0'),
        terms_days: String(c?.terms_days ?? '30'),
        is_active: String(Number(c?.is_active ?? 1)),
    });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/customers', { preserveScroll: true });
    }

    return <form onSubmit={submit} className="space-y-3">
        <Field label="Name"><Input required maxLength={160} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
        <Field label={<>Type{canManageTypes && <> · <a className={linkClass} href="/shared/settings/configurable-types.php?group=customer_type">Manage types</a></>}</>}>
            <Select options={types} value={form.data.type} onChange={(e) => form.setData('type', e.target.value)} />
        </Field>
        <Field label="Contact person"><Input maxLength={128} value={form.data.contact_person} onChange={(e) => form.setData('contact_person', e.target.value)} /></Field>
        <div className="grid grid-cols-2 gap-3">
            <Field label="Email"><Input type="email" maxLength={128} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /></Field>
            <Field label="Phone"><Input maxLength={40} value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} /></Field>
        </div>
        <Field label="Address"><Input maxLength={255} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} /></Field>
        <Field label="TIN"><Input maxLength={20} value={form.data.tin} onChange={(e) => form.setData('tin', e.target.value)} /></Field>
        <div className="grid grid-cols-2 gap-3">
            <Field label="Credit limit"><Input type="number" min="0" step="0.01" value={form.data.credit_limit} onChange={(e) => form.setData('credit_limit', e.target.value)} /></Field>
            <Field label="Terms (days)"><Input type="number" min="0" max="180" value={form.data.terms_days} onChange={(e) => form.setData('terms_days', e.target.value)} /></Field>
        </div>
        <Field label="Status"><Select options={[{ value: '1', label: 'Active' }, { value: '0', label: 'Inactive' }]} value={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.value)} /></Field>
        <div className="flex gap-2">
            <Button disabled={form.processing}>Save customer</Button>
            {c && <Button variant="outline" asChild><Link href={base + '?tab=customers'}>Cancel</Link></Button>}
        </div>
    </form>;
}

function Customers({ data }: { data: CustomersData }) {
    const c = data.customer;

    return <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_400px]">
        <Panel title="Receivables">
            {c ? <>
                <p><Link className={linkClass} href={base + '?tab=customers'}>← All customers</Link></p>
                <h2 className="text-lg font-semibold">{c.name}</h2>
                <Details items={[
                    ['Code', c.code],
                    ['Type', c.type],
                    ['Balance', <>{money(c.balance)}{Number(c.credit_limit) > 0 ? ' of ' + money(c.credit_limit) + ' limit' : ''}</>],
                ]} />
                <DataTable label="Customer invoices" rows={data.customerInvoices} rowKey={(i) => i.invoice_id} empty="No invoices yet." columns={[
                    { label: 'Invoice', cell: (i) => <><Link className={linkClass} href={base + query({ id: i.invoice_id })}>{i.invoice_no}</Link><br /><small className="text-muted-foreground">{i.description}</small></> },
                    { label: 'Due', cell: (i) => date(i.due_date) },
                    { label: 'Total', numeric: true, cell: (i) => money(i.total) },
                    { label: 'Balance', numeric: true, cell: (i) => money(balanceOf(i)) },
                    { label: 'Status', cell: (i) => <StatusBadge status={i.status} /> },
                ]} />
            </> : <DataTable label="Customers" rows={data.customers} rowKey={(r) => r.customer_id} empty="No customers yet." columns={[
                { label: 'Customer', cell: (r) => <><Link className={linkClass} href={base + query({ tab: 'customers', customer: r.customer_id })}><strong>{r.name}</strong></Link> {Number(r.is_active) ? null : <StatusBadge status="Inactive" />}<br /><small className="text-muted-foreground">{r.code} · {r.contact_person ?? ''}</small></> },
                { label: 'Type', cell: (r) => r.type },
                { label: 'Terms', cell: (r) => Number(r.terms_days) + ' days' },
                { label: 'Credit limit', numeric: true, cell: (r) => Number(r.credit_limit) > 0 ? money(r.credit_limit) : '—' },
                { label: 'Balance', numeric: true, cell: (r) => <>{money(r.balance)} {Number(r.credit_limit) > 0 && Number(r.balance) > Number(r.credit_limit) && <StatusBadge status="Over limit" />}</> },
                { label: 'Action', cell: (r) => <Link className={linkClass} href={base + query({ tab: 'customers', edit: r.customer_id })} aria-label={'Edit ' + r.name}>Edit</Link> },
            ]} />}
        </Panel>
        <Panel title={data.editing ? 'Edit customer: ' + data.editing.name : 'Add customer'}>
            <CustomerForm key={data.editing?.customer_id ?? 'new'} editing={data.editing} types={data.customerTypes} canManageTypes={data.canManageTypes} />
        </Panel>
    </div>;
}

export default function Receivables({ tabs, tab, today, view, data, customers, cashAccounts, methods }: Props) {
    return <AppLayout breadcrumbs={[{ title: 'Receivables', href: base }]}>
        <Head title={'Receivables | ' + (view ? view.invoice.invoice_no : tabs[tab])} />
        <Page title="Receivables">
            <Tabs label="Receivables" tabs={tabs} current={view ? '' : tab} href={(key) => base + '?tab=' + key} />
            <FlashMessage />
            {view ? <InvoicePage view={view} today={today} cashAccounts={cashAccounts} methods={methods} />
                : tab === 'collections' ? <Collections collections={data.collections ?? []} customers={customers} cashAccounts={cashAccounts} methods={methods} />
                    : tab === 'customers' ? <Customers data={data as CustomersData} />
                        : <Invoices data={data as InvoicesData} customers={customers} today={today} />}
        </Page>
    </AppLayout>;
}
