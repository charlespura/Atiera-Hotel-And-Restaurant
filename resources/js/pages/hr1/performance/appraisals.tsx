import { tk, t as translate  } from '@/lib/i18n';
import { RowAction, FlashMessage, DataTable, ManageTypesLink } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Goal = { goal_id: string; title: string; measure: string | null; weight: number; self_score: number | null; manager_score: number | null };
type Appraisal = {
    appraisal_id: string; cycle_id: string; cycle_name: string; cycle_type: string; cycle_status: string; status: string;
    period_start: string; period_end: string; due_date: string; employee_id: string; department_id: string | null; user_id: string | null;
    goals: Goal[]; final_score: number | null; overall_rating: string | null; acknowledged_at: string | null; employee_remarks: string | null;
    return_note: string | null; self_comments: string | null; strengths: string | null; improvements: string | null; recommendation: string | null;
    reviewed_by: string | null; submitted_at: string | null; approved_at: string | null;
};
type Employee = { employee_id: string; employee_code: string | null; full_name: string; department_name: string | null; position_title: string | null };
type Cycle = { cycle_id: string; name: string; cycle_type: string; period_start: string; period_end: string; due_date: string; status: string };
type Row = { appraisal_id: string; employee_id: string; name: string; department_name: string | null; position_title: string | null; status: string; goal_count: number; final_score: number | null; overall_rating: string | null; acknowledged_at: string | null };
type Stats = { total: number; approved: number; avg: number | string | null; ratings: Record<string, number> };
type Props = {
    appraisal: Appraisal | null; employee: Employee | null; canReview: boolean; canManage: boolean; cycleOpen: boolean;
    cycles: Cycle[]; cycle: Cycle | null; rows: Row[]; counts: Record<string, number>; stats: Stats;
    tabs: { key: string; label: string }[]; tab: string; recommendations: string[]; scores: Record<string, string>;
    cycleTypes: string[]; attendance: Record<string, string | number> | null; weightUsed: number; employeeIsSelf: boolean;
};
const base = '/hr1/performance/appraisals';
const control = 'h-9 rounded-md border bg-background px-3 text-sm';
const attendanceLabels: Record<string, string> = {
    scheduled_days: tk('Scheduled days'), days_present: tk('Days present'), late_minutes: tk('Late minutes'), undertime_hours: tk('Undertime hours'),
    absences: tk('Absences'), leave_days: tk('Approved leave days'), anomalies: tk('Attendance exceptions'),
};
const tabCount = (counts: Record<string, number>, key: string) => key === 'goals' ? counts['Goal setting'] ?? 0
    : key === 'self' ? counts['Self-review'] ?? 0 : key === 'rate' ? (counts['Manager review'] ?? 0) + (counts.Returned ?? 0)
        : key === 'hr' ? counts.Submitted ?? 0 : key === 'done' ? counts.Approved ?? 0 : Object.values(counts).reduce((sum, count) => sum + count, 0);

function GoalRemove({ appraisalId, goalId, tab }: { appraisalId: string; goalId: string; tab: string }) {
    const form = useForm({ a: appraisalId, goal: goalId, tab, action: 'delete_goal' });
    return <form onSubmit={(event) => { event.preventDefault(); form.post(base, { preserveScroll: true }); }}><RowAction kind="delete" label={translate("Remove goal")} type="submit" disabled={form.processing} /></form>;
}

function SimpleAction({ appraisalId, tab, action, label, variant = 'outline' }: { appraisalId: string; tab: string; action: string; label: string; variant?: 'default' | 'outline' }) {
    const form = useForm({ a: appraisalId, tab, action });
    return <form onSubmit={(event) => { event.preventDefault(); form.post(base, { preserveScroll: true }); }}><Button variant={variant} disabled={form.processing}>{label}</Button></form>;
}

function CycleClose({ cycleId, label }: { cycleId: string; label: string }) {
    const form = useForm({ cycle: cycleId, action: 'close_cycle' });
    return <form onSubmit={(event) => { event.preventDefault(); form.post(base); }}><Button variant="outline" disabled={form.processing}>{label}</Button></form>;
}

