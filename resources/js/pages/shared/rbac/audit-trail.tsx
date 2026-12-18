import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router } from "@inertiajs/react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Details,
    Field,
    linkClass,
    Notice,
    Panel,
    query,
    Select,
    Stat,
    Stats,
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";
import { date, dateTime } from "@/lib/format";

type Filters = {
    q: string;
    actor: string;
    module: string;
    group: string;
    status: string;
    channel: string;
    from: string;
    to: string;
};
type Row = {
    audit_id: string;
    created_at: string;
    actor_user_id: string | null;
    target_user_id: string | null;
    who: string;
    actor_role: string | null;
    actor_type: string;
    action: string;
    group: string | null;
    group_label: string;
    module_label: string;
    description: string;
    status: string;
    method: string | null;
    page: string | null;
    ip_address: string | null;
    user_agent: string | null;
};
type Entry = Row & {
    details: Record<string, unknown>;
    names: { employee: Record<string, string>; user: Record<string, string> };
};
type Props = {
    ready: boolean;
    filters: Filters;
    channels: Record<string, string>;
    groups: Record<string, string>;
    entry: Entry | null;
    rows: Row[];
    stats: {
        total: number;
        logins: number;
        decisions: number;
        failed: number;
    } | null;
    users: Record<string, string>;
    modules: Record<string, string>;
    page: number;
    pages: number;
};

const base = "/shared/rbac/audit-trail";
const options = (map: Record<string, string>) =>
    Object.entries(map).map(([value, label]) => ({ value, label }));
const humanize = (value: string) => {
    const text = value
        .replace(/([a-z0-9])([A-Z])/g, "$1 $2")
        .replace(/[\s_.-]+/g, " ")
        .trim()
        .toLowerCase();
    return text ? text[0].toUpperCase() + text.slice(1) : "";
};
function GroupBadge({ row }: { row: Row }) {
    return <StatusBadge status={row.group_label} />;
}

function Result({ status }: { status: string }) {
    return <StatusBadge status={status === "failed" ? "Failed" : "Success"} />;
}

function Value({ value, names }: { value: unknown; names: Entry["names"] }) {
    if (value === null || value === undefined || value === "") {
        return <span className="text-muted-foreground">{translate("empty")}</span>;
    }
    if (typeof value === "boolean") {
        return <>{value ? translate("Yes") : translate("No")}</>;
    }
    if (typeof value === "object") {
        return (
            <pre className="text-xs whitespace-pre-wrap">
                {JSON.stringify(value, null, 4)}
            </pre>
        );
    }
    const text = String(value as string | number | boolean);
    return (
        <>
            {text}
            {names.employee[text] && (
                <span className="text-muted-foreground">
                    {" "}
                    ({names.employee[text]})
                </span>
            )}
        </>
    );
}

