import { t as translate } from '@/lib/i18n';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { DataTable, Details, Field, FlashMessage, FormErrors, Page, Panel, Pills, Select, Stat, Stats, StatusBadge, linkClass, query } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { date, dateTime, money } from '@/lib/format';
import type { Amount } from '@/lib/format';
import { formText } from '@/lib/form-post';

type Rating = { deliveries: number | string; on_time: number | string; quality: number | string } | null;
type Supplier = {
    supplier_id: string;
    code: string;
    name: string;
    category: string;
    contact_person: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    tin: string | null;
    vat_registered: number | string;
    ewt_rate: number | string;
    payment_terms_days: number | string;
    status: string;
    status_note: string | null;
    reviewed_at: string | null;
    reviewer?: string | null;
    po_count?: number | string;
    purchased?: Amount;
    rating?: Rating;
};
type Detail = {
    orders: { po_id: string; po_no: string; order_date: string; total: Amount; status: string }[];
    bills: { bill_id: string; bill_no: string; supplier_invoice_no: string; due_date: string; gross_amount: Amount; status: string }[];
    contracts: { matter_id: string; type: string; title: string; reference_no: string | null; end_date: string | null; status: string }[];
    openBills: number;
    rating: Rating;
    canViewBills: boolean;
    canViewLegal: boolean;
};
type Props = {
    today: string;
    canManage: boolean;
    view: Supplier | null;
    detail: Detail | null;
    editing: Supplier | [] | null;
    status: string;
    q: string;
    suppliers: Supplier[];
    counts: Record<string, number>;
    statuses: string[];
    ewt: Record<string, string>;
    categories: string[];
    canManageTypes: boolean;
};

const base = '/log1/logistics/suppliers';
const ewtKey = (rate: number | string) => Number(rate).toFixed(4);
const performance = (r: Rating) => r ? Math.round(Number(r.on_time)) + '% on time · ' + Number(r.quality).toFixed(1) + '/5' : null;

function SupplierView({ view, detail, today, canManage, ewt }: { view: Supplier; detail: Detail; today: string; canManage: boolean; ewt: Record<string, string> }) {
    const r = detail.rating;
    const contact = [view.contact_person, view.phone, view.email].filter(Boolean).join(' · ');

    return <>
        <p><Link className={linkClass} href={base}>{translate("← All suppliers")}</Link></p>
        <Panel title={<>{view.name} <StatusBadge status={view.status} /></>} actions={canManage ? <Link className={linkClass} href={base + query({ edit: view.supplier_id })}>{translate("Edit details")}</Link> : null}>
            <Stats>
                <Stat label={translate("Deliveries")} value={Number(r?.deliveries ?? 0)} />
                <Stat label={translate("On time")} value={r ? Math.round(Number(r.on_time)) + '%' : '—'} />
                <Stat label={translate("Quality")} value={r ? Number(r.quality).toFixed(1) + ' / 5' : '—'} detail={translate("From receiving reports")} />
                <Stat label={translate("Unpaid bills")} value={money(detail.openBills)} />
            </Stats>
            <Details items={[
                ['Code', view.code],
                ['Category', view.category],
                ['Contact', contact || '—'],
                ['Address', view.address ?? '—'],
                ['TIN', <>{view.tin ?? translate("Not given")}  {translate("·")} {Number(view.vat_registered) ? translate("VAT-registered") : translate("Non-VAT")}  {translate("· EWT")} {ewt[ewtKey(view.ewt_rate)] ?? Number(view.ewt_rate) * 100 + '%'}</>],
                ['Payment terms', Number(view.payment_terms_days) + ' days'],
                ...(view.status_note || view.reviewed_at ? [['Last review', <>{view.status_note ?? ''} <small className="text-muted-foreground">{view.reviewer ?? ''}  {translate("·")} {dateTime(view.reviewed_at)}</small></>] as [string, ReactNode]] : []),
            ]} />
        </Panel>
        <Panel title={<>{translate("Contracts and permits")} <small className="font-normal text-muted-foreground">{translate("From ADM Legal")}</small></>}>
            <DataTable label={translate("Contracts and permits")} rows={detail.contracts} rowKey={(c) => c.matter_id} empty={translate("No contract on file. The Administrative office records supplier contracts in ADM Legal.")} columns={[
                { label: translate("Title"), cell: (c) => detail.canViewLegal ? <a className={linkClass} href={'/adm/administrative/legal?id=' + encodeURIComponent(c.matter_id)}>{c.title}</a> : c.title },
                { label: translate("Type"), cell: (c) => c.type },
                { label: translate("Reference"), cell: (c) => c.reference_no ?? '—' },
                { label: translate("Ends"), cell: (c) => <>{date(c.end_date)} {c.end_date && c.end_date < today && c.status === 'Open' && <StatusBadge status="Expired" />}</> },
                { label: translate("Status"), cell: (c) => <StatusBadge status={c.status} /> },
            ]} />
        </Panel>
        <Panel title={translate("Purchase orders and bills")}>
            <div className="grid gap-4 xl:grid-cols-2">
                <DataTable label={translate("Purchase orders")} rows={detail.orders} rowKey={(o) => o.po_id} empty={translate("No purchase orders yet.")} columns={[
                    { label: translate("PO"), cell: (o) => <a className={linkClass} href={'/log1/logistics/orders.php?id=' + encodeURIComponent(o.po_id)}>{o.po_no}</a> },
                    { label: translate("Date"), cell: (o) => date(o.order_date) },
                    { label: translate("Total"), numeric: true, cell: (o) => money(o.total) },
                    { label: translate("Status"), cell: (o) => <StatusBadge status={o.status} /> },
                ]} />
                <DataTable label={translate("Bills")} rows={detail.bills} rowKey={(b) => b.bill_id} empty={translate("No bills yet.")} columns={[
                    { label: translate("Bill"), cell: (b) => <>{detail.canViewBills ? <Link className={linkClass} href={'/fin/financials/payables' + query({ tab: 'bills', id: b.bill_id })}>{b.bill_no}</Link> : b.bill_no}<br /><small className="text-muted-foreground">{translate("Invoice")} {b.supplier_invoice_no}</small></> },
                    { label: translate("Due"), cell: (b) => date(b.due_date) },
                    { label: translate("Amount"), numeric: true, cell: (b) => money(b.gross_amount) },
                    { label: translate("Status"), cell: (b) => <StatusBadge status={b.status === 'Open' ? 'Unpaid' : b.status} /> },
                ]} />
            </div>
        </Panel>
    </>;
}

