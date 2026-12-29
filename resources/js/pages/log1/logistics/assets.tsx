import { t as translate } from '@/lib/i18n';
import { EmployeePicker } from '@/components/erp/employee-picker';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { DataTable, Details, Field, FlashMessage, FormErrors, Page, Panel, Select, StatusBadge, linkClass, query, selectClass } from '@/components/erp';
import type { Option } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { date, dateTime, money, qty } from '@/lib/format';
import type { Amount } from '@/lib/format';
import { nothing, paging } from '@/lib/paged';
import type { Paged } from '@/lib/paged';
import { formText } from '@/lib/form-post';

type Asset = {
    asset_id: string;
    asset_tag: string;
    name: string;
    category: string;
    serial_no: string | null;
    location: string | null;
    department_id: string | null;
    department_name: string | null;
    supplier_id: string | null;
    supplier: string | null;
    po_id: string | null;
    po_no: string | null;
    employee_id: string | null;
    holder: string | null;
    purchase_date: string | null;
    cost: Amount;
    useful_life_months: number | string | null;
    item_condition: string;
    maintenance_every_days: number | string | null;
    next_maintenance: string | null;
    notes: string | null;
    status: string;
};
type AssetRow = Pick<Asset, 'asset_id' | 'asset_tag' | 'name' | 'category' | 'location' | 'status' | 'next_maintenance' | 'department_name' | 'holder'>;
type WorkOrder = {
    wo_id: string;
    wo_no: string;
    type: string;
    location: string | null;
    issue: string;
    status: string;
    priority: string;
    created_at: string;
    asset_tag: string | null;
    asset_name: string | null;
    technician: string | null;
};
type WorkOrderView = WorkOrder & {
    reporter: string | null;
    assigned_to: string | null;
    parts_cost: Amount;
    resolution: string | null;
    completed_at: string | null;
};
type TechOption = { value: string; label: string; disabled: boolean };
type RegisterData = {
    view: {
        asset: Asset;
        bookValue: number | null;
        history: { assignment_id: string; name: string; issued_at: string; returned_at: string | null; return_condition: string | null }[];
        orders: { wo_id: string; wo_no: string; type: string; issue: string; status: string; parts_cost: Amount; created_at: string }[];
    } | null;
    q?: string;
    today?: string;
    assets?: AssetRow[];
};
type MaintenanceData = {
    view: {
        order: WorkOrderView;
        parts: { movement_id: string; qty: Amount; total_cost: Amount; name: string; unit: string }[];
        canWork: boolean;
        technicians: TechOption[];
        items: Option[];
        storerooms: Option[];
    } | null;
    orders?: Paged<WorkOrder>;
};
type PreventiveData = {
    today: string;
    due: { asset_id: string; asset_tag: string; name: string; location: string | null; department_name: string | null; next_maintenance: string; open_pm: number | string }[];
};
type Editing = {
    asset: Partial<Asset>;
    categories: string[];
    canManageTypes: boolean;
    departments: Option[];
    suppliers: Option[];
};
type Props = {
    tabs: Record<string, string>;
    tab: string;
    canManage: boolean;
    canMaintain: boolean;
    canReport: boolean;
    data: RegisterData | MaintenanceData | PreventiveData;
    statuses: string[];
    priorities: string[];
    editing: Editing | null;
    employees: Option[];
    assetPick: Option[];
};

const base = '/log1/logistics/assets';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';
const where = (location: string | null | undefined, department: string | null | undefined) => [location, department].filter(Boolean).join(' · ');

