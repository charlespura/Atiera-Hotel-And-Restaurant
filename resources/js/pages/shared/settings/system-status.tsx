import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from "@inertiajs/react";
import type { ReactNode } from "react";
import { linkClass, Notice, Panel, Stat, Stats, StatusBadge, DataTable } from "@/components/erp";
import AppLayout from "@/layouts/app-layout";

type Department = {
    code: string;
    name: string;
    page: string;
    state: "ready" | "setup" | "error";
    error: string | null;
    missing: string[];
    files: string[];
    ago: string;
    week_changes: number;
};
type Backups = {
    state: "ok" | "warning" | "off";
    messages: string[];
    newest: string | null;
    daily: number;
    weekly: number;
    keepDaily: number;
    keepWeekly: number;
    test: string | null;
    database: string;
};
type Props = {
    departments: Department[];
    email: {
        state: "ok" | "warning" | "off";
        missing: string[];
        waiting: number;
        sent: number;
        failed: number;
        stuck: boolean;
        jobs_late: number;
        last_error: string | null;
        last_ago: string;
        stuck_for: string | null;
    };
    discord: {
        state: "ok" | "warning" | "off";
        configured: boolean;
        sent: number;
        failed: number;
        last_ago: string;
    };
    settings: [string, boolean, string][];
    visits: [string, string][];
    backups: Backups;
};

const DELIVERY: Record<string, string> = {
    ok: "Working",
    warning: "Needs attention",
    off: "Not set up",
};
const BACKUP: Record<string, string> = {
    ok: "Protected",
    warning: "Needs attention",
    off: "Not set up",
};
const kv =
    "grid grid-cols-[minmax(0,12rem)_1fr] gap-x-4 gap-y-1.5 text-sm [&_dt]:text-muted-foreground";