function EntryView({ entry, props }: { entry: Entry; props: Props }) {
    const d = entry.details;
    const changes = (d.changes ?? {}) as Record<
        string,
        { from?: unknown; to?: unknown }
    >;
    const skip = [
        "fields",
        "query",
        "files",
        "changes",
        "request_id",
        "error",
        "verb",
        "http_status",
    ];
    const rest = Object.fromEntries(
        Object.entries(d).filter(([k]) => !skip.includes(k)),
    );
    const sections: [string, string, unknown][] = [
        ["_rest", "Details", Object.keys(rest).length ? rest : null],
        ["fields", "Submitted data", d.fields],
        ["query", "Link parameters", d.query],
        ["files", "Uploaded files", d.files],
    ];
    const day = entry.created_at.slice(0, 10);
    return (
        <>
            <p>
                <Link
                    className={linkClass}
                    href={base + query({ ...props.filters })}
                >
                    {translate("← Back to the audit trail")}</Link>
            </p>
            <Panel title={entry.description}>
                <Details
                    items={[
                        ["When", dateTime(entry.created_at)],
                        [
                            "Done by",
                            <>
                                <strong>{entry.who}</strong>
                                {entry.actor_role && ` · ${entry.actor_role}`}
                                {entry.actor_user_id &&
                                    entry.names.user[entry.actor_user_id] && (
                                        <>
                                            <br />
                                            <small className="text-muted-foreground">
                                                {translate("Account:")}{" "}
                                                {
                                                    entry.names.user[
                                                        entry.actor_user_id
                                                    ]
                                                }
                                            </small>
                                        </>
                                    )}
                            </>,
                        ],
                        [
                            "Channel",
                            props.channels[entry.actor_type] ??
                                entry.actor_type,
                        ],
                        [
                            "Action",
                            <>
                                <GroupBadge row={entry} />{" "}
                                <code>{entry.action}</code>
                            </>,
                        ],
                        ["Module", entry.module_label],
                        [
                            "Result",
                            <>
                                <Result status={entry.status} />{" "}
                                {typeof d.error === "string" ? d.error : ""}
                            </>,
                        ],
                        ...(entry.target_user_id
                            ? ([
                                  [
                                      "Affected account",
                                      entry.names.user[entry.target_user_id] ??
                                          entry.target_user_id,
                                  ],
                              ] as [ReactNode, ReactNode][])
                            : []),
                        [
                            "Page",
                            `${entry.method ?? ""} ${entry.page ?? ""}`.trim() ||
                                "—",
                        ],
                        ["IP address", entry.ip_address || "—"],
                        [
                            "Device",
                            <small key="ua">{entry.user_agent || "—"}</small>,
                        ],
                        ...(d.request_id
                            ? ([
                                  [
                                      "Request",
                                      <Link
                                          key="req"
                                          className={linkClass}
                                          href={
                                              base +
                                              query({
                                                  from: day,
                                                  to: day,
                                                  actor:
                                                      entry.actor_user_id ?? "",
                                              })
                                          }
                                      >
                                          {translate("Everything this user did that day")}</Link>,
                                  ],
                              ] as [ReactNode, ReactNode][])
                            : []),
                    ]}
                />
            </Panel>
            {Object.keys(changes).length > 0 && (
                <Panel title={translate("What changed")}>
                    <DataTable
                        label={translate("What changed")}
                        rows={Object.entries(changes)}
                        rowKey={([field]) => field}
                        empty=""
                        columns={[
                            {
                                label: translate("Field"),
                                cell: ([field]) => (
                                    <strong>{humanize(field)}</strong>
                                ),
                            },
                            {
                                label: translate("Before"),
                                cell: ([, c]) => (
                                    <Value
                                        value={c?.from}
                                        names={entry.names}
                                    />
                                ),
                            },
                            {
                                label: translate("After"),
                                cell: ([, c]) => (
                                    <Value value={c?.to} names={entry.names} />
                                ),
                            },
                        ]}
                    />
                </Panel>
            )}
            {sections.map(([key, title, value]) =>
                value &&
                typeof value === "object" &&
                Object.keys(value).length > 0 ? (
                    <Panel
                        key={key}
                        title={
                            key === "fields"
                                ? translate(":value1 · passwords, codes and tokens are never stored; ID numbers show only the last 4 characters", { value1: title })
                                : title
                        }
                    >
                        <Details
                            items={Object.entries(
                                value as Record<string, unknown>,
                            ).map(([field, v]) => [
                                /^\d+$/.test(field)
                                    ? `#${Number(field) + 1}`
                                    : humanize(field),
                                <Value
                                    key={field}
                                    value={v}
                                    names={entry.names}
                                />,
                            ])}
                        />
                    </Panel>
                ) : null,
            )}
        </>
    );
}

