import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

const base = '/hr3/shift/assign-shift';

type Employee = { employee_id: string; employee_code: string | null; fullname: string; department_id: string };
type Holiday = { holiday_name: string; color_code: string; is_paid: number };
type Shift = { shift_id: string; shift_code: string; name: string; start_time: string; end_time: string };
type Week = {
    days: string[];
    employees: Employee[];
    cells: Record<string, Record<string, string>>;
    notes: Record<string, Record<string, string>>;
    restWork: Record<string, Record<string, boolean>>;
    leave: Record<string, Record<string, boolean>>;
    holidays: Record<string, Holiday>;
};
type Flash = { success?: string; warning?: string; danger?: string; info?: string };
type Props = {
    isManager: boolean;
    ownDepartment?: boolean;
    department?: string;
    departments?: { department_id: string; name: string }[];
    position?: string;
    positions?: { position_id: string; title: string }[];
    monday?: string;
    week?: Week;
    published?: boolean;
    stats?: { employees: number; today: number; week: number };
    shifts?: Shift[];
    monthStart?: string;
    monthEnd?: string;
    year?: number;
    month?: number;
    prev?: string;
    next?: string;
    draftWeeks?: string[];
    mine?: Record<string, { shift_id: string | null; status: string; notes: string | null; rest_day_work: number }>;
    myLeave?: Record<string, boolean>;
    monthHolidays?: Record<string, Holiday>;
    allShifts?: Record<string, Shift>;
    discord?: { discord_id?: string } | null;
    discordLink?: string | null;
    icsUrl?: string;
    feedUrl?: string | null;
};

function dateLabel(value: string, options: Intl.DateTimeFormatOptions = { month: 'short', day: 'numeric' }): string {
    return new Intl.DateTimeFormat('en', options).format(new Date(`${value}T12:00:00`));
}

function dateValue(value: Date): string {
    return `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, '0')}-${String(value.getDate()).padStart(2, '0')}`;
}

function timeLabel(value: string): string {
    return new Intl.DateTimeFormat('en', { hour: 'numeric', minute: '2-digit' }).format(new Date(`2000-01-01T${value}`));
}

function Notice({ flash }: { flash: Flash }) {
    return <div className="space-y-2">
        {(['danger', 'warning', 'success', 'info'] as const).map((kind) => flash[kind] && <p
            key={kind}
            role={kind === 'danger' || kind === 'warning' ? 'alert' : 'status'}
            className="rounded border p-3 text-sm"
        >{flash[kind]}</p>)}
    </div>;
}

function DiscordNotice({ discord, href }: { discord?: Props['discord']; href?: string | null }) {
    return <p className="rounded border p-3 text-sm">
        {discord?.discord_id
            ? 'Discord connected: you receive automatic shift notifications.'
            : <>Get automatic shift notifications through Discord. {href && <a className="underline" href={href}>Connect with Discord</a>}</>}
    </p>;
}

function ManagerRoster(props: Required<Pick<Props, 'week' | 'monday' | 'shifts' | 'departments' | 'positions' | 'stats'>> & Pick<Props, 'department' | 'position' | 'ownDepartment' | 'published'>) {
    const { week, monday, shifts, departments, positions, stats, department = '', position = '', ownDepartment = false, published = false } = props;
    const initialCells: Record<string, Record<string, string>> = {};
    const initialNotes: Record<string, Record<string, string>> = {};
    week.employees.forEach((employee) => {
        initialCells[employee.employee_id] = {};
        initialNotes[employee.employee_id] = {};
        week.days.forEach((day) => {
            initialCells[employee.employee_id][day] = week.cells[employee.employee_id]?.[day] ?? '';
            initialNotes[employee.employee_id][day] = week.notes[employee.employee_id]?.[day] ?? '';
        });
    });
    const form = useForm({
        action: 'save',
        department,
        role: position,
        week_start: monday,
        cell: initialCells,
        note: initialNotes,
        employees: [] as string[],
        fill_value: '',
        fill_days: [] as string[],
    });
    const submit = (action: 'save' | 'fill' | 'copy') => {
        if (action !== 'save' && !window.confirm(action === 'fill' ? 'Fill the ticked cells?' : 'Copy last week into this week?')) {
            return;
        }
        form.transform((data) => ({ ...data, action }));
        form.post(base, { preserveScroll: true });
    };
    const weekLink = (date?: string) => {
        const query = new URLSearchParams();
        if (!ownDepartment && department) query.set('department', department);
        if (position) query.set('role', position);
        if (date) query.set('week_start', date);
        const search = query.toString();
        return `${base}${search ? `?${search}` : ''}`;
    };
    const updateCell = (employeeId: string, date: string, value: string) => {
        form.setData('cell', { ...form.data.cell, [employeeId]: { ...form.data.cell[employeeId], [date]: value } });
    };
    const updateNote = (employeeId: string, date: string, value: string) => {
        form.setData('note', { ...form.data.note, [employeeId]: { ...form.data.note[employeeId], [date]: value } });
    };
    const toggleItem = (field: 'employees' | 'fill_days', value: string, checked: boolean) => {
        const current = form.data[field];
        form.setData(field, checked ? [...current, value] : current.filter((item) => item !== value));
    };
    const previous = new Date(`${monday}T12:00:00`);
    previous.setDate(previous.getDate() - 7);
    const next = new Date(`${monday}T12:00:00`);
    next.setDate(next.getDate() + 7);

    return <div className="space-y-6">
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {[['Employees', stats.employees, ownDepartment ? 'In your department' : 'All departments'],
                ['Scheduled today', stats.today, `No shift today: ${Math.max(0, stats.employees - stats.today)}`],
                ['Scheduled this week', stats.week, `No shift this week: ${Math.max(0, stats.employees - stats.week)}`],
                ['This roster', department ? (published ? 'Published' : 'Draft') : '—', department ? `Week of ${dateLabel(monday)}` : 'Choose a team']].map(([label, count, note]) =>
                <Card key={String(label)}><CardHeader><CardTitle>{label}</CardTitle></CardHeader><CardContent><strong className="text-2xl">{count}</strong><p className="text-sm text-muted-foreground">{note}</p></CardContent></Card>)}
        </div>

        <Card>
            <CardHeader><CardTitle>Weekly team roster <span className="text-sm font-normal text-muted-foreground">{dateLabel(monday, { month: 'long', day: 'numeric', year: 'numeric' })} – {dateLabel(week.days[6], { month: 'long', day: 'numeric', year: 'numeric' })}</span></CardTitle></CardHeader>
            <CardContent className="space-y-4">
                <form method="get" action={base} className="flex flex-wrap items-end gap-3">
                    <label className="space-y-1 text-sm"><span>Department</span><select name="department" defaultValue={department} disabled={ownDepartment} onChange={(event) => event.currentTarget.form?.requestSubmit()} className="block rounded border bg-background p-2">
                        <option value="">Select department…</option>{departments.map((item) => <option key={item.department_id} value={item.department_id}>{item.name}</option>)}
                    </select></label>
                    <label className="space-y-1 text-sm"><span>Position</span><select name="role" defaultValue={position} onChange={(event) => event.currentTarget.form?.requestSubmit()} className="block rounded border bg-background p-2">
                        <option value="">Select position…</option>{positions.map((item) => <option key={item.position_id} value={item.position_id}>{item.title}</option>)}
                    </select></label>
                    <label className="space-y-1 text-sm"><span>Week of</span><Input type="date" name="week_start" defaultValue={monday} onChange={(event) => event.currentTarget.form?.requestSubmit()} /></label>
                    <div className="flex gap-2"><Button asChild variant="outline"><Link href={weekLink(dateValue(previous))}>‹ Previous</Link></Button><Button asChild variant="outline"><Link href={weekLink()}>This week</Link></Button><Button asChild variant="outline"><Link href={weekLink(dateValue(next))}>Next ›</Link></Button></div>
                </form>
                {department && !published && <p className="rounded border p-3 text-sm">Draft: employees see this week once it is published. <a className="underline" href="/hr3/shift/publish.php">Publish roster</a></p>}
            </CardContent>
        </Card>

        {week.employees.length > 0 ? <div className="hr-split hr-split-form">
            <Card>
                <CardHeader><CardTitle>Schedule <a className="float-right text-sm font-normal underline" href={`/hr3/shift/pdfreport?${new URLSearchParams({ department, role: position, week_start: monday })}`} target="_blank" rel="noreferrer">PDF</a></CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <form id="rosterForm" onSubmit={(event) => { event.preventDefault(); submit('save'); }}>
                        <div className="ui-table-scroll overflow-x-auto"><table className="ui-table w-full min-w-[1050px] text-left text-sm">
                            <thead><tr className="border-b"><th className="min-w-48 p-2">Employee</th>{week.days.map((day) => <th key={day} className="min-w-40 p-2 align-top" style={week.holidays[day]?.color_code?.match(/^#[0-9a-f]{6}$/i) ? { borderTop: `3px solid ${week.holidays[day].color_code}` } : undefined}>
                                {dateLabel(day, { weekday: 'short', month: 'short', day: 'numeric' })}{week.holidays[day] && <small className="block text-muted-foreground">{week.holidays[day].holiday_name}{Number(week.holidays[day].is_paid) ? '' : ' (unpaid)'}</small>}
                            </th>)}</tr></thead>
                            <tbody>{week.employees.map((employee) => <tr key={employee.employee_id} className="border-b align-top">
                                <td className="p-2"><label className="flex items-start gap-2"><input type="checkbox" checked={form.data.employees.includes(employee.employee_id)} onChange={(event) => toggleItem('employees', employee.employee_id, event.target.checked)} /><span><strong>{employee.fullname}</strong>{employee.employee_code && <small className="block text-muted-foreground">{employee.employee_code}</small>}</span></label></td>
                                {week.days.map((day) => {
                                    const locked = Boolean(week.leave[employee.employee_id]?.[day]) || Boolean(week.holidays[day] && !Number(week.holidays[day].is_paid));
                                    return <td key={day} className="space-y-1 p-2">
                                        {locked ? <span className="text-xs text-muted-foreground">{week.leave[employee.employee_id]?.[day] ? 'On leave' : 'Unpaid holiday'}</span> : <select aria-label={`${employee.fullname} ${dateLabel(day, { weekday: 'long', month: 'long', day: 'numeric' })}`} value={form.data.cell[employee.employee_id]?.[day] ?? ''} onChange={(event) => updateCell(employee.employee_id, day, event.target.value)} className="w-full rounded border bg-background p-2">
                                            <option value="">{week.holidays[day] ? 'Holiday · Off' : 'Off'}</option><option value="rest">Rest day</option>
                                            {shifts.map((shift) => <option key={shift.shift_id} value={shift.shift_id}>{shift.shift_code} ({timeLabel(shift.start_time)}–{timeLabel(shift.end_time)})</option>)}
                                        </select>}
                                        {week.restWork[employee.employee_id]?.[day] && <small className="block text-muted-foreground">Rest-day work</small>}
                                        <Input maxLength={500} placeholder="Note" aria-label={`Note for ${employee.fullname} on ${dateLabel(day)}`} value={form.data.note[employee.employee_id]?.[day] ?? ''} onChange={(event) => updateNote(employee.employee_id, day, event.target.value)} />
                                    </td>;
                                })}
                            </tr>)}</tbody>
                        </table></div>
                        <div className="mt-4 flex flex-wrap items-center gap-3"><Button disabled={form.processing} type="submit">Save changes</Button><span className="text-sm text-muted-foreground">Only changed cells are saved. Each is checked for leave, clock-ins, payroll and rest between shifts.</span></div>
                    </form>
                    {Object.entries(form.errors).map(([field, message]) => <p key={field} role="alert" className="text-sm text-destructive">{message}</p>)}
                </CardContent>
            </Card>
            <Card><CardHeader><CardTitle>Quick fill</CardTitle></CardHeader><CardContent className="space-y-4">
                <label className="block space-y-1 text-sm"><span>Value</span><select value={form.data.fill_value} onChange={(event) => form.setData('fill_value', event.target.value)} className="w-full rounded border bg-background p-2">
                    <option value="">Off / remove shift</option><option value="rest">Rest day</option>{shifts.map((shift) => <option key={shift.shift_id} value={shift.shift_id}>{shift.shift_code} ({timeLabel(shift.start_time)}–{timeLabel(shift.end_time)})</option>)}
                </select></label>
                <fieldset className="space-y-2 text-sm"><legend>Days</legend><div className="flex flex-wrap gap-3">{week.days.map((day, index) => <label key={day} className="flex items-center gap-1"><input type="checkbox" checked={form.data.fill_days.includes(String(index))} onChange={(event) => toggleItem('fill_days', String(index), event.target.checked)} />{dateLabel(day, { weekday: 'short' })}</label>)}</div></fieldset>
                <p className="text-xs text-muted-foreground">Tick employees in the grid. Unsaved grid changes are not kept.</p>
                <Button className="w-full" disabled={form.processing} onClick={() => submit('fill')}>Apply to ticked</Button>
                <Button className="w-full" variant="outline" disabled={form.processing} onClick={() => submit('copy')}>Copy previous week</Button>
            </CardContent></Card>
        </div> : position ? <Card><CardContent className="py-5 text-sm text-muted-foreground">There are no employees in this department and position.</CardContent></Card> : null}
    </div>;
}

function EmployeeSchedule(props: Required<Pick<Props, 'monthStart' | 'monthEnd' | 'year' | 'month' | 'mine' | 'myLeave' | 'monthHolidays' | 'allShifts'>> & Pick<Props, 'prev' | 'next' | 'draftWeeks' | 'icsUrl' | 'feedUrl'>) {
    const { monthStart, year, month, prev, next, draftWeeks = [], mine, myLeave, monthHolidays, allShifts, icsUrl, feedUrl } = props;
    const reset = useForm({ action: 'reset_calendar_link' });
    const date = new Date(`${monthStart}T12:00:00`);
    const daysInMonth = new Date(year, month, 0).getDate();
    const cells: (string | null)[] = [...Array(date.getDay()).fill(null), ...Array.from({ length: daysInMonth }, (_, index) => `${monthStart.slice(0, 8)}${String(index + 1).padStart(2, '0')}`)];
    while (cells.length % 7 !== 0) cells.push(null);
    const weeks = Array.from({ length: cells.length / 7 }, (_, index) => cells.slice(index * 7, index * 7 + 7));
    const monthLink = (value: string | undefined) => value ? `${base}?year=${value.slice(0, 4)}&month=${value.slice(5, 7)}` : base;
    const webcal = feedUrl?.replace(/^https?:/, 'webcal:');
    const today = dateValue(new Date());

    return <Card>
        <CardHeader><div className="flex flex-wrap items-center justify-between gap-3"><CardTitle>{date.toLocaleDateString('en', { month: 'long', year: 'numeric' })}</CardTitle><div className="flex gap-2"><Button asChild variant="outline"><Link href={monthLink(prev)}>‹ Previous</Link></Button><Button asChild variant="outline"><Link href={monthLink(next)}>Next ›</Link></Button></div></div></CardHeader>
        <CardContent className="space-y-4">
            {draftWeeks.length > 0 && <p className="rounded border p-3 text-sm">Not published yet: the week{draftWeeks.length > 1 ? 's' : ''} of {draftWeeks.map((draftWeek) => dateLabel(draftWeek)).join(', ')}. Your manager sends your schedule when it is ready.</p>}
            <div className="flex flex-wrap gap-2"><Button asChild><a href={icsUrl}>Download ICS file</a></Button>{feedUrl && <><Button asChild variant="outline"><a href={`https://calendar.google.com/calendar/render?cid=${encodeURIComponent(webcal ?? '')}`} target="_blank" rel="noreferrer">Add to Google Calendar</a></Button><Button asChild variant="outline"><a href={webcal}>Sync to device</a></Button></>}</div>
            {feedUrl && <details className="rounded border p-3 text-sm"><summary className="cursor-pointer">Your private calendar link</summary><p className="my-3 text-muted-foreground">Google Calendar and your phone read your published schedule from this link. Anyone who has it can see your schedule, so do not share it.</p><div className="flex flex-wrap items-center gap-2"><Input readOnly value={feedUrl} onFocus={(event) => event.currentTarget.select()} aria-label="Private calendar link" className="min-w-72 flex-1" /><form onSubmit={(event) => { event.preventDefault(); if (window.confirm('Reset your calendar link? Calendars that use the old link stop updating.')) reset.post(`${base}?year=${year}&month=${month}`); }}><Button variant="outline" disabled={reset.processing}>Reset link</Button></form></div></details>}
            <div className="ui-table-scroll overflow-x-auto"><table className="ui-table w-full min-w-[720px] table-fixed text-left text-sm"><thead><tr className="border-b">{['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].map((day) => <th key={day} className="p-2">{day}</th>)}</tr></thead><tbody>
                {weeks.map((week, index) => <tr key={index} className="border-b">{week.map((day, column) => {
                    if (!day) return <td key={`empty-${index}-${column}`} className="h-28 align-top" />;
                    const schedule = mine[day];
                    const holiday = monthHolidays[day];
                    const shift = schedule?.shift_id ? allShifts[schedule.shift_id] : null;
                    return <td key={day} className={`h-28 min-w-24 align-top p-2 ${day === today ? 'bg-accent/30' : ''}`}>
                        <strong>{Number(day.slice(-2))}</strong><div className="mt-1 space-y-1">
                            {myLeave[day] ? <span className="block text-xs text-blue-700">On leave</span>
                                : holiday && !Number(holiday.is_paid) ? <span className="block text-xs text-muted-foreground">{holiday.holiday_name} (unpaid)</span>
                                    : schedule?.status === 'scheduled' && shift ? <><span className="block font-medium">{shift.shift_code}</span><small>{timeLabel(shift.start_time)}–{timeLabel(shift.end_time)}</small>{Number(schedule.rest_day_work) === 1 && <small className="block text-muted-foreground">Rest-day work</small>}</>
                                        : schedule?.status === 'rest_day' ? <span className="block text-xs text-muted-foreground">Rest day</span>
                                            : <span className="block text-xs text-muted-foreground">Off</span>}
                            {holiday && Number(holiday.is_paid) === 1 && <small className="block text-muted-foreground">{holiday.holiday_name}</small>}
                            {schedule?.notes && <small className="block">{schedule.notes}</small>}
                        </div>
                    </td>;
                })}</tr>)}
            </tbody></table></div>
        </CardContent>
    </Card>;
}

export default function AssignShift(props: Props) {
    const flash = usePage<{ flash?: Flash }>().props.flash ?? {};
    return <><Head title={props.isManager ? 'Roster' : 'My schedule'} /><div className="space-y-6">
        <header><PageTitle title={props.isManager ? 'Assign shift' : 'My schedule'} fallback /><p className="text-sm text-muted-foreground">{props.isManager ? 'Plan and review your team’s weekly roster.' : 'Your published work schedule and calendar.'}</p></header>
        <Notice flash={flash} />
        <DiscordNotice discord={props.discord} href={props.discordLink} />
        {props.isManager && props.week && props.monday && props.shifts && props.departments && props.positions && props.stats
            ? <ManagerRoster key={`${props.department}:${props.position}:${props.monday}`} week={props.week} monday={props.monday} shifts={props.shifts}
                departments={props.departments} positions={props.positions} stats={props.stats} department={props.department} position={props.position}
                ownDepartment={props.ownDepartment} published={props.published} />
            : !props.isManager && props.monthStart && props.year && props.month && props.mine && props.myLeave && props.monthHolidays && props.allShifts
                ? <EmployeeSchedule monthStart={props.monthStart} monthEnd={props.monthEnd ?? props.monthStart} year={props.year} month={props.month}
                    prev={props.prev} next={props.next} draftWeeks={props.draftWeeks} mine={props.mine} myLeave={props.myLeave}
                    monthHolidays={props.monthHolidays} allShifts={props.allShifts} icsUrl={props.icsUrl} feedUrl={props.feedUrl} />
                : null}
    </div></>;
}

AssignShift.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
