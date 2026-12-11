import { Head, router } from '@inertiajs/react';
import {
    Activity,
    AlarmClock,
    ArrowUpRight,
    Award,
    BellRing,
    BookOpen,
    Briefcase,
    Calculator,
    Calendar,
    CalendarCheck,
    CalendarClock,
    CalendarPlus,
    Car,
    ChevronRight,
    ChevronsDown,
    CircleCheckBig,
    ClipboardCheck,
    ClipboardPen,
    Clock,
    ConciergeBell,
    Eye,
    FileClock,
    GraduationCap,
    Hourglass,
    IdCard,
    Inbox,
    LayoutDashboard,
    LayoutGrid,
    Landmark,
    ListChecks,
    LogIn,
    LogOut,
    Megaphone,
    MessageSquare,
    Package,
    PencilLine,
    Plane,
    Receipt,
    RefreshCw,
    Route,
    Scale,
    Search,
    ShoppingCart,
    Sparkles,
    Stethoscope,
    Target,
    Timer,
    TrendingUp,
    UserRound,
    UserSearch,
    Users,
    Utensils,
    Wallet,
    Wrench,
    Archive,
    Banknote,
    BedDouble,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { StatusBadge } from '@/components/erp';
import { cn } from '@/lib/utils';
import AppLayout from '@/layouts/app-layout';

type Tone = 'success' | 'warning' | 'danger' | 'info' | 'neutral' | 'purple';
type Todo = {
    dept: string;
    label: string;
    count: number;
    note: string;
    href: string;
    icon: string;
    tone: Tone;
    overdue: boolean;
    approval: boolean;
};
type DashCard = {
    dept: string;
    group: string;
    label: string;
    value: string;
    note: string;
    href: string;
    icon: string;
    tone: Tone;
    alert: boolean;
};
type Quick = { href: string; label: string; icon: string; count: number };
type MyDay = {
    shift: string | null;
    state: string;
    tone: Tone;
    text: string;
    detail: string;
    holiday: string | null;
    footer: string;
};
type Trend = {
    scheduled: number;
    present: number;
    late: number;
    absent: number;
    leave: number;
};
type Workforce = {
    from: string;
    today: string;
    days: number;
    people: {
        active: number;
        on_leave: number;
        inactive: number;
        new_this_month: number;
        payroll: number | null;
    };
    today_state: {
        scheduled: number;
        present: number;
        late: number;
        not_in: number;
        upcoming: number;
        leave: number;
        on_leave: number;
    };
    today_list: {
        employee_id: string;
        name: string;
        initials: string;
        department: string | null;
        shift: string;
        starts_at: string;
        in_at: string;
        state: string;
        minutes: number;
    }[];
    today_list_total: number;
    rate: number | null;
    on_time_rate: number | null;
    trend: Record<string, Trend>;
    watch: {
        name: string;
        initials: string;
        department: string | null;
        late: number;
        absent: number;
        late_minutes: number;
    }[];
    leave_soon: {
        employee_id: string;
        name: string;
        initials: string;
        leave_name: string;
        start_date: string;
        end_date: string;
        total_days: number | string;
    }[];
    leave_months: Record<string, { requests: number; days: number }>;
    pending_leave: number;
    claims: Record<string, { count: number; amount: number; foreign: number }>;
    open_claims: { count: number; amount: number; foreign: number };
    anomalies: { count: number; critical: number };
    headcount: { label: string; n: number | string }[];
    headcount_by: string;
    hired: {
        employee_id: string;
        employee_code: string;
        name: string;
        initials: string;
        hire_date: string;
        salary_amount?: number | string;
        department: string | null;
        position: string | null;
    }[];
    activity: {
        type: 'attendance' | 'leave' | 'claim';
        at: string;
        who: string;
        what: string;
        status: string;
        tone: Tone | null;
        ago: string;
        when: string;
    }[];
};
type Personal = {
    month: {
        scheduled: number;
        present: number;
        late: number;
        absent: number;
        leave: number;
        late_minutes: number;
    };
    strip: {
        date: string;
        state: string;
        shift: string | null;
        first_in: string | null;
        in_at: string | null;
        minutes: number;
        holiday: string | null;
    }[];
    balances: {
        leave_name: string;
        total_days: number | string;
        used_days: number | string;
    }[];
    leave_main: { name: string; left: number; total: number } | null;
    leave_sick: { name: string; left: number; total: number } | null;
    shifts: {
        work_date: string;
        name: string;
        start_time: string | null;
        starts_at: string | null;
        ends_at: string | null;
    }[];
    requests: {
        type: 'leave' | 'claim' | 'overtime' | 'correction';
        at: string;
        title: string;
        status: string;
        detail: string;
        ago: string;
    }[];
    pending: number;
    payslip: {
        net_pay: number;
        net_pay_text: string;
        name: string;
        pay_date: string;
    } | null;
    attendance_todo: { work_date: string; type: string; summary: string }[];
};
type Links = Record<
    | 'timesheet'
    | 'inbox'
    | 'time'
    | 'leave'
    | 'claims'
    | 'employees'
    | 'exceptions'
    | 'details'
    | 'ess'
    | 'balance'
    | 'schedule'
    | 'overtime'
    | 'corrections',
    string | null
>;
type Props = {
    greeting: string;
    firstName: string;
    today: string;
    todayDate: string;
    thisMonth: string;
    monthName: string;
    asOf: string;
    displayRole: string;
    departmentName: string;
    filteredName: string;
    scope: 'all' | 'department' | 'own';
    scopeLabel: string;
    quick: Quick[];
    myDay: MyDay | null;
    todos: Todo[];
    approvals: number;
    covering: string[];
    escalationDays: number;
    cards: DashCard[];
    groups: Record<string, string>;
    departments: { department_id: string; name: string }[];
    department: string;
    days: number;
    periods: number[];
    grace: number;
    workforce: Workforce | null;
    personal: Personal | null;
    links: Links;
};

const page = '/hr3/timesheet/dashboard';

const ICONS: Record<string, LucideIcon> = {
    activity: Activity,
    'alarm-clock': AlarmClock,
    archive: Archive,
    award: Award,
    banknote: Banknote,
    'bed-double': BedDouble,
    'book-open': BookOpen,
    briefcase: Briefcase,
    calculator: Calculator,
    calendar: Calendar,
    'calendar-check': CalendarCheck,
    'calendar-clock': CalendarClock,
    'calendar-plus': CalendarPlus,
    car: Car,
    'clipboard-check': ClipboardCheck,
    'clipboard-pen': ClipboardPen,
    clock: Clock,
    'concierge-bell': ConciergeBell,
    'file-clock': FileClock,
    'graduation-cap': GraduationCap,
    hourglass: Hourglass,
    'id-card': IdCard,
    inbox: Inbox,
    'layout-dashboard': LayoutDashboard,
    landmark: Landmark,
    'list-checks': ListChecks,
    'log-in': LogIn,
    'log-out': LogOut,
    megaphone: Megaphone,
    'message-square': MessageSquare,
    package: Package,
    'pencil-line': PencilLine,
    plane: Plane,
    receipt: Receipt,
    route: Route,
    scale: Scale,
    search: Search,
    'shopping-cart': ShoppingCart,
    sparkles: Sparkles,
    stethoscope: Stethoscope,
    target: Target,
    timer: Timer,
    'trending-up': TrendingUp,
    'user-search': UserSearch,
    users: Users,
    utensils: Utensils,
    wallet: Wallet,
    wrench: Wrench,
};
function Icon({ name, className }: { name: string; className?: string }) {
    const Component = ICONS[name] ?? LayoutGrid;
    return <Component className={className ?? 'size-4'} aria-hidden="true" />;
}

const TONE: Record<Tone, string> = {
    success:
        'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    warning:
        'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
    danger: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200',
    info: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
    purple: 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200',
    neutral: 'bg-muted text-muted-foreground',
};
const DOT: Record<Tone, string> = {
    success: 'bg-emerald-500',
    warning: 'bg-amber-500',
    danger: 'bg-red-500',
    info: 'bg-sky-500',
    purple: 'bg-violet-500',
    neutral: 'bg-muted-foreground',
};
const STATE_LABELS: Record<string, string> = {
    on_time: 'Present',
    late: 'Late',
    absent: 'Absent',
    not_in: 'Not in',
    leave: 'Leave',
    holiday: 'Holiday',
    upcoming: 'Shift',
    off: 'Off',
};
const STATE_CLASS: Record<string, string> = {
    on_time:
        'border-emerald-300 bg-emerald-50 dark:border-emerald-900 dark:bg-emerald-950',
    late: 'border-amber-300 bg-amber-50 dark:border-amber-900 dark:bg-amber-950',
    absent: 'border-red-300 bg-red-50 dark:border-red-900 dark:bg-red-950',
    not_in: 'border-red-300 bg-red-50 dark:border-red-900 dark:bg-red-950',
    leave: 'border-violet-300 bg-violet-50 dark:border-violet-900 dark:bg-violet-950',
    holiday: 'border-sky-300 bg-sky-50 dark:border-sky-900 dark:bg-sky-950',
    upcoming: 'border-dashed',
    off: 'bg-muted/40 text-muted-foreground',
};

const num = (value: number | string) =>
    Number(value).toFixed(1).replace(/\.0$/, '');
const pct = (value: number | null) => (value === null ? '—' : `${num(value)}%`);
const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;
const money = (value: number | string) =>
    '₱' +
    Number(value).toLocaleString('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
const date = (value: string, options: Intl.DateTimeFormatOptions) =>
    new Date(value.slice(0, 10) + 'T12:00:00').toLocaleDateString(
        'en-US',
        options,
    );

function Section({
    title,
    icon,
    note,
    actions,
    children,
    id,
}: {
    title: ReactNode;
    icon: LucideIcon;
    note?: ReactNode;
    actions?: ReactNode;
    children: ReactNode;
    id: string;
}) {
    const Glyph = icon;
    return (
        <section aria-labelledby={id} className="space-y-3">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2
                        id={id}
                        className="flex items-center gap-2 text-lg font-semibold"
                    >
                        <Glyph className="size-5" aria-hidden="true" />
                        {title}
                    </h2>
                    {note && (
                        <p className="text-sm text-muted-foreground">{note}</p>
                    )}
                </div>
                {actions}
            </div>
            {children}
        </section>
    );
}

function Card({
    title,
    aside,
    children,
    id,
}: {
    title: string;
    aside?: ReactNode;
    children: ReactNode;
    id: string;
}) {
    return (
        <section
            aria-labelledby={id}
            className="min-w-0 rounded-xl border bg-card p-4 shadow-xs"
        >
            <div className="mb-3 flex items-baseline justify-between gap-2">
                <h3 id={id} className="font-semibold">
                    {title}
                </h3>
                {aside}
            </div>
            {children}
        </section>
    );
}

function CardLink({
    href,
    children,
}: {
    href: string | null;
    children: ReactNode;
}) {
    return href ? (
        <a
            className="text-sm font-medium text-primary underline-offset-4 hover:underline"
            href={href}
        >
            {children}
        </a>
    ) : null;
}

function Kpi({
    label,
    icon,
    value,
    note,
    href,
    extra,
    warn,
}: {
    label: string;
    icon: string;
    value: ReactNode;
    note: ReactNode;
    href?: string | null;
    extra?: ReactNode;
    warn?: boolean;
}) {
    const body = (
        <>
            <div className="flex items-center gap-2 text-sm text-muted-foreground">
                <Icon name={icon} />
                {label}
            </div>
            <div
                className={cn(
                    'mt-1 text-2xl font-semibold tabular-nums',
                    warn && 'text-amber-700 dark:text-amber-300',
                )}
            >
                {value}
            </div>
            <div className="mt-1 text-xs text-muted-foreground">{note}</div>
            {extra}
        </>
    );
    const className = 'block rounded-xl border bg-card p-4 shadow-xs';
    return href ? (
        <a href={href} className={cn(className, 'hover:bg-muted/40')}>
            {body}
        </a>
    ) : (
        <div className={className}>{body}</div>
    );
}

function Avatar({ text, square }: { text: string; square?: boolean }) {
    return (
        <span
            aria-hidden="true"
            className={cn(
                'flex size-9 shrink-0 items-center justify-center bg-muted text-xs font-semibold',
                square ? 'rounded-lg' : 'rounded-full',
            )}
        >
            {text}
        </span>
    );
}

function Row({
    lead,
    title,
    sub,
    end,
}: {
    lead: ReactNode;
    title: ReactNode;
    sub: ReactNode;
    end: ReactNode;
}) {
    return (
        <li className="flex items-center gap-3 py-2">
            {lead}
            <div className="min-w-0 flex-1">
                <div className="truncate text-sm font-medium">{title}</div>
                <div className="truncate text-xs text-muted-foreground">
                    {sub}
                </div>
            </div>
            <div className="shrink-0 text-right text-xs text-muted-foreground">
                {end}
            </div>
        </li>
    );
}

function Badge({ tone, children }: { tone: Tone; children: ReactNode }) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-md px-1.5 py-0.5 text-xs font-medium whitespace-nowrap',
                TONE[tone],
            )}
        >
            {children}
        </span>
    );
}

