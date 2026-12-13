import { PageTitle } from '@/components/shell/page-title';
import { Head, router } from "@inertiajs/react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
    FlashMessage,
    linkClass,
    Notice,
    Panel,
    Select, RowAction, positionsOf } from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";

type Row = {
    employee_id: string;
    employee_code: string | null;
    first_name: string;
    last_name: string;
    department: string | null;
    position: string | null;
};
type Props = {
    employees: Row[];
    filters: {
        search_name: string;
        department_id: string;
        position_id: string;
    };
    departments: { department_id: string; name: string }[];
    positions: { position_id: string; title: string; department_id: string | null }[];
    scope: string;
    canDelete: boolean;
    legacyMessage: [string, string] | null;
};

const base = "/shared/employee/employee";

export default function Employees(props: Props) {
    const [filters, setFilters] = useState(props.filters);
    const [selected, setSelected] = useState<string[]>([]);
    function search(event: FormEvent) {
        event.preventDefault();
        router.get(
            base,
            Object.fromEntries(
                Object.entries(filters).filter(([, v]) => v !== ""),
            ),
            { preserveState: true },
        );
    }
    function remove(ids: string[]) {
        if (ids.length === 0) {
            window.alert("Select at least one employee.");
            return;
        }
        const what =
            ids.length === 1 ? "this employee" : `${ids.length} employees`;
        if (window.confirm(`Delete ${what}? This cannot be undone.`)) {
            router.post(
                "/shared/employee/delete-employee",
                { ids: ids.join(","), confirm: "yes" },
                { onSuccess: () => setSelected([]) },
            );
        }
    }
    const allSelected =
        props.employees.length > 0 &&
        selected.length === props.employees.length;
    const toggle = (id: string) =>
        setSelected((now) =>
            now.includes(id) ? now.filter((x) => x !== id) : [...now, id],
        );
    return (
        <>
            <Head title="Employees" />
            <div className="space-y-4">
                <header className="flex flex-wrap items-center justify-between gap-2">
                    <PageTitle title="Employees" fallback />
                    {props.canDelete && (
                        <Button asChild>
                            <a href="/shared/employee/addemployee">
                                Add employee
                            </a>
                        </Button>
                    )}
                </header>
                <FlashMessage />
                {props.legacyMessage && (
                    <Notice
                        tone={props.legacyMessage[0] as "success" | "danger"}
                    >
                        {props.legacyMessage[1]}
                    </Notice>
                )}
                <Panel>
                    <form
                        onSubmit={search}
                        className="grid items-end gap-3 sm:grid-cols-4"
                    >
                        <Field label="Name">
                            <Input
                                value={filters.search_name}
                                onChange={(e) =>
                                    setFilters({
                                        ...filters,
                                        search_name: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        {props.scope === "all" && (
                            <Field label="Department">
                                <Select
                                    blank="All departments"
                                    options={props.departments.map((d) => ({
                                        value: d.department_id,
                                        label: d.name,
                                    }))}
                                    value={filters.department_id}
                                    onChange={(e) => {
                                        const department = e.target.value;
                                        const fits = positionsOf(
                                            props.positions,
                                            department,
                                            (p) => p.department_id,
                                        ).some(
                                            (p) =>
                                                p.position_id ===
                                                filters.position_id,
                                        );
                                        setFilters({
                                            ...filters,
                                            department_id: department,
                                            position_id: fits
                                                ? filters.position_id
                                                : "",
                                        });
                                    }}
                                />
                            </Field>
                        )}
                        <Field label="Position">
                            <Select
                                blank="All positions"
                                options={positionsOf(
                                    props.positions,
                                    filters.department_id,
                                    (p) => p.department_id,
                                ).map((p) => ({
                                    value: p.position_id,
                                    label: p.title,
                                }))}
                                value={filters.position_id}
                                onChange={(e) =>
                                    setFilters({
                                        ...filters,
                                        position_id: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Button type="submit" variant="secondary">
                            Search
                        </Button>
                    </form>
                </Panel>
                {props.canDelete && (
                    <Button
                        variant="destructive"
                        size="sm"
                        onClick={() => remove(selected)}
                        disabled={selected.length === 0}
                    >
                        Delete selected
                    </Button>
                )}
                <DataTable
                    label="Employees"
                    rows={props.employees}
                    rowKey={(r) => r.employee_id}
                    empty="No employees found."
                    columns={[
                        ...(props.canDelete
                            ? [
                                  {
                                      label: "Select",
                                      cell: (r: Row) => (
                                          <input
                                              type="checkbox"
                                              aria-label={`Select ${r.first_name} ${r.last_name}`}
                                              checked={selected.includes(
                                                  r.employee_id,
                                              )}
                                              onChange={() =>
                                                  toggle(r.employee_id)
                                              }
                                          />
                                      ),
                                  },
                              ]
                            : []),
                        { label: "Code", cell: (r: Row) => r.employee_code },
                        {
                            label: "Name",
                            cell: (r: Row) => `${r.first_name} ${r.last_name}`,
                        },
                        { label: "Department", cell: (r: Row) => r.department },
                        { label: "Position", cell: (r: Row) => r.position },
                        {
                            label: "Action",
                            cell: (r: Row) => (
                                <div className="flex gap-2">
                                    <a
                                        className={linkClass}
                                        href={`/shared/employee/view-personal-details?id=${encodeURIComponent(r.employee_id)}`}
                                    >
                                        Open
                                    </a>
                                    {props.canDelete && (
                                        <RowAction kind="delete"
                                            onClick={() =>
                                                remove([r.employee_id])
                                            } />
                                    )}
                                </div>
                            ),
                        },
                    ]}
                />
                {props.canDelete && props.employees.length > 0 && (
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={allSelected}
                            onChange={() =>
                                setSelected(
                                    allSelected
                                        ? []
                                        : props.employees.map(
                                              (e) => e.employee_id,
                                          ),
                                )
                            }
                        />
                        Select all {props.employees.length}
                    </label>
                )}
            </div>
        </>
    );
}

Employees.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
