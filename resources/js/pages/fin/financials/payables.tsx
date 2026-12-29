import { t as translate } from '@/lib/i18n';
import InputError from '@/components/input-error';
import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { DataTable, Details, Field, FlashMessage, Page, Panel, Select, StatusBadge, linkClass, query } from '@/components/erp';
import type { Option } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { date, dateTime, money } from '@/lib/format';
import { nothing, paging } from '@/lib/paged';
import type { Paged } from '@/lib/paged';

type Amount = number | string;
type Voucher = {
    voucher_id: string;
    voucher_no: string;
    payee_type: string;
    payee_name: string;
    source_type: string;
    source_id: string;
    description: string;
    gross_amount: Amount;
    ewt_amount: Amount;
    net_amount: Amount;
    status: string;
    method: string | null;
    reference_no: string | null;
    cash_account: string | null;
    note: string | null;
    created_at: string;
    approved_at: string | null;
    approved2_at: string | null;
    released_at: string | null;
    prepared_by: string | null;
    blocked?: string | null;
    canApprove?: boolean;
};
type VoucherDetail = Voucher & { department_name: string | null; preparer: string | null; approver: string | null; second_approver: string | null; releaser: string | null };
type VoucherView = {
    voucher: VoucherDetail;
    sourceUrl: string;
    cashAccountName: string | null;
    entries: { entry_id: string; entry_no: string; description: string }[];
    canApprove: boolean;
    canRelease: boolean;
    canResubmit: boolean;
};
type Bill = {
    bill_id: string;
    bill_no: string;
    supplier_id: string;
    supplier: string;
    supplier_invoice_no: string;
    invoice_date: string;
    due_date: string;
    match_status: string;
    status: string;
    description: string;
    po_id: string | null;
    po_no: string | null;
    department_name: string | null;
    received_value: Amount | null;
    net_amount: Amount;
    vat_amount: Amount;
    gross_amount: Amount;
    ewt_amount: Amount;
    voucher_status?: string | null;
};
type BillsData = {
    unbilled: { po_id: string; po_no: string; supplier: string; value: Amount; deliveries: number }[];
    bills: Paged<Bill>;
    bill: Bill | null;
    poPick: { po_id: string; value: number; vat: number | null } | null;
    tolerance: number;
    suppliers: Option[];
    departments: { department_id: string; name: string }[];
    accounts: { value: string; label: string }[];
    trainingSessions: { value: string; label: string }[];
    canOverride: boolean;
};
type VouchersData = { pending: Voucher[]; approved: Voucher[]; recent: Paged<Voucher> };
type Props = {
    tabs: Record<string, string>;
    tab: 'vouchers' | 'bills';
    today: string;
    voucher: VoucherView | null;
    data: BillsData | VouchersData;
    canRelease: boolean;
    cashAccounts: { account_code: string; name: string }[];
    methods: string[];
};

const base = '/fin/financials/payables';
const voucherUrl = (id: string) => base + '?voucher=' + id;

function ReleaseForm({ voucher, cashAccounts, methods }: { voucher: Voucher } & Pick<Props, 'cashAccounts' | 'methods'>) {
    const form = useForm({ method: 'Bank transfer', cash_account: cashAccounts.some((a) => a.account_code === '1010') ? '1010' : (cashAccounts[0]?.account_code ?? ''), reference_no: '' });
    return <form className="flex flex-wrap items-center gap-2" onSubmit={(e) => {
        e.preventDefault();
        if (confirm('Release ' + money(voucher.net_amount) + ' to ' + voucher.payee_name + '?')) {
            form.post(base + '/vouchers/' + voucher.voucher_id + '/release', { preserveScroll: true });
        }
    }}>
        <div className="w-36"><Select aria-label={translate("Payment method")} options={methods} value={form.data.method} onChange={(e) => form.setData('method', e.target.value)} /><InputError message={form.errors.method} /></div>
        <div className="w-48"><Select aria-label={translate("Paid from")} options={cashAccounts.map((a) => ({ value: a.account_code, label: a.account_code + ' · ' + a.name }))} value={form.data.cash_account} onChange={(e) => form.setData('cash_account', e.target.value)} /><InputError message={form.errors.cash_account} /></div>
        <div><Input className="w-40" maxLength={64} placeholder={translate("Check / transfer ref.")} aria-label={translate("Reference")} value={form.data.reference_no} onChange={(e) => form.setData('reference_no', e.target.value)} /><InputError message={form.errors.reference_no} /></div>
        <Button size="sm" disabled={form.processing || !!voucher.blocked} title={voucher.blocked ?? undefined}>{translate("Release")}</Button>
        {voucher.blocked && <small className="text-muted-foreground">{voucher.blocked}</small>}
    </form>;
}