function Empty({ children, icon }: { children: ReactNode; icon?: LucideIcon }) {
    const Glyph = icon;
    return (
        <div className="flex items-center gap-2 rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
            {Glyph && <Glyph className="size-4" aria-hidden="true" />}
            {children}
        </div>
    );
}

function Bar({
    label,
    value,
    max,
    aria,
}: {
    label: string;
    value: number;
    max: number;
    aria: string;
}) {
    return (
        <div className="grid grid-cols-[minmax(0,9rem)_1fr_2.5rem] items-center gap-2 text-sm">
            <span className="truncate" title={label}>
                {label}
            </span>
            <div
                className="h-2 overflow-hidden rounded bg-muted"
                role="img"
                aria-label={aria}
            >
                <div
                    className="h-full bg-primary"
                    style={{
                        width: `${Math.min(100, (value / Math.max(max, 0.01)) * 100)}%`,
                    }}
                />
            </div>
            <span className="text-right tabular-nums">{num(value)}</span>
        </div>
    );
}

function ChartTable({ children }: { children: ReactNode }) {
    return (
        <details className="mt-3 text-sm">
            <summary className="cursor-pointer text-muted-foreground">
                Show as table
            </summary>
            <div className="mt-2 max-h-72 overflow-auto rounded border">
                <table className="w-full text-left [&_td]:px-2 [&_td]:py-1 [&_th]:px-2 [&_th]:py-1">
                    {children}
                </table>
            </div>
        </details>
    );
}

