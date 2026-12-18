import { t as translate } from '@/lib/i18n';
import InputError from '@/components/input-error';
import { PageTitle } from '@/components/shell/page-title';
import { confirmBefore } from '@/components/shell/step-up-dialog';
import { Head, Link, router, useForm, usePage } from "@inertiajs/react";
import { useMemo, useState } from "react";
import type { FormEvent, ReactNode } from "react";
import { linkClass, Notice, Panel, Pills, Select } from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";

type Person = {
    id: string;
    name: string;
    code: string;
    dept: string;
    deptName: string;
    position: string;
    email: string;
    username: string;
    suggested: string[];
};
type Role = {
    id: string;
    name: string;
    description: string;
    needs2fa: boolean;
    blocked: string | null;
};
type Result = {
    name: string;
    username: string;
    email: string;
    roles: string[];
    method: "invite" | "otp";
    invite_url: string | null;
    password: string | null;
    emailed: boolean;
};
type Props = {
    mode: "single" | "bulk";
    scope: "all" | "department";
    people: Person[];
    departments: Record<string, string>;
    roles: Role[];
    employeeRoleId: string;
    shown: { results: Result[]; failures: string[] } | null;
    stepUpFresh: boolean;
    stepUpUrl: string;
    inviteHours: number;
    otpHours: number;
    bulkLimit: number;
};

const base = "/shared/user/create-user";
const chip =
    "inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-semibold whitespace-nowrap";
const warnChip = `${chip} border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300`;
const infoChip = `${chip} border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-300`;

function Step({
    n,
    title,
    hint,
    children,
}: {
    n: number;
    title: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <section
            className="rounded-xl border bg-card p-4"
            aria-labelledby={`step${n}`}
        >
            <div className="mb-3 flex items-start gap-3">
                <span className="grid size-7 flex-none place-items-center rounded-full bg-primary text-sm font-bold text-primary-foreground">
                    {n}
                </span>
                <div>
                    <h2 id={`step${n}`} className="font-semibold">
                        {title}
                    </h2>
                    {hint && (
                        <p className="text-sm text-muted-foreground">{hint}</p>
                    )}
                </div>
            </div>
            {children}
        </section>
    );
}

function copy(text: string) {
    void navigator.clipboard?.writeText(text);
}

function Results({
    shown,
    props,
}: {
    shown: NonNullable<Props["shown"]>;
    props: Props;
}) {
    return (
        <Panel
            title={
                shown.results.length === 1
                    ? translate("Account created")
                    : translate(":value1 accounts created", { value1: shown.results.length })
            }
            actions={
                <small className="text-xs text-muted-foreground">
                    {translate("One-time passwords are shown only now. Copy them before you leave this page.")}</small>
            }
        >
            <div className="divide-y">
                {shown.results.map((r) => (
                    <div
                        key={r.username}
                        className="flex flex-wrap items-center justify-between gap-3 py-3"
                    >
                        <div className="min-w-0 space-y-0.5 text-sm">
                            <div>
                                <strong>{r.name}</strong>{" "}
                                <span className={chip}>{r.username}</span>
                            </div>
                            <div className="text-muted-foreground">
                                {r.roles.join(", ")}
                            </div>
                            <div className="text-muted-foreground">
                                {r.method === "invite"
                                    ? r.emailed
                                        ? translate("Invite emailed to :value1. The link works for :value2 hours.", { value1: r.email, value2: props.inviteHours })
                                        : translate("The invite email could not be sent from this computer. Give them this link (valid :value1 hours):", { value1: props.inviteHours })
                                    : translate("Give this one-time password in person. It works for :value1 hours and must be changed at first sign-in.", { value1: props.otpHours })}
                            </div>
                            {r.method === "invite" &&
                                !r.emailed &&
                                r.invite_url && (
                                    <a
                                        className={`${linkClass} break-all`}
                                        href={r.invite_url}
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        {r.invite_url}
                                    </a>
                                )}
                        </div>
                        {r.method === "otp" && r.password ? (
                            <span className="flex items-center gap-2">
                                <code className="rounded bg-muted px-2 py-1 font-mono text-base select-all">
                                    {r.password}
                                </code>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => copy(r.password ?? "")}
                                >
                                    {translate("Copy")}</Button>
                            </span>
                        ) : !r.emailed && r.invite_url ? (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => copy(r.invite_url ?? "")}
                            >
                                {translate("Copy link")}</Button>
                        ) : (
                            <span
                                className={`${chip} border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300`}
                            >
                                {translate("Invite sent")}</span>
                        )}
                    </div>
                ))}
                {shown.failures.map((f) => (
                    <div key={f} className="py-2">
                        <Notice tone="danger">{f}</Notice>
                    </div>
                ))}
            </div>
        </Panel>
    );
}

