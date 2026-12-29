import { t as translate } from '@/lib/i18n';
import InputError from '@/components/input-error';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { DataTable, Field, FlashMessage, Notice, Page, Panel, Select, StatusBadge, linkClass, query, RowActionLink, FormModal } from '@/components/erp';
import type { Option } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dateTime, money, qty } from '@/lib/format';
import type { Amount } from '@/lib/format';
import { nothing, paging } from '@/lib/paged';
import type { Paged } from '@/lib/paged';
import { formText } from '@/lib/form-post';

type Item = { item_id: string; sku: string; name: string; category: string; unit: string; reorder_level: Amount; avg_cost: Amount; is_active: number | string };
type StockRow = Item & { rooms: Record<string, number>; total: number; low: boolean; value: number };
type StockData = { category: string; q: string; low: boolean; rows: StockRow[]; lowCount: number };
type RequestRow = { request_id: string; request_no: string; created_at: string; purpose: string; status: string; department_name: string | null; storeroom: string; requester: string | null };
type RequestView = {
    request: RequestRow & { employee_id: string | null; review_note: string | null; helpdesk_ticket_id: string | null };
    lines: { line_id: string; name: string; unit: string; qty_requested: Amount; qty_issued: Amount; on_hand: Amount }[];
    ticketVisible: boolean;
};
type RequestsData = {
    view: RequestView | null;
    requests: Paged<RequestRow>;
    ticket: { ticket_id: string; ticket_no: string; title: string; department_id: string } | null;
    pickDepartment: boolean;
    myDepartmentId: string | null;
    departments: Option[];
};
type ItemsData = { rows: (Item & { accounts: [string, string] })[]; editing: Item | [] | null };
type Movement = { movement_id: string; created_at: string; type: string; qty: Amount; total_cost: Amount; ref_no: string | null; note: string | null; name: string; unit: string; storeroom: string; department_name: string | null; username: string | null };
type MovementsData = { item: string; page: number; pages: number; total: number; rows: Movement[] };
type Props = {
    tabs: Record<string, string>;
    tab: 'stock' | 'requests' | 'items' | 'adjust' | 'movements';
    canManage: boolean;
    canRequest: boolean;
    myEmployeeId: string | null;
    categories: string[];
    storerooms: Option[];
    items: Option[];
    data: unknown;
};

const base = '/log1/logistics/inventory';
const roomValue = (o: Option) => typeof o === 'string' ? o : o.value;
const roomLabel = (o: Option) => typeof o === 'string' ? o : o.label;

function Stock({ data, storerooms, categories, canManage }: { data: StockData; storerooms: Option[]; categories: string[]; canManage: boolean }) {
    const go = (values: Partial<{ category: string; q: string; low: boolean }>) => {
        const next = { ...data, ...values };
        router.get(base + query({ tab: 'stock', category: next.category, q: next.q, low: next.low ? '1' : '' }), {}, { preserveState: true });
    };
    const totalValue = data.rows.reduce((sum, r) => sum + r.value, 0);

    return <Panel title={translate("Inventory")} actions={data.lowCount > 0 ? <Button variant="secondary" asChild><Link href="/log1/logistics/requests/create?prefill=low">{translate("Request purchase of")} {data.lowCount}  {translate("low-stock item(s)")}</Link></Button> : null}>
        <form className="flex flex-wrap items-center gap-3" role="search" onSubmit={(e: FormEvent<HTMLFormElement>) => { e.preventDefault(); go({ q: formText(new FormData(e.currentTarget), 'q') }); }}>
            <div className="w-56"><Select aria-label={translate("Category")} blank={translate("All categories")} options={categories} value={data.category} onChange={(e) => go({ category: e.target.value })} /></div>
            <Input type="search" name="q" defaultValue={data.q} placeholder={translate("Search item or SKU")} aria-label={translate("Search items")} className="w-64" />
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={data.low} onChange={(e) => go({ low: e.target.checked })} />  {translate("Low stock only")}</label>
        </form>
        <DataTable label={translate("Stock levels")} rows={data.rows} rowKey={(r) => r.item_id} empty={'No items yet.' + (canManage ? ' Add them on the Items tab.' : '')} columns={[
            { label: translate("Item"), cell: (r) => <><strong>{r.name}</strong> {r.total <= 0 ? <StatusBadge status="Out of stock" /> : r.low ? <StatusBadge status="Low stock" /> : null}<br /><small className="text-muted-foreground">{r.sku}  {translate("·")} {r.category}  {translate("· reorder at")} {qty(r.reorder_level)} {r.unit}</small></> },
            ...storerooms.map((room) => ({ label: roomLabel(room), numeric: true, cell: (r: StockRow) => r.rooms[roomValue(room)] !== undefined ? qty(r.rooms[roomValue(room)]) : '—' })),
            { label: translate("Total"), numeric: true, cell: (r) => <><strong>{qty(r.total)}</strong> {r.unit}</> },
            { label: translate("Avg. cost"), numeric: true, cell: (r) => money(r.avg_cost) },
            { label: translate("Value"), numeric: true, cell: (r) => money(r.value) },
        ]} footer={<tr><th colSpan={storerooms.length + 3} className="p-2 text-left">{translate("Stock value at average cost")}</th><td className="p-2 text-right tabular-nums">{money(totalValue)}</td></tr>} />
    </Panel>;
}

