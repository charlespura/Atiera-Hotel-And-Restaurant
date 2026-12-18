import { t as translate } from '@/lib/i18n';
import { FlashMessage, DataTable } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';

type Employee = { employee_id: string; full_name: string; hire_date: string | null; contract_name: string | null; position_title: string | null; department_name: string | null };
type Review = {
    review_id: string; employee_id: string; review_month: number; due_date: string; status: string; rating: number | null;
    recommendation: string | null; comments: string | null; reviewed_by: string | null; attendance_summary: string | null;
};
type ReviewRow = Review & { name: string; hire_date: string | null; department_name: string | null; position_title: string | null };
type Summary = Record<string, string | number>;
type Props = {
    employee: Employee | null; review: Review | null; reviews: ReviewRow[]; summary: Summary | null; tab: string;
    tabs: Record<string, string>; canSubmit: boolean; canApprove: boolean; reviewedByMe: boolean; recommendations: string[];
};
const base = '/hr1/performance/probation';
const control = 'h-9 rounded-md border bg-background px-3 text-sm';
const facts: Record<string, string> = {
    scheduled_days: 'Scheduled days', days_present: 'Days present', late_minutes: 'Late minutes', undertime_hours: 'Undertime hours',
    anomalies: 'Attendance exceptions', absences: 'Absences', leave_days: 'Approved leave days',
};

function DecisionButton({ reviewId, tab, action, label, variant }: { reviewId: string; tab: string; action: string; label: string; variant: 'default' | 'outline' }) {
    const decision = useForm({ review: reviewId, tab, action });
    return <form onSubmit={(event) => { event.preventDefault(); decision.post(base, { preserveScroll: true }); }}><Button variant={variant} disabled={decision.processing}>{label}</Button></form>;
}