function Filter({
    props,
    search,
    setSearch,
    dept,
    setDept,
}: {
    props: Props;
    search: string;
    setSearch: (v: string) => void;
    dept: string;
    setDept: (v: string) => void;
}) {
    return (
        <div className="mb-3 grid gap-2 sm:grid-cols-[1fr_auto]">
            <Input
                type="search"
                placeholder={translate("Search name or employee code…")}
                aria-label={translate("Search employees")}
                value={search}
                onChange={(e) => setSearch(e.target.value)}
            />
            <Select
                aria-label={translate("Department")}
                blank={translate("All departments")}
                options={Object.entries(props.departments).map(
                    ([value, label]) => ({ value, label }),
                )}
                value={dept}
                onChange={(e) => setDept(e.target.value)}
            />
        </div>
    );
}

function usePeople(people: Person[], search: string, dept: string) {
    return useMemo(() => {
        const q = search.trim().toLowerCase();
        return people.filter(
            (p) =>
                (!dept || p.dept === dept) &&
                (!q ||
                    `${p.name} ${p.code} ${p.position}`
                        .toLowerCase()
                        .includes(q)),
        );
    }, [people, search, dept]);
}

function RoleBox({
    role,
    checked,
    toggle,
}: {
    role: Role;
    checked: boolean;
    toggle: () => void;
}) {
    return (
        <label
            className={`flex items-start gap-2 rounded-lg border p-2.5 text-sm ${role.blocked ? "opacity-60" : "cursor-pointer hover:bg-muted/50"} ${checked ? "border-primary bg-primary/5" : ""}`}
            title={role.blocked ?? undefined}
        >
            <input
                type="checkbox"
                className="mt-0.5"
                checked={checked}
                disabled={Boolean(role.blocked)}
                onChange={toggle}
            />
            <span className="min-w-0">
                <span className="flex flex-wrap items-center gap-1.5">
                    <strong>{role.name}</strong>
                    {role.needs2fa && (
                        <span className={infoChip}>{translate("Needs 2FA")}</span>
                    )}
                </span>
                <small className="block text-muted-foreground">
                    {role.blocked || role.description}
                </small>
            </span>
        </label>
    );
}

function Confirm({ props, children }: { props: Props; children: ReactNode }) {
    return props.stepUpFresh ? (
        <>{children}</>
    ) : (
        <div className="space-y-2">
            <Button type="button" onClick={() => void confirmBefore('create a user account', () => router.reload())}>
                {translate("Confirm it’s you to continue")}
            </Button>
            <p className="text-xs text-muted-foreground">
                {translate("Creating accounts needs a fresh confirmation. Do it before you fill in the form; you come back to this page.")}</p>
        </div>
    );
}

