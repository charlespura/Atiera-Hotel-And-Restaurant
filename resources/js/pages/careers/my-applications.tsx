import { t as translate } from '@/lib/i18n';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import CareersLayout from '@/layouts/careers-layout';

type AppRow = { application_id: string; reference_no: string; stage: string; created_at: string; title: string; department_name: string | null };
type Doc = { document_id: string; doc_type: string; file_path: string | null; id_number: string | null; status: string; remarks: string | null };
type Offer = { offer_id: string; position_title: string | null; contract_name: string | null; salary_amount: number; start_date: string; expires_at: string; notes: string | null; status: string };
type Detail = { history: Array<{ to_stage: string; changed_at: string }>; interviews: Array<{ round: string; scheduled_at: string; mode: string; location_or_link: string | null; status: string }>; offer: Offer | null; documents: Doc[] };
type Props = { applications: AppRow[]; selected: AppRow | null; detail: Detail | null; requiredDocuments: Record<string, string> };
type Flash = { success?: string; info?: string; warning?: string; danger?: string };
const shown: Record<string, string> = { New: 'Received', Screening: 'Under review', Shortlisted: 'Shortlisted', Assessment: 'Assessment', Interview: 'Interview', Offer: 'Offer', Hired: 'Hired', Rejected: 'Not selected', Withdrawn: 'Withdrawn' };

function Action({ id, action, label, confirm }: { id: string; action: string; label: string; confirm?: boolean }) {
    const form = useForm({ application_id: id, action });
    return <form onSubmit={(e) => { e.preventDefault(); if (!confirm || window.confirm(label + '?')) form.post('/careers/my-applications', { preserveScroll: true }); }}>
        <button disabled={form.processing} className="rounded border px-3 py-2 text-sm">{label}</button>
    </form>;
}
function Requirement({ appId, doc, label }: { appId: string; doc: Doc; label: string }) {
    const form = useForm({ application_id: appId, action: 'upload_doc', doc_type: doc.doc_type, id_number: doc.id_number || '', file: null as File | null });
    return <form className="grid gap-2 rounded border p-3 sm:grid-cols-[1fr_1fr_auto]" encType="multipart/form-data" onSubmit={(e) => { e.preventDefault(); form.post('/careers/my-applications', { forceFormData: true, preserveScroll: true }); }}>
        <div><strong className="text-sm">{label}</strong><p className="text-xs text-muted-foreground">{doc.status}{doc.remarks ? ' · ' + doc.remarks : ''}</p>{doc.file_path && <a className="text-xs underline" href={'/careers/file?document=' + encodeURIComponent(doc.document_id)} target="_blank" rel="noreferrer">{translate("Open uploaded file")}</a>}</div>
        {['SSS', 'PhilHealth', 'PagIBIG', 'TIN'].includes(doc.doc_type) && <label className="grid gap-1 text-xs">{translate("ID number")}<input className="h-9 rounded border bg-background px-2 text-sm" value={form.data.id_number} onChange={(e) => form.setData('id_number', e.target.value)} /></label>}
        {doc.status !== 'Verified' && doc.status !== 'Waived' && <label className="grid gap-1 text-xs">{translate("PDF/JPG/PNG")}<input required type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={(e) => form.setData('file', e.target.files?.[0] || null)} /></label>}
        {doc.status !== 'Verified' && doc.status !== 'Waived' && <button disabled={form.processing || !form.data.file} className="self-end rounded bg-primary px-3 py-2 text-sm text-primary-foreground">{translate("Upload")}</button>}
    </form>;
}

