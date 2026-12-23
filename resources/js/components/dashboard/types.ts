/** The props of the home dashboard (App\Http\Controllers\Shared\DashboardController). */
export type Tone =
    | 'success'
    | 'warning'
    | 'danger'
    | 'info'
    | 'neutral'
    | 'purple';

/** One line of "Needs your attention". */
export type Todo = {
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

/** One list of "Today": the people, guests or items behind the work (App\Shared\Dashboard\TodayWork). */
export type TodayList = {
    key: string;
    title: string;
    count: number;
    link: string | null;
    icon: string;
    rows: { title: string; sub: string; end: string; tone: Tone }[];
};

export type Figure = {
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

export type MyDay = {
    shift: string | null;
    state: string;
    tone: Tone;
    text: string;
    detail: string;
    holiday: string | null;
    footer: string;
};

export type Trend = {
    scheduled: number;
    present: number;
    late: number;
    absent: number;
    leave: number;
};

export type Workforce = {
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

export type Personal = {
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

type LinkName =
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
    | 'corrections';

export type DashboardProps = {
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
    quick: { href: string; label: string; icon: string; count: number }[];
    myDay: MyDay | null;
    todos: Todo[];
    todayLists: TodayList[];
    approvals: number;
    covering: string[];
    escalationDays: number;
    cards: Figure[];
    groups: Record<string, string>;
    departments: { department_id: string; name: string }[];
    department: string;
    days: number;
    periods: number[];
    grace: number;
    workforce: Workforce | null;
    personal: Personal | null;
    links: Record<LinkName, string | null>;
};