function SupplierList({ suppliers, status, q, counts, statuses }: Pick<Props, 'suppliers' | 'status' | 'q' | 'counts' | 'statuses'>) {
    const total = Object.values(counts).reduce((sum, n) => sum + Number(n), 0);
    function search(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const text = formText(new FormData(event.currentTarget), 'q');
        router.get(base + query({ status, q: text }), {}, { preserveState: true });
    }

    return <Panel title={<>{translate("Suppliers")} <small className="font-normal text-muted-foreground">{translate("Only accredited suppliers can receive purchase orders")}</small></>}>
        <div className="flex flex-wrap items-center justify-between gap-3">
            <Pills label={translate("Supplier status")} current={status} items={[
                { value: '', label: translate("All"), count: total, href: base + query({ q }) },
                ...statuses.map((s) => ({ value: s, label: s, count: Number(counts[s] ?? 0), href: base + query({ status: s, q }) })),
            ]} />
            <form onSubmit={search} role="search"><Input type="search" name="q" defaultValue={q} placeholder={translate("Search name, code, contact or TIN")} aria-label={translate("Search suppliers")} className="w-72" /></form>
        </div>
        <DataTable label={translate("Suppliers")} rows={suppliers} rowKey={(s) => s.supplier_id} empty={q !== '' || status !== '' ? translate("No supplier matches.") : translate("No suppliers yet.")} columns={[
            { label: translate("Supplier"), cell: (s) => <><Link className={linkClass} href={base + query({ id: s.supplier_id })}><strong>{s.name}</strong></Link><br /><small className="text-muted-foreground">{s.code}  {translate("·")} {Number(s.payment_terms_days)}  {translate("days")}</small></> },
            { label: translate("Category"), cell: (s) => s.category },
            { label: translate("Contact"), cell: (s) => <>{s.contact_person ?? '—'}<br /><small className="text-muted-foreground">{s.phone ?? ''}</small></> },
            { label: translate("Performance"), cell: (s) => performance(s.rating ?? null) ?? <span className="text-muted-foreground">{translate("No deliveries yet")}</span> },
            { label: translate("Purchased"), numeric: true, cell: (s) => <>{money(s.purchased)}<br /><small className="text-muted-foreground">{Number(s.po_count)}  {translate("PO")}</small></> },
            { label: translate("Status"), cell: (s) => <StatusBadge status={s.status} /> },
        ]} />
    </Panel>;
}