export default function CareersMyApplications(props: Props) {
    const flash = usePage<{ flash?: Flash }>().props.flash;
    const app = props.selected;
    const detail = props.detail;
    const offer = detail?.offer;
    const withdrawable = app && !['Hired', 'Rejected', 'Withdrawn'].includes(app.stage);
    const accepted = offer?.status === 'Accepted';
    const stageIndex = (stage: string) => stage === 'Hired' ? 5 : stage === 'Offer' ? 3 : stage === 'Interview' ? 2 : ['Screening', 'Shortlisted', 'Assessment'].includes(stage) ? 1 : 0;
    const closed = !!app && ['Rejected', 'Withdrawn'].includes(app.stage);
    const currentStep = app ? closed ? Math.max(0, ...(detail?.history || []).map((item) => stageIndex(item.to_stage))) : app.stage === 'Offer' && accepted ? 4 : stageIndex(app.stage) : 0;
    return <>
        <Head title={translate("My applications")} />
        <main className="mx-auto max-w-7xl space-y-5 p-4 md:p-8">
            <header><p className="text-sm text-muted-foreground">{translate("Applicant account")}</p><h1 className="text-2xl font-semibold">{translate("My applications")}</h1></header>
            {(flash?.success || flash?.info || flash?.warning || flash?.danger) && <p role={flash?.danger ? 'alert' : 'status'} className="rounded border p-3 text-sm">{flash?.success || flash?.info || flash?.warning || flash?.danger}</p>}
            <div className="grid gap-5 lg:grid-cols-[300px_minmax(0,1fr)]">
                <aside className="space-y-2"><h2 className="font-medium">{translate("Submitted applications")}</h2>{props.applications.map((row) => <Link key={row.application_id} href={'/careers/my-applications?id=' + encodeURIComponent(row.application_id)} className={'block rounded-lg border p-3 ' + (app?.application_id === row.application_id ? 'border-primary bg-primary/5' : '')}><strong className="text-sm">{row.title}</strong><p className="mt-1 text-xs text-muted-foreground">{row.reference_no}  {translate("·")} {shown[row.stage] || row.stage}</p></Link>)}{props.applications.length === 0 && <div className="rounded border p-4 text-sm text-muted-foreground">{translate("No applications yet.")} <Link className="underline" href="/careers">{translate("Browse open roles")}</Link>.</div>}</aside>
                {app && detail ? <section className="space-y-4">
                    <article className="rounded-lg border p-5"><div className="flex flex-wrap items-start justify-between gap-3"><div><h2 className="text-xl font-semibold">{app.title}</h2><p className="mt-1 text-sm text-muted-foreground">{app.reference_no}  {translate("·")} {app.department_name || 'ATIERA'}  {translate("· Applied")} {app.created_at}</p></div><span className="rounded-full border px-3 py-1 text-sm">{shown[app.stage] || app.stage}</span></div>
                        <ol className="mt-5 grid gap-2 sm:grid-cols-3 lg:grid-cols-6">{['Applied', 'Review', 'Interview', 'Offer', 'Requirements', 'Hired'].map((step, i) => <li key={step} className={'rounded border p-2 text-center text-xs ' + (i <= currentStep ? 'border-primary bg-primary/5 font-medium' : 'text-muted-foreground')}>{step}</li>)}</ol>
                        {app.stage === 'Hired' && <p className="mt-4 rounded bg-emerald-50 p-3 text-sm dark:bg-emerald-950">{translate("Welcome to ATIERA. Check your email for the staff account setup link.")}</p>}
                        {withdrawable && <div className="mt-4"><Action id={app.application_id} action="withdraw" label={translate("Withdraw application")} confirm /></div>}
                    </article>
                    {detail.interviews.length > 0 && <article className="rounded-lg border p-5"><h2 className="font-semibold">{translate("Interviews")}</h2><div className="mt-3 space-y-2">{detail.interviews.map((item, i) => <div key={i} className="flex flex-wrap justify-between gap-2 border-t pt-2 text-sm"><span>{item.round}  {translate("·")} {item.mode}  {translate("·")} {item.location_or_link || translate("Details to follow")}</span><span>{item.scheduled_at}  {translate("·")} {item.status}</span></div>)}</div></article>}
                    {offer && <article className="space-y-3 rounded-lg border p-5"><h2 className="font-semibold">{translate("Job offer ·")} {offer.status}</h2><dl className="grid gap-2 text-sm sm:grid-cols-2"><div><dt className="text-muted-foreground">{translate("Position")}</dt><dd>{offer.position_title}</dd></div><div><dt className="text-muted-foreground">{translate("Employment")}</dt><dd>{offer.contract_name}</dd></div><div><dt className="text-muted-foreground">{translate("Monthly salary")}</dt><dd>{new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(offer.salary_amount)}</dd></div><div><dt className="text-muted-foreground">{translate("Start date / answer by")}</dt><dd>{offer.start_date} / {offer.expires_at}</dd></div></dl>{offer.notes && <p className="whitespace-pre-wrap text-sm">{offer.notes}</p>}
                        {offer.status === 'Sent' && <div className="flex gap-2"><Action id={app.application_id} action="accept_offer" label={translate("Accept offer")} confirm /><Action id={app.application_id} action="decline_offer" label={translate("Decline offer")} confirm /></div>}
                    </article>}
                    {accepted && <article id="requirements" className="space-y-3 rounded-lg border p-5"><h2 className="font-semibold">{translate("Pre-employment requirements")}</h2><p className="text-sm text-muted-foreground">{translate("Upload each requested item. ID numbers are encrypted when stored.")}</p>{detail.documents.map((doc) => <Requirement key={doc.document_id} appId={app.application_id} doc={doc} label={props.requiredDocuments[doc.doc_type] || doc.doc_type} />)}</article>}
                    <article className="rounded-lg border p-5"><h2 className="font-semibold">{translate("Application progress")}</h2><ol className="mt-3 space-y-2">{detail.history.map((item, i) => <li key={i} className="flex justify-between gap-2 border-t pt-2 text-sm"><span>{shown[item.to_stage] || item.to_stage}</span><time className="text-muted-foreground">{item.changed_at}</time></li>)}</ol></article>
                </section> : <div className="rounded-lg border p-8 text-center text-sm text-muted-foreground">{translate("Select an application to see its progress.")}</div>}
            </div>
        </main>
    </>;
}
CareersMyApplications.layout = (page: ReactNode) => <CareersLayout>{page}</CareersLayout>;