function IssueForm({ view }: { view: RequestView }) {
    const req = view.request;
    const form = useForm({
        issue: Object.fromEntries(view.lines.map((l) => {
            const left = Number(l.qty_requested) - Number(l.qty_issued);
            return [l.line_id, left > 0.0005 ? String(Math.max(0, Math.min(left, Number(l.on_hand)))) : ''];
        })) as Record<string, string>,
        close: false,
        note: '',
    });
    const open = req.status === 'Pending' || req.status === 'Partially issued';

    return <div className="space-y-3">
        <DataTable label={translate("Requested items")} rows={view.lines} rowKey={(l) => l.line_id} empty={translate("No items.")} columns={[
            { label: translate("Item"), cell: (l) => l.name },
            { label: translate("Requested"), numeric: true, cell: (l) => qty(l.qty_requested) + ' ' + l.unit },
            { label: translate("Issued"), numeric: true, cell: (l) => qty(l.qty_issued) },
            { label: translate("On hand"), numeric: true, cell: (l) => qty(l.on_hand) },
            {
                label: translate("Issue now"), cell: (l) => {
                    const left = Number(l.qty_requested) - Number(l.qty_issued);
                    return open && left > 0.0005 ? <div><Input className="w-28" type="number" min="0" step="0.001" max={left} aria-label={translate("Quantity to issue")}
                        value={form.data.issue[l.line_id] ?? ''} onChange={(e) => form.setData('issue', { ...form.data.issue, [l.line_id]: e.target.value })} /><InputError message={form.errors[`issue.${l.line_id}`]} /></div> : null;
                },
            },
        ]} />
        {open && <div className="flex flex-wrap items-center gap-3">
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.close} onChange={(e) => form.setData('close', e.target.checked)} />  {translate("Close the request after this issue (the rest is not available)")}</label>
            <InputError message={form.errors.issue} />
            <Button disabled={form.processing} onClick={() => form.post(base + '/requests/' + req.request_id + '/issue', { preserveScroll: true })}>{translate("Issue items")}</Button>
            <Input className="w-64" maxLength={500} placeholder={translate("Reason (to reject)")} aria-label={translate("Reject reason")} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
            <InputError message={form.errors.note} />
            <Button variant="secondary" disabled={form.processing} onClick={() => form.post(base + '/requests/' + req.request_id + '/reject', { preserveScroll: true })}>{translate("Reject")}</Button>
        </div>}
    </div>;
}