function AssetView({ view }: { view: NonNullable<RegisterData['view']> }) {
    const a = view.asset;
    return <Panel title={<>{a.asset_tag}  {translate("·")} {a.name} <StatusBadge status={a.status} /> <StatusBadge status={a.item_condition} /></>}
        actions={<Link className={linkClass + ' text-sm'} href={base + '?tab=register'}>{translate("← All assets")}</Link>}>
        <Details items={[
            ['Category', a.category + (a.serial_no ? ' · S/N ' + a.serial_no : '')],
            ['Where', where(a.location, a.department_name) || '—'],
            ['Issued to', a.holder ?? 'Nobody'],
            ['Bought', [date(a.purchase_date), money(a.cost), a.supplier, a.po_no].filter(Boolean).join(' · ')],
            ...(view.bookValue !== null ? [['Book value', <>{money(view.bookValue)} <small className="text-muted-foreground">{translate("(straight line,")} {Number(a.useful_life_months)}  {translate("months)")}</small></>] as [string, ReactNode]] : []),
            ['Next maintenance', date(a.next_maintenance) + (a.maintenance_every_days ? ' · every ' + Number(a.maintenance_every_days) + ' days' : '')],
            ...(a.notes ? [['Notes', a.notes] as [string, string]] : []),
        ]} />
        <h3 className="mt-4 mb-2 text-sm font-semibold">{translate("Issue history")}</h3>
        <DataTable label={translate("Issue history")} rows={view.history} rowKey={(h) => h.assignment_id} empty={translate("Never issued.")} columns={[
            { label: translate("Employee"), cell: (h) => h.name },
            { label: translate("Issued"), cell: (h) => dateTime(h.issued_at) },
            { label: translate("Returned"), cell: (h) => h.returned_at ? dateTime(h.returned_at) + ' · ' + h.return_condition : <span className="text-muted-foreground">{translate("Still with them")}</span> },
        ]} />
        <h3 className="mt-4 mb-2 text-sm font-semibold">{translate("Work orders")}</h3>
        <DataTable label={translate("Work orders")} rows={view.orders} rowKey={(o) => o.wo_id} empty={translate("No work orders.")} columns={[
            { label: translate("Work order"), cell: (o) => <><Link className={linkClass} href={base + query({ tab: 'maintenance', id: o.wo_id })}>{o.wo_no}</Link><br /><small className="text-muted-foreground">{o.type}  {translate("·")} {date(o.created_at)}</small></> },
            { label: translate("Issue"), cell: (o) => o.issue },
            { label: translate("Parts"), numeric: true, cell: (o) => money(o.parts_cost) },
            { label: translate("Status"), cell: (o) => <StatusBadge status={o.status} /> },
        ]} />
    </Panel>;
}

function AssetList({ data, canManage }: { data: RegisterData; canManage: boolean }) {
    const today = data.today ?? '';
    function search(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const q = formText(new FormData(event.currentTarget), 'q');
        router.get(base, { tab: 'register', ...(q ? { q } : {}) }, { preserveState: true });
    }
    return <Panel title={translate("Assets and maintenance")}>
        <form onSubmit={search} className="mb-3 max-w-sm"><Input type="search" name="q" defaultValue={data.q} placeholder={translate("Search tag, name, serial or room")} aria-label={translate("Search assets")} /></form>
        <DataTable label={translate("Assets")} rows={data.assets ?? []} rowKey={(a) => a.asset_id} empty={canManage ? translate("No assets registered yet.") : translate("No assets are issued to you.")} columns={[
            { label: translate("Asset"), cell: (a) => <><Link className={linkClass} href={base + query({ tab: 'register', id: a.asset_id })}><strong>{a.asset_tag}</strong> {a.name}</Link><br /><small className="text-muted-foreground">{a.category}</small></> },
            { label: translate("Where"), cell: (a) => <>{a.location ?? '—'}<br /><small className="text-muted-foreground">{a.department_name ?? ''}</small></> },
            { label: translate("Issued to"), cell: (a) => a.holder ?? '—' },
            { label: translate("Next maintenance"), cell: (a) => <>{date(a.next_maintenance)} {a.next_maintenance && a.next_maintenance.slice(0, 10) <= today && a.status !== 'Disposed' && <StatusBadge status="Due" />}</> },
            { label: translate("Status"), cell: (a) => <StatusBadge status={a.status} /> },
        ]} />
    </Panel>;
}

function AssignForm({ order, technicians, priorities }: { order: WorkOrderView; technicians: TechOption[]; priorities: string[] }) {
    const form = useForm({ assigned_to: order.assigned_to ?? '', priority: order.priority });
    return <form onSubmit={(e) => { e.preventDefault(); form.post(base + '/work-orders/' + order.wo_id + '/assign', { preserveScroll: true }); }} className="grid gap-2 rounded-lg border p-3">
        <FormErrors errors={form.errors} />
        <strong className="text-sm">{translate("Assign")}</strong>
        <Field label={translate("Technician (HR3 shift and leave checked)")}>
            <select className={selectClass} value={form.data.assigned_to} onChange={(e) => form.setData('assigned_to', e.target.value)}>
                <option value="">{translate("Unassigned")}</option>
                {technicians.map((t) => <option key={t.value} value={t.value} disabled={t.disabled}>{t.label}</option>)}
            </select>
        </Field>
        <Field label={translate("Priority")}><Select options={priorities} value={form.data.priority} onChange={(e) => form.setData('priority', e.target.value)} /></Field>
        <Button variant="secondary" disabled={form.processing}>{translate("Save and start")}</Button>
    </form>;
}