function Decide({ voucher }: { voucher: Voucher }) {
    const form = useForm({ note: '' });
    const send = (action: 'approve' | 'reject') => form.post(base + '/vouchers/' + voucher.voucher_id + '/' + action, { preserveScroll: true });
    return <Panel title={voucher.status === 'Pending 2nd approval' ? translate("Give second approval") : translate("Approve payment")}>
        <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); send('approve'); }}>
            <Field label={translate("Note (needed to reject)")} error={form.errors.note}><Input maxLength={500} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
            <div className="flex gap-2"><Button disabled={form.processing}>{translate("Approve")}</Button><Button type="button" variant="secondary" disabled={form.processing} onClick={() => send('reject')}>{translate("Reject")}</Button></div>
        </form>
    </Panel>;
}

function Resubmit({ voucher }: { voucher: Voucher }) {
    const form = useForm({ note: '' });
    return <Panel title={translate("Send again")}>
        <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); form.post(base + '/vouchers/' + voucher.voucher_id + '/resubmit', { preserveScroll: true }); }}>
            <Field label={translate("What was corrected")} error={form.errors.note}><Input maxLength={500} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
            <Button disabled={form.processing}>{translate("Send for approval")}</Button>
        </form>
    </Panel>;
}

function VoucherPage({ view, cashAccounts, methods }: { view: VoucherView } & Pick<Props, 'cashAccounts' | 'methods'>) {
    const v = view.voucher;
    const items: [ReactNode, ReactNode][] = [
        ['Pay to', <>{v.payee_name}{v.department_name ? ' · ' + v.department_name : ''}</>],
        ['For', v.description],
        ['Amount', <>{money(v.gross_amount)}{Number(v.ewt_amount) > 0 ? ' − EWT ' + money(v.ewt_amount) : ''} = <strong>{money(v.net_amount)}</strong></>],
        ['Prepared', <>{v.prepared_by ? v.preparer : translate("Created from HR after approval there")}  {translate("·")} {dateTime(v.created_at)}</>],
    ];
    if (v.approved_at) {
        items.push(['Approved', <>{v.approver}  {translate("·")} {dateTime(v.approved_at)}</>]);
    }
    if (v.approved2_at) {
        items.push(['Second approval', <>{v.second_approver}  {translate("·")} {dateTime(v.approved2_at)}</>]);
    }
    if (v.released_at) {
        items.push(['Released', <>{v.releaser}  {translate("·")} {dateTime(v.released_at)}  {translate("·")} {[v.method, v.reference_no].filter(Boolean).join(' ')}  {translate("· from")} {v.cash_account} {view.cashAccountName}</>]);
    }
    if (v.note) {
        items.push(['Note', v.note]);
    }

    return <>
        <p><Link className={linkClass} href={base}>{translate("← Payments")}</Link></p>
        <div className="hr-split hr-split-form">
            <Panel title={<>{v.voucher_no} <StatusBadge status={v.status} /> <small className="font-normal text-muted-foreground">{v.payee_type}  {translate("·")} <a className={linkClass} href={view.sourceUrl}>{translate("open source")}</a></small></>}>
                <Details items={items} />
                {view.entries.length > 0 && <>
                    <h3 className="font-semibold">{translate("Ledger")}</h3>
                    {view.entries.map((e) => <div key={e.entry_id} className="rounded-md border p-3 text-sm">
                        <Link className={linkClass} href={'/fin/financials/ledger?id=' + e.entry_id}>{e.entry_no}</Link> <span className="text-muted-foreground">{e.description}</span>
                    </div>)}
                </>}
            </Panel>
            {view.canApprove ? <Decide voucher={v} />
                : view.canRelease ? <Panel title={translate("Release payment")}><ReleaseForm voucher={v} cashAccounts={cashAccounts} methods={methods} /></Panel>
                    : view.canResubmit ? <Resubmit voucher={v} />
                        : <Panel title={translate("Status")}><p className="text-sm text-muted-foreground">{v.status}.</p></Panel>}
        </div>
    </>;
}

const voucherColumns = (last: { label: string; cell: (v: Voucher) => ReactNode }) => [
    { label: translate("Voucher"), cell: (v: Voucher) => <><Link className={linkClass} href={voucherUrl(v.voucher_id)}><strong>{v.voucher_no}</strong></Link><br /><small className="text-muted-foreground">{v.payee_type}</small></> },
    { label: translate("Pay to"), cell: (v: Voucher) => <>{v.payee_name}<br /><small className="text-muted-foreground">{v.description}</small></> },
    { label: translate("Amount"), numeric: true, cell: (v: Voucher) => <>{money(v.net_amount)}{Number(v.ewt_amount) > 0 && <><br /><small className="text-muted-foreground">{translate("EWT")} {money(v.ewt_amount)}</small></>}</> },
    { label: translate("Status"), cell: (v: Voucher) => <StatusBadge status={v.status} /> },
    last,
];