function Single({ props }: { props: Props }) {
    const [search, setSearch] = useState("");
    const [dept, setDept] = useState("");
    const [allRoles, setAllRoles] = useState(false);
    const shownPeople = usePeople(props.people, search, dept);
    const form = useForm({
        action: "create",
        employee_id: "",
        username: "",
        email: "",
        role_ids: [] as string[],
        method: "invite" as "invite" | "otp",
    });
    const error = (form.errors as Record<string, string | undefined>).form;
    const person = props.people.find((p) => p.id === form.data.employee_id);
    const roleById = Object.fromEntries(props.roles.map((r) => [r.id, r]));
    const ticked = form.data.role_ids.map((id) => roleById[id]).filter(Boolean);
    const method = form.data.email.trim() === "" ? "otp" : form.data.method;

    function pick(p: Person) {
        form.setData({
            ...form.data,
            employee_id: p.id,
            username: p.username,
            email: p.email,
            // The best-matching suggestion plus Employee (legacy did the same).
            role_ids: Array.from(
                new Set(
                    [p.suggested[0], props.employeeRoleId].filter(
                        (id): id is string =>
                            Boolean(id) &&
                            props.roles.some((r) => r.id === id && !r.blocked),
                    ),
                ),
            ),
            method: p.email ? "invite" : "otp",
        });
    }
    function toggle(id: string) {
        form.setData(
            "role_ids",
            form.data.role_ids.includes(id)
                ? form.data.role_ids.filter((r) => r !== id)
                : [...form.data.role_ids, id],
        );
    }
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    const suggested = (person?.suggested ?? [])
        .map((id) => roleById[id])
        .filter(Boolean);

    return (
        <form
            onSubmit={submit}
            className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_320px]"
        >
            <div className="space-y-4">
                <Step
                    n={1}
                    title={translate("Who")}
                    hint="Employees without an account yet."
                >
                    <Filter
                        props={props}
                        search={search}
                        setSearch={setSearch}
                        dept={dept}
                        setDept={setDept}
                    />
                    <div
                        role="radiogroup"
                        aria-label={translate("Employee")}
                        className="max-h-80 space-y-1.5 overflow-y-auto pr-1"
                    >
                        {shownPeople.map((p) => (
                            <label
                                key={p.id}
                                className={`flex cursor-pointer items-center gap-3 rounded-lg border p-2.5 text-sm hover:bg-muted/50 ${form.data.employee_id === p.id ? "border-primary bg-primary/5" : ""}`}
                            >
                                <input
                                    type="radio"
                                    name="employee_id"
                                    required
                                    checked={form.data.employee_id === p.id}
                                    onChange={() => pick(p)}
                                />
                                <span className="min-w-0 flex-1">
                                    <strong>{p.name}</strong>
                                    <small className="block text-muted-foreground">
                                        {[
                                            p.code ? `#${p.code}` : "",
                                            p.position,
                                            p.deptName,
                                        ]
                                            .filter(Boolean)
                                            .join(" · ")}
                                    </small>
                                </span>
                                <span className="flex gap-1">
                                    {p.dept && (
                                        <span className={chip}>{p.dept}</span>
                                    )}
                                    {!p.email && (
                                        <span className={warnChip}>
                                            {translate("No email")}</span>
                                    )}
                                </span>
                            </label>
                        ))}
                        {shownPeople.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                {translate("No employee matches.")}</p>
                        )}
                    </div>
                    <InputError message={form.errors.employee_id} />
                </Step>
                <Step
                    n={2}
                    title={translate("Access")}
                    hint="Suggested from their department and position. Tick every role they need."
                >
                    {person ? (
                        <div className="grid gap-2 sm:grid-cols-2">
                            {suggested.map((r) => (
                                <RoleBox
                                    key={r.id}
                                    role={r}
                                    checked={form.data.role_ids.includes(r.id)}
                                    toggle={() => toggle(r.id)}
                                />
                            ))}
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            {translate("Choose an employee first.")}</p>
                    )}
                    <button
                        type="button"
                        className="mt-3 text-sm font-medium text-primary hover:underline"
                        aria-expanded={allRoles}
                        onClick={() => setAllRoles(!allRoles)}
                    >
                        {allRoles ? translate("Hide all roles") : translate("Show all roles")}
                    </button>
                    {allRoles && (
                        <div className="mt-2 grid gap-2 sm:grid-cols-2">
                            {props.roles.map((r) => (
                                <RoleBox
                                    key={r.id}
                                    role={r}
                                    checked={form.data.role_ids.includes(r.id)}
                                    toggle={() => toggle(r.id)}
                                />
                            ))}
                        </div>
                    )}
                    <InputError message={form.errors.role_ids} />
                </Step>
                <Step
                    n={3}
                    title={translate("Sign-in")}
                    hint="Nobody types a password for them."
                >
                    <div className="grid gap-3 sm:grid-cols-2">
                        <label className="space-y-1 text-sm">
                            <span className="font-medium">{translate("Username")}</span>
                            <Input
                                required
                                maxLength={32}
                                pattern="[a-z0-9][a-z0-9._\-]{2,31}"
                                autoComplete="off"
                                value={form.data.username}
                                onChange={(e) =>
                                    form.setData("username", e.target.value)
                                }
                            />
                            <InputError message={form.errors.username} />
                        </label>
                        <label className="space-y-1 text-sm">
                            <span className="font-medium">{translate("Email")}</span>
                            <Input
                                type="email"
                                maxLength={254}
                                autoComplete="off"
                                placeholder={translate("No email: a one-time password instead")}
                                value={form.data.email}
                                onChange={(e) =>
                                    form.setData("email", e.target.value)
                                }
                            />
                            <InputError message={form.errors.email} />
                        </label>
                    </div>
                    <div className="mt-3 grid gap-2 sm:grid-cols-2">
                        {(
                            [
                                [
                                    "invite",
                                    "Email an invite (recommended)",
                                    `They get a link to set their own password. It works once, for ${props.inviteHours} hours.`,
                                ],
                                [
                                    "otp",
                                    "Give a one-time password",
                                    `Shown to you once, handed over in person. Works for ${props.otpHours} hours; they must change it at first sign-in.`,
                                ],
                            ] as const
                        ).map(([value, title, hint]) => (
                            <label
                                key={value}
                                className={`flex items-start gap-2 rounded-lg border p-2.5 text-sm ${method === value ? "border-primary bg-primary/5" : ""} ${value === "invite" && !form.data.email.trim() ? "opacity-60" : "cursor-pointer"}`}
                            >
                                <input
                                    type="radio"
                                    name="method"
                                    className="mt-0.5"
                                    disabled={
                                        value === "invite" &&
                                        !form.data.email.trim()
                                    }
                                    checked={method === value}
                                    onChange={() =>
                                        form.setData("method", value)
                                    }
                                />
                                <span>
                                    <strong>{title}</strong>
                                    <small className="block text-muted-foreground">
                                        {hint}
                                    </small>
                                </span>
                            </label>
                        ))}
                    </div>
                </Step>
            </div>
            <aside className="space-y-3 rounded-xl border bg-card p-4 lg:sticky lg:top-4">
                <div className="flex items-center gap-3">
                    <span className="grid size-7 place-items-center rounded-full bg-primary text-sm font-bold text-primary-foreground">
                        4
                    </span>
                    <h2 className="font-semibold">{translate("Review")}</h2>
                </div>
                <dl className="space-y-2 text-sm">
                    {(
                        [
                            ["Person", person?.name],
                            [
                                "Department",
                                person
                                    ? [person.dept, person.deptName]
                                          .filter(Boolean)
                                          .join(" · ")
                                    : "",
                            ],
                            ["Roles", ticked.map((r) => r.name).join(", ")],
                            [
                                "Sign-in",
                                person
                                    ? `${form.data.username} · ${method === "otp" ? "one-time password" : `invite to ${form.data.email}`}`
                                    : "",
                            ],
                        ] as const
                    ).map(([label, value]) => (
                        <div key={label}>
                            <dt className="text-xs text-muted-foreground">
                                {label}
                            </dt>
                            <dd
                                className={
                                    value
                                        ? "font-medium"
                                        : "text-muted-foreground italic"
                                }
                            >
                                {value || translate("Not chosen")}
                            </dd>
                        </div>
                    ))}
                </dl>
                {ticked.some((r) => r.needs2fa) && (
                    <Notice tone="info">
                        {translate("A role you ticked needs an authenticator app. They will be asked to set it up at first sign-in.")}</Notice>
                )}
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                <Confirm props={props}>
                    <Button
                        type="submit"
                        className="w-full"
                        disabled={form.processing || !person}
                    >
                        {translate("Create account")}</Button>
                </Confirm>
                <p className="text-xs text-muted-foreground">
                    {translate("Their department head is notified, and it is recorded in the audit trail.")}</p>
            </aside>
        </form>
    );
}

