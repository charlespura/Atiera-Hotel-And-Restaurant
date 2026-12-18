import { t as translate } from '@/lib/i18n';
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
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";
import { date } from "@/lib/format";

type Filters = {
    type: string;
    department: string;
    alerts: string;
    read: string;
    days: string;
    q: string;
};
type Row = {
    notification_id: number;
    title: string;
    message: string;
    type: string;
    department: string;
    about: string | null;
    about_department: string | null;
    sent_to: string;
    created_at: string;
    is_read: boolean;
    is_enabled: boolean;
};
type Props = {
    departments: Record<string, string>;
    departmentOn: Record<string, boolean>;
    types: { value: string; label: string }[];
    filters: Filters;
    rows: Row[];
    total: number;
    page: number;
    pages: number;
};

const base = "/shared/settings/notification-management";
const time = (value: string) =>
    new Date(value.replace(" ", "T")).toLocaleTimeString([], {
        hour: "numeric",
        minute: "2-digit",
    });

export default function NotificationManagement(props: Props) {
    const [f, setF] = useState(props.filters);
    const set = (key: keyof Filters) => (e: { target: { value: string } }) =>
        setF({ ...f, [key]: e.target.value });
    const back = base + query({ ...props.filters, page: props.page });
    function filter(event: FormEvent) {
        event.preventDefault();
        router.get(base + query({ ...f }));
    }
    function toggleDepartment(code: string, label: string, on: boolean) {
        const message = on
            ? `Turn off alerts for ${label}? No email, Discord or pop-up alerts for ${label} notifications, for anyone, including the ones already there. They still show in the bell.`
            : `Turn on alerts for ${label}? Every ${label} notification gets its alerts back, including ones turned off one by one. People who turned a channel off for themselves keep their choice.`;
        if (window.confirm(message)) {
            router.post(
                back,
                { department: code, alerts: on ? "off" : "on" },
                { preserveScroll: true },
            );
        }
    }
    function toggleOne(row: Row) {
        router.post(
            back,
            {
                notification_id: row.notification_id,
                alerts: row.is_enabled ? "off" : "on",
            },
            { preserveScroll: true },
        );
    }
    const filtered = Object.values(props.filters).some(Boolean);
    return (
        <>
            <Head title={translate("Notification management")} />
            <div className="space-y-4">
                <PageTitle title={translate("Notification management")} fallback />
                <Panel title={translate("Alerts by department")}>
                    <p className="mb-3 text-sm text-muted-foreground">
                        {translate("Alerts are the email, Discord and browser pop-up messages. The bell inside ATIERA always shows every notification. Each person can also choose per department in")}{" "}
                        <Link
                            className="font-medium underline underline-offset-4"
                            href="/shared/settings/notification-preferences"
                        >
                            {translate("Notification preferences")}</Link>
                        .
                    </p>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {Object.entries(props.departments).map(
                            ([code, label]) => {
                                const on = props.departmentOn[code] ?? true;
                                return (
                                    <div
                                        key={code}
                                        className="flex items-center justify-between gap-3 rounded-lg border p-3"
                                    >
                                        <div>
                                            <strong className="block text-sm">
                                                {label}
                                            </strong>
                                            <StatusBadge
                                                status={
                                                    on
                                                        ? "Alerts on"
                                                        : "Alerts off"
                                                }
                                            />
                                        </div>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            aria-label={on ? translate('Turn off alerts for :name', { name: label }) : translate('Turn on alerts for :name', { name: label })}
                                            onClick={() =>
                                                toggleDepartment(
                                                    code,
                                                    label,
                                                    on,
                                                )
                                            }
                                        >
                                            {on ? translate('Turn off') : translate('Turn on')}
                                        </Button>
                                    </div>
                                );
                            },
                        )}
                    </div>
                </Panel>
                <Panel
                    title={translate("Notifications · :value1 · newest first", { value1: props.total.toLocaleString() })}
                >
                    <form
                        onSubmit={filter}
                        className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7"
                    >
                        <Field label={translate("Search")} className="xl:col-span-2">
                            <Input
                                value={f.q}
                                placeholder={translate("Title or message")}
                                onChange={set("q")}
                            />
                        </Field>
                        <Field label={translate("Type")}>
                            <Select
                                blank={translate("All types")}
                                options={props.types}
                                value={f.type}
                                onChange={set("type")}
                            />
                        </Field>
                        <Field label={translate("Department")}>
                            <Select
                                blank={translate("All departments")}
                                options={Object.entries(props.departments).map(
                                    ([value, label]) => ({ value, label }),
                                )}
                                value={f.department}
                                onChange={set("department")}
                            />
                        </Field>
                        <Field label={translate("Alerts")}>
                            <Select
                                blank={translate("On and off")}
                                options={[
                                    { value: "on", label: translate("Alerts on") },
                                    { value: "off", label: translate("Alerts off") },
                                ]}
                                value={f.alerts}
                                onChange={set("alerts")}
                            />
                        </Field>
                        <Field label={translate("Read")}>
                            <Select
                                blank={translate("Read and unread")}
                                options={[
                                    { value: "unread", label: translate("Unread") },
                                    { value: "read", label: translate("Read") },
                                ]}
                                value={f.read}
                                onChange={set("read")}
                            />
                        </Field>
                        <Field label={translate("Date")}>
                            <Select
                                blank={translate("Any time")}
                                options={[
                                    { value: "7", label: translate("Last 7 days") },
                                    { value: "30", label: translate("Last 30 days") },
                                    { value: "90", label: translate("Last 90 days") },
                                ]}
                                value={f.days}
                                onChange={set("days")}
                            />
                        </Field>
                        <div className="flex items-end gap-2">
                            <Button>{translate("Apply")}</Button>
                            {filtered && (
                                <Button asChild variant="outline">
                                    <Link href={base}>{translate("Clear")}</Link>
                                </Button>
                            )}
                        </div>
                    </form>
                    <DataTable server={{ page: props.page, pages: props.pages, total: props.total, href: (page) =>
                                base + query({ ...props.filters, page }) }}
                        label={translate("Notifications")}
                        rows={props.rows}
                        rowKey={(r) => String(r.notification_id)}
                        empty={translate("No notifications match these filters.")}
                        columns={[
                            {
                                label: translate("Notification"),
                                cell: (r) => (
                                    <div
                                        className={`max-w-md ${r.is_enabled ? "" : "opacity-60"}`}
                                    >
                                        <div className="font-medium">
                                            {r.title}
                                        </div>
                                        <div
                                            className="line-clamp-2 text-xs text-muted-foreground"
                                            title={r.message}
                                        >
                                            {r.message}
                                        </div>
                                    </div>
                                ),
                            },
                            {
                                label: translate("Type"),
                                cell: (r) => (
                                    <>
                                        {r.type}
                                        <div className="text-xs text-muted-foreground">
                                            {r.department}
                                        </div>
                                    </>
                                ),
                            },
                            {
                                label: translate("About"),
                                cell: (r) =>
                                    r.about ? (
                                        <>
                                            {r.about}
                                            {r.about_department && (
                                                <div className="text-xs text-muted-foreground">
                                                    {r.about_department}
                                                </div>
                                            )}
                                        </>
                                    ) : (
                                        <span className="text-muted-foreground">
                                            —
                                        </span>
                                    ),
                            },
                            { label: translate("Sent to"), cell: (r) => r.sent_to },
                            {
                                label: translate("Date"),
                                cell: (r) => (
                                    <span className="whitespace-nowrap">
                                        {date(r.created_at)}
                                        <div className="text-xs text-muted-foreground">
                                            {time(r.created_at)}
                                        </div>
                                    </span>
                                ),
                            },
                            {
                                label: translate("Read"),
                                cell: (r) => (
                                    <StatusBadge
                                        status={r.is_read ? "Read" : "Unread"}
                                    />
                                ),
                            },
                            {
                                label: translate("Alerts"),
                                cell: (r) => (
                                    <StatusBadge
                                        status={r.is_enabled ? "On" : "Off"}
                                    />
                                ),
                            },
                            {
                                label: translate("Action"),
                                cell: (r) => (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="whitespace-nowrap"
                                        aria-label={r.is_enabled ? translate('Turn off alerts for :name', { name: r.title }) : translate('Turn on alerts for :name', { name: r.title })}
                                        onClick={() => toggleOne(r)}
                                    >
                                        {r.is_enabled ? translate('Turn off') : translate('Turn on')}
                                    </Button>
                                ),
                            },
                        ]}
                    />
                </Panel>
            </div>
        </>
    );
}

NotificationManagement.layout = (page: ReactNode) => (
    <AppLayout>{page}</AppLayout>
);