function ApproveButton({ voucher }: { voucher: Voucher }) {
    const form = useForm({});
    return <Button size="sm" disabled={form.processing} onClick={() => form.post(base + '/vouchers/' + voucher.voucher_id + '/approve', { preserveScroll: true })}>
        {voucher.status === 'Pending 2nd approval' ? translate("Second approval") : translate("Approve")}
    </Button>;
}

function Vouchers({ data, canRelease, cashAccounts, methods }: { data: VouchersData } & Pick<Props, 'canRelease' | 'cashAccounts' | 'methods'>) {
    return <Panel title={<>{translate("Payables and disbursement")} <small className="font-normal text-muted-foreground">{translate("Payroll, claims and final pay come from HR already approved")}</small></>}>
        <h3 className="font-semibold">{translate("Waiting for approval")} <small className="font-normal text-muted-foreground">{translate("Supplier payments and large HR payments · Finance Manager")}</small></h3>
        <DataTable label={translate("Waiting for approval")} rows={data.pending} rowKey={(v) => v.voucher_id} empty={translate("Nothing waiting for approval.")}
            columns={voucherColumns({ label: translate("Action"), cell: (v) => v.canApprove ? <ApproveButton voucher={v} /> : <span className="text-muted-foreground">{translate("Needs another approver")}</span> })} />
        <h3 className="font-semibold">{translate("Ready to release")} <small className="font-normal text-muted-foreground">{translate("Cashier")}</small></h3>
        <DataTable label={translate("Ready to release")} rows={data.approved} rowKey={(v) => v.voucher_id} empty={translate("Nothing to release.")}
            columns={voucherColumns({ label: translate("Release"), cell: (v) => canRelease ? <ReleaseForm voucher={v} cashAccounts={cashAccounts} methods={methods} /> : <span className="text-muted-foreground">{translate("Waiting for the cashier")}</span> })} />
        <h3 className="font-semibold">{translate("Released and rejected")}</h3>
        <DataTable label={translate("Released and rejected")} rows={data.recent.rows} rowKey={(v) => v.voucher_id} empty={nothing(data.recent.q, translate("No payments yet."))}
            server={paging(base, data.recent, { tab: 'vouchers' }, translate("Voucher, payee or reference"), ['data'])}
            columns={voucherColumns({ label: translate("When"), cell: (v) => <>{dateTime(v.released_at ?? v.created_at)}{v.method && <><br /><small className="text-muted-foreground">{v.method} {v.reference_no ?? ''}</small></>}</> })} />
    </Panel>;
}

function BillView({ bill }: { bill: Bill }) {
    const form = useForm({ reason: '' });
    const items: [ReactNode, ReactNode][] = [
        ['Supplier', <><a className={linkClass} href={'/log1/logistics/suppliers.php?id=' + bill.supplier_id}>{bill.supplier}</a>  {translate("· invoice")} {bill.supplier_invoice_no}  {translate("·")} {date(bill.invoice_date)}</>],
        ['For', <>{bill.description}{bill.po_no && <>  {translate("·")} <a className={linkClass} href={'/log1/logistics/orders.php?id=' + bill.po_id}>{bill.po_no}</a></>}  {translate("·")} {bill.department_name ?? ''}</>],
    ];
    if (bill.po_id) {
        items.push(['3-way match', <>{translate("Received at PO prices")} {money(bill.received_value ?? 0)}  {translate("· invoice")} {money(bill.net_amount)}</>]);
    }
    items.push(['Amount', <>{money(bill.net_amount)}  {translate("+ VAT")} {money(bill.vat_amount)} = {money(bill.gross_amount)}  {translate("· EWT")} {money(bill.ewt_amount)}  {translate("· pay")} <strong>{money(Number(bill.gross_amount) - Number(bill.ewt_amount))}</strong></>]);
    items.push(['Due', date(bill.due_date)]);

    return <>
        <p><Link className={linkClass} href={base + '?tab=bills'}>{translate("← All bills")}</Link></p>
        <h3 className="text-lg font-semibold">{bill.bill_no} <StatusBadge status={bill.status === 'Open' ? 'Unpaid' : bill.status} /> <StatusBadge status={bill.match_status} /></h3>
        <Details items={items} />
        <p><Link className={linkClass} href={voucherUrl(bill.bill_id)}>{translate("Payment voucher")}</Link></p>
        {bill.status === 'Open' && <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); if (confirm('Void ' + bill.bill_no + '?')) { form.post(base + '/bills/' + bill.bill_id + '/void', { preserveScroll: true }); } }}>
            <Input required maxLength={200} placeholder={translate("Why void it?")} aria-label={translate("Void reason")} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
            <Button variant="destructive" disabled={form.processing}>{translate("Void bill")}</Button>
        </form>}
    </>;
}

