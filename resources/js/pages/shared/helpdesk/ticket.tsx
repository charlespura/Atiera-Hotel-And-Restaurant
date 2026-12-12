import { Head, Link, router, useForm } from "@inertiajs/react";
import { useEffect, useState } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    Details,
    Field,
    FlashMessage,
    linkClass,
    Panel,
    Select,
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import AppLayout from "@/layouts/app-layout";
import { dateTime, money } from "@/lib/format";

type Ticket = Record<string, string | number | null | boolean> & {
    ticket_id: string;
    ticket_no: string;
    title: string;
    status: string;
    priority: string;
    created_at: string;
    response_due_at: string;
    resolve_due_at: string;
    first_response_at: string | null;
    resolved_at: string | null;
    paused_minutes: number | string;
};
type Event = {
    history_id: string;
    event_type: string;
    old_value: string | null;
    new_value: string | null;
    note: string | null;
    is_internal: number | string;
    actor_name: string;
    created_at: string;
};
type Props = {
    ticket: Ticket;
    timeline: Event[];
    isRequester: boolean;
    isHandler: boolean;
    canAssign: boolean;
    canPickUp: boolean;
    staff: { employee_id: string; name: string }[];
    allowedStatuses: string[];
    purchaseRequest: { pr_id: string; pr_no: string; status: string } | null;
    stockRequest: {
        request_id: string;
        request_no: string;
        status: string;
    } | null;
    canCreatePurchaseRequest: boolean;
    canCreateStockRequest: boolean;
    resourceRequest: boolean;
    canSeeLostItem: boolean;
};

const base = "/shared/helpdesk/ticket";
const labels: Record<string, string> = {
    created: "Request sent",
    status: "Status changed",
    assignment: "Assigned",
    comment: "Comment",
    note: "Internal note",
    room: "Hotel room",
    lost_item: "Lost & Found item linked",
    purchase: "Purchase request",
    stock_request: "Stock request",
    sla_breach: "Past its target time",
};

/** Live countdown: green while on time, amber in the last quarter, red when overdue. */
function Countdown({ due, start }: { due: number; start: number }) {
    const [now, setNow] = useState(() => Date.now() / 1000);
    useEffect(() => {
        const timer = setInterval(() => setNow(Date.now() / 1000), 30000);
        return () => clearInterval(timer);
    }, []);
    const span = (s: number) => {
        const d = Math.floor(s / 86400),
            h = Math.floor((s % 86400) / 3600),
            m = Math.floor((s % 3600) / 60);
        return d ? `${d}d ${h}h` : `${h}h ${m}m`;
    };
    const left = due - now;
    const used = (now - start) / Math.max(1, due - start);
    const tone =
        left <= 0
            ? "text-red-600"
            : used >= 0.75
              ? "text-amber-600"
              : "text-emerald-600";
    return (
        <strong className={tone}>
            {left <= 0 ? `Overdue by ${span(-left)}` : `${span(left)} left`}
        </strong>
    );
}

function post(ticketId: string, data: Record<string, string>) {
    router.post(
        `${base}?id=${encodeURIComponent(ticketId)}`,
        { id: ticketId, ...data },
        { preserveScroll: true },
    );
}

