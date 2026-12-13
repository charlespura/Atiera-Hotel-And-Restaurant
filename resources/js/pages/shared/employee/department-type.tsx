import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from "@inertiajs/react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import { DataTable, Field, FlashMessage, Panel } from "@/components/erp";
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
        <Panel title={row ? `Edit ${row.name}` : "Add department"}>
            <form onSubmit={submit} className="space-y-3">
                <Field label="Code">
                    <Input
                        required
                        value={form.data.code}
                        onChange={(e) => form.setData("code", e.target.value)}
                    />
                </Field>
                <Field label="Name">
                    <Input
                        required
                        value={form.data.name}
                        onChange={(e) => form.setData("name", e.target.value)}
                    />
                </Field>
                <Field label="Description">
                    <textarea
                        className="min-h-20 w-full rounded-md border bg-background px-3 py-2 text-sm"
                        value={form.data.description}
                        onChange={(e) =>
                            form.setData("description", e.target.value)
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

export default function DepartmentTypes({ rows }: { rows: Department[] }) {
    const [editing, setEditing] = useState<Department | "new" | null>(null);
    function remove(row: Department) {
        if (window.confirm(`Delete ${row.name}?`)) {
            router.post(
                base,
                { delete: row.department_id },
                { preserveScroll: true },
            );
        }
    }
    return (
        <>
            <Head title="Department types" />
            <div className="space-y-4">
                <header className="flex flex-wrap items-center justify-between gap-2">
                    <PageTitle title="Department types" fallback />
                    <Button onClick={() => setEditing("new")}>
                        Add department
                    </Button>
                </header>
                <FlashMessage />
                <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                    <DataTable
                        label="Departments"
                        rows={rows}
                        rowKey={(row) => row.department_id}
                        empty="No departments yet."
                        columns={[
                            { label: "Code", cell: (row) => row.code },
                            { label: "Name", cell: (row) => row.name },
                            {
                                label: "Description",
                                cell: (row) => row.description,
                            },
                            { label: "Created", cell: (row) => row.created_at },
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