function RequestDetail({ view, canManage, myEmployeeId }: { view: RequestView; canManage: boolean; myEmployeeId: string | null }) {
    const req = view.request;
    const canCancel = !canManage && req.employee_id === myEmployeeId && req.status === 'Pending';

    return <>
        <p><Link className={linkClass} href={base + '?tab=requests'}>{translate("← All requests")}</Link></p>
        <h2 className="font-semibold">{req.request_no} <StatusBadge status={req.status} /> <small className="font-normal text-muted-foreground">{req.department_name}  {translate("·")} {req.requester}  {translate("·")} {req.storeroom}</small></h2>
        <p className="text-sm">{req.purpose}{req.review_note && <><br /><small className="text-muted-foreground">{translate("Note:")} {req.review_note}</small></>}</p>
        {req.helpdesk_ticket_id && view.ticketVisible && <p><a className={linkClass} href={'/shared/helpdesk/ticket.php?id=' + encodeURIComponent(req.helpdesk_ticket_id)}>{translate("Open related helpdesk ticket")}</a></p>}
        {canManage ? <IssueForm key={req.request_id + req.status} view={view} /> : <DataTable label={translate("Requested items")} rows={view.lines} rowKey={(l) => l.line_id} empty={translate("No items.")} columns={[
            { label: translate("Item"), cell: (l) => l.name },
            { label: translate("Requested"), numeric: true, cell: (l) => qty(l.qty_requested) + ' ' + l.unit },
            { label: translate("Issued"), numeric: true, cell: (l) => qty(l.qty_issued) },
            { label: translate("On hand"), numeric: true, cell: (l) => qty(l.on_hand) },
        ]} />}
        {canCancel && <Button variant="destructive" onClick={() => router.post(base + '/requests/' + req.request_id + '/cancel', {}, { preserveScroll: true })}>{translate("Cancel request")}</Button>}
    </>;
}

function RequestForm({ data, storerooms, items }: { data: RequestsData; storerooms: Option[]; items: Option[] }) {
    const t = data.ticket;
    const form = useForm({
        helpdesk_ticket_id: t?.ticket_id ?? '',
        department_id: t?.department_id ?? data.myDepartmentId ?? '',
        storeroom_id: storerooms[0] ? roomValue(storerooms[0]) : '',
        purpose: t ? 'Helpdesk ' + t.ticket_no + ': ' + t.title : '',
        lines: [0, 1, 2, 3, 4].map(() => ({ item_id: '', qty: '' })),
    });
    const setLine = (i: number, key: 'item_id' | 'qty', value: string) => form.setData('lines', form.data.lines.map((l, n) => n === i ? { ...l, [key]: value } : l));
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/requests', { preserveScroll: true });
    }

    return <form onSubmit={submit} className="space-y-3">
        {t && <Notice tone="info">{translate("Stock request from")} {t.ticket_no}.</Notice>}
        {data.pickDepartment && <Field label={translate("For department")} error={form.errors.department_id}><Select required blank={translate("Select department…")} options={data.departments} value={form.data.department_id} onChange={(e) => form.setData('department_id', e.target.value)} /></Field>}
        <Field label={translate("From storeroom")} error={form.errors.storeroom_id}><Select required options={storerooms} value={form.data.storeroom_id} onChange={(e) => form.setData('storeroom_id', e.target.value)} /></Field>
        <Field label={translate("Purpose")} error={form.errors.purpose}><Input required maxLength={255} placeholder={translate("For example: Room amenities for floor 3")} value={form.data.purpose} onChange={(e) => form.setData('purpose', e.target.value)} /></Field>
        {form.data.lines.map((line, i) => <div key={i} className="grid grid-cols-[1fr_110px] gap-2">
            <Field label={'Item ' + (i + 1)} error={form.errors[`lines.${i}.item_id`]}><Select blank="—" options={items} value={line.item_id} onChange={(e) => setLine(i, 'item_id', e.target.value)} /></Field>
            <Field label={translate("Qty")} error={form.errors[`lines.${i}.qty`]}><Input type="number" min="0" step="0.001" value={line.qty} onChange={(e) => setLine(i, 'qty', e.target.value)} /></Field>
        </div>)}
        <p className="text-sm text-muted-foreground">{translate("Issued items are charged to your department's budget accounts in FIN.")}</p>
        <InputError message={form.errors.lines} />
        <Button disabled={form.processing}>{translate("Send request")}</Button>
    </form>;
}