export default function Probation(props: Props) {
    const form = useForm({ review: props.review?.review_id ?? '', tab: props.tab, action: 'submit', rating: '', recommendation: '', comments: '' });
    const reviewUrl = (id: string) => base + '?' + new URLSearchParams({ review: id, tab: props.tab }).toString();

    return <>
        <Head title={translate("Probation reviews")} />
        <div className="space-y-4">
            <header className="flex flex-wrap items-end justify-between gap-3">
                <div><PageTitle title={translate("Probation reviews")} fallback />
                    <p className="mt-1 text-sm text-muted-foreground">{translate("Review new hires at month 3 and month 5; a different approver handles the decision.")}</p></div>
                <Link href="/hr1/performance/appraisals" className="text-sm underline underline-offset-4">{translate("Performance appraisals")}</Link>
            </header>
            <FlashMessage />
            <div className="hr-split">
                <Card>
                    <CardHeader><CardTitle>{props.review && props.employee ? <>{props.employee.full_name}  {translate("· month")} {props.review.review_month} <Badge variant="outline">{props.review.status}</Badge></> : translate("Reviews")}</CardTitle></CardHeader>
                    <CardContent className="space-y-4">
                        {props.review && props.employee ? <>
                            <Link className="text-sm underline underline-offset-4" href={base + '?tab=' + props.tab}>{translate("← Review list")}</Link>
                            <p className="text-sm text-muted-foreground">{props.employee.position_title ?? translate("Position")}  {translate("·")} {props.employee.department_name ?? translate("No department")}  {translate("· hired")} {props.employee.hire_date ?? '—'}  {translate("·")} {props.employee.contract_name ?? translate("Contract")}  {translate("· due")} {props.review.due_date}</p>
                            {props.review.attendance_summary && <h2 className="font-medium">{translate("HR3 attendance since hire")}</h2>}
                            {props.summary && <dl className="grid grid-cols-2 gap-x-4 gap-y-2 rounded-md border p-3 text-sm sm:grid-cols-3">
                                {Object.entries(facts).map(([key, label]) => <div key={key}><dt className="text-muted-foreground">{label}</dt><dd className="font-medium">{props.summary?.[key] ?? 0}</dd></div>)}
                            </dl>}
                            {props.canSubmit && ['Due', 'Returned'].includes(props.review.status) && <form className="space-y-3 border-t pt-4" onSubmit={(event) => { event.preventDefault(); form.post(base, { preserveScroll: true }); }}>
                                <input type="hidden" name="review" value={props.review.review_id} />
                                <label className="block space-y-1 text-sm"><span>{translate("Rating")}</span><select required className={control + ' w-full'} value={form.data.rating} onChange={(event) => form.setData('rating', event.target.value)}>
                                    <option value="">{translate("Select rating")}</option>{[5, 4, 3, 2, 1].map((score) => <option key={score} value={score}>{score} / 5</option>)}
                                </select></label>
                                <label className="block space-y-1 text-sm"><span>{translate("Recommendation")}</span><select required className={control + ' w-full'} value={form.data.recommendation} onChange={(event) => form.setData('recommendation', event.target.value)}>
                                    <option value="">{translate("Choose recommendation")}</option>{props.recommendations.map((recommendation) => <option key={recommendation}>{recommendation}</option>)}
                                </select></label>
                                <label className="block space-y-1 text-sm"><span>{translate("Comments")}</span><textarea required maxLength={5000} rows={4} className="w-full rounded-md border bg-background p-3" value={form.data.comments} onChange={(event) => form.setData('comments', event.target.value)} /></label>
                                <Button disabled={form.processing}>{translate("Submit for HR approval")}</Button>
                            </form>}
                            {props.review.status === 'Submitted' && <div className="space-y-3 border-t pt-4">
                                <p className="text-sm">{translate("Manager rating:")} {props.review.rating ?? '—'} / 5 · {props.review.recommendation}</p>
                                <p className="whitespace-pre-wrap text-sm">{props.review.comments}</p>
                                {props.canApprove && !props.reviewedByMe && <div className="flex flex-wrap gap-2"><DecisionButton reviewId={props.review.review_id} tab={props.tab} action="approve" label={translate("Approve")} variant="default" />
                                    <DecisionButton reviewId={props.review.review_id} tab={props.tab} action="return" label={translate("Return to manager")} variant="outline" /></div>}
                                {props.reviewedByMe && <p className="text-sm text-muted-foreground">{translate("You wrote this review, so another approver must decide it.")}</p>}
                            </div>}
                        </> : <>
                            <nav className="flex flex-wrap gap-2">{Object.entries(props.tabs).map(([key, label]) => <Link key={key} href={base + '?tab=' + key}
                                className={'rounded-full border px-3 py-1.5 text-sm ' + (props.tab === key ? 'bg-primary text-primary-foreground' : 'hover:bg-muted')}>{label}</Link>)}</nav>
                            <DataTable label={translate("Records")} rows={props.reviews} rowKey={(item) => String(item.review_id)} empty={translate("No reviews in this list.")} columns={[
    { label: translate("Employee"), cell: (item) => <>{item.name}<span className="block text-xs text-muted-foreground">{item.position_title ?? '—'}  {translate("·")} {item.department_name ?? translate("No department")}  {translate("· hired")} {item.hire_date ?? '—'}</span></> },
    { label: translate("Review"), cell: (item) => <>{translate("Month")} {item.review_month}</> },
    { label: translate("Due"), cell: (item) => item.due_date },
    { label: translate("Status"), cell: (item) => <><Badge variant="outline">{item.status}</Badge></> },
    { label: translate("Actions"), cell: (item) => <><Link className="underline" href={reviewUrl(item.review_id)}>{translate("Open")}</Link></> },
]} />
                        </>}
                    </CardContent>
                </Card>
                <Card><CardHeader><CardTitle>{translate("How probation works")}</CardTitle></CardHeader><CardContent><ol className="hr-timeline">
                    <li>{translate("Hiring creates month-3 and month-5 reviews.")}</li><li>{translate("The manager submits a rating and HR3 attendance facts.")}</li><li>{translate("A different approver approves or returns it.")}</li><li>{translate("Final review with Regularize updates the contract and job history.")}</li>
                </ol></CardContent></Card>
            </div>
        </div>
    </>;
}

Probation.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;