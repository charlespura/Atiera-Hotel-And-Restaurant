import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from "@inertiajs/react";
import type { ReactNode } from "react";
import {
    linkClass,
    Notice,
    Panel,
    Stat,
    Stats,
    StatusBadge,
} from "@/components/erp";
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
            <Head title="System status" />
            <div className="space-y-4">
                <PageTitle title="System status" fallback />
                <Stats>
                    <Stat
                        label="Departments ready"
                        value={`${ready} of ${props.departments.length}`}
                        detail={
                            ready === props.departments.length
                                ? "Every department is installed."
                                : `${props.departments.length - ready} need setup, see below.`
                        }
                    />
                    <Stat
                        label="Changes this week"
                        value={week}
                        detail="Recorded in the audit trail."
                    />
                    <Stat
                        label="Email"
                        value={<StatusBadge status={DELIVERY[email.state]} />}
                        detail={`${email.waiting} waiting · ${email.sent} sent this week`}
                    />
                    <Stat
                        label="Discord"
                        value={
                            <StatusBadge
                                status={
                                    discord.state === "ok"
                                        ? "Set up"
                                        : DELIVERY[discord.state]
                                }
                            />
                        }
                        detail={`${discord.sent} sent this week`}
                    />
                </Stats>

                <Panel title="Departments · setup is checked against the database tables; last change comes from the audit trail (viewing a page is not a change)">
                    <div className="ui-table-scroll overflow-x-auto rounded-lg border">
                        <table className="ui-table w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_td]:align-top [&_th]:px-3 [&_th]:py-2">
                            <thead className="border-b bg-muted/40">
                                <tr>
                                    <th>Department</th>
                                    <th>Setup</th>
                                    <th>Last change</th>
                                    <th>
                                        <span className="sr-only">Open</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {props.departments.map((d) => (
                                    <tr
                                        key={d.code}
                                        className="border-b last:border-0"
                                    >
                                        <td>
                                            <span className="mr-2 inline-block min-w-12 text-xs font-bold tracking-wide text-muted-foreground">
                                                {d.code}
                                            </span>
                                            <strong>{d.name}</strong>
                                        </td>
                                        <td>
                                            {d.state === "ready" ? (
                                                <StatusBadge status="Ready" />
                                            ) : d.state === "setup" ? (
                                                <>
                                                    <StatusBadge status="Needs setup" />
                                                    <div className="mt-1.5 text-xs text-muted-foreground">
                                                        Import{" "}
                                                        {d.files.map(
                                                            (file, i) => (
                                                                <span
                                                                    key={file}
                                                                >
                                                                    {i
                                                                        ? ", then "
                                                                        : ""}
                                                                    <code>
                                                                        {file}
                                                                    </code>
                                                                </span>
                                                            ),
                                                        )}
                                                        . Missing:{" "}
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
                                            )}
                                        </td>
                                        <td>
                                            {d.ago}
                                            {d.week_changes > 0 && (
                                                <div className="text-xs text-muted-foreground">
                                                    {d.week_changes} change
                                                    {d.week_changes === 1
                                                        ? ""
                                                        : "s"}{" "}
                                                    this week
                                                </div>
                                            )}
                                        </td>
                                        <td>
                                            {d.state === "ready" && (
                                                <a
                                                    className={linkClass}
                                                    href={d.page}
                                                >
                                                    Open
                                                </a>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Panel>

                <Panel
                    title={
                        <span className="inline-flex flex-wrap items-center gap-2">
                            Database backups{" "}
                            <StatusBadge status={BACKUP[backups.state]} />
                            <small className="font-normal text-muted-foreground">
                                Encrypted daily copies of {backups.database};
                                each one is restored into a test database to
                                prove it works.
                            </small>
                        </span>
                    }
                >
                    {backups.messages.map((message) => (
                        <div key={message} className="mb-2">
                            <Notice>{message}</Notice>
                        </div>
                    ))}
                    <dl className={kv}>
                        <dt>Newest copy</dt>
                        <dd>{backups.newest ?? "None yet"}</dd>
                        <dt>Copies kept</dt>
                        <dd>
                            {backups.daily} daily (up to {backups.keepDaily}) ·{" "}
                            {backups.weekly} weekly (up to {backups.keepWeekly})
                        </dd>
                        <dt>Last restore test</dt>
                        <dd>{backups.test ?? "None yet"}</dd>
                    </dl>
                    <p className="mt-3 text-sm text-muted-foreground">
                        Back up now, test a restore or download the newest copy
                        on{" "}
                        <Link
                            className={linkClass}
                            href="/shared/settings/system-health"
                        >
                            Monitoring &amp; Maintenance
                        </Link>
                        . Daily job: <code>php artisan backup:run</code>.
                    </p>
                </Panel>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Panel title="Email and Discord delivery">
                        <h3 className="mb-2 text-sm font-semibold">Email</h3>
                        {email.missing.length > 0 ? (
                            <Notice tone="info">
                                Add {email.missing.join(", ")} to .env to send
                                notification emails.
                            </Notice>
                        ) : (
                            email.stuck && (
                                <Notice>
                                    {email.waiting} notification
                                    {email.waiting === 1 ? " has" : "s have"}{" "}
                                    waited {email.stuck_for}. The scheduled job{" "}
                                    <code>php artisan notifications:email</code>{" "}
                                    is probably not running. You can send them
                                    now on{" "}
                                    <Link
                                        className={linkClass}
                                        href="/shared/settings/email-notification"
                                    >
                                        Email Settings
                                    </Link>
                                    .
                                </Notice>
                            )
                        )}
                        <dl className={`${kv} mt-2`}>
                            <dt>Waiting</dt>
                            <dd>{email.waiting}</dd>
                            <dt>Sent this week</dt>
                            <dd>{email.sent}</dd>
                            <dt>Failed this week</dt>
                            <dd>
                                {email.failed}
                                {email.last_error && (
                                    <span className="text-muted-foreground">
                                        {" "}
                                        · last error:{" "}
                                        {email.last_error.slice(0, 120)}
                                    </span>
                                )}
                            </dd>
                            <dt>Last email</dt>
                            <dd>{email.last_ago}</dd>
                        </dl>
                        <h3 className="mt-4 mb-2 text-sm font-semibold">
                            Discord
                        </h3>
                        {!discord.configured && (
                            <Notice tone="info">
                                Add DISCORD_BOT_TOKEN to .env to send shift and
                                schedule messages on Discord.
                            </Notice>
                        )}
                        <dl className={`${kv} mt-2`}>
                            <dt>Sent this week</dt>
                            <dd>{discord.sent}</dd>
                            <dt>Failed this week</dt>
                            <dd>{discord.failed}</dd>
                            <dt>Last message</dt>
                            <dd>{discord.last_ago}</dd>
                        </dl>
                    </Panel>
                    <Panel title="Server settings · from .env; values are never shown">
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
                            Disk, memory, database connections and backups are
                            on{" "}
                            <Link
                                className={linkClass}
                                href="/shared/settings/system-health"
                            >
                                Monitoring &amp; Maintenance
                            </Link>
                            .
                        </p>
                    </Panel>
                </div>

                <details className="rounded-xl border bg-card p-4">
                    <summary className="cursor-pointer font-semibold">
                        HR3 page visits
                    </summary>
                    <p className="my-3 text-sm text-muted-foreground">
                        When each older HR3 page was last opened by anyone. This
                        is information only: a page nobody opened recently still
                        works.
                    </p>
                    <table className="ui-table w-full text-left text-sm [&_td]:px-3 [&_td]:py-1.5 [&_th]:px-3 [&_th]:py-1.5">
                        <thead className="border-b">
                            <tr>
                                <th>Page</th>
                                <th>Last opened</th>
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
                                        No page visits recorded yet.
                                    </td>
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
