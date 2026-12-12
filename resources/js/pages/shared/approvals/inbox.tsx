import { Head, router, useForm } from "@inertiajs/react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
    FlashMessage,
    linkClass,
    Notice,
    Panel,
    Select,
    Stat,
    Stats,
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";
import { date, money } from "@/lib/format";
import type { Amount } from "@/lib/format";

type Item = { who: string | null; what: string; amount: Amount; age: number };
type Group = {
    label: string;
    department: string;
    count: number;
    link: string | null;
    items: Item[];
};
type Backup = {
    backup_user_id: string;
    backup_name: string;
    starts_on: string | null;
    ends_on: string | null;
};
type Delegation = {
    approver_user_id: string;
    approver_name: string;
    approver_department: string | null;
    backup_name: string;
    starts_on: string | null;
    ends_on: string | null;
    active: boolean;
};
type Person = {
    user_id: string;
    name: string;
    department_name?: string | null;
};
type Props = {
    groups: Group[];
    total: number;
    oldest: number;
    escalate: number;
    covering: [string, string][];
    isApprover: boolean;
    mine: Backup | null;
    coversMe: string[];
    choices: Person[];
    canManage: boolean;
    delegations: Delegation[];
    approvers: Person[];
    staff: Person[];
};

const base = "/shared/approvals/inbox";
const days = (n: number) =>
    n === 0 ? "Today" : `${n} day${n === 1 ? "" : "s"}`;