function PoBillForm({ data, today }: { data: BillsData; today: string }) {
    const pick = data.poPick;
    const form = useForm({ po_id: pick?.po_id ?? '', supplier_invoice_no: '', invoice_date: today, net_amount: pick ? pick.value.toFixed(2) : '' });
    return <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); form.post(base + '/bills/po', { preserveScroll: true, preserveState: true }); }}>
        <Field label={translate("Purchase order")}>
            <Select required blank={translate("Select PO…")} options={data.unbilled.map((u) => ({ value: u.po_id, label: u.po_no + ' · ' + u.supplier + ' · ' + money(u.value) }))} value={form.data.po_id} onChange={(e) => form.setData('po_id', e.target.value)} />
        </Field>
        {pick && <p className="text-sm text-muted-foreground">{translate("Received and not yet invoiced:")} <strong>{money(pick.value)}</strong>  {translate("before VAT")}{pick.vat !== null ? ' (+ ' + money(pick.vat) + ' VAT)' : ''}{translate(". The invoice must match within")} {money(data.tolerance)}.</p>}
        <div className="grid grid-cols-2 gap-3">
            <Field label={translate("Supplier invoice no.")} error={form.errors.supplier_invoice_no}><Input required maxLength={64} value={form.data.supplier_invoice_no} onChange={(e) => form.setData('supplier_invoice_no', e.target.value)} /></Field>
            <Field label={translate("Invoice date")} error={form.errors.invoice_date}><Input type="date" required max={today} value={form.data.invoice_date} onChange={(e) => form.setData('invoice_date', e.target.value)} /></Field>
        </div>
        <Field label={translate("Amount before VAT")} error={form.errors.net_amount}><Input type="number" min="0.01" step="0.01" required value={form.data.net_amount} onChange={(e) => form.setData('net_amount', e.target.value)} /></Field>
        <Button disabled={form.processing}>{translate("Match and record")}</Button>
    </form>;
}

function DirectBillForm({ data, today }: { data: BillsData; today: string }) {
    const form = useForm({
        supplier_id: '', department_id: '', account_code: data.accounts.some((a) => a.value === '5400') ? '5400' : (data.accounts[0]?.value ?? ''),
        description: '', training_session_id: '', supplier_invoice_no: '', invoice_date: today, net_amount: '', vat: '1', override_reason: '',
    });
    const set = (key: keyof typeof form.data) => (e: { target: { value: string } }) => form.setData(key, e.target.value);
    return <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); form.post(base + '/bills/direct', { preserveScroll: true, preserveState: true }); }}>
        <Field label={translate("Supplier")} error={form.errors.supplier_id}><Select required blank={translate("Select supplier…")} options={data.suppliers} value={form.data.supplier_id} onChange={set('supplier_id')} /></Field>
        <Field label={translate("Department charged")} error={form.errors.department_id}><Select required blank={translate("Select department…")} options={data.departments.map((d) => ({ value: d.department_id, label: d.name }))} value={form.data.department_id} onChange={set('department_id')} /></Field>
        <Field label={translate("Expense account")} error={form.errors.account_code}><Select required options={data.accounts} value={form.data.account_code} onChange={set('account_code')} /></Field>
        <Field label={translate("Description")} error={form.errors.description}><Input required maxLength={255} placeholder={translate("For example: November electricity")} value={form.data.description} onChange={set('description')} /></Field>
        <Field label={translate("For an HR2 training session (trainer's bill)")} error={form.errors.training_session_id}><Select blank={translate("Not a training bill")} options={data.trainingSessions} value={form.data.training_session_id} onChange={set('training_session_id')} /></Field>
        <div className="grid grid-cols-2 gap-3">
            <Field label={translate("Invoice no.")} error={form.errors.supplier_invoice_no}><Input required maxLength={64} value={form.data.supplier_invoice_no} onChange={set('supplier_invoice_no')} /></Field>
            <Field label={translate("Invoice date")} error={form.errors.invoice_date}><Input type="date" required max={today} value={form.data.invoice_date} onChange={set('invoice_date')} /></Field>
            <Field label={translate("Amount before VAT")} error={form.errors.net_amount}><Input type="number" min="0.01" step="0.01" required value={form.data.net_amount} onChange={set('net_amount')} /></Field>
            <Field label={translate("VAT")} error={form.errors.vat}><Select options={[{ value: '1', label: translate("Add 12% if VAT-registered") }, { value: '0', label: translate("No VAT") }]} value={form.data.vat} onChange={set('vat')} /></Field>
        </div>
        {data.canOverride && <Field label={translate("Reason if over budget (Finance Manager)")} error={form.errors.override_reason}><Input maxLength={500} value={form.data.override_reason} onChange={set('override_reason')} /></Field>}
        <p className="text-sm text-muted-foreground">{translate("Checked against the department's budget for that account. Withholding tax follows the supplier's EWT rate.")}</p>
        <Button disabled={form.processing}>{translate("Record bill")}</Button>
    </form>;
}

