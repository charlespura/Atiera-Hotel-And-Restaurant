import { PageTitle } from "@/components/shell/page-title";
import { Head, Link, router, useForm } from "@inertiajs/react";
import { ChevronRight, Ellipsis, Pencil, Plus, Settings } from "lucide-react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import { DataTable, Field, Panel, Select, StatusBadge } from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { useShell } from "@/components/shell/types";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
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
    paths: Record<string, string>;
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

const iconButton = "ui-action ui-action-icon";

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
        form.post(props.paths[props.group], {
            preserveScroll: true,
            onSuccess: close,
        });
    }
    return (
        <Dialog open onOpenChange={(open) => !open && close()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{type ? `Edit type: ${type.name}` : "Add type"}</DialogTitle>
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
                            onChange={(e) => form.setData("name", e.target.value)}
                        />
                    </Field>
                    {spec.description && (
                        <Field label="Description">
                            <textarea
                                className="hr-input min-h-16 w-full"
                                maxLength={255}
                                rows={3}
                                value={form.data.description}
                                onChange={(e) => form.setData("description", e.target.value)}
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
                                onChange={(e) => form.setData("behavior_key", e.target.value)}
                            />
                        </Field>
                    )}
                    {type && type.used > 0 && !type.system && (
                        <p className="text-sm text-muted-foreground">
                            This type is in use. Renaming it updates the linked records, while its
                            classification stays locked. You can also deactivate it for new records.
                        </p>
                    )}
                    <Field label="Display order">
                        <Input
                            type="number"
                            min={0}
                            max={9999}
                            value={form.data.sort_order}
                            onChange={(e) => form.setData("sort_order", e.target.value)}
                        />
                    </Field>
                    {type?.system ? (
                        <p className="text-sm text-muted-foreground">
                            This built-in type is needed by a system workflow and stays active.
                        </p>
                    ) : inactive ? (
                        <p className="text-sm text-muted-foreground">
                            This workflow is handled in Leave and cannot be offered as a shift
                            request, so it stays inactive.
                        </p>
                    ) : (
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.is_active}
                                onChange={(e) => form.setData("is_active", e.target.checked)}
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

const departments = [
    ["HR1 · Talent Acquisition", ["appraisal_cycle", "recognition_badge"]],
    ["HR2 · Talent Development", ["competency_category"]],
    ["HR3 · Workforce", ["shift_request_type", "claim_event_type", "shift_status"]],
    ["ADM · Administrative", ["facility_type", "legal_type", "record_category", "visitor_id_type"]],
    ["CORE1 · Hotel", ["housekeeping_task", "lost_item_category"]],
    ["CORE2 · Restaurant", ["restaurant_category", "banquet_event_type"]],
    ["LOG1 · Logistics", ["supplier_category", "asset_category"]],
    ["LOG2 · Fleet", ["vehicle_type", "vehicle_fuel", "fleet_trip_type"]],
    ["FIN · Financials", ["customer_type"]],
] as const;

function departmentOf(key: string) {
    return departments.find(([, keys]) => keys.some((k) => k === key))?.[0] ?? "General";
}

function TypeNavigation({ group, groups, paths }: Pick<Props, "group" | "groups" | "paths">) {
    const [expanded, setExpanded] = useState<string | null>(departmentOf(group));
    const [query, setQuery] = useState("");
    const search = query.trim().toLowerCase();
    const allSections = [...departments.map(([name]) => name), "General"]
        .map((name) => ({
            name,
            entries: Object.entries(groups).filter(([key]) => departmentOf(key) === name),
        }))
        .filter((section) => section.entries.length);
    const sections = allSections
        .map(({ name, entries }) => ({
            name,
            entries: entries.filter(([, label]) =>
                (name + " " + label).toLowerCase().includes(search),
            ),
        }))
        .filter((section) => section.entries.length);
    return (
        <nav aria-label="Type groups" className="min-w-0">
            <select
                aria-label="Select type group"
                className="hr-input w-full xl:hidden"
                value={group}
                onChange={(event) => router.get(paths[event.target.value])}
            >
                {allSections.map(({ name, entries }) => (
                    <optgroup label={name} key={name}>
                        {entries.map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </optgroup>
                ))}
            </select>
            <div className="hidden rounded-xl border bg-card p-3 text-sm xl:block">
                <Input
                    type="search"
                    aria-label="Search type groups"
                    placeholder="Search types or modules"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    className="mb-2"
                />
                {!sections.length && (
                    <p className="p-2 text-muted-foreground">No matching types.</p>
                )}
                {sections.map(({ name, entries }) => {
                    const open = !!search || expanded === name;
                    return (
                        <div key={name}>
                            <button
                                type="button"
                                aria-expanded={open}
                                disabled={!!search}
                                onClick={() => setExpanded(open ? null : name)}
                                className="flex w-full items-center gap-1.5 rounded-md px-1 py-2.5 text-left font-medium hover:bg-muted"
                            >
                                <ChevronRight
                                    className={
                                        open ? "size-4 shrink-0 rotate-90" : "size-4 shrink-0"
                                    }
                                />
                                {name}
                                <span className="ml-auto text-xs text-muted-foreground">
                                    {entries.length}
                                </span>
                            </button>
                            {open &&
                                entries.map(([key, label]) => (
                                    <Link
                                        key={key}
                                        href={paths[key]}
                                        aria-current={key === group ? "page" : undefined}
                                        className="block rounded-md py-2 pr-2 pl-6 hover:bg-muted aria-[current=page]:bg-primary/10 aria-[current=page]:font-semibold aria-[current=page]:text-primary"
                                    >
                                        {label}
                                    </Link>
                                ))}
                        </div>
                    );
                })}
            </div>
        </nav>
    );
}

export default function ConfigurableTypes(props: Props) {
    const tabs = useShell()?.tabs ?? [];
    // The server filters related editors by permission. Keep workflow statuses out of generic CRUD.
    const statusPath = "/hr3/shift/status-type";
    const statusEditor = props.related.find(({ href }) => href === statusPath || href === statusPath + ".php");
    const related = props.related.filter((item) => item !== statusEditor);
    const [status, setStatus] = useState("");
    const rows = props.types.filter((t) => !status || t.is_active === (status === "active"));
    const [editing, setEditing] = useState<Type | null | "new">(null);
    const { spec } = props;
    function remove(type: Type) {
        const question =
            type.used > 0
                ? `${type.name} is used by ${type.used} record(s). Deactivate it instead of deleting?`
                : `Delete ${type.name}?`;
        if (window.confirm(question)) {
            router.post(
                props.paths[props.group],
                { group: props.group, action: "remove", type_id: type.type_id },
                { preserveScroll: true },
            );
        }
    }
    const columns = [
        {
            label: "Type name",
            cell: (t: Type) => (
                <>
                    <strong>{t.name}</strong>
                    {t.system && <small className="ml-1.5 text-muted-foreground">Built in</small>}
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
                          (t.behavior_key && spec.behaviors?.[t.behavior_key]) || "—",
                  },
              ]
            : []),
        {
            label: "Status",
            sort: (t: Type) => (t.is_active ? "Active" : "Inactive"),
            cell: (t: Type) => <StatusBadge status={t.is_active ? "Active" : "Inactive"} />,
        },
        { label: "Usage", numeric: true, cell: (t: Type) => t.used },
        { label: "Sort order", numeric: true, cell: (t: Type) => t.sort_order },
        {
            label: "Actions",
            cell: (t: Type) => (
                <div className="flex gap-1.5">
                    <button
                        type="button"
                        className={`${iconButton} ui-action-edit`}
                        aria-label={`Edit ${t.name}`}
                        title={`Edit ${t.name}`}
                        onClick={() => setEditing(t)}
                    >
                        <Pencil className="size-4" />
                    </button>
                    {!t.system && (t.used === 0 || t.is_active) && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <button
                                    type="button"
                                    className={iconButton}
                                    aria-label={`More actions for ${t.name}`}
                                >
                                    <Ellipsis className="size-4" />
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem onSelect={() => remove(t)}>
                                    {t.used > 0 ? "Deactivate" : "Delete"}
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                </div>
            ),
        },
    ];
    return (
        <>
            <Head title={spec.label} />
            <PageTitle title="Configurable Types" fallback />
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm text-muted-foreground">Manage dropdown options by module.</p>
                {tabs.length > 0 && (
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="outline" size="sm">
                                <Settings className="size-4" />
                                System settings
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="max-h-[70vh] overflow-y-auto">
                            {tabs.map((tab) => (
                                <DropdownMenuItem key={tab.href} asChild>
                                    {tab.external ? (
                                        <a href={tab.href} target="_blank" rel="noopener">
                                            {tab.label}
                                        </a>
                                    ) : (
                                        <Link href={tab.href}>{tab.label}</Link>
                                    )}
                                </DropdownMenuItem>
                            ))}
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>
            <div className="grid items-start gap-4 xl:grid-cols-[16rem_minmax(0,1fr)]">
                <TypeNavigation
                    key={props.group}
                    group={props.group}
                    groups={statusEditor ? { ...props.groups, shift_status: statusEditor.label } : props.groups}
                    paths={statusEditor ? { ...props.paths, shift_status: statusPath } : props.paths}
                />
                <div className="min-w-0 space-y-3">
                    <Panel
                        title={spec.label}
                        actions={
                            <Button onClick={() => setEditing("new")}>
                                <Plus className="size-4" />
                                Add type
                            </Button>
                        }
                    >
                        <DataTable
                            filters={
                                <select
                                    className="hr-input"
                                    aria-label="Filter by status"
                                    value={status}
                                    onChange={(e) => setStatus(e.target.value)}
                                >
                                    <option value="">All statuses</option>
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            }
                            label={spec.label}
                            rows={rows}
                            rowKey={(t) => t.type_id}
                            empty={
                                props.types.length
                                    ? "No matching types. Try changing your filters."
                                    : "Choose Add type to create the first option."
                            }
                            columns={columns}
                        />
                    </Panel>
                    {departmentOf(props.group).startsWith("HR3 ") && related.length > 0 && (
                        <details className="rounded-xl border bg-card p-4 text-sm">
                            <summary className="cursor-pointer font-medium">
                                Related HR3 settings ({related.length})
                            </summary>
                            <nav
                                aria-label="HR3 configuration pages"
                                className="mt-3 flex flex-wrap gap-x-5 gap-y-2"
                            >
                                {related.map((r) => (
                                    <a key={r.href} className="hr-link" href={r.href}>
                                        {r.label}
                                    </a>
                                ))}
                            </nav>
                        </details>
                    )}
                </div>
            </div>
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
