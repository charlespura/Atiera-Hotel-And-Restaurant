import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router } from '@inertiajs/react';
import { type ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Leave = { leave_request_id: number; employee_id: string; status: 'Approved' | 'Pending'; leave_name: string; name: string; half_day: string | null };
type Blackout = { blackout_id: number; name: string; start_date: string; end_date: string; department_id: string | null };
type Holiday = { holiday_date: string; holiday_name: string; type_name: string; pay_rule: string };
type Props = { all: boolean; departments: { department_id: string; name: string }[]; departmentId: string; month: string; first: string; last: string; firstWeekday: number; daysInMonth: number; today: string; byDate: Record<string, Leave[]>; headcount: number; blackouts: Blackout[]; limit: number; holidays: Record<string, Holiday>; previous: string; next: string };
const base = '/hr3/leave/calendar';
const weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

export default function LeaveCalendar(props: Props) {
    const params = (month: string) => `${base}?month=${month}${props.all && props.departmentId ? `&department=${encodeURIComponent(props.departmentId)}` : ''}`;
    const days = Array.from({ length: props.daysInMonth }, (_, index) => index + 1);
    const slots: (number | null)[] = [...Array.from({ length: props.firstWeekday - 1 }, () => null), ...days];
    const blackoutNames = props.blackouts.map(item => `${item.name} (${item.start_date === item.end_date ? item.start_date : `${item.start_date} to ${item.end_date}`})`);
    const offLimit = Number(props.limit).toLocaleString(undefined, { maximumFractionDigits: 1 });
    const changeDepartment = (department: string) => router.get(base, { month: props.month, department: department || undefined }, { preserveScroll: true, preserveState: true });

    return <><Head title={translate("Leave calendar")}/><div className="space-y-5">
        <header><PageTitle title={translate("Leave calendar")} fallback /><p className="text-sm text-muted-foreground">{translate("See approved leave, pending requests, holidays, blackout dates, and daily staffing levels.")}</p><Link className="text-sm underline" href="/hr3/leave/assign-leave">{translate("Leave requests")}</Link></header>
        <Card><CardContent className="flex flex-wrap items-end justify-between gap-4 p-4"><div className="flex flex-wrap items-end gap-3"><label className="grid gap-1 text-sm font-medium">{translate("Month")}<input type="month" className="hr-input" value={props.month} onChange={event => router.get(base, { month: event.target.value, department: props.all && props.departmentId ? props.departmentId : undefined }, { preserveScroll: true })}/></label>{props.all && <label className="grid gap-1 text-sm font-medium">{translate("Department")}<select className="hr-input min-w-52" value={props.departmentId} onChange={event => changeDepartment(event.target.value)}><option value="">{translate("Everyone")}</option>{props.departments.map(department => <option key={department.department_id} value={department.department_id}>{department.name}</option>)}</select></label>}</div><nav className="flex gap-2"><Link className="ui-button ui-button-secondary" href={params(props.previous)}>← {monthName(props.previous)}</Link><Link className="ui-button ui-button-secondary" href={params(props.next)}>{monthName(props.next)} →</Link></nav><p className="w-full text-sm text-muted-foreground">{translate("Solid chips are approved; dashed chips are pending approval. A day turns amber when more than")} {offLimit}{translate("% of")} {props.departmentId ? translate("the department") : translate("staff")}  {translate("are on approved full-day leave. Red borders mark blackout dates. Current headcount:")} {props.headcount}.</p></CardContent></Card>
        {blackoutNames.length > 0 && <p role="status" className="rounded-md border border-amber-400 bg-amber-50 p-3 text-sm text-amber-950 dark:bg-amber-950 dark:text-amber-100">{translate("Blackout dates this month:")} {blackoutNames.join('; ')}{translate(". Planned leave cannot be filed then.")}</p>}
        <Card><CardHeader><CardTitle>{monthName(props.month)}</CardTitle></CardHeader><CardContent>
            <div className="hidden grid-cols-7 gap-2 md:grid">{weekdays.map(day => <div key={day} className="py-1 text-center text-xs font-semibold text-muted-foreground">{day}</div>)}{slots.map((day, index) => day === null ? <div key={`blank-${index}`} aria-hidden="true"/> : <CalendarDay key={day} day={day} props={props} mobile={false}/>)}</div>
            <div className="grid gap-2 md:hidden">{days.map(day => <CalendarDay key={day} day={day} props={props} mobile/>)}</div>
        </CardContent></Card>
    </div></>;
}

function CalendarDay({ day, props, mobile }: { day: number; props: Props; mobile: boolean }) {
    const date = `${props.month}-${String(day).padStart(2, '0')}`;
    const people = props.byDate[date] ?? [];
    const approvedOff = people.filter(person => person.status === 'Approved' && !person.half_day).length;
    const high = props.headcount > 0 && approvedOff / props.headcount * 100 > props.limit;
    const blackout = props.blackouts.some(item => date >= item.start_date && date <= item.end_date);
    const holiday = props.holidays[date];
    const dateLabel = mobile ? `${weekdays[(new Date(`${date}T12:00:00`).getDay() + 6) % 7]} ${day}` : `${weekdays[(new Date(`${date}T12:00:00`).getDay() + 6) % 7]} ${day}`;
    return <div className={`flex min-h-28 min-w-0 flex-col gap-1 rounded-lg border p-2 ${blackout ? 'border-red-400 bg-red-50 dark:bg-red-950/40' : 'bg-card'} ${date === props.today ? 'outline outline-2 outline-primary' : ''}`}>
        <div className="flex items-center justify-between gap-1 text-xs font-semibold"><span>{dateLabel}</span>{people.length > 0 && <span className={high ? 'text-amber-700 dark:text-amber-300' : 'text-muted-foreground'}>{approvedOff}  {translate("off")}</span>}</div>
        {holiday && <div className="truncate text-[11px] text-muted-foreground" title={holiday.holiday_name}>{holiday.holiday_name}</div>}
        {people.slice(0, 5).map(person => <div key={`${person.leave_request_id}-${date}`} className={`truncate rounded px-1.5 py-0.5 text-[11px] leading-tight ${person.status === 'Pending' ? 'border border-dashed bg-background text-muted-foreground' : 'bg-primary/10 text-primary'}`} title={`${person.name} · ${person.leave_name}${person.half_day ? ` (${person.half_day} half day)` : ''} · ${person.status}`}>{person.name}{person.half_day ? ' ½' : ''}</div>)}
        {people.length > 5 && <div className="text-[11px] text-muted-foreground">+{people.length - 5}  {translate("more")}</div>}
    </div>;
}

function monthName(value: string): string { return new Date(`${value}-01T12:00:00`).toLocaleDateString(undefined, { month: 'long', year: 'numeric' }); }

LeaveCalendar.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
