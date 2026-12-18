import { t as translate } from '@/lib/i18n';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import CareersLayout from '@/layouts/careers-layout';

type Applicant = { first_name: string; last_name: string; email: string; phone: string | null; dob: string | null; gender: string | null; address: string | null };
type Job = { posting_id: string; title: string; department_name: string | null; location: string | null; contract_name: string | null; description: string; qualifications: string };
type Question = { q: string; type?: string; knockout?: string | null };
type Props = { posting: Job; questions: Question[]; applicant: Applicant; savedAnswers: Record<string, string>; hasSavedResume: boolean; hasSavedCover: boolean; savedResumeName: string | null; savedCoverName: string | null; savedCoverText: string | null };

export default function CareersApply(props: Props) {
    const flash = usePage<{ flash?: { danger?: string; warning?: string } }>().props.flash;
    const form = useForm({ posting_id: props.posting.posting_id, quick: false, phone: props.applicant.phone || '', dob: props.applicant.dob || '', gender: props.applicant.gender || '', address: props.applicant.address || '',
        resume_source: props.hasSavedResume ? 'saved' : 'new', resume: null as File | null, cover_source: props.hasSavedCover ? 'saved' : 'none',
        cover_file: null as File | null, cover_letter: props.savedCoverText || '', answers: props.savedAnswers, remember: true });
    return <>
        <Head title={'Apply: ' + props.posting.title} />
        <main className="mx-auto max-w-5xl space-y-5 p-4 md:p-8">
            <p className="text-sm"><Link className="underline" href={'/careers?id=' + encodeURIComponent(props.posting.posting_id)}>{translate("← Back to jobs")}</Link></p>
            <header><p className="text-sm text-muted-foreground">{translate("Application for")} {props.posting.department_name || 'ATIERA'}</p><h1 className="text-2xl font-semibold">{props.posting.title}</h1></header>
            {(flash?.danger || flash?.warning) && <p role="alert" className="rounded border border-destructive p-3 text-sm">{flash.danger || flash.warning}</p>}
            <form className="space-y-5" encType="multipart/form-data" onSubmit={(event) => { event.preventDefault(); form.post('/careers/apply', { forceFormData: true }); }}>
                <section className="rounded-lg border p-5"><h2 className="font-semibold">{translate("Your details")}</h2><div className="mt-3 grid gap-3 sm:grid-cols-2">
                    <label className="grid gap-1 text-sm">{translate("Name")}<input disabled className="h-10 rounded border bg-muted px-3" value={props.applicant.first_name + ' ' + props.applicant.last_name} /></label>
                    <label className="grid gap-1 text-sm">{translate("Email")}<input disabled className="h-10 rounded border bg-muted px-3" value={props.applicant.email} /></label>
                    <label className="grid gap-1 text-sm">{translate("Mobile number")}<input maxLength={32} className="h-10 rounded border bg-background px-3" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} /></label>
                    <label className="grid gap-1 text-sm">{translate("Date of birth")}<input type="date" className="h-10 rounded border bg-background px-3" value={form.data.dob} onChange={(e) => form.setData('dob', e.target.value)} /></label>
                    <label className="grid gap-1 text-sm">{translate("Gender")}<select className="h-10 rounded border bg-background px-3" value={form.data.gender} onChange={(e) => form.setData('gender', e.target.value)}><option value="">{translate("Prefer not to say")}</option><option>{translate("Male")}</option><option>{translate("Female")}</option></select></label>
                    <label className="grid gap-1 text-sm sm:col-span-2">{translate("Home address")}<textarea maxLength={500} rows={2} className="rounded border bg-background p-3" value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} /></label>
                </div></section>
                <section className="rounded-lg border p-5"><h2 className="font-semibold">{translate("Resume")}</h2>
                    {props.hasSavedResume && <label className="mt-3 flex gap-2 text-sm"><input type="radio" checked={form.data.resume_source === 'saved'} onChange={() => form.setData('resume_source', 'saved')} /><span>{translate("Use saved resume:")} {props.savedResumeName || translate("Resume")}  {translate("·")} <a className="underline" href="/careers/file?saved=resume" target="_blank" rel="noreferrer">{translate("Open")}</a></span></label>}
                    <label className="mt-2 flex gap-2 text-sm"><input type="radio" checked={form.data.resume_source === 'new'} onChange={() => form.setData('resume_source', 'new')} /><span>{translate("Upload a resume")}</span></label>
                    {form.data.resume_source === 'new' && <label className="mt-3 grid gap-1 text-sm">{translate("PDF or DOCX, up to 5 MB")}<input type="file" required={!props.hasSavedResume || form.data.resume_source === 'new'} accept=".pdf,.docx" onChange={(e) => form.setData('resume', e.target.files?.[0] || null)} /></label>}
                </section>
                <section className="rounded-lg border p-5"><h2 className="font-semibold">{translate("Cover letter (optional)")}</h2><label className="mt-3 grid gap-1 text-sm">{translate("Write a cover letter")}<textarea maxLength={5000} rows={5} className="rounded border bg-background p-3" value={form.data.cover_letter} onChange={(e) => form.setData('cover_letter', e.target.value)} /></label>
                    <div className="mt-3 flex flex-wrap gap-4 text-sm"><label className="flex gap-2"><input type="radio" checked={form.data.cover_source === 'none'} onChange={() => form.setData('cover_source', 'none')} />{translate("No file")}</label>
                        {props.hasSavedCover && <label className="flex gap-2"><input type="radio" checked={form.data.cover_source === 'saved'} onChange={() => form.setData('cover_source', 'saved')} />{translate("Use saved file:")} {props.savedCoverName}</label>}
                        <label className="flex gap-2"><input type="radio" checked={form.data.cover_source === 'new'} onChange={() => form.setData('cover_source', 'new')} />{translate("Upload a file")}</label></div>
                    {form.data.cover_source === 'new' && <label className="mt-3 grid gap-1 text-sm">{translate("PDF or DOCX, up to 5 MB")}<input type="file" accept=".pdf,.docx" onChange={(e) => form.setData('cover_file', e.target.files?.[0] || null)} /></label>}
                </section>
                {props.questions.length > 0 && <section className="space-y-4 rounded-lg border p-5"><h2 className="font-semibold">{translate("Screening questions")}</h2>{props.questions.map((question) => <label key={question.q} className="grid gap-1 text-sm"><span>{question.q}</span>{question.type === 'yesno' ? <select required className="h-10 rounded border bg-background px-3" value={form.data.answers[question.q] || ''} onChange={(e) => form.setData('answers', { ...form.data.answers, [question.q]: e.target.value })}><option value="">{translate("Choose")}</option><option>{translate("Yes")}</option><option>{translate("No")}</option></select> : <input required maxLength={1000} className="h-10 rounded border bg-background px-3" value={form.data.answers[question.q] || ''} onChange={(e) => form.setData('answers', { ...form.data.answers, [question.q]: e.target.value })} />}{props.savedAnswers[question.q] && <span className="text-xs text-muted-foreground">{translate("Filled from an earlier answer; you can change it.")}</span>}</label>)}</section>}
                <section className="rounded-lg border p-5"><label className="flex gap-2 text-sm"><input type="checkbox" checked={form.data.remember} onChange={(e) => form.setData('remember', e.target.checked)} /><span>{translate("Save my resume, cover letter, and answers to my profile for next time.")}</span></label><p className="mt-3 text-xs text-muted-foreground">{translate("ATIERA will process your details for recruitment under the Data Privacy Act of 2012.")}</p><button disabled={form.processing} className="mt-4 rounded bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground">{form.processing ? translate("Sending…") : translate("Submit application")}</button></section>
            </form>
        </main>
    </>;
}
CareersApply.layout = (page: ReactNode) => <CareersLayout>{page}</CareersLayout>;