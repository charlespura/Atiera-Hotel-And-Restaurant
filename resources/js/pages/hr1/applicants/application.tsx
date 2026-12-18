import { t as translate } from '@/lib/i18n';
import { FlashMessage, ManageTypesLink } from '@/components/erp';
import { Head, Link, useForm } from '@inertiajs/react';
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
    requisition_position_id: string | null; requisition_contract_type_id: string | null;
    salary_min: number | string | null; salary_max: number | string | null;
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
type Offer = {
    offer_id: string; application_id: string; position_id: string; contract_type_id: string;
    position_title: string | null; contract_name: string | null; salary_amount: number | string;
    start_date: string; expires_at: string; notes: string | null; status: string; created_by: string;
    created_at: string; prepared_by: string | null;
};
type Contract = { contract_type_id: string; name: string };
type Position = { position_id: string; label: string };
type Props = {
    application: Applicant; answers: { answers?: Record<string, string>; knockout_flags?: string[] };
    interviews: Interview[]; panels: Record<string, PanelMember[]>; history: History[]; employees: Employee[];
    offers: Offer[]; activeOffer: Offer | null; contracts: Contract[]; positions: Position[]; myUserId: string;
    panelOnly: boolean; closed: boolean; canMove: boolean; canSchedule: boolean;
    canCreateOffer: boolean; canApproveOffer: boolean; canReviewRequirements: boolean; canHire: boolean;
    hireStatus: { offer_accepted: boolean; stage_open: boolean; missing_requirements: string[]; ready: boolean; already_hired: boolean };
    movableStages: string[]; rounds: string[]; modes: string[]; interviewStatuses: string[];
};

const base = '/hr1/applicants/application';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';
const dateTime = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium', timeStyle: 'short' });
const dateOnly = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium' });
const money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });

function dateAfter(days: number) {
    const date = new Date();
    date.setDate(date.getDate() + days);
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit',
    }).formatToParts(date);
    const part = (type: string) => parts.find((item) => item.type === type)?.value ?? '';
    return `${part('year')}-${part('month')}-${part('day')}`;
}

function safeDate(value: string | null | undefined, withTime = false) {
    if (!value || value.startsWith('0000')) return '—';
    const date = new Date(value.replace(' ', 'T') + (value.includes('+') || value.endsWith('Z') ? '' : '+08:00'));
    return withTime ? dateTime.format(date) : dateOnly.format(date);
}

function Field({ label, error, children }: { label: ReactNode; error?: string; children: ReactNode }) {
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
        <CardHeader><CardTitle>{translate("Move stage")}</CardTitle></CardHeader>
        <CardContent><form className="space-y-3" onSubmit={submit}>
            <Field label={translate("New stage")} error={form.errors.stage}>
                <select className={control} value={form.data.stage} onChange={(event) => form.setData('stage', event.target.value)}>
                    {props.movableStages.map((stage) => <option key={stage}>{stage}</option>)}
                </select>
            </Field>
            <Field label={translate("Assessment score (optional)")} error={form.errors.assessment_score}>
                <Input type="number" min="0" max="100" step="0.01" value={form.data.assessment_score} onChange={(event) => form.setData('assessment_score', event.target.value)} />
            </Field>
            <Field label={translate("Note")} error={form.errors.note}>
                <textarea className={control + ' min-h-20'} maxLength={1000} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} />
            </Field>
            <Button disabled={form.processing}>{translate("Save stage")}</Button>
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
        <h3 className="font-medium">{translate("Schedule an interview")}</h3>
        <div className="grid gap-3 sm:grid-cols-3">
            <Field label={translate("Round")} error={form.errors.round}><select className={control} value={form.data.round} onChange={(event) => form.setData('round', event.target.value)}>{props.rounds.map((round) => <option key={round}>{round}</option>)}</select></Field>
            <Field label={translate("Date and time")} error={form.errors.scheduled_at}><Input type="datetime-local" required value={form.data.scheduled_at} onChange={(event) => form.setData('scheduled_at', event.target.value)} /></Field>
            <Field label={translate("Mode")} error={form.errors.mode}><select className={control} value={form.data.mode} onChange={(event) => form.setData('mode', event.target.value)}>{props.modes.map((mode) => <option key={mode}>{mode}</option>)}</select></Field>
        </div>
        <Field label={translate("Location or meeting link")} error={form.errors.location}><Input maxLength={255} placeholder={translate("HR office, 2nd floor")} value={form.data.location} onChange={(event) => form.setData('location', event.target.value)} /></Field>
        <Field label={translate("Interview panel")} error={form.errors.panel}>
            <select multiple required size={6} className={control} value={form.data.panel} onChange={(event) => form.setData('panel', Array.from(event.target.selectedOptions, (option) => option.value))}>
                {props.employees.map((employee) => <option key={employee.employee_id} value={employee.employee_id}>{employee.name}</option>)}
            </select>
        </Field>
        <InputError message={form.errors['panel.0']} />
        <Button disabled={form.processing || props.employees.length === 0}>{translate("Schedule")}</Button>
    </form>;
}

