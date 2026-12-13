import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from "@inertiajs/react";
import { KeyRound, Mail, Pencil, Power, PowerOff, Trash2 } from "lucide-react";
import { useMemo, useState } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
    Notice,
    Panel,
    Select,
    Stat,
    Stats,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";

type Row = {
    user_id: string;
    username: string;
    email: string;
    first_name: string;
    last_name: string;
    phone: string;
    address: string;
    timezone: string;
    locale: string;
    roles: string;
    photo: string | null;
    status: string;
    tone: "success" | "info" | "warning" | "danger" | "neutral";
    status_detail: string;
    active: boolean;
    can: {
        edit: boolean;
        invite: boolean;
        otp: boolean;
        toggle: boolean;
        delete: boolean;
    } | null;
    blocked: string | null;
};
type Props = {
    rows: Row[];
    totals: {
        employees: number;
        users: number;
        verified: number;
        pending_verification: number;
        active: number;
        inactive: number;
        recent: number;
    };
    canManage: boolean;
    canInvite: boolean;
    locales: Record<string, string>;
    timezones: string[];
    inviteHours: number;
    otpHours: number;
    oneTime: { username: string; password: string; hours: number } | null;
};

const base = "/shared/user/user-profile";
const tones: Record<Row["tone"], string> = {
    success:
        "border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300",
    info: "border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-300",
    warning:
        "border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300",
    danger: "border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-300",
    neutral: "border-border bg-muted text-muted-foreground",
};
const iconButton =
    "inline-flex size-8 items-center justify-center rounded-md border hover:bg-muted";

function act(row: Row, action: string, question?: string) {
    if (question && !window.confirm(question)) {
        return;
    }
    router.post(
        base,
        { action, user_id: row.user_id },
        { preserveScroll: true },
    );
}

function EditDialog({
    row,
    props,
    close,
}: {
    row: Row;
    props: Props;
    close: () => void;
}) {
    const form = useForm<{
        action: string;
        user_id: string;
        first_name: string;
        last_name: string;
        phone: string;
        address: string;
        timezone: string;
        locale: string;
        reference_image: File | null;
    }>({
        action: "update",
        user_id: row.user_id,
        first_name: row.first_name,
        last_name: row.last_name,
        phone: row.phone,
        address: row.address,
        timezone: row.timezone || "Asia/Manila",
        locale: row.locale || "fil_PH",
        reference_image: null,
    });
    const error = (form.errors as Record<string, string | undefined>).edit;
    const locales =
        form.data.locale && !props.locales[form.data.locale]
            ? { ...props.locales, [form.data.locale]: form.data.locale }
            : props.locales;
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: close,
        });
    }
    return (
        <Dialog open onOpenChange={(open) => !open && close()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Edit {row.username}</DialogTitle>
                </DialogHeader>
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                <form className="space-y-3" onSubmit={submit}>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="First name">
                            <Input
                                maxLength={100}
                                value={form.data.first_name}
                                onChange={(e) =>
                                    form.setData("first_name", e.target.value)
                                }
                            />
                        </Field>
                        <Field label="Last name">
                            <Input
                                maxLength={100}
                                value={form.data.last_name}
                                onChange={(e) =>
                                    form.setData("last_name", e.target.value)
                                }
                            />
                        </Field>
                    </div>
                    <Field label="Clock-in face photo (JPG, PNG or WebP, up to 5 MB; replaces the current one)">
                        <Input
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            onChange={(e) =>
                                form.setData(
                                    "reference_image",
                                    e.target.files?.[0] ?? null,
                                )
                            }
                        />
                    </Field>
                    <Field label="Phone (also updates the employee record)">
                        <Input
                            type="tel"
                            inputMode="numeric"
                            maxLength={11}
                            pattern="\d{11}"
                            placeholder="09171234567"
                            value={form.data.phone}
                            onChange={(e) =>
                                form.setData("phone", e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Address">
                        <textarea
                            className="min-h-16 w-full rounded-md border bg-background px-3 py-2 text-sm"
                            maxLength={500}
                            value={form.data.address}
                            onChange={(e) =>
                                form.setData("address", e.target.value)
                            }
                        />
                    </Field>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Timezone">
                            <Select
                                options={props.timezones.map((zone) => ({
                                    value: zone,
                                    label: zone.replaceAll("_", " "),
                                }))}
                                value={form.data.timezone}
                                onChange={(e) =>
                                    form.setData("timezone", e.target.value)
                                }
                            />
                        </Field>
                        <Field label="Language">
                            <Select
                                options={Object.entries(locales).map(
                                    ([value, label]) => ({ value, label }),
                                )}
                                value={form.data.locale}
                                onChange={(e) =>
                                    form.setData("locale", e.target.value)
                                }
                            />
                        </Field>
                    </div>
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" onClick={close}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Save
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function UserProfile(props: Props) {
    const [search, setSearch] = useState("");
    const [editing, setEditing] = useState<Row | null>(null);
    const [photo, setPhoto] = useState<string | null>(null);
    const t = props.totals;
    const rows = useMemo(() => {
        const words = search.toLowerCase().split(/\s+/).filter(Boolean);
        return props.rows.filter((r) => {
            const text = [
                r.user_id,
                r.username,
                r.email,
                r.first_name,
                r.last_name,
                r.phone,
                r.roles,
                r.status,
            ]
                .join(" ")
                .toLowerCase();
            return words.every((w) => text.includes(w));
        });
    }, [props.rows, search]);
    const percent = (n: number) =>
        t.users > 0 ? `${Math.round((n / t.users) * 1000) / 10}%` : "0%";

    return (
        <>
            <Head title="User accounts" />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <PageTitle title="User accounts" fallback />
                    {props.canInvite && (
                        <Button asChild>
                            <a href="/shared/user/create-user">
                                {props.canManage
                                    ? "Create account"
                                    : "Create account for my department"}
                            </a>
                        </Button>
                    )}
                </div>
                {props.oneTime && (
                    <Notice tone="info">
                        One-time password for{" "}
                        <strong>{props.oneTime.username}</strong>:{" "}
                        <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-base select-all">
                            {props.oneTime.password}
                        </code>{" "}
                        (shown only now; works {props.oneTime.hours} hours; they
                        must change it at first sign-in)
                    </Notice>
                )}
                <Stats>
                    <Stat
                        label="Employees"
                        value={t.employees.toLocaleString()}
                    />
                    <Stat
                        label="User accounts"
                        value={t.users.toLocaleString()}
                        detail={`${t.recent} added in the last 30 days`}
                    />
                    <Stat
                        label="Email verified"
                        value={t.verified.toLocaleString()}
                        detail={`${percent(t.verified)} verified · ${t.pending_verification} waiting`}
                    />
                    <Stat
                        label="Signed in (30 days)"
                        value={`${t.active} / ${t.inactive}`}
                        detail="Active / not signed in"
                    />
                </Stats>
                <Panel
                    title={`Accounts · ${props.rows.length}`}
                    actions={
                        <Input
                            className="w-64 max-w-full"
                            placeholder="Search name, email, role, status"
                            aria-label="Search accounts"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    }
                >
                    <DataTable
                        label="User accounts"
                        rows={rows}
                        rowKey={(r) => r.user_id}
                        empty="No accounts match."
                        columns={[
                            {
                                label: "Account",
                                cell: (r) => (
                                    <div className="flex items-center gap-3">
                                        {r.photo ? (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setPhoto(r.photo)
                                                }
                                                aria-label={`View ${r.username}'s photo`}
                                                className="size-10 flex-none cursor-zoom-in overflow-hidden rounded-full border"
                                            >
                                                <img
                                                    src={r.photo}
                                                    alt=""
                                                    loading="lazy"
                                                    className="size-full object-cover"
                                                />
                                            </button>
                                        ) : (
                                            <span
                                                aria-hidden
                                                className="grid size-10 flex-none place-items-center rounded-full border bg-muted text-xs text-muted-foreground"
                                            >
                                                {(
                                                    r.first_name[0] ??
                                                    r.username[0] ??
                                                    "?"
                                                ).toUpperCase()}
                                            </span>
                                        )}
                                        <div className="min-w-0">
                                            <div className="font-medium">
                                                {[r.first_name, r.last_name]
                                                    .filter(Boolean)
                                                    .join(" ") || r.username}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {r.username}
                                                {r.email ? ` · ${r.email}` : ""}
                                            </div>
                                        </div>
                                    </div>
                                ),
                            },
                            {
                                label: "Status",
                                cell: (r) => (
                                    <span
                                        title={r.status_detail}
                                        className={`inline-flex rounded-md border px-1.5 py-0.5 text-xs font-medium whitespace-nowrap ${tones[r.tone]}`}
                                    >
                                        {r.status}
                                    </span>
                                ),
                            },
                            { label: "Roles", cell: (r) => r.roles || "—" },
                            { label: "Phone", cell: (r) => r.phone || "—" },
                            {
                                label: "Timezone · language",
                                cell: (r) => (
                                    <small className="text-muted-foreground">
                                        {[
                                            r.timezone,
                                            props.locales[r.locale] ?? r.locale,
                                        ]
                                            .filter(Boolean)
                                            .join(" · ") || "—"}
                                    </small>
                                ),
                            },
                            {
                                label: "Actions",
                                cell: (r) =>
                                    !r.can ? (
                                        <span className="text-muted-foreground">
                                            View only
                                        </span>
                                    ) : !r.can.edit ? (
                                        <span
                                            className="text-muted-foreground"
                                            title={r.blocked ?? ""}
                                        >
                                            Super Admin only
                                        </span>
                                    ) : (
                                        <div className="flex gap-1.5">
                                            <button
                                                type="button"
                                                className={iconButton}
                                                title="Edit"
                                                aria-label={`Edit ${r.username}`}
                                                onClick={() => setEditing(r)}
                                            >
                                                <Pencil className="size-4" />
                                            </button>
                                            {r.can.invite && (
                                                <button
                                                    type="button"
                                                    className={iconButton}
                                                    title="Resend invite"
                                                    aria-label={`Resend invite to ${r.username}`}
                                                    onClick={() =>
                                                        act(r, "invite")
                                                    }
                                                >
                                                    <Mail className="size-4" />
                                                </button>
                                            )}
                                            {r.can.otp && r.active && (
                                                <button
                                                    type="button"
                                                    className={iconButton}
                                                    title="Give a one-time password"
                                                    aria-label={`Give ${r.username} a one-time password`}
                                                    onClick={() =>
                                                        act(
                                                            r,
                                                            "otp",
                                                            `Give ${r.username} a one-time password? Their current password stops working and they are signed out everywhere.`,
                                                        )
                                                    }
                                                >
                                                    <KeyRound className="size-4" />
                                                </button>
                                            )}
                                            {r.can.toggle &&
                                                (r.active ? (
                                                    <button
                                                        type="button"
                                                        className={iconButton}
                                                        title="Turn off"
                                                        aria-label={`Turn off ${r.username}`}
                                                        onClick={() =>
                                                            act(
                                                                r,
                                                                "disable",
                                                                `Turn off ${r.username}? They are signed out and cannot sign in or clock in until it is turned on again.`,
                                                            )
                                                        }
                                                    >
                                                        <PowerOff className="size-4" />
                                                    </button>
                                                ) : (
                                                    <button
                                                        type="button"
                                                        className={iconButton}
                                                        title="Turn on"
                                                        aria-label={`Turn on ${r.username}`}
                                                        onClick={() =>
                                                            act(r, "enable")
                                                        }
                                                    >
                                                        <Power className="size-4" />
                                                    </button>
                                                ))}
                                            {r.can.delete && (
                                                <button
                                                    type="button"
                                                    className={`${iconButton} text-destructive`}
                                                    title="Delete"
                                                    aria-label={`Delete ${r.username}`}
                                                    onClick={() =>
                                                        act(
                                                            r,
                                                            "delete",
                                                            `Delete the account ${r.username}? The employee record stays; only the sign-in account, its roles and profile are removed.`,
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="size-4" />
                                                </button>
                                            )}
                                        </div>
                                    ),
                            },
                        ]}
                    />
                </Panel>
            </div>
            {editing && (
                <EditDialog
                    row={editing}
                    props={props}
                    close={() => setEditing(null)}
                />
            )}
            {photo && (
                <Dialog open onOpenChange={(open) => !open && setPhoto(null)}>
                    <DialogContent className="max-w-fit">
                        <DialogHeader>
                            <DialogTitle>Face photo</DialogTitle>
                        </DialogHeader>
                        <img
                            src={photo}
                            alt="Face photo"
                            className="mx-auto max-h-[80vh] max-w-[85vw] rounded"
                        />
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}

UserProfile.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
