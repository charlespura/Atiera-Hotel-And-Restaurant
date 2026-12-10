import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type RequestChoice = {
    requisition_id: string; slots: number; salary_min: number | string | null; salary_max: number | string | null;
    title: string; department_name: string | null; posting_count: number;
};
type Posting = {
    posting_id: string; requisition_id: string; title: string; department_name: string | null; slots: number;
    opens_at: string; closes_at: string | null; applicants: number; hired: number; status: string;
    description: string; qualifications: string; screening_questions: string | null; location: string | null;
    show_salary: number | boolean; created_by: string;
};
type Props = {
    editing: Posting | null; requisitionId: string; approved: RequestChoice[]; prefill: RequestChoice | null; postings: Posting[];
};

const base = '/hr1/recruitment/postings';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';
const shortControl = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const dateFormatter = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', month: 'short', day: 'numeric', year: 'numeric' });

function dateOnly(value: string | null) {
    if (!value || value.startsWith('0000')) return '—';
    return dateFormatter.format(new Date(value.slice(0, 10) + 'T00:00:00+08:00'));
}

function dateAfter(days: number) {
    const value = new Date();
    value.setDate(value.getDate() + days);
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit',
    }).formatToParts(value);
    const part = (type: string) => parts.find((item) => item.type === type)?.value ?? '';
    return `${part('year')}-${part('month')}-${part('day')}`;
}

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return <label className="grid gap-1.5 text-sm font-medium"><span>{label}</span>{children}<InputError message={error} /></label>;
}

function Editor({ props }: { props: Props }) {
    const form = useForm({
        posting_id: props.editing?.posting_id ?? '',
        requisition_id: props.editing?.requisition_id ?? props.requisitionId,
        title: props.editing?.title ?? props.prefill?.title ?? '',
        description: props.editing?.description ?? '',
        qualifications: props.editing?.qualifications ?? '',
        screening_questions: PostingQuestions(props.editing?.screening_questions ?? null),
        location: props.editing?.location ?? '',
        show_salary: props.editing?.show_salary === true || Number(props.editing?.show_salary ?? 0) === 1,
        opens_at: props.editing?.opens_at?.slice(0, 10) ?? dateAfter(0),
        closes_at: props.editing?.closes_at?.slice(0, 10) ?? dateAfter(30),
        publish: '0',
    });

    function submit(event: FormEvent<HTMLFormElement>, publish: '0' | '1') {
        event.preventDefault();
        form.transform((data) => ({ ...data, publish }));
        form.post(base, { preserveScroll: true });
    }

    const requisitionLabel = (item: RequestChoice) => `${item.title} · ${item.department_name ?? 'Department'} · ${item.slots} slot(s)${Number(item.posting_count) ? ' · already posted' : ''}`;
    return <Card>
        <CardHeader><CardTitle>{props.editing ? 'Edit job posting' : 'New job posting'}</CardTitle></CardHeader>
        <CardContent>
            {!props.approved.length ? <p className="text-sm text-muted-foreground">No approved manpower requests yet. <Link className="underline underline-offset-4" href="/hr1/recruitment/requisitions.php">Open requisitions</Link></p> :
                <form className="space-y-3" onSubmit={(event) => submit(event, '0')}>
                    <Field label="Approved manpower request" error={form.errors.requisition_id}>
                        <select className={shortControl} required disabled={Boolean(props.editing)} value={form.data.requisition_id} onChange={(e) => form.setData('requisition_id', e.target.value)}>
                            <option value="">Select approved request</option>
                            {props.approved.map((item) => <option key={item.requisition_id} value={item.requisition_id}>{requisitionLabel(item)}</option>)}
                        </select>
                    </Field>
                    <Field label="Job title" error={form.errors.title}><Input required maxLength={128} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} /></Field>
                    <Field label="Description" error={form.errors.description}><textarea className={control + ' min-h-28'} required maxLength={10000} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></Field>
                    <Field label="Qualifications" error={form.errors.qualifications}><textarea className={control + ' min-h-28'} required maxLength={10000} placeholder="One qualification per line" value={form.data.qualifications} onChange={(e) => form.setData('qualifications', e.target.value)} /></Field>
                    <Field label="Screening questions" error={form.errors.screening_questions}>
                        <textarea className={control + ' min-h-24'} maxLength={5000} placeholder={'Do you have a health card? | yes/no | Yes\nExpected salary'} value={form.data.screening_questions} onChange={(e) => form.setData('screening_questions', e.target.value)} />
                        <span className="text-xs text-muted-foreground">One per line. Add <code>| yes/no</code> for a Yes/No question and <code>| Yes</code> or <code>| No</code> for a knockout answer.</span>
                    </Field>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Opens" error={form.errors.opens_at}><Input type="date" required value={form.data.opens_at} onChange={(e) => form.setData('opens_at', e.target.value)} /></Field>
                        <Field label="Closes" error={form.errors.closes_at}><Input type="date" value={form.data.closes_at} onChange={(e) => form.setData('closes_at', e.target.value)} /></Field>
                    </div>
                    <Field label="Work location" error={form.errors.location}><Input maxLength={128} value={form.data.location} onChange={(e) => form.setData('location', e.target.value)} /></Field>
                    <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.show_salary} onChange={(e) => form.setData('show_salary', e.target.checked)} /> Show the salary range on the careers page</label>
                    <InputError message={form.errors.publish} />
                    <div className="flex flex-wrap gap-2">
                        {props.editing ? <Button type="submit" disabled={form.processing}>Save changes</Button> : <>
                            <Button type="button" disabled={form.processing} onClick={() => {
                                form.transform((data) => ({ ...data, publish: '1' }));
                                form.post(base, { preserveScroll: true });
                            }}>Publish now</Button>
                            <Button type="submit" variant="outline" disabled={form.processing}>Save as draft</Button>
                        </>}
                        {props.editing && <Link className="inline-flex h-9 items-center rounded-md border px-4 text-sm" href={base}>Cancel</Link>}
                    </div>
                </form>}
        </CardContent>
    </Card>;
}

