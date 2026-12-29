import { t as translate } from '@/lib/i18n';
import InputError from '@/components/input-error';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { DataTable, Details, Field, FlashMessage, Page, Panel, Select, StatusBadge, linkClass, query, RowAction } from '@/components/erp';
import type { Option } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { date, money, qty } from '@/lib/format';
import type { Amount } from '@/lib/format';
import { nothing, paging } from '@/lib/paged';
import type { Paged } from '@/lib/paged';

type Order = { po_id: string; po_no: string; order_date: string; expected_date: string | null; total: Amount; status: string; supplier: string; department_name: string | null };
type PoView = {
    po: Order & { pr_id: string | null; pr_no: string | null; net_total: Amount; vat_total: Amount; notes: string | null };
    lines: { line_id: string; description: string; unit: string; qty: Amount; qty_received: Amount; unit_price: Amount; sku: string | null; account_code: string; account_name: string | null }[];
    receipts: { rr_id: string; rr_no: string; received_date: string; delivery_receipt_no: string | null; quality_rating: number | string; on_time: number | string; total_value: Amount; storeroom: string; username: string | null; bill_no: string | null; supplier_invoice_no: string | null; bill_status: string | null }[];
    highlight: string | null;
    canApprove: boolean;
    canReceive: boolean;
    canCancel: boolean;
    canDocuments: boolean;
};
type Quote = { quote_id: string; supplier_id: string; supplier: string; supplier_status: string; amount: Amount; delivery_days: number | string | null; notes: string | null };
type PrView = {
    pr: { pr_id: string; pr_no: string; status: string; department_name: string | null; estimated_total: Amount; purpose: string; needed_by: string | null };
    quotes: Quote[];
    lines: { line_id: string; description: string; unit: string; qty: Amount; est_unit_cost: Amount }[];
    needed: number;
    suppliers: Option[];
};
type Ready = { pr_id: string; pr_no: string; needed_by: string | null; department_name: string | null; purpose: string; estimated_total: Amount; quotes: number | string };
type Props = {
    tabs: Record<string, string>;
    tab: string;
    today: string;
    poLimit: number;
    quotesFrom: number;
    view: PoView | null;
    prView: PrView | null;
    /** Not sent on the Ready to order tab or while one order is open. */
    orders: Paged<Order> | null;
    ready: Ready[];
    storerooms: Option[];
};

const base = '/log1/logistics/orders';
const firstValue = (options: Option[]) => options[0] ? (typeof options[0] === 'string' ? options[0] : options[0].value) : '';
const STATUS_TEXT: Record<string, string> = {
    'Pending approval': 'Waiting for the Finance Manager.',
    Issued: 'Sent to the supplier; waiting for delivery.',
    'Partially received': 'Part of the order was delivered.',
    Received: 'Fully received. Finance records the supplier invoice and pays it.',
    Closed: 'Received, invoiced and paid.',
};

function QuoteForm({ prId, suppliers }: { prId: string; suppliers: Option[] }) {
    const form = useForm({ supplier_id: '', amount: '', delivery_days: '', notes: '' });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/requests/' + prId + '/quotes', { preserveScroll: true, onSuccess: (page) => { if ((page.props.flash as { success?: string } | undefined)?.success) form.reset(); } });
    }

    return <form onSubmit={submit} className="flex flex-wrap items-end gap-2">
        <div className="w-64"><Select required aria-label={translate("Supplier")} blank={translate("Select supplier…")} options={suppliers} value={form.data.supplier_id} onChange={(e) => form.setData('supplier_id', e.target.value)} /><InputError message={form.errors.supplier_id} /></div>
        <div><Input className="w-40" type="number" min="0.01" step="0.01" required placeholder={translate("Total before VAT")} aria-label={translate("Quoted total")} value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} /><InputError message={form.errors.amount} /></div>
        <div><Input className="w-32" type="number" min="0" placeholder={translate("Delivery days")} aria-label={translate("Delivery days")} value={form.data.delivery_days} onChange={(e) => form.setData('delivery_days', e.target.value)} /><InputError message={form.errors.delivery_days} /></div>
        <div><Input className="w-56" maxLength={255} placeholder={translate("Notes (validity, terms)")} aria-label={translate("Notes")} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} /><InputError message={form.errors.notes} /></div>
        <Button variant="secondary" disabled={form.processing}>{translate("Add quotation")}</Button>
    </form>;
}

