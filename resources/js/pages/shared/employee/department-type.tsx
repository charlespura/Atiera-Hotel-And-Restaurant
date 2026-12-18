import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from "@inertiajs/react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import { DataTable, Field, FlashMessage, FormModal, ModalFooter, RowAction } from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";

type Department = {
    department_id: string;
    code: string | null;
    name: string;
    description: string | null;
    created_at: string | null;
};

const base = "/shared/employee/department-type";

function DepartmentForm({
    row,
    onClose,
}: {
    row: Department | null;
    onClose: () => void;
}) {
    const form = useForm({
        id: row?.department_id ?? "",
        code: row?.code ?? "",
        name: row?.name ?? "",
        description: row?.description ?? "",
        [row ? "edit_department" : "add_department"]: "1",
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true, onSuccess: onClose });
    }
    return (
        <FormModal title={row ? translate("Edit :value1", { value1: row.name }) : translate("Add department")} onClose={onClose}>
            <form onSubmit={submit} className="space-y-3">
                <Field label={translate("Code")}>
                    <Input
                        required
                        value={form.data.code}
                        onChange={(e) => form.setData("code", e.target.value)}
                    />
                </Field>
                <Field label={translate("Name")}>
                    <Input
                        required
                        value={form.data.name}
                        onChange={(e) => form.setData("name", e.target.value)}
                    />
                </Field>
                <Field label={translate("Description")}>
                    <textarea
                        className="hr-input min-h-20 w-full"
                        value={form.data.description}
                        onChange={(e) =>
                            form.setData("description", e.target.value)
                        }
                    />
                </Field>
                <ModalFooter onCancel={onClose} processing={form.processing} label={row ? translate("Save") : translate("Add")} />
            </form>
        </FormModal>
    );
}

export default function DepartmentTypes({ rows }: { rows: Department[] }) {
    const [editing, setEditing] = useState<Department | "new" | null>(null);
    function remove(row: Department) {
        if (window.confirm(translate("Delete :value1?", { value1: row.name }))) {
            router.post(
                base,
                { delete: row.department_id },
                { preserveScroll: true },
            );
        }
    }
    return (
        <>
            <Head title={translate("Department types")} />
            <div className="space-y-4">
                <header className="flex flex-wrap items-center justify-between gap-2">
                    <PageTitle title={translate("Department types")} fallback />
                    <Button onClick={() => setEditing("new")}>
                        {translate("Add department")}</Button>
                </header>
                <FlashMessage />
                <div className="hr-split hr-split-form">
                    <DataTable
                        label={translate("Departments")}
                        rows={rows}
                        rowKey={(row) => row.department_id}
                        empty={translate("No departments yet.")}
                        columns={[
                            { label: translate("Code"), cell: (row) => row.code },
                            { label: translate("Name"), cell: (row) => row.name },
                            {
                                label: translate("Description"),
                                cell: (row) => row.description,
                            },
                            { label: translate("Created"), cell: (row) => row.created_at },
                            {
                                label: translate("Actions"),
                                cell: (row) => (
                                    <div className="flex gap-2">
                                        <RowAction kind="edit"
                                            onClick={() => setEditing(row)} />
                                        <RowAction kind="delete"
                                            onClick={() => remove(row)} />
                                    </div>
                                ),
                            },
                        ]}
                    />
                    {editing !== null && (
                        <DepartmentForm
                            key={
                                editing === "new"
                                    ? "new"
                                    : editing.department_id
                            }
                            row={editing === "new" ? null : editing}
                            onClose={() => setEditing(null)}
                        />
                    )}
                </div>
            </div>
        </>
    );
}

DepartmentTypes.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