function SupplierForm({ supplier, categories, ewt, canManageTypes }: { supplier: Supplier | null; categories: string[]; ewt: Record<string, string>; canManageTypes: boolean }) {
    const s = supplier;
    const form = useForm({
        supplier_id: s?.supplier_id ?? '',
        name: s?.name ?? '',
        category: s?.category ?? (categories.includes('Food & beverage') ? 'Food & beverage' : categories[0] ?? ''),
        contact_person: s?.contact_person ?? '',
        phone: s?.phone ?? '',
        email: s?.email ?? '',
        address: s?.address ?? '',
        tin: s?.tin ?? '',
        vat_registered: String(Number(s?.vat_registered ?? 1)),
        ewt_rate: ewtKey(s?.ewt_rate ?? 0.01),
        payment_terms_days: String(s?.payment_terms_days ?? 30),
    });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }

    return <form onSubmit={submit} className="space-y-3">
        <FormErrors errors={form.errors} />
        <Field label={translate("Name")}><Input required maxLength={160} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
        <Field label={<>{translate("Category")}{canManageTypes && <>  {translate("·")} <a className={linkClass} href="/log1/logistics/supplier-categories">{translate("Manage types")}</a></>}</>}>
            <Select options={categories} value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} />
        </Field>
        <Field label={translate("Contact person")}><Input maxLength={128} value={form.data.contact_person} onChange={(e) => form.setData('contact_person', e.target.value)} /></Field>
        <div className="grid grid-cols-2 gap-3">
            <Field label={translate("Phone")}><Input maxLength={40} value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} /></Field>
            <Field label={translate("Email")}><Input type="email" maxLength={128} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /></Field>
        </div>
        <Field label={translate("Address")}><Input maxLength={255} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} /></Field>
        <Field label={translate("TIN (from BIR 2303)")}><Input maxLength={20} placeholder="000-000-000-000" value={form.data.tin} onChange={(e) => form.setData('tin', e.target.value)} /></Field>
        <div className="grid grid-cols-2 gap-3">
            <Field label={translate("VAT")}><Select options={[{ value: '1', label: translate("VAT-registered (12%)") }, { value: '0', label: translate("Non-VAT") }]} value={form.data.vat_registered} onChange={(e) => form.setData('vat_registered', e.target.value)} /></Field>
            <Field label={translate("Withholding (EWT)")}><Select options={Object.entries(ewt).map(([value, label]) => ({ value, label }))} value={form.data.ewt_rate} onChange={(e) => form.setData('ewt_rate', e.target.value)} /></Field>
        </div>
        <Field label={translate("Payment terms (days)")}><Input type="number" min="0" max="180" value={form.data.payment_terms_days} onChange={(e) => form.setData('payment_terms_days', e.target.value)} /></Field>
        <div className="flex items-center gap-3">
            <Button disabled={form.processing}>{translate("Save supplier")}</Button>
            <Link className={linkClass} href={base + query({ id: s?.supplier_id })}>{translate("Cancel")}</Link>
        </div>
    </form>;
}

function ReviewForm({ view, statuses }: { view: Supplier; statuses: string[] }) {
    const form = useForm({ status: view.status, status_note: '' });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/' + view.supplier_id + '/review', { preserveScroll: true, onSuccess: () => form.reset('status_note') });
    }

    return <form onSubmit={submit} className="space-y-3">
        <FormErrors errors={form.errors} />
        <Field label={translate("Status")}><Select options={statuses} value={form.data.status} onChange={(e) => form.setData('status', e.target.value)} /></Field>
        <Field label={translate("Note")}>
            <textarea className="hr-input min-h-20 w-full" rows={3} maxLength={500} placeholder={translate("Documents checked (BIR 2303, business permit), or why blacklisted")}
                value={form.data.status_note} onChange={(e) => form.setData('status_note', e.target.value)} />
        </Field>
        <p className="text-sm text-muted-foreground">{translate("Accredit after checking the BIR 2303, business permit and a sample price list. Blacklisted suppliers cannot be picked again.")}</p>
        <Button disabled={form.processing}>{translate("Save status")}</Button>
    </form>;
}

export default function Suppliers(props: Props) {
    const { view, detail, editing, canManage } = props;
    const supplier = editing && !Array.isArray(editing) ? editing : null;

    return <AppLayout breadcrumbs={[{ title: translate("Suppliers"), href: base }]}>
        <Head title={translate("Suppliers")} />
        <Page title={translate("Suppliers")}>
            <FlashMessage />
            <div className="hr-split hr-split-form">
                <div className="min-w-0 space-y-4">
                    {view && detail ? <SupplierView view={view} detail={detail} today={props.today} canManage={canManage} ewt={props.ewt} />
                        : <SupplierList suppliers={props.suppliers} status={props.status} q={props.q} counts={props.counts} statuses={props.statuses} />}
                </div>
                {editing !== null ? <Panel title={supplier ? translate("Edit supplier") : translate("New supplier")}>
                    <SupplierForm key={supplier?.supplier_id ?? 'new'} supplier={supplier} categories={props.categories} ewt={props.ewt} canManageTypes={props.canManageTypes} />
                </Panel> : view && canManage ? <Panel title={translate("Accreditation")}><ReviewForm key={view.supplier_id + view.status} view={view} statuses={props.statuses} /></Panel>
                    : <Panel title={translate("How suppliers work")}>
                        <ol className="hr-timeline">
                            <li>{translate("Procurement adds the supplier with its TIN, VAT status and payment terms.")}</li>
                            <li>{translate("After checking documents, Procurement accredits it. Only accredited suppliers get purchase orders.")}</li>
                            <li>{translate("Each delivery is rated on time and quality when it is received.")}</li>
                            <li>{translate("The Administrative office keeps the supplier's contract in ADM Legal; it shows here.")}</li>
                        </ol>
                        {canManage && <Button asChild><Link href={base + '?edit=new'}>{translate("+ New supplier")}</Link></Button>}
                    </Panel>}
            </div>
        </Page>
    </AppLayout>;
}
