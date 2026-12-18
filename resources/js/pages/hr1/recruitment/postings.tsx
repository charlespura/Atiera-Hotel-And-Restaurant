import { t as translate } from '@/lib/i18n';
import { RowActionLink, FlashMessage, DataTable, StatusBadge } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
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
        <CardHeader><CardTitle>{props.editing ? translate("Edit job posting") : translate("New job posting")}</CardTitle></CardHeader>
        <CardContent>
            {!props.approved.length ? <p className="text-sm text-muted-foreground">{translate("No approved manpower requests yet.")} <Link className="underline underline-offset-4" href="/hr1/recruitment/requisitions.php">{translate("Open requisitions")}</Link></p> :
                <form className="space-y-3" onSubmit={(event) => submit(event, '0')}>
                    <Field label={translate("Approved manpower request")} error={form.errors.requisition_id}>
                        <select className={shortControl} required disabled={Boolean(props.editing)} value={form.data.requisition_id} onChange={(e) => form.setData('requisition_id', e.target.value)}>
                            <option value="">{translate("Select approved request")}</option>
                            {props.approved.map((item) => <option key={item.requisition_id} value={item.requisition_id}>{requisitionLabel(item)}</option>)}
                        </select>
                    </Field>
                    <Field label={translate("Job title")} error={form.errors.title}><Input required maxLength={128} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} /></Field>
                    <Field label={translate("Description")} error={form.errors.description}><textarea className={control + ' min-h-28'} required maxLength={10000} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></Field>
                    <Field label={translate("Qualifications")} error={form.errors.qualifications}><textarea className={control + ' min-h-28'} required maxLength={10000} placeholder={translate("One qualification per line")} value={form.data.qualifications} onChange={(e) => form.setData('qualifications', e.target.value)} /></Field>
                    <Field label={translate("Screening questions")} error={form.errors.screening_questions}>
                        <textarea className={control + ' min-h-24'} maxLength={5000} placeholder={translate("Do you have a health card? | yes/no | Yes\nExpected salary")} value={form.data.screening_questions} onChange={(e) => form.setData('screening_questions', e.target.value)} />
                        <span className="text-xs text-muted-foreground">{translate("One per line. Add")} <code>{translate("| yes/no")}</code>  {translate("for a Yes/No question and")} <code>{translate("| Yes")}</code>  {translate("or")} <code>{translate("| No")}</code>  {translate("for a knockout answer.")}</span>
                    </Field>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label={translate("Opens")} error={form.errors.opens_at}><Input type="date" required value={form.data.opens_at} onChange={(e) => form.setData('opens_at', e.target.value)} /></Field>
                        <Field label={translate("Closes")} error={form.errors.closes_at}><Input type="date" value={form.data.closes_at} onChange={(e) => form.setData('closes_at', e.target.value)} /></Field>
                    </div>
                    <Field label={translate("Work location")} error={form.errors.location}><Input maxLength={128} value={form.data.location} onChange={(e) => form.setData('location', e.target.value)} /></Field>
                    <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.show_salary} onChange={(e) => form.setData('show_salary', e.target.checked)} />  {translate("Show the salary range on the careers page")}</label>
                    <InputError message={form.errors.publish} />
                    <div className="flex flex-wrap gap-2">
                        {props.editing ? <Button type="submit" disabled={form.processing}>{translate("Save changes")}</Button> : <>
                            <Button type="button" disabled={form.processing} onClick={() => {
                                form.transform((data) => ({ ...data, publish: '1' }));
                                form.post(base, { preserveScroll: true });
                            }}>{translate("Publish now")}</Button>
                            <Button type="submit" variant="outline" disabled={form.processing}>{translate("Save as draft")}</Button>
                        </>}
                        {props.editing && <Link className="ui-button ui-button-secondary inline-flex h-9 items-center" href={base}>{translate("Cancel")}</Link>}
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
        <RowActionLink kind="edit" href={base + '?edit=' + encodeURIComponent(posting.posting_id)} />
        {posting.status === 'Published' && <a className="ui-button ui-button-secondary inline-flex h-8 items-center" href={'/careers/index.php?id=' + encodeURIComponent(posting.posting_id)} target="_blank" rel="noopener">{translate("View")}</a>}
        {(posting.status === 'Draft' || posting.status === 'Closed') && <Button size="sm" onClick={() => router.post(base + '/' + posting.posting_id + '/transition', { action: 'publish' }, { preserveScroll: true })}>{translate("Publish")}</Button>}
        {posting.status === 'Published' && <Button size="sm" variant="outline" onClick={() => router.post(base + '/' + posting.posting_id + '/transition', { action: 'close' }, { preserveScroll: true })}>{translate("Close")}</Button>}
    </div>;
}

export default function Postings(props: Props) {
    return <>
        <Head title={translate("Job postings")} />
        <div className="space-y-5">
            <header><PageTitle title={translate("Job postings")} fallback /></header>
            <FlashMessage />
            <div className="hr-split hr-split-form">
                <Card>
                    <CardHeader><CardTitle>{translate("Job postings")}</CardTitle><p>{translate("Published postings appear on the public careers page")}</p></CardHeader>
                    <CardContent>
                        <DataTable label={translate("Job postings")} rows={props.postings} rowKey={(posting) => posting.posting_id} empty={translate("No job postings yet. Create one from an approved manpower request.")} columns={[
                            { label: translate("Job"), cell: (posting) => <><strong>{posting.title}</strong><br /><span className="text-xs text-muted-foreground">{posting.department_name ?? translate("Department")}  {translate("·")} {posting.slots}  {translate("slot(s)")}</span></>, sort: (posting) => posting.title },
                            { label: translate("Open dates"), cell: (posting) => <span className="whitespace-nowrap">{dateOnly(posting.opens_at)} – {posting.closes_at ? dateOnly(posting.closes_at) : translate("no end")}</span>, sort: (posting) => posting.opens_at },
                            { label: translate("Applicants"), cell: (posting) => <><Link className="hr-link" href={'/hr1/applicants/pipeline.php?posting=' + encodeURIComponent(posting.posting_id)}>{posting.applicants}  {translate("applied")}</Link>{Number(posting.hired) > 0 ? ' · ' + posting.hired + ' hired' : ''}</>, sort: (posting) => Number(posting.applicants) },
                            { label: translate("Status"), cell: (posting) => <StatusBadge status={posting.status} /> },
                            { label: translate("Actions"), cell: (posting) => <PostingActions posting={posting} /> },
                        ]} />
                    </CardContent>
                </Card>
                <Editor props={props} />
            </div>
        </div>
    </>;
}

Postings.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