function InterviewStatus({ applicationId, interview, statuses }: { applicationId: string; interview: Interview; statuses: string[] }) {
    const form = useForm({ application_id: applicationId, action: 'interview_status', interview_id: interview.interview_id, status: interview.status });
    return <div className="flex flex-wrap items-center gap-2">
        <Badge variant="secondary">{interview.status}</Badge>
        <select aria-label={translate("Interview status")} className="hr-input h-8 text-xs" value={form.data.status} onChange={(event) => form.setData('status', event.target.value)}>
            {statuses.map((status) => <option key={status}>{status}</option>)}
        </select>
        <Button size="sm" variant="outline" disabled={form.processing} onClick={() => form.post(base + '/actions', { preserveScroll: true })}>{translate("Save")}</Button>
    </div>;
}

function ApplicantDetails({ props }: { props: Props }) {
    const applicant = props.application;
    const fullName = [applicant.first_name, applicant.middle_name, applicant.last_name].filter(Boolean).join(' ');
    const answers = props.answers.answers ?? {};
    const flags = props.answers.knockout_flags ?? [];
    const resume = '/hr1/applicants/file?application=' + encodeURIComponent(applicant.application_id);
    const coverFile = '/hr1/applicants/file?application=' + encodeURIComponent(applicant.application_id) + '&file=cover';
    return <Card>
        <CardHeader><div className="flex flex-wrap items-start justify-between gap-3"><div><CardTitle className="flex flex-wrap items-center gap-2">{fullName}<Badge>{applicant.stage}</Badge></CardTitle><p className="mt-1 text-sm text-muted-foreground">{applicant.posting_title}  {translate("·")} {applicant.department_name ?? translate("Department")}</p></div>
            <div className="flex gap-2"><a className="ui-button ui-button-secondary inline-flex h-9 items-center" href={resume} target="_blank" rel="noopener">{translate("Open resume")}</a>{applicant.cover_letter_path && <a className="ui-button ui-button-secondary inline-flex h-9 items-center" href={coverFile} target="_blank" rel="noopener">{translate("Cover letter file")}</a>}</div>
        </div></CardHeader>
        <CardContent className="space-y-5">
            <dl className="grid gap-x-4 gap-y-2 text-sm sm:grid-cols-[130px_1fr]">
                <dt className="text-muted-foreground">{translate("Reference")}</dt><dd>{applicant.reference_no}</dd>
                <dt className="text-muted-foreground">{translate("Applied")}</dt><dd>{safeDate(applicant.created_at, true)}</dd>
                {props.application.email !== undefined && <><dt className="text-muted-foreground">{translate("Email")}</dt><dd>{applicant.email || '—'}</dd><dt className="text-muted-foreground">{translate("Mobile")}</dt><dd>{applicant.phone || '—'}</dd><dt className="text-muted-foreground">{translate("Birth date")}</dt><dd>{safeDate(applicant.dob)}  {translate("·")} {applicant.gender || '—'}</dd><dt className="text-muted-foreground">{translate("Address")}</dt><dd>{applicant.address || '—'}</dd></>}
                {applicant.assessment_score !== null && <><dt className="text-muted-foreground">{translate("Assessment")}</dt><dd>{applicant.assessment_score}</dd></>}
            </dl>
            {Object.keys(answers).length > 0 && <section className="space-y-2"><h3 className="font-medium">{translate("Screening answers")}</h3><dl className="grid gap-x-4 gap-y-2 text-sm sm:grid-cols-[minmax(160px,0.4fr)_1fr]">{Object.entries(answers).map(([question, answer]) => <div key={question} className="contents"><dt className="text-muted-foreground">{question}</dt><dd>{answer}{flags.includes(question) && <span className="ml-2 text-destructive">{translate("Knock-out answer")}</span>}</dd></div>)}</dl></section>}
            {applicant.cover_letter && <section className="space-y-2"><h3 className="font-medium">{translate("Cover letter")}</h3><p className="whitespace-pre-wrap text-sm text-muted-foreground">{applicant.cover_letter}</p></section>}
        </CardContent>
    </Card>;
}

