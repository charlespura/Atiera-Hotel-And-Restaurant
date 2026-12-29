import { t as translate } from '@/lib/i18n';
import { Link } from "@inertiajs/react";
import { DataTable, linkClass, StatusBadge } from "@/components/erp";
import type { ServerPages } from "@/components/erp";
import { dateTime } from "@/lib/format";

export type TicketRow = {
    ticket_id: string;
    ticket_no: string;
    title: string;
    status: string;
    priority: string;
    is_breached: number | string;
    department_name: string;
    category_name: string;
    requester_name?: string | null;
    assignee_name?: string | null;
    created_at: string;
    resolve_due_at: string | null;
};

/** The ticket table shared by My requests and the queue. */
export function TicketTable({
    tickets,
    showPeople,
    server,
    empty,
}: {
    tickets: TicketRow[];
    showPeople: boolean;
    /** The queue comes page by page; My requests is one person's and comes whole. */
    server?: ServerPages;
    empty?: string;
}) {
    return (
        <DataTable
            label={translate("Tickets")}
            rows={tickets}
            rowKey={(t) => t.ticket_id}
            empty={empty ?? translate("No tickets.")}
            server={server}
            columns={[
                {
                    label: translate("Ticket"),
                    cell: (t) => (
                        <>
                            <Link
                                className={linkClass}
                                href={`/shared/helpdesk/ticket?id=${encodeURIComponent(t.ticket_id)}`}
                            >
                                {t.ticket_no}
                            </Link>
                            <br />
                            {t.title}
                        </>
                    ),
                },
                {
                    label: translate("Sent to"),
                    cell: (t) => `${t.department_name} · ${t.category_name}`,
                },
                ...(showPeople
                    ? [
                          {
                              label: translate("Requested by"),
                              cell: (t: TicketRow) =>
                                  t.requester_name || "Staff",
                          },
                          {
                              label: translate("Assigned to"),
                              cell: (t: TicketRow) => t.assignee_name || "—",
                          },
                      ]
                    : []),
                {
                    label: translate("Status"),
                    cell: (t) => (
                        <span className="flex flex-wrap gap-1">
                            <StatusBadge status={t.status} />
                            <StatusBadge status={t.priority} />
                            {Number(t.is_breached) ? (
                                <StatusBadge status="Overdue" />
                            ) : null}
                        </span>
                    ),
                },
                { label: translate("Sent"), cell: (t) => dateTime(t.created_at) },
            ]}
        />
    );
}
