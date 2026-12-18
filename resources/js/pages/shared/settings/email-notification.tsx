import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router } from "@inertiajs/react";
import type { ReactNode } from "react";
import {
    DataTable,
    linkClass,
    Notice,
    Panel,
    Stat,
    Stats,
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import AppLayout from "@/layouts/app-layout";
import { dateTime } from "@/lib/format";

type Log = {
    log_id: number;
    created_at: string;
    notification_id?: number;
    notification_title?: string | null;
    source_table?: string | null;
    recipient_email: string | null;
    recipient_id?: string | null;
    recipient_role: string | null;
    status: string;
    error_message: string | null;
};
type Props = {
    mode: "overview" | "logs" | "diagnose";
    delivery: {
        missing: string[];
        waiting: number;
        sent: number;
        failed: number;
        stuck: boolean;
        oldest_ago: string;
        last_ago: string;
        stuck_for: string | null;
    };
    stats: {
        total: number;
        sent: number;
        failed: number;
        pending: number;
        recent_logs: Log[];
    } | null;
    diagnosis: {
        employees: {
            employee_id: string;
            first_name: string;
            last_name: string;
            personal_email: string;
            user_id: string | null;
            valid: boolean;
        }[];
        pending: {
            notification_id: number;
            recipient_role: string;
            recipient_id: string | null;
            title: string;
            created_at: string;
            status: string;
        }[];
        logs: Log[];
    } | null;
};

const base = "/shared/settings/email-notification";
const statusLabel = (s: string) => s.charAt(0).toUpperCase() + s.slice(1);

function sendNow(waiting: number) {
    if (
        window.confirm(
            `Send ${waiting} waiting email${waiting === 1 ? "" : "s"} now? Up to 100 waiting notifications are emailed to their recipients now.`,
        )
    ) {
        router.post(`${base}/send`);
    }
}

function Logs({ logs, full }: { logs: Log[]; full?: boolean }) {
    return (
        <DataTable
            label="Email log"
            rows={logs}
            rowKey={(r) => String(r.log_id)}
            empty="No email logs found."
            columns={[
                { label: "ID", cell: (r) => r.log_id },
                {
                    label: translate("Date"),
                    cell: (r) => (
                        <span className="whitespace-nowrap">
                            {dateTime(r.created_at)}
                        </span>
                    ),
                },
                ...(full
                    ? [
                          {
                              label: translate("Notification"),
                              cell: (r: Log) => r.notification_id ?? "—",
                          },
                          {
                              label: "Recipient ID",
                              cell: (r: Log) => (
                                  <code className="text-xs">
                                      {r.recipient_id ?? "N/A"}
                                  </code>
                              ),
                          },
                      ]
                    : [
                          {
                              label: translate("Notification"),
                              cell: (r: Log) => (
                                  <>
                                      <div>
                                          {(
                                              r.notification_title ?? "N/A"
                                          ).slice(0, 40)}
                                      </div>
                                      <div className="text-xs text-muted-foreground">
                                          {r.source_table ?? ""}
                                      </div>
                                  </>
                              ),
                          },
                      ]),
                { label: "Recipient", cell: (r) => r.recipient_email ?? "N/A" },
                { label: translate("Role"), cell: (r) => r.recipient_role ?? "N/A" },
                {
                    label: translate("Status"),
                    cell: (r) => <StatusBadge status={statusLabel(r.status)} />,
                },
                {
                    label: "Error",
                    cell: (r) =>
                        r.error_message ? (
                            <span className="text-xs text-destructive">
                                {r.error_message}
                            </span>
                        ) : null,
                },
            ]}
        />
    );
}

export default function EmailNotification(props: Props) {
    const d = props.delivery;
    return (
        <>
            <Head title="Email notification" />
            <div className="space-y-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <PageTitle title="Email notification system" fallback />
                        <p className="text-sm text-muted-foreground">
                            Sends in-app notifications by email and keeps a
                            delivery log.
                        </p>
                    </div>
                    {props.mode !== "overview" && (
                        <Button asChild variant="outline">
                            <Link href={base}>Back to email settings</Link>
                        </Button>
                    )}
                </div>

                {props.mode === "logs" && props.stats && (
                    <>
                        <Stats>
                            <Stat
                                label="Total (30 days)"
                                value={props.stats.total}
                            />
                            <Stat label={translate("Sent")} value={props.stats.sent} />
                            <Stat label={translate("Failed")} value={props.stats.failed} />
                            <Stat label={translate("Pending")} value={props.stats.pending} />
                        </Stats>
                        <Panel title="The 50 newest emails">
                            <Logs logs={props.stats.recent_logs} />
                        </Panel>
                    </>
                )}

                {props.mode === "diagnose" && props.diagnosis && (
                    <>
                        <p className="text-sm">
                            <a
                                className={linkClass}
                                href={`${base}?stats=1`}
                                target="_blank"
                                rel="noopener"
                            >
                                Raw statistics (JSON)
                            </a>
                        </p>
                        <Panel
                            title={`All employees with email addresses · ${props.diagnosis.employees.length}`}
                        >
                            <DataTable
                                label="Employees with email"
                                rows={props.diagnosis.employees}
                                rowKey={(r) => r.employee_id}
                                empty="No employee has an email address."
                                columns={[
                                    {
                                        label: "Employee ID",
                                        cell: (r) => (
                                            <code className="text-xs">
                                                {r.employee_id}
                                            </code>
                                        ),
                                    },
                                    {
                                        label: translate("Name"),
                                        cell: (r) =>
                                            `${r.first_name} ${r.last_name}`,
                                    },
                                    {
                                        label: translate("Email"),
                                        cell: (r) => r.personal_email,
                                    },
                                    {
                                        label: "User ID",
                                        cell: (r) => (
                                            <code className="text-xs">
                                                {r.user_id ?? "NULL"}
                                            </code>
                                        ),
                                    },
                                    {
                                        label: "Valid?",
                                        cell: (r) => (
                                            <StatusBadge
                                                status={
                                                    r.valid
                                                        ? "Valid"
                                                        : "Invalid"
                                                }
                                            />
                                        ),
                                    },
                                ]}
                            />
                        </Panel>
                        <Panel title={translate("Pending notifications")}>
                            <DataTable
                                label={translate("Pending notifications")}
                                rows={props.diagnosis.pending}
                                rowKey={(r) => String(r.notification_id)}
                                empty="No pending notifications."
                                columns={[
                                    {
                                        label: "ID",
                                        cell: (r) => r.notification_id,
                                    },
                                    {
                                        label: translate("Role"),
                                        cell: (r) => r.recipient_role,
                                    },
                                    {
                                        label: "Recipient ID",
                                        cell: (r) => (
                                            <code className="text-xs">
                                                {r.recipient_id ?? "NULL"}
                                            </code>
                                        ),
                                    },
                                    { label: translate("Title"), cell: (r) => r.title },
                                    {
                                        label: translate("Created"),
                                        cell: (r) => dateTime(r.created_at),
                                    },
                                    { label: translate("Status"), cell: (r) => r.status },
                                ]}
                            />
                        </Panel>
                        <Panel title="Recent email logs">
                            <Logs logs={props.diagnosis.logs} full />
                        </Panel>
                    </>
                )}

                {props.mode === "overview" && (
                    <>
                        <Stats>
                            <Stat
                                label="Mail settings"
                                value={
                                    <StatusBadge
                                        status={
                                            d.missing.length
                                                ? "Not set up"
                                                : "Set up"
                                        }
                                    />
                                }
                                detail={
                                    d.missing.length
                                        ? `Missing in .env: ${d.missing.join(", ")}`
                                        : "MAIL_* settings found in .env."
                                }
                            />
                            <Stat
                                label="Waiting to send"
                                value={d.waiting}
                                detail={
                                    d.waiting
                                        ? `Oldest: ${d.oldest_ago}`
                                        : translate("Nothing waiting.")
                                }
                            />
                            <Stat
                                label={translate("Sent this week")}
                                value={d.sent}
                                detail={`Last email: ${d.last_ago}`}
                            />
                            <Stat
                                label={translate("Failed this week")}
                                value={d.failed}
                                detail={
                                    d.failed
                                        ? "See the email logs for the errors."
                                        : "No failures."
                                }
                            />
                        </Stats>
                        {d.stuck && d.missing.length === 0 && (
                            <Notice>
                                {d.waiting} notification
                                {d.waiting === 1 ? " has" : "s have"} waited{" "}
                                {d.stuck_for} for email, so the scheduled job{" "}
                                <code>php artisan notifications:email</code> is
                                probably not running. You can send them now
                                below.
                            </Notice>
                        )}
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                            {(
                                [
                                    [
                                        "Email logs",
                                        "Every email from the last 30 days, with failures and their error messages.",
                                        `${base}?view=1`,
                                        "Open logs",
                                    ],
                                    [
                                        "Send pending emails",
                                        "Send the notifications that are waiting now, instead of waiting for the scheduled job.",
                                        null,
                                        "Send now",
                                    ],
                                    [
                                        "Diagnose",
                                        "Check the queue and recent errors when emails do not arrive. Includes the raw JSON statistics.",
                                        `${base}?diagnose=1`,
                                        "Run diagnosis",
                                    ],
                                    [
                                        "Email dashboard",
                                        "Today's and this week's totals with the success rate, and the latest emails sent.",
                                        "/shared/settings/email-dashboard",
                                        "Open dashboard",
                                    ],
                                ] as const
                            ).map(([title, text, href, button]) => (
                                <div
                                    key={title}
                                    className="flex flex-col gap-3 rounded-xl border bg-card p-5"
                                >
                                    <h2 className="font-semibold">{title}</h2>
                                    <p className="flex-1 text-sm text-muted-foreground">
                                        {text}
                                    </p>
                                    {href === null ? (
                                        <Button
                                            className="self-start"
                                            variant={
                                                d.waiting
                                                    ? "default"
                                                    : "outline"
                                            }
                                            onClick={() => sendNow(d.waiting)}
                                        >
                                            {button}
                                        </Button>
                                    ) : (
                                        <Button
                                            asChild
                                            className="self-start"
                                            variant="outline"
                                        >
                                            <Link href={href}>{button}</Link>
                                        </Button>
                                    )}
                                </div>
                            ))}
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

EmailNotification.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