export default function AuditTrail(props: Props) {
    const [f, setF] = useState(props.filters);
    const set = (key: keyof Filters) => (e: { target: { value: string } }) =>
        setF({ ...f, [key]: e.target.value });
    function filter(event: FormEvent) {
        event.preventDefault();
        router.get(base + query({ ...f }));
    }
    const current = { ...props.filters };
    return (
        <>
            <Head title={translate("Audit trail")} />
            <div className="space-y-4">
                <PageTitle title={translate("Audit trail")} fallback />
                {!props.ready ? (
                    <Notice>
                        {translate("The audit trail database update is not imported yet. Import")}{" "}
                        <strong>
                            {translate("database/migrations/20261124_audit_trail.sql")}</strong>{" "}
                        {translate("into MySQL. Actions are already being recorded in the meantime.")}</Notice>
                ) : props.entry ? (
                    <EntryView entry={props.entry} props={props} />
                ) : (
                    <>
                        {props.stats && (
                            <Stats>
                                <Stat
                                    label={translate("Actions")}
                                    value={props.stats.total.toLocaleString()}
                                    detail={`${date(props.filters.from)} – ${date(props.filters.to)}`}
                                />
                                <Stat
                                    label={translate("Sign-ins")}
                                    value={props.stats.logins.toLocaleString()}
                                    detail={translate("Successful")}
                                />
                                <Stat
                                    label={translate("Approvals and rejections")}
                                    value={props.stats.decisions.toLocaleString()}
                                    detail={translate("Leave, claims, timesheets, requests…")}
                                />
                                <Stat
                                    label={translate("Failed or denied")}
                                    value={props.stats.failed.toLocaleString()}
                                    detail={translate("Wrong passwords, errors, no permission")}
                                />
                            </Stats>
                        )}
                        <Panel>
                            <form
                                onSubmit={filter}
                                className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                            >
                                <Field label={translate("Search")}>
                                    <Input
                                        value={f.q}
                                        placeholder={translate("Name, action, page or IP")}
                                        onChange={set("q")}
                                    />
                                </Field>
                                <Field label={translate("User")}>
                                    <Select
                                        blank={translate("Everyone")}
                                        options={options(props.users)}
                                        value={f.actor}
                                        onChange={set("actor")}
                                    />
                                </Field>
                                <Field label={translate("Module")}>
                                    <Select
                                        blank={translate("All modules")}
                                        options={options(props.modules)}
                                        value={f.module}
                                        onChange={set("module")}
                                    />
                                </Field>
                                <Field label={translate("Action type")}>
                                    <Select
                                        blank={translate("All types")}
                                        options={options({
                                            ...props.groups,
                                            other: "Other",
                                        })}
                                        value={f.group}
                                        onChange={set("group")}
                                    />
                                </Field>
                                <Field label={translate("Result")}>
                                    <Select
                                        blank={translate("Any result")}
                                        options={options({
                                            success: "Success",
                                            failed: "Failed or denied",
                                        })}
                                        value={f.status}
                                        onChange={set("status")}
                                    />
                                </Field>
                                <Field label={translate("Channel")}>
                                    <Select
                                        blank={translate("Any channel")}
                                        options={options(props.channels)}
                                        value={f.channel}
                                        onChange={set("channel")}
                                    />
                                </Field>
                                <Field label={translate("From")}>
                                    <Input
                                        type="date"
                                        value={f.from}
                                        onChange={set("from")}
                                    />
                                </Field>
                                <Field label={translate("To")}>
                                    <Input
                                        type="date"
                                        value={f.to}
                                        onChange={set("to")}
                                    />
                                </Field>
                                <div className="flex gap-2">
                                    <Button>{translate("Filter")}</Button>
                                    <Button asChild variant="outline">
                                        <Link href={base}>{translate("Reset")}</Link>
                                    </Button>
                                </div>
                            </form>
                        </Panel>
                        <Panel
                            title={translate("Audit trail · :value1 entries · newest first · entries cannot be edited or deleted", { value1: (props.stats?.total ?? 0).toLocaleString() })}
                            actions={
                                <span className="flex gap-3 text-sm">
                                    {(["pdf", "xlsx", "csv"] as const).map(
                                        (format) => (
                                            <a
                                                key={format}
                                                data-identity="export the audit trail"
                                                data-report="audit_trail"
                                                className={linkClass}
                                                href={
                                                    base +
                                                    query({
                                                        ...current,
                                                        export: format,
                                                    })
                                                }
                                                target="_blank"
                                                rel="noopener"
                                            >
                                                {format === "xlsx"
                                                    ? "Excel"
                                                    : format.toUpperCase()}
                                            </a>
                                        ),
                                    )}
                                </span>
                            }
                        >
                            <DataTable server={{ page: props.page, pages: props.pages, total: props.stats?.total ?? 0, href: (page) =>
                                        base + query({ ...current, page }) }}
                                label={translate("Audit trail")}
                                rows={props.rows}
                                rowKey={(r) => r.audit_id}
                                empty={translate("No actions match these filters.")}
                                columns={[
                                    {
                                        label: translate("When"),
                                        cell: (r) => (
                                            <span className="whitespace-nowrap">
                                                {dateTime(r.created_at)}
                                            </span>
                                        ),
                                    },
                                    {
                                        label: translate("User"),
                                        cell: (r) => (
                                            <>
                                                {r.actor_user_id ? (
                                                    <Link
                                                        className={linkClass}
                                                        title={translate("Show everything this user did")}
                                                        href={
                                                            base +
                                                            query({
                                                                actor: r.actor_user_id,
                                                                from: props
                                                                    .filters
                                                                    .from,
                                                                to: props
                                                                    .filters.to,
                                                            })
                                                        }
                                                    >
                                                        {r.who}
                                                    </Link>
                                                ) : (
                                                    <strong>{r.who}</strong>
                                                )}
                                                <br />
                                                <small className="text-muted-foreground">
                                                    {[
                                                        r.actor_role,
                                                        r.actor_type !== "user"
                                                            ? (props.channels[
                                                                  r.actor_type
                                                              ] ?? r.actor_type)
                                                            : "",
                                                    ]
                                                        .filter(Boolean)
                                                        .join(" · ")}
                                                </small>
                                            </>
                                        ),
                                    },
                                    {
                                        label: translate("Action"),
                                        cell: (r) => <GroupBadge row={r} />,
                                    },
                                    {
                                        label: translate("Module"),
                                        cell: (r) => r.module_label,
                                    },
                                    {
                                        label: translate("What happened"),
                                        cell: (r) => (
                                            <Link
                                                className={linkClass}
                                                href={
                                                    base +
                                                    query({
                                                        ...current,
                                                        id: r.audit_id,
                                                    })
                                                }
                                            >
                                                {r.description}
                                            </Link>
                                        ),
                                    },
                                    {
                                        label: translate("Result"),
                                        cell: (r) => (
                                            <Result status={r.status} />
                                        ),
                                    },
                                    {
                                        label: translate("IP"),
                                        cell: (r) => (
                                            <small>{r.ip_address || "—"}</small>
                                        ),
                                    },
                                ]}
                            />
                        </Panel>
                    </>
                )}
            </div>
        </>
    );
}

AuditTrail.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