function PartsForm({ order, items, storerooms }: { order: WorkOrderView; items: Option[]; storerooms: Option[] }) {
    const first = storerooms[0];
    const form = useForm({ item_id: '', storeroom_id: first ? (typeof first === 'string' ? first : first.value) : '', qty: '' });
    return <form onSubmit={(e) => { e.preventDefault(); form.post(base + '/work-orders/' + order.wo_id + '/parts', { preserveScroll: true, onSuccess: () => form.reset('item_id', 'qty') }); }} className="grid gap-2 rounded-lg border p-3">
        <FormErrors errors={form.errors} />
        <strong className="text-sm">{translate("Use parts from stock")}</strong>
        <Field label={translate("Part")}><Select required blank={translate("Select item…")} options={items} value={form.data.item_id} onChange={(e) => form.setData('item_id', e.target.value)} /></Field>
        <Field label={translate("Storeroom")}><Select options={storerooms} value={form.data.storeroom_id} onChange={(e) => form.setData('storeroom_id', e.target.value)} /></Field>
        <Field label={translate("Quantity")}><Input type="number" min="0.001" step="0.001" required value={form.data.qty} onChange={(e) => form.setData('qty', e.target.value)} /></Field>
        <Button variant="secondary" disabled={form.processing}>{translate("Use parts")}</Button>
    </form>;
}

function CloseForm({ order }: { order: WorkOrderView }) {
    const form = useForm({ resolution: '', decision: 'done' });
    const url = base + '/work-orders/' + order.wo_id + '/close';
    return <form onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, decision: 'done' })); form.post(url, { preserveScroll: true }); }} className="grid gap-2 rounded-lg border p-3">
        <FormErrors errors={form.errors} />
        <strong className="text-sm">{translate("Finish")}</strong>
        <Field label={translate("What was done / why cancelled")}><textarea required className={control} rows={3} maxLength={500} value={form.data.resolution} onChange={(e) => form.setData('resolution', e.target.value)} /></Field>
        <div className="flex flex-wrap gap-2">
            <Button type="submit" disabled={form.processing}>{translate("Mark done")}</Button>
            <Button type="button" variant="secondary" disabled={form.processing} onClick={(e) => {
                if (e.currentTarget.form?.reportValidity()) {
                    form.transform((d) => ({ ...d, decision: 'cancel' }));
                    form.post(url, { preserveScroll: true });
                }
            }}>{translate("Cancel")}</Button>
        </div>
    </form>;
}

function WorkOrderPanel({ view, priorities }: { view: NonNullable<MaintenanceData['view']>; priorities: string[] }) {
    const o = view.order;
    return <Panel title={<>{o.wo_no} <StatusBadge status={o.status} /> <StatusBadge status={o.priority} /> <StatusBadge status={o.type} /></>}
        actions={<Link className={linkClass + ' text-sm'} href={base + '?tab=maintenance'}>{translate("← All work orders")}</Link>}>
        <Details items={[
            ['What', (o.asset_tag ? o.asset_tag + ' ' + o.asset_name : 'No specific asset') + (o.location ? ' · ' + o.location : '')],
            ['Problem', o.issue],
            ['Reported', (o.reporter ?? '') + ' · ' + dateTime(o.created_at)],
            ['Technician', o.technician ?? 'Not assigned'],
            ['Parts cost', money(o.parts_cost)],
            ...(o.resolution ? [['Result', o.resolution + ' · ' + dateTime(o.completed_at)] as [string, string]] : []),
        ]} />
        {view.parts.length > 0 && <>
            <h3 className="mt-4 mb-2 text-sm font-semibold">{translate("Parts used")}</h3>
            <ul className="grid gap-2 sm:grid-cols-2">
                {view.parts.map((p) => <li key={p.movement_id} className="rounded-lg border p-2 text-sm"><strong>{p.name}</strong><br /><span className="text-muted-foreground">{qty(Math.abs(Number(p.qty)))} {p.unit}  {translate("·")} {money(p.total_cost)}</span></li>)}
            </ul>
        </>}
        {view.canWork && <div className="mt-4 grid gap-3 lg:grid-cols-3">
            <AssignForm order={o} technicians={view.technicians} priorities={priorities} />
            <PartsForm order={o} items={view.items} storerooms={view.storerooms} />
            <CloseForm key={o.wo_id + o.status} order={o} />
        </div>}
    </Panel>;
}

