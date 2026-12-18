import PersonalData, { type PersonalDataProps } from "./personal-data";
import { t as translate } from '@/lib/i18n';
import { Head, useForm } from "@inertiajs/react";
import { Clock, Lock, Pencil, Send } from "lucide-react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import { Field, linkClass, Notice, Panel, Select } from "@/components/erp";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";
import { date } from "@/lib/format";

type RequestField =
    | "phone"
    | "personal_email"
    | "preferred_name"
    | "emergency_contact_name"
    | "emergency_contact_relation"
    | "emergency_contact_phone";
type Props = PersonalDataProps & {
    account: {
        username: string;
        email: string;
        verified: boolean;
        created_at: string | null;
        roles: string;
        phone: string;
        address: string;
        timezone: string;
        locale: string;
    };
    employee: {
        id: string;
        code: string;
        position: string;
        department: string;
        contract: string;
        status: string;
        dob: string | null;
        age: number | null;
        gender: string;
        hire_date: string | null;
        tenure: string;
        end_date: string | null;
        salary: string;
        details: Record<RequestField, string>;
    } | null;
    fullName: string;
    displayName: string;
    initials: string;
    displayRole: string;
    photoUrl: string | null;
    pending: Partial<Record<RequestField, string>>;
    dateProblems: string[];
    canRequest: boolean;
    canEditEmployee: boolean;
    canManageAccount: boolean;
    requestLabels: Record<RequestField, string>;
    locales: Record<string, string>;
    timezones: string[];
};

const base = "/shared/user/profile";
const chip =
    "inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap";

function Row({
    label,
    value,
    action,
    note,
}: {
    label: string;
    value: string | null | undefined;
    action?: ReactNode;
    note?: ReactNode;
}) {
    return (
        <div className="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-4 gap-y-1 border-t py-2.5 text-sm first:border-t-0 sm:grid-cols-[minmax(120px,38%)_minmax(0,1fr)_auto]">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="col-span-2 row-start-2 flex min-w-0 flex-col gap-0.5 break-words sm:col-span-1 sm:row-start-auto">
                {value && value.trim() !== "" ? (
                    <span className="font-semibold">{value}</span>
                ) : (
                    <span className="text-muted-foreground italic">
                        {translate("Not set")}</span>
                )}
                {note}
            </dd>
            <div className="col-start-2 row-start-1 justify-self-end sm:col-start-auto sm:row-start-auto">
                {action}
            </div>
        </div>
    );
}

function Locked({ who }: { who: string }) {
    return (
        <span
            className="text-muted-foreground"
            title={translate("Only :value1 changes this", { value1: who })}
        >
            <Lock className="size-3.5" aria-hidden />
            <span className="sr-only">{translate("Only")} {who}  {translate("changes this")}</span>
        </span>
    );
}

const actionClass =
    "inline-flex items-center gap-1 text-xs font-semibold text-primary whitespace-nowrap hover:underline";