function CreateOrderForm({ prView, today, poLimit }: { prView: PrView; today: string; poLimit: number }) {
    const accredited = prView.quotes.filter((q) => q.supplier_status === 'Accredited');
    const form = useForm({
        supplier_id: accredited[0]?.supplier_id ?? '',
        qty: Object.fromEntries(prView.lines.map((l) => [l.line_id, qty(l.qty).replace(/,/g, '')])) as Record<string, string>,
        price: Object.fromEntries(prView.lines.map((l) => [l.line_id, Number(l.est_unit_cost).toFixed(2)])) as Record<string, string>,
        expected_date: prView.pr.needed_by ?? '',
        notes: '',
    });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/requests/' + prView.pr.pr_id + '/order', { preserveScroll: true });
    }

    return <form onSubmit={submit} className="space-y-3">
        <Field label={translate("Supplier (accredited)")} error={form.errors.supplier_id}><Select required options={accredited.map((q) => ({ value: q.supplier_id, label: q.supplier + ' · ' + money(q.amount) }))} value={form.data.supplier_id} onChange={(e) => form.setData('supplier_id', e.target.value)} /></Field>
        {prView.lines.map((l) => <div key={l.line_id} className="grid grid-cols-2 gap-3">
            <Field label={l.description + ' (' + l.unit + ')'} error={form.errors[`qty.${l.line_id}`]}><Input type="number" min="0" step="0.001" aria-label={translate("Quantity")} value={form.data.qty[l.line_id]} onChange={(e) => form.setData('qty', { ...form.data.qty, [l.line_id]: e.target.value })} /></Field>
            <Field label={translate("Unit price")} error={form.errors[`price.${l.line_id}`]}><Input type="number" min="0" step="0.01" required value={form.data.price[l.line_id]} onChange={(e) => form.setData('price', { ...form.data.price, [l.line_id]: e.target.value })} /></Field>
        </div>)}
        <Field label={translate("Expected delivery")} error={form.errors.expected_date}><Input type="date" min={today} value={form.data.expected_date} onChange={(e) => form.setData('expected_date', e.target.value)} /></Field>
        <Field label={translate("Notes / reason for the supplier chosen")} error={form.errors.notes}>
            <textarea className="hr-input min-h-16 w-full" rows={2} maxLength={500} placeholder={translate("Needed when it is not the lowest quotation")} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
        </Field>
        <p className="text-sm text-muted-foreground">{translate("Prices are before VAT. POs of")} {money(poLimit)}  {translate("or more wait for the Finance Manager.")}</p>
        <Button disabled={form.processing}>{translate("Create purchase order")}</Button>
    </form>;
}

function RequestPage({ prView, today, poLimit, quotesFrom }: { prView: PrView; today: string; poLimit: number; quotesFrom: number }) {
    const { pr, quotes, needed } = prView;
    const approved = pr.status === 'Approved';

    return <>
        <p><Link className={linkClass} href={base + '?tab=ready'}>{translate("← Ready to order")}</Link></p>
        <div className="hr-split hr-split-form">
            <Panel title={<><Link className={linkClass} href={'/log1/logistics/requests/' + pr.pr_id}>{pr.pr_no}</Link> <StatusBadge status={pr.status} /></>}
                actions={<small className="text-muted-foreground">{pr.department_name}  {translate("· estimate")} {money(pr.estimated_total)}</small>}>
                <p className="text-sm">{pr.purpose}</p>
                <h3 className="font-semibold">{translate("Quotations")} <small className="font-normal text-muted-foreground">{translate(':count of :total needed', { count: quotes.length, total: needed })}</small></h3>
                <DataTable label={translate("Quotations")} rows={quotes} rowKey={(q) => q.quote_id} empty={translate("No quotations yet.")} columns={[
                    { label: translate("Supplier"), cell: (q) => <>{q.supplier} {q.supplier_status !== 'Accredited' && <StatusBadge status="Pending" />} {q.quote_id === quotes[0]?.quote_id && <StatusBadge status="Lowest" />}</> },
                    { label: translate("Quoted (before VAT)"), numeric: true, cell: (q) => money(q.amount) },
                    { label: translate("Delivery"), cell: (q) => q.delivery_days !== null ? Number(q.delivery_days) + ' days' : '—' },
                    { label: translate("Notes"), cell: (q) => q.notes ?? '' },
                    { label: translate("Action"), cell: (q) => approved ? <RowAction kind="delete" label={translate("Remove")} onClick={() => router.post(base + '/requests/' + pr.pr_id + '/quotes/' + q.quote_id + '/delete', {}, { preserveScroll: true })} /> : null },
                ]} />
                {approved && <QuoteForm prId={pr.pr_id} suppliers={prView.suppliers} />}
            </Panel>
            <Panel title={translate("Create purchase order")}>
                {!approved ? <p className="text-sm text-muted-foreground">{translate("This request is")} {pr.status.toLowerCase()}.</p>
                    : quotes.length < needed ? <p className="text-sm text-muted-foreground">{translate("Record")} {needed}  {translate("quotation(s) first")}{needed === 3 ? ' (the estimate is ' + money(quotesFrom) + ' or more)' : ''}.</p>
                        : <CreateOrderForm key={quotes.map((q) => q.quote_id).join()} prView={prView} today={today} poLimit={poLimit} />}
            </Panel>
        </div>
    </>;
}

