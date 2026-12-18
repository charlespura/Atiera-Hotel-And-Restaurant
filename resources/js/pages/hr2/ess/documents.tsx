import { tk, t as translate  } from '@/lib/i18n';
import { DataTable } from '@/components/erp';
import { Head, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { PayslipDetail } from './payslips';
import type { Payslip } from './payslips';

type DocumentRow = {
    request_id: string; employee_id: string; department_id: string | null; doc_type: string; purpose: string;
    include_salary: number; tax_year: number | null; period_id: string | null; period_name: string | null;
    status: string; note: string | null; created_at: string; name?: string; department_name?: string | null;
    verification_code?: string | null; processed_at?: string | null; file_path?: string | null;
};
type Props = {
    me: { employee_id: string | null };
    canRequest: boolean; canManage: boolean;
    mine: DocumentRow[]; queue: DocumentRow[];
    periods: Array<{ period_id: string; name: string }>;
    view: DocumentRow | null; viewData: Record<string, any> | null;
};
const labels: Record<string, string> = { COE: tk('Certificate of Employment'), BIR2316: tk('BIR Form 2316'), PayslipCopy: tk('Payslip copy') };
const date = (value: string | null | undefined, options?: Intl.DateTimeFormatOptions) => value ? new Date(value + (value.length === 10 ? 'T12:00:00' : '')).toLocaleDateString(undefined, options) : '\u2014';
const money = (value: number | string) => '\u20b1' + Number(value || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const detail = (row: DocumentRow) => translate(labels[row.doc_type]) + (row.doc_type === 'BIR2316' ? '  -  ' + row.tax_year : row.doc_type === 'PayslipCopy' ? '  -  ' + (row.period_name || '') : row.doc_type === 'COE' && row.include_salary ? '  -  with salary' : '');

function RequestForm({ periods }: { periods: Props['periods'] }) {
    const form = useForm({ action: 'request', doc_type: '', purpose: '', tax_year: String(new Date().getFullYear() - 1), period_id: '', include_salary: false });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post('/hr2/ess/documents');
    }
    return <form onSubmit={submit} className="hr-card space-y-4">
        <h2 className="font-semibold">{translate("Request a document")}</h2>
        <label className="block space-y-1 text-sm"><span>{translate("Document")}</span><select required className="w-full rounded border bg-background p-2" value={form.data.doc_type} onChange={(e) => form.setData('doc_type', e.target.value)}><option value="">{translate("Choose a document")}</option>{Object.entries(labels).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
        <label className="block space-y-1 text-sm"><span>{translate("Purpose")}</span><input required maxLength={255} className="w-full rounded border bg-background p-2" placeholder={translate("For example: bank loan, visa application")} value={form.data.purpose} onChange={(e) => form.setData('purpose', e.target.value)} /></label>
        {form.data.doc_type === 'COE' && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.include_salary} onChange={(e) => form.setData('include_salary', e.target.checked)} />{translate("Show my monthly salary on the COE")}</label>}
        {form.data.doc_type === 'BIR2316' && <label className="block space-y-1 text-sm"><span>{translate("Tax year")}</span><select className="w-full rounded border bg-background p-2" value={form.data.tax_year} onChange={(e) => form.setData('tax_year', e.target.value)}>{[new Date().getFullYear() - 1, new Date().getFullYear()].map((year) => <option key={year}>{year}</option>)}</select></label>}
        {form.data.doc_type === 'PayslipCopy' && <label className="block space-y-1 text-sm"><span>{translate("Payroll period")}</span><select className="w-full rounded border bg-background p-2" value={form.data.period_id} onChange={(e) => form.setData('period_id', e.target.value)}><option value="">{periods.length ? translate("Choose a period") : translate("No released payslips yet")}</option>{periods.map((p) => <option key={p.period_id} value={p.period_id}>{p.name}</option>)}</select></label>}
        <p className="text-xs text-muted-foreground">{translate("HR issues COE and payslip copies with a verification code. BIR 2316 is uploaded by HR as the signed form.")}</p>
        <button disabled={form.processing} className="rounded bg-primary px-4 py-2 text-sm text-primary-foreground">{translate("Send request")}</button>
    </form>;
}

function IssueForm({ row }: { row: DocumentRow }) {
    const form = useForm<{ request_id: string; action: string; note: string; file: File | null }>({ request_id: row.request_id, action: '', note: '', file: null });
    function send(action: string) {
        form.setData('action', action);
        form.transform((data) => ({ ...data, action }));
        form.post('/hr2/ess/documents', { forceFormData: row.doc_type === 'BIR2316' });
    }
    return <form className="space-y-2" onSubmit={(e) => { e.preventDefault(); send('issue'); }}>
        <input type="hidden" name="request_id" value={row.request_id} />
        {row.doc_type === 'BIR2316' && <input type="file" accept=".pdf,application/pdf" aria-label={translate("Signed BIR 2316 PDF")} onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />}
        <input className="w-full rounded border bg-background p-2 text-sm" maxLength={500} placeholder={translate("Note (needed to reject)")} aria-label={translate("Note")} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
        <div className="flex gap-2"><button disabled={form.processing} className="rounded border px-2 py-1 text-xs">{row.doc_type === 'BIR2316' ? translate("Upload and issue") : translate("Issue")}</button><button type="button" disabled={form.processing} className="rounded border px-2 py-1 text-xs" onClick={() => send('reject')}>{translate("Reject")}</button></div>
        {form.errors.file && <p className="text-xs text-destructive">{form.errors.file}</p>}
    </form>;
}

function MineActions({ row }: { row: DocumentRow }) {
    const form = useForm({ request_id: row.request_id, action: 'cancel' });
    return <>{row.status === 'Ready' && row.doc_type === 'BIR2316' && <a className="underline" href={'/hr2/ess/documents?download=' + encodeURIComponent(row.request_id)} target="_blank" rel="noreferrer">{translate("Download")}</a>}
        {row.status === 'Ready' && row.doc_type !== 'BIR2316' && <a className="underline" href={'/hr2/ess/documents?view=' + encodeURIComponent(row.request_id)}>{translate("View / print")}</a>}
        {row.status === 'Pending' && <form onSubmit={(e) => { e.preventDefault(); form.post('/hr2/ess/documents'); }}><button className="text-sm underline">{translate("Cancel")}</button></form>}
    </>;
}

function DocumentView({ row, data }: { row: DocumentRow; data: Record<string, any> | null }) {
    if (row.doc_type === 'COE') return <article className="mx-auto max-w-3xl space-y-6 rounded-lg border bg-card p-8 text-base leading-8 print:border-0">
        <p className="text-center"><strong>ATIERA Hotel &amp; Restaurant</strong></p><h2 className="text-center text-xl font-semibold tracking-widest">{translate("CERTIFICATE OF EMPLOYMENT")}</h2>
        <p>{translate("This is to certify that")} <strong>{data?.full_name}</strong> {data?.end_date ? translate("was") : translate("is")}  {translate("employed by ATIERA Hotel & Restaurant as")} <strong>{data?.position}</strong>  {translate("in the")} {data?.department}  {translate("department from")} <strong>{date(data?.hire_date, { month: 'long', day: 'numeric', year: 'numeric' })}</strong> {data?.end_date ? 'to ' + date(data.end_date, { month: 'long', day: 'numeric', year: 'numeric' }) : translate("up to the present")}.</p>
        {data?.salary !== null && data?.salary !== undefined && <p>{translate("The employee's current basic salary is")} <strong>{money(data.salary)}</strong>  {translate("a month.")}</p>}
        <p>{translate("This certification is issued upon the request of the employee for")} {data?.purpose || translate("whatever legal purpose it may serve")}.</p><p>{translate("Issued on")} {date(data?.issued_on, { month: 'long', day: 'numeric', year: 'numeric' })}.</p>
        <p className="pt-8">______________________________<br />{data?.issued_by}<br />{translate("Human Resources Department")}</p>
        <VerifyLine row={row} />
    </article>;
    if (!data) return <p className="rounded border p-4">{translate("This payslip is no longer available.")}</p>;
    return <div className="mx-auto max-w-4xl space-y-4"><PayslipDetail p={data as unknown as Payslip} /><article className="hr-card print:border-0"><strong>{translate("Certified true copy")}</strong>  {translate("of the payslip issued")} {date(row.processed_at)}.<VerifyLine row={row} /></article></div>;
}

function VerifyLine({ row }: { row: DocumentRow }) {
    return <p className="mt-7 text-xs text-muted-foreground">{translate("Verification code")} <strong>{row.verification_code}</strong>   {translate("- check at")} <a className="underline" href="/verify/document.php">{translate("/verify/document.php")}</a></p>;
}

export default function Documents({ canRequest, canManage, mine, queue, periods, view, viewData }: Props) {
    return <><Head title={view ? translate(labels[view.doc_type]) : translate("Documents")} /><div className="space-y-6">
        {view ? <><div className="print:hidden"><a className="underline" href="/hr2/ess/documents">  {translate("- Documents")}</a>  -  <button className="underline" onClick={() => window.print()}>{translate("Print / save as PDF")}</button></div><DocumentView row={view} data={viewData} /></> : <div className="hr-split hr-split-form">
            <div className="space-y-5">
                {canManage && <section className="overflow-hidden rounded-lg border bg-card"><header className="border-b p-4"><h2 className="font-semibold">{translate("Requests to issue")} <small className="text-muted-foreground">{queue.length}  {translate("pending")}</small></h2></header><DataTable<DocumentRow> label={translate("Requests to issue")} rows={queue} rowKey={(row) => row.request_id} empty={translate("No document requests waiting.")} columns={[
                    { label: translate("Employee"), sort: (row) => row.name, cell: (row) => <><strong>{row.name}</strong><p className="text-xs text-muted-foreground">{row.department_name || ''}</p></> },
                    { label: translate("Document"), sort: (row) => detail(row), cell: (row) => detail(row) },
                    { label: translate("Purpose"), cell: (row) => row.purpose },
                    { label: translate("Requested"), sort: (row) => row.created_at, cell: (row) => date(row.created_at) },
                    { label: translate("Issue"), cell: (row) => <IssueForm row={row} /> },
                ]} /></section>}
                {canRequest && <section className="overflow-hidden rounded-lg border bg-card"><header className="border-b p-4"><h2 className="font-semibold">{translate("My document requests")}</h2></header><DataTable<DocumentRow> label={translate("My document requests")} rows={mine} rowKey={(row) => row.request_id} empty={translate("No requests yet.")} columns={[
                    { label: translate("Document"), sort: (row) => detail(row), cell: (row) => detail(row) },
                    { label: translate("Purpose"), sort: (row) => row.purpose, cell: (row) => <>{row.purpose}{row.note && <p className="text-xs text-muted-foreground">{translate("HR:")} {row.note}</p>}</> },
                    { label: translate("Requested"), sort: (row) => row.created_at, cell: (row) => date(row.created_at) },
                    { label: translate("Status"), cell: (row) => <span className="rounded border px-2 py-1 text-xs">{row.status}</span> },
                    { label: '', cell: (row) => <MineActions row={row} /> },
                ]} /></section>}
            </div>
            {canRequest && <RequestForm periods={periods} />}
        </div>}
    </div></>;
}
Documents.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;