function Interviews({ props }: { props: Props }) {
    return <Card>
        <CardHeader><CardTitle className="flex items-center justify-between">{translate("Interviews")}<Link className="text-sm font-normal underline underline-offset-4" href="/hr1/applicants/interviews">{translate("Scorecards")}</Link></CardTitle></CardHeader>
        <CardContent className="space-y-4">
            {props.interviews.length === 0 ? <p className="text-sm text-muted-foreground">{translate("No interviews yet.")}</p> : <div className="space-y-3">{props.interviews.map((interview) => <article key={interview.interview_id} className="rounded-lg border p-3">
                <div className="flex flex-wrap items-start justify-between gap-3"><div><strong>{interview.round}</strong><p className="text-sm text-muted-foreground">{interview.mode}{interview.location_or_link ? ` · ${interview.location_or_link}` : ''}  {translate("·")} {safeDate(interview.scheduled_at, true)}</p></div>
                    {props.canSchedule && !props.closed ? <InterviewStatus applicationId={props.application.application_id} interview={interview} statuses={props.interviewStatuses} /> : <Badge variant="secondary">{interview.status}</Badge>}</div>
                <div className="mt-3 space-y-1 text-sm">{(props.panels[interview.interview_id] ?? []).map((member) => <p key={member.employee_id}>{member.name}: {member.submitted_at ? <>{member.score}/5 · {member.recommendation}</> : <span className="text-muted-foreground">{translate("No score yet")}</span>}{member.comments && <span className="block text-muted-foreground">{member.comments}</span>}</p>)}</div>
            </article>)}</div>}
            {!props.closed && props.canSchedule && <ScheduleInterview props={props} />}
        </CardContent>
    </Card>;
}

function SidePanel({ props }: { props: Props }) {
    return <div className="space-y-4">
        {props.canMove && !props.closed && <MoveStage props={props} />}
        <Card><CardHeader><CardTitle>{translate("Stage history")}</CardTitle></CardHeader><CardContent>
            {props.history.length === 0 ? <p className="text-sm text-muted-foreground">{translate("No stage changes recorded.")}</p> : <ol className="space-y-3">{props.history.map((entry, index) => <li key={`${entry.to_stage}-${entry.changed_at}-${index}`} className="border-l pl-3"><strong className="text-sm">{entry.to_stage}</strong>{entry.note && <p className="text-sm text-muted-foreground">{entry.note}</p>}<p className="text-xs text-muted-foreground">{safeDate(entry.changed_at, true)}  {translate("·")} {entry.username ?? translate("applicant")}</p></li>)}</ol>}
        </CardContent></Card>
    </div>;
}

function OfferActions({ props, offer }: { props: Props; offer: Offer }) {
    const approveForm = useForm({
        application_id: props.application.application_id,
        action: 'approve_offer',
        offer_id: offer.offer_id,
        note: '',
    });
    const rejectForm = useForm({
        application_id: props.application.application_id,
        action: 'reject_offer',
        offer_id: offer.offer_id,
        note: '',
    });
    const withdrawForm = useForm({
        application_id: props.application.application_id,
        action: 'withdraw_offer',
        offer_id: offer.offer_id,
    });
    const canReview = props.canApproveOffer && offer.created_by !== props.myUserId
        && offer.status === 'Pending Approval' && !props.closed;
    const canWithdraw = props.canCreateOffer && !props.closed
        && ['Pending Approval', 'Sent'].includes(offer.status);


    return <div className="space-y-2">
        {offer.status === 'Pending Approval' && !props.closed && (
            canReview
                ? <div className="flex flex-wrap items-center gap-2 border-t pt-3">
                    <Input aria-label={translate("Reason if rejecting")} maxLength={300} placeholder={translate("Reason if rejecting")}
                        value={rejectForm.data.note}
                        onChange={(event) => {
                            approveForm.setData('note', event.target.value);
                            rejectForm.setData('note', event.target.value);
                        }} />
                    <Button disabled={approveForm.processing} onClick={() => approveForm.post(base + '/actions', { preserveScroll: true })}>{translate("Approve and send")}</Button>
                    <Button variant="outline" disabled={rejectForm.processing} onClick={() => rejectForm.post(base + '/actions', { preserveScroll: true })}>{translate("Reject")}</Button>
                </div>
                : <p className="border-t pt-3 text-sm text-muted-foreground">
                    {translate("Waiting for approval by a manager or HR admin other than the person who prepared it.")}</p>
        )}
        {canWithdraw && <div className="border-t pt-3">
            <Button variant="outline" disabled={withdrawForm.processing}
                onClick={() => {
                    if (window.confirm(translate("Withdraw this offer? The applicant will no longer be able to accept it."))) {
                        withdrawForm.post(base + '/actions', { preserveScroll: true });
                    }
                }}>
                {translate("Withdraw offer")}</Button>
        </div>}
    </div>;
}