function WorkOrderList({ orders }: { orders: Paged<WorkOrder> }) {
    return <Panel title={translate("Assets and maintenance")}>
        <DataTable label={translate("Work orders")} rows={orders.rows} rowKey={(o) => o.wo_id} empty={nothing(orders.q, translate("No work orders."))} server={paging(base, orders, { tab: 'maintenance' }, translate("Work order, asset, place or technician"), ['data'])} columns={[
            { label: translate("Work order"), cell: (o) => <><Link className={linkClass} href={base + query({ tab: 'maintenance', id: o.wo_id })}><strong>{o.wo_no}</strong></Link><br /><small className="text-muted-foreground">{date(o.created_at)}  {translate("·")} {o.type}</small></> },
            { label: translate("What"), cell: (o) => <>{o.asset_tag ? o.asset_tag + ' ' + o.asset_name : ''}<br /><small className="text-muted-foreground">{o.location ?? ''}</small></> },
            { label: translate("Problem"), cell: (o) => o.issue },
            { label: translate("Technician"), cell: (o) => o.technician ?? '—' },
            { label: translate("Status"), cell: (o) => <><StatusBadge status={o.status} /> {['Open', 'In progress'].includes(o.status) && <StatusBadge status={o.priority} />}</> },
        ]} />
    </Panel>;
}

function Preventive({ data }: { data: PreventiveData }) {
    const create = (assetId: string) => router.post(base + '/work-orders', { asset_id: assetId, type: 'Preventive', priority: 'Medium', issue: 'Scheduled preventive maintenance' }, { preserveScroll: true });
    return <Panel title={translate("Assets and maintenance")}>
        <p className="mb-3 text-sm text-muted-foreground">{translate("Assets with a maintenance schedule that is due within 7 days. When a preventive work order is done, the next date moves forward automatically.")}</p>
        <DataTable label={translate("Preventive maintenance due")} rows={data.due} rowKey={(a) => a.asset_id} empty={translate("Nothing due this week.")} columns={[
            { label: translate("Asset"), cell: (a) => <><strong>{a.asset_tag}</strong> {a.name}</> },
            { label: translate("Where"), cell: (a) => where(a.location, a.department_name) },
            { label: translate("Due"), cell: (a) => <>{date(a.next_maintenance)} {a.next_maintenance.slice(0, 10) < data.today && <StatusBadge status="Overdue" />}</> },
            { label: translate("Action"), cell: (a) => Number(a.open_pm) > 0 ? <span className="text-muted-foreground">{translate("Work order open")}</span>
                : <Button size="sm" variant="outline" onClick={() => create(a.asset_id)}>{translate("Create work order")}</Button> },
        ]} />
    </Panel>;
}

