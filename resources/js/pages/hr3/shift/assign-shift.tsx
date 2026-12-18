import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { ExportLinks } from '@/components/erp';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';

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
    exportLevel?: string;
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
            className="hr-alert hr-alert-info"
        >{flash[kind]}</p>)}
    </div>;
}

function DiscordNotice({ discord, href }: { discord?: Props['discord']; href?: string | null }) {
    return <p className="hr-alert hr-alert-info">
        {discord?.discord_id
            ? translate("Discord connected: you receive automatic shift notifications.")
            : <>{translate("Get automatic shift notifications through Discord.")} {href && <a className="underline" href={href}>{translate("Connect with Discord")}</a>}</>}
    </p>;
}

function changedRosterEntries(edits: Week['cells'], saved: Week['cells']) {
    const changes: Week['cells'] = {};
    for (const [employeeId, dates] of Object.entries(edits)) {
        for (const [day, value] of Object.entries(dates)) {
            if (value !== (saved[employeeId]?.[day] ?? '')) {
                (changes[employeeId] ??= {})[day] = value;
            }
        }
    }
    return changes;
}

function ManagerRoster(props: Required<Pick<Props, 'week' | 'monday' | 'shifts' | 'departments' | 'positions' | 'stats'>> & Pick<Props, 'department' | 'position' | 'ownDepartment' | 'published' | 'exportLevel'>) {
    const { week, monday, shifts, departments, positions, stats, department = '', position = '', ownDepartment = false, published = false, exportLevel } = props;
    const exportUrl = (format: 'pdf' | 'xlsx') => `/hr3/shift/pdfreport?${new URLSearchParams({
        department, role: position, week_start: monday, export: format,
    })}`;
    const [selected, setSelected] = useState<Set<string>>(() => new Set());
    const [fillValue, setFillValue] = useState('');
    const [replace, setReplace] = useState(false);
    const [previewOpen, setPreviewOpen] = useState(false);
    const [fillMessage, setFillMessage] = useState('');
    const form = useForm({
        action: 'save',
        department,
        role: position,
        week_start: monday,
        cell: {} as Record<string, Record<string, string>>,
        note: {} as Record<string, Record<string, string>>,
    });
    const submit = (action: 'save' | 'copy') => {
        if (action === 'copy' && !window.confirm(translate("Copy last week into this week? This may replace existing assignments."))) {
            return;
        }
        form.transform((data) => ({
            ...data, action,
            cell: changedRosterEntries(data.cell, week.cells),
            note: changedRosterEntries(data.note, week.notes),
        }));
        form.post(base, {
            preserveScroll: true,
            onSuccess: () => {
                form.setDefaults({ cell: {}, note: {} });
                form.setData((data) => ({ ...data, cell: {}, note: {} }));
                setSelected(new Set());
                setFillMessage('');
            },
        });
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
    const toggleSelection = (keys: string[], checked: boolean) => {
        setSelected((current) => {
            const nextSelection = new Set(current);
            for (const key of keys) {
                if (checked) nextSelection.add(key);
                else nextSelection.delete(key);
            }
            return nextSelection;
        });
    };
    const rosterCells = week.employees.flatMap((employee) => week.days.map((day) => {
        const employeeId = employee.employee_id;
        return {
            key: `${employeeId}:${day}`, employeeId, day, name: employee.fullname,
            value: form.data.cell[employeeId]?.[day] ?? week.cells[employeeId]?.[day] ?? '',
            locked: week.leave[employeeId]?.[day] ? 'Approved leave'
                : week.holidays[day] && !Number(week.holidays[day].is_paid) ? 'Unpaid holiday' : '',
        };
    }));
    const cellsByKey = new Map(rosterCells.map((cell) => [cell.key, cell]));
    const targetShift = fillValue === 'clear' ? '' : fillValue;
    const preview = rosterCells.filter((cell) => selected.has(cell.key)).map((cell) => {
        const outcome = cell.locked || (cell.value === targetShift ? 'Already matches'
            : cell.value === '' ? 'Add' : !replace ? 'Keep existing' : targetShift === '' ? 'Clear' : 'Replace');
        return { ...cell, outcome };
    });
    const changes = preview.filter(({ outcome }) => ['Add', 'Replace', 'Clear'].includes(outcome));
    const shiftLabel = (value: string) => {
        if (value === '') return 'Unassigned';
        if (value === 'rest') return 'Rest day';
        const shift = shifts.find(({ shift_id }) => shift_id === value);
        return shift ? `${shift.shift_code} (${timeLabel(shift.start_time)}–${timeLabel(shift.end_time)})` : 'Existing shift';
    };
    const applyFill = () => {
        const cell = structuredClone(form.data.cell);
        for (const { employeeId, day } of changes) {
            (cell[employeeId] ??= {})[day] = targetShift;
        }
        form.setData('cell', cell);
        setPreviewOpen(false);
        setSelected(new Set());
        setFillMessage(`${changes.length} changes added to the roster. Save changes to confirm them.`);
    };
    const dirty = Object.keys(changedRosterEntries(form.data.cell, week.cells)).length > 0
        || Object.keys(changedRosterEntries(form.data.note, week.notes)).length > 0;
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
            <CardHeader><CardTitle>{translate("Weekly team roster")} <span className="text-sm font-normal text-muted-foreground">{dateLabel(monday, { month: 'long', day: 'numeric', year: 'numeric' })} – {dateLabel(week.days[6], { month: 'long', day: 'numeric', year: 'numeric' })}</span></CardTitle></CardHeader>
            <CardContent className="space-y-4">
                <form method="get" action={base} className="flex flex-wrap items-end gap-3">
                    <label className="space-y-1 text-sm"><span>{translate("Department")}</span><select name="department" defaultValue={department} disabled={ownDepartment} onChange={(event) => event.currentTarget.form?.requestSubmit()} className="block rounded border bg-background p-2">
                        <option value="">{translate("Select department…")}</option>{departments.map((item) => <option key={item.department_id} value={item.department_id}>{item.name}</option>)}
                    </select></label>
                    <label className="space-y-1 text-sm"><span>{translate("Position")}</span><select name="role" disabled={!department || positions.length === 0} defaultValue={position} onChange={(event) => event.currentTarget.form?.requestSubmit()} className="block rounded border bg-background p-2">
                        <option value="">{!department ? translate("Select department first") : positions.length ? translate("Select position") : translate("No positions available")}</option>{positions.map((item) => <option key={item.position_id} value={item.position_id}>{item.title}</option>)}
                    </select></label>
                    <label className="space-y-1 text-sm"><span>{translate("Week of")}</span><Input type="date" name="week_start" defaultValue={monday} onChange={(event) => event.currentTarget.form?.requestSubmit()} /></label>
                    <div className="flex gap-2"><Button asChild variant="outline"><Link href={weekLink(dateValue(previous))}>{translate("‹ Previous")}</Link></Button><Button asChild variant="outline"><Link href={weekLink()}>{translate("This week")}</Link></Button><Button asChild variant="outline"><Link href={weekLink(dateValue(next))}>{translate("Next ›")}</Link></Button></div>
                </form>
                {department && !published && <p className="hr-alert hr-alert-info">{translate("Draft: employees see this week once it is published.")} <a className="underline" href="/hr3/shift/publish.php">{translate("Publish roster")}</a></p>}
            </CardContent>
        </Card>

        {week.employees.length > 0 ? <div className="min-w-0">
            <Card>
                <CardHeader>
                    <CardTitle id="weekly-schedule-heading">{translate("Schedule")}</CardTitle>
                    <ExportLinks report="shift_report" links={[['PDF', exportUrl('pdf')], ['Excel', exportUrl('xlsx')]]} level={exportLevel} newTab />
                </CardHeader>
                <CardContent className="space-y-4">
                    <div className="flex flex-wrap items-end gap-3">
                        <label className="space-y-1 text-sm">
                            <span>{translate("Bulk assignment")}</span>
                            <select className="block w-full rounded border bg-background p-2" value={fillValue} onChange={(event) => setFillValue(event.target.value)}>
                                <option value="">{translate("Choose a shift or action")}</option>
                                <option value="clear">{translate("Clear assignment")}</option>
                                <option value="rest">{translate("Rest day")}</option>
                                {shifts.map((shift) => <option key={shift.shift_id} value={shift.shift_id}>{shiftLabel(shift.shift_id)}</option>)}
                            </select>
                        </label>
                        <Dialog open={previewOpen} onOpenChange={(open) => {
                            if (open) setReplace(false);
                            setPreviewOpen(open);
                        }}>
                            <DialogTrigger asChild>
                                <Button type="button" variant="outline" disabled={form.processing || !fillValue || selected.size === 0}>
                                    {translate("Preview")} {selected.size > 0 ? translate(":value1 selected", { value1: selected.size }) : translate("assignments")}
                                </Button>
                            </DialogTrigger>
                            <DialogContent className="sm:max-w-2xl">
                                <DialogHeader>
                                    <DialogTitle>{translate("Preview bulk assignment")}</DialogTitle>
                                    <DialogDescription>{shiftLabel(targetShift)}  {translate("for")} {selected.size}  {translate("selected cells. Atiera checks scheduling rules when you save.")}</DialogDescription>
                                </DialogHeader>
                                <div className="space-y-3 p-4">
                                    <label className="flex items-center gap-2 text-sm">
                                        <input type="checkbox" checked={replace} onChange={(event) => setReplace(event.target.checked)} />
                                        {fillValue === 'clear' ? translate("Allow clearing existing shifts and rest days") : translate("Allow replacing existing shifts and rest days")}
                                    </label>
                                    <p className="text-sm" role="status">{changes.length}  {translate("to change ·")} {preview.length - changes.length}  {translate("skipped")}</p>
                                    <div className="max-h-64 overflow-auto rounded-md border">
                                        <table className="ui-table w-full text-left text-sm">
                                            <thead><tr><th scope="col">{translate("Employee")}</th><th scope="col">{translate("Day")}</th><th scope="col">{translate("Current")}</th><th scope="col">{translate("Result")}</th></tr></thead>
                                            <tbody>{preview.map((cell) => <tr key={cell.key}>
                                                <td>{cell.name}</td><td>{dateLabel(cell.day, { weekday: 'short', month: 'short', day: 'numeric' })}</td>
                                                <td>{shiftLabel(cell.value)}</td><td>{cell.outcome}</td>
                                            </tr>)}</tbody>
                                        </table>
                                    </div>
                                </div>
                                <DialogFooter>
                                    <DialogClose asChild><Button type="button" variant="outline">{translate("Cancel")}</Button></DialogClose>
                                    <Button type="button" disabled={changes.length === 0 || form.processing} onClick={applyFill}>{translate("Apply to roster")}</Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                        {selected.size > 0 && <Button type="button" variant="ghost" onClick={() => setSelected(new Set())}>{translate("Clear selection")}</Button>}
                        <Button type="button" variant="outline" disabled={form.processing || dirty} onClick={() => submit('copy')}>{translate("Copy previous week")}</Button>
                    </div>
                    <p id="weekly-schedule-help" className="text-sm text-muted-foreground">{translate("Use the checkboxes to select cells, days, or employees. Scroll across the table to reach the rest of the week on smaller screens.")}</p>
                    {fillMessage && <p role="status" className="text-sm">{fillMessage}</p>}
                    <form id="rosterForm" className="min-w-0" onSubmit={(event) => { event.preventDefault(); submit('save'); }}>
                        <fieldset className="min-w-0 max-w-full" disabled={form.processing}>
                        <div className="ui-table-scroll overflow-x-auto" role="region" tabIndex={0} aria-labelledby="weekly-schedule-heading" aria-describedby="weekly-schedule-help">
                        <table className="ui-table w-full min-w-[62rem] table-fixed text-left text-sm">
                            <colgroup><col className="w-[15%]" /><col span={week.days.length} /></colgroup>
                            <thead><tr className="border-b"><th scope="col" className="sm:sticky sm:left-0 sm:z-10">{translate("Employee")}</th>{week.days.map((day) => <th key={day} scope="col" className="align-top" style={week.holidays[day]?.color_code?.match(/^#[0-9a-f]{6}$/i) ? { borderTop: `3px solid ${week.holidays[day].color_code}` } : undefined}>
                                <div className="flex items-center gap-2">
                                    <input type="checkbox" className="shrink-0" aria-label={translate("Select all employees for :value1", { value1: dateLabel(day, { weekday: 'long', month: 'long', day: 'numeric' }) })}
                                        checked={week.employees.every(({ employee_id }) => selected.has(`${employee_id}:${day}`))}
                                        onChange={(event) => toggleSelection(week.employees.map(({ employee_id }) => `${employee_id}:${day}`), event.target.checked)} />
                                    <span className="whitespace-normal">{dateLabel(day, { weekday: 'short', month: 'short', day: 'numeric' })}</span>
                                </div>
                                {week.holidays[day] && <small className="block whitespace-normal text-muted-foreground">{week.holidays[day].holiday_name}{Number(week.holidays[day].is_paid) ? '' : translate(" (unpaid)")}</small>}
                            </th>)}</tr></thead>
                            <tbody>{week.employees.map((employee) => <tr key={employee.employee_id} className="border-b align-top">
                                <td className="bg-[var(--surface)] sm:sticky sm:left-0 sm:z-10"><label className="flex items-start gap-2">
                                    <input type="checkbox" aria-label={translate("Select all days for :value1", { value1: employee.fullname })}
                                        checked={week.days.every((day) => selected.has(`${employee.employee_id}:${day}`))}
                                        onChange={(event) => toggleSelection(week.days.map((day) => `${employee.employee_id}:${day}`), event.target.checked)} />
                                    <span className="min-w-0 break-words"><strong>{employee.fullname}</strong>{employee.employee_code && <small className="block text-muted-foreground">{employee.employee_code}</small>}</span>
                                </label></td>
                                {week.days.map((day) => {
                                    const key = `${employee.employee_id}:${day}`;
                                    const cell = cellsByKey.get(key)!;
                                    const isSelected = selected.has(key);
                                    return <td key={day} className={`space-y-1 p-2 ${isSelected ? 'bg-primary/10' : ''}`}>
                                        <input type="checkbox" aria-label={translate("Select :value1 on :value2", { value1: employee.fullname, value2: dateLabel(day, { weekday: 'long', month: 'long', day: 'numeric' }) })}
                                            checked={isSelected} onChange={(event) => toggleSelection([key], event.target.checked)} />
                                        {cell.locked ? <span className="block text-xs text-muted-foreground">{cell.locked}</span> : <select aria-label={`${employee.fullname} ${dateLabel(day, { weekday: 'long', month: 'long', day: 'numeric' })}`} value={cell.value} onChange={(event) => updateCell(employee.employee_id, day, event.target.value)} className="w-full rounded border bg-background p-2">
                                            <option value="">{week.holidays[day] ? translate("Holiday · Off") : translate("Off")}</option><option value="rest">{translate("Rest day")}</option>
                                            {shifts.map((shift) => <option key={shift.shift_id} value={shift.shift_id}>{shift.shift_code} ({timeLabel(shift.start_time)}–{timeLabel(shift.end_time)})</option>)}
                                        </select>}
                                        {week.restWork[employee.employee_id]?.[day] && <small className="block text-muted-foreground">{translate("Rest-day work")}</small>}
                                        <Input maxLength={500} placeholder={translate("Note")} aria-label={translate("Note for :value1 on :value2", { value1: employee.fullname, value2: dateLabel(day) })} value={form.data.note[employee.employee_id]?.[day] ?? week.notes[employee.employee_id]?.[day] ?? ''} onChange={(event) => updateNote(employee.employee_id, day, event.target.value)} />
                                    </td>;
                                })}
                            </tr>)}</tbody>
                        </table></div>
                        <div className="mt-4 flex flex-wrap items-center gap-3"><Button disabled={form.processing || !dirty} type="submit">{translate("Save changes")}</Button><span className="text-sm text-muted-foreground">{dirty ? translate("Unsaved roster changes") : translate("No unsaved changes")}</span></div>
                        </fieldset>
                    </form>
                    {Object.entries(form.errors).map(([field, message]) => <p key={field} role="alert" className="text-sm text-destructive">{message}</p>)}
                </CardContent>
            </Card>
        </div> : position ? <Card><CardContent className="py-5 text-sm text-muted-foreground">{translate("There are no employees in this department and position.")}</CardContent></Card> : null}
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
        <CardHeader><div className="flex flex-wrap items-center justify-between gap-3"><CardTitle>{date.toLocaleDateString('en', { month: 'long', year: 'numeric' })}</CardTitle><div className="flex gap-2"><Button asChild variant="outline"><Link href={monthLink(prev)}>{translate("‹ Previous")}</Link></Button><Button asChild variant="outline"><Link href={monthLink(next)}>{translate("Next ›")}</Link></Button></div></div></CardHeader>
        <CardContent className="space-y-4">
            {draftWeeks.length > 0 && <p className="hr-alert hr-alert-info">{translate("Not published yet: the week")}{draftWeeks.length > 1 ? 's' : ''}  {translate("of")} {draftWeeks.map((draftWeek) => dateLabel(draftWeek)).join(', ')}{translate(". Your manager sends your schedule when it is ready.")}</p>}
            <div className="flex flex-wrap gap-2"><Button asChild><a href={icsUrl}>{translate("Download ICS file")}</a></Button>{feedUrl && <><Button asChild variant="outline"><a href={`https://calendar.google.com/calendar/render?cid=${encodeURIComponent(webcal ?? '')}`} target="_blank" rel="noreferrer">{translate("Add to Google Calendar")}</a></Button><Button asChild variant="outline"><a href={webcal}>{translate("Sync to device")}</a></Button></>}</div>
            {feedUrl && <details className="rounded border p-3 text-sm"><summary className="cursor-pointer">{translate("Your private calendar link")}</summary><p className="my-3 text-muted-foreground">{translate("Google Calendar and your phone read your published schedule from this link. Anyone who has it can see your schedule, so do not share it.")}</p><div className="flex flex-wrap items-center gap-2"><Input readOnly value={feedUrl} onFocus={(event) => event.currentTarget.select()} aria-label={translate("Private calendar link")} className="min-w-72 flex-1" /><form onSubmit={(event) => { event.preventDefault(); if (window.confirm(translate("Reset your calendar link? Calendars that use the old link stop updating."))) reset.post(`${base}?year=${year}&month=${month}`); }}><Button variant="outline" disabled={reset.processing}>{translate("Reset link")}</Button></form></div></details>}
            <div className="ui-table-scroll overflow-x-auto"><table className="ui-table w-full min-w-[720px] table-fixed text-left text-sm"><thead><tr className="border-b">{['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].map((day) => <th key={day} className="p-2">{day}</th>)}</tr></thead><tbody>
                {weeks.map((week, index) => <tr key={index} className="border-b">{week.map((day, column) => {
                    if (!day) return <td key={`empty-${index}-${column}`} className="h-28 align-top" />;
                    const schedule = mine[day];
                    const holiday = monthHolidays[day];
                    const shift = schedule?.shift_id ? allShifts[schedule.shift_id] : null;
                    return <td key={day} className={`h-28 min-w-24 align-top p-2 ${day === today ? 'bg-accent/30' : ''}`}>
                        <strong>{Number(day.slice(-2))}</strong><div className="mt-1 space-y-1">
                            {myLeave[day] ? <span className="block text-xs text-blue-700">{translate("On leave")}</span>
                                : holiday && !Number(holiday.is_paid) ? <span className="block text-xs text-muted-foreground">{holiday.holiday_name}  {translate("(unpaid)")}</span>
                                    : schedule?.status === 'scheduled' && shift ? <><span className="block font-medium">{shift.shift_code}</span><small>{timeLabel(shift.start_time)}–{timeLabel(shift.end_time)}</small>{Number(schedule.rest_day_work) === 1 && <small className="block text-muted-foreground">{translate("Rest-day work")}</small>}</>
                                        : schedule?.status === 'rest_day' ? <span className="block text-xs text-muted-foreground">{translate("Rest day")}</span>
                                            : <span className="block text-xs text-muted-foreground">{translate("Off")}</span>}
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
    return <><Head title={props.isManager ? translate("Roster") : translate("My schedule")} /><div className="space-y-6">
        <header><PageTitle title={props.isManager ? translate("Assign shift") : translate("My schedule")} fallback /><p className="text-sm text-muted-foreground">{props.isManager ? translate("Plan and review your team’s weekly roster.") : translate("Your published work schedule and calendar.")}</p></header>
        <Notice flash={flash} />
        <DiscordNotice discord={props.discord} href={props.discordLink} />
        {props.isManager && props.week && props.monday && props.shifts && props.departments && props.positions && props.stats
            ? <ManagerRoster key={`${props.department}:${props.position}:${props.monday}`} week={props.week} monday={props.monday} shifts={props.shifts}
                departments={props.departments} positions={props.positions} stats={props.stats} department={props.department} position={props.position}
                ownDepartment={props.ownDepartment} published={props.published} exportLevel={props.exportLevel} />
            : !props.isManager && props.monthStart && props.year && props.month && props.mine && props.myLeave && props.monthHolidays && props.allShifts
                ? <EmployeeSchedule monthStart={props.monthStart} monthEnd={props.monthEnd ?? props.monthStart} year={props.year} month={props.month}
                    prev={props.prev} next={props.next} draftWeeks={props.draftWeeks} mine={props.mine} myLeave={props.myLeave}
                    monthHolidays={props.monthHolidays} allShifts={props.allShifts} icsUrl={props.icsUrl} feedUrl={props.feedUrl} />
                : null}
    </div></>;
}

AssignShift.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