function ReviewForm({ po }: { po: PoView['po'] }) {
    const form = useForm({ decision: '', note: '' });
    const send = (decision: string) => {
        form.transform((data) => ({ ...data, decision }));
        form.post(base + '/' + po.po_id + '/review', { preserveScroll: true });
    };

    return <div className="space-y-3">
        <Field label={translate("Note (needed to reject)")} error={form.errors.note}><Input maxLength={500} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
        <div className="flex gap-2">
            <Button disabled={form.processing} onClick={() => send('approve')}>{translate("Approve")}</Button>
            <Button variant="secondary" disabled={form.processing} onClick={() => send('reject')}>{translate("Reject")}</Button>
        </div>
    </div>;
}

function ReceiveForm({ view, storerooms, today }: { view: PoView; storerooms: Option[]; today: string }) {
    const open = view.lines.filter((l) => Number(l.qty) - Number(l.qty_received) > 0.0005);
    const form = useForm({
        storeroom_id: firstValue(storerooms),
        receive: Object.fromEntries(open.map((l) => [l.line_id, qty(Number(l.qty) - Number(l.qty_received)).replace(/,/g, '')])) as Record<string, string>,
        received_date: today,
        delivery_receipt_no: '',
        quality_rating: '5',
        notes: '',
    });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/' + view.po.po_id + '/receive', { preserveScroll: true });
    }

    return <form onSubmit={submit} className="space-y-3">
        <Field label={translate("Storeroom")} error={form.errors.storeroom_id}><Select required options={storerooms} value={form.data.storeroom_id} onChange={(e) => form.setData('storeroom_id', e.target.value)} /></Field>
        {open.map((l) => {
            const left = Number(l.qty) - Number(l.qty_received);
            return <Field key={l.line_id} label={l.description + ' · ' + qty(left) + ' ' + l.unit + ' left'} error={form.errors[`receive.${l.line_id}`]}>
                <Input type="number" min="0" max={left} step="0.001" value={form.data.receive[l.line_id]} onChange={(e) => form.setData('receive', { ...form.data.receive, [l.line_id]: e.target.value })} />
            </Field>;
        })}
        <div className="grid grid-cols-2 gap-3">
            <Field label={translate("Date received")} error={form.errors.received_date}><Input type="date" max={today} value={form.data.received_date} onChange={(e) => form.setData('received_date', e.target.value)} /></Field>
            <Field label={translate("Delivery receipt no.")} error={form.errors.delivery_receipt_no}><Input maxLength={64} value={form.data.delivery_receipt_no} onChange={(e) => form.setData('delivery_receipt_no', e.target.value)} /></Field>
        </div>
        <Field label={translate("Quality")} error={form.errors.quality_rating}><Select options={[{ value: '5', label: translate("5 · Excellent") }, { value: '4', label: translate("4 · Good") }, { value: '3', label: translate("3 · Acceptable") }, { value: '2', label: translate("2 · Poor") }, { value: '1', label: translate("1 · Rejected items") }]}
            value={form.data.quality_rating} onChange={(e) => form.setData('quality_rating', e.target.value)} /></Field>
        <Field label={translate("Notes")} error={form.errors.notes}><Input maxLength={255} placeholder={translate("Damaged boxes, short delivery…")} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} /></Field>
        <Button disabled={form.processing}>{translate("Save")}</Button>
    </form>;
}

