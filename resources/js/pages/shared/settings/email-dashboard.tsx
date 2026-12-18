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
            <Head title="Email dashboard" />
            <div className="space-y-4">
                <PageTitle title="Email dashboard" fallback />
                <Stats>
                    <Stat
                        label={translate("Pending notifications")}
                        value={pending}
                        detail="Awaiting email"
                    />
                    <Stat
                        label={translate("Today")}
                        value={stats.today.total}
                        detail={`${stats.today.sent} sent / ${stats.today.failed} failed`}
                    />
                    <Stat
                        label={translate("Last 7 days")}
                        value={stats.week.total}
                        detail={`${stats.week.sent} sent / ${stats.week.failed} failed`}
                    />
                    <Stat
                        label="Success rate"
                        value={`${rate}%`}
                        detail={translate("Last 7 days")}
                    />
                </Stats>
                <Panel title="Latest email logs">
                    <DataTable
                        label="Latest email logs"
                        rows={stats.latest}
                        rowKey={(l) => String(l.log_id)}
                        empty="No emails have been sent yet."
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
                                            {l.notification_title ?? "N/A"}
                                        </div>
                                        <small className="text-muted-foreground">
                                            {l.source_table ?? ""}
                                        </small>
                                    </>
                                ),
                            },
                            {
                                label: "Recipient",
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
                                label: "Error",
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