function Requests({ data, canManage, canRequest, myEmployeeId, storerooms, items }: { data: RequestsData; canManage: boolean; canRequest: boolean; myEmployeeId: string | null; storerooms: Option[]; items: Option[] }) {
    return <div className="hr-split hr-split-form">
        <Panel title={translate("Inventory")}>
            {data.view ? <RequestDetail view={data.view} canManage={canManage} myEmployeeId={myEmployeeId} />
                : <DataTable label={translate("Stock requests")} rows={data.requests.rows} rowKey={(r) => r.request_id} empty={nothing(data.requests.q, translate("No requests yet."))} server={paging(base, data.requests, { tab: 'requests' }, translate("Request, department, person or purpose"), ['data'])} columns={[
                    { label: translate("Request"), cell: (r) => <><Link className={linkClass} href={base + query({ tab: 'requests', id: r.request_id })}><strong>{r.request_no}</strong></Link><br /><small className="text-muted-foreground">{dateTime(r.created_at)}</small></> },
                    { label: translate("Department"), cell: (r) => <>{r.department_name}<br /><small className="text-muted-foreground">{r.requester}</small></> },
                    { label: translate("Storeroom"), cell: (r) => r.storeroom },
                    { label: translate("Purpose"), cell: (r) => r.purpose },
                    { label: translate("Status"), cell: (r) => <StatusBadge status={r.status} /> },
                ]} />}
        </Panel>
        {canRequest ? <Panel title={translate("Request items")}><RequestForm data={data} storerooms={storerooms} items={items} /></Panel>
            : <Panel title={translate("Issuing")}><p className="text-sm text-muted-foreground">{translate("Issue the requested quantities. The value is charged to the requesting department.")}</p></Panel>}
    </div>;
}

function ItemForm({ item, categories }: { item: Item | null; categories: string[] }) {
    const form = useForm({
        item_id: item?.item_id ?? '',
        name: item?.name ?? '',
        sku: item?.sku ?? '',
        category: item?.category ?? 'Food',
        unit: item?.unit ?? 'pc',
        reorder_level: item ? qty(item.reorder_level).replace(/,/g, '') : '0',
        is_active: String(Number(item?.is_active ?? 1)),
    });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/items', { preserveScroll: true });
    }

    return <form onSubmit={submit} className="space-y-3">
        <Field label={translate("Name")} error={form.errors.name}><Input required maxLength={160} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
        <Field label={translate("SKU (blank: automatic)")} error={form.errors.sku}><Input maxLength={32} value={form.data.sku} onChange={(e) => form.setData('sku', e.target.value)} /></Field>
        <Field label={translate("Category")} error={form.errors.category}><Select options={categories} value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} /></Field>
        <div className="grid grid-cols-2 gap-3">
            <Field label={translate("Unit")} error={form.errors.unit}><Input maxLength={16} placeholder={translate("kg, pc, box, L")} value={form.data.unit} onChange={(e) => form.setData('unit', e.target.value)} /></Field>
            <Field label={translate("Reorder at")} error={form.errors.reorder_level}><Input type="number" min="0" step="0.001" value={form.data.reorder_level} onChange={(e) => form.setData('reorder_level', e.target.value)} /></Field>
        </div>
        <Field label={translate("Status")} error={form.errors.is_active}><Select options={[{ value: '1', label: translate("Active") }, { value: '0', label: translate("Inactive (cannot be requested)") }]} value={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.value)} /></Field>
        <div className="flex items-center gap-3">
            <Button disabled={form.processing}>{translate("Save")}</Button>
            {item && <Link className={linkClass} href={base + '?tab=items'}>{translate("Cancel")}</Link>}
        </div>
    </form>;
}

