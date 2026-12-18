import { t as translate } from '@/lib/i18n';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import CareersLayout from '@/layouts/careers-layout';

type Applicant = { first_name: string; middle_name: string | null; last_name: string; email: string; phone: string | null; dob: string | null; gender: string | null; address: string | null; resume_path: string | null; resume_name: string | null; resume_updated_at: string | null; cover_letter_path: string | null; cover_letter_name: string | null; cover_letter_text: string | null };
type Answer = { q: string; a: string };
type Props = { applicant: Applicant; savedAnswers: Answer[] };
type Flash = { success?: string; info?: string; danger?: string };

function Submit({ action, label }: { action: string; label: string }) {
    const form = useForm({ action });
    return <form onSubmit={(e) => { e.preventDefault(); form.post('/careers/profile', { preserveScroll: true }); }}><button disabled={form.processing} className="rounded border px-3 py-2 text-sm">{label}</button></form>;
}

export default function CareersProfile(props: Props) {
    const flash = usePage<{ flash?: Flash }>().props.flash;
    const details = useForm({ action: 'details', phone: props.applicant.phone || '', dob: props.applicant.dob || '', gender: props.applicant.gender || '', address: props.applicant.address || '' });
    const coverText = useForm({ action: 'cover_text', cover_letter: props.applicant.cover_letter_text || '' });
    const answers = useForm({ action: 'answers', answers: props.savedAnswers.map((answer) => ({ ...answer, remove: false })) });
    const resume = useForm({ action: 'resume_upload', file: null as File | null });
    const cover = useForm({ action: 'cover_upload', file: null as File | null });
    const panel = (title: string, children: React.ReactNode) => <section className="space-y-4 rounded-lg border p-5"><h2 className="text-lg font-semibold">{title}</h2>{children}</section>;
    return <>
        <Head title={translate("My profile")} />
        <main className="mx-auto max-w-4xl space-y-5 p-4 md:p-8">
            <header><p className="text-sm text-muted-foreground">{translate("Applicant account")}</p><h1 className="text-2xl font-semibold">{translate("My profile")}</h1><p className="mt-1 text-sm text-muted-foreground">{translate("Files and screening answers saved here can be reused on future applications.")}</p></header>
            {(flash?.success || flash?.info || flash?.danger) && <p role={flash?.danger ? 'alert' : 'status'} className="rounded border p-3 text-sm">{flash?.success || flash?.info || flash?.danger}</p>}
            {panel('Your details', <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); details.post('/careers/profile', { preserveScroll: true }); }}>
                <div className="grid gap-3 sm:grid-cols-2"><label className="grid gap-1 text-sm">{translate("Name")}<input disabled className="h-10 rounded border bg-muted px-3" value={[props.applicant.first_name, props.applicant.middle_name, props.applicant.last_name].filter(Boolean).join(' ')} /></label><label className="grid gap-1 text-sm">{translate("Email")}<input disabled className="h-10 rounded border bg-muted px-3" value={props.applicant.email} /></label>
                    <label className="grid gap-1 text-sm">{translate("Mobile number")}<input maxLength={32} className="h-10 rounded border bg-background px-3" value={details.data.phone} onChange={(e) => details.setData('phone', e.target.value)} /></label>
                    <label className="grid gap-1 text-sm">{translate("Date of birth")}<input type="date" className="h-10 rounded border bg-background px-3" value={details.data.dob} onChange={(e) => details.setData('dob', e.target.value)} /></label>
                    <label className="grid gap-1 text-sm">{translate("Gender")}<select className="h-10 rounded border bg-background px-3" value={details.data.gender} onChange={(e) => details.setData('gender', e.target.value)}><option value="">{translate("Prefer not to say")}</option><option>{translate("Male")}</option><option>{translate("Female")}</option></select></label>
                    <label className="grid gap-1 text-sm sm:col-span-2">{translate("Home address")}<textarea maxLength={500} rows={2} className="rounded border bg-background p-3" value={details.data.address} onChange={(e) => details.setData('address', e.target.value)} /></label></div>
                <button disabled={details.processing} className="rounded bg-primary px-4 py-2 text-sm text-primary-foreground">{translate("Save details")}</button>
            </form>)}
            {panel('Resume', <div className="space-y-3">{props.applicant.resume_path && <div className="flex flex-wrap items-center justify-between gap-3 rounded border p-3 text-sm"><span><strong>{props.applicant.resume_name || translate("Resume")}</strong>{props.applicant.resume_updated_at ? ' · Updated ' + props.applicant.resume_updated_at : ''}</span><span className="flex gap-2"><a className="rounded border px-3 py-2" href="/careers/file?saved=resume" target="_blank" rel="noreferrer">{translate("Open")}</a><Submit action="resume_remove" label={translate("Remove")} /></span></div>}
                <form className="flex flex-wrap items-end gap-3" encType="multipart/form-data" onSubmit={(e) => { e.preventDefault(); resume.post('/careers/profile', { forceFormData: true, preserveScroll: true }); }}><label className="grid flex-1 gap-1 text-sm">{props.applicant.resume_path ? translate("Replace resume") : translate("Upload resume")}  {translate("· PDF or DOCX, max 5 MB")}<input required type="file" accept=".pdf,.docx" onChange={(e) => resume.setData('file', e.target.files?.[0] || null)} /></label><button disabled={resume.processing || !resume.data.file} className="rounded border px-3 py-2 text-sm">{translate("Save resume")}</button></form>
            </div>)}
            {panel('Cover letter', <div className="space-y-4">
                <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); coverText.post('/careers/profile', { preserveScroll: true }); }}><label className="grid gap-1 text-sm">{translate("Typed cover letter")}<textarea rows={5} maxLength={5000} className="rounded border bg-background p-3" value={coverText.data.cover_letter} onChange={(e) => coverText.setData('cover_letter', e.target.value)} /></label><button disabled={coverText.processing} className="rounded border px-3 py-2 text-sm">{translate("Save typed letter")}</button></form>
                {props.applicant.cover_letter_path && <div className="flex flex-wrap items-center justify-between gap-3 rounded border p-3 text-sm"><strong>{props.applicant.cover_letter_name || translate("Cover letter file")}</strong><span className="flex gap-2"><a className="rounded border px-3 py-2" href="/careers/file?saved=cover" target="_blank" rel="noreferrer">{translate("Open")}</a><Submit action="cover_remove" label={translate("Remove")} /></span></div>}
                <form className="flex flex-wrap items-end gap-3" encType="multipart/form-data" onSubmit={(e) => { e.preventDefault(); cover.post('/careers/profile', { forceFormData: true, preserveScroll: true }); }}><label className="grid flex-1 gap-1 text-sm">{props.applicant.cover_letter_path ? translate("Replace cover letter file") : translate("Upload cover letter file")}  {translate("· PDF or DOCX")}<input required type="file" accept=".pdf,.docx" onChange={(e) => cover.setData('file', e.target.files?.[0] || null)} /></label><button disabled={cover.processing || !cover.data.file} className="rounded border px-3 py-2 text-sm">{translate("Save file")}</button></form>
            </div>)}
            {panel('Saved screening answers', <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); answers.post('/careers/profile', { preserveScroll: true }); }}>
                {answers.data.answers.map((row, index) => <div key={index} className="grid gap-2 rounded border p-3 sm:grid-cols-[1fr_auto]"><label className="grid gap-1 text-sm"><span>{row.q}</span><input maxLength={1000} className="h-10 rounded border bg-background px-3" value={row.a} onChange={(e) => { const copy = [...answers.data.answers]; copy[index] = { ...copy[index], a: e.target.value }; answers.setData('answers', copy); }} /></label><label className="flex items-center gap-2 self-end pb-2 text-sm"><input type="checkbox" checked={row.remove} onChange={(e) => { const copy = [...answers.data.answers]; copy[index] = { ...copy[index], remove: e.target.checked }; answers.setData('answers', copy); }} />{translate("Remove")}</label></div>)}
                {answers.data.answers.length === 0 && <p className="text-sm text-muted-foreground">{translate("Your answers will appear after you submit an application.")}</p>}<button disabled={answers.processing} className="rounded border px-3 py-2 text-sm">{translate("Save answers")}</button>
            </form>)}
            <p className="text-sm"><Link href="/careers/my-applications" className="underline">{translate("View my applications")}</Link></p>
        </main>
    </>;
}
CareersProfile.layout = (page: ReactNode) => <CareersLayout>{page}</CareersLayout>;