export default function Profile(props: Props) {
    const { account, employee } = props;
    const [mineOpen, setMineOpen] = useState(false);
    const [requestOpen, setRequestOpen] = useState(false);
    const [locked, setLocked] = useState(false);
    const [showSalary, setShowSalary] = useState(false);
    const [photoOpen, setPhotoOpen] = useState(false);

    const mine = useForm({
        action: "save_mine",
        address: account.address,
        timezone: account.timezone,
        locale: account.locale,
        phone: account.phone,
    });
    const ask = useForm({
        action: "request",
        field_name: "" as RequestField | "",
        new_value: "",
        reason: "",
    });
    const errors = mine.errors as Record<string, string | undefined>;
    const askErrors = ask.errors as Record<string, string | undefined>;

    function openMine() {
        mine.setData({
            action: "save_mine",
            address: account.address,
            timezone: account.timezone,
            locale: account.locale,
            phone: account.phone,
        });
        mine.clearErrors();
        setMineOpen(true);
    }
    function openRequest(field: RequestField | "") {
        ask.setData({
            action: "request",
            field_name: field,
            new_value: field && employee ? employee.details[field] : "",
            reason: "",
        });
        ask.clearErrors();
        setLocked(field !== "");
        setRequestOpen(true);
    }
    function saveMine(event: FormEvent) {
        event.preventDefault();
        mine.post(base, {
            preserveScroll: true,
            onSuccess: () => setMineOpen(false),
        });
    }
    function sendRequest(event: FormEvent) {
        event.preventDefault();
        ask.post(base, {
            preserveScroll: true,
            onSuccess: () => setRequestOpen(false),
        });
    }

    const edit = (
        <button type="button" className={actionClass} onClick={openMine}>
            <Pencil className="size-3.5" aria-hidden />
            {translate("Edit")}</button>
    );
    const request = (field: RequestField) => {
        if (!props.canRequest) {
            return null;
        }
        if (props.pending[field] !== undefined) {
            return (
                <span
                    className={`${chip} border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300`}
                    title={translate("Waiting for approval: :value1", { value1: props.pending[field] })}
                >
                    <Clock className="size-3.5" aria-hidden />
                    {translate("Pending")}</span>
            );
        }
        return (
            <button
                type="button"
                className={actionClass}
                onClick={() => openRequest(field)}
                aria-label={translate("Request a change to :value1", { value1: props.requestLabels[field].toLowerCase() })}
            >
                <Send className="size-3.5" aria-hidden />
                {translate("Request change")}</button>
        );
    };
    const pendingNote = (field: RequestField) =>
        props.pending[field] !== undefined ? (
            <small className="text-amber-700 dark:text-amber-400">
                {translate("Requested:")} {props.pending[field]}
            </small>
        ) : null;
    const hr = <Locked who="HR" />;
    const admin = <Locked who="a user admin" />;
    const pendingCount = Object.keys(props.pending).length;
    const employeeRecord = employee
        ? `/shared/employee/view-personal-details?id=${encodeURIComponent(employee.id)}`
        : "";

    return (
        <>
            <Head title={translate("My profile")} />
            <div className="space-y-5">
                <section
                    aria-label={translate("Profile summary")}
                    className="flex flex-wrap items-center gap-x-6 gap-y-5 rounded-xl border bg-card p-5"
                >
                    {props.photoUrl ? (
                        <button
                            type="button"
                            className="size-24 flex-none cursor-zoom-in overflow-hidden rounded-full border"
                            onClick={() => setPhotoOpen(true)}
                            aria-label={translate("View profile photo")}
                        >
                            <img
                                src={props.photoUrl}
                                alt=""
                                className="size-full object-cover"
                            />
                        </button>
                    ) : (
                        <div
                            aria-hidden
                            className="grid size-24 flex-none place-items-center rounded-full border bg-primary/10 text-3xl font-bold text-primary"
                        >
                            {props.initials}
                        </div>
                    )}
                    <div className="min-w-0 flex-[1_1_260px]">
                        <h1 className="text-2xl leading-tight font-bold">
                            {props.displayName}
                        </h1>
                        <p className="mt-1 mb-2.5 text-sm text-muted-foreground">
                            {employee
                                ? [
                                      employee.position,
                                      employee.department,
                                      employee.code ? `#${employee.code}` : "",
                                  ]
                                      .filter(Boolean)
                                      .join(" · ") ||
                                  translate("No employee record linked")
                                : translate("No employee record linked")}
                        </p>
                        <div className="flex flex-wrap gap-1.5">
                            <span
                                className={`${chip} border-transparent bg-primary/10 text-primary`}
                            >
                                {props.displayRole}
                            </span>
                            {employee?.status && (
                                <span className={chip}>{employee.status}</span>
                            )}
                            {account.verified ? (
                                <span
                                    className={`${chip} border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300`}
                                >
                                    {translate("Verified")}</span>
                            ) : (
                                <span
                                    className={`${chip} border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300`}
                                >
                                    {translate("Email not verified")}</span>
                            )}
                            {pendingCount > 0 && (
                                <span
                                    className={`${chip} border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300`}
                                >
                                    <Clock className="size-3.5" aria-hidden />
                                    {pendingCount}  {translate("waiting for approval")}</span>
                            )}
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button onClick={openMine}>
                            <Pencil aria-hidden />
                            {translate("Edit my details")}</Button>
                        {props.canRequest && (
                            <Button
                                variant="outline"
                                onClick={() => openRequest("")}
                            >
                                <Send aria-hidden />
                                {translate("Request a change")}</Button>
                        )}
                        {props.canEditEmployee && (
                            <Button asChild variant="outline">
                                <a href={employeeRecord}>
                                    {translate("Edit employee record")}</a>
                            </Button>
                        )}
                        {props.canManageAccount && (
                            <Button asChild variant="outline">
                                <a href="/shared/user/user-profile">
                                    {translate("Manage account")}</a>
                            </Button>
                        )}
                    </div>
                </section>

                {props.dateProblems.length > 0 && (
                    <Notice>
                        <strong>{translate("Your employee record has date mistakes:")}</strong>{" "}
                        {props.dateProblems.join(" ")}{" "}
                        {props.canEditEmployee ? (
                            <a className={linkClass} href={employeeRecord}>
                                {translate("Fix them in the employee record")}</a>
                        ) : (
                            "Ask HR to correct them."
                        )}
                    </Notice>
                )}

                <p className="flex flex-wrap gap-x-5 gap-y-1.5 text-xs text-muted-foreground">
                    <span className="inline-flex items-center gap-1">
                        <Pencil className="size-3.5" aria-hidden />
                        {translate("You can edit")}</span>
                    {props.canRequest && (
                        <span className="inline-flex items-center gap-1">
                            <Send className="size-3.5" aria-hidden />{translate("A manager approves the change")}</span>
                    )}
                    <span className="inline-flex items-center gap-1">
                        <Lock className="size-3.5" aria-hidden />
                        {translate("Only HR or a user admin changes it")}</span>
                </p>

                <div className="grid items-start gap-5 lg:grid-cols-2">
                    <Panel title={translate("Personal")}>
                        <dl>
                            <Row
                                label={translate("Full name")}
                                value={props.fullName}
                                action={hr}
                            />
                            {employee && (
                                <>
                                    <Row
                                        label={translate("Preferred name")}
                                        value={employee.details.preferred_name}
                                        action={request("preferred_name")}
                                        note={pendingNote("preferred_name")}
                                    />
                                    <Row
                                        label={translate("Date of birth")}
                                        value={
                                            employee.dob
                                                ? date(employee.dob) +
                                                  (employee.age !== null
                                                      ? ` · ${employee.age} yrs`
                                                      : "")
                                                : ""
                                        }
                                        action={hr}
                                    />
                                    <Row
                                        label={translate("Gender")}
                                        value={employee.gender}
                                        action={hr}
                                    />
                                </>
                            )}
                        </dl>
                    </Panel>
                    <Panel title={translate("Contact")}>
                        <dl>
                            {employee ? (
                                <>
                                    <Row
                                        label={translate("Mobile number")}
                                        value={employee.details.phone}
                                        action={request("phone")}
                                        note={pendingNote("phone")}
                                    />
                                    <Row
                                        label={translate("Personal email")}
                                        value={employee.details.personal_email}
                                        action={request("personal_email")}
                                        note={pendingNote("personal_email")}
                                    />
                                </>
                            ) : (
                                <Row
                                    label={translate("Phone")}
                                    value={account.phone}
                                    action={edit}
                                />
                            )}
                            <Row
                                label={translate("Address")}
                                value={account.address}
                                action={edit}
                            />
                            {employee && (
                                <>
                                    <Row
                                        label={translate("Emergency contact")}
                                        value={
                                            employee.details
                                                .emergency_contact_name
                                        }
                                        action={request(
                                            "emergency_contact_name",
                                        )}
                                        note={pendingNote(
                                            "emergency_contact_name",
                                        )}
                                    />
                                    <Row
                                        label={translate("Relationship")}
                                        value={
                                            employee.details
                                                .emergency_contact_relation
                                        }
                                        action={request(
                                            "emergency_contact_relation",
                                        )}
                                        note={pendingNote(
                                            "emergency_contact_relation",
                                        )}
                                    />
                                    <Row
                                        label={translate("Emergency number")}
                                        value={
                                            employee.details
                                                .emergency_contact_phone
                                        }
                                        action={request(
                                            "emergency_contact_phone",
                                        )}
                                        note={pendingNote(
                                            "emergency_contact_phone",
                                        )}
                                    />
                                </>
                            )}
                        </dl>
                    </Panel>
                    {employee && (
                        <Panel
                            title={translate("Employment")}
                            actions={
                                <small className="text-xs text-muted-foreground">
                                    {translate("Kept by HR")}</small>
                            }
                        >
                            <dl>
                                <Row
                                    label={translate("Employee code")}
                                    value={employee.code}
                                    action={hr}
                                />
                                <Row
                                    label={translate("Position")}
                                    value={employee.position}
                                    action={hr}
                                />
                                <Row
                                    label={translate("Department")}
                                    value={employee.department}
                                    action={hr}
                                />
                                <Row
                                    label={translate("Employment type")}
                                    value={employee.contract}
                                    action={hr}
                                />
                                <Row
                                    label={translate("Status")}
                                    value={employee.status}
                                    action={hr}
                                />
                                <Row
                                    label={translate("Hire date")}
                                    value={
                                        employee.hire_date
                                            ? date(employee.hire_date) +
                                              (employee.tenure
                                                  ? ` · ${employee.tenure}`
                                                  : "")
                                            : ""
                                    }
                                    action={hr}
                                />
                                {employee.end_date && (
                                    <Row
                                        label={translate("End date")}
                                        value={date(employee.end_date)}
                                        action={hr}
                                    />
                                )}
                                <div className="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-4 border-t py-2.5 text-sm sm:grid-cols-[minmax(120px,38%)_minmax(0,1fr)_auto]">
                                    <dt className="text-muted-foreground">
                                        {translate("Monthly salary")}</dt>
                                    <dd className="col-span-2 row-start-2 sm:col-span-1 sm:row-start-auto">
                                        {employee.salary ? (
                                            <span className="flex flex-wrap items-baseline gap-2">
                                                <button
                                                    type="button"
                                                    className="font-semibold text-primary"
                                                    aria-expanded={showSalary}
                                                    onClick={() =>
                                                        setShowSalary(
                                                            !showSalary,
                                                        )
                                                    }
                                                >
                                                    {showSalary
                                                        ? translate("Hide")
                                                        : translate("Show")}
                                                </button>
                                                {showSalary && (
                                                    <span className="font-semibold">
                                                        {employee.salary}
                                                    </span>
                                                )}
                                            </span>
                                        ) : (
                                            <span className="text-muted-foreground italic">
                                                {translate("Not set")}</span>
                                        )}
                                    </dd>
                                    <div className="col-start-2 row-start-1 justify-self-end sm:col-start-auto sm:row-start-auto">
                                        {hr}
                                    </div>
                                </div>
                            </dl>
                        </Panel>
                    )}
                    <Panel
                        title={translate("Account")}
                        actions={
                            <a
                                className={actionClass}
                                href="/shared/user/security.php"
                            >
                                {translate("Password & sign-in")}</a>
                        }
                    >
                        <dl>
                            <Row
                                label={translate("Username")}
                                value={account.username}
                                action={admin}
                            />
                            <Row
                                label={translate("Sign-in email")}
                                value={account.email}
                                action={admin}
                            />
                            <Row
                                label={translate("Roles")}
                                value={account.roles}
                                action={admin}
                            />
                            <Row
                                label={translate("Timezone")}
                                value={account.timezone}
                                action={edit}
                            />
                            <Row
                                label={translate("Language")}
                                value={
                                    props.locales[account.locale] ??
                                    account.locale
                                }
                                action={edit}
                            />
                            <Row
                                label={translate("Member since")}
                                value={
                                    account.created_at
                                        ? date(account.created_at)
                                        : ""
                                }
                            />
                        </dl>
                    </Panel>
                </div>
                <PersonalData today={props.today} dataSections={props.dataSections} history={props.history} />
            </div>

            <Dialog open={mineOpen} onOpenChange={setMineOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{translate("Edit my details")}</DialogTitle>
                    </DialogHeader>
                    {errors.mine && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.mine}
                        </p>
                    )}
                    <form className="space-y-3" onSubmit={saveMine}>
                        {!employee && (
                            <Field label={translate("Phone")}>
                                <Input
                                    type="tel"
                                    inputMode="numeric"
                                    maxLength={11}
                                    pattern="\d{11}"
                                    placeholder="09171234567"
                                    value={mine.data.phone}
                                    onChange={(e) =>
                                        mine.setData("phone", e.target.value)
                                    }
                                />
                            </Field>
                        )}
                        <Field label={translate("Address")}>
                            <textarea
                                className="hr-input min-h-20 w-full"
                                rows={3}
                                maxLength={500}
                                value={mine.data.address}
                                onChange={(e) =>
                                    mine.setData("address", e.target.value)
                                }
                            />
                        </Field>
                        <Field label={translate("Timezone")}>
                            <Select
                                required
                                options={props.timezones.map((zone) => ({
                                    value: zone,
                                    label: zone.replaceAll("_", " "),
                                }))}
                                value={mine.data.timezone}
                                onChange={(e) =>
                                    mine.setData("timezone", e.target.value)
                                }
                            />
                        </Field>
                        <Field label={translate("Language")}>
                            <Select
                                required
                                options={Object.entries(
                                    props.locales[mine.data.locale] ||
                                        !mine.data.locale
                                        ? props.locales
                                        : {
                                              ...props.locales,
                                              [mine.data.locale]:
                                                  mine.data.locale,
                                          },
                                ).map(([value, label]) => ({ value, label }))}
                                value={mine.data.locale}
                                onChange={(e) =>
                                    mine.setData("locale", e.target.value)
                                }
                            />
                        </Field>
                        {employee && (
                            <p className="text-sm text-muted-foreground">
                                {translate("Your mobile number, personal email, preferred name and emergency contact are changed through")}{" "}
                                <strong>{translate("Request a change")}</strong>{translate(", so a manager can check them.")}</p>
                        )}
                        <div className="flex justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setMineOpen(false)}
                            >
                                {translate("Cancel")}</Button>
                            <Button type="submit" disabled={mine.processing}>
                                {translate("Save")}</Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            {props.canRequest && (
                <Dialog open={requestOpen} onOpenChange={setRequestOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                {locked && ask.data.field_name
                                    ? translate("Request a change: :value1", { value1: props.requestLabels[ask.data.field_name] })
                                    : translate("Request a change")}
                            </DialogTitle>
                        </DialogHeader>
                        {askErrors.request && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {askErrors.request}
                            </p>
                        )}
                        <form className="space-y-3" onSubmit={sendRequest}>
                            <Field label={translate("Detail")}>
                                <Select
                                    required
                                    blank={translate("Choose…")}
                                    disabled={locked}
                                    options={Object.entries(
                                        props.requestLabels,
                                    ).map(([value, label]) => ({
                                        value,
                                        label,
                                    }))}
                                    value={ask.data.field_name}
                                    onChange={(e) =>
                                        ask.setData(
                                            "field_name",
                                            e.target.value as RequestField,
                                        )
                                    }
                                />
                            </Field>
                            <Field label={translate("New value")}>
                                <Input
                                    required
                                    maxLength={254}
                                    value={ask.data.new_value}
                                    onChange={(e) =>
                                        ask.setData("new_value", e.target.value)
                                    }
                                />
                            </Field>
                            <Field label={translate("Reason (optional)")}>
                                <Input
                                    maxLength={500}
                                    value={ask.data.reason}
                                    onChange={(e) =>
                                        ask.setData("reason", e.target.value)
                                    }
                                />
                            </Field>
                            <p className="text-sm text-muted-foreground">
                                {translate("A manager approves it before it changes. Track it in")}{" "}
                                <a
                                    className={linkClass}
                                    href="/hr2/ess/profile-requests"
                                >
                                    {translate("Profile requests")}</a>
                                .
                            </p>
                            <div className="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setRequestOpen(false)}
                                >
                                    {translate("Cancel")}</Button>
                                <Button type="submit" disabled={ask.processing}>
                                    {translate("Send request")}</Button>
                            </div>
                        </form>
                    </DialogContent>
                </Dialog>
            )}

            {props.photoUrl && (
                <Dialog open={photoOpen} onOpenChange={setPhotoOpen}>
                    <DialogContent className="max-w-fit">
                        <DialogHeader>
                            <DialogTitle>{translate("Profile photo")}</DialogTitle>
                        </DialogHeader>
                        <img
                            src={props.photoUrl}
                            alt={translate("Profile photo")}
                            className="mx-auto max-h-[80vh] max-w-[85vw] rounded"
                        />
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}

Profile.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
