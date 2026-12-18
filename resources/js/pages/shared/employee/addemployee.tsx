import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm } from "@inertiajs/react";
import { useEffect } from "react";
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

type Props = {
    departments: { department_id: string; name: string }[];
    positions: {
        position_id: string;
        title: string;
        department_id: string | null;
    }[];
    contracts: { contract_type_id: string; name: string }[];
    statuses: { status_id: number | string; name: string }[];
    canCreateAccount: boolean;
    formErrors: string[];
    saved: boolean;
};

const base = "/shared/employee/addemployee";
const blank = {
    employee_code: "",
    first_name: "",
    middle_name: "",
    last_name: "",
    preferred_name: "",
    dob: "",
    gender: "",
    personal_email: "",
    phone: "",
    hire_date: "",
    end_date: "",
    department_id: "",
    position_id: "",
    contract_type_id: "",
    status: "",
    salary_currency: "PHP",
    salary_amount: "",
    create_account: "1",
};
type FieldName = keyof typeof blank;

export default function AddEmployee(props: Props) {
    const form = useForm(blank);
    // A saved employee clears the form for the next one; a refused one keeps what was typed.
    useEffect(() => {
        if (props.saved) {
            form.reset();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [props.saved]);
    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform(({ create_account, ...data }) =>
            create_account ? { ...data, create_account } : data,
        );
        form.post(base, { preserveState: true, preserveScroll: true });
    }
    const text = (
        name: FieldName,
        label: string,
        type = "text",
        required = false,
        extra: Record<string, string | number> = {},
    ) => (
        <Field label={label}>
            <Input
                type={type}
                required={required}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
                {...extra}
            />
        </Field>
    );
    const positions = props.positions.filter(
        (p) => form.data.department_id && p.department_id === form.data.department_id,
    );
    return (
        <>
            <Head title={translate("Add employee")} />
            <div className="space-y-4">
                <p>
                    <Link
                        className={linkClass}
                        href="/shared/employee/employee"
                    >
                        {translate("← All employees")}</Link>
                </p>
                <PageTitle title={translate("Add employee")} fallback />
                <FlashMessage />
                {props.formErrors.length > 0 && (
                    <Notice tone="danger">
                        <ul className="list-disc pl-5">
                            {props.formErrors.map((error) => (
                                <li key={error}>{error}</li>
                            ))}
                        </ul>
                    </Notice>
                )}
                <form onSubmit={submit} className="space-y-4">
                    <Panel title={translate("Personal information")}>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {text(
                                "employee_code",
                                "Employee code",
                                "text",
                                true,
                            )}
                            {text("first_name", "First name", "text", true, {
                                maxLength: 50,
                            })}
                            {text("middle_name", "Middle name", "text", false, {
                                maxLength: 50,
                            })}
                            {text("last_name", "Last name", "text", true, {
                                maxLength: 50,
                            })}
                            {text(
                                "preferred_name",
                                "Preferred name",
                                "text",
                                false,
                                { maxLength: 50 },
                            )}
                            {text("dob", "Date of birth", "date")}
                            <Field label={translate("Gender")}>
                                <Select
                                    blank={translate("Select Gender")}
                                    options={[{value: "Male", label: translate("Male", undefined, 'status')}, {value: "Female", label: translate("Female", undefined, 'status')}, {value: "Other", label: translate("Other", undefined, 'status')}]}
                                    value={form.data.gender}
                                    onChange={(e) =>
                                        form.setData("gender", e.target.value)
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
                                false,
                                { maxLength: 100 },
                            )}
                            {text("phone", "Phone (11 digits)", "tel", true, {
                                pattern: "[0-9]{11}",
                                maxLength: 11,
                            })}
                        </div>
                    </Panel>
                    <Panel title={translate("Employment details")}>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {text("hire_date", "Hire date", "date", true)}
                            {text("end_date", "End date", "date")}
                            <Field label={translate("Department")}>
                                <Select
                                    required
                                    blank={translate("Select Department")}
                                    options={props.departments.map((d) => ({
                                        value: d.department_id,
                                        label: d.name,
                                    }))}
                                    value={form.data.department_id}
                                    onChange={(e) =>
                                        form.setData((data) => ({
                                            ...data,
                                            department_id: e.target.value,
                                            position_id: "",
                                        }))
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
                                    value={form.data.position_id}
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
                                        {translate("Employment type ·")}{" "}
                                        <Link
                                            className={linkClass}
                                            href="/shared/employee/contract-type"
                                        >
                                            {translate("Manage types")}</Link>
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
                                    blank={translate("Select Status")}
                                    options={props.statuses.map((s) => ({
                                        value: String(s.status_id),
                                        label: s.name,
                                    }))}
                                    value={form.data.status}
                                    onChange={(e) =>
                                        form.setData("status", e.target.value)
                                    }
                                />
                            </Field>
                        </div>
                    </Panel>
                    <Panel title={translate("Compensation")}>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {text(
                                "salary_currency",
                                "Currency",
                                "text",
                                false,
                                { maxLength: 3 },
                            )}
                            {text(
                                "salary_amount",
                                "Monthly salary",
                                "number",
                                false,
                                { step: "0.01", min: 0 },
                            )}
                        </div>
                    </Panel>
                    {props.canCreateAccount && (
                        <label className="flex items-start gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.create_account === "1"}
                                onChange={(e) =>
                                    form.setData(
                                        "create_account",
                                        e.target.checked ? "1" : "",
                                    )
                                }
                            />
                            <span>
                                <strong>{translate("Create a sign-in account")}</strong>
                                <br />
                                <small className="text-muted-foreground">
                                    {translate("With the Employee role. An invite is emailed to the personal email; without one, a one-time password is shown here. Add more roles later in Create account or Roles.")}</small>
                            </span>
                        </label>
                    )}
                    <Button disabled={form.processing}>{translate("Add employee")}</Button>
                </form>
            </div>
        </>
    );
}

AddEmployee.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
