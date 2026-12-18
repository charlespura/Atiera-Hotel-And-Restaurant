import { t as translate } from '@/lib/i18n';
import InputError from '@/components/input-error';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from "@inertiajs/react";
import { Fragment } from "react";
import type { FormEvent, ReactNode } from "react";
import { Field, FlashMessage, Panel, Select } from "@/components/erp";
import { Button } from "@/components/ui/button";
import AppLayout from "@/layouts/app-layout";

type Scope = "own" | "department" | "all";
type Permission = {
    permission_id: string;
    name: string;
    module: string | null;
    description: string | null;
};
type Props = {
    roles: { role_id: string; name: string }[];
    permissions: Permission[];
    grants: Record<string, Record<string, Scope>>;
    canManage: boolean;
    editRole: string;
};

const base = "/shared/rbac/matrix";
const short: Record<Scope, string> = { own: "O", department: "D", all: "A" };
const tone: Record<Scope, string> = {
    own: "bg-muted text-foreground",
    department: "bg-sky-100 text-sky-900 dark:bg-sky-950 dark:text-sky-200",
    all: "bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200",
};

function EditRole({
    roleId,
    roleName,
    permissions,
    current,
}: {
    roleId: string;
    roleName: string;
    permissions: Permission[];
    current: Record<string, Scope>;
}) {
    const form = useForm<{ role_id: string; scope: Record<string, string> }>({
        role_id: roleId,
        scope: Object.fromEntries(
            permissions.map((p) => [
                p.permission_id,
                current[p.permission_id] ?? "",
            ]),
        ),
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    const save = <Button disabled={form.processing}>{translate("Save")}</Button>;
    return (
        <form onSubmit={submit}>
            <Panel title={translate("Permissions of :value1", { value1: roleName })} actions={save}>
                <InputError message={form.errors.role_id ?? form.errors.scope} />
                <div className="ui-table-scroll overflow-x-auto">
                    <table className="ui-table w-full text-sm">
                        <thead>
                            <tr className="border-b text-left">
                                <th className="py-2">{translate("Module")}</th>
                                <th className="py-2">{translate("Permission")}</th>
                                <th className="py-2">{translate("Scope")}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {permissions.map((p) => (
                                <tr key={p.permission_id} className="border-b">
                                    <td className="py-2">{p.module}</td>
                                    <td className="py-2">
                                        <code>{p.name}</code>
                                        <br />
                                        <small className="text-muted-foreground">
                                            {p.description}
                                        </small>
                                    </td>
                                    <td className="py-2">
                                        {p.name === "rbac.manage" ? (
                                            <span className="text-muted-foreground">
                                                {translate("Super Admin only")}</span>
                                        ) : (
                                            <Select
                                                aria-label={translate("Scope of :value1", { value1: p.name })}
                                                options={[
                                                    {
                                                        value: "",
                                                        label: translate("— none"),
                                                    },
                                                    {
                                                        value: "own",
                                                        label: translate("Own records"),
                                                    },
                                                    {
                                                        value: "department",
                                                        label: translate("Own department"),
                                                    },
                                                    {
                                                        value: "all",
                                                        label: translate("All"),
                                                    },
                                                ]}
                                                value={
                                                    form.data.scope[
                                                        p.permission_id
                                                    ]
                                                }
                                                onChange={(e) =>
                                                    form.setData("scope", {
                                                        ...form.data.scope,
                                                        [p.permission_id]:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        )}
                                        <InputError message={form.errors[`scope.${p.permission_id}`]} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <div className="mt-3">{save}</div>
            </Panel>
        </form>
    );
}

export default function Matrix(props: Props) {
    const roleName =
        props.roles.find((r) => r.role_id === props.editRole)?.name ?? "";
    let module: string | null | undefined;
    return (
        <>
            <Head title={translate("Permission matrix")} />
            <div className="space-y-4">
                <PageTitle title={translate("Permission matrix")} fallback />
                <FlashMessage />
                {props.canManage && (
                    <Panel>
                        <div className="flex flex-wrap items-end gap-3">
                            <Field label={translate("Edit one role")} className="max-w-xs">
                                <Select
                                    blank={translate("Choose a role…")}
                                    options={props.roles
                                        .filter((r) => r.name !== "Super Admin")
                                        .map((r) => ({
                                            value: r.role_id,
                                            label: r.name,
                                        }))}
                                    value={props.editRole}
                                    onChange={(e) =>
                                        router.get(
                                            base,
                                            e.target.value
                                                ? { role: e.target.value }
                                                : {},
                                        )
                                    }
                                />
                            </Field>
                            <span className="text-sm text-muted-foreground">
                                {translate("O = own records · D = own department · A = all")}</span>
                        </div>
                    </Panel>
                )}
                {props.canManage && props.editRole !== "" && roleName ? (
                    <EditRole
                        key={props.editRole}
                        roleId={props.editRole}
                        roleName={roleName}
                        permissions={props.permissions}
                        current={props.grants[props.editRole] ?? {}}
                    />
                ) : (
                    <Panel title={translate("Permission matrix · every staff user also has Employee, so self-service is granted once")}>
                        <div className="ui-table-scroll overflow-x-auto">
                            <table className="ui-table w-full text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className="py-2 text-left">
                                            {translate("Permission")}</th>
                                        {props.roles.map((r) => (
                                            <th
                                                key={r.role_id}
                                                className="px-1 py-2 text-center"
                                            >
                                                {r.name}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.permissions.map((p) => {
                                        const heading = p.module !== module;
                                        module = p.module;
                                        return (
                                            <Fragment key={p.permission_id}>
                                                {heading && (
                                                    <tr>
                                                        <td
                                                            colSpan={
                                                                props.roles
                                                                    .length + 1
                                                            }
                                                            className="pt-4 pb-1 font-semibold"
                                                        >
                                                            {p.module}
                                                        </td>
                                                    </tr>
                                                )}
                                                <tr className="border-b">
                                                    <td
                                                        className="py-1"
                                                        title={
                                                            p.description ?? ""
                                                        }
                                                    >
                                                        <code>{p.name}</code>
                                                    </td>
                                                    {props.roles.map((r) => {
                                                        const scope =
                                                            props.grants[
                                                                r.role_id
                                                            ]?.[
                                                                p.permission_id
                                                            ];
                                                        return (
                                                            <td
                                                                key={r.role_id}
                                                                className="text-center"
                                                            >
                                                                {scope ? (
                                                                    <span
                                                                        className={`rounded px-1.5 py-0.5 text-xs font-semibold ${tone[scope]}`}
                                                                        title={
                                                                            scope
                                                                        }
                                                                    >
                                                                        {
                                                                            short[
                                                                                scope
                                                                            ]
                                                                        }
                                                                    </span>
                                                                ) : (
                                                                    <span className="text-muted-foreground">
                                                                        {translate("·")}</span>
                                                                )}
                                                            </td>
                                                        );
                                                    })}
                                                </tr>
                                            </Fragment>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    </Panel>
                )}
            </div>
        </>
    );
}

Matrix.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