function OffersSection({ props }: { props: Props }) {
    const contracts = props.contracts;
    const preferredContract = props.application.requisition_contract_type_id;
    const form = useForm({
        application_id: props.application.application_id,
        action: 'create_offer',
        position_id: props.application.requisition_position_id ?? props.positions[0]?.position_id ?? '',
        contract_type_id: contracts.some((item) => item.contract_type_id === preferredContract)
            ? (preferredContract ?? '')
            : (contracts[0]?.contract_type_id ?? ''),
        salary_amount: props.application.salary_min === null ? '' : String(props.application.salary_min),
        start_date: dateAfter(14),
        expires_at: dateAfter(7),
        notes: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/actions', { preserveScroll: true });
    }

    return <Card>
        <CardHeader><CardTitle className="flex flex-wrap items-center justify-between gap-2">
            {translate("Job offers")}<div className="flex gap-3">
                {(props.canCreateOffer || props.canApproveOffer) && <Link className="text-sm font-normal underline underline-offset-4" href="/hr1/applicants/offers">{translate("All offers")}</Link>}
                {props.canReviewRequirements && <Link className="text-sm font-normal underline underline-offset-4" href="/hr1/onboarding/requirements">{translate("Requirements")}</Link>}
            </div>
        </CardTitle></CardHeader>
        <CardContent className="space-y-4">
            {props.offers.length === 0
                ? <p className="text-sm text-muted-foreground">{translate("No offer yet.")}</p>
                : <div className="space-y-3">{props.offers.map((offer) => <article key={offer.offer_id} className="space-y-3 rounded-lg border p-3">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div><strong>{offer.position_title ?? translate("Position")} <span className="font-normal text-muted-foreground">({offer.contract_name ?? translate("Employment type")})</span></strong>
                            <p className="text-sm text-muted-foreground">{translate("Prepared by")} {offer.prepared_by ?? offer.created_by} - {safeDate(offer.created_at, true)}</p>
                        </div>
                        <Badge variant="secondary">{offer.status}</Badge>
                    </div>
                    <dl className="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[140px_1fr]">
                        <dt className="text-muted-foreground">{translate("Salary")}</dt><dd>{money.format(Number(offer.salary_amount))}  {translate("/ month")}</dd>
                        <dt className="text-muted-foreground">{translate("Start date")}</dt><dd>{safeDate(offer.start_date)}</dd>
                        <dt className="text-muted-foreground">{translate("Answer by")}</dt><dd>{safeDate(offer.expires_at)}</dd>
                        {offer.notes && <><dt className="text-muted-foreground">{translate("Notes")}</dt><dd className="whitespace-pre-wrap">{offer.notes}</dd></>}
                    </dl>
                    <OfferActions props={props} offer={offer} />
                </article>)}</div>
            }
            {!props.closed && !props.activeOffer && props.canCreateOffer && <form className="space-y-3 border-t pt-4" onSubmit={submit}>
                <h3 className="font-medium">{translate("Prepare an offer")}</h3>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label={translate("Position")} error={form.errors.position_id}>
                        <select className={control} required value={form.data.position_id} onChange={(event) => form.setData('position_id', event.target.value)}>
                            {props.positions.map((position) => <option key={position.position_id} value={position.position_id}>{position.label}</option>)}
                        </select>
                    </Field>
                    <Field label={<>{translate("Employment type")}<ManageTypesLink href="/shared/employee/contract-type" permission="employee.edit" /></>} error={form.errors.contract_type_id}>
                        <select className={control} required value={form.data.contract_type_id} onChange={(event) => form.setData('contract_type_id', event.target.value)}>
                            {contracts.map((contract) => <option key={contract.contract_type_id} value={contract.contract_type_id}>{contract.name}</option>)}
                        </select>
                    </Field>
                    <Field label={translate("Monthly salary (PHP)")} error={form.errors.salary_amount}>
                        <Input type="number" min="0.01" step="0.01" required value={form.data.salary_amount} onChange={(event) => form.setData('salary_amount', event.target.value)} />
                        {props.application.salary_min && <span className="text-xs text-muted-foreground">
                            {translate("Approved range:")} {money.format(Number(props.application.salary_min))} - {money.format(Number(props.application.salary_max))}
                        </span>}
                    </Field>
                    <Field label={translate("Start date")} error={form.errors.start_date}>
                        <Input type="date" required value={form.data.start_date} onChange={(event) => form.setData('start_date', event.target.value)} />
                    </Field>
                    <Field label={translate("Answer by")} error={form.errors.expires_at}>
                        <Input type="date" required value={form.data.expires_at} onChange={(event) => form.setData('expires_at', event.target.value)} />
                    </Field>
                </div>
                <Field label={translate("Notes for the applicant")} error={form.errors.notes}>
                    <textarea className={control + ' min-h-20'} maxLength={1000} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                </Field>
                <Button disabled={form.processing || props.positions.length === 0 || contracts.length === 0}>{translate("Create offer (needs approval)")}</Button>
            </form>}
        </CardContent>
    </Card>;
}
function HireSection({ props }: { props: Props }) {
    const form = useForm({ application_id: props.application.application_id, action: 'hire' });

    if (!props.canHire) return null;

    return <Card>
        <CardHeader><CardTitle>{translate("Hiring")}</CardTitle></CardHeader>
        <CardContent className="space-y-3">
            {props.hireStatus.already_hired
                ? <p className="text-sm text-muted-foreground">{translate("This applicant already has an employee record.")}</p>
                : <>
                    {!props.hireStatus.stage_open && <p className="text-sm text-muted-foreground">{translate("This application is closed and cannot be hired.")}</p>}
                    {!props.hireStatus.offer_accepted && <p className="text-sm text-muted-foreground">{translate("The applicant must accept an offer before hiring.")}</p>}
                    {props.hireStatus.missing_requirements.length > 0 && <div className="text-sm">
                        <p className="font-medium">{translate("Requirements still need verification or waiver:")}</p>
                        <ul className="list-inside list-disc text-muted-foreground">
                            {props.hireStatus.missing_requirements.map((label) => <li key={label}>{label}</li>)}
                        </ul>
                    </div>}
                    {props.hireStatus.ready && <form onSubmit={(event) => {
                        event.preventDefault();
                        form.post(base + '/actions', { preserveScroll: true });
                    }}>
                        <Button disabled={form.processing}>{translate("Hire applicant")}</Button>
                    </form>}
                </>}
            {props.canReviewRequirements && <Link className="text-sm underline underline-offset-4" href="/hr1/onboarding/requirements">{translate("Review pre-employment requirements")}</Link>}
        </CardContent>
    </Card>;
}

export default function Application(props: Props) {
    const fullName = [props.application.first_name, props.application.last_name].join(' ');
    return <>
        <Head title={translate("Application · :value1", { value1: fullName })} />
        <div className="space-y-4">
            <Link className="text-sm underline underline-offset-4" href={'/hr1/applicants/pipeline?posting=' + encodeURIComponent(props.application.posting_id)}>{translate("← Applicant pipeline")}</Link>
            <FlashMessage />
            {props.panelOnly && <p className="text-sm text-muted-foreground">{translate("You are viewing an applicant assigned to your interview panel.")}</p>}
            <div className="hr-split">
                <div className="space-y-4"><ApplicantDetails props={props} /><Interviews props={props} /><OffersSection props={props} /><HireSection props={props} /></div>
                <SidePanel props={props} />
            </div>
        </div>
    </>;
}

Application.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
