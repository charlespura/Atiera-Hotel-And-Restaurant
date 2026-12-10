import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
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
    const flash = usePage<{ flash?: { success?: string; info?: string; warning?: string; danger?: string } }>().props.flash;
    const form = useForm({ review: props.review?.review_id ?? '', tab: props.tab, action: 'submit', rating: '', recommendation: '', comments: '' });
    const reviewUrl = (id: string) => base + '?' + new URLSearchParams({ review: id, tab: props.tab }).toString();

    return <>
        <Head title="Probation reviews" />
        <main className="mx-auto w-full max-w-7xl space-y-4 p-4 md:p-6">
            <header className="flex flex-wrap items-end justify-between gap-3">
                <div><p className="text-sm text-muted-foreground">HR1 / Performance</p><h1 className="text-2xl font-semibold">Probation reviews</h1>
                    <p className="mt-1 text-sm text-muted-foreground">Review new hires at month 3 and month 5; a different approver handles the decision.</p></div>
                <Link href="/hr1/performance/appraisals" className="text-sm underline underline-offset-4">Performance appraisals</Link>
            </header>
            {(flash?.success || flash?.info || flash?.warning) && <div role="status" className="rounded-md border p-3 text-sm">{flash.success ?? flash.info ?? flash.warning}</div>}
            {flash?.danger && <div role="alert" className="rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm">{flash.danger}</div>}
            <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1.5fr)_minmax(280px,0.7fr)]">
                <Card>
                    <CardHeader><CardTitle>{props.review && props.employee ? <>{props.employee.full_name} · month {props.review.review_month} <Badge variant="outline">{props.review.status}</Badge></> : 'Reviews'}</CardTitle></CardHeader>
                    <CardContent className="space-y-4">
                        {props.review && props.employee ? <>
                            <Link className="text-sm underline underline-offset-4" href={base + '?tab=' + props.tab}>← Review list</Link>
                            <p className="text-sm text-muted-foreground">{props.employee.position_title ?? 'Position'} · {props.employee.department_name ?? 'No department'} · hired {props.employee.hire_date ?? '—'} · {props.employee.contract_name ?? 'Contract'} · due {props.review.due_date}</p>
                            {props.review.attendance_summary && <h2 className="font-medium">HR3 attendance since hire</h2>}
                            {props.summary && <dl className="grid grid-cols-2 gap-x-4 gap-y-2 rounded-md border p-3 text-sm sm:grid-cols-3">
                                {Object.entries(facts).map(([key, label]) => <div key={key}><dt className="text-muted-foreground">{label}</dt><dd className="font-medium">{props.summary?.[key] ?? 0}</dd></div>)}
                            </dl>}
                            {props.canSubmit && ['Due', 'Returned'].includes(props.review.status) && <form className="space-y-3 border-t pt-4" onSubmit={(event) => { event.preventDefault(); form.post(base, { preserveScroll: true }); }}>
                                <input type="hidden" name="review" value={props.review.review_id} />
                                <label className="block space-y-1 text-sm"><span>Rating</span><select required className={control + ' w-full'} value={form.data.rating} onChange={(event) => form.setData('rating', event.target.value)}>
                                    <option value="">Select rating</option>{[5, 4, 3, 2, 1].map((score) => <option key={score} value={score}>{score} / 5</option>)}
                                </select></label>
                                <label className="block space-y-1 text-sm"><span>Recommendation</span><select required className={control + ' w-full'} value={form.data.recommendation} onChange={(event) => form.setData('recommendation', event.target.value)}>
                                    <option value="">Choose recommendation</option>{props.recommendations.map((recommendation) => <option key={recommendation}>{recommendation}</option>)}
                                </select></label>
                                <label className="block space-y-1 text-sm"><span>Comments</span><textarea required maxLength={5000} rows={4} className="w-full rounded-md border bg-background p-3" value={form.data.comments} onChange={(event) => form.setData('comments', event.target.value)} /></label>
                                <Button disabled={form.processing}>Submit for HR approval</Button>
                            </form>}
                            {props.review.status === 'Submitted' && <div className="space-y-3 border-t pt-4">
                                <p className="text-sm">Manager rating: {props.review.rating ?? '—'} / 5 · {props.review.recommendation}</p>
                                <p className="whitespace-pre-wrap text-sm">{props.review.comments}</p>
                                {props.canApprove && !props.reviewedByMe && <div className="flex flex-wrap gap-2"><DecisionButton reviewId={props.review.review_id} tab={props.tab} action="approve" label="Approve" variant="default" />
                                    <DecisionButton reviewId={props.review.review_id} tab={props.tab} action="return" label="Return to manager" variant="outline" /></div>}
                                {props.reviewedByMe && <p className="text-sm text-muted-foreground">You wrote this review, so another approver must decide it.</p>}
                            </div>}
                        </> : <>
                            <nav className="flex flex-wrap gap-2">{Object.entries(props.tabs).map(([key, label]) => <Link key={key} href={base + '?tab=' + key}
                                className={'rounded-full border px-3 py-1.5 text-sm ' + (props.tab === key ? 'bg-primary text-primary-foreground' : 'hover:bg-muted')}>{label}</Link>)}</nav>
                            <div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr className="border-b"><th className="p-2">Employee</th><th className="p-2">Review</th><th className="p-2">Due</th><th className="p-2">Status</th><th /></tr></thead><tbody>
                                {props.reviews.map((item) => <tr key={item.review_id} className="border-b"><td className="p-2">{item.name}<span className="block text-xs text-muted-foreground">{item.position_title ?? '—'} · {item.department_name ?? 'No department'} · hired {item.hire_date ?? '—'}</span></td>
                                    <td className="p-2">Month {item.review_month}</td><td className="p-2">{item.due_date}</td><td className="p-2"><Badge variant="outline">{item.status}</Badge></td>
                                    <td className="p-2"><Link className="underline" href={reviewUrl(item.review_id)}>Open</Link></td></tr>)}
                                {props.reviews.length === 0 && <tr><td className="p-4 text-muted-foreground" colSpan={5}>No reviews in this list.</td></tr>}
                            </tbody></table></div>
                        </>}
                    </CardContent>
                </Card>
                <Card><CardHeader><CardTitle>How probation works</CardTitle></CardHeader><CardContent><ol className="list-inside list-decimal space-y-2 text-sm text-muted-foreground">
                    <li>Hiring creates month-3 and month-5 reviews.</li><li>The manager submits a rating and HR3 attendance facts.</li><li>A different approver approves or returns it.</li><li>Final review with Regularize updates the contract and job history.</li>
                </ol></CardContent></Card>
            </div>
        </main>
    </>;
}

Probation.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;