function BackupForm({
    choices,
    mine,
    approverField,
    people,
}: {
    choices: Person[];
    mine?: Backup | null;
    approverField?: Person[];
    people?: Person[];
}) {
    const form = useForm({
        action: "set_backup",
        approver_user_id: "",
        backup_user_id: mine?.backup_user_id ?? "",
        starts_on: mine?.starts_on ?? "",
        ends_on: mine?.ends_on ?? "",
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform(({ approver_user_id, ...data }) =>
            approver_user_id ? { ...data, approver_user_id } : data,
        );
        form.post(base, { preserveScroll: true });
    }
    const list = people ?? choices;
    return (
        <form onSubmit={submit} className="space-y-3">
            {approverField && (
                <Field label="Approver">
                    <Select
                        required
                        blank="Approver…"
                        options={approverField.map((p) => ({
                            value: p.user_id,
                            label: p.name,
                        }))}
                        value={form.data.approver_user_id}
                        onChange={(e) =>
                            form.setData("approver_user_id", e.target.value)
                        }
                    />
                </Field>
            )}
            <Field label="Backup">
                <Select
                    required
                    blank="Choose…"
                    options={list.map((c) => ({
                        value: c.user_id,
                        label: c.department_name
                            ? `${c.name} · ${c.department_name}`
                            : c.name,
                    }))}
                    value={form.data.backup_user_id}
                    onChange={(e) =>
                        form.setData("backup_user_id", e.target.value)
                    }
                />
            </Field>
            <div className="grid grid-cols-2 gap-2">
                <Field label="Also from (optional)">
                    <Input
                        type="date"
                        value={form.data.starts_on}
                        onChange={(e) =>
                            form.setData("starts_on", e.target.value)
                        }
                    />
                </Field>
                <Field label="To">
                    <Input
                        type="date"
                        value={form.data.ends_on}
                        onChange={(e) =>
                            form.setData("ends_on", e.target.value)
                        }
                    />
                </Field>
            </div>
            <small className="block text-muted-foreground">
                For a trip or training that is not leave. Leave both empty to
                cover only approved leave.
            </small>
            <Button disabled={form.processing}>
                {approverField
                    ? "Set backup"
                    : mine
                      ? "Change backup"
                      : "Save backup"}
            </Button>
        </form>
    );
}

function remove(approverUserId?: string) {
    if (window.confirm("Remove this backup approver?")) {
        router.post(
            base,
            {
                action: "remove_backup",
                ...(approverUserId ? { approver_user_id: approverUserId } : {}),
            },
            { preserveScroll: true },
        );
    }
}

export default function Inbox(props: Props) {
    const byDepartment = props.groups.reduce<Record<string, Group[]>>(
        (all, g) => ({
            ...all,
            [g.department]: [...(all[g.department] ?? []), g],
        }),
        {},
    );
    return (
        <>
            <Head title="My approvals" />
            <main className="space-y-4 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">My approvals</h1>
                <FlashMessage />
                {props.covering.map(([name, until]) => (
                    <Notice key={name} tone="info">
                        You are covering for <strong>{name}</strong> until{" "}
                        {date(until)}: their approvals are included below and
                        you can decide them on their pages.
                    </Notice>
                ))}
                <Stats>
                    <Stat
                        label="Waiting for me"
                        value={props.total}
                        detail={`${props.groups.length} kind(s) of request`}
                    />
                    <Stat
                        label="Oldest"
                        value={
                            props.total
                                ? days(props.oldest).replace("Today", "0 days")
                                : "—"
                        }
                        detail={`After ${props.escalate} days it goes to the company-wide approvers`}
                    />
                    <Stat
                        label="My backup"
                        value={
                            props.mine
                                ? props.mine.backup_name
                                : props.isApprover
                                  ? "None"
                                  : "—"
                        }
                        detail={
                            props.mine
                                ? props.mine.starts_on
                                    ? `${date(props.mine.starts_on)} – ${date(props.mine.ends_on)}`
                                    : "While I am on approved leave"
                                : props.isApprover
                                  ? "Name one below"
                                  : "You do not approve anything"
                        }
                    />
                </Stats>
                <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
                    <div className="space-y-4">
                        {Object.keys(byDepartment)
                            .sort()
                            .map((department) => (
                                <Panel
                                    key={department}
                                    title={`${department} · ${byDepartment[department].reduce((n, g) => n + g.count, 0)} waiting`}
                                >
                                    {byDepartment[department].map((group) => (
                                        <div
                                            key={group.label}
                                            className="space-y-2"
                                        >
                                            <h3 className="text-sm font-semibold">
                                                {group.label} · {group.count}{" "}
                                                {group.link && (
                                                    <a
                                                        className={`${linkClass} font-normal`}
                                                        href={group.link}
                                                    >
                                                        Open the page to decide
                                                        →
                                                    </a>
                                                )}
                                            </h3>
                                            <DataTable
                                                label={group.label}
                                                rows={group.items}
                                                rowKey={(i) =>
                                                    `${i.who}-${i.what}-${i.age}`
                                                }
                                                empty=""
                                                columns={[
                                                    {
                                                        label: "Who",
                                                        cell: (i) =>
                                                            i.who ?? "—",
                                                    },
                                                    {
                                                        label: "Request",
                                                        cell: (i) => i.what,
                                                    },
                                                    {
                                                        label: "Amount",
                                                        numeric: true,
                                                        cell: (i) =>
                                                            i.amount !== null
                                                                ? money(
                                                                      i.amount,
                                                                  )
                                                                : "",
                                                    },
                                                    {
                                                        label: "Waiting",
                                                        cell: (i) => (
                                                            <>
                                                                {i.age >=
                                                                    props.escalate && (
                                                                    <StatusBadge status="Overdue" />
                                                                )}{" "}
                                                                {days(i.age)}
                                                            </>
                                                        ),
                                                    },
                                                ]}
                                            />
                                            {group.count >
                                                group.items.length && (
                                                <p className="text-sm text-muted-foreground">
                                                    and{" "}
                                                    {group.count -
                                                        group.items.length}{" "}
                                                    more on the page
                                                </p>
                                            )}
                                        </div>
                                    ))}
                                </Panel>
                            ))}
                        {props.groups.length === 0 && (
                            <Panel>
                                <p className="text-sm text-muted-foreground">
                                    Nothing is waiting for your decision.
                                </p>
                            </Panel>
                        )}
                        {props.canManage && (
                            <Panel title="Backup approvers">
                                <p className="text-sm text-muted-foreground">
                                    Everyone's backups. A backup covers while
                                    the approver is on approved leave, or
                                    between the dates given.
                                </p>
                                <DataTable
                                    label="Backup approvers"
                                    rows={props.delegations}
                                    rowKey={(d) => d.approver_user_id}
                                    empty="No backup approvers yet."
                                    columns={[
                                        {
                                            label: "Approver",
                                            cell: (d) =>
                                                `${d.approver_name}${d.approver_department ? ` · ${d.approver_department}` : ""}`,
                                        },
                                        {
                                            label: "Backup",
                                            cell: (d) => d.backup_name,
                                        },
                                        {
                                            label: "When",
                                            cell: (d) =>
                                                d.starts_on
                                                    ? `${date(d.starts_on)} – ${date(d.ends_on)}`
                                                    : "While on approved leave",
                                        },
                                        {
                                            label: "Today",
                                            cell: (d) =>
                                                d.active ? (
                                                    <StatusBadge status="Active" />
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        Not covering
                                                    </span>
                                                ),
                                        },
                                        {
                                            label: "",
                                            cell: (d) => (
                                                <Button
                                                    size="sm"
                                                    variant="destructive"
                                                    onClick={() =>
                                                        remove(
                                                            d.approver_user_id,
                                                        )
                                                    }
                                                >
                                                    Remove
                                                </Button>
                                            ),
                                        },
                                    ]}
                                />
                                <BackupForm
                                    choices={[]}
                                    approverField={props.approvers}
                                    people={props.staff}
                                />
                            </Panel>
                        )}
                    </div>
                    <Panel title="My backup approver">
                        {!props.isApprover ? (
                            <p className="text-sm text-muted-foreground">
                                You do not approve requests, so you do not need
                                a backup.
                                {props.coversMe.length > 0 &&
                                    ` You are the backup for ${props.coversMe.join(", ")}.`}
                            </p>
                        ) : (
                            <>
                                <p className="text-sm text-muted-foreground">
                                    While you are on approved leave, your backup
                                    can approve what is waiting for you. Choose
                                    someone in your department, or someone who
                                    already approves the same requests
                                    company-wide.
                                </p>
                                <BackupForm
                                    choices={props.choices}
                                    mine={props.mine}
                                />
                                {props.mine && (
                                    <Button
                                        variant="destructive"
                                        size="sm"
                                        onClick={() => remove()}
                                    >
                                        Remove my backup
                                    </Button>
                                )}
                                {props.coversMe.length > 0 && (
                                    <p className="text-sm text-muted-foreground">
                                        You are the backup for{" "}
                                        {props.coversMe.join(", ")}.
                                    </p>
                                )}
                            </>
                        )}
                    </Panel>
                </div>
            </main>
        </>
    );
}

Inbox.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
