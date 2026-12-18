import { t as translate } from '@/lib/i18n';
import { FlashMessage, DataTable } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';

type Enrollment = { enrollment_id: string; course_id: string; title: string; is_mandatory: number; status: string; score: number | null; certificate_no: string | null };
type Session = { session_id: string; title: string; location: string | null; starts_at: string; status: string; attendance: string; rating: number | null };
type Certificate = { enrollment_id: string; employee_id: string; name: string; title: string; score: number; completed_at: string; certificate_no: string };
type Props = { certificate: Certificate | null; enrollments: Enrollment[]; sessions: Session[] };
const base = '/hr2/learning/my-learning';

function SessionRating({ session }: { session: Session }) {
    const form = useForm({ session_id: session.session_id, rating: '', feedback: '' });
    return <form className="mt-3 flex flex-wrap items-center gap-2" onSubmit={(event) => { event.preventDefault(); form.post(base, { preserveScroll: true }); }}>
        <label className="sr-only" htmlFor={'rating-' + session.session_id}>{translate("Rate")} {session.title}</label>
        <select id={'rating-' + session.session_id} required className="hr-input" value={form.data.rating} onChange={(event) => form.setData('rating', event.target.value)}>
            <option value="">{translate("Rate session")}</option>{[5, 4, 3, 2, 1].map((rating) => <option key={rating} value={rating}>{rating} {rating === 5 ? '★' : ''}</option>)}
        </select>
        <input aria-label={translate("Feedback")} maxLength={1000} className="hr-input" placeholder={translate("Feedback")} value={form.data.feedback} onChange={(event) => form.setData('feedback', event.target.value)} />
        <Button size="sm" disabled={form.processing}>{translate("Send")}</Button>
    </form>;
}

export default function MyLearning(props: Props) {
    if (props.certificate) {
        const certificate = props.certificate;
        return <><Head title={translate("Certificate of completion")} /><div className="space-y-6 print:p-0">
            <p className="print:hidden"><Link className="underline" href={base}>{translate("← My learning")}</Link>  {translate("·")} <button className="underline" type="button" onClick={() => window.print()}>{translate("Print")}</button></p>
            <article className="mx-auto max-w-3xl border-4 border-double p-10 text-center print:border-black">
                <p className="text-sm uppercase tracking-[0.2em] text-blue-800">{translate("Certificate of completion")}</p>
                <h1 className="mt-8 text-3xl font-semibold">{certificate.name}</h1><p className="mt-4">{translate("has successfully completed")}</p>
                <h2 className="my-3 text-2xl font-semibold">{certificate.title}</h2>
                <p>{translate("with a score of")} {certificate.score}{translate("% on")} {new Date(certificate.completed_at.replace(' ', 'T')).toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' })}</p>
                <p className="mt-8 text-sm text-muted-foreground">{translate("ATIERA Hotel & Restaurant · Certificate no.")} {certificate.certificate_no}</p>
            </article>
        </div></>;
    }
    return <><Head title={translate("My learning")} /><div className="space-y-6">
        <header><PageTitle title={translate("My learning")} fallback /><p className="text-sm text-muted-foreground">{translate("Your courses, certificates and training sessions")}</p><Link className="text-sm underline" href="/hr2/learning/courses">{translate("Browse courses")}</Link></header>
        <FlashMessage />
        <div className="hr-split">
            <Card><CardHeader><CardTitle>{translate("My courses")}</CardTitle></CardHeader><CardContent><div className="ui-table-scroll overflow-x-auto"><DataTable label={translate("My courses")} rows={props.enrollments} rowKey={(enrollment) => String(enrollment.enrollment_id)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Course"), cell: (enrollment) => <><Link className="underline" href={'/hr2/learning/course.php?id=' + encodeURIComponent(enrollment.course_id)}>{enrollment.title}</Link>{Boolean(enrollment.is_mandatory) && <span className="ml-2 rounded border px-1.5 py-0.5 text-xs">{translate("Required")}</span>}</> },
    { label: translate("Status"), cell: (enrollment) => enrollment.status },
    { label: translate("Score"), cell: (enrollment) => enrollment.score === null ? '—' : enrollment.score + '%' },
    { label: translate("Certificate"), cell: (enrollment) => enrollment.certificate_no ? <Link className="underline" href={base + '?cert=' + encodeURIComponent(enrollment.enrollment_id)}>{enrollment.certificate_no}</Link> : '—' },
]} />{props.enrollments.length === 0 && <p className="py-4 text-sm text-muted-foreground">{translate("You are not enrolled in any course. Browse Courses to start.")}</p>}</div></CardContent></Card>
            <Card><CardHeader><CardTitle>{translate("My training sessions")}</CardTitle></CardHeader><CardContent className="space-y-4">
                {props.sessions.map((session) => <article key={session.session_id} className="border-b pb-4 text-sm last:border-0"><strong>{session.title}</strong><p className="text-muted-foreground">{new Date(session.starts_at.replace(' ', 'T')).toLocaleString()}  {translate("·")} {session.location || translate("Location not set")}</p><p>{session.attendance}  {translate("·")} {session.status}</p>
                    {session.attendance === 'Present' && !session.rating ? <SessionRating session={session} /> : session.rating ? <p className="mt-2">{translate("You rated")} {session.rating}/5</p> : null}</article>)}
                {props.sessions.length === 0 && <p className="text-sm text-muted-foreground">{translate("No training sessions.")}</p>}
            </CardContent></Card>
        </div>
    </div></>;
}
MyLearning.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
