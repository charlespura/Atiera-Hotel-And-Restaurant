import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from "@inertiajs/react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
    FlashMessage,
    Panel,
    Select,
} from "@/components/erp";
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
        <Panel title={row ? `Edit ${row.title}` : "Add position"}>
            <form onSubmit={submit} className="space-y-3">
                <Field label="Code">
                    <Input
                        required
                        value={form.data.code}
                        onChange={(e) => form.setData("code", e.target.value)}
                    />
                </Field>
                <Field label="Title">
                    <Input
                        required
                        value={form.data.title}
                        onChange={(e) => form.setData("title", e.target.value)}
                    />
                </Field>
                <Field label="Department">
                    <Select
                        blank="All departments / no department assigned"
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
                <Field label="Grade">
                    <Input
                        value={form.data.grade}
                        onChange={(e) => form.setData("grade", e.target.value)}
                    />
                </Field>
                <Field label="Hours per week">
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
                <div className="flex gap-2">
                    <Button disabled={form.processing}>
                        {row ? "Save" : "Add"}
                    </Button>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                </div>
            </form>
        </Panel>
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
        if (window.confirm(`Delete ${row.title}?`)) {
            router.post(
                base,
                { delete: row.position_id },
                { preserveScroll: true },
            );
        }
    }
    return (
        <>
            <Head title="Position types" />
            <div className="space-y-4">
                <header className="flex flex-wrap items-center justify-between gap-2">
                    <PageTitle title="Position types" fallback />
                    <Button onClick={() => setEditing("new")}>
                        Add position
                    </Button>
                </header>
                <FlashMessage />
                <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                    <DataTable
                        label="Positions"
                        rows={rows}
                        rowKey={(row) => row.position_id}
                        empty="No positions yet."
                        columns={[
                            { label: "Code", cell: (row) => row.code },
                            { label: "Title", cell: (row) => row.title },
                            {
                                label: "Department",
                                cell: (row) =>
                                    row.department_name ?? "All departments",
                            },
                            { label: "Grade", cell: (row) => row.grade },
                            {
                                label: "Hours/Week",
                                numeric: true,
                                cell: (row) => row.default_hours_per_week,
                            },
                            {
                                label: "Created At",
                                cell: (row) => row.created_at,
                            },
                            {
                                label: "Actions",
                                cell: (row) => (
                                    <div className="flex gap-2">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setEditing(row)}
                                        >
                                            Edit
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="destructive"
                                            onClick={() => remove(row)}
                                        >
                                            Delete
                                        </Button>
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
