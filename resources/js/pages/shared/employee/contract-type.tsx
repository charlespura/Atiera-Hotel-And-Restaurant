import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from "@inertiajs/react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
    FlashMessage,
    linkClass,
    Panel,
    RowAction,
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";

type ContractType = {
    contract_type_id: string;
    name: string;
    description: string | null;
    is_active: number | string;
    is_probationary: number | string;
    system_key: string | null;
    employee_count: number | string;
    requisition_count: number | string;
    offer_count: number | string;
};
type Props = {
    types: ContractType[];
    editing: Partial<ContractType> | null;
    used: number;
};

const base = "/shared/employee/contract-type";

function TypeForm({
    type,
    used,
}: {
    type: Partial<ContractType>;
    used: number;
}) {
    const system = Boolean(type.system_key);
    const form = useForm({
        action: "save",
        contract_type_id: type.contract_type_id ?? "",
        name: type.name ?? "",
        description: type.description ?? "",
        is_probationary: Number(type.is_probationary ?? 0) ? "1" : "0",
        is_active: Number(type.is_active ?? 1) ? "1" : "",
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        // An unticked "Active" box is not sent, as with the legacy form.
        form.transform(({ is_active, ...data }) =>
            is_active ? { ...data, is_active } : data,
        );
        form.post(base, { preserveScroll: true });
    }
    return (
        <Panel
            title={
                type.contract_type_id
                    ? `Edit ${type.name}`
                    : "New employment type"
            }
            actions={
                <Link className={linkClass} href={base}>
                    {translate("Close")}</Link>
            }
        >
            <form onSubmit={submit} className="space-y-4">
                <Field label={translate("Type name")}>
                    <Input
                        required
                        maxLength={64}
                        readOnly={system}
                        value={form.data.name}
                        onChange={(e) => form.setData("name", e.target.value)}
                    />
                </Field>
                <Field label={translate("Description")}>
                    <textarea
                        className="hr-input min-h-20 w-full"
                        rows={3}
                        maxLength={2000}
                        value={form.data.description}
                        onChange={(e) =>
                            form.setData("description", e.target.value)
                        }
                    />
                </Field>
                {used > 0 && !system && (
                    <p className="text-sm text-muted-foreground">
                        This type is in use. Renaming it updates every record
                        that uses it; its probation setting stays locked.
                    </p>
                )}
                {system ? (
                    <p className="text-sm text-muted-foreground">
                        This built-in type supports the probation and
                        regularization workflow and stays available for new
                        records.
                    </p>
                ) : (
                    <>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                disabled={used > 0}
                                checked={form.data.is_probationary === "1"}
                                onChange={(e) =>
                                    form.setData(
                                        "is_probationary",
                                        e.target.checked ? "1" : "0",
                                    )
                                }
                            />
                            Probationary type (create reviews and exclude from
                            regular appraisal cycles)
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.is_active === "1"}
                                onChange={(e) =>
                                    form.setData(
                                        "is_active",
                                        e.target.checked ? "1" : "",
                                    )
                                }
                            />
                            Active (available for new employees and recruitment)
                        </label>
                    </>
                )}
                <Button disabled={form.processing}>Save employment type</Button>
            </form>
        </Panel>
    );
}

function remove(type: ContractType, inUse: boolean) {
    const verb = inUse ? "Deactivate" : "Delete";
    const detail = inUse
        ? "It is in use, so it is deactivated and kept for existing records. It is no longer offered for new records."
        : "It is not used anywhere, so it is permanently deleted.";
    if (window.confirm(`${verb} ${type.name}?\n\n${detail}`)) {
        router.post(
            base,
            { action: "delete", contract_type_id: type.contract_type_id },
            { preserveScroll: true },
        );
    }
}

export default function ContractTypes({ types, editing, used }: Props) {
    return (
        <>
            <Head title={translate("Employment types")} />
            <div className="space-y-4">
                <header>
                    <PageTitle title={translate("Employment types")} fallback />
                    <p className="text-sm text-muted-foreground">
                        Used for employee records, requisitions and offers.
                        “Any” on a requisition means no type restriction.
                    </p>
                </header>
                <FlashMessage />
                <div className="hr-split hr-split-form">
                    <DataTable
                        label={translate("Employment types")}
                        rows={types}
                        rowKey={(type) => type.contract_type_id}
                        empty="No employment types are configured yet."
                        columns={[
                            {
                                label: translate("Type"),
                                cell: (type) => (
                                    <>
                                        <Link
                                            className={linkClass}
                                            href={`${base}?edit=${encodeURIComponent(type.contract_type_id)}`}
                                        >
                                            {type.name}
                                        </Link>
                                        {type.system_key && (
                                            <span className="ml-1 text-xs text-muted-foreground">
                                                Built in
                                            </span>
                                        )}
                                    </>
                                ),
                            },
                            {
                                label: translate("Workflow"),
                                cell: (type) =>
                                    Number(type.is_probationary)
                                        ? "Probation reviews"
                                        : "Standard",
                            },
                            {
                                label: translate("Status"),
                                cell: (type) => (
                                    <StatusBadge
                                        status={
                                            Number(type.is_active)
                                                ? "Active"
                                                : "Inactive"
                                        }
                                    />
                                ),
                            },
                            {
                                label: translate("Employees"),
                                numeric: true,
                                cell: (type) => Number(type.employee_count),
                            },
                            {
                                label: "Recruitment records",
                                numeric: true,
                                cell: (type) =>
                                    Number(type.requisition_count) +
                                    Number(type.offer_count),
                            },
                            {
                                label: "",
                                cell: (type) => {
                                    const inUse =
                                        Number(type.employee_count) +
                                            Number(type.requisition_count) +
                                            Number(type.offer_count) >
                                        0;
                                    return type.system_key ? (
                                        <span className="text-sm text-muted-foreground">
                                            {translate("Required")}</span>
                                    ) : (
                                        inUse ? (
                                            <Button
                                                size="sm"
                                                variant="destructive"
                                                onClick={() => remove(type, inUse)}
                                            >
                                                Deactivate
                                            </Button>
                                        ) : (
                                            <RowAction kind="delete" onClick={() => remove(type, inUse)} />
                                        )
                                    );
                                },
                            },
                        ]}
                    />
                    {editing !== null ? (
                        <TypeForm
                            key={editing.contract_type_id ?? "new"}
                            type={editing}
                            used={used}
                        />
                    ) : (
                        <Panel title="How employment types work">
                            <ol className="hr-timeline">
                                <li>
                                    Active types appear in employee, requisition
                                    and offer forms.
                                </li>
                                <li>
                                    “Any” on a requisition leaves the type
                                    unrestricted.
                                </li>
                                <li>
                                    Used types stay in history and can be
                                    deactivated; unused types can be deleted.
                                </li>
                                <li>
                                    Probationary types receive probation reviews
                                    and are excluded from regular appraisal
                                    cycles.
                                </li>
                            </ol>
                            <Button asChild>
                                <Link href={`${base}?edit=new`}>
                                    + New employment type
                                </Link>
                            </Button>
                        </Panel>
                    )}
                </div>
            </div>
        </>
    );
}

ContractTypes.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
