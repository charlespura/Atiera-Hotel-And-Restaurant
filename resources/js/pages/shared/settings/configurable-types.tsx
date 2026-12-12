import { Head, router, useForm } from "@inertiajs/react";
import { Pencil, Trash2 } from "lucide-react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
    Panel,
    Pills,
    Select,
    StatusBadge,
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

type Type = {
    type_id: string;
    name: string;
    description: string;
    behavior_key: string | null;
    is_active: boolean;
    sort_order: number;
    system: boolean;
    used: number;
};
type Props = {
    group: string;
    groups: Record<string, string>;
    spec: {
        label: string;
        description: boolean;
        behaviors: Record<string, string> | null;
        inactiveBehaviors: string[];
        maxLength: number;
    };
    types: Type[];
    related: { href: string; label: string }[];
};

const base = "/shared/settings/configurable-types";
const iconButton =
    "inline-flex size-8 items-center justify-center rounded-md border hover:bg-muted";

function TypeDialog({
    props,
    type,
    close,
}: {
    props: Props;
    type: Type | null;
    close: () => void;
}) {
    const { spec } = props;
    // New options cannot pick a behaviour kept only by older types (half-day shift requests).
    const behaviors = spec.behaviors
        ? Object.entries(spec.behaviors).filter(
              ([key]) => type !== null || !spec.inactiveBehaviors.includes(key),
          )
        : [];
    const form = useForm({
        group: props.group,
        action: "save",
        type_id: type?.type_id ?? "",
        name: type?.name ?? "",
        description: type?.description ?? "",
        behavior_key: type?.behavior_key ?? behaviors[0]?.[0] ?? "",
        sort_order: String(type?.sort_order ?? 0),
        is_active: type ? type.is_active : true,
    });
    const error = (form.errors as Record<string, string | undefined>).type;
    const lockedBehavior = type !== null && (type.system || type.used > 0);
    const inactive = spec.inactiveBehaviors.includes(form.data.behavior_key);
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(`${base}?group=${encodeURIComponent(props.group)}`, {
            preserveScroll: true,
            onSuccess: close,
        });
    }
    return (
        <Dialog open onOpenChange={(open) => !open && close()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {type ? `Edit type: ${type.name}` : "Add type"}
                    </DialogTitle>
                </DialogHeader>
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                <form className="space-y-3" onSubmit={submit}>
                    <Field label="Type name">
                        <Input
                            required
                            maxLength={spec.maxLength}
                            readOnly={type?.system}
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData("name", e.target.value)
                            }
                        />
                    </Field>
                    {spec.description && (
                        <Field label="Description">
                            <textarea
                                className="min-h-16 w-full rounded-md border bg-background px-3 py-2 text-sm"
                                maxLength={255}
                                rows={3}
                                value={form.data.description}
                                onChange={(e) =>
                                    form.setData("description", e.target.value)
                                }
                            />
                        </Field>
                    )}
                    {spec.behaviors && (
                        <Field label="Classification">
                            <Select
                                disabled={lockedBehavior}
                                options={behaviors.map(([value, label]) => ({
                                    value,
                                    label,
                                }))}
                                value={form.data.behavior_key}
                                onChange={(e) =>
                                    form.setData("behavior_key", e.target.value)
                                }
                            />
                        </Field>
                    )}
                    {type && type.used > 0 && !type.system && (
                        <p className="text-sm text-muted-foreground">
                            This type is in use. Renaming it updates the linked
                            records, while its classification stays locked. You
                            can also deactivate it for new records.
                        </p>
                    )}
                    <Field label="Display order">
                        <Input
                            type="number"
                            min={0}
                            max={9999}
                            value={form.data.sort_order}
                            onChange={(e) =>
                                form.setData("sort_order", e.target.value)
                            }
                        />
                    </Field>
                    {type?.system ? (
                        <p className="text-sm text-muted-foreground">
                            This built-in type is needed by a system workflow
                            and stays active.
                        </p>
                    ) : inactive ? (
                        <p className="text-sm text-muted-foreground">
                            This workflow is handled in Leave and cannot be
                            offered as a shift request, so it stays inactive.
                        </p>
                    ) : (
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.is_active}
                                onChange={(e) =>
                                    form.setData("is_active", e.target.checked)
                                }
                            />
                            Active (offered in new records)
                        </label>
                    )}
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" onClick={close}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Save type
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function ConfigurableTypes(props: Props) {
    const [editing, setEditing] = useState<Type | null | "new">(null);
    const { spec } = props;
    function remove(type: Type) {
        const question =
            type.used > 0
                ? `${type.name} is used by ${type.used} record(s). Deactivate it instead of deleting?`
                : `Delete ${type.name}?`;
        if (window.confirm(question)) {
            router.post(
                `${base}?group=${encodeURIComponent(props.group)}`,
                { group: props.group, action: "remove", type_id: type.type_id },
                { preserveScroll: true },
            );
        }
    }
    const columns = [
        {
            label: "Option",
            cell: (t: Type) => (
                <>
                    <strong>{t.name}</strong>
                    {t.system && (
                        <small className="ml-1.5 text-muted-foreground">
                            Built in
                        </small>
                    )}
                </>
            ),
        },
        ...(spec.description
            ? [
                  {
                      label: "Description",
                      cell: (t: Type) => t.description || "—",
                  },
              ]
            : []),
        ...(spec.behaviors
            ? [
                  {
                      label: "Classification",
                      cell: (t: Type) =>
                          (t.behavior_key &&
                              spec.behaviors?.[t.behavior_key]) ||
                          "—",
                  },
              ]
            : []),
        {
            label: "Status",
            cell: (t: Type) => (
                <StatusBadge status={t.is_active ? "Active" : "Inactive"} />
            ),
        },
        { label: "Used records", numeric: true, cell: (t: Type) => t.used },
        { label: "Order", numeric: true, cell: (t: Type) => t.sort_order },
        {
            label: "Actions",
            cell: (t: Type) => (
                <div className="flex gap-1.5">
                    <button
                        type="button"
                        className={iconButton}
                        aria-label={`Edit ${t.name}`}
                        title={`Edit ${t.name}`}
                        onClick={() => setEditing(t)}
                    >
                        <Pencil className="size-4" />
                    </button>
                    {!t.system && (
                        <button
                            type="button"
                            className={`${iconButton} text-destructive`}
                            aria-label={`Remove ${t.name}`}
                            title={
                                t.used > 0
                                    ? "In use: it is deactivated and kept in history"
                                    : `Delete ${t.name}`
                            }
                            onClick={() => remove(t)}
                        >
                            <Trash2 className="size-4" />
                        </button>
                    )}
                </div>
            ),
        },
    ];
    return (
        <>
            <Head title="Configurable dropdown types" />
            <main className="space-y-4 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold">
                        Configurable dropdowns
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Add, edit, deactivate or remove business-defined
                        options.
                    </p>
                </div>
                <Pills
                    label="Dropdown type groups"
                    current={props.group}
                    items={Object.entries(props.groups).map(
                        ([value, label]) => ({
                            value,
                            label,
                            href: `${base}?group=${encodeURIComponent(value)}`,
                        }),
                    )}
                />
                {props.related.length > 0 && (
                    <Panel title="More HR3 settings · settings with pay, leave or workflow rules open their own HR3 editor">
                        <nav
                            aria-label="HR3 configuration pages"
                            className="flex flex-wrap gap-2"
                        >
                            {props.related.map((r) => (
                                <a
                                    key={r.href}
                                    href={r.href}
                                    className="rounded-full border px-3 py-1 text-sm hover:bg-muted"
                                >
                                    {r.label}
                                </a>
                            ))}
                        </nav>
                    </Panel>
                )}
                <Panel
                    title={spec.label}
                    actions={
                        <Button onClick={() => setEditing("new")}>
                            Add type
                        </Button>
                    }
                >
                    <DataTable
                        label={spec.label}
                        rows={props.types}
                        rowKey={(t) => t.type_id}
                        empty="No types are configured for this dropdown."
                        columns={columns}
                    />
                </Panel>
            </main>
            {editing !== null && (
                <TypeDialog
                    key={editing === "new" ? "new" : editing.type_id}
                    props={props}
                    type={editing === "new" ? null : editing}
                    close={() => setEditing(null)}
                />
            )}
        </>
    );
}

ConfigurableTypes.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
