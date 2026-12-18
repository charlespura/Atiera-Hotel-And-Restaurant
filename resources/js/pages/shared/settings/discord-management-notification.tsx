import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router } from "@inertiajs/react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
    Notice,
    Panel,
    Select,
    Stat,
    Stats,
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";
import { dateTime } from "@/lib/format";

type User = {
    employee_id: string;
    first_name: string;
    last_name: string;
    personal_email: string | null;
    discord_id: string;
    discord_username: string | null;
    connected_at: string | null;
    enabled: number;
};
type Pending = {
    notification_id: number;
    title: string;
    message: string;
    source_table: string;
    created_at: string;
    first_name: string;
    last_name: string;
    username: string | null;
};
type History = {
    notification_id: number;
    sent_at: string;
    status: string;
    title: string;
    first_name: string;
    last_name: string;
};
type Props = {
    configured: boolean;
    users: User[];
    pending: Pending[];
    history: History[];
    today: number;
    total: number;
};

const base = "/shared/settings/discord-management-notification";

export default function DiscordManagement(props: Props) {
    const [picked, setPicked] = useState<number[]>([]);
    const [employee, setEmployee] = useState("");
    const [message, setMessage] = useState("");
    const allPicked =
        props.pending.length > 0 && picked.length === props.pending.length;
    const toggle = (id: number) =>
        setPicked(
            picked.includes(id)
                ? picked.filter((p) => p !== id)
                : [...picked, id],
        );
    function send(data: Record<string, unknown>, question: string) {
        if (window.confirm(question)) {
            router.post(`${base}/send`, data as never, {
                preserveScroll: true,
                // A send that first needs the password comes back with the step-up prompt: keep the ticks.
                onSuccess: (page) => {
                    if (!page.props.stepUp) setPicked([]);
                },
            });
        }
    }
    function test(event: FormEvent) {
        event.preventDefault();
        send(
            { action: "test", employee_id: employee, message },
            "Send a test message on Discord now?",
        );
    }
    return (
        <>
            <Head title={translate("Discord notifications")} />
            <div className="space-y-4">
                <PageTitle title={translate("Discord notifications")} fallback />
                {!props.configured && (
                    <Notice tone="info">
                        {translate("Add DISCORD_BOT_TOKEN to .env to send Discord messages.")}</Notice>
                )}
                <Stats>
                    <Stat label={translate("Connected people")} value={props.users.length} />
                    <Stat
                        label={translate("Waiting for Discord")}
                        value={props.pending.length}
                        detail={translate("Sent every minute by php artisan notifications:discord")}
                    />
                    <Stat label={translate("Sent today")} value={props.today} />
                    <Stat label={translate("Sent in total")} value={props.total} />
                </Stats>

                <Panel
                    title={translate("Waiting for Discord · :value1", { value1: props.pending.length })}
                    actions={
                        <span className="flex flex-wrap gap-2">
                            <Button
                                size="sm"
                                variant="outline"
                                disabled={picked.length === 0}
                                onClick={() =>
                                    send(
                                        { action: "selected", ids: picked },
                                        `Send ${picked.length} ticked notification(s) on Discord now?`,
                                    )
                                }
                            >
                                {translate("Send ticked (")}{picked.length})
                            </Button>
                            <Button
                                size="sm"
                                disabled={props.pending.length === 0}
                                onClick={() =>
                                    send(
                                        { action: "all" },
                                        `Send all ${props.pending.length} waiting notification(s) on Discord now?`,
                                    )
                                }
                            >
                                {translate("Send all pending")}</Button>
                        </span>
                    }
                >
                    <label className="mb-2 flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={allPicked}
                            onChange={() =>
                                setPicked(
                                    allPicked
                                        ? []
                                        : props.pending.map(
                                              (p) => p.notification_id,
                                          ),
                                )
                            }
                        />
                        {translate("Tick all")}</label>
                    <DataTable
                        label={translate("Waiting for Discord")}
                        rows={props.pending}
                        rowKey={(r) => String(r.notification_id)}
                        empty={translate("Nothing is waiting for Discord.")}
                        columns={[
                            {
                                label: translate("Send"),
                                cell: (r) => (
                                    <input
                                        type="checkbox"
                                        aria-label={translate("Send :value1", { value1: r.title })}
                                        checked={picked.includes(
                                            r.notification_id,
                                        )}
                                        onChange={() =>
                                            toggle(r.notification_id)
                                        }
                                    />
                                ),
                            },
                            {
                                label: translate("Person"),
                                cell: (r) => (
                                    <>
                                        {`${r.first_name} ${r.last_name}`}
                                        <div className="text-xs text-muted-foreground">
                                            {r.username ?? ""}
                                        </div>
                                    </>
                                ),
                            },
                            {
                                label: translate("Notification"),
                                cell: (r) => (
                                    <>
                                        <div className="font-medium">
                                            {r.title}
                                        </div>
                                        <div className="line-clamp-2 text-xs text-muted-foreground">
                                            {r.message}
                                        </div>
                                    </>
                                ),
                            },
                            { label: translate("Type"), cell: (r) => r.source_table },
                            {
                                label: translate("Created"),
                                cell: (r) => (
                                    <span className="whitespace-nowrap">
                                        {dateTime(r.created_at)}
                                    </span>
                                ),
                            },
                        ]}
                    />
                </Panel>

                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <Panel title={translate("Send a test message")}>
                        <form onSubmit={test} className="space-y-3">
                            <Field label={translate("Person")}>
                                <Select
                                    required
                                    blank={translate("Choose…")}
                                    options={props.users.map((u) => ({
                                        value: u.employee_id,
                                        label: `${u.first_name} ${u.last_name} · ${u.discord_username ?? u.discord_id}`,
                                    }))}
                                    value={employee}
                                    onChange={(e) =>
                                        setEmployee(e.target.value)
                                    }
                                />
                            </Field>
                            <Field label={translate("Message")}>
                                <Input
                                    maxLength={1500}
                                    placeholder={translate("This is a test notification from the management console.")}
                                    value={message}
                                    onChange={(e) => setMessage(e.target.value)}
                                />
                            </Field>
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={!employee}
                            >
                                {translate("Send test")}</Button>
                        </form>
                    </Panel>
                    <Panel title={translate("Connected people · :value1", { value1: props.users.length })}>
                        <DataTable
                            label={translate("Connected people")}
                            rows={props.users}
                            rowKey={(r) => r.employee_id}
                            empty={translate("Nobody has connected Discord yet.")}
                            columns={[
                                {
                                    label: translate("Person"),
                                    cell: (r) => (
                                        <>
                                            {`${r.first_name} ${r.last_name}`}
                                            <div className="text-xs text-muted-foreground">
                                                {r.personal_email ?? ""}
                                            </div>
                                        </>
                                    ),
                                },
                                {
                                    label: translate("Discord"),
                                    cell: (r) =>
                                        r.discord_username ?? r.discord_id,
                                },
                                {
                                    label: translate("Messages"),
                                    cell: (r) => (
                                        <StatusBadge
                                            status={
                                                Number(r.enabled) ? "On" : "Off"
                                            }
                                        />
                                    ),
                                },
                                {
                                    label: translate("Connected"),
                                    cell: (r) =>
                                        r.connected_at
                                            ? dateTime(r.connected_at)
                                            : "—",
                                },
                            ]}
                        />
                    </Panel>
                </div>

                <Panel title={translate("The last 50 sent")}>
                    <DataTable
                        label={translate("Sent history")}
                        rows={props.history}
                        rowKey={(r) => `${r.notification_id}-${r.sent_at}`}
                        empty={translate("Nothing has been sent on Discord yet.")}
                        columns={[
                            {
                                label: translate("Sent"),
                                cell: (r) => (
                                    <span className="whitespace-nowrap">
                                        {dateTime(r.sent_at)}
                                    </span>
                                ),
                            },
                            {
                                label: translate("Person"),
                                cell: (r) => `${r.first_name} ${r.last_name}`,
                            },
                            { label: translate("Notification"), cell: (r) => r.title },
                            {
                                label: translate("Result"),
                                cell: (r) => (
                                    <StatusBadge
                                        status={
                                            r.status.charAt(0).toUpperCase() +
                                            r.status.slice(1)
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

DiscordManagement.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
