import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Goal = { goal_id: string; title: string; measure: string | null; weight: number; self_score: number | null; manager_score: number | null };
type Appraisal = {
    appraisal_id: string; status: string; cycle_name: string; cycle_status: string; due_date: string; period_start: string; period_end: string;
    goals: Goal[]; final_score: number | null; overall_rating: string | null; self_comments: string | null; strengths: string | null;
    improvements: string | null; recommendation: string | null; approved_at: string | null; acknowledged_at: string | null;
};
type Mine = { appraisal_id: string; cycle_name: string; status: string; final_score: number | null; overall_rating: string | null };
type Props = { appraisal: Appraisal | null; approved: boolean; mine: Mine[]; open: boolean; scores: Record<string, string> };
const base = '/hr1/performance/my-appraisal';
const control = 'h-9 rounded-md border bg-background px-3 text-sm';

export default function MyAppraisal(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string; warning?: string } }>().props.flash;
    const reviewForm = useForm({ a: props.appraisal?.appraisal_id ?? '', action: 'self_review', score: {} as Record<string, string>, self_comments: '' });
    const acknowledgement = useForm({ a: props.appraisal?.appraisal_id ?? '', action: 'acknowledge', employee_remarks: '' });

    return <>
        <Head title="My appraisal" />
        <main className="mx-auto w-full max-w-7xl space-y-4 p-4 md:p-6">
            <header>
                <p className="text-sm text-muted-foreground">HR1 / Performance</p>
                <h1 className="text-2xl font-semibold">My appraisal</h1>
                <p className="mt-1 text-sm text-muted-foreground">Review your goals, rate your work, and acknowledge the approved result.</p>
            </header>
            {(flash?.success || flash?.warning) && <div role="status" className="rounded-md border p-3 text-sm">{flash.success ?? flash.warning}</div>}
            {flash?.danger && <div role="alert" className="rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm">{flash.danger}</div>}
            <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1.5fr)_minmax(280px,0.7fr)]">
                <Card>
                    <CardHeader><CardTitle>{props.appraisal ? <>{props.appraisal.cycle_name} <Badge variant="outline">{props.appraisal.status}</Badge></> : 'My appraisal'}</CardTitle></CardHeader>
                    <CardContent className="space-y-4">
                        {!props.appraisal ? <p className="text-sm text-muted-foreground">You have no appraisal yet. HR opens cycles for regular employees; new hires receive probation reviews.</p> : <>
                            <p className="text-sm text-muted-foreground">Period {props.appraisal.period_start} to {props.appraisal.period_end} · due {props.appraisal.due_date}</p>
                            {props.appraisal.status === 'Goal setting' && <p className="rounded-md border p-3 text-sm">Your manager is still setting your goals. You will be notified when your self-review opens.</p>}
                            {['Manager review', 'Returned', 'Submitted'].includes(props.appraisal.status) && <p className="rounded-md border p-3 text-sm">Your self-review is done. Your manager and HR are finishing the evaluation. The result will appear here after approval.</p>}
                            <div className="space-y-3">
                                <h2 className="font-medium">My goals</h2>
                                {props.appraisal.goals.map((goal) => <div key={goal.goal_id} className="grid gap-3 rounded-md border p-3 sm:grid-cols-[1fr_auto_180px] sm:items-center">
                                    <div><strong>{goal.title}</strong>{goal.measure && <p className="text-sm text-muted-foreground">{goal.measure}</p>}</div>
                                    <span className="text-sm">{goal.weight}%</span>
                                    {props.appraisal?.status === 'Self-review' && props.open
                                        ? <select className={control} required aria-label={'Your rating for ' + goal.title} value={reviewForm.data.score[goal.goal_id] ?? ''}
                                            onChange={(event) => reviewForm.setData('score', { ...reviewForm.data.score, [goal.goal_id]: event.target.value })}>
                                            <option value="">Choose rating</option>{Object.entries(props.scores).map(([score, label]) => <option key={score} value={score}>{label}</option>)}
                                        </select>
                                        : <span className="text-sm">Your rating: {goal.self_score ? goal.self_score + '/5' : '—'}{props.approved ? ' · Manager: ' + (goal.manager_score ? goal.manager_score + '/5' : '—') : ''}</span>}
                                </div>)}
                                {props.appraisal.goals.length === 0 && <p className="text-sm text-muted-foreground">No goals yet.</p>}
                            </div>
                            {props.appraisal.status === 'Self-review' && props.open && <form className="space-y-3" onSubmit={(event) => {
                                event.preventDefault(); reviewForm.transform((data) => ({ ...data, a: props.appraisal!.appraisal_id, action: 'self_review' }));
                                reviewForm.post(base, { preserveScroll: true });
                            }}>
                                <label className="block space-y-1 text-sm"><span>Comments about your achievements, challenges, or support needed</span>
                                    <textarea required maxLength={3000} rows={4} className="w-full rounded-md border bg-background p-3" value={reviewForm.data.self_comments} onChange={(event) => reviewForm.setData('self_comments', event.target.value)} />
                                </label>
                                <Button disabled={reviewForm.processing}>Send self-review to my manager</Button>
                            </form>}
                            {props.appraisal.self_comments && props.appraisal.status !== 'Self-review' && <p className="whitespace-pre-wrap text-sm"><strong>My comments:</strong> {props.appraisal.self_comments}</p>}
                            {props.approved && <section className="space-y-3 border-t pt-4">
                                <h2 className="font-medium">Manager evaluation</h2>
                                <p className="text-sm"><strong>Final score:</strong> {Number(props.appraisal.final_score ?? 0).toFixed(2)} / 5 · {props.appraisal.overall_rating}</p>
                                <p className="whitespace-pre-wrap text-sm"><strong>Strengths:</strong> {props.appraisal.strengths}</p>
                                <p className="whitespace-pre-wrap text-sm"><strong>Areas to improve:</strong> {props.appraisal.improvements}</p>
                                <p className="text-sm"><strong>Recommendation:</strong> {props.appraisal.recommendation}</p>
                                {props.appraisal.acknowledged_at ? <p className="text-sm text-muted-foreground">Acknowledged on {props.appraisal.acknowledged_at}.</p>
                                    : <form className="space-y-3" onSubmit={(event) => { event.preventDefault(); acknowledgement.post(base, { preserveScroll: true }); }}>
                                        <label className="block space-y-1 text-sm"><span>Remarks (optional)</span><Input maxLength={1000} value={acknowledgement.data.employee_remarks} onChange={(event) => acknowledgement.setData('employee_remarks', event.target.value)} /></label>
                                        <Button disabled={acknowledgement.processing}>I have read my appraisal</Button>
                                    </form>}
                            </section>}
                        </>}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle>My appraisals</CardTitle></CardHeader>
                    <CardContent className="space-y-2">
                        {props.mine.map((item) => <Link key={item.appraisal_id} href={base + '?a=' + encodeURIComponent(item.appraisal_id)} className="block rounded-md border p-3 hover:bg-muted">
                            <strong>{item.cycle_name}</strong><span className="ml-2 text-xs text-muted-foreground">{item.status}</span>
                            {item.status === 'Approved' && <span className="block text-sm text-muted-foreground">{Number(item.final_score ?? 0).toFixed(2)} · {item.overall_rating}</span>}
                        </Link>)}
                        {props.mine.length === 0 && <p className="text-sm text-muted-foreground">None yet.</p>}
                        <Link href="/hr1/performance/probation" className="text-sm underline underline-offset-4">Probation reviews</Link>
                    </CardContent>
                </Card>
            </div>
        </main>
    </>;
}

MyAppraisal.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;