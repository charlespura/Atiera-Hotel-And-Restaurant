import { t as translate } from '@/lib/i18n';
import { EmployeePicker } from '@/components/erp/employee-picker';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from "@inertiajs/react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Details,
    Field,
    FlashMessage,
    linkClass,
    Panel,
    Select,
    StatusBadge,
} from "@/components/erp";
import type { Option } from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";
import { date, dateTime, money } from "@/lib/format";
import type { Amount } from "@/lib/format";

type Employee = {
    employee_id: string;
    full_name: string;
    status: number | string;
    status_name: string | null;
    employee_code: string | null;
    position_title: string | null;
    position_grade: string | null;
    department_name: string | null;
    contract_name: string | null;
    hire_date: string | null;
    end_date: string | null;
    salary_amount?: Amount;
    department_id: string | null;
    position_id: string | null;
    personal_email: string | null;
    phone: string | null;
    user_id: string | null;
    user_email: string | null;
    user_active: number | string | null;
};
type History = {
    history_id: string;
    change_type: string;
    effective_date: string;
    from_dept: string | null;
    to_dept: string | null;
    from_pos: string | null;
    to_pos: string | null;
    from_salary?: Amount;
    to_salary?: Amount;
    remarks: string | null;
    username: string | null;
    created_at: string | null;
};
type Doc = {
    doc_id: string;
    doc_name: string;
    doc_type: string;
    file_reference: string | null;
    uploaded_at: string | null;
};
type Props = {
    employeeId: string;
    employees: Option[];
    employee: Employee | null;
    history: History[];
    documents: Doc[];
    canSensitive: boolean;
    canChange: boolean;
    changeTypes: string[];
    departments: Option[];
    positions: { value: string; label: string; department?: string }[];
    today: string;
};

const base = "/shared/employee/job-history";
const place = (pos: string | null, dept: string | null) =>
    [pos, dept].filter(Boolean).join(" · ");

function ChangeForm({ props, employee }: { props: Props; employee: Employee }) {
    const form = useForm({
        employee: props.employeeId,
        change_type: "",
        department_id: employee.department_id ?? "",
        position_id: employee.position_id ?? "",
        salary: "",
        effective_date: props.today,
        remarks: "",
    });
    const positions = props.positions.filter((p) => form.data.department_id && p.department === form.data.department_id);
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    return (
        <Panel title={translate("Transfer or promote")}>
            <form onSubmit={submit} className="space-y-3">
                <Field label={translate("Change")}>
                    <Select
                        required
                        blank=""
                        options={props.changeTypes}
                        value={form.data.change_type}
                        onChange={(e) =>
                            form.setData("change_type", e.target.value)
                        }
                    />
                </Field>
                <Field label={translate("Department")}>
                    <Select
                        required
                        blank={translate("Select department")}
                        options={props.departments}
                        value={form.data.department_id}
                        onChange={(e) => form.setData({ ...form.data, department_id: e.target.value, position_id: "" })}
                    />
                </Field>
                <Field label={translate("Position")}>
                    <Select
                        required
                        disabled={!form.data.department_id}
                        blank={!form.data.department_id ? translate("Select department first") : positions.length ? translate("Select position") : translate("No positions available")}
                        options={positions}
                        value={positions.some((p) => p.value === form.data.position_id) ? form.data.position_id : ""}
                        onChange={(e) =>
                            form.setData("position_id", e.target.value)
                        }
                    />
                </Field>
                <Field label={translate("New monthly salary")}>
                    <Input
                        type="number"
                        step="0.01"
                        min={0}
                        placeholder={translate(":value1 (unchanged)", { value1: employee.salary_amount ?? "" })}
                        value={form.data.salary}
                        onChange={(e) => form.setData("salary", e.target.value)}
                    />
                </Field>
                <Field label={translate("Effective date")}>
                    <Input
                        type="date"
                        value={form.data.effective_date}
                        onChange={(e) =>
                            form.setData("effective_date", e.target.value)
                        }
                    />
                </Field>
                <Field label={translate("Remarks")}>
                    <Input
                        maxLength={500}
                        value={form.data.remarks}
                        onChange={(e) =>
                            form.setData("remarks", e.target.value)
                        }
                    />
                </Field>
                <Button disabled={form.processing}>{translate("Save change")}</Button>
                <p className="text-sm text-muted-foreground">
                    {translate("For salary-only changes use Compensation → Salary adjustments (needs approval).")}</p>
            </form>
        </Panel>
    );
}