function Items({ data, categories }: { data: ItemsData; categories: string[] }) {
    const editing = data.editing && !Array.isArray(data.editing) ? data.editing : null;

    return <div className="hr-split hr-split-form">
        <Panel title={translate("Inventory")}>
            <DataTable label={translate("Items")} rows={data.rows} rowKey={(i) => i.item_id} empty={translate("No items yet.")} columns={[
                { label: translate("Item"), cell: (i) => <><strong>{i.name}</strong><br /><small className="text-muted-foreground">{i.sku}</small></> },
                { label: translate("Category"), cell: (i) => i.category },
                { label: translate("Unit"), cell: (i) => i.unit },
                { label: translate("Reorder at"), numeric: true, cell: (i) => qty(i.reorder_level) },
                { label: translate("Accounts"), cell: (i) => <small>{i.accounts[0]}  {translate("stock →")} {i.accounts[1]}  {translate("when issued")}</small> },
                { label: translate("Status"), cell: (i) => <StatusBadge status={Number(i.is_active) ? 'Active' : 'Inactive'} /> },
                { label: translate("Action"), cell: (i) => <RowActionLink kind="edit" label={'Edit ' + i.name} href={base + query({ tab: 'items', edit: i.item_id })} /> },
            ]} />
        </Panel>
        <Panel title={translate("Add item")}><ItemForm key="new" item={null} categories={categories} /></Panel>
        {editing && <FormModal title={'Edit item: ' + editing.name} onClose={() => router.visit(base + query({ tab: 'items' }), { preserveScroll: true })}><ItemForm key={editing.item_id} item={editing} categories={categories} /></FormModal>}
    </div>;
}

const KINDS: [string, string, string][] = [
    ['count', 'Physical count', 'Enter what you counted. The difference is posted to 5910 Inventory losses and adjustments.'],
    ['writeoff', 'Spoilage or damage', 'Remove spoiled, expired or damaged stock (charged to 5910).'],
    ['transfer', 'Move between storerooms', 'No value change; the stock moves at average cost.'],
    ['opening', 'Opening stock', 'Start-up balances when the system goes live (Cr 3000 Owner\'s capital).'],
];

function AdjustForm({ kind, title, help, storerooms, items }: { kind: string; title: string; help: string; storerooms: Option[]; items: Option[] }) {
    const first = storerooms[0] ? roomValue(storerooms[0]) : '';
    const form = useForm({ kind, item_id: '', storeroom_id: first, to_storeroom_id: first, counted: '', qty: '', unit_cost: '', reason: '' });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/adjust', { preserveScroll: true, onSuccess: (page) => { if ((page.props.flash as { success?: string } | undefined)?.success) form.reset('counted', 'qty', 'unit_cost', 'reason'); } });
    }

    return <form onSubmit={submit} className="grid gap-2 rounded-md border p-3">
        <strong>{title}</strong>
        <small className="text-muted-foreground">{help}</small>
        <Field label={translate("Item")} error={form.errors.item_id}><Select required blank={translate("Select item…")} options={items} value={form.data.item_id} onChange={(e) => form.setData('item_id', e.target.value)} /></Field>
        <Field error={form.errors.storeroom_id} label={kind === 'transfer' ? translate("From storeroom") : translate("Storeroom")}><Select required options={storerooms} value={form.data.storeroom_id} onChange={(e) => form.setData('storeroom_id', e.target.value)} /></Field>
        {kind === 'transfer' && <Field label={translate("To storeroom")} error={form.errors.to_storeroom_id}><Select required options={storerooms} value={form.data.to_storeroom_id} onChange={(e) => form.setData('to_storeroom_id', e.target.value)} /></Field>}
        {kind === 'count'
            ? <Field label={translate("Counted quantity")} error={form.errors.counted}><Input type="number" min="0" step="0.001" required value={form.data.counted} onChange={(e) => form.setData('counted', e.target.value)} /></Field>
            : <Field label={translate("Quantity")} error={form.errors.qty}><Input type="number" min="0.001" step="0.001" required value={form.data.qty} onChange={(e) => form.setData('qty', e.target.value)} /></Field>}
        {kind === 'opening' && <Field label={translate("Unit cost")} error={form.errors.unit_cost}><Input type="number" min="0.01" step="0.01" required value={form.data.unit_cost} onChange={(e) => form.setData('unit_cost', e.target.value)} /></Field>}
        <Field label={translate("Reason")} error={form.errors.reason}><Input required maxLength={255} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></Field>
        <Button variant="secondary" disabled={form.processing}>{translate("Save")}</Button>
    </form>;
}

