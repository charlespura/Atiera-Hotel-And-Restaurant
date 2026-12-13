import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router } from "@inertiajs/react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
    Pager,
    Panel,
    query,
    Select,
    Stat,
    Stats,
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";
import { date, dateTime } from "@/lib/format";

type Day = { date: string; success: number; failed: number };
type Row = {
    log_id: number | string;
    user_id: string | null;
    username: string | null;
    full_name: string;
    roles: string;
    login_time: string;
    logout_time: string | null;
    ip_address: string | null;
    user_agent: string | null;
    login_status: string;
};
type Filters = { q: string; status: string; sort: string; dir: string };
type Props = {
    activity: {
        days: Day[];
        success: number;
        failed: number;
        success_rate: string;
        failure_rate: string;
    };
    rows: Row[];
    total: number;
    page: number;
    pages: number;
    filters: Filters;
    statuses: Record<string, string>;
};

const base = "/shared/user/user-log";
const sorts = [
    { value: "login", label: "Sign-in time" },
    { value: "logout", label: "Sign-out time" },
    { value: "user", label: "Username" },
    { value: "ip", label: "IP address" },
    { value: "browser", label: "Browser" },
    { value: "status", label: "Result" },
];

/** One bar per day, oldest on the left; hover or focus a bar for its date and count. */
function DayBars({
    days,
    pick,
    noun,
    barClass,
}: {
    days: Day[];
    pick: (day: Day) => number;
    noun: string;
    barClass: string;
}) {
    const max = Math.max(0, ...days.map(pick));
    return (
        <div>
            <div
                className="flex h-14 items-end gap-0.5"
                role="list"
                aria-label={`${noun} per day`}
            >
                {days.map((day) => {
                    const value = pick(day);
                    const height =
                        max > 0 ? Math.max(8, (value / max) * 100) : 8;
                    const label = `${date(day.date)}: ${value} ${noun}`;
                    return (
                        <div
                            key={day.date}
                            role="listitem"
                            tabIndex={0}
                            aria-label={label}
                            className="group relative flex h-full flex-1 items-end outline-none"
                        >
                            <div
                                style={{ height: `${height}%` }}
                                className={`w-full rounded-t ${value > 0 ? barClass : "bg-muted"} group-hover:opacity-75 group-focus:opacity-75`}
                            />
                            <div className="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 rounded-md border bg-popover px-2 py-1 text-center text-xs whitespace-nowrap shadow group-hover:block group-focus:block">
                                <div className="text-muted-foreground">
                                    {date(day.date)}
                                </div>
                                <div className="font-semibold">
                                    {value} {noun}
                                </div>
                            </div>
                        </div>
                    );
                })}
            </div>
            <div className="mt-2 flex justify-between text-xs text-muted-foreground">
                <span>30 days ago</span>
                <span>Today</span>
            </div>
        </div>
    );
}

export default function UserLog(props: Props) {
    const [f, setF] = useState(props.filters);
    const set = (key: keyof Filters) => (e: { target: { value: string } }) =>
        setF({ ...f, [key]: e.target.value });
    function filter(event: FormEvent) {
        event.preventDefault();
        router.get(base + query({ ...f }));
    }
    const a = props.activity;
    return (
        <>
            <Head title="Login logs" />
            <div className="space-y-4">
                <PageTitle title="Login logs" fallback />
                <Stats>
                    <Stat
                        label="Successful sign-ins"
                        value={a.success.toLocaleString()}
                        detail="Last 30 days"
                    />
                    <Stat
                        label="Failed sign-ins"
                        value={a.failed.toLocaleString()}
                        detail="Last 30 days"
                    />
                    <Stat
                        label="Success rate"
                        value={`${a.success_rate}%`}
                        detail={`${a.failure_rate}% failed`}
                    />
                </Stats>
                <div className="grid gap-4 lg:grid-cols-2">
                    <Panel title="Login activity · successful sign-ins per day">
                        <DayBars
                            days={a.days}
                            pick={(d) => d.success}
                            noun="sign-ins"
                            barClass="bg-emerald-600 dark:bg-emerald-500"
                        />
                    </Panel>
                    <Panel title="Failed login activity · failed sign-ins per day">
                        <DayBars
                            days={a.days}
                            pick={(d) => d.failed}
                            noun="failed"
                            barClass="bg-red-600 dark:bg-red-500"
                        />
                    </Panel>
                </div>
                <Panel>
                    <form
                        onSubmit={filter}
                        className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5"
                    >
                        <Field label="Search" className="lg:col-span-2">
                            <Input
                                value={f.q}
                                placeholder="User, name, role, IP or browser"
                                onChange={set("q")}
                            />
                        </Field>
                        <Field label="Result">
                            <Select
                                blank="Any result"
                                options={Object.entries(props.statuses).map(
                                    ([value, label]) => ({ value, label }),
                                )}
                                value={f.status}
                                onChange={set("status")}
                            />
                        </Field>
                        <Field label="Sort by">
                            <Select
                                options={sorts}
                                value={f.sort}
                                onChange={set("sort")}
                            />
                        </Field>
                        <Field label="Order">
                            <Select
                                options={[
                                    {
                                        value: "desc",
                                        label: "Newest / Z–A first",
                                    },
                                    {
                                        value: "asc",
                                        label: "Oldest / A–Z first",
                                    },
                                ]}
                                value={f.dir}
                                onChange={set("dir")}
                            />
                        </Field>
                        <div className="flex gap-2">
                            <Button>Filter</Button>
                            <Button asChild variant="outline">
                                <Link href={base}>Reset</Link>
                            </Button>
                        </div>
                    </form>
                </Panel>
                <Panel title={`Sign-ins · ${props.total.toLocaleString()}`}>
                    <DataTable
                        label="Sign-ins"
                        rows={props.rows}
                        rowKey={(r) => String(r.log_id)}
                        empty="No sign-ins recorded yet."
                        columns={[
                            {
                                label: "User",
                                cell: (r) => (
                                    <div className="space-y-0.5">
                                        <div className="font-medium">
                                            {r.full_name || "—"}
                                        </div>
                                        <div className="text-muted-foreground">
                                            {r.username || "Unknown user"}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {r.user_id || "—"}
                                        </div>
                                    </div>
                                ),
                            },
                            { label: "Role", cell: (r) => r.roles || "—" },
                            {
                                label: "Sign-in",
                                cell: (r) => (
                                    <span className="whitespace-nowrap">
                                        {dateTime(r.login_time)}
                                    </span>
                                ),
                            },
                            {
                                label: "Sign-out",
                                cell: (r) => (
                                    <span className="whitespace-nowrap">
                                        {r.logout_time
                                            ? dateTime(r.logout_time)
                                            : "—"}
                                    </span>
                                ),
                            },
                            {
                                label: "IP address",
                                cell: (r) => r.ip_address || "—",
                            },
                            {
                                label: "Browser",
                                cell: (r) => (
                                    <small className="block max-w-xs break-words text-muted-foreground">
                                        {r.user_agent || "—"}
                                    </small>
                                ),
                            },
                            {
                                label: "Result",
                                cell: (r) => (
                                    <StatusBadge
                                        status={
                                            props.statuses[r.login_status] ??
                                            r.login_status
                                        }
                                    />
                                ),
                            },
                        ]}
                    />
                    <div className="mt-3">
                        <Pager
                            page={props.page}
                            pages={props.pages}
                            total={props.total}
                            href={(page) =>
                                base + query({ ...props.filters, page })
                            }
                        />
                    </div>
                </Panel>
            </div>
        </>
    );
}

UserLog.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