function CancelForm({ po }: { po: PoView['po'] }) {
    const form = useForm({ note: '' });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (window.confirm('Cancel ' + po.po_no + '?')) {
            form.post(base + '/' + po.po_id + '/cancel', { preserveScroll: true });
        }
    }

    return <form onSubmit={submit} className="space-y-3">
        <Field label={translate("Cancel reason")} error={form.errors.note}><Input maxLength={500} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
        <Button variant="destructive" disabled={form.processing}>{translate("Cancel PO")}</Button>
    </form>;
}

function OrderPage({ view, storerooms, today, poLimit }: { view: PoView; storerooms: Option[]; today: string; poLimit: number }) {
    const { po, lines, receipts } = view;

    return <>
        <p><Link className={linkClass} href={base}>{translate("← Purchase orders")}</Link></p>
        <div className="hr-split hr-split-form">
            <div className="min-w-0 space-y-4">
                <Panel title={<>{po.po_no} <StatusBadge status={po.status} /></>}
                    actions={<small className="text-muted-foreground">{po.supplier}  {translate("·")} {po.department_name}{po.pr_no && po.pr_id && <>  {translate("·")} <Link className={linkClass} href={'/log1/logistics/requests/' + po.pr_id}>{po.pr_no}</Link></>}</small>}>
                    <Details items={[
                        ['Ordered', <>{date(po.order_date)}{po.expected_date ? ' · expected ' + date(po.expected_date) : ''}</>],
                        ['Amount', <>{money(po.net_total)}  {translate("+ VAT")} {money(po.vat_total)} = <strong>{money(po.total)}</strong></>],
                        ...(po.notes ? [['Notes', po.notes] as [string, string]] : []),
                    ]} />
                    <DataTable label={translate("Order lines")} rows={lines} rowKey={(l) => l.line_id} empty={translate("No lines.")} columns={[
                        { label: translate("Item"), cell: (l) => <>{l.description}<br /><small className="text-muted-foreground">{l.sku ? l.sku + ' · stock item' : l.account_code + ' ' + (l.account_name ?? '')}</small></> },
                        { label: translate("Ordered"), numeric: true, cell: (l) => qty(l.qty) + ' ' + l.unit },
                        { label: translate("Received"), numeric: true, cell: (l) => qty(l.qty_received) },
                        { label: translate("Unit price"), numeric: true, cell: (l) => money(l.unit_price) },
                        { label: translate("Amount"), numeric: true, cell: (l) => money(Number(l.qty) * Number(l.unit_price)) },
                    ]} />
                </Panel>
                <Panel title={translate("Deliveries and invoices")}>
                    <DataTable label={translate("Deliveries")} rows={receipts} rowKey={(rr) => rr.rr_id} empty={translate("Nothing received yet.")} columns={[
                        { label: translate("Receiving report"), cell: (rr) => <span className={view.highlight === rr.rr_id ? 'rounded bg-primary/10 px-1' : ''}><strong>{rr.rr_no}</strong><br /><small className="text-muted-foreground">{date(rr.received_date)}  {translate("·")} {rr.username ?? ''}{rr.delivery_receipt_no ? ' · DR ' + rr.delivery_receipt_no : ''}</small></span> },
                        { label: translate("Storeroom"), cell: (rr) => rr.storeroom },
                        { label: translate("Rating"), cell: (rr) => <>{Number(rr.quality_rating)}/5 · {Number(rr.on_time) ? translate("on time") : <StatusBadge status="Late" />}</> },
                        { label: translate("Value"), numeric: true, cell: (rr) => money(rr.total_value) },
                        { label: translate("Invoice (FIN)"), cell: (rr) => rr.bill_no ? <>{rr.bill_no}  {translate("·")} {rr.supplier_invoice_no} <StatusBadge status={rr.bill_status === 'Open' ? 'Unpaid' : rr.bill_status} /></> : <span className="text-muted-foreground">{translate("Not yet recorded")}</span> },
                    ]} />
                </Panel>
            </div>
            <div className="space-y-4">
                {view.canApprove ? <Panel title={translate("Approve purchase order")}><p className="text-sm text-muted-foreground">{translate("POs of")} {money(poLimit)}  {translate("or more need the Finance Manager.")}</p><ReviewForm po={po} /></Panel>
                    : view.canReceive ? <Panel title={translate("Receive delivery")}><ReceiveForm key={po.po_id + receipts.length} view={view} storerooms={storerooms} today={today} /></Panel>
                        : <Panel title={translate("Status")}><p className="text-sm text-muted-foreground">{STATUS_TEXT[po.status] ?? translate("Cancelled.")}</p></Panel>}
                {view.canCancel && receipts.length === 0 && <Panel title={translate("Cancel")}><CancelForm po={po} /></Panel>}
                {view.canDocuments && <p><Link className={linkClass} href={'/log1/logistics/documents' + query({ q: po.po_no })}>{translate("Documents and attachments")}</Link></p>}
            </div>
        </div>
    </>;
}