function Adjust({ storerooms, items }: { storerooms: Option[]; items: Option[] }) {
    return <div className="hr-split hr-split-form">
        <Panel title={translate("Inventory")}>
            <div className="grid gap-4 lg:grid-cols-2">
                {KINDS.map(([kind, title, help]) => <AdjustForm key={kind} kind={kind} title={title} help={help} storerooms={storerooms} items={items} />)}
            </div>
        </Panel>
        <Panel title={translate("Good practice")}>
            <ol className="hr-timeline">
                <li>{translate("Count the storerooms at month end, with someone from Finance.")}</li>
                <li>{translate("Write a clear reason: it appears in the movement log and the audit trail.")}</li>
                <li>{translate("Use opening stock only once, when you start using the system.")}</li>
            </ol>
        </Panel>
    </div>;
}

function Movements({ data, items }: { data: MovementsData; items: Option[] }) {
    return <Panel title={translate("Inventory")}>
        <div className="w-80"><Select aria-label={translate("Item")} blank={translate("All items")} options={items} value={data.item}
            onChange={(e) => router.get(base + query({ tab: 'movements', item: e.target.value }), {}, { preserveState: true })} /></div>
        <DataTable server={{ page: data.page, pages: data.pages, total: data.total, href: (page) => base + query({ tab: 'movements', item: data.item, page }) }} label={translate("Stock movements")} rows={data.rows} rowKey={(m) => m.movement_id} empty={translate("No stock movements yet.")} columns={[
            { label: translate("When"), cell: (m) => <>{dateTime(m.created_at)}<br /><small className="text-muted-foreground">{m.username ?? ''}</small></> },
            { label: translate("Item"), cell: (m) => m.name },
            { label: translate("Storeroom"), cell: (m) => m.storeroom },
            { label: translate("Type"), cell: (m) => m.type },
            { label: translate("Qty"), numeric: true, cell: (m) => <span className={Number(m.qty) < 0 ? 'text-destructive' : ''}>{Number(m.qty) > 0 ? '+' : ''}{qty(m.qty)} {m.unit}</span> },
            { label: translate("Value"), numeric: true, cell: (m) => money(m.total_cost) },
            { label: translate("Reference"), cell: (m) => <>{[m.ref_no, m.department_name ? '· ' + m.department_name : ''].filter(Boolean).join(' ')}{m.note && <><br /><small className="text-muted-foreground">{m.note}</small></>}</> },
        ]} />
    </Panel>;
}

export default function Inventory(props: Props) {
    const { tabs, tab, data } = props;

    return <AppLayout breadcrumbs={[{ title: translate("Inventory"), href: base }]}>
        <Head title={'Inventory | ' + tabs[tab]} />
        <Page title={translate("Inventory")}>
            {/* The module tabs are in main's tab row above the page (components/shell). */}
            <FlashMessage />
            {tab === 'stock' && <Stock data={data as StockData} storerooms={props.storerooms} categories={props.categories} canManage={props.canManage} />}
            {tab === 'requests' && <Requests data={data as RequestsData} canManage={props.canManage} canRequest={props.canRequest} myEmployeeId={props.myEmployeeId} storerooms={props.storerooms} items={props.items} />}
            {tab === 'items' && <Items data={data as ItemsData} categories={props.categories} />}
            {tab === 'adjust' && <Adjust storerooms={props.storerooms} items={props.items} />}
            {tab === 'movements' && <Movements data={data as MovementsData} items={props.items} />}
        </Page>
    </AppLayout>;
}
