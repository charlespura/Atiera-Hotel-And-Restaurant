import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, useForm } from "@inertiajs/react";
import type { FormEvent, ReactNode } from "react";
import { FlashMessage, linkClass, Notice, Panel } from "@/components/erp";
import { Button } from "@/components/ui/button";
import AppLayout from "@/layouts/app-layout";

type Channel = "bell" | "email" | "discord";
type Switches = Record<Channel, boolean>;
type Props = {
    prefs: Switches & { departments: Record<string, Switches> };
    departments: { code: string; chip: string; name: string }[];
    discordConnected: boolean;
    discordUsername: string;
    signInEmail: string;
};

const channels: [Channel, string][] = [
    ["bell", "Bell"],
    ["email", "Email"],
    ["discord", "Discord"],
];

export default function NotificationPreferences(props: Props) {
    const form = useForm<{
        all: Switches;
        dept: Record<string, Switches>;
    }>({
        all: {
            bell: props.prefs.bell,
            email: props.prefs.email,
            discord: props.prefs.discord,
        },
        dept: props.prefs.departments,
    });
    const off = (channel: Channel) =>
        channel === "discord" && !props.discordConnected;
    const describe: Record<Channel, ReactNode> = {
        bell: "The bell at the top of every page",
        email: props.signInEmail
            ? `Sent to ${props.signInEmail}`
            : "Sent to your sign-in email",
        discord: props.discordConnected ? (
            `DMs from the ATIERA bot to ${props.discordUsername}`
        ) : (
            <>
                {translate("Not connected yet ·")}{" "}
                <a className={linkClass} href="/shared/user/setting">
                    {translate("Connect Discord")}</a>
            </>
        ),
    };
    function setColumn(channel: Channel, value: boolean) {
        form.setData(
            "dept",
            Object.fromEntries(
                Object.entries(form.data.dept).map(([code, s]) => [
                    code,
                    { ...s, [channel]: value },
                ]),
            ),
        );
    }
    function toggle(code: string, channel: Channel, value: boolean) {
        form.setData("dept", {
            ...form.data.dept,
            [code]: { ...form.data.dept[code], [channel]: value },
        });
    }
    function submit(event: FormEvent) {
        event.preventDefault();
        // Only switched-on boxes are sent, like an HTML form.
        form.transform((data) => ({
            all: Object.fromEntries(
                Object.entries(data.all)
                    .filter(([, on]) => on)
                    .map(([c]) => [c, "1"]),
            ),
            dept: Object.fromEntries(
                Object.entries(data.dept).map(([code, s]) => [
                    code,
                    Object.fromEntries(
                        Object.entries(s)
                            .filter(([, on]) => on)
                            .map(([c]) => [c, "1"]),
                    ),
                ]),
            ),
        }));
        form.post("/shared/settings/notification-preferences", {
            preserveScroll: true,
        });
    }
    return (
        <>
            <Head title={translate("Notification preferences")} />
            <div className="space-y-4">
                <PageTitle title={translate("Notification preferences")} fallback />
                <FlashMessage />
                <form onSubmit={submit} className="space-y-4">
                    <Panel title={translate("Channels")}>
                        <p className="mb-3 text-sm text-muted-foreground">
                            {translate("Turn a channel off to stop it for every department.")}</p>
                        <div className="space-y-2">
                            {channels.map(([channel, label]) => (
                                <label
                                    key={channel}
                                    className={`flex items-center justify-between gap-3 rounded-lg border p-3 ${off(channel) ? "opacity-60" : ""}`}
                                >
                                    <span>
                                        <strong className="block">
                                            {label}
                                            {channel === "discord" && (
                                                <span className="ml-2 text-xs font-normal text-muted-foreground">
                                                    {props.discordConnected
                                                        ? translate("Connected")
                                                        : translate("Not connected")}
                                                </span>
                                            )}
                                        </strong>
                                        <small className="text-muted-foreground">
                                            {describe[channel]}
                                        </small>
                                    </span>
                                    <input
                                        type="checkbox"
                                        aria-label={translate(":value1 for everything", { value1: label })}
                                        disabled={off(channel)}
                                        checked={form.data.all[channel]}
                                        onChange={(e) =>
                                            form.setData("all", {
                                                ...form.data.all,
                                                [channel]: e.target.checked,
                                            })
                                        }
                                    />
                                </label>
                            ))}
                        </div>
                        <div className="mt-3">
                            <Notice tone="info">
                                {translate("Work waiting for you, such as requests to approve and tasks assigned to you, always shows in the bell, even when the bell is off.")}</Notice>
                        </div>
                    </Panel>
                    <Panel title={translate("By department")}>
                        <p className="mb-3 text-sm text-muted-foreground">
                            {translate("Choose where each department's notifications reach you. A dimmed column is off under Channels.")}</p>
                        <div className="ui-table-scroll overflow-x-auto">
                            <table className="ui-table w-full text-sm">
                                <thead>
                                    <tr className="border-b text-left">
                                        <th className="py-2">{translate("Department")}</th>
                                        {channels.map(([channel, label]) => (
                                            <th
                                                key={channel}
                                                className={`py-2 text-center ${!form.data.all[channel] || off(channel) ? "opacity-50" : ""}`}
                                            >
                                                {label}
                                                <span className="mt-1 flex justify-center gap-1 text-xs font-normal">
                                                    <button
                                                        type="button"
                                                        className={linkClass}
                                                        disabled={off(channel)}
                                                        aria-label={translate("Turn :value1 on for every department", { value1: label })}
                                                        onClick={() =>
                                                            setColumn(
                                                                channel,
                                                                true,
                                                            )
                                                        }
                                                    >
                                                        {translate("All")}</button>
                                                    <button
                                                        type="button"
                                                        className={linkClass}
                                                        disabled={off(channel)}
                                                        aria-label={translate("Turn :value1 off for every department", { value1: label })}
                                                        onClick={() =>
                                                            setColumn(
                                                                channel,
                                                                false,
                                                            )
                                                        }
                                                    >
                                                        {translate("None")}</button>
                                                </span>
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.departments.map((d) => (
                                        <tr key={d.code} className="border-b">
                                            <td className="py-2">
                                                {d.chip && (
                                                    <span className="mr-2 rounded bg-muted px-1.5 py-0.5 text-xs font-semibold">
                                                        {d.chip}
                                                    </span>
                                                )}
                                                {d.name}
                                            </td>
                                            {channels.map(
                                                ([channel, label]) => (
                                                    <td
                                                        key={channel}
                                                        className={`text-center ${!form.data.all[channel] || off(channel) ? "opacity-50" : ""}`}
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            aria-label={`${label}: ${d.chip ? `${d.chip} · ` : ""}${d.name}`}
                                                            disabled={off(
                                                                channel,
                                                            )}
                                                            checked={
                                                                form.data.dept[
                                                                    d.code
                                                                ]?.[channel] ??
                                                                true
                                                            }
                                                            onChange={(e) =>
                                                                toggle(
                                                                    d.code,
                                                                    channel,
                                                                    e.target
                                                                        .checked,
                                                                )
                                                            }
                                                        />
                                                    </td>
                                                ),
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Panel>
                    <Button disabled={form.processing}>{translate("Save preferences")}</Button>
                </form>
            </div>
        </>
    );
}

NotificationPreferences.layout = (page: ReactNode) => (
    <AppLayout>{page}</AppLayout>
);