function Lists({ tab, orders, ready, today, quotesFrom }: Pick<Props, 'tab' | 'orders' | 'ready' | 'today' | 'quotesFrom'>) {
    return <Panel title={translate("Purchase orders")}>
        {tab === 'ready' ? <DataTable label={translate("Ready to order")} rows={ready} rowKey={(r) => r.pr_id} empty={translate("No approved purchase requests waiting.")} columns={[
            { label: translate("PR"), cell: (r) => <><strong>{r.pr_no}</strong>{r.needed_by && <><br /><small className="text-muted-foreground">{translate("Needed by")} {date(r.needed_by)}</small></>}</> },
            { label: translate("Department"), cell: (r) => r.department_name },
            { label: translate("Purpose"), cell: (r) => r.purpose },
            { label: translate("Estimate"), numeric: true, cell: (r) => money(r.estimated_total) },
            { label: translate("Quotations"), cell: (r) => Number(r.quotes) + ' of ' + (Number(r.estimated_total) >= quotesFrom ? 3 : 1) },
            { label: translate("Action"), cell: (r) => <Link className={linkClass} href={base + query({ pr: r.pr_id })}>{translate("Order")}</Link> },
        ]} /> : orders && <DataTable label={translate("Purchase orders")} rows={orders.rows} rowKey={(o) => o.po_id} empty={nothing(orders.q, translate("No purchase orders here."))} server={paging(base, orders, { tab }, translate("Order, supplier or department"), ['orders'])} columns={[
            { label: translate("PO"), cell: (o) => <><Link className={linkClass} href={base + query({ id: o.po_id })}><strong>{o.po_no}</strong></Link><br /><small className="text-muted-foreground">{date(o.order_date)}</small></> },
            { label: translate("Supplier"), cell: (o) => o.supplier },
            { label: translate("Department"), cell: (o) => o.department_name },
            { label: translate("Expected"), cell: (o) => <>{date(o.expected_date)} {o.expected_date && o.expected_date < today && (o.status === 'Issued' || o.status === 'Partially received') && <StatusBadge status="Overdue" />}</> },
            { label: translate("Total"), numeric: true, cell: (o) => money(o.total) },
            { label: translate("Status"), cell: (o) => <StatusBadge status={o.status} /> },
        ]} />}
    </Panel>;
}

export default function Orders(props: Props) {
    const { tabs, tab, view, prView } = props;
    const title = view ? view.po.po_no : prView ? prView.pr.pr_no : tabs[tab];

    return <AppLayout breadcrumbs={[{ title: translate("Purchase orders"), href: base }]}>
        <Head title={'Purchase Orders | ' + title} />
        <Page title={translate("Purchase orders")}>
            {/* The module tabs are in main's tab row above the page (components/shell). */}
            <FlashMessage />
            {view ? <OrderPage view={view} storerooms={props.storerooms} today={props.today} poLimit={props.poLimit} />
                : prView ? <RequestPage prView={prView} today={props.today} poLimit={props.poLimit} quotesFrom={props.quotesFrom} />
                    : <Lists tab={tab} orders={props.orders} ready={props.ready} today={props.today} quotesFrom={props.quotesFrom} />}
        </Page>
    </AppLayout>;
}
