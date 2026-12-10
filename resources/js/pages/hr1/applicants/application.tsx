import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Applicant = {
    application_id: string; applicant_id: string; reference_no: string; stage: string; created_at: string;
    assessment_score: number | string | null; first_name: string; middle_name: string | null; last_name: string;
    email?: string | null; phone?: string | null; dob?: string | null; gender?: string | null; address?: string | null;
    posting_title: string; posting_id: string; department_name: string | null; cover_letter: string | null;
    cover_letter_path: string | null; resume_path: string | null; employee_id: string | null;
};
type Interview = {
    interview_id: string; round: string; scheduled_at: string; mode: string; location_or_link: string | null; status: string;
};
type PanelMember = {
    employee_id: string; name: string; score: number | null; recommendation: string | null;
    comments: string | null; submitted_at: string | null;
};
type Employee = { employee_id: string; name: string; department_id: string | null };
type History = { to_stage: string; note: string | null; changed_at: string; username: string | null };
type Props = {
    application: Applicant; answers: { answers?: Record<string, string>; knockout_flags?: string[] };
    interviews: Interview[]; panels: Record<string, PanelMember[]>; history: History[]; employees: Employee[];
    panelOnly: boolean; closed: boolean; canMove: boolean; canSchedule: boolean;
    movableStages: string[]; rounds: string[]; modes: string[]; interviewStatuses: string[];
};

const base = '/hr1/applicants/application';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';
const dateTime = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium', timeStyle: 'short' });
const dateOnly = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium' });

function safeDate(value: string | null | undefined, withTime = false) {
    if (!value || value.startsWith('0000')) return '—';
    const date = new Date(value.replace(' ', 'T') + (value.includes('+') || value.endsWith('Z') ? '' : '+08:00'));
    return withTime ? dateTime.format(date) : dateOnly.format(date);
}

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return <label className="grid gap-1.5 text-sm font-medium"><span>{label}</span>{children}<InputError message={error} /></label>;
}

function MoveStage({ props }: { props: Props }) {
    const form = useForm({
        application_id: props.application.application_id,
        action: 'move',
        stage: props.movableStages.includes(props.application.stage) ? props.application.stage : 'Screening',
        assessment_score: '', note: '',
    });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/actions', { preserveScroll: true });
    }
    return <Card>
        <CardHeader><CardTitle>Move stage</CardTitle></CardHeader>
        <CardContent><form className="space-y-3" onSubmit={submit}>
            <Field label="New stage" error={form.errors.stage}>
                <select className={control} value={form.data.stage} onChange={(event) => form.setData('stage', event.target.value)}>
                    {props.movableStages.map((stage) => <option key={stage}>{stage}</option>)}
                </select>
            </Field>
            <Field label="Assessment score (optional)" error={form.errors.assessment_score}>
                <Input type="number" min="0" max="100" step="0.01" value={form.data.assessment_score} onChange={(event) => form.setData('assessment_score', event.target.value)} />
            </Field>
            <Field label="Note" error={form.errors.note}>
                <textarea className={control + ' min-h-20'} maxLength={1000} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} />
            </Field>
            <Button disabled={form.processing}>Save stage</Button>
        </form></CardContent>
    </Card>;
}

function ScheduleInterview({ props }: { props: Props }) {
    const form = useForm({
        application_id: props.application.application_id, action: 'schedule_interview', round: 'Initial',
        scheduled_at: '', mode: 'Onsite', location: '', panel: [] as string[],
    });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/actions', { preserveScroll: true, onSuccess: () => form.reset('scheduled_at', 'location', 'panel') });
    }
    return <form className="space-y-3 border-t pt-4" onSubmit={submit}>
        <h3 className="font-medium">Schedule an interview</h3>
        <div className="grid gap-3 sm:grid-cols-3">
            <Field label="Round" error={form.errors.round}><select className={control} value={form.data.round} onChange={(event) => form.setData('round', event.target.value)}>{props.rounds.map((round) => <option key={round}>{round}</option>)}</select></Field>
            <Field label="Date and time" error={form.errors.scheduled_at}><Input type="datetime-local" required value={form.data.scheduled_at} onChange={(event) => form.setData('scheduled_at', event.target.value)} /></Field>
            <Field label="Mode" error={form.errors.mode}><select className={control} value={form.data.mode} onChange={(event) => form.setData('mode', event.target.value)}>{props.modes.map((mode) => <option key={mode}>{mode}</option>)}</select></Field>
        </div>
        <Field label="Location or meeting link" error={form.errors.location}><Input maxLength={255} placeholder="HR office, 2nd floor" value={form.data.location} onChange={(event) => form.setData('location', event.target.value)} /></Field>
        <Field label="Interview panel" error={form.errors.panel}>
            <select multiple required size={6} className={control} value={form.data.panel} onChange={(event) => form.setData('panel', Array.from(event.target.selectedOptions, (option) => option.value))}>
                {props.employees.map((employee) => <option key={employee.employee_id} value={employee.employee_id}>{employee.name}</option>)}
            </select>
        </Field>
        <InputError message={form.errors['panel.0']} />
        <Button disabled={form.processing || props.employees.length === 0}>Schedule</Button>
    </form>;
}