export default function JobHistory(props: Props) {
    const { employee, history, documents, canSensitive } = props;
    return (
        <>
            <Head title={translate("201 file and job history")} />
            <div className="space-y-4">
                <PageTitle title={translate("201 file and job history")} fallback />
                <FlashMessage />
                <Panel>
                    <Field label={translate("Employee")} className="max-w-md">
                        <EmployeePicker options={props.employees} value={props.employeeId} onChange={(id) => router.get(base, { employee: id })} />
                    </Field>
                </Panel>
                {employee && (
                    <div className="hr-split">
                        <div className="space-y-4">
                            <Panel
                                title={
                                    <span className="flex items-center gap-2">
                                        {employee.full_name}{" "}
                                        <StatusBadge
                                            status={employee.status_name}
                                        />
                                    </span>
                                }
                            >
                                <Details
                                    items={[
                                        [
                                            "Employee code",
                                            employee.employee_code,
                                        ],
                                        [
                                            "Position",
                                            `${employee.position_title ?? "—"}${employee.position_grade ? ` · grade ${employee.position_grade}` : ""}`,
                                        ],
                                        [
                                            "Department",
                                            employee.department_name ?? "—",
                                        ],
                                        [
                                            "Employment",
                                            `${employee.contract_name ?? "—"} · hired ${date(employee.hire_date)}${employee.end_date ? ` · ended ${date(employee.end_date)}` : ""}`,
                                        ],
                                        ...(canSensitive
                                            ? ([
                                                  [
                                                      "Monthly salary",
                                                      money(
                                                          employee.salary_amount,
                                                      ),
                                                  ],
                                              ] as [ReactNode, ReactNode][])
                                            : []),
                                        [
                                            "Contact",
                                            `${employee.personal_email || "—"} · ${employee.phone || "—"}`,
                                        ],
                                        [
                                            "Staff login",
                                            employee.user_id ? (
                                                <>
                                                    {employee.user_email}  {translate("·")}{" "}
                                                    <StatusBadge
                                                        status={
                                                            Number(
                                                                employee.user_active,
                                                            )
                                                                ? "Active"
                                                                : "Terminated"
                                                        }
                                                    />
                                                </>
                                            ) : (
                                                "No account linked"
                                            ),
                                        ],
                                    ]}
                                />
                                {canSensitive && (
                                    <p>
                                        <a
                                            className={linkClass}
                                            href={`/shared/employee/government-ids?employee=${encodeURIComponent(props.employeeId)}`}
                                        >
                                            {translate("Government IDs and bank account →")}</a>
                                    </p>
                                )}
                            </Panel>
                            <Panel title={translate("Job history")}>
                                <ol className="space-y-3 text-sm">
                                    {history.map((h) => (
                                        <li key={h.history_id}>
                                            <strong>{h.change_type}</strong>  {translate("·")}{" "}
                                            {date(h.effective_date)}
                                            {(h.from_pos !== h.to_pos ||
                                                h.from_dept !== h.to_dept) && (
                                                <>
                                                    <br />
                                                    {place(
                                                        h.from_pos,
                                                        h.from_dept,
                                                    ) || translate("New")}{" "}
                                                    →{" "}
                                                    {place(
                                                        h.to_pos,
                                                        h.to_dept,
                                                    ) || "—"}
                                                </>
                                            )}
                                            {canSensitive &&
                                                h.to_salary != null &&
                                                h.from_salary !==
                                                    h.to_salary && (
                                                    <>
                                                        <br />
                                                        {translate("Salary")}{" "}
                                                        {h.from_salary != null
                                                            ? `${money(h.from_salary)} → `
                                                            : ""}
                                                        {money(h.to_salary)}
                                                    </>
                                                )}
                                            {h.remarks && (
                                                <>
                                                    <br />
                                                    <span className="text-muted-foreground">
                                                        {h.remarks}
                                                    </span>
                                                </>
                                            )}
                                            <br />
                                            <time className="text-xs text-muted-foreground">
                                                {h.username ?? translate("system")}  {translate("·")}{" "}
                                                {dateTime(h.created_at)}
                                            </time>
                                        </li>
                                    ))}
                                    {history.length === 0 && (
                                        <li className="text-muted-foreground">
                                            {translate("No history recorded yet.")}</li>
                                    )}
                                </ol>
                            </Panel>
                            {canSensitive && (
                                <Panel title={translate("201 file documents")}>
                                    <DataTable
                                        label={translate("201 file documents")}
                                        rows={documents}
                                        rowKey={(d) => d.doc_id}
                                        empty={translate("No documents.")}
                                        columns={[
                                            {
                                                label: translate("Document"),
                                                cell: (d) =>
                                                    d.file_reference?.startsWith(
                                                        "private:",
                                                    ) ? (
                                                        <a
                                                            className={
                                                                linkClass
                                                            }
                                                            target="_blank"
                                                            rel="noopener"
                                                            href={`/hr1/applicants/file?employee_doc=${encodeURIComponent(d.doc_id)}`}
                                                        >
                                                            {d.doc_name}
                                                        </a>
                                                    ) : (
                                                        d.doc_name
                                                    ),
                                            },
                                            {
                                                label: translate("Type"),
                                                cell: (d) => d.doc_type,
                                            },
                                            {
                                                label: translate("Added"),
                                                cell: (d) =>
                                                    date(d.uploaded_at),
                                            },
                                        ]}
                                    />
                                </Panel>
                            )}
                        </div>
                        {props.canChange && (
                            <ChangeForm props={props} employee={employee} />
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

JobHistory.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