/** Attendance per day: present (area), expected (dashed line), late (bars). Drawn as SVG; the same figures are in the table. */
function TrendChart({ trend }: { trend: Record<string, Trend> }) {
    const days = Object.entries(trend);
    const width = 640,
        height = 200,
        pad = 28;
    const max = Math.max(
        1,
        ...days.map(([, t]) => Math.max(t.scheduled - t.leave, t.present)),
    );
    const x = (i: number) =>
        pad +
        (days.length < 2 ? 0 : (i / (days.length - 1)) * (width - pad * 2));
    const y = (v: number) => height - pad - (v / max) * (height - pad * 2);
    const line = (values: number[]) =>
        values
            .map(
                (v, i) =>
                    `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(v).toFixed(1)}`,
            )
            .join(' ');
    const present = days.map(([, t]) => t.present);
    const expected = days.map(([, t]) => t.scheduled - t.leave);
    const barWidth = Math.max(
        2,
        Math.min(14, (width - pad * 2) / Math.max(days.length, 1) - 2),
    );
    const step = Math.max(1, Math.ceil(days.length / 8));
    return (
        <svg
            viewBox={`0 0 ${width} ${height}`}
            className="h-52 w-full"
            role="img"
            aria-label="Line chart of employees present and expected per day, with late arrivals as bars"
        >
            {[0, 0.5, 1].map((f) => (
                <g key={f}>
                    <line
                        x1={pad}
                        x2={width - pad}
                        y1={y(max * f)}
                        y2={y(max * f)}
                        className="stroke-border"
                    />
                    <text
                        x={4}
                        y={y(max * f) + 4}
                        className="fill-muted-foreground text-[10px]"
                    >
                        {Math.round(max * f)}
                    </text>
                </g>
            ))}
            {days.map(
                ([, t], i) =>
                    t.late > 0 && (
                        <rect
                            key={i}
                            x={x(i) - barWidth / 2}
                            y={y(t.late)}
                            width={barWidth}
                            height={height - pad - y(t.late)}
                            rx={2}
                            className="fill-orange-500"
                        >
                            <title>{`${t.late} late`}</title>
                        </rect>
                    ),
            )}
            <path
                d={`${line(present)} L${x(days.length - 1)},${y(0)} L${x(0)},${y(0)} Z`}
                className="fill-primary/10"
            />
            <path
                d={line(present)}
                className="fill-none stroke-primary"
                strokeWidth={2}
            />
            <path
                d={line(expected)}
                className="fill-none stroke-muted-foreground"
                strokeWidth={1.5}
                strokeDasharray="5 4"
            />
            {days.map(
                ([day], i) =>
                    i % step === 0 && (
                        <text
                            key={day}
                            x={x(i)}
                            y={height - 8}
                            textAnchor="middle"
                            className="fill-muted-foreground text-[10px]"
                        >
                            {date(day, { month: 'short', day: 'numeric' })}
                        </text>
                    ),
            )}
        </svg>
    );
}

/** Today's shifts: on time, late, not in, not started, as a ring with the number present in the middle. */
function TodayRing({
    values,
    present,
    scheduled,
}: {
    values: number[];
    present: number;
    scheduled: number;
}) {
    const colours = [
        'stroke-emerald-500',
        'stroke-amber-500',
        'stroke-red-500',
        'stroke-muted-foreground',
    ];
    const total = values.reduce((a, b) => a + b, 0);
    const r = 40,
        c = 2 * Math.PI * r;
    let offset = 0;
    return (
        <svg
            viewBox="0 0 100 100"
            className="size-28 shrink-0"
            role="img"
            aria-label={`Doughnut chart: ${values[0]} on time, ${values[1]} late, ${values[2]} not in, ${values[3]} shifts not started, out of ${scheduled} expected employees`}
        >
            <circle
                cx={50}
                cy={50}
                r={r}
                className="fill-none stroke-muted"
                strokeWidth={12}
            />
            {scheduled > 0 &&
                total > 0 &&
                values.map((v, i) => {
                    const length = (v / total) * c;
                    const arc = (
                        <circle
                            key={i}
                            cx={50}
                            cy={50}
                            r={r}
                            className={cn('fill-none', colours[i])}
                            strokeWidth={12}
                            strokeDasharray={`${length} ${c - length}`}
                            strokeDashoffset={-offset}
                            transform="rotate(-90 50 50)"
                        />
                    );
                    offset += length;
                    return arc;
                })}
            <text
                x={50}
                y={50}
                textAnchor="middle"
                className="fill-foreground text-[18px] font-bold"
            >
                {present}
            </text>
            <text
                x={50}
                y={64}
                textAnchor="middle"
                className="fill-muted-foreground text-[9px]"
            >
                present
            </text>
        </svg>
    );
}

/** Leave days per start month; months ahead are lighter (booked). */
function LeaveChart({
    months,
    thisMonth,
}: {
    months: Record<string, { requests: number; days: number }>;
    thisMonth: string;
}) {
    const rows = Object.entries(months);
    const width = 640,
        height = 200,
        pad = 28;
    const max = Math.max(1, ...rows.map(([, m]) => m.days));
    const slot = (width - pad * 2) / Math.max(rows.length, 1);
    const barWidth = Math.min(36, slot - 8);
    const y = (v: number) => height - pad - (v / max) * (height - pad * 2);
    return (
        <svg
            viewBox={`0 0 ${width} ${height}`}
            className="h-52 w-full"
            role="img"
            aria-label="Bar chart of approved leave days per month, including months ahead"
        >
            {[0, 0.5, 1].map((f) => (
                <g key={f}>
                    <line
                        x1={pad}
                        x2={width - pad}
                        y1={y(max * f)}
                        y2={y(max * f)}
                        className="stroke-border"
                    />
                    <text
                        x={4}
                        y={y(max * f) + 4}
                        className="fill-muted-foreground text-[10px]"
                    >
                        {num(max * f)}
                    </text>
                </g>
            ))}
            {rows.map(([month, m], i) => {
                const cx = pad + slot * i + slot / 2;
                return (
                    <g key={month}>
                        <rect
                            x={cx - barWidth / 2}
                            y={y(m.days)}
                            width={barWidth}
                            height={height - pad - y(m.days)}
                            rx={4}
                            className={cn(
                                'fill-primary',
                                month > thisMonth && 'opacity-40',
                            )}
                        >
                            <title>{`${num(m.days)} day(s) ${month > thisMonth ? 'booked ahead' : 'taken'}`}</title>
                        </rect>
                        <text
                            x={cx}
                            y={height - 8}
                            textAnchor="middle"
                            className="fill-muted-foreground text-[10px]"
                        >
                            {date(month + '-01', { month: 'short' })}
                        </text>
                    </g>
                );
            })}
        </svg>
    );
}