export default function TicketPage(props: Props) {
    const { ticket, timeline, isHandler, isRequester } = props;
    const open = !["Closed", "Cancelled"].includes(ticket.status);
    const assign = useForm({
        id: ticket.ticket_id,
        action: "assign",
        employee_id: String(ticket.assigned_employee_id ?? ""),
    });
    const status = useForm({
        id: ticket.ticket_id,
        action: "status",
        status: props.allowedStatuses[0] ?? "",
        status_note: "",
    });
    const comment = useForm({
        id: ticket.ticket_id,
        action: "comment",
        comment: "",
        internal: "",
    });
    const submit =
        (
            form: { post: (url: string, options: object) => void },
            reset?: () => void,
        ) =>
        (event: FormEvent) => {
            event.preventDefault();
            form.post(`${base}?id=${encodeURIComponent(ticket.ticket_id)}`, {
                preserveScroll: true,
                onSuccess: reset,
            });
        };
    const created =
        new Date(String(ticket.created_at).replace(" ", "T")).getTime() / 1000;
    const start = created + Number(ticket.paused_minutes) * 60;
    const sla: [string, string, string][] = [
        [
            "First response",
            ticket.response_due_at,
            ticket.first_response_at
                ? `Answered ${dateTime(ticket.first_response_at)}`
                : "",
        ],
        [
            "Resolution",
            ticket.resolve_due_at,
            ["Resolved", "Closed"].includes(ticket.status)
                ? `Resolved ${dateTime(ticket.resolved_at)}`
                : ticket.status === "Cancelled"
                  ? "Cancelled"
                  : "",
        ],
    ];
    return (
        <>
            <Head title={`Helpdesk | ${ticket.ticket_no}`} />
            <main className="space-y-4 p-4 md:p-6">
                <p>
                    <Link
                        className={linkClass}
                        href={
                            isHandler
                                ? "/shared/helpdesk/queue"
                                : "/shared/helpdesk/my-tickets"
                        }
                    >
                        ← Back to the list
                    </Link>
                </p>
                <FlashMessage />
                <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_360px]">
                    <div className="space-y-4">
                        <Panel
                            title={
                                <span className="flex flex-wrap items-center gap-2">
                                    {ticket.title}{" "}
                                    <StatusBadge status={ticket.status} />{" "}
                                    <StatusBadge status={ticket.priority} />
                                    {ticket.is_breached ? (
                                        <StatusBadge status="Overdue" />
                                    ) : null}
                                </span>
                            }
                        >
                            <Details
                                items={[
                                    [
                                        "Ticket",
                                        `${ticket.ticket_no} · sent ${dateTime(ticket.created_at)}`,
                                    ],
                                    [
                                        "Requested by",
                                        String(
                                            ticket.requester_name || "Staff",
                                        ),
                                    ],
                                    [
                                        "Sent to",
                                        `${ticket.department_name} · ${ticket.category_name}`,
                                    ],
                                    [
                                        "Assigned to",
                                        String(
                                            ticket.assignee_name ||
                                                "Nobody yet",
                                        ),
                                    ],
                                    ...(ticket.location
                                        ? ([
                                              [
                                                  "Location",
                                                  String(ticket.location),
                                              ],
                                          ] as [ReactNode, ReactNode][])
                                        : []),
                                    ...(ticket.room_no
                                        ? ([
                                              [
                                                  "Hotel room",
                                                  `${ticket.room_no}${ticket.room_previous_status ? " · Out of Order while this request is open" : ""}`,
                                              ],
                                          ] as [ReactNode, ReactNode][])
                                        : []),
                                    ...(ticket.lost_item_id &&
                                    ticket.lost_item_tag &&
                                    props.canSeeLostItem
                                        ? ([
                                              [
                                                  "Lost & Found",
                                                  <a
                                                      key="lf"
                                                      className={linkClass}
                                                      href={`/core1/hotel/lost-found?item=${encodeURIComponent(String(ticket.lost_item_id))}`}
                                                  >
                                                      {String(
                                                          ticket.lost_item_tag,
                                                      )}
                                                  </a>,
                                              ],
                                          ] as [ReactNode, ReactNode][])
                                        : []),
                                    ...(ticket.estimated_cost !== null
                                        ? ([
                                              [
                                                  "Estimated cost",
                                                  money(
                                                      ticket.estimated_cost as number,
                                                  ),
                                              ],
                                          ] as [ReactNode, ReactNode][])
                                        : []),
                                    [
                                        "Description",
                                        <span
                                            key="d"
                                            className="whitespace-pre-line"
                                        >
                                            {String(ticket.description)}
                                        </span>,
                                    ],
                                    ...(ticket.has_photo
                                        ? ([
                                              [
                                                  "Photo",
                                                  <a
                                                      key="p"
                                                      className={linkClass}
                                                      target="_blank"
                                                      rel="noopener"
                                                      href={`${base}?id=${encodeURIComponent(ticket.ticket_id)}&file=photo`}
                                                  >
                                                      View the photo
                                                  </a>,
                                              ],
                                          ] as [ReactNode, ReactNode][])
                                        : []),
                                    ...(props.purchaseRequest
                                        ? ([
                                              [
                                                  "Purchase request",
                                                  <span key="pr">
                                                      <a
                                                          className={linkClass}
                                                          href={`/log1/logistics/requests?id=${encodeURIComponent(props.purchaseRequest.pr_id)}`}
                                                      >
                                                          {
                                                              props
                                                                  .purchaseRequest
                                                                  .pr_no
                                                          }
                                                      </a>{" "}
                                                      <StatusBadge
                                                          status={
                                                              props
                                                                  .purchaseRequest
                                                                  .status
                                                          }
                                                      />
                                                  </span>,
                                              ],
                                          ] as [ReactNode, ReactNode][])
                                        : []),
                                    ...(props.stockRequest
                                        ? ([
                                              [
                                                  "Stock request",
                                                  <span key="sr">
                                                      <a
                                                          className={linkClass}
                                                          href={`/log1/logistics/inventory?tab=requests&id=${encodeURIComponent(props.stockRequest.request_id)}`}
                                                      >
                                                          {
                                                              props.stockRequest
                                                                  .request_no
                                                          }
                                                      </a>{" "}
                                                      <StatusBadge
                                                          status={
                                                              props.stockRequest
                                                                  .status
                                                          }
                                                      />
                                                  </span>,
                                              ],
                                          ] as [ReactNode, ReactNode][])
                                        : []),
                                ]}
                            />
                        </Panel>
                        <Panel title="Timeline">
                            <ol className="space-y-3 text-sm">
                                {timeline.map((e) => (
                                    <li key={e.history_id}>
                                        <strong>
                                            {labels[e.event_type] ??
                                                e.event_type.replace("_", " ")}
                                        </strong>{" "}
                                        {Number(e.is_internal) ? (
                                            <StatusBadge status="Internal" />
                                        ) : null}
                                        {(e.old_value || e.new_value) && (
                                            <>
                                                <br />
                                                <small className="text-muted-foreground">
                                                    {e.old_value
                                                        ? `${e.old_value} → `
                                                        : ""}
                                                    {e.new_value}
                                                </small>
                                            </>
                                        )}
                                        {e.note && (
                                            <p className="whitespace-pre-line">
                                                {e.note}
                                            </p>
                                        )}
                                        <time className="block text-xs text-muted-foreground">
                                            {e.actor_name} ·{" "}
                                            {dateTime(e.created_at)}
                                        </time>
                                    </li>
                                ))}
                            </ol>
                            {timeline.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    Nothing yet.
                                </p>
                            )}
                        </Panel>
                    </div>
                    <aside className="space-y-4">
                        <Panel title="Target times">
                            <Details
                                items={[
                                    ...sla.map(
                                        ([label, due, done]): [
                                            ReactNode,
                                            ReactNode,
                                        ] => [
                                            label,
                                            done !== "" ? (
                                                done
                                            ) : ticket.status === "On Hold" ? (
                                                <span>
                                                    <StatusBadge status="On Hold" />{" "}
                                                    <small className="text-muted-foreground">
                                                        Paused while the ticket
                                                        is on hold
                                                    </small>
                                                </span>
                                            ) : (
                                                <span>
                                                    <Countdown
                                                        due={
                                                            new Date(
                                                                due.replace(
                                                                    " ",
                                                                    "T",
                                                                ),
                                                            ).getTime() / 1000
                                                        }
                                                        start={start}
                                                    />
                                                    <br />
                                                    <small className="text-muted-foreground">
                                                        Due {dateTime(due)}
                                                    </small>
                                                </span>
                                            ),
                                        ],
                                    ),
                                    ...(Number(ticket.paused_minutes)
                                        ? ([
                                              [
                                                  "Paused",
                                                  `${Number(ticket.paused_minutes)} min`,
                                              ],
                                          ] as [ReactNode, ReactNode][])
                                        : []),
                                ]}
                            />
                        </Panel>
                        {isHandler && open && (
                            <Panel title="Work on it">
                                {["Open", "Assigned"].includes(ticket.status) &&
                                    props.canAssign && (
                                        <form
                                            onSubmit={submit(assign)}
                                            className="space-y-2"
                                        >
                                            <Field label="Assign to">
                                                <Select
                                                    required
                                                    blank="Choose a person"
                                                    options={props.staff.map(
                                                        (p) => ({
                                                            value: p.employee_id,
                                                            label: p.name,
                                                        }),
                                                    )}
                                                    value={
                                                        assign.data.employee_id
                                                    }
                                                    onChange={(e) =>
                                                        assign.setData(
                                                            "employee_id",
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </Field>
                                            <Button
                                                variant="secondary"
                                                disabled={assign.processing}
                                            >
                                                Assign
                                            </Button>
                                        </form>
                                    )}
                                {["Open", "Assigned"].includes(ticket.status) &&
                                    props.canPickUp && (
                                        <Button
                                            onClick={() =>
                                                post(ticket.ticket_id, {
                                                    action: "assign",
                                                    employee_id: "",
                                                })
                                            }
                                        >
                                            Pick up this ticket
                                        </Button>
                                    )}
                                {props.allowedStatuses.length > 0 ? (
                                    <form
                                        onSubmit={submit(status)}
                                        className="space-y-2"
                                    >
                                        <Field label="Move to">
                                            <Select
                                                required
                                                options={props.allowedStatuses}
                                                value={status.data.status}
                                                onChange={(e) =>
                                                    status.setData(
                                                        "status",
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <Field label="Note (optional)">
                                            <textarea
                                                className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                                rows={2}
                                                maxLength={2000}
                                                value={status.data.status_note}
                                                onChange={(e) =>
                                                    status.setData(
                                                        "status_note",
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <Button disabled={status.processing}>
                                            Update status
                                        </Button>
                                    </form>
                                ) : (
                                    !props.canAssign &&
                                    !props.canPickUp &&
                                    ticket.status !== "Resolved" && (
                                        <p className="text-sm text-muted-foreground">
                                            Assigned to{" "}
                                            {String(
                                                ticket.assignee_name ||
                                                    "someone else",
                                            )}
                                            . Only they or a department head can
                                            update it.
                                        </p>
                                    )
                                )}
                                {props.resourceRequest &&
                                    ((props.canCreatePurchaseRequest &&
                                        !props.purchaseRequest) ||
                                        (props.canCreateStockRequest &&
                                            !props.stockRequest)) && (
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap gap-3 text-sm">
                                                {props.canCreateStockRequest &&
                                                    !props.stockRequest && (
                                                        <a
                                                            className={
                                                                linkClass
                                                            }
                                                            href={`/log1/logistics/inventory?tab=requests&helpdesk_id=${encodeURIComponent(ticket.ticket_id)}`}
                                                        >
                                                            Request stock
                                                        </a>
                                                    )}
                                                {props.canCreatePurchaseRequest &&
                                                    !props.purchaseRequest && (
                                                        <a
                                                            className={
                                                                linkClass
                                                            }
                                                            href={`/log1/logistics/requests?new=1&helpdesk_id=${encodeURIComponent(ticket.ticket_id)}`}
                                                        >
                                                            Raise a purchase
                                                            request
                                                        </a>
                                                    )}
                                            </div>
                                            <small className="text-muted-foreground">
                                                A purchase request goes through
                                                the usual department head and
                                                Finance budget approval.
                                            </small>
                                        </div>
                                    )}
                            </Panel>
                        )}
                        {isRequester &&
                            ["Open", "Resolved"].includes(ticket.status) && (
                                <Panel
                                    title={
                                        ticket.status === "Resolved"
                                            ? "Is it fixed?"
                                            : "Your request"
                                    }
                                >
                                    <div className="flex flex-wrap gap-2">
                                        {ticket.status === "Resolved" ? (
                                            <>
                                                <Button
                                                    onClick={() =>
                                                        post(ticket.ticket_id, {
                                                            action: "confirm",
                                                        })
                                                    }
                                                >
                                                    Yes, close it
                                                </Button>
                                                <Button
                                                    variant="secondary"
                                                    onClick={() =>
                                                        post(ticket.ticket_id, {
                                                            action: "reopen",
                                                        })
                                                    }
                                                >
                                                    No, reopen it
                                                </Button>
                                            </>
                                        ) : (
                                            <Button
                                                variant="destructive"
                                                onClick={() =>
                                                    window.confirm(
                                                        "Cancel this request?",
                                                    ) &&
                                                    post(ticket.ticket_id, {
                                                        action: "cancel",
                                                    })
                                                }
                                            >
                                                Cancel request
                                            </Button>
                                        )}
                                    </div>
                                </Panel>
                            )}
                        {(isRequester || isHandler) && open && (
                            <Panel title="Add a comment">
                                <form
                                    onSubmit={submit(comment, () =>
                                        comment.reset("comment", "internal"),
                                    )}
                                    className="space-y-2"
                                >
                                    <Field label="Message">
                                        <textarea
                                            className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                            rows={3}
                                            maxLength={5000}
                                            required
                                            value={comment.data.comment}
                                            onChange={(e) =>
                                                comment.setData(
                                                    "comment",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    {isHandler && (
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={
                                                    comment.data.internal ===
                                                    "1"
                                                }
                                                onChange={(e) =>
                                                    comment.setData(
                                                        "internal",
                                                        e.target.checked
                                                            ? "1"
                                                            : "",
                                                    )
                                                }
                                            />
                                            Internal note: only your department
                                            sees it
                                        </label>
                                    )}
                                    <Button disabled={comment.processing}>
                                        Post
                                    </Button>
                                </form>
                            </Panel>
                        )}
                    </aside>
                </div>
            </main>
        </>
    );
}

TicketPage.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