function Bulk({ props }: { props: Props }) {
    const [search, setSearch] = useState("");
    const [dept, setDept] = useState("");
    const shownPeople = usePeople(props.people, search, dept);
    const form = useForm({
        action: "bulk",
        employee_ids: [] as string[],
        role_ids: props.employeeRoleId
            ? [props.employeeRoleId]
            : ([] as string[]),
        method: "invite" as "invite" | "otp",
    });
    const error = (form.errors as Record<string, string | undefined>).form;
    const picked = new Set(form.data.employee_ids);
    const allShown =
        shownPeople.length > 0 && shownPeople.every((p) => picked.has(p.id));
    const noEmail = props.people.filter(
        (p) => picked.has(p.id) && !p.email,
    ).length;

    function togglePerson(id: string) {
        form.setData(
            "employee_ids",
            picked.has(id)
                ? form.data.employee_ids.filter((e) => e !== id)
                : [...form.data.employee_ids, id],
        );
    }
    function toggleAll() {
        const ids = shownPeople.map((p) => p.id);
        form.setData(
            "employee_ids",
            allShown
                ? form.data.employee_ids.filter((id) => !ids.includes(id))
                : Array.from(new Set([...form.data.employee_ids, ...ids])),
        );
    }
    function toggleRole(id: string) {
        form.setData(
            "role_ids",
            form.data.role_ids.includes(id)
                ? form.data.role_ids.filter((r) => r !== id)
                : [...form.data.role_ids, id],
        );
    }
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }

    return (
        <form
            onSubmit={submit}
            className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_320px]"
        >
            <div className="space-y-4">
                <Step
                    n={1}
                    title={translate("Who")}
                    hint="Tick the employees. Usernames are made from their names."
                >
                    <Filter
                        props={props}
                        search={search}
                        setSearch={setSearch}
                        dept={dept}
                        setDept={setDept}
                    />
                    <div className="max-h-96 overflow-auto rounded-lg border">
                        <table className="ui-table w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                            <thead className="border-b bg-muted/40">
                                <tr>
                                    <th>
                                        <input
                                            type="checkbox"
                                            aria-label={translate("Tick every employee shown")}
                                            checked={allShown}
                                            onChange={toggleAll}
                                        />
                                    </th>
                                    <th>{translate("Employee")}</th>
                                    <th>{translate("Department · position")}</th>
                                    <th>{translate("Sign-in")}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {shownPeople.map((p) => (
                                    <tr
                                        key={p.id}
                                        className="border-b last:border-0"
                                    >
                                        <td>
                                            <input
                                                type="checkbox"
                                                aria-label={p.name}
                                                checked={picked.has(p.id)}
                                                onChange={() =>
                                                    togglePerson(p.id)
                                                }
                                            />
                                        </td>
                                        <td>
                                            <strong>{p.name}</strong>
                                            <small className="block text-muted-foreground">
                                                {p.username}
                                            </small>
                                        </td>
                                        <td>
                                            {[p.dept, p.position]
                                                .filter(Boolean)
                                                .join(" · ")}
                                        </td>
                                        <td>
                                            {p.email || (
                                                <span className={warnChip}>
                                                    {translate("No email: one-time password")}</span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {shownPeople.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={4}
                                            className="text-muted-foreground"
                                        >
                                            {translate("No employee matches.")}</td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <InputError message={form.errors.employee_ids} />
                </Step>
                <Step
                    n={2}
                    title={translate("Access")}
                    hint="The same roles for everyone ticked."
                >
                    <div className="grid gap-2 sm:grid-cols-2">
                        {props.roles.map((r) => (
                            <RoleBox
                                key={r.id}
                                role={r}
                                checked={form.data.role_ids.includes(r.id)}
                                toggle={() => toggleRole(r.id)}
                            />
                        ))}
                    </div>
                    <InputError message={form.errors.role_ids} />
                </Step>
            </div>
            <aside className="space-y-3 rounded-xl border bg-card p-4 lg:sticky lg:top-4">
                <h2 className="font-semibold">{translate("Sign-in and review")}</h2>
                <div className="space-y-2 text-sm">
                    {(
                        [
                            [
                                "invite",
                                "Email invites",
                                "To each personal email. People without one get a one-time password.",
                            ],
                            [
                                "otp",
                                "One-time passwords for everyone",
                                "Shown to you once, handed over in person.",
                            ],
                        ] as const
                    ).map(([value, title, hint]) => (
                        <label
                            key={value}
                            className={`flex cursor-pointer items-start gap-2 rounded-lg border p-2.5 ${form.data.method === value ? "border-primary bg-primary/5" : ""}`}
                        >
                            <input
                                type="radio"
                                name="method"
                                className="mt-0.5"
                                checked={form.data.method === value}
                                onChange={() => form.setData("method", value)}
                            />
                            <span>
                                <strong>{title}</strong>
                                <small className="block text-muted-foreground">
                                    {hint}
                                </small>
                            </span>
                        </label>
                    ))}
                </div>
                <p className="text-sm">
                    <strong>{picked.size}</strong>  {translate("employee")}{picked.size === 1 ? "" : "s"}  {translate("ticked")}{noEmail > 0 && form.data.method === "invite"
                        ? translate(" · :value1 without email get a one-time password", { value1: noEmail })
                        : ""}
                    .
                </p>
                {picked.size > props.bulkLimit && (
                    <Notice tone="danger">
                        {translate("Create at most")} {props.bulkLimit}  {translate("accounts at a time.")}</Notice>
                )}
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                <Confirm props={props}>
                    <Button
                        type="submit"
                        className="w-full"
                        disabled={
                            form.processing ||
                            picked.size === 0 ||
                            picked.size > props.bulkLimit ||
                            form.data.role_ids.length === 0
                        }
                    >
                        {translate("Create")} {picked.size || ""}  {translate("account")}{picked.size === 1 ? "" : "s"}
                    </Button>
                </Confirm>
            </aside>
        </form>
    );
}

export default function CreateUser(props: Props) {
    const { url } = usePage();
    return (
        <>
            <Head title={translate("Create account")} />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <PageTitle title={translate("Create account")} fallback />
                    <Link
                        className={linkClass}
                        href="/shared/user/user-profile"
                    >
                        {translate("User accounts")}</Link>
                </div>
                {props.shown && <Results shown={props.shown} props={props} />}
                <Pills
                    label={translate("Create accounts for")}
                    current={props.mode}
                    items={[
                        { value: "single", label: translate("One person"), href: base },
                        {
                            value: "bulk",
                            label: translate("Several people"),
                            href: `${base}?mode=bulk`,
                        },
                    ]}
                />
                {props.scope === "department" && (
                    <p className="text-sm text-muted-foreground">
                        {translate("Only employees of your department are listed.")}</p>
                )}
                {props.people.length === 0 ? (
                    <Panel>
                        <p className="text-sm text-muted-foreground">
                            {translate("Everyone")}{props.scope === "department"
                                ? translate(" in your department")
                                : ""}{" "}
                            {translate("already has an account. Add the employee first in")}{" "}
                            <a
                                className={linkClass}
                                href="/shared/employee/addemployee"
                            >
                                {translate("Add employee")}</a>
                            .
                        </p>
                    </Panel>
                ) : props.mode === "bulk" ? (
                    <Bulk key={url} props={props} />
                ) : (
                    <Single key={url} props={props} />
                )}
            </div>
        </>
    );
}

CreateUser.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