function Snapshot({
    cards,
    groups,
}: {
    cards: DashCard[];
    groups: Record<string, string>;
}) {
    const [group, setGroup] = useState('all');
    const [search, setSearch] = useState('');
    const counts = useMemo(
        () =>
            cards.reduce<Record<string, number>>(
                (all, card) => ({
                    ...all,
                    [card.group]: (all[card.group] ?? 0) + 1,
                }),
                {},
            ),
        [cards],
    );
    if (!cards.length) {
        return null;
    }
    const q = search.trim().toLowerCase();
    const shown = cards.filter(
        (card) =>
            (group === 'all' || card.group === group) &&
            (!q ||
                `${card.dept} ${card.label} ${card.value} ${card.note}`
                    .toLowerCase()
                    .includes(q)),
    );
    return (
        <Section
            id="dash-snapshot-title"
            title="Department snapshot"
            icon={LayoutGrid}
            note="All figures in one compact list. Select a row to open its page."
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <label className="relative">
                        <Search
                            className="pointer-events-none absolute top-2.5 left-2 size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span className="sr-only">
                            Search department figures
                        </span>
                        <input
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Find a figure…"
                            autoComplete="off"
                            className="h-9 rounded-md border bg-background pr-3 pl-8 text-sm"
                        />
                    </label>
                    {Object.keys(counts).length > 1 && (
                        <div
                            role="group"
                            aria-label="Show departments"
                            className="flex flex-wrap gap-1"
                        >
                            {[
                                ['all', 'All', cards.length] as const,
                                ...Object.entries(groups)
                                    .filter(([key]) => counts[key])
                                    .map(
                                        ([key, label]) =>
                                            [key, label, counts[key]] as const,
                                    ),
                            ].map(([key, label, count]) => (
                                <button
                                    key={key}
                                    type="button"
                                    aria-pressed={group === key}
                                    onClick={() => setGroup(key)}
                                    className={cn(
                                        'rounded-full border px-3 py-1 text-sm',
                                        group === key
                                            ? 'bg-primary text-primary-foreground'
                                            : 'hover:bg-muted',
                                    )}
                                >
                                    {label}{' '}
                                    <small className="opacity-70">
                                        {count}
                                    </small>
                                </button>
                            ))}
                        </div>
                    )}
                </div>
            }
        >
            <div className="overflow-x-auto rounded-xl border">
                <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                    <thead className="border-b bg-muted/40">
                        <tr>
                            <th scope="col">Department figure</th>
                            <th scope="col" className="text-right">
                                Current
                            </th>
                            <th scope="col">Details</th>
                            <th scope="col">
                                <span className="sr-only">Open</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {shown.map((card) => (
                            <tr
                                key={card.dept + card.label}
                                className={cn(
                                    'border-b last:border-0',
                                    card.alert &&
                                        'bg-red-50/60 dark:bg-red-950/30',
                                )}
                            >
                                <td>
                                    <a
                                        href={card.href}
                                        className="flex items-center gap-2 font-medium"
                                    >
                                        <span
                                            className={cn(
                                                'flex size-7 items-center justify-center rounded-md',
                                                TONE[card.tone],
                                            )}
                                            aria-hidden="true"
                                        >
                                            <Icon name={card.icon} />
                                        </span>
                                        <span>{card.label}</span>
                                        <span
                                            className="rounded border px-1 text-[10px] text-muted-foreground"
                                            title="Department"
                                        >
                                            {card.dept}
                                        </span>
                                    </a>
                                </td>
                                <td className="text-right tabular-nums">
                                    <strong>{card.value}</strong>
                                </td>
                                <td
                                    className="max-w-md truncate text-muted-foreground"
                                    title={card.note}
                                >
                                    {card.note}
                                </td>
                                <td className="text-right">
                                    <a
                                        href={card.href}
                                        aria-label={`Open ${card.label}`}
                                    >
                                        <ArrowUpRight
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </a>
                                </td>
                            </tr>
                        ))}
                        {!shown.length && (
                            <tr>
                                <td
                                    colSpan={4}
                                    className="text-muted-foreground"
                                >
                                    No figures match this search.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </Section>
    );
}

function Attention({ props }: { props: Props }) {
    const [all, setAll] = useState(false);
    const { todos } = props;
    const shown = all ? todos : todos.slice(0, 8);
    return (
        <Section
            id="dash-todo-title"
            icon={BellRing}
            title={
                <>
                    Needs your attention
                    {todos.length > 0 && (
                        <span className="rounded-full bg-primary px-2 text-xs text-primary-foreground">
                            {todos.reduce((n, t) => n + t.count, 0)}
                        </span>
                    )}
                </>
            }
            note={
                props.covering.length
                    ? `Includes requests you cover for ${props.covering.join(', ')} while they are away.`
                    : `Overdue and decisions first. Approvals turn red after ${props.escalationDays} days.`
            }
            actions={
                <div className="flex items-center gap-3 text-sm text-muted-foreground">
                    <span>As of {props.asOf}</span>
                    <button
                        type="button"
                        className="flex items-center gap-1 hover:text-foreground"
                        onClick={() => router.reload()}
                    >
                        <RefreshCw className="size-4" aria-hidden="true" />
                        Refresh
                    </button>
                    {props.links.inbox && props.approvals > 0 && (
                        <a
                            className="flex items-center gap-1 hover:text-foreground"
                            href={props.links.inbox}
                        >
                            <Inbox className="size-4" aria-hidden="true" />
                            My approvals
                        </a>
                    )}
                </div>
            }
        >
            {todos.length ? (
                <>
                    <div className="grid gap-2 md:grid-cols-2" id="dash-todos">
                        {shown.map((todo) => (
                            <a
                                key={todo.dept + todo.label}
                                href={todo.href}
                                className={cn(
                                    'flex items-center gap-3 rounded-xl border bg-card p-3 hover:bg-muted/40',
                                    todo.overdue &&
                                        'border-red-300 dark:border-red-900',
                                )}
                            >
                                <span
                                    className={cn(
                                        'flex size-9 shrink-0 items-center justify-center rounded-lg',
                                        TONE[todo.tone],
                                    )}
                                    aria-hidden="true"
                                >
                                    <Icon name={todo.icon} />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="flex items-center gap-2 text-sm font-medium">
                                        <span className="truncate">
                                            {todo.label}
                                        </span>
                                        <span className="rounded border px-1 text-[10px] text-muted-foreground">
                                            {todo.dept === 'ME'
                                                ? 'You'
                                                : todo.dept}
                                        </span>
                                    </span>
                                    <span className="block truncate text-xs text-muted-foreground">
                                        {todo.overdue && (
                                            <span className="font-medium text-red-700 dark:text-red-300">
                                                Overdue ·{' '}
                                            </span>
                                        )}
                                        {todo.note}
                                    </span>
                                </span>
                                <span className="text-lg font-semibold tabular-nums">
                                    {todo.count}
                                </span>
                                <ChevronRight
                                    className="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </a>
                        ))}
                    </div>
                    {todos.length > 8 && (
                        <button
                            type="button"
                            aria-controls="dash-todos"
                            aria-expanded={all}
                            onClick={() => setAll(!all)}
                            className="flex items-center gap-1 rounded-md border px-3 py-1.5 text-sm hover:bg-muted"
                        >
                            <ChevronsDown
                                className="size-4"
                                aria-hidden="true"
                            />
                            {all
                                ? 'Show fewer'
                                : `Show ${todos.length - 8} more`}
                        </button>
                    )}
                </>
            ) : (
                <div className="flex items-center gap-3 rounded-xl border p-4">
                    <CircleCheckBig
                        className="size-5 text-emerald-600"
                        aria-hidden="true"
                    />
                    <div className="text-sm">
                        <strong className="block">You are all caught up</strong>
                        Nothing is waiting for you right now.
                    </div>
                </div>
            )}
        </Section>
    );
}

function WorkforceView({ props, w }: { props: Props; w: Workforce }) {
    const [tab, setTab] = useState<'all' | 'attendance' | 'leave' | 'claim'>(
        'all',
    );
    const t = w.today_state;
    const links = props.links;
    const people = w.people;
    const onTime = Math.max(0, t.present - t.late);
    const expected = Math.max(0, t.scheduled - t.leave);
    const period = `last ${props.days} days`;
    const claimTotal = Object.values(w.claims).reduce((n, c) => n + c.count, 0);
    const foreign = Object.values(w.claims).reduce((n, c) => n + c.foreign, 0);
    const headMax = Math.max(1, ...w.headcount.map((h) => Number(h.n)));
    const pesoOpen = w.open_claims.count - w.open_claims.foreign;
    const activity = w.activity.filter(
        (item) => tab === 'all' || item.type === tab,
    );
    const filter = (values: { dept?: string; days?: number }) => {
        const next = {
            dept: values.dept ?? props.department,
            days: values.days ?? props.days,
        };
        router.get(
            page,
            Object.fromEntries(
                Object.entries({
                    dept: next.dept,
                    days: next.days !== 30 ? next.days : '',
                }).filter(([, v]) => v !== ''),
            ),
            { preserveScroll: true },
        );
    };
    const headRow = (h: { label: string; n: number | string }) => (
        <Bar
            key={h.label}
            label={h.label.trim()}
            value={Number(h.n)}
            max={headMax}
            aria={`${h.label.trim()}: ${Number(h.n)}`}
        />
    );
    return (
        <>
            <Section
                id="dash-team-title"
                icon={Users}
                title={
                    props.scope === 'all'
                        ? props.filteredName || 'Workforce'
                        : 'My team'
                }
                note={`Attendance, leave and claims${props.scope === 'department' && props.departmentName ? ' for ' + props.departmentName : ''} · today and the ${period}`}
                actions={
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        {props.departments.length > 0 && (
                            <label className="flex items-center gap-2">
                                Department
                                <select
                                    className="h-9 rounded-md border bg-background px-2"
                                    value={props.department}
                                    onChange={(e) =>
                                        filter({ dept: e.target.value })
                                    }
                                >
                                    <option value="">All departments</option>
                                    {props.departments.map((d) => (
                                        <option
                                            key={d.department_id}
                                            value={d.department_id}
                                        >
                                            {d.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        <label className="flex items-center gap-2">
                            Period
                            <select
                                className="h-9 rounded-md border bg-background px-2"
                                value={props.days}
                                onChange={(e) =>
                                    filter({ days: Number(e.target.value) })
                                }
                            >
                                {props.periods.map((p) => (
                                    <option key={p} value={p}>
                                        Last {p} days
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>
                }
            >
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                    <Kpi
                        label="Headcount"
                        icon="users"
                        value={people.active + people.on_leave}
                        href={links.employees}
                        note={`${people.active} active · ${people.on_leave} on leave${people.new_this_month ? ` · ${people.new_this_month} joined this month` : ''}`}
                    />
                    <Kpi
                        label="On leave today"
                        icon="plane"
                        value={t.on_leave}
                        href={links.leave}
                        note={
                            w.pending_leave
                                ? `${plural(w.pending_leave, 'leave request')} waiting for a decision`
                                : 'No leave requests waiting'
                        }
                    />
                    <Kpi
                        label="Attendance rate"
                        icon="activity"
                        value={pct(w.rate)}
                        href={
                            links.exceptions && w.anomalies.count
                                ? links.exceptions
                                : links.time
                        }
                        note={`On time ${pct(w.on_time_rate)} · ${period}${w.anomalies.count ? ' · ' + plural(w.anomalies.count, 'open exception') : ''}`}
                        extra={
                            <div
                                className="mt-2 h-1.5 overflow-hidden rounded bg-muted"
                                aria-hidden="true"
                            >
                                <div
                                    className="h-full bg-primary"
                                    style={{ width: `${w.rate ?? 0}%` }}
                                />
                            </div>
                        }
                    />
                    <Kpi
                        label="Open claims"
                        icon="receipt"
                        value={w.open_claims.count}
                        href={links.claims}
                        note={
                            !w.open_claims.count
                                ? 'Nothing waiting for a decision'
                                : [
                                      pesoOpen
                                          ? `${money(w.open_claims.amount)} in ${plural(pesoOpen, 'peso claim')}`
                                          : '',
                                      w.open_claims.foreign
                                          ? `${w.open_claims.foreign} in other currencies`
                                          : '',
                                  ]
                                      .filter(Boolean)
                                      .join(' · ') + ', not yet decided'
                        }
                    />
                    {people.payroll !== null && (
                        <Kpi
                            label="Monthly basic pay"
                            icon="wallet"
                            value={money(people.payroll)}
                            note="Salaries of active staff in this view"
                            href={links.employees}
                        />
                    )}
                </div>
            </Section>

            <div className="grid gap-4 xl:grid-cols-3">
                <div className="xl:col-span-2">
                    <Card
                        id="dash-trend-title"
                        title={`Attendance, ${period}`}
                        aside={
                            <small className="text-xs text-muted-foreground">
                                Present against expected (scheduled, not on
                                leave)
                            </small>
                        }
                    >
                        <ul
                            className="mb-2 flex gap-4 text-xs text-muted-foreground"
                            aria-hidden="true"
                        >
                            <li className="flex items-center gap-1">
                                <i className="h-0.5 w-4 bg-primary" />
                                Present
                            </li>
                            <li className="flex items-center gap-1">
                                <i className="w-4 border-t border-dashed border-muted-foreground" />
                                Expected
                            </li>
                            <li className="flex items-center gap-1">
                                <i className="size-2.5 rounded-sm bg-orange-500" />
                                Late
                            </li>
                        </ul>
                        <TrendChart trend={w.trend} />
                        <ChartTable>
                            <thead>
                                <tr>
                                    <th>Day</th>
                                    <th className="text-right">Expected</th>
                                    <th className="text-right">Present</th>
                                    <th className="text-right">Late</th>
                                    <th className="text-right">Absent</th>
                                    <th className="text-right">On leave</th>
                                </tr>
                            </thead>
                            <tbody>
                                {Object.entries(w.trend)
                                    .reverse()
                                    .map(([day, row]) => (
                                        <tr key={day} className="border-t">
                                            <td>
                                                {date(day, {
                                                    weekday: 'short',
                                                    month: 'short',
                                                    day: 'numeric',
                                                })}
                                            </td>
                                            <td className="text-right">
                                                {row.scheduled - row.leave}
                                            </td>
                                            <td className="text-right">
                                                {row.present}
                                            </td>
                                            <td className="text-right">
                                                {row.late}
                                            </td>
                                            <td className="text-right">
                                                {row.absent}
                                            </td>
                                            <td className="text-right">
                                                {row.leave}
                                            </td>
                                        </tr>
                                    ))}
                            </tbody>
                        </ChartTable>
                    </Card>
                </div>

                <Card
                    id="dash-late-title"
                    title="Today's attendance"
                    aside={<CardLink href={links.time}>Attendance</CardLink>}
                >
                    <p className="mb-2 text-sm text-muted-foreground">
                        {t.present} present of {expected} expected · approved
                        leave excluded
                    </p>
                    <div className="flex items-center gap-4">
                        <TodayRing
                            values={[onTime, t.late, t.not_in, t.upcoming]}
                            present={t.present}
                            scheduled={expected}
                        />
                        <ul
                            className="flex-1 space-y-1 text-sm"
                            aria-label="Today's shift status"
                        >
                            {(
                                [
                                    ['On time', onTime, 'bg-emerald-500', ''],
                                    [
                                        'Late',
                                        t.late,
                                        'bg-amber-500',
                                        `More than ${props.grace} minutes after shift start`,
                                    ],
                                    [
                                        'Not in',
                                        t.not_in,
                                        'bg-red-500',
                                        'Shift started, no clock-in or approved leave',
                                    ],
                                    [
                                        'Shift not started',
                                        t.upcoming,
                                        'bg-muted-foreground',
                                        '',
                                    ],
                                ] as const
                            ).map(([label, value, swatch, title]) => (
                                <li
                                    key={label}
                                    className="flex items-center gap-2"
                                >
                                    <span
                                        className={cn(
                                            'size-2.5 rounded-sm',
                                            swatch,
                                        )}
                                        aria-hidden="true"
                                    />
                                    <span
                                        className="flex-1"
                                        title={title || undefined}
                                    >
                                        {label}
                                    </span>
                                    <strong className="tabular-nums">
                                        {value}
                                    </strong>
                                </li>
                            ))}
                        </ul>
                    </div>
                    <div className="mt-4 text-sm font-medium">
                        People late or not in
                    </div>
                    {w.today_list.length ? (
                        <>
                            <ul className="divide-y">
                                {w.today_list.map((row) => (
                                    <Row
                                        key={row.employee_id + row.state}
                                        lead={<Avatar text={row.initials} />}
                                        title={row.name}
                                        sub={`${row.shift} · starts ${row.starts_at}${row.department ? ' · ' + row.department : ''}`}
                                        end={
                                            row.state === 'late' ? (
                                                <>
                                                    <Badge tone="warning">
                                                        {row.minutes} min late
                                                    </Badge>
                                                    <strong className="mt-1 block">
                                                        In {row.in_at}
                                                    </strong>
                                                </>
                                            ) : (
                                                <>
                                                    <Badge tone="danger">
                                                        Not in
                                                    </Badge>
                                                    <strong className="mt-1 block">
                                                        {row.minutes} min
                                                    </strong>
                                                </>
                                            )
                                        }
                                    />
                                ))}
                            </ul>
                            {w.today_list_total > w.today_list.length && (
                                <p className="mt-2 text-xs text-muted-foreground">
                                    And{' '}
                                    {w.today_list_total - w.today_list.length}{' '}
                                    more.
                                </p>
                            )}
                        </>
                    ) : (
                        <Empty icon={CircleCheckBig}>
                            {!expected
                                ? 'No shifts are scheduled today.'
                                : 'Everyone whose shift has started is in.'}
                        </Empty>
                    )}
                </Card>
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <Card
                    id="dash-leave-title"
                    title="Leave days by month"
                    aside={
                        <small className="text-xs text-muted-foreground">
                            Approved leave by start month
                        </small>
                    }
                >
                    <ul
                        className="mb-2 flex gap-4 text-xs text-muted-foreground"
                        aria-hidden="true"
                    >
                        <li className="flex items-center gap-1">
                            <i className="size-2.5 rounded-sm bg-primary" />
                            Taken
                        </li>
                        <li className="flex items-center gap-1">
                            <i className="size-2.5 rounded-sm bg-primary opacity-40" />
                            Booked ahead
                        </li>
                    </ul>
                    <LeaveChart
                        months={w.leave_months}
                        thisMonth={props.thisMonth}
                    />
                    <ChartTable>
                        <thead>
                            <tr>
                                <th>Month</th>
                                <th className="text-right">Requests</th>
                                <th className="text-right">Days</th>
                            </tr>
                        </thead>
                        <tbody>
                            {Object.entries(w.leave_months).map(
                                ([month, row]) => (
                                    <tr key={month} className="border-t">
                                        <td>
                                            {date(month + '-01', {
                                                month: 'long',
                                                year: 'numeric',
                                            })}
                                            {month > props.thisMonth
                                                ? ' (booked)'
                                                : ''}
                                        </td>
                                        <td className="text-right">
                                            {row.requests}
                                        </td>
                                        <td className="text-right">
                                            {num(row.days)}
                                        </td>
                                    </tr>
                                ),
                            )}
                        </tbody>
                    </ChartTable>
                </Card>

                <Card
                    id="dash-out-title"
                    title="Who's out, next 14 days"
                    aside={<CardLink href={links.leave}>Leave</CardLink>}
                >
                    {w.leave_soon.length ? (
                        <ul className="divide-y">
                            {w.leave_soon.map((row) => (
                                <Row
                                    key={row.employee_id + row.start_date}
                                    lead={<Avatar text={row.initials} />}
                                    title={row.name}
                                    sub={`${row.leave_name} · ${num(row.total_days)} day(s)`}
                                    end={
                                        <>
                                            {row.start_date <= w.today ? (
                                                <Badge tone="purple">
                                                    Out today
                                                </Badge>
                                            ) : (
                                                <strong>
                                                    {date(row.start_date, {
                                                        weekday: 'short',
                                                        month: 'short',
                                                        day: 'numeric',
                                                    })}
                                                </strong>
                                            )}
                                            <div className="mt-1">
                                                {row.end_date !== row.start_date
                                                    ? `until ${date(row.end_date, { month: 'short', day: 'numeric' })}`
                                                    : 'one day'}
                                            </div>
                                        </>
                                    }
                                />
                            ))}
                        </ul>
                    ) : (
                        <Empty icon={CalendarCheck}>
                            No approved leave in the next 14 days.
                        </Empty>
                    )}
                    {w.pending_leave > 0 && (
                        <p className="mt-2 text-xs text-muted-foreground">
                            Not shown:{' '}
                            {plural(w.pending_leave, 'leave request')} still
                            waiting for a decision.
                        </p>
                    )}
                </Card>
            </div>

            <div className="grid gap-4 lg:grid-cols-3">
                <Card
                    id="dash-watch-title"
                    title="Attendance watch"
                    aside={
                        <small className="text-xs text-muted-foreground">
                            {period[0].toUpperCase() + period.slice(1)}
                        </small>
                    }
                >
                    {w.watch.length ? (
                        <>
                            <ul className="divide-y">
                                {w.watch.map((row, i) => (
                                    <Row
                                        key={i}
                                        lead={<Avatar text={row.initials} />}
                                        title={row.name}
                                        sub={`${row.department ?? '—'}${row.late ? ` · avg ${Math.round(row.late_minutes / row.late)} min late` : ''}`}
                                        end={
                                            <div className="flex flex-col items-end gap-1">
                                                {row.absent > 0 && (
                                                    <Badge tone="danger">
                                                        {row.absent} absent
                                                    </Badge>
                                                )}
                                                {row.late > 0 && (
                                                    <Badge tone="warning">
                                                        {row.late} late
                                                    </Badge>
                                                )}
                                            </div>
                                        }
                                    />
                                ))}
                            </ul>
                            <p className="mt-2 text-xs text-muted-foreground">
                                Absent: scheduled, no clock-in and no approved
                                leave. Late: more than {props.grace} min after
                                the shift started.
                            </p>
                        </>
                    ) : (
                        <Empty icon={Award}>
                            No late arrivals or absences in the {period}.
                        </Empty>
                    )}
                </Card>

                <Card
                    id="dash-head-title"
                    title={`Headcount by ${w.headcount_by}`}
                    aside={
                        <small className="text-xs text-muted-foreground">
                            Active and on leave
                        </small>
                    }
                >
                    {w.headcount.length ? (
                        <div className="space-y-2">
                            {w.headcount.slice(0, 8).map(headRow)}
                            {w.headcount.length > 8 && (
                                <details>
                                    <summary className="cursor-pointer text-sm text-muted-foreground">
                                        Show {w.headcount.length - 8} more
                                    </summary>
                                    <div className="mt-2 space-y-2">
                                        {w.headcount.slice(8).map(headRow)}
                                    </div>
                                </details>
                            )}
                        </div>
                    ) : (
                        <Empty>No employees in this view.</Empty>
                    )}
                </Card>

                <Card
                    id="dash-claims-title"
                    title="Claims filed"
                    aside={
                        links.claims ? (
                            <CardLink href={links.claims}>Claims</CardLink>
                        ) : (
                            <small className="text-xs text-muted-foreground">
                                {period[0].toUpperCase() + period.slice(1)}
                            </small>
                        )
                    }
                >
                    {claimTotal ? (
                        <>
                            <div className="divide-y text-sm">
                                {[
                                    'Initiated',
                                    'Submitted',
                                    'Endorsed',
                                    'Approved',
                                    'Paid',
                                    'Rejected',
                                    'Cancelled',
                                ]
                                    .filter((s) => w.claims[s])
                                    .map((status) => (
                                        <div
                                            key={status}
                                            className="grid grid-cols-[1fr_3rem_7rem] items-center gap-2 py-1.5"
                                        >
                                            <span>
                                                <StatusBadge status={status} />
                                            </span>
                                            <span className="text-right tabular-nums">
                                                {w.claims[status].count}
                                            </span>
                                            <span className="text-right tabular-nums">
                                                {money(w.claims[status].amount)}
                                            </span>
                                        </div>
                                    ))}
                            </div>
                            <p className="mt-2 text-xs text-muted-foreground">
                                {plural(claimTotal, 'claim')} in the {period}.
                                {foreign
                                    ? ` Amounts add up peso claims only; ${foreign} in other currencies are counted, not added.`
                                    : ''}
                            </p>
                        </>
                    ) : (
                        <Empty icon={Receipt}>
                            No claims filed in the {period}.
                        </Empty>
                    )}
                </Card>
            </div>

            <div className="grid gap-4 xl:grid-cols-3">
                <div className="xl:col-span-2">
                    <Card
                        id="dash-activity-title"
                        title="Recent activity"
                        aside={
                            <div
                                role="tablist"
                                aria-label="Filter activity"
                                className="flex gap-1"
                            >
                                {(
                                    [
                                        ['all', 'All'],
                                        ['attendance', 'Clock-ins'],
                                        ['leave', 'Leave'],
                                        ['claim', 'Claims'],
                                    ] as const
                                ).map(([key, label]) => (
                                    <button
                                        key={key}
                                        type="button"
                                        role="tab"
                                        aria-selected={tab === key}
                                        aria-controls="dash-activity"
                                        onClick={() => setTab(key)}
                                        className={cn(
                                            'rounded-md px-2 py-1 text-xs',
                                            tab === key
                                                ? 'bg-primary text-primary-foreground'
                                                : 'hover:bg-muted',
                                        )}
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>
                        }
                    >
                        {w.activity.length ? (
                            <ul
                                id="dash-activity"
                                role="tabpanel"
                                aria-labelledby="dash-activity-title"
                                className="divide-y"
                            >
                                {activity.map((item, i) => {
                                    const icon = {
                                        attendance: LogIn,
                                        leave: Plane,
                                        claim: Receipt,
                                    }[item.type];
                                    const tone: Tone = (
                                        {
                                            attendance: 'success',
                                            leave: 'purple',
                                            claim: 'warning',
                                        } as const
                                    )[item.type];
                                    const Glyph = icon;
                                    return (
                                        <Row
                                            key={i}
                                            lead={
                                                <span
                                                    className={cn(
                                                        'flex size-9 shrink-0 items-center justify-center rounded-full',
                                                        TONE[tone],
                                                    )}
                                                    aria-hidden="true"
                                                >
                                                    <Glyph className="size-4" />
                                                </span>
                                            }
                                            title={item.who}
                                            sub={item.what}
                                            end={
                                                <>
                                                    {item.tone ? (
                                                        <Badge tone={item.tone}>
                                                            {item.status}
                                                        </Badge>
                                                    ) : (
                                                        <StatusBadge
                                                            status={item.status}
                                                        />
                                                    )}
                                                    <div className="mt-1">
                                                        <time
                                                            dateTime={item.at.replace(
                                                                ' ',
                                                                'T',
                                                            )}
                                                            title={item.when}
                                                        >
                                                            {item.ago}
                                                        </time>
                                                    </div>
                                                </>
                                            }
                                        />
                                    );
                                })}
                                {!activity.length && (
                                    <li className="py-2">
                                        <Empty>
                                            Nothing of this kind recently.
                                        </Empty>
                                    </li>
                                )}
                            </ul>
                        ) : (
                            <Empty>No activity yet.</Empty>
                        )}
                    </Card>
                </div>

                <Card
                    id="dash-hired-title"
                    title="Recently hired"
                    aside={
                        <CardLink href={links.employees}>
                            All employees
                        </CardLink>
                    }
                >
                    {w.hired.length ? (
                        <ul className="divide-y">
                            {w.hired.map((row) => (
                                <Row
                                    key={row.employee_id}
                                    lead={<Avatar text={row.initials} />}
                                    title={
                                        links.details ? (
                                            <a
                                                className="hover:underline"
                                                href={`/shared/employee/view-personal-details.php?id=${encodeURIComponent(row.employee_id)}`}
                                            >
                                                {row.name}
                                            </a>
                                        ) : (
                                            row.name
                                        )
                                    }
                                    sub={
                                        [row.position, row.department]
                                            .filter(Boolean)
                                            .join(' · ') || row.employee_code
                                    }
                                    end={
                                        <>
                                            <strong>
                                                {date(row.hire_date, {
                                                    month: 'short',
                                                    day: 'numeric',
                                                    year: 'numeric',
                                                })}
                                            </strong>
                                            {row.salary_amount !==
                                                undefined && (
                                                <div className="mt-1">
                                                    {money(row.salary_amount)}
                                                </div>
                                            )}
                                        </>
                                    }
                                />
                            ))}
                        </ul>
                    ) : (
                        <Empty>No employees in this view.</Empty>
                    )}
                </Card>
            </div>
        </>
    );
}

function PersonalView({ props, p }: { props: Props; p: Personal }) {
    const m = p.month;
    const links = props.links;
    const requestLinks: Record<string, string | null> = {
        leave: links.leave,
        claim: links.claims,
        overtime: links.overtime,
        correction: links.corrections,
    };
    const requestIcons = {
        leave: Plane,
        claim: Receipt,
        overtime: Timer,
        correction: PencilLine,
    };
    const requestTones: Record<string, Tone> = {
        leave: 'purple',
        claim: 'warning',
        overtime: 'info',
        correction: 'info',
    };
    return (
        <>
            <Section
                id="dash-me-title"
                icon={UserRound}
                title="My attendance and requests"
                note={`${props.monthName} so far, and the last 14 days`}
                actions={
                    links.ess && (
                        <a
                            className="flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                            href={links.ess}
                        >
                            <IdCard className="size-4" aria-hidden="true" />
                            Self-Service
                        </a>
                    )
                }
            >
                {p.attendance_todo.length > 0 && (
                    <div
                        role="status"
                        className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100"
                    >
                        Your attendance needs a look:{' '}
                        {p.attendance_todo
                            .map((x) =>
                                ['late_pattern', 'absence_pattern'].includes(
                                    x.type,
                                )
                                    ? x.summary.charAt(0).toLowerCase() +
                                      x.summary.slice(1)
                                    : `${date(x.work_date, { weekday: 'short', month: 'short', day: 'numeric' })} (${x.summary.charAt(0).toLowerCase() + x.summary.slice(1)})`,
                            )
                            .join('; ')}
                        .
                        {links.exceptions && (
                            <>
                                {' '}
                                <a
                                    className="font-medium underline"
                                    href={links.exceptions}
                                >
                                    Fix or explain it
                                </a>
                            </>
                        )}
                    </div>
                )}
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                    <Kpi
                        label="Present this month"
                        icon="calendar-check"
                        value={
                            <>
                                {m.present}{' '}
                                <small className="text-sm font-normal text-muted-foreground">
                                    of {m.scheduled} shifts
                                </small>
                            </>
                        }
                        note={
                            m.absent
                                ? `${plural(m.absent, 'shift')} without a clock-in`
                                : m.scheduled
                                  ? 'No missed shifts'
                                  : 'No shifts yet this month'
                        }
                    />
                    <Kpi
                        label="Late this month"
                        icon="alarm-clock"
                        value={m.late}
                        note={
                            m.late
                                ? `${m.late_minutes} min in total`
                                : 'Always on time'
                        }
                        warn={m.late > 0}
                    />
                    {p.leave_main && (
                        <Kpi
                            label={`${p.leave_main.name} left`}
                            icon="plane"
                            value={
                                <>
                                    {num(p.leave_main.left)}{' '}
                                    <small className="text-sm font-normal text-muted-foreground">
                                        of {num(p.leave_main.total)} days
                                    </small>
                                </>
                            }
                            note={
                                p.leave_sick
                                    ? `${num(p.leave_sick.left)} days of sick leave left`
                                    : 'See all balances below'
                            }
                        />
                    )}
                    <Kpi
                        label="Pending requests"
                        icon="hourglass"
                        value={p.pending}
                        note={
                            p.pending
                                ? 'Leave, claims or overtime waiting for a decision'
                                : 'Nothing waiting'
                        }
                    />
                    {p.payslip && (
                        <Kpi
                            label="Last net pay"
                            icon="wallet"
                            value={p.payslip.net_pay_text}
                            note={p.payslip.name}
                        />
                    )}
                </div>
            </Section>

            <Card
                id="dash-strip-title"
                title="My last 14 days"
                aside={<CardLink href={links.timesheet}>My timesheet</CardLink>}
            >
                <ol className="grid grid-cols-7 gap-2 sm:grid-cols-14">
                    {p.strip.map((day) => {
                        const title =
                            `${date(day.date, { weekday: 'long', month: 'short', day: 'numeric' })}: ${day.state === 'holiday' ? 'Holiday · ' + (day.holiday ?? '') : STATE_LABELS[day.state]}` +
                            (day.shift ? ' · ' + day.shift : '') +
                            (day.in_at ? ' · in ' + day.in_at : '') +
                            (day.minutes ? ` · ${day.minutes} min late` : '');
                        return (
                            <li
                                key={day.date}
                                title={title}
                                aria-label={title}
                                className={cn(
                                    'flex flex-col items-center rounded-lg border p-1.5 text-center text-xs',
                                    STATE_CLASS[day.state],
                                    day.date === props.todayDate &&
                                        'ring-2 ring-primary',
                                )}
                            >
                                <span className="text-muted-foreground">
                                    {date(day.date, { weekday: 'short' })}
                                </span>
                                <b className="text-base">
                                    {Number(day.date.slice(8, 10))}
                                </b>
                                <em className="not-italic">
                                    {STATE_LABELS[day.state]}
                                </em>
                            </li>
                        );
                    })}
                </ol>
            </Card>

            <div className="grid gap-4 lg:grid-cols-3">
                <Card
                    id="dash-balance-title"
                    title="Leave balances"
                    aside={<CardLink href={links.balance}>Details</CardLink>}
                >
                    {p.balances.length ? (
                        <>
                            <div className="space-y-2">
                                {p.balances.map((b) => {
                                    const left = Math.max(
                                        0,
                                        Number(b.total_days) -
                                            Number(b.used_days),
                                    );
                                    return (
                                        <Bar
                                            key={b.leave_name}
                                            label={b.leave_name}
                                            value={left}
                                            max={Number(b.total_days)}
                                            aria={`${b.leave_name}: ${num(left)} of ${num(b.total_days)} days left`}
                                        />
                                    );
                                })}
                            </div>
                            <p className="mt-2 text-xs text-muted-foreground">
                                Days left this year. The bar shows what is left
                                of each allowance.
                            </p>
                        </>
                    ) : (
                        <Empty>No leave allowance set up yet. Ask HR.</Empty>
                    )}
                </Card>

                <Card
                    id="dash-shifts-title"
                    title="My next 7 days"
                    aside={<CardLink href={links.schedule}>Schedule</CardLink>}
                >
                    {p.shifts.length ? (
                        <ul className="divide-y">
                            {p.shifts.map((s) => (
                                <Row
                                    key={s.work_date + s.name}
                                    lead={
                                        <Avatar
                                            square
                                            text={String(
                                                Number(
                                                    s.work_date.slice(8, 10),
                                                ),
                                            )}
                                        />
                                    }
                                    title={
                                        s.work_date === props.todayDate
                                            ? 'Today'
                                            : date(s.work_date, {
                                                  weekday: 'long',
                                              })
                                    }
                                    sub={s.name}
                                    end={
                                        s.starts_at ? (
                                            <>
                                                <strong className="block">
                                                    {s.starts_at}
                                                </strong>
                                                to {s.ends_at}
                                            </>
                                        ) : (
                                            'Time not set'
                                        )
                                    }
                                />
                            ))}
                        </ul>
                    ) : (
                        <Empty icon={Calendar}>
                            No shifts scheduled in the next 7 days.
                        </Empty>
                    )}
                </Card>

                <Card id="dash-req-title" title="My recent requests">
                    {p.requests.length ? (
                        <ul className="divide-y">
                            {p.requests.map((r, i) => {
                                const Glyph = requestIcons[r.type];
                                const href = requestLinks[r.type];
                                return (
                                    <Row
                                        key={i}
                                        lead={
                                            <span
                                                className={cn(
                                                    'flex size-9 shrink-0 items-center justify-center rounded-full',
                                                    TONE[requestTones[r.type]],
                                                )}
                                                aria-hidden="true"
                                            >
                                                <Glyph className="size-4" />
                                            </span>
                                        }
                                        title={
                                            href ? (
                                                <a
                                                    className="hover:underline"
                                                    href={href}
                                                >
                                                    {r.title}
                                                </a>
                                            ) : (
                                                r.title
                                            )
                                        }
                                        sub={r.detail}
                                        end={
                                            <>
                                                <StatusBadge
                                                    status={r.status}
                                                />
                                                <div className="mt-1">
                                                    {r.ago}
                                                </div>
                                            </>
                                        }
                                    />
                                );
                            })}
                        </ul>
                    ) : (
                        <Empty icon={Inbox}>
                            You have not filed any requests yet.
                        </Empty>
                    )}
                </Card>
            </div>
        </>
    );
}

export default function Dashboard(props: Props) {
    const { myDay } = props;
    return (
        <>
            <Head title="Dashboard" />
            <main className="space-y-6 p-4 md:p-6">
                <section
                    aria-labelledby="dash-hello"
                    className="grid gap-4 rounded-2xl border bg-gradient-to-br from-primary/10 to-transparent p-5 lg:grid-cols-[1fr_20rem]"
                >
                    <div className="space-y-3">
                        <div>
                            <h1
                                id="dash-hello"
                                className="text-2xl font-semibold"
                            >
                                {props.greeting}, {props.firstName}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                {props.today} · {props.displayRole}
                                {props.departmentName
                                    ? ` · ${props.departmentName}`
                                    : ''}
                            </p>
                        </div>
                        <span className="inline-flex items-center gap-1.5 rounded-full border bg-background px-2.5 py-1 text-xs">
                            <Eye className="size-3.5" aria-hidden="true" />
                            {props.scopeLabel}
                        </span>
                        {props.quick.length > 0 && (
                            <nav
                                aria-label="Quick actions"
                                className="flex flex-wrap gap-2"
                            >
                                {props.quick.map((action) => (
                                    <a
                                        key={action.href}
                                        href={action.href}
                                        className="inline-flex items-center gap-1.5 rounded-md border bg-background px-3 py-1.5 text-sm hover:bg-muted"
                                    >
                                        <Icon name={action.icon} />
                                        {action.label}
                                        {action.count > 0 && (
                                            <span
                                                className="rounded-full bg-primary px-1.5 text-xs text-primary-foreground"
                                                aria-label={`${action.count} waiting`}
                                            >
                                                {action.count}
                                            </span>
                                        )}
                                    </a>
                                ))}
                            </nav>
                        )}
                    </div>
                    {myDay && (
                        <aside
                            aria-label="My day"
                            className="rounded-xl border bg-background p-4"
                        >
                            <div className="mb-2 flex items-center justify-between text-sm">
                                <span className="font-medium">My day</span>
                                {props.links.timesheet && (
                                    <a
                                        className="text-primary hover:underline"
                                        href={props.links.timesheet}
                                    >
                                        My timesheet
                                    </a>
                                )}
                            </div>
                            <div className="flex items-center gap-2 font-semibold">
                                <span
                                    className={cn(
                                        'size-2.5 rounded-full',
                                        DOT[myDay.tone],
                                    )}
                                    aria-hidden="true"
                                />
                                {myDay.text}
                            </div>
                            {myDay.detail !== '' && (
                                <div className="text-sm text-muted-foreground">
                                    {myDay.detail}
                                </div>
                            )}
                            <div className="mt-3 flex items-center gap-2 border-t pt-3 text-sm text-muted-foreground">
                                {myDay.shift ? (
                                    <Clock
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <CalendarClock
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                )}
                                {myDay.footer}
                            </div>
                        </aside>
                    )}
                </section>

                <Attention props={props} />
                <Snapshot cards={props.cards} groups={props.groups} />
                {props.workforce && (
                    <WorkforceView props={props} w={props.workforce} />
                )}
                {props.personal && (
                    <PersonalView props={props} p={props.personal} />
                )}
            </main>
        </>
    );
}

Dashboard.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
