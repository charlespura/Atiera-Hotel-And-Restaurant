import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from "@inertiajs/react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
    FlashMessage,
    FormModal,
    ModalFooter,
    Select, RowAction } from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";

type Position = {
    position_id: string;
    code: string | null;
    title: string;
    grade: string | null;
    default_hours_per_week: number | string | null;
    department_id: string | null;
    department_name: string | null;
    created_at: string | null;
};
type Department = { department_id: string; name: string };

const base = "/shared/employee/position-type";

function PositionForm({
    row,
    departments,
    onClose,
}: {
    row: Position | null;
    departments: Department[];
    onClose: () => void;
}) {
    const form = useForm({
        id: row?.position_id ?? "",
        code: row?.code ?? "",
        title: row?.title ?? "",
        department_id: row?.department_id ?? "",
        grade: row?.grade ?? "",
        default_hours_per_week:
            row?.default_hours_per_week != null
                ? String(row.default_hours_per_week)
                : "",
        [row ? "edit_position" : "add_position"]: "1",
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true, onSuccess: onClose });
    }
    return (
        <FormModal title={row ? translate("Edit :value1", { value1: row.title }) : translate("Add position")} onClose={onClose}>
            <form onSubmit={submit} className="space-y-3">
                <Field label={translate("Code")}>
                    <Input
                        required
                        value={form.data.code}
                        onChange={(e) => form.setData("code", e.target.value)}
                    />
                </Field>
                <Field label={translate("Title")}>
                    <Input
                        required
                        value={form.data.title}
                        onChange={(e) => form.setData("title", e.target.value)}
                    />
                </Field>
                <Field label={translate("Department")} error={form.errors.department_id}>
                    <Select
                        required
                        blank={translate("Select department")}
                        options={departments.map((d) => ({
                            value: d.department_id,
                            label: d.name,
                        }))}
                        value={form.data.department_id}
                        onChange={(e) =>
                            form.setData("department_id", e.target.value)
                        }
                    />
                </Field>
                <Field label={translate("Grade")}>
                    <Input
                        value={form.data.grade}
                        onChange={(e) => form.setData("grade", e.target.value)}
                    />
                </Field>
                <Field label={translate("Hours per week")}>
                    <Input
                        type="number"
                        step="0.01"
                        value={form.data.default_hours_per_week}
                        onChange={(e) =>
                            form.setData(
                                "default_hours_per_week",
                                e.target.value,
                            )
                        }
                    />
                </Field>
                <ModalFooter onCancel={onClose} processing={form.processing} label={row ? translate("Save") : translate("Add")} />
            </form>
        </FormModal>
    );
}

export default function PositionTypes({
    rows,
    departments,
}: {
    rows: Position[];
    departments: Department[];
}) {
    const [editing, setEditing] = useState<Position | "new" | null>(null);
    function remove(row: Position) {
        if (window.confirm(translate("Delete :value1?", { value1: row.title }))) {
            router.post(
                base,
                { delete: row.position_id },
                { preserveScroll: true },
            );
        }
    }
    return (
        <>
            <Head title={translate("Position types")} />
            <div className="space-y-4">
                <header className="flex flex-wrap items-center justify-between gap-2">
                    <PageTitle title={translate("Position types")} fallback />
                    <Button onClick={() => setEditing("new")}>
                        {translate("Add position")}</Button>
                </header>
                <FlashMessage />
                <div className="hr-split hr-split-form">
                    <DataTable
                        label={translate("Positions")}
                        rows={rows}
                        rowKey={(row) => row.position_id}
                        empty={translate("No positions yet.")}
                        columns={[
                            { label: translate("Code"), cell: (row) => row.code },
                            { label: translate("Title"), cell: (row) => row.title },
                            {
                                label: translate("Department"),
                                cell: (row) =>
                                    row.department_name ?? "Unassigned",
                            },
                            { label: translate("Grade"), cell: (row) => row.grade },
                            {
                                label: translate("Hours/Week"),
                                numeric: true,
                                cell: (row) => row.default_hours_per_week,
                            },
                            {
                                label: translate("Created At"),
                                cell: (row) => row.created_at,
                            },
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
                        <PositionForm
                            key={
                                editing === "new" ? "new" : editing.position_id
                            }
                            row={editing === "new" ? null : editing}
                            departments={departments}
                            onClose={() => setEditing(null)}
                        />
                    )}
                </div>
            </div>
        </>
    );
}

PositionTypes.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
