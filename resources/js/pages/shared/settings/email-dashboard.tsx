import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head } from "@inertiajs/react";
import type { ReactNode } from "react";
import { DataTable, Panel, Stat, Stats, StatusBadge } from "@/components/erp";
import AppLayout from "@/layouts/app-layout";
import { dateTime } from "@/lib/format";

type Totals = { total: number; sent: number; failed: number };
type Log = {
    log_id: number;
    created_at: string;
    recipient_email: string | null;
    recipient_role: string | null;
    status: string;
    error_message: string | null;
    notification_title: string | null;
    source_table: string | null;
};
type Props = {
    stats: { today: Totals; week: Totals; latest: Log[] };
    pending: number;
};

export default function EmailDashboard({ stats, pending }: Props) {
    const rate =
        stats.week.total > 0
            ? Math.round((stats.week.sent / stats.week.total) * 1000) / 10
            : 0;
    return (
        <>
            <Head title={translate("Email dashboard")} />
            <div className="space-y-4">
                <PageTitle title={translate("Email dashboard")} fallback />
                <Stats>
                    <Stat
                        label={translate("Pending notifications")}
                        value={pending}
                        detail={translate("Awaiting email")}
                    />
                    <Stat
                        label={translate("Today")}
                        value={stats.today.total}
                        detail={translate(":value1 sent / :value2 failed", { value1: stats.today.sent, value2: stats.today.failed })}
                    />
                    <Stat
                        label={translate("Last 7 days")}
                        value={stats.week.total}
                        detail={translate(":value1 sent / :value2 failed", { value1: stats.week.sent, value2: stats.week.failed })}
                    />
                    <Stat
                        label={translate("Success rate")}
                        value={`${rate}%`}
                        detail={translate("Last 7 days")}
                    />
                </Stats>
                <Panel title={translate("Latest email logs")}>
                    <DataTable
                        label={translate("Latest email logs")}
                        rows={stats.latest}
                        rowKey={(l) => String(l.log_id)}
                        empty={translate("No emails have been sent yet.")}
                        columns={[
                            {
                                label: translate("Time"),
                                cell: (l) => dateTime(l.created_at),
                            },
                            {
                                label: translate("Notification"),
                                cell: (l) => (
                                    <>
                                        <div
                                            className="max-w-xs truncate"
                                            title={l.notification_title ?? ""}
                                        >
                                            {l.notification_title ?? translate("N/A")}
                                        </div>
                                        <small className="text-muted-foreground">
                                            {l.source_table ?? ""}
                                        </small>
                                    </>
                                ),
                            },
                            {
                                label: translate("Recipient"),
                                cell: (l) => l.recipient_email ?? "N/A",
                            },
                            {
                                label: translate("Role"),
                                cell: (l) => l.recipient_role ?? "N/A",
                            },
                            {
                                label: translate("Status"),
                                cell: (l) => <StatusBadge status={l.status} />,
                            },
                            {
                                label: translate("Error"),
                                cell: (l) =>
                                    l.error_message ? (
                                        <span
                                            className="block max-w-xs truncate text-destructive"
                                            title={l.error_message}
                                        >
                                            {l.error_message}
                                        </span>
                                    ) : (
                                        "—"
                                    ),
                            },
                        ]}
                    />
                </Panel>
            </div>
        </>
    );
}

EmailDashboard.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
