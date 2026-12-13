import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from "@inertiajs/react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
    FlashMessage,
    linkClass,
    Panel,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";

type Role = {
    role_id: string;
    name: string;
    description: string | null;
    users: number;
    perms: number;
    builtIn: boolean;
};
type Props = { roles: Role[]; canManage: boolean };

const base = "/shared/rbac/roles";
const post = (data: Record<string, string>) =>
    router.post(base, data, { preserveScroll: true });

function TextSave({
    initial,
    label,
    onSave,
    maxLength,
}: {
    initial: string;
    label: string;
    onSave: (value: string) => void;
    maxLength: number;
}) {
    const [value, setValue] = useState(initial);
    return (
        <form
            className="flex gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                onSave(value);
            }}
        >
            <Input
                aria-label={label}
                maxLength={maxLength}
                value={value}
                onChange={(e) => setValue(e.target.value)}
            />
            <Button size="sm" variant="outline" disabled={value === initial}>
                Save
            </Button>
        </form>
    );
}

export default function Roles({ roles, canManage }: Props) {
    const form = useForm({ action: "create", name: "", description: "" });
    function create(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    return (
        <>
            <Head title="Roles" />
            <div className="space-y-4">
                <PageTitle title="Roles" fallback />
                <FlashMessage />
                <div
                    className={
                        canManage
                            ? "grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_340px]"
                            : ""
                    }
                >
                    <Panel title="Roles · a user can have several roles; they get the widest scope of each permission">
                        <DataTable
                            label="Roles"
                            rows={roles}
                            rowKey={(r) => r.role_id}
                            empty="No roles yet."
                            columns={[
                                {
                                    label: "Role",
                                    cell: (r) =>
                                        canManage && !r.builtIn ? (
                                            <TextSave
                                                label={`Name of ${r.name}`}
                                                initial={r.name}
                                                maxLength={64}
                                                onSave={(name) =>
                                                    post({
                                                        action: "rename",
                                                        role_id: r.role_id,
                                                        name,
                                                    })
                                                }
                                            />
                                        ) : (
                                            <>
                                                <strong>{r.name}</strong>
                                                {r.builtIn && (
                                                    <small className="ml-1 text-muted-foreground">
                                                        built-in
                                                    </small>
                                                )}
                                            </>
                                        ),
                                },
                                {
                                    label: "Description",
                                    cell: (r) =>
                                        canManage ? (
                                            <TextSave
                                                label={`Description of ${r.name}`}
                                                initial={r.description ?? ""}
                                                maxLength={255}
                                                onSave={(description) =>
                                                    post({
                                                        action: "describe",
                                                        role_id: r.role_id,
                                                        description,
                                                    })
                                                }
                                            />
                                        ) : (
                                            r.description
                                        ),
                                },
                                {
                                    label: "Users",
                                    cell: (r) => (
                                        <Link
                                            className={linkClass}
                                            href={`/shared/rbac/assignments?role=${encodeURIComponent(r.role_id)}`}
                                        >
                                            {r.users}
                                        </Link>
                                    ),
                                },
                                {
                                    label: "Permissions",
                                    cell: (r) => (
                                        <Link
                                            className={linkClass}
                                            href={
                                                canManage &&
                                                r.name !== "Super Admin"
                                                    ? `/shared/rbac/matrix?role=${encodeURIComponent(r.role_id)}`
                                                    : "/shared/rbac/matrix"
                                            }
                                        >
                                            {r.perms}
                                        </Link>
                                    ),
                                },
                                {
                                    label: "",
                                    cell: (r) =>
                                        canManage && !r.builtIn ? (
                                            <Button
                                                size="sm"
                                                variant="destructive"
                                                onClick={() =>
                                                    window.confirm(
                                                        `Delete the role "${r.name}"?`,
                                                    ) &&
                                                    post({
                                                        action: "delete",
                                                        role_id: r.role_id,
                                                    })
                                                }
                                            >
                                                Delete
                                            </Button>
                                        ) : null,
                                },
                            ]}
                        />
                    </Panel>
                    {canManage && (
                        <Panel title="New role">
                            <form onSubmit={create} className="space-y-3">
                                <Field label="Name">
                                    <Input
                                        required
                                        maxLength={64}
                                        placeholder="Front Office Supervisor"
                                        value={form.data.name}
                                        onChange={(e) =>
                                            form.setData("name", e.target.value)
                                        }
                                    />
                                </Field>
                                <Field label="Description">
                                    <Input
                                        maxLength={255}
                                        value={form.data.description}
                                        onChange={(e) =>
                                            form.setData(
                                                "description",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Button disabled={form.processing}>
                                    Create role
                                </Button>
                            </form>
                            <p className="mt-3 text-sm text-muted-foreground">
                                Only a Super Admin can create, rename, describe
                                or delete roles. A new role starts with no
                                permissions. Built-in roles cannot be renamed or
                                deleted, and roles that still have users cannot
                                be deleted.
                            </p>
                        </Panel>
                    )}
                </div>
            </div>
        </>
    );
}

Roles.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