function PostingQuestions(json: string | null) {
    if (!json) return '';
    try {
        const questions = JSON.parse(json) as { q: string; type: string; knockout?: string | null }[];
        return questions.map((item) => item.q + (item.type === 'yesno' ? ' | yes/no' + (item.knockout ? ' | ' + item.knockout : '') : '')).join('\n');
    } catch {
        return '';
    }
}

function PostingActions({ posting }: { posting: Posting }) {
    return <div className="flex flex-wrap gap-2">
        <Link className="inline-flex h-8 items-center rounded-md border px-3 text-sm" href={base + '?edit=' + encodeURIComponent(posting.posting_id)}>Edit</Link>
        {posting.status === 'Published' && <a className="inline-flex h-8 items-center rounded-md border px-3 text-sm" href={'/careers/index.php?id=' + encodeURIComponent(posting.posting_id)} target="_blank" rel="noopener">View</a>}
        {(posting.status === 'Draft' || posting.status === 'Closed') && <Button size="sm" onClick={() => router.post(base + '/' + posting.posting_id + '/transition', { action: 'publish' }, { preserveScroll: true })}>Publish</Button>}
        {posting.status === 'Published' && <Button size="sm" variant="outline" onClick={() => router.post(base + '/' + posting.posting_id + '/transition', { action: 'close' }, { preserveScroll: true })}>Close</Button>}
    </div>;
}

export default function Postings(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string } }>().props.flash;
    const message = flash?.danger ?? flash?.success;
    return <>
        <Head title="Job postings" />
        <main className="mx-auto w-full max-w-7xl space-y-5 p-4 md:p-6">
            <header><p className="text-sm text-muted-foreground">HR1 · Talent Acquisition</p><h1 className="text-2xl font-semibold">Job postings</h1>
                <p className="mt-1 text-sm text-muted-foreground">Published postings appear on the public careers page.</p></header>
            {message && <p role={flash?.danger ? 'alert' : 'status'} className="rounded-md border bg-muted p-3 text-sm">{message}</p>}
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(20rem,1fr)]">
                <Card>
                    <CardHeader><CardTitle>Job postings</CardTitle></CardHeader>
                    <CardContent className="overflow-x-auto p-0">
                        <table className="w-full min-w-[700px] text-left text-sm">
                            <thead className="border-b bg-muted/50 text-muted-foreground"><tr><th className="p-3">Job</th><th className="p-3">Open dates</th><th className="p-3">Applicants</th><th className="p-3">Status</th><th className="p-3">Actions</th></tr></thead>
                            <tbody>
                                {props.postings.map((posting) => <tr key={posting.posting_id} className="border-b align-top last:border-0">
                                    <td className="p-3"><strong>{posting.title}</strong><br /><span className="text-xs text-muted-foreground">{posting.department_name ?? 'Department'} · {posting.slots} slot(s)</span></td>
                                    <td className="p-3 whitespace-nowrap">{dateOnly(posting.opens_at)} – {posting.closes_at ? dateOnly(posting.closes_at) : 'no end'}</td>
                                    <td className="p-3"><Link className="underline underline-offset-4" href={'/hr1/applicants/pipeline.php?posting=' + encodeURIComponent(posting.posting_id)}>{posting.applicants} applied</Link>{Number(posting.hired) > 0 ? ' · ' + posting.hired + ' hired' : ''}</td>
                                    <td className="p-3"><Badge variant={posting.status === 'Closed' || posting.status === 'Filled' ? 'secondary' : 'default'}>{posting.status}</Badge></td>
                                    <td className="p-3"><PostingActions posting={posting} /></td>
                                </tr>)}
                                {props.postings.length === 0 && <tr><td colSpan={5} className="p-8 text-center text-muted-foreground">No job postings yet. Create one from an approved manpower request.</td></tr>}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
                <Editor props={props} />
            </div>
        </main>
    </>;
}

Postings.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
