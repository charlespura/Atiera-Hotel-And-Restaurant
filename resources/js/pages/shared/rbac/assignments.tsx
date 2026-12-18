import { t as translate } from '@/lib/i18n';
import InputError from '@/components/input-error';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from "@inertiajs/react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
    FlashMessage,
    linkClass,
    Panel,
    Select,
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";

type User = {
    user_id: string;
    username: string;
    email: string | null;
    is_active: boolean;
    name: string | null;
    department_name: string | null;
    role_ids: string[];
};
type Props = {
    users: User[];
    roles: { role_id: string; name: string }[];
    protected: string[];
    canManage: boolean;
    canSeeAudit: boolean;
    filters: { q: string; role: string };
    me: string;
};

const base = "/shared/rbac/assignments";

function AddRole({
    user,
    choices,
    url,
}: {
    user: User;
    choices: Props["roles"];
    url: string;
}) {
    const form = useForm({ action: "add", user_id: user.user_id, role_id: "" });
    return (
        <form
            className="flex gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(url, { preserveScroll: true });
            }}
        >
            <Select
                required
                aria-label={translate("Role to add to :value1", { value1: user.username })}
                blank={translate("Role…")}
                options={choices.map((r) => ({
                    value: r.role_id,
                    label: r.name,
                }))}
                value={form.data.role_id}
                onChange={(e) => form.setData("role_id", e.target.value)}
            />
            <InputError message={form.errors.role_id ?? form.errors.user_id} />
            <Button size="sm" variant="outline" disabled={form.processing}>
                {translate("Add")}</Button>
        </form>
    );
}

export default function Assignments(props: Props) {
    const [q, setQ] = useState(props.filters.q);
    const [role, setRole] = useState(props.filters.role);
    const names = Object.fromEntries(
        props.roles.map((r) => [r.role_id, r.name]),
    );
    const canTouch = (name: string) =>
        !props.protected.includes(name) || props.canManage;
    const query = new URLSearchParams(
        Object.entries(props.filters).filter(([, v]) => v !== ""),
    ).toString();
    const url = query ? `${base}?${query}` : base;
    function filter(event: FormEvent) {
        event.preventDefault();
        router.get(
            base,
            Object.fromEntries(
                Object.entries({ q, role }).filter(([, v]) => v !== ""),
            ),
        );
    }
    return (
        <>
            <Head title={translate("User roles")} />
            <div className="space-y-4">
                <PageTitle title={translate("User roles")} fallback />
                <FlashMessage />
                <Panel>
                    <form
                        onSubmit={filter}
                        className="flex flex-wrap items-end gap-3"
                    >
                        <Field label={translate("Search")} className="max-w-xs">
                            <Input
                                value={q}
                                placeholder={translate("Username, email or name")}
                                onChange={(e) => setQ(e.target.value)}
                            />
                        </Field>
                        <Field label={translate("Role")} className="max-w-xs">
                            <Select
                                blank={translate("Any role")}
                                options={props.roles.map((r) => ({
                                    value: r.role_id,
                                    label: r.name,
                                }))}
                                value={role}
                                onChange={(e) => setRole(e.target.value)}
                            />
                        </Field>
                        <Button>{translate("Filter")}</Button>
                    </form>
                </Panel>
                <Panel title={translate("User roles · give each person every role they need; Employee covers self-service")}>
                    <DataTable
                        label={translate("User roles")}
                        rows={props.users}
                        rowKey={(u) => u.user_id}
                        empty={translate("No users match.")}
                        columns={[
                            {
                                label: translate("User"),
                                cell: (u) => (
                                    <>
                                        <strong>{u.username}</strong>{" "}
                                        {!u.is_active && (
                                            <StatusBadge status="Terminated" />
                                        )}
                                        <br />
                                        <small className="text-muted-foreground">
                                            {u.email}
                                        </small>
                                        {props.canSeeAudit && (
                                            <>
                                                <br />
                                                <a
                                                    className={linkClass}
                                                    href={`/shared/rbac/audit-trail?actor=${encodeURIComponent(u.user_id)}`}
                                                >
                                                    <small>{translate("Activity")}</small>
                                                </a>
                                            </>
                                        )}
                                    </>
                                ),
                            },
                            {
                                label: translate("Employee"),
                                cell: (u) => (
                                    <>
                                        {u.name?.trim() || "—"}
                                        <br />
                                        <small className="text-muted-foreground">
                                            {u.department_name}
                                        </small>
                                    </>
                                ),
                            },
                            {
                                label: translate("Roles"),
                                cell: (u) =>
                                    u.role_ids.length === 0 ? (
                                        <span className="text-muted-foreground">
                                            {translate("No role (cannot use HR modules)")}</span>
                                    ) : (
                                        <span className="flex flex-wrap gap-1">
                                            {u.role_ids.map((id) => {
                                                const name = names[id] ?? "?";
                                                return (
                                                    <span
                                                        key={id}
                                                        className="inline-flex items-center gap-1 rounded bg-muted px-2 py-0.5 text-xs font-medium"
                                                    >
                                                        {name}
                                                        {canTouch(name) &&
                                                            u.user_id !==
                                                                props.me && (
                                                                <button
                                                                    type="button"
                                                                    aria-label={translate("Remove :value1", { value1: name })}
                                                                    title={translate("Remove :value1", { value1: name })}
                                                                    onClick={() =>
                                                                        window.confirm(
                                                                            translate("Remove :value1 from :value2?", { value1: name, value2: u.username }),
                                                                        ) &&
                                                                        router.post(
                                                                            url,
                                                                            {
                                                                                action: "remove",
                                                                                user_id:
                                                                                    u.user_id,
                                                                                role_id:
                                                                                    id,
                                                                            },
                                                                            {
                                                                                preserveScroll: true,
                                                                            },
                                                                        )
                                                                    }
                                                                >
                                                                    ×
                                                                </button>
                                                            )}
                                                    </span>
                                                );
                                            })}
                                        </span>
                                    ),
                            },
                            {
                                label: translate("Add role"),
                                cell: (u) =>
                                    u.user_id === props.me ? (
                                        <span className="text-sm text-muted-foreground">
                                            {translate("Your own account")}</span>
                                    ) : (
                                        <AddRole
                                            user={u}
                                            url={url}
                                            choices={props.roles.filter(
                                                (r) =>
                                                    !u.role_ids.includes(
                                                        r.role_id,
                                                    ) && canTouch(r.name),
                                            )}
                                        />
                                    ),
                            },
                        ]}
                    />
                </Panel>
            </div>
        </>
    );
}

Assignments.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
