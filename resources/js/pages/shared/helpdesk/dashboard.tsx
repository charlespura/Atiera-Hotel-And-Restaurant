import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head } from "@inertiajs/react";
import type { ReactNode } from "react";
import { DataTable, Panel, Stat, Stats } from "@/components/erp";
import AppLayout from "@/layouts/app-layout";

type Props = {
    departments: {
        department_id: string;
        name: string;
        open_tickets: number | string | null;
        breached_tickets: number | string | null;
    }[];
    summary: {
        total: number;
        open_count: number;
        breaches: number;
        breach_percent: number;
        avg_resolution_minutes: number | null;
    };
    categories: {
        name: string;
        department_name: string;
        total: number | string;
    }[];
    handlers: {
        name: string;
        resolved_count: number | string;
        avg_resolution_minutes: number | string | null;
    }[];
};

const duration = (minutes: number | string | null) => {
    if (minutes === null) return "—";
    const m = Math.round(Number(minutes));
    return m >= 60 ? `${Math.floor(m / 60)}h ${m % 60}m` : `${m}m`;
};

export default function HelpdeskDashboard({
    departments,
    summary,
    categories,
    handlers,
}: Props) {
    return (
        <>
            <Head title={translate("Helpdesk dashboard")} />
            <div className="space-y-4">
                <PageTitle title={translate("Helpdesk dashboard")} fallback />
                <Stats>
                    <Stat label={translate("Tickets")} value={summary.total} />
                    <Stat label={translate("Open")} value={summary.open_count} />
                    <Stat
                        label={translate("Past target time")}
                        value={summary.breaches}
                        detail={translate(":value1% of tickets", { value1: summary.breach_percent })}
                    />
                    <Stat
                        label={translate("Average resolution")}
                        value={duration(summary.avg_resolution_minutes)}
                    />
                </Stats>
                <div className="grid gap-4 lg:grid-cols-2">
                    <Panel title={translate("By department")}>
                        <DataTable
                            label={translate("By department")}
                            rows={departments}
                            rowKey={(d) => d.department_id}
                            empty={translate("No departments.")}
                            columns={[
                                { label: translate("Department"), cell: (d) => d.name },
                                {
                                    label: translate("Open"),
                                    numeric: true,
                                    cell: (d) => Number(d.open_tickets ?? 0),
                                },
                                {
                                    label: translate("Overdue"),
                                    numeric: true,
                                    cell: (d) =>
                                        Number(d.breached_tickets ?? 0),
                                },
                            ]}
                        />
                    </Panel>
                    <Panel title={translate("Top categories")}>
                        <DataTable
                            label={translate("Top categories")}
                            rows={categories}
                            rowKey={(c) => `${c.department_name}-${c.name}`}
                            empty={translate("No categories.")}
                            columns={[
                                {
                                    label: translate("Category"),
                                    cell: (c) =>
                                        `${c.name} · ${c.department_name}`,
                                },
                                {
                                    label: translate("Tickets"),
                                    numeric: true,
                                    cell: (c) => Number(c.total),
                                },
                            ]}
                        />
                    </Panel>
                    <Panel title={translate("Handlers")}>
                        <DataTable
                            label={translate("Handlers")}
                            rows={handlers}
                            rowKey={(h) => h.name}
                            empty={translate("No resolved tickets yet.")}
                            columns={[
                                { label: translate("Handler"), cell: (h) => h.name },
                                {
                                    label: translate("Resolved"),
                                    numeric: true,
                                    cell: (h) => Number(h.resolved_count),
                                },
                                {
                                    label: translate("Average time"),
                                    numeric: true,
                                    cell: (h) =>
                                        duration(h.avg_resolution_minutes),
                                },
                            ]}
                        />
                    </Panel>
                </div>
            </div>
        </>
    );
}

HelpdeskDashboard.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