function InterviewStatus({ applicationId, interview, statuses }: { applicationId: string; interview: Interview; statuses: string[] }) {
    const form = useForm({ application_id: applicationId, action: 'interview_status', interview_id: interview.interview_id, status: interview.status });
    return <div className="flex flex-wrap items-center gap-2">
        <Badge variant="secondary">{interview.status}</Badge>
        <select aria-label="Interview status" className="h-8 rounded-md border bg-background px-2 text-xs" value={form.data.status} onChange={(event) => form.setData('status', event.target.value)}>
            {statuses.map((status) => <option key={status}>{status}</option>)}
        </select>
        <Button size="sm" variant="outline" disabled={form.processing} onClick={() => form.post(base + '/actions', { preserveScroll: true })}>Save</Button>
    </div>;
}

function ApplicantDetails({ props }: { props: Props }) {
    const applicant = props.application;
    const fullName = [applicant.first_name, applicant.middle_name, applicant.last_name].filter(Boolean).join(' ');
    const answers = props.answers.answers ?? {};
    const flags = props.answers.knockout_flags ?? [];
    const resume = '/hr1/applicants/file.php?application=' + encodeURIComponent(applicant.application_id);
    const coverFile = '/hr1/applicants/file.php?application=' + encodeURIComponent(applicant.application_id) + '&file=cover';
    return <Card>
        <CardHeader><div className="flex flex-wrap items-start justify-between gap-3"><div><CardTitle className="flex flex-wrap items-center gap-2">{fullName}<Badge>{applicant.stage}</Badge></CardTitle><p className="mt-1 text-sm text-muted-foreground">{applicant.posting_title} · {applicant.department_name ?? 'Department'}</p></div>
            <div className="flex gap-2"><a className="inline-flex h-9 items-center rounded-md border px-3 text-sm" href={resume} target="_blank" rel="noopener">Open resume</a>{applicant.cover_letter_path && <a className="inline-flex h-9 items-center rounded-md border px-3 text-sm" href={coverFile} target="_blank" rel="noopener">Cover letter file</a>}</div>
        </div></CardHeader>
        <CardContent className="space-y-5">
            <dl className="grid gap-x-4 gap-y-2 text-sm sm:grid-cols-[130px_1fr]">
                <dt className="text-muted-foreground">Reference</dt><dd>{applicant.reference_no}</dd>
                <dt className="text-muted-foreground">Applied</dt><dd>{safeDate(applicant.created_at, true)}</dd>
                {props.application.email !== undefined && <><dt className="text-muted-foreground">Email</dt><dd>{applicant.email || '—'}</dd><dt className="text-muted-foreground">Mobile</dt><dd>{applicant.phone || '—'}</dd><dt className="text-muted-foreground">Birth date</dt><dd>{safeDate(applicant.dob)} · {applicant.gender || '—'}</dd><dt className="text-muted-foreground">Address</dt><dd>{applicant.address || '—'}</dd></>}
                {applicant.assessment_score !== null && <><dt className="text-muted-foreground">Assessment</dt><dd>{applicant.assessment_score}</dd></>}
            </dl>
            {Object.keys(answers).length > 0 && <section className="space-y-2"><h3 className="font-medium">Screening answers</h3><dl className="grid gap-x-4 gap-y-2 text-sm sm:grid-cols-[minmax(160px,0.4fr)_1fr]">{Object.entries(answers).map(([question, answer]) => <div key={question} className="contents"><dt className="text-muted-foreground">{question}</dt><dd>{answer}{flags.includes(question) && <span className="ml-2 text-destructive">Knock-out answer</span>}</dd></div>)}</dl></section>}
            {applicant.cover_letter && <section className="space-y-2"><h3 className="font-medium">Cover letter</h3><p className="whitespace-pre-wrap text-sm text-muted-foreground">{applicant.cover_letter}</p></section>}
        </CardContent>
    </Card>;
}

