import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';

type Props = {
    me: { name: string }; employee: { first_name: string; position_title: string | null; department_name: string | null; contract_name: string | null; hire_date: string | null } | null;
    quick: Array<[string, string]>;
    balances: Array<{ leave_name: string; total_days: number; used_days: number }>;
    shifts: Array<{ work_date: string; name: string; start_time: string; end_time: string }>;
    payslip: { payslip_id: string; net_pay: number; name: string; pay_date: string } | null;
    tasks: Array<{ title: string; due_date: string | null; action_url: string | null }>;
    courses: Array<{ course_id: string; title: string; status: string; is_mandatory: number }>;
    sessions: Array<{ title: string; starts_at: string; location: string | null }>;
    probation: { review_month: number; due_date: string; status: string } | null;
    kudos: number; benefits: Array<{ name: string; status: string }>;
    separation: { status: string; last_day: string | null } | null; toAcknowledge: number;
};
const day = (value: string | null, options?: Intl.DateTimeFormatOptions) => value ? new Date(value + (value.length === 10 ? 'T12:00:00' : '')).toLocaleDateString(undefined, options ?? { month: 'short', day: 'numeric' }) : '—';
const dateTime = (value: string) => new Date(value.replace(' ', 'T')).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });

function Stat({ label, value, note }: { label: string; value: string | number; note: ReactNode }) {
    return <Card><CardContent className="space-y-1 p-4"><p className="text-sm text-muted-foreground">{label}</p><p className="text-2xl font-semibold">{value}</p><div className="text-xs text-muted-foreground">{note}</div></CardContent></Card>;
}

export default function Home(props: Props) {
    const first = props.employee?.first_name || props.me.name;
    const nextShift = props.shifts[0];
    return <><Head title="Self-Service" /><main className="space-y-6 p-4 md:p-6">
        <header><h1 className="text-2xl font-semibold">Hello, {first}</h1><p className="text-sm text-muted-foreground">{[props.employee?.position_title, props.employee?.department_name, props.employee?.contract_name].filter(Boolean).join(' · ')}{props.employee?.hire_date ? ` · Since ${day(props.employee.hire_date)}` : ''}</p></header>
        <nav className="flex flex-wrap gap-2">{props.quick.map(([path, label]) => <a key={path} className="rounded-md border px-3 py-2 text-sm hover:bg-muted" href={path}>{label}</a>)}</nav>
        {props.toAcknowledge > 0 && <p role="status" className="rounded border p-3 text-sm">{props.toAcknowledge} announcement(s) or policies need your “I have read this”. <a className="underline" href="/shared/announcements/board.php">Read them now</a></p>}
        {props.separation && <p role="status" className="rounded border border-amber-600 p-3 text-sm">Your separation is {props.separation.status}. Last day: {day(props.separation.last_day)}.</p>}
        <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Stat label="Latest net pay" value={props.payslip ? `₱${Number(props.payslip.net_pay).toLocaleString()}` : '—'} note={props.payslip ? <>{props.payslip.name} · <a className="underline" href={'/hr2/ess/payslips.php?id=' + encodeURIComponent(props.payslip.payslip_id)}>View payslip</a></> : 'No released payslip yet'} />
            <Stat label="Next shift" value={nextShift ? day(nextShift.work_date, { weekday: 'short', month: 'short', day: 'numeric' }) : '—'} note={nextShift ? `${nextShift.name} · ${nextShift.start_time.slice(0, 5)}–${nextShift.end_time.slice(0, 5)}` : 'No shift in the next 7 days'} />
            <Stat label="Open onboarding tasks" value={props.tasks.length} note={props.probation ? `Probation review month ${props.probation.review_month} due ${day(props.probation.due_date)}` : 'No probation review pending'} />
            <Stat label="Recognitions received" value={props.kudos} note={<a className="underline" href="/hr1/recognition/wall.php">Recognition wall</a>} />
        </section>
        <section className="grid items-start gap-4 xl:grid-cols-3">
            <Card><CardHeader><CardTitle>Leave balances <span className="text-sm font-normal text-muted-foreground">HR3</span></CardTitle></CardHeader><CardContent className="space-y-4">
                {props.balances.map((balance) => { const left = Math.max(0, Number(balance.total_days) - Number(balance.used_days)); const percent = Number(balance.total_days) > 0 ? Math.round(left / Number(balance.total_days) * 100) : 0; return <div key={balance.leave_name} className="grid grid-cols-[100px_1fr_40px] items-center gap-2 text-sm"><span>{balance.leave_name}</span><div className="h-2 overflow-hidden rounded bg-muted"><div className="h-full bg-primary" style={{ width: percent + '%' }} /></div><span className="text-right">{left.toFixed(1).replace(/\.0$/, '')}</span></div>; })}
                {props.balances.length === 0 && <p className="text-sm text-muted-foreground">No leave balances yet.</p>}
            </CardContent></Card>
            <Card><CardHeader><CardTitle>This week’s shifts <span className="text-sm font-normal text-muted-foreground">HR3</span></CardTitle></CardHeader><CardContent className="space-y-3">
                {props.shifts.map((shift) => <div key={shift.work_date + shift.name} className="flex justify-between gap-2 border-b pb-2 text-sm"><span>{day(shift.work_date, { weekday: 'short', month: 'short', day: 'numeric' })}</span><span>{shift.name} · {shift.start_time.slice(0, 5)}–{shift.end_time.slice(0, 5)}</span></div>)}
                {props.shifts.length === 0 && <p className="text-sm text-muted-foreground">No shifts scheduled.</p>}
            </CardContent></Card>
            <Card><CardHeader><CardTitle>To do</CardTitle></CardHeader><CardContent className="space-y-3">
                {props.tasks.map((task, index) => <div key={index} className="rounded border p-3 text-sm"><strong>{task.title}</strong><p className="text-xs text-muted-foreground">Onboarding · due {day(task.due_date)}</p></div>)}
                {props.courses.map((course) => <Link key={course.course_id} href={'/hr2/learning/course?id=' + encodeURIComponent(course.course_id)} className="block rounded border p-3 text-sm"><strong>{course.title}</strong><p className="text-xs text-muted-foreground">Course · {course.status}{Boolean(course.is_mandatory) ? ' · required' : ''}</p></Link>)}
                {props.sessions.map((session, index) => <div key={index} className="rounded border p-3 text-sm"><strong>{session.title}</strong><p className="text-xs text-muted-foreground">Training · {dateTime(session.starts_at)} · {session.location || 'TBA'}</p></div>)}
                {!props.tasks.length && !props.courses.length && !props.sessions.length && <p className="text-sm text-muted-foreground">You are all caught up.</p>}
            </CardContent></Card>
        </section>
        {props.benefits.length > 0 && <Card><CardHeader><CardTitle>My benefits <span className="text-sm font-normal text-muted-foreground">HR4</span></CardTitle></CardHeader><CardContent className="flex flex-wrap gap-3">{props.benefits.map((benefit) => <span key={benefit.name} className="rounded border px-3 py-2 text-sm">{benefit.name} · {benefit.status}</span>)}</CardContent></Card>}
    </main></>;
}
Home.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
