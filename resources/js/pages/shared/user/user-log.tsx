import { tk, t as translate  } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router } from "@inertiajs/react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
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
    { value: "login", label: tk("Sign-in time") },
    { value: "logout", label: tk("Sign-out time") },
    { value: "user", label: tk("Username") },
    { value: "ip", label: tk("IP address") },
    { value: "browser", label: tk("Browser") },
    { value: "status", label: tk("Result") },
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
                aria-label={translate(":value1 per day", { value1: noun })}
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
                <span>{translate("30 days ago")}</span>
                <span>{translate("Today")}</span>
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
            <Head title={translate("Login logs")} />
            <div className="space-y-4">
                <PageTitle title={translate("Login logs")} fallback />
                <Stats>
                    <Stat
                        label={translate("Successful sign-ins")}
                        value={a.success.toLocaleString()}
                        detail={translate("Last 30 days")}
                    />
                    <Stat
                        label={translate("Failed sign-ins")}
                        value={a.failed.toLocaleString()}
                        detail={translate("Last 30 days")}
                    />
                    <Stat
                        label={translate("Success rate")}
                        value={`${a.success_rate}%`}
                        detail={translate(":value1% failed", { value1: a.failure_rate })}
                    />
                </Stats>
                <div className="grid gap-4 lg:grid-cols-2">
                    <Panel title={translate("Login activity · successful sign-ins per day")}>
                        <DayBars
                            days={a.days}
                            pick={(d) => d.success}
                            noun="sign-ins"
                            barClass="bg-emerald-600 dark:bg-emerald-500"
                        />
                    </Panel>
                    <Panel title={translate("Failed login activity · failed sign-ins per day")}>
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
                        <Field label={translate("Search")} className="lg:col-span-2">
                            <Input
                                value={f.q}
                                placeholder={translate("User, name, role, IP or browser")}
                                onChange={set("q")}
                            />
                        </Field>
                        <Field label={translate("Result")}>
                            <Select
                                blank={translate("Any result")}
                                options={Object.entries(props.statuses).map(
                                    ([value, label]) => ({ value, label }),
                                )}
                                value={f.status}
                                onChange={set("status")}
                            />
                        </Field>
                        <Field label={translate("Sort by")}>
                            <Select
                                options={sorts.map((item) => ({ ...item, label: translate(item.label) }))}
                                value={f.sort}
                                onChange={set("sort")}
                            />
                        </Field>
                        <Field label={translate("Order")}>
                            <Select
                                options={[
                                    {
                                        value: "desc",
                                        label: translate("Newest / Z–A first"),
                                    },
                                    {
                                        value: "asc",
                                        label: translate("Oldest / A–Z first"),
                                    },
                                ]}
                                value={f.dir}
                                onChange={set("dir")}
                            />
                        </Field>
                        <div className="flex gap-2">
                            <Button>{translate("Filter")}</Button>
                            <Button asChild variant="outline">
                                <Link href={base}>{translate("Reset")}</Link>
                            </Button>
                        </div>
                    </form>
                </Panel>
                <Panel title={translate("Sign-ins · :value1", { value1: props.total.toLocaleString() })}>
                    <DataTable server={{ page: props.page, pages: props.pages, total: props.total, href: (page) =>
                                base + query({ ...props.filters, page }) }}
                        label={translate("Sign-ins")}
                        rows={props.rows}
                        rowKey={(r) => String(r.log_id)}
                        empty={translate("No sign-ins recorded yet.")}
                        columns={[
                            {
                                label: translate("User"),
                                cell: (r) => (
                                    <div className="space-y-0.5">
                                        <div className="font-medium">
                                            {r.full_name || "—"}
                                        </div>
                                        <div className="text-muted-foreground">
                                            {r.username || translate("Unknown user")}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {r.user_id || "—"}
                                        </div>
                                    </div>
                                ),
                            },
                            { label: translate("Role"), cell: (r) => r.roles || "—" },
                            {
                                label: translate("Sign-in"),
                                cell: (r) => (
                                    <span className="whitespace-nowrap">
                                        {dateTime(r.login_time)}
                                    </span>
                                ),
                            },
                            {
                                label: translate("Sign-out"),
                                cell: (r) => (
                                    <span className="whitespace-nowrap">
                                        {r.logout_time
                                            ? dateTime(r.logout_time)
                                            : "—"}
                                    </span>
                                ),
                            },
                            {
                                label: translate("IP address"),
                                cell: (r) => r.ip_address || "—",
                            },
                            {
                                label: translate("Browser"),
                                cell: (r) => (
                                    <small className="block max-w-xs break-words text-muted-foreground">
                                        {r.user_agent || "—"}
                                    </small>
                                ),
                            },
                            {
                                label: translate("Result"),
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
                </Panel>
            </div>
        </>
    );
}

UserLog.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