function Interviews({ props }: { props: Props }) {
    return <Card>
        <CardHeader><CardTitle className="flex items-center justify-between">Interviews<Link className="text-sm font-normal underline underline-offset-4" href="/hr1/applicants/interviews.php">Scorecards</Link></CardTitle></CardHeader>
        <CardContent className="space-y-4">
            {props.interviews.length === 0 ? <p className="text-sm text-muted-foreground">No interviews yet.</p> : <div className="space-y-3">{props.interviews.map((interview) => <article key={interview.interview_id} className="rounded-lg border p-3">
                <div className="flex flex-wrap items-start justify-between gap-3"><div><strong>{interview.round}</strong><p className="text-sm text-muted-foreground">{interview.mode}{interview.location_or_link ? ` · ${interview.location_or_link}` : ''} · {safeDate(interview.scheduled_at, true)}</p></div>
                    {props.canSchedule && !props.closed ? <InterviewStatus applicationId={props.application.application_id} interview={interview} statuses={props.interviewStatuses} /> : <Badge variant="secondary">{interview.status}</Badge>}</div>
                <div className="mt-3 space-y-1 text-sm">{(props.panels[interview.interview_id] ?? []).map((member) => <p key={member.employee_id}>{member.name}: {member.submitted_at ? <>{member.score}/5 · {member.recommendation}</> : <span className="text-muted-foreground">No score yet</span>}{member.comments && <span className="block text-muted-foreground">{member.comments}</span>}</p>)}</div>
            </article>)}</div>}
            {!props.closed && props.canSchedule && <ScheduleInterview props={props} />}
        </CardContent>
    </Card>;
}

function SidePanel({ props }: { props: Props }) {
    return <div className="space-y-4">
        {props.canMove && !props.closed && <MoveStage props={props} />}
        <Card><CardHeader><CardTitle>Stage history</CardTitle></CardHeader><CardContent>
            {props.history.length === 0 ? <p className="text-sm text-muted-foreground">No stage changes recorded.</p> : <ol className="space-y-3">{props.history.map((entry, index) => <li key={`${entry.to_stage}-${entry.changed_at}-${index}`} className="border-l pl-3"><strong className="text-sm">{entry.to_stage}</strong>{entry.note && <p className="text-sm text-muted-foreground">{entry.note}</p>}<p className="text-xs text-muted-foreground">{safeDate(entry.changed_at, true)} · {entry.username ?? 'applicant'}</p></li>)}</ol>}
        </CardContent></Card>
    </div>;
}

export default function Application(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string; warning?: string } }>().props.flash;
    const fullName = [props.application.first_name, props.application.last_name].join(' ');
    return <>
        <Head title={`Application · ${fullName}`} />
        <main className="mx-auto w-full max-w-7xl space-y-4 p-4 md:p-6">
            <Link className="text-sm underline underline-offset-4" href={'/hr1/applicants/pipeline?posting=' + encodeURIComponent(props.application.posting_id)}>← Applicant pipeline</Link>
            {flash?.success && <div role="status" className="rounded-md border border-green-600/30 bg-green-600/10 p-3 text-sm">{flash.success}</div>}
            {(flash?.danger || flash?.warning) && <div role="alert" className="rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm">{flash.danger ?? flash.warning}</div>}
            {props.panelOnly && <p className="text-sm text-muted-foreground">You are viewing an applicant assigned to your interview panel.</p>}
            <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1.6fr)_minmax(300px,0.8fr)]">
                <div className="space-y-4"><ApplicantDetails props={props} /><Interviews props={props} /></div>
                <SidePanel props={props} />
            </div>
        </main>
    </>;
}

Application.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