function AssetForm({ editing, statuses }: { editing: Editing; statuses: string[] }) {
    const a = editing.asset;
    const str = (v: unknown) =>
        typeof v === 'string' || typeof v === 'number' ? String(v) : '';
    const form = useForm({
        asset_id: str(a.asset_id),
        po_id: str(a.po_id),
        name: str(a.name),
        category: str(a.category) || (editing.categories.includes('Room equipment') ? 'Room equipment' : editing.categories[0] ?? ''),
        serial_no: str(a.serial_no),
        location: str(a.location),
        department_id: str(a.department_id),
        supplier_id: str(a.supplier_id),
        purchase_date: str(a.purchase_date).slice(0, 10),
        cost: str(a.cost),
        useful_life_months: str(a.useful_life_months),
        item_condition: str(a.item_condition) || 'Good',
        maintenance_every_days: str(a.maintenance_every_days),
        next_maintenance: str(a.next_maintenance).slice(0, 10),
        status: str(a.status),
        notes: str(a.notes),
    });
    const set = (key: keyof typeof form.data) => (e: { target: { value: string } }) => form.setData(key, e.target.value);
    return <form onSubmit={(e) => { e.preventDefault(); form.post(base, { preserveScroll: true }); }} className="space-y-3">
        <FormErrors errors={form.errors} />
        <Field label={translate("Name")}><Input required maxLength={160} value={form.data.name} onChange={set('name')} placeholder={translate("For example: Split-type aircon 1.5 HP")} /></Field>
        <div className="grid grid-cols-2 gap-3">
            <Field label={<>{translate("Category")}{editing.canManageTypes && <>  {translate("·")} <a className={linkClass} href="/log1/logistics/asset-categories">{translate("Manage types")}</a></>}</>}>
                <Select options={editing.categories} value={form.data.category} onChange={set('category')} />
            </Field>
            <Field label={translate("Serial no.")}><Input maxLength={64} value={form.data.serial_no} onChange={set('serial_no')} /></Field>
        </div>
        <div className="grid grid-cols-2 gap-3">
            <Field label={translate("Location")}><Input maxLength={128} value={form.data.location} onChange={set('location')} placeholder={translate("Room 305, Kitchen, Lobby")} /></Field>
            <Field label={translate("Department")}><Select blank={translate("Select department…")} options={editing.departments} value={form.data.department_id} onChange={set('department_id')} /></Field>
        </div>
        <Field label={translate("Supplier")}><Select blank={translate("Select supplier…")} options={editing.suppliers} value={form.data.supplier_id} onChange={set('supplier_id')} /></Field>
        <div className="grid grid-cols-2 gap-3">
            <Field label={translate("Purchase date")}><Input type="date" value={form.data.purchase_date} onChange={set('purchase_date')} /></Field>
            <Field label={translate("Cost")}><Input type="number" min="0" step="0.01" value={form.data.cost} onChange={set('cost')} /></Field>
        </div>
        <div className="grid grid-cols-2 gap-3">
            <Field label={translate("Useful life (months)")}><Input type="number" min="1" value={form.data.useful_life_months} onChange={set('useful_life_months')} /></Field>
            <Field label={translate("Condition")}><Select options={[{value: "Good", label: translate("Good", undefined, 'status')}, {value: "Fair", label: translate("Fair", undefined, 'status')}, {value: "Poor", label: translate("Poor", undefined, 'status')}]} value={form.data.item_condition} onChange={set('item_condition')} /></Field>
        </div>
        <div className="grid grid-cols-2 gap-3">
            <Field label={translate("Maintenance every (days)")}><Input type="number" min="1" value={form.data.maintenance_every_days} onChange={set('maintenance_every_days')} /></Field>
            <Field label={translate("Next maintenance")}><Input type="date" value={form.data.next_maintenance} onChange={set('next_maintenance')} /></Field>
        </div>
        {a.asset_id && <Field label={translate("Status")}><Select options={statuses} value={form.data.status} onChange={set('status')} /></Field>}
        <Field label={translate("Notes")}><Input maxLength={500} value={form.data.notes} onChange={set('notes')} /></Field>
        <div className="flex items-center gap-3">
            <Button disabled={form.processing}>{translate("Save")}</Button>
            <Link className={linkClass} href={base + query({ tab: 'register', id: a.asset_id })}>{translate("Cancel")}</Link>
        </div>
    </form>;
}

