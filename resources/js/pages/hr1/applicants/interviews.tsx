import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';

type ScoreChoice = { value: number; label: string };
type PanelInterview = {
    interview_id: string; application_id: string; reference_no: string; applicant: string; title: string;
    round: string; scheduled_at: string; mode: string; location_or_link: string | null; status: string;
    score: number | null; recommendation: string | null; comments: string | null; submitted_at: string | null;
};
type ScheduledInterview = {
    interview_id: string; application_id: string; applicant: string; title: string; department_name: string | null;
    round: string; scheduled_at: string; mode: string; status: string; panel_size: number; scored: number;
    avg_score: string | number | null;
};
type Props = {
    mine: PanelInterview[]; scheduled: ScheduledInterview[]; canScore: boolean; canSchedule: boolean;
    recommendations: string[]; scores: ScoreChoice[];
};

const base = '/hr1/applicants/interviews';
const dateTime = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium', timeStyle: 'short' });

function dateLabel(value: string) {
    if (!value || value.startsWith('0000')) return '—';
    return dateTime.format(new Date(value.replace(' ', 'T') + (value.includes('+') || value.endsWith('Z') ? '' : '+08:00')));
}

function Scorecard({ interview, choices, recommendations }: { interview: PanelInterview; choices: ScoreChoice[]; recommendations: string[] }) {
    const form = useForm({ interview_id: interview.interview_id, score: '', recommendation: '', comments: '' });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/scorecards', { preserveScroll: true });
    }

    if (interview.submitted_at) {
        return <div className="mt-3 space-y-1 text-sm">
            <p><strong>{interview.score}/5</strong> <Badge variant="secondary">{interview.recommendation}</Badge> <span className="text-xs text-muted-foreground">Submitted {dateLabel(interview.submitted_at)}</span></p>
            {interview.comments && <p className="whitespace-pre-wrap text-muted-foreground">{interview.comments}</p>}
        </div>;
    }
    if (interview.status === 'Cancelled') return <p className="mt-3 text-sm text-muted-foreground">This interview was cancelled.</p>;

    return <form className="mt-4 space-y-3 border-t pt-4" onSubmit={submit}>
        <div className="grid gap-3 sm:grid-cols-2">
            <label className="grid gap-1.5 text-sm font-medium"><span>Score</span>
                <select className="h-9 rounded-md border bg-background px-3" required value={form.data.score} onChange={(event) => form.setData('score', event.target.value)}>
                    <option value="">Choose a score</option>{choices.map((choice) => <option key={choice.value} value={choice.value}>{choice.label}</option>)}
                </select><InputError message={form.errors.score} />
            </label>
            <label className="grid gap-1.5 text-sm font-medium"><span>Recommendation</span>
                <select className="h-9 rounded-md border bg-background px-3" required value={form.data.recommendation} onChange={(event) => form.setData('recommendation', event.target.value)}>
                    <option value="">Choose a recommendation</option>{recommendations.map((item) => <option key={item}>{item}</option>)}
                </select><InputError message={form.errors.recommendation} />
            </label>
        </div>
        <label className="grid gap-1.5 text-sm font-medium"><span>Comments</span>
            <textarea className="min-h-20 w-full rounded-md border bg-background px-3 py-2 text-sm font-normal" maxLength={2000} value={form.data.comments} onChange={(event) => form.setData('comments', event.target.value)} />
            <InputError message={form.errors.comments} />
        </label>
        <InputError message={form.errors.interview_id} />
        <Button disabled={form.processing}>Submit scorecard</Button>
    </form>;
}

function MyPanels({ props }: { props: Props }) {
    return <Card>
        <CardHeader><CardTitle>My interview panels</CardTitle><p className="text-sm text-muted-foreground">Score each applicant you interviewed.</p></CardHeader>
        <CardContent>
            {props.mine.length === 0 ? <p className="text-sm text-muted-foreground">You are not on any interview panel.</p> : <div className="grid gap-3 lg:grid-cols-2">{props.mine.map((interview) => <article key={interview.interview_id} className="rounded-lg border p-4">
                <div className="flex flex-wrap items-start justify-between gap-2"><div><Link className="font-medium underline underline-offset-4" href={'/hr1/applicants/application?id=' + encodeURIComponent(interview.application_id)}>{interview.applicant}</Link><p className="text-sm text-muted-foreground">{interview.title} · {interview.reference_no}</p></div><Badge variant="secondary">{interview.status}</Badge></div>
                <p className="mt-2 text-sm text-muted-foreground">{interview.round} · {dateLabel(interview.scheduled_at)} · {interview.mode}{interview.location_or_link ? ` · ${interview.location_or_link}` : ''}</p>
                {props.canScore && <Scorecard interview={interview} choices={props.scores} recommendations={props.recommendations} />}
            </article>)}</div>}
        </CardContent>
    </Card>;
}

function Schedule({ rows }: { rows: ScheduledInterview[] }) {
    return <Card>
        <CardHeader><CardTitle>Interview schedule</CardTitle><p className="text-sm text-muted-foreground">Interviews from the last 30 days and upcoming, based on your scope.</p></CardHeader>
        <CardContent>
            {rows.length === 0 ? <p className="text-sm text-muted-foreground">No interviews in this period.</p> : <div className="ui-table-scroll overflow-x-auto"><table className="ui-table w-full min-w-[760px] text-left text-sm">
                <thead><tr className="border-b text-muted-foreground"><th className="p-2 font-medium">When</th><th className="p-2 font-medium">Applicant</th><th className="p-2 font-medium">Job</th><th className="p-2 font-medium">Round</th><th className="p-2 font-medium">Scores</th><th className="p-2 font-medium">Status</th></tr></thead>
                <tbody>{rows.map((row) => <tr key={row.interview_id} className="border-b last:border-0">
                    <td className="p-2">{dateLabel(row.scheduled_at)}</td>
                    <td className="p-2"><Link className="underline underline-offset-4" href={'/hr1/applicants/application?id=' + encodeURIComponent(row.application_id)}>{row.applicant}</Link></td>
                    <td className="p-2">{row.title}<span className="block text-xs text-muted-foreground">{row.department_name ?? '—'}</span></td>
                    <td className="p-2">{row.round} · {row.mode}</td>
                    <td className="p-2">{row.scored}/{row.panel_size}{row.avg_score ? ` · avg ${row.avg_score}` : ''}</td>
                    <td className="p-2"><Badge variant="secondary">{row.status}</Badge></td>
                </tr>)}</tbody>
            </table></div>}
        </CardContent>
    </Card>;
}

export default function Interviews(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string; warning?: string } }>().props.flash;
    return <>
        <Head title="Interviews" />
        <div className="space-y-4">
            <header><p className="text-sm text-muted-foreground">HR1 · Applicants</p><PageTitle title="Interviews" fallback /></header>
            {flash?.success && <div role="status" className="rounded-md border border-green-600/30 bg-green-600/10 p-3 text-sm">{flash.success}</div>}
            {(flash?.danger || flash?.warning) && <div role="alert" className="rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm">{flash.danger ?? flash.warning}</div>}
            {props.canScore && <MyPanels props={props} />}
            {props.canSchedule && <Schedule rows={props.scheduled} />}
        </div>
    </>;
}

Interviews.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