function Bills({ data, today }: { data: BillsData; today: string }) {
    return <div className="hr-split hr-split-form">
        <Panel title={translate("Payables and disbursement")}>
            {data.bill ? <BillView bill={data.bill} /> : <>
                <h3 className="font-semibold">{translate("Deliveries waiting for the supplier's invoice")}</h3>
                <DataTable label={translate("Deliveries waiting for an invoice")} rows={data.unbilled} rowKey={(u) => u.po_id} empty={translate("Every delivery has its invoice.")} columns={[
                    { label: translate("PO"), cell: (u) => <><a className={linkClass} href={'/log1/logistics/orders.php?id=' + u.po_id}>{u.po_no}</a><br /><small className="text-muted-foreground">{u.deliveries}  {translate("delivery(ies)")}</small></> },
                    { label: translate("Supplier"), cell: (u) => u.supplier },
                    { label: translate("Received value"), numeric: true, cell: (u) => money(u.value) },
                    { label: translate("Action"), cell: (u) => <Link className={linkClass} href={base + query({ tab: 'bills', po: u.po_id })}>{translate("Record invoice")}</Link> },
                ]} />
                <h3 className="font-semibold">{translate("Bills")}</h3>
                <DataTable label={translate("Bills")} rows={data.bills.rows} rowKey={(b) => b.bill_id} empty={nothing(data.bills.q, translate("No bills yet."))} server={paging(base, data.bills, { tab: 'bills' }, translate("Bill, supplier or invoice number"), ['data'])} columns={[
                    { label: translate("Bill"), cell: (b) => <><Link className={linkClass} href={base + query({ tab: 'bills', id: b.bill_id })}><strong>{b.bill_no}</strong></Link><br /><small className="text-muted-foreground">{translate("Invoice")} {b.supplier_invoice_no}  {translate("·")} {b.match_status}</small></> },
                    { label: translate("Supplier"), cell: (b) => b.supplier },
                    { label: translate("Due"), cell: (b) => <>{date(b.due_date)} {b.status === 'Open' && b.due_date < today && <StatusBadge status="Overdue" />}</> },
                    { label: translate("To pay"), numeric: true, cell: (b) => money(Number(b.gross_amount) - Number(b.ewt_amount)) },
                    { label: translate("Status"), cell: (b) => <><StatusBadge status={b.status === 'Open' ? 'Unpaid' : b.status} />{b.voucher_status && b.status === 'Open' && <><br /><small className="text-muted-foreground">{translate("Voucher:")} {b.voucher_status}</small></>}</> },
                ]} />
            </>}
        </Panel>
        <div className="space-y-4">
            <Panel title={translate("Supplier invoice for a PO")}><PoBillForm key={data.poPick?.po_id ?? 'none'} data={data} today={today} /></Panel>
            <Panel title={translate("Bill without a PO")}><DirectBillForm data={data} today={today} /></Panel>
        </div>
    </div>;
}

export default function Payables({ tabs, tab, today, voucher, data, canRelease, cashAccounts, methods }: Props) {
    return <AppLayout breadcrumbs={[{ title: translate("Payables & payments"), href: base }]}>
        <Head title={'Payables & Payments | ' + (voucher ? voucher.voucher.voucher_no : tabs[tab])} />
        <Page title={translate("Payables & payments")}>
            {/* The module tabs are in main's tab row above the page (components/shell). */}
            <FlashMessage />
            {voucher ? <VoucherPage view={voucher} cashAccounts={cashAccounts} methods={methods} />
                : tab === 'bills' ? <Bills data={data as BillsData} today={today} />
                    : <Vouchers data={data as VouchersData} canRelease={canRelease} cashAccounts={cashAccounts} methods={methods} />}
        </Page>
    </AppLayout>;
}
