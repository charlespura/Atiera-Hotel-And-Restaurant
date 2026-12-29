import { t as translate } from '@/lib/i18n';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { DataTable, Field, FlashMessage, Page, Panel, Select, StatusBadge, linkClass, query } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { date, dateTime, money } from '@/lib/format';
import type { Amount } from '@/lib/format';
import { paging } from '@/lib/paged';
import type { Paged } from '@/lib/paged';

type Doc = {
    doc_type: string;
    doc_id: string;
    doc_no: string;
    doc_date: string;
    department_id: string | null;
    department_name?: string | null;
    about: string | null;
    amount: Amount;
    status: string;
    files?: number | string;
};
type ChainLink = { t: string; id: string; no: string; at: string; status: string; amount: Amount };
type FileRow = { attachment_id: string; title: string; original_name: string; file_size: number | string; uploaded_by_name: string; created_at: string; record_document_id: string | null };
type Props = {
    types: Record<string, string>;
    type: string;
    allDepartments: boolean;
    view: { doc: Doc; url: string; chain: ChainLink[]; files: FileRow[]; canViewRecords: boolean } | null;
    /** Not sent while one document is open. */
    docs: Paged<Doc> | null;
};

const base = '/log1/logistics/documents';

function AttachForm({ doc }: { doc: Doc }) {
    const form = useForm({ doc_type: doc.doc_type, doc_id: doc.doc_id, title: '', file: null as File | null, file_in_records: false });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const element = event.currentTarget;
        form.post(base, {
            forceFormData: true, preserveScroll: true,
            onSuccess: (page) => {
                if ((page.props.flash as { success?: string } | undefined)?.success) {
                    form.reset('title', 'file', 'file_in_records');
                    element.reset();
                }
            },
        });
    }

    return <form onSubmit={submit} className="space-y-3">
        <Field label={translate("Title")} error={form.errors.title}>
            <Input maxLength={200} placeholder={translate("Supplier quotation, delivery receipt, signed PO…")} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
        </Field>
        <Field label={translate("File (PDF, image or DOCX, up to 10 MB)")} error={form.errors.file}>
            <Input type="file" required accept=".pdf,.jpg,.jpeg,.png,.docx" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
        </Field>
        <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={form.data.file_in_records} onChange={(e) => form.setData('file_in_records', e.target.checked)} />
            {translate("Also file a copy in ADM Documents and records")}</label>
        <Button disabled={form.processing}>{translate("Attach")}</Button>
    </form>;
}

function DocumentView({ view, types }: { view: NonNullable<Props['view']>; types: Record<string, string> }) {
    const { doc, chain, files } = view;

    return <>
        <p><Link className={linkClass} href={base}>{translate("← All documents")}</Link></p>
        <div className="hr-split hr-split-form">
            <div className="min-w-0 space-y-4">
                <Panel title={<>{types[doc.doc_type]} {doc.doc_no} <StatusBadge status={doc.status} /></>} actions={<a className={linkClass} href={view.url}>{translate("Open the document")}</a>}>
                    <p className="text-sm">{doc.about}{doc.amount !== null ? ' · ' + money(doc.amount) : ''}  {translate("·")} {dateTime(doc.doc_date)}</p>
                    {chain.length > 0 && <>
                        <h3 className="font-semibold">{translate("From request to payment")}</h3>
                        <ol className="space-y-2 border-l pl-4 text-sm">
                            {chain.map((c) => {
                                const label = c.t === 'fin_vouchers' ? 'Payment voucher' : types[c.t];
                                const href = c.t === 'fin_vouchers' ? '/fin/financials/payables' + query({ voucher: c.id }) : base + query({ type: c.t, id: c.id });
                                const mine = c.id === doc.doc_id;
                                return <li key={c.t + c.id} className={mine ? 'font-semibold' : ''}>
                                    {label} <Link className={linkClass} href={href}>{c.no}</Link> <StatusBadge status={c.status} /> {c.amount !== null ? money(c.amount) : ''}
                                    <span className="block text-xs text-muted-foreground">{dateTime(c.at)}</span>
                                </li>;
                            })}
                        </ol>
                    </>}
                </Panel>
                <Panel title={translate("Attachments")}>
                    <DataTable label={translate("Attachments")} rows={files} rowKey={(f) => f.attachment_id} empty={translate("No files attached.")} columns={[
                        { label: translate("File"), cell: (f) => <><a className={linkClass} href={base + '/files/' + f.attachment_id}>{f.title}</a><br /><small className="text-muted-foreground">{f.original_name}  {translate("·")} {Math.round(Number(f.file_size) / 1024)} KB</small></> },
                        { label: translate("Uploaded"), cell: (f) => <>{f.uploaded_by_name}<br /><small className="text-muted-foreground">{dateTime(f.created_at)}</small></> },
                        { label: translate("ADM records"), cell: (f) => f.record_document_id ? (view.canViewRecords ? <Link className={linkClass} href={'/adm/administrative/records' + query({ id: f.record_document_id })}>{translate("Filed")}</Link> : 'Filed') : '—' },
                    ]} />
                </Panel>
            </div>
            <Panel title={translate("Attach a file")}><AttachForm key={doc.doc_type + doc.doc_id} doc={doc} /></Panel>
        </div>
    </>;
}

function Register({ docs, types, type, allDepartments }: Omit<Props, 'view' | 'docs'> & { docs: Paged<Doc> }) {
    // A search asks for the whole page again: an exact document number opens that document.
    const go = (values: { type: string; q: string }) => router.get(base + query(values), {}, { preserveState: true, preserveScroll: true, replace: true });
    const server = paging(base, docs, { type }, translate("Document number or description"), []);

    return <Panel title={<>{translate("Logistics documents")} <small className="font-normal text-muted-foreground">{allDepartments ? translate("All departments") : translate("Your department")}</small></>}>
        <DataTable label={translate("Logistics documents")} rows={docs.rows} rowKey={(d) => d.doc_type + d.doc_id} empty={translate("No documents match.")}
            server={server.search && { ...server, search: { ...server.search, onSearch: (q) => go({ type, q }) } }}
            filters={<Select aria-label={translate("Document type")} blank={translate("All documents")} options={Object.entries(types).map(([value, label]) => ({ value, label }))} value={type} onChange={(e) => go({ type: e.target.value, q: docs.q })} />}
            columns={[
            { label: translate("Document"), cell: (d) => <><Link className={linkClass} href={base + query({ type: d.doc_type, id: d.doc_id })}><strong>{d.doc_no}</strong></Link><br /><small className="text-muted-foreground">{types[d.doc_type]}  {translate("·")} {date(d.doc_date)}</small></> },
            { label: translate("Department"), cell: (d) => d.department_name ?? '—' },
            { label: translate("About"), cell: (d) => d.about },
            { label: translate("Amount"), numeric: true, cell: (d) => d.amount !== null ? money(d.amount) : '—' },
            { label: translate("Status"), cell: (d) => <StatusBadge status={d.status} /> },
            { label: translate("Files"), numeric: true, cell: (d) => Number(d.files ?? 0) },
        ]} />
    </Panel>;
}

export default function Documents(props: Props) {
    return <AppLayout breadcrumbs={[{ title: translate("Logistics documents"), href: base }]}>
        <Head title={props.view ? props.view.doc.doc_no : translate("Logistics documents")} />
        <Page title={translate("Logistics documents")}>
            <FlashMessage />
            {props.view ? <DocumentView view={props.view} types={props.types} /> : props.docs && <Register {...props} docs={props.docs} />}
        </Page>
    </AppLayout>;
}