function IssueForm({ asset, employees }: { asset: Asset; employees: Option[] }) {
    const form = useForm({ employee_id: '', return_condition: 'Good', note: '' });
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(base + '/' + asset.asset_id + (asset.employee_id ? '/return' : '/issue'), { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return <form onSubmit={submit} className="space-y-3">
        <FormErrors errors={form.errors} />
        {asset.employee_id ? <>
            <p className="text-sm text-muted-foreground">{translate("Issued to")} {asset.holder}.</p>
            <Field label={translate("Condition when returned")}><Select options={[{value: "Good", label: translate("Good", undefined, 'status')}, {value: "Fair", label: translate("Fair", undefined, 'status')}, {value: "Poor", label: translate("Poor", undefined, 'status')}, {value: "Lost", label: translate("Lost", undefined, 'status')}]} value={form.data.return_condition} onChange={(e) => form.setData('return_condition', e.target.value)} /></Field>
            <Field label={translate("Note")}><Input maxLength={255} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
            <Button disabled={form.processing}>{translate("Record return")}</Button>
        </> : <>
            <Field label={translate("Employee")}><EmployeePicker required options={employees} value={form.data.employee_id} onChange={(id) => form.setData('employee_id', id)} /></Field>
            <Field label={translate("Note")}><Input maxLength={255} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} placeholder={translate("Uniform size, accessories included…")} /></Field>
            <Button disabled={form.processing}>{translate("Issue")}</Button>
            <p className="text-sm text-muted-foreground">{translate("The employee must return it before their Logistics clearance can be signed.")}</p>
        </>}
    </form>;
}

function ReportForm({ assetPick, priorities }: { assetPick: Option[]; priorities: string[] }) {
    const form = useForm({ asset_id: '', location: '', issue: '', priority: 'Medium', type: 'Repair' });
    return <form onSubmit={(e) => { e.preventDefault(); form.post(base + '/work-orders', { preserveScroll: true }); }} className="space-y-3">
        <FormErrors errors={form.errors} />
        <Field label={translate("Asset (if known)")}><Select blank={translate("No specific asset")} options={assetPick} value={form.data.asset_id} onChange={(e) => form.setData('asset_id', e.target.value)} /></Field>
        <Field label={translate("Location")}><Input maxLength={128} value={form.data.location} onChange={(e) => form.setData('location', e.target.value)} placeholder={translate("Room 305 bathroom, kitchen hood…")} /></Field>
        <Field label={translate("What is wrong?")}><textarea required className={control} rows={3} maxLength={500} value={form.data.issue} onChange={(e) => form.setData('issue', e.target.value)} /></Field>
        <Field label={translate("Priority")}><Select options={priorities} value={form.data.priority} onChange={(e) => form.setData('priority', e.target.value)} /></Field>
        <Button disabled={form.processing}>{translate("Send to maintenance")}</Button>
    </form>;
}

export default function Assets(props: Props) {
    const { tab, tabs, canManage, canReport, editing } = props;
    const title = 'Assets & Maintenance | ' + (tabs[tab] ?? '').replace(/ \(\d+\)$/, '');
    const register = tab === 'register' ? props.data as RegisterData : null;
    const asset = register?.view?.asset ?? null;
    const maintenance = tab === 'maintenance' ? props.data as MaintenanceData : null;

    let side = null;
    if (editing !== null) {
        side = <Panel title={editing.asset.asset_id ? 'Edit ' + editing.asset.asset_tag : translate("Register asset")}>
            <AssetForm key={editing.asset.asset_id ?? 'new'} editing={editing} statuses={props.statuses} />
        </Panel>;
    } else if (asset && canManage && asset.status !== 'Disposed') {
        side = <Panel title={asset.employee_id ? translate("Take back") : translate("Issue to an employee")}
            actions={<Link className={linkClass + ' text-sm'} href={base + query({ tab: 'register', edit: asset.asset_id })}>{translate("Edit asset")}</Link>}>
            <IssueForm key={asset.asset_id + (asset.employee_id ?? '')} asset={asset} employees={props.employees} />
        </Panel>;
    } else if (canReport) {
        side = <Panel title={translate("Report a problem")} actions={canManage && tab === 'register' ? <Link className={linkClass + ' text-sm'} href={base + '?tab=register&edit=new'}>{translate("+ Register asset")}</Link> : undefined}>
            <ReportForm assetPick={props.assetPick} priorities={props.priorities} />
        </Panel>;
    } else if (canManage) {
        side = <Button asChild><Link href={base + '?tab=register&edit=new'}>{translate("+ Register asset")}</Link></Button>;
    }

    return <AppLayout breadcrumbs={[{ title: translate("Assets & maintenance"), href: base }]}>
        <Head title={title} />
        <Page title={translate("Assets & maintenance")}>
            <FlashMessage />
            {/* The module tabs are in main's tab row above the page (components/shell). */}
            <div className="hr-split hr-split-form">
                <div className="min-w-0 space-y-4">
                    {register && (register.view ? <AssetView view={register.view} /> : <AssetList data={register} canManage={canManage} />)}
                    {maintenance && (maintenance.view ? <WorkOrderPanel view={maintenance.view} priorities={props.priorities} /> : maintenance.orders && <WorkOrderList orders={maintenance.orders} />)}
                    {tab === 'preventive' && <Preventive data={props.data as PreventiveData} />}
                </div>
                {side && <div>{side}</div>}
            </div>
        </Page>
    </AppLayout>;
}
