import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm } from "@inertiajs/react";
import type { FormEvent, ReactNode } from "react";
import {
    Field,
    FlashMessage,
    linkClass,
    Notice,
    Panel,
    Select,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";

type Employee = Record<string, string | number | null>;
type Props = {
    employee: Employee;
    canEdit: boolean;
    showSalary: boolean;
    departments: { department_id: string; name: string }[];
    positions: {
        position_id: string;
        title: string;
        department_id: string | null;
    }[];
    contracts: { contract_type_id: string; name: string }[];
    statuses: { status_id: number | string; name: string }[];
};

const base = "/shared/employee/view-personal-details";
const fields = [
    "employee_code",
    "first_name",
    "middle_name",
    "last_name",
    "preferred_name",
    "dob",
    "gender",
    "personal_email",
    "phone",
    "hire_date",
    "end_date",
    "department_id",
    "position_id",
    "contract_type_id",
    "status",
    "salary_currency",
    "salary_amount",
] as const;
type FieldName = (typeof fields)[number];

export default function ViewPersonalDetails(props: Props) {
    const { employee, canEdit } = props;
    const form = useForm<Record<FieldName | "id", string>>({
        id: String(employee.employee_id),
        ...(Object.fromEntries(
            fields.map((f) => [
                f,
                employee[f] == null ? "" : String(employee[f]),
            ]),
        ) as Record<FieldName, string>),
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    const text = (
        name: FieldName,
        label: string,
        type = "text",
        required = false,
    ) => (
        <Field label={label}>
            <Input
                type={type}
                required={required}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
            />
        </Field>
    );
    const positions = props.positions.filter(
        (p) => form.data.department_id && p.department_id === form.data.department_id,
    );
    const title = canEdit ? "Edit employee" : "Employee details";
    return (
        <>
            <Head title={title} />
            <div className="space-y-4">
                <p>
                    <Link
                        className={linkClass}
                        href="/shared/employee/employee"
                    >
                        {translate("← All employees")}</Link>
                </p>
                <PageTitle title={title} fallback />
                <FlashMessage />
                {!canEdit && (
                    <Notice tone="info">
                        {translate("Read-only: only company-wide employee editors can change employee records.")}</Notice>
                )}
                <form onSubmit={submit}>
                    <fieldset disabled={!canEdit} className="space-y-4">
                        <Panel title={translate("Personal information")}>
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                {text(
                                    "employee_code",
                                    "Employee code",
                                    "text",
                                    true,
                                )}
                                {text("first_name", "First name", "text", true)}
                                {text("middle_name", "Middle name")}
                                {text("last_name", "Last name", "text", true)}
                                {text("preferred_name", "Preferred name")}
                                {text("dob", "Date of birth", "date")}
                                <Field label={translate("Gender")}>
                                    <Select
                                        blank={translate("Select Gender")}
                                        options={[{value: "Male", label: translate("Male", undefined, 'status')}, {value: "Female", label: translate("Female", undefined, 'status')}, {value: "Other", label: translate("Other", undefined, 'status')}]}
                                        value={form.data.gender}
                                        onChange={(e) =>
                                            form.setData(
                                                "gender",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </div>
                        </Panel>
                        <Panel title={translate("Contact information")}>
                            <div className="grid gap-3 sm:grid-cols-2">
                                {text(
                                    "personal_email",
                                    "Personal email",
                                    "email",
                                )}
                                {text("phone", "Phone")}
                            </div>
                        </Panel>
                        <Panel title={translate("Employment details")}>
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                {text("hire_date", "Hire date", "date")}
                                {text("end_date", "End date", "date")}
                                <Field label={translate("Department")}>
                                    <Select
                                        required
                                        options={props.departments.map((d) => ({
                                            value: d.department_id,
                                            label: d.name,
                                        }))}
                                        value={form.data.department_id}
                                        onChange={(e) =>
                                            form.setData({ ...form.data, department_id: e.target.value, position_id: "" })
                                        }
                                    />
                                </Field>
                                <Field label={translate("Position")}>
                                    <Select
                                        required
                                        disabled={!form.data.department_id}
                                        blank={!form.data.department_id ? translate("Select department first") : positions.length ? translate("Select position") : translate("No positions available")}
                                        options={positions.map((p) => ({
                                            value: p.position_id,
                                            label: p.title,
                                        }))}
                                        value={positions.some((p) => p.position_id === form.data.position_id) ? form.data.position_id : ""}
                                        onChange={(e) =>
                                            form.setData(
                                                "position_id",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label={
                                        <>
                                            {translate("Employment type")}{canEdit && (
                                                <>
                                                    {translate(" · ")}
                                                    <Link
                                                        className={linkClass}
                                                        href="/shared/employee/contract-type"
                                                    >
                                                        {translate("Manage types")}</Link>
                                                </>
                                            )}
                                        </>
                                    }
                                >
                                    <Select
                                        blank={translate("No employment type")}
                                        options={props.contracts.map((c) => ({
                                            value: c.contract_type_id,
                                            label: c.name,
                                        }))}
                                        value={form.data.contract_type_id}
                                        onChange={(e) =>
                                            form.setData(
                                                "contract_type_id",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field label={translate("Status")}>
                                    <Select
                                        required
                                        options={props.statuses.map((s) => ({
                                            value: String(s.status_id),
                                            label: s.name,
                                        }))}
                                        value={form.data.status}
                                        onChange={(e) =>
                                            form.setData(
                                                "status",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </div>
                        </Panel>
                        {props.showSalary && (
                            <Panel title={translate("Compensation")}>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {text("salary_currency", "Salary currency")}
                                    {text(
                                        "salary_amount",
                                        "Monthly salary",
                                        "number",
                                    )}
                                </div>
                            </Panel>
                        )}
                        {canEdit && (
                            <Button disabled={form.processing}>
                                {translate("Save changes")}</Button>
                        )}
                    </fieldset>
                </form>
            </div>
        </>
    );
}

ViewPersonalDetails.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