export default function SystemStatus(props: Props) {
    const ready = props.departments.filter((d) => d.state === "ready").length;
    const week = props.departments.reduce((sum, d) => sum + d.week_changes, 0);
    const { email, discord, backups } = props;
    return (
        <>
            <Head title={translate("System status")} />
            <div className="space-y-4">
                <PageTitle title={translate("System status")} fallback />
                <Stats>
                    <Stat
                        label={translate("Departments ready")}
                        value={`${ready} of ${props.departments.length}`}
                        detail={
                            ready === props.departments.length
                                ? translate("Every department is installed.")
                                : translate(":value1 need setup, see below.", { value1: props.departments.length - ready })
                        }
                    />
                    <Stat
                        label={translate("Changes this week")}
                        value={week}
                        detail={translate("Recorded in the audit trail.")}
                    />
                    <Stat
                        label={translate("Email")}
                        value={<StatusBadge status={DELIVERY[email.state]} />}
                        detail={translate(":value1 waiting · :value2 sent this week", { value1: email.waiting, value2: email.sent })}
                    />
                    <Stat
                        label={translate("Discord")}
                        value={
                            <StatusBadge
                                status={
                                    discord.state === "ok"
                                        ? "Set up"
                                        : DELIVERY[discord.state]
                                }
                            />
                        }
                        detail={translate(":value1 sent this week", { value1: discord.sent })}
                    />
                </Stats>

                <Panel title={translate("Departments · setup is checked against the database tables; last change comes from the audit trail (viewing a page is not a change)")}>
                    <DataTable label={translate("Departments · setup is checked against the database tables; last change comes from the audit trail (viewing a page is not a change)")} rows={props.departments} rowKey={(d) => String(d.code)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Department"), cell: (d) => <><span className="mr-2 inline-block min-w-12 text-xs font-bold tracking-wide text-muted-foreground">
                                                {d.code}
                                            </span>
                                            <strong>{d.name}</strong></> },
    { label: translate("Setup"), cell: (d) => d.state === "ready" ? (
                                                <StatusBadge status="Ready" />
                                            ) : d.state === "setup" ? (
                                                <>
                                                    <StatusBadge status="Needs setup" />
                                                    <div className="mt-1.5 text-xs text-muted-foreground">
                                                        {translate("Import")}{" "}
                                                        {d.files.map(
                                                            (file, i) => (
                                                                <span
                                                                    key={file}
                                                                >
                                                                    {i
                                                                        ? translate(", then ")
                                                                        : ""}
                                                                    <code>
                                                                        {file}
                                                                    </code>
                                                                </span>
                                                            ),
                                                        )}
                                                        {translate(". Missing:")}{" "}
                                                        {d.missing.join(", ")}.
                                                    </div>
                                                </>
                                            ) : (
                                                <>
                                                    <StatusBadge status="Unavailable" />
                                                    <div className="mt-1.5 text-xs text-muted-foreground">
                                                        {d.error}
                                                    </div>
                                                </>
                                            ) },
    { label: translate("Last change"), cell: (d) => <>{d.ago}
                                            {d.week_changes > 0 && (
                                                <div className="text-xs text-muted-foreground">
                                                    {d.week_changes}  {translate("change")}{d.week_changes === 1
                                                        ? ""
                                                        : "s"}{" "}
                                                    {translate("this week")}</div>
                                            )}</> },
    { label: translate("Open"), cell: (d) => d.state === "ready" && (
                                                <a
                                                    className={linkClass}
                                                    href={d.page}
                                                >
                                                    {translate("Open")}</a>
                                            ) },
]} />
                </Panel>

                <Panel
                    title={
                        <span className="inline-flex flex-wrap items-center gap-2">
                            {translate("Database backups")}{" "}
                            <StatusBadge status={BACKUP[backups.state]} />
                            <small className="font-normal text-muted-foreground">
                                {translate("Encrypted daily copies of")} {backups.database}{translate("; each one is restored into a test database to prove it works.")}</small>
                        </span>
                    }
                >
                    {backups.messages.map((message) => (
                        <div key={message} className="mb-2">
                            <Notice>{message}</Notice>
                        </div>
                    ))}
                    <dl className={kv}>
                        <dt>{translate("Newest copy")}</dt>
                        <dd>{backups.newest ?? translate("None yet")}</dd>
                        <dt>{translate("Copies kept")}</dt>
                        <dd>
                            {backups.daily}  {translate("daily (up to")} {backups.keepDaily}) ·{" "}
                            {backups.weekly}  {translate("weekly (up to")} {backups.keepWeekly})
                        </dd>
                        <dt>{translate("Last restore test")}</dt>
                        <dd>{backups.test ?? translate("None yet")}</dd>
                    </dl>
                    <p className="mt-3 text-sm text-muted-foreground">
                        {translate("Back up now, test a restore or download the newest copy on")}{" "}
                        <Link
                            className={linkClass}
                            href="/shared/settings/system-health"
                        >
                            {translate("Monitoring & Maintenance")}</Link>
                        {translate(". Daily job:")} <code>{translate("php artisan backup:run")}</code>.
                    </p>
                </Panel>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Panel title={translate("Email and Discord delivery")}>
                        <h3 className="mb-2 text-sm font-semibold">{translate("Email")}</h3>
                        {email.missing.length > 0 ? (
                            <Notice tone="info">
                                {translate("Add")} {email.missing.join(", ")}  {translate("to .env to send notification emails.")}</Notice>
                        ) : (
                            email.stuck && (
                                <Notice>
                                    {email.waiting}  {translate("notification")}{email.waiting === 1 ? translate(" has") : translate("s have")}{" "}
                                    {translate("waited")} {email.stuck_for}{translate(". The scheduled job")}{" "}
                                    <code>{translate("php artisan notifications:email")}</code>{" "}
                                    {translate("is probably not running. You can send them now on")}{" "}
                                    <Link
                                        className={linkClass}
                                        href="/shared/settings/email-notification"
                                    >
                                        {translate("Email Settings")}</Link>
                                    .
                                </Notice>
                            )
                        )}
                        {email.jobs_late > 0 && (
                            <Notice>
                                {translate(
                                    "Emails waiting more than 10 minutes to be sent: :value1. The queue worker is probably not running. Start it with php artisan queue:work.",
                                    { value1: email.jobs_late },
                                )}
                            </Notice>
                        )}
                        <dl className={`${kv} mt-2`}>
                            <dt>{translate("Waiting")}</dt>
                            <dd>{email.waiting}</dd>
                            <dt>{translate("Sent this week")}</dt>
                            <dd>{email.sent}</dd>
                            <dt>{translate("Failed this week")}</dt>
                            <dd>
                                {email.failed}
                                {email.last_error && (
                                    <span className="text-muted-foreground">
                                        {" "}
                                        {translate("· last error:")}{" "}
                                        {email.last_error.slice(0, 120)}
                                    </span>
                                )}
                            </dd>
                            <dt>{translate("Last email")}</dt>
                            <dd>{email.last_ago}</dd>
                        </dl>
                        <h3 className="mt-4 mb-2 text-sm font-semibold">
                            {translate("Discord")}</h3>
                        {!discord.configured && (
                            <Notice tone="info">
                                {translate("Add DISCORD_BOT_TOKEN to .env to send shift and schedule messages on Discord.")}</Notice>
                        )}
                        <dl className={`${kv} mt-2`}>
                            <dt>{translate("Sent this week")}</dt>
                            <dd>{discord.sent}</dd>
                            <dt>{translate("Failed this week")}</dt>
                            <dd>{discord.failed}</dd>
                            <dt>{translate("Last message")}</dt>
                            <dd>{discord.last_ago}</dd>
                        </dl>
                    </Panel>
                    <Panel title={translate("Server settings · from .env; values are never shown")}>
                        <ul className="space-y-3.5">
                            {props.settings.map(([label, ok, note]) => (
                                <li
                                    key={label}
                                    className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1"
                                >
                                    <StatusBadge status={ok ? "OK" : "Fix"} />
                                    <strong className="text-sm">{label}</strong>
                                    <p className="col-start-2 text-sm text-muted-foreground">
                                        {note}
                                    </p>
                                </li>
                            ))}
                        </ul>
                        <p className="mt-4 text-sm text-muted-foreground">
                            {translate("Disk, memory, database connections and backups are on")}{" "}
                            <Link
                                className={linkClass}
                                href="/shared/settings/system-health"
                            >
                                {translate("Monitoring & Maintenance")}</Link>
                            .
                        </p>
                    </Panel>
                </div>

                <details className="rounded-xl border bg-card p-4">
                    <summary className="cursor-pointer font-semibold">
                        {translate("HR3 page visits")}</summary>
                    <p className="my-3 text-sm text-muted-foreground">
                        {translate("When each older HR3 page was last opened by anyone. This is information only: a page nobody opened recently still works.")}</p>
                    <table className="ui-table w-full text-left text-sm [&_td]:px-3 [&_td]:py-1.5 [&_th]:px-3 [&_th]:py-1.5">
                        <thead className="border-b">
                            <tr>
                                <th>{translate("Page")}</th>
                                <th>{translate("Last opened")}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {props.visits.map(([name, age]) => (
                                <tr
                                    key={name}
                                    className="border-b last:border-0"
                                >
                                    <td>{name}</td>
                                    <td>{age}</td>
                                </tr>
                            ))}
                            {props.visits.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={2}
                                        className="text-muted-foreground"
                                    >
                                        {translate("No page visits recorded yet.")}</td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </details>
            </div>
        </>
    );
}

SystemStatus.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