function ApprovalAction({ appraisalId, tab, action, label, note, variant }: { appraisalId: string; tab: string; action: string; label: string; note?: string; variant: 'default' | 'outline' }) {
    const form = useForm({ a: appraisalId, tab, action, return_note: note ?? '' });
    return <form className="space-y-2" onSubmit={(event) => { event.preventDefault(); form.post(base, { preserveScroll: true }); }}>
        {action === 'return' && <Input required maxLength={500} placeholder={translate("Tell the manager what to fix")} value={form.data.return_note} onChange={(event) => form.setData('return_note', event.target.value)} />}
        <Button variant={variant} disabled={form.processing}>{label}</Button>
    </form>;
}

export default function Appraisals(props: Props) {
    const shared = usePage<{ flash?: { success?: string; info?: string; warning?: string; danger?: string; nextStep?: string | null }; auth?: { user?: { id?: string } } }>();
    const currentUserId = shared.props.auth?.user?.id;
    const cycleForm = useForm({ action: 'create_cycle', name: '', cycle_type: props.cycleTypes[0] ?? 'Annual', period_start: '', period_end: '', due_date: '' });
    const goalForm = useForm({ a: props.appraisal?.appraisal_id ?? '', tab: props.tab, action: 'add_goal', title: '', measure: '', weight: '20' });
    const reviewForm = useForm({ a: props.appraisal?.appraisal_id ?? '', tab: props.tab, action: 'submit_review', score: {} as Record<string, string>, strengths: props.appraisal?.strengths ?? '', improvements: props.appraisal?.improvements ?? '', recommendation: props.appraisal?.recommendation ?? '' });

    return <>
        <Head title={translate("Performance appraisals")} />
        <div className="space-y-4">
            <header className="flex flex-wrap items-end justify-between gap-3">
                <div><PageTitle title={translate("Performance appraisals")} fallback />
                    <p className="mt-1 text-sm text-muted-foreground">{translate("Regular employees. New hires use probation reviews.")}</p></div>
                <Link href="/hr1/performance/probation" className="text-sm underline underline-offset-4">{translate("Probation reviews")}</Link>
            </header>
            <FlashMessage />

            {props.appraisal && props.employee ? <div className="hr-split">
                <Card>
                    <CardHeader><CardTitle>{props.employee.full_name}  {translate("·")} {props.appraisal.cycle_name} <Badge variant="outline">{props.appraisal.status}</Badge></CardTitle>
                        <p className="text-sm text-muted-foreground">{props.employee.position_title ?? translate("Position")}  {translate("·")} {props.employee.department_name ?? translate("No department")}  {translate("·")} {props.appraisal.period_start}  {translate("to")} {props.appraisal.period_end}  {translate("· due")} {props.appraisal.due_date}</p>
                        <Link href={base + '?cycle=' + props.appraisal.cycle_id + '&tab=' + props.tab} className="text-sm underline">{translate("← Appraisal list")}</Link>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {props.appraisal.return_note && <div className="rounded-md border p-3 text-sm">{translate("Returned by HR:")} {props.appraisal.return_note}</div>}
                        <section className="space-y-3">
                            <h2 className="font-medium">{translate("KPI goals")} <span className="text-sm text-muted-foreground">({props.weightUsed}{translate("% of 100%)")}</span></h2>
                            {props.appraisal.goals.map((goal) => <div key={goal.goal_id} className="grid gap-3 rounded-md border p-3 md:grid-cols-[1fr_auto_110px_150px_auto] md:items-center">
                                <div><strong>{goal.title}</strong>{goal.measure && <p className="text-sm text-muted-foreground">{goal.measure}</p>}</div>
                                <span className="text-sm">{goal.weight}%</span><span className="text-sm">{translate("Self:")} {goal.self_score ?? '—'}</span>
                                {props.appraisal!.status === 'Manager review' || props.appraisal!.status === 'Returned'
                                    ? <select aria-label={'Manager score for ' + goal.title} className={control} required value={reviewForm.data.score[goal.goal_id] ?? String(goal.manager_score ?? '')}
                                        onChange={(event) => reviewForm.setData('score', { ...reviewForm.data.score, [goal.goal_id]: event.target.value })}>
                                        <option value="">{translate("Rate 1–5")}</option>{Object.entries(props.scores).map(([score, label]) => <option key={score} value={score}>{label}</option>)}
                                    </select> : <span className="text-sm">{translate("Manager:")} {goal.manager_score ?? '—'}</span>}
                                {props.canReview && props.appraisal!.status === 'Goal setting' && props.cycleOpen && <GoalRemove appraisalId={props.appraisal!.appraisal_id} goalId={goal.goal_id} tab={props.tab} />}
                            </div>)}
                            {props.appraisal.goals.length === 0 && <p className="text-sm text-muted-foreground">{translate("No goals yet.")}</p>}
                            {props.appraisal.self_comments && <p className="whitespace-pre-wrap text-sm"><strong>{translate("Employee self-review:")}</strong> {props.appraisal.self_comments}</p>}
                        </section>
                        {props.canReview && props.cycleOpen && props.appraisal.status === 'Goal setting' && <section className="space-y-3 border-t pt-4">
                            <h2 className="font-medium">{translate("Set goals")}</h2>
                            <form className="grid gap-3 sm:grid-cols-[1fr_1fr_100px_auto]" onSubmit={(event) => { event.preventDefault(); goalForm.post(base, { preserveScroll: true, onSuccess: () => goalForm.reset('title', 'measure') }); }}>
                                <input type="hidden" value={props.appraisal.appraisal_id} />
                                <Input required maxLength={150} placeholder={translate("Goal")} value={goalForm.data.title} onChange={(event) => goalForm.setData('title', event.target.value)} />
                                <Input maxLength={300} placeholder={translate("KPI / target")} value={goalForm.data.measure} onChange={(event) => goalForm.setData('measure', event.target.value)} />
                                <Input required type="number" min={5} max={100 - props.weightUsed} step={5} value={goalForm.data.weight} onChange={(event) => goalForm.setData('weight', event.target.value)} />
                                <Button disabled={goalForm.processing}>{translate("Add goal")}</Button>
                            </form>
                            <div className="flex flex-wrap gap-2">
                                {props.appraisal.goals.length === 0 && <SimpleAction appraisalId={props.appraisal.appraisal_id} tab={props.tab} action="load_standard" label={translate("Load standard hotel KPIs")} />}
                                <SimpleAction appraisalId={props.appraisal.appraisal_id} tab={props.tab} action="send_self" label={translate("Send to employee for self-review")} variant="default" />
                            </div>
                        </section>}
                        {props.canReview && props.cycleOpen && ['Manager review', 'Returned'].includes(props.appraisal.status) && <form className="space-y-3 border-t pt-4" onSubmit={(event) => { event.preventDefault(); reviewForm.post(base, { preserveScroll: true }); }}>
                            <h2 className="font-medium">{translate("Your evaluation")}</h2>
                            <label className="block space-y-1 text-sm"><span>{translate("Strengths")}</span><textarea required maxLength={3000} rows={3} className="w-full rounded-md border bg-background p-3" value={reviewForm.data.strengths} onChange={(event) => reviewForm.setData('strengths', event.target.value)} /></label>
                            <label className="block space-y-1 text-sm"><span>{translate("Areas to improve")}</span><textarea required maxLength={3000} rows={3} className="w-full rounded-md border bg-background p-3" value={reviewForm.data.improvements} onChange={(event) => reviewForm.setData('improvements', event.target.value)} /></label>
                            <label className="block space-y-1 text-sm"><span>{translate("Recommendation")}</span><select required className={control} value={reviewForm.data.recommendation} onChange={(event) => reviewForm.setData('recommendation', event.target.value)}>
                                <option value="">{translate("Choose recommendation")}</option>{props.recommendations.map((item) => <option key={item}>{item}</option>)}
                            </select></label>
                            <Button disabled={reviewForm.processing}>{translate("Submit to HR for approval")}</Button>
                        </form>}
                        {props.appraisal.status === 'Submitted' && props.canManage && props.cycleOpen && <section className="space-y-3 border-t pt-4">
                            {props.employeeIsSelf || props.appraisal.reviewed_by === currentUserId
                                ? <p className="text-sm text-muted-foreground">{translate("You rated this appraisal (or it is yours), so another HR approver must approve it.")}</p>
                                : <><h2 className="font-medium">{translate("HR approval")}</h2><p className="text-sm">{translate("Score")} {Number(props.appraisal.final_score ?? 0).toFixed(2)} / 5 · {props.appraisal.overall_rating}</p>
                                    <div className="flex flex-wrap items-end gap-3"><ApprovalAction appraisalId={props.appraisal.appraisal_id} tab={props.tab} action="approve" label={translate("Approve")} variant="default" />
                                        <ApprovalAction appraisalId={props.appraisal.appraisal_id} tab={props.tab} action="return" label={translate("Return to manager")} variant="outline" /></div></>}
                        </section>}
                        {props.appraisal.status === 'Approved' && <p className="text-sm">{translate("Final score")} {Number(props.appraisal.final_score ?? 0).toFixed(2)} / 5 · {props.appraisal.overall_rating}{props.appraisal.acknowledged_at ? translate(" · acknowledged") : ''}</p>}
                    </CardContent>
                </Card>
                <Card><CardHeader><CardTitle>{translate("HR3 attendance")}</CardTitle><p className="text-sm text-muted-foreground">{translate("Period start through today; saved when the manager submits.")}</p></CardHeader>
                    <CardContent className="space-y-2">{props.attendance && Object.entries(attendanceLabels).map(([key, label]) => <div key={key} className="flex justify-between gap-3 border-b py-2 text-sm"><span>{translate(label)}</span><strong>{props.attendance?.[key] ?? 0}</strong></div>)}
                        <h3 className="pt-3 font-medium">{translate("Rating scale")}</h3><p className="text-sm text-muted-foreground">{translate("4.50–5.00 Outstanding · 3.50–4.49 Exceeds · 2.50–3.49 Meets · 1.50–2.49 Needs improvement · below 1.50 Unsatisfactory")}</p>
                    </CardContent></Card>
            </div> : <div className="hr-split">
                <Card><CardHeader className="flex-row items-center justify-between"><CardTitle>{translate("Appraisal cycles")}</CardTitle>{props.cycles.length > 0 && <select className={control} aria-label={translate("Appraisal cycle")} value={props.cycle?.cycle_id ?? ''}
                    onChange={(event) => router.get(base, { cycle: event.target.value, tab: props.tab }, { preserveState: true })}>{props.cycles.map((cycle) => <option key={cycle.cycle_id} value={cycle.cycle_id}>{cycle.name}{cycle.status === 'Closed' ? translate(" (closed)") : ''}</option>)}</select>}</CardHeader>
                    <CardContent className="space-y-4">
                        {!props.cycle ? <p className="text-sm text-muted-foreground">{props.canManage ? translate("No appraisal cycle yet. Open one on the right.") : translate("HR has not opened an appraisal cycle yet.")}</p> : <>
                            <div className="grid gap-3 sm:grid-cols-4"><Stat label={translate("Employees")} value={props.stats.total} note={props.cycle.cycle_type + ' · due ' + props.cycle.due_date} /><Stat label={translate("Approved")} value={props.stats.approved} note={(props.stats.total ? Math.round(props.stats.approved * 100 / props.stats.total) : 0) + '% complete'} /><Stat label={translate("Average score")} value={props.stats.avg === null ? '—' : Number(props.stats.avg).toFixed(2)} note={translate("Approved ratings")} /><Stat label={translate("For HR")} value={props.counts.Submitted ?? 0} note={props.cycle.status} /></div>
                            <nav className="flex flex-wrap gap-2">{props.tabs.map((tab) => <Link key={tab.key} href={base + '?cycle=' + props.cycle!.cycle_id + '&tab=' + tab.key}
                                className={'rounded-full border px-3 py-1.5 text-sm ' + (props.tab === tab.key ? 'bg-primary text-primary-foreground' : 'hover:bg-muted')}>{tab.label} ({tabCount(props.counts, tab.key)})</Link>)}</nav>
                            <DataTable label={translate("Appraisal cycles")} rows={props.rows} rowKey={(row) => String(row.appraisal_id)} empty={translate("No appraisals in this list.")} columns={[
    { label: translate("Employee"), cell: (row) => <>{row.name}<span className="block text-xs text-muted-foreground">{row.position_title ?? '—'}  {translate("·")} {row.department_name ?? translate("No department")}{row.employee_id === props.employee?.employee_id ? translate(" · you") : ''}</span></> },
    { label: translate("Goals"), cell: (row) => row.goal_count },
    { label: translate("Status"), cell: (row) => <><Badge variant="outline">{row.status}</Badge>{row.acknowledged_at && <span className="ml-2 text-xs">{translate("Acknowledged")}</span>}</> },
    { label: translate("Score"), cell: (row) => row.final_score === null ? '—' : Number(row.final_score).toFixed(2) + ' · ' + row.overall_rating },
    { label: translate("Actions"), cell: (row) => <><Link className="underline" href={base + '?a=' + row.appraisal_id + '&tab=' + props.tab}>{translate("Open")}</Link></> },
]} />
                        </>}
                    </CardContent>
                </Card>
                <Card><CardHeader><CardTitle>{props.canManage ? translate("Open a new cycle") : translate("How appraisals work")}</CardTitle></CardHeader><CardContent className="space-y-4">
                    {props.canManage && <form className="space-y-3" onSubmit={(event) => { event.preventDefault(); cycleForm.post(base); }}>
                        <label className="block space-y-1 text-sm"><span>{translate("Name")}</span><Input required maxLength={100} value={cycleForm.data.name} onChange={(event) => cycleForm.setData('name', event.target.value)} /></label>
                        <label className="block space-y-1 text-sm"><span>{translate("Type")}<ManageTypesLink href="/hr1/performance/cycle-types" permission="performance.manage" /></span><select className={control + ' w-full'} value={cycleForm.data.cycle_type} onChange={(event) => cycleForm.setData('cycle_type', event.target.value)}>{props.cycleTypes.map((type) => <option key={type}>{type}</option>)}</select></label>
                        <div className="grid gap-2 sm:grid-cols-2"><label className="space-y-1 text-sm"><span>{translate("Period start")}</span><Input type="date" required value={cycleForm.data.period_start} onChange={(event) => cycleForm.setData('period_start', event.target.value)} /></label><label className="space-y-1 text-sm"><span>{translate("Period end")}</span><Input type="date" required value={cycleForm.data.period_end} onChange={(event) => cycleForm.setData('period_end', event.target.value)} /></label></div>
                        <label className="block space-y-1 text-sm"><span>{translate("Due date")}</span><Input type="date" required value={cycleForm.data.due_date} onChange={(event) => cycleForm.setData('due_date', event.target.value)} /></label>
                        <Button disabled={cycleForm.processing}>{translate("Open cycle")}</Button>
                    </form>}
                    {props.canManage && props.cycle?.status === 'Open' && <CycleClose cycleId={props.cycle.cycle_id} label={'Close ' + props.cycle.name} />}
                    <ol className="hr-timeline"><li>{translate("HR opens a cycle for active regular employees.")}</li><li>{translate("The manager sets goals with weights totaling 100%.")}</li><li>{translate("The employee completes a self-review.")}</li><li>{translate("The manager rates each goal with HR3 attendance attached.")}</li><li>{translate("HR approves without self-approval; the employee acknowledges.")}</li></ol>
                </CardContent></Card>
            </div>}
        </div>
    </>;
}

function Stat({ label, value, note }: { label: string; value: string | number; note: string }) {
    return <div className="rounded-md border p-3"><p className="text-xs text-muted-foreground">{label}</p><p className="text-2xl font-semibold">{value}</p><p className="text-xs text-muted-foreground">{note}</p></div>;
}

Appraisals.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;