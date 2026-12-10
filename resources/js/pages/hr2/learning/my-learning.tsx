import { Head, Link, useForm, usePage } from '@inertiajs/react';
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
        <label className="sr-only" htmlFor={'rating-' + session.session_id}>Rate {session.title}</label>
        <select id={'rating-' + session.session_id} required className="rounded-md border bg-background px-3 py-2 text-sm" value={form.data.rating} onChange={(event) => form.setData('rating', event.target.value)}>
            <option value="">Rate session</option>{[5, 4, 3, 2, 1].map((rating) => <option key={rating} value={rating}>{rating} {rating === 5 ? '★' : ''}</option>)}
        </select>
        <input aria-label="Feedback" maxLength={1000} className="rounded-md border bg-background px-3 py-2 text-sm" placeholder="Feedback" value={form.data.feedback} onChange={(event) => form.setData('feedback', event.target.value)} />
        <Button size="sm" disabled={form.processing}>Send</Button>
    </form>;
}

export default function MyLearning(props: Props) {
    const flash = usePage<{ flash?: { success?: string; warning?: string } }>().props.flash;
    if (props.certificate) {
        const certificate = props.certificate;
        return <><Head title="Certificate of completion" /><main className="space-y-6 p-4 md:p-6 print:p-0">
            <p className="print:hidden"><Link className="underline" href={base}>← My learning</Link> · <button className="underline" type="button" onClick={() => window.print()}>Print</button></p>
            <article className="mx-auto max-w-3xl border-4 border-double p-10 text-center print:border-black">
                <p className="text-sm uppercase tracking-[0.2em] text-blue-800">Certificate of completion</p>
                <h1 className="mt-8 text-3xl font-semibold">{certificate.name}</h1><p className="mt-4">has successfully completed</p>
                <h2 className="my-3 text-2xl font-semibold">{certificate.title}</h2>
                <p>with a score of {certificate.score}% on {new Date(certificate.completed_at.replace(' ', 'T')).toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' })}</p>
                <p className="mt-8 text-sm text-muted-foreground">ATIERA Hotel &amp; Restaurant · Certificate no. {certificate.certificate_no}</p>
            </article>
        </main></>;
    }
    return <><Head title="My learning" /><main className="space-y-6 p-4 md:p-6">
        <header><h1 className="text-2xl font-semibold">My learning</h1><p className="text-sm text-muted-foreground">Your courses, certificates and training sessions</p><Link className="text-sm underline" href="/hr2/learning/courses.php">Browse courses</Link></header>
        {(flash?.success || flash?.warning) && <p role="status" className="rounded border p-3 text-sm">{flash.success || flash.warning}</p>}
        <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
            <Card><CardHeader><CardTitle>My courses</CardTitle></CardHeader><CardContent><div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr className="border-b"><th className="p-2">Course</th><th className="p-2">Status</th><th className="p-2">Score</th><th className="p-2">Certificate</th></tr></thead><tbody>
                {props.enrollments.map((enrollment) => <tr key={enrollment.enrollment_id} className="border-b"><td className="p-2"><Link className="underline" href={'/hr2/learning/course.php?id=' + encodeURIComponent(enrollment.course_id)}>{enrollment.title}</Link>{Boolean(enrollment.is_mandatory) && <span className="ml-2 rounded border px-1.5 py-0.5 text-xs">Required</span>}</td><td className="p-2">{enrollment.status}</td><td className="p-2">{enrollment.score === null ? '—' : enrollment.score + '%'}</td><td className="p-2">{enrollment.certificate_no ? <Link className="underline" href={base + '?cert=' + encodeURIComponent(enrollment.enrollment_id)}>{enrollment.certificate_no}</Link> : '—'}</td></tr>)}
            </tbody></table>{props.enrollments.length === 0 && <p className="py-4 text-sm text-muted-foreground">You are not enrolled in any course. Browse Courses to start.</p>}</div></CardContent></Card>
            <Card><CardHeader><CardTitle>My training sessions</CardTitle></CardHeader><CardContent className="space-y-4">
                {props.sessions.map((session) => <article key={session.session_id} className="border-b pb-4 text-sm last:border-0"><strong>{session.title}</strong><p className="text-muted-foreground">{new Date(session.starts_at.replace(' ', 'T')).toLocaleString()} · {session.location || 'Location not set'}</p><p>{session.attendance} · {session.status}</p>
                    {session.attendance === 'Present' && !session.rating ? <SessionRating session={session} /> : session.rating ? <p className="mt-2">You rated {session.rating}/5</p> : null}</article>)}
                {props.sessions.length === 0 && <p className="text-sm text-muted-foreground">No training sessions.</p>}
            </CardContent></Card>
        </div>
    </main></>;
}
MyLearning.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
