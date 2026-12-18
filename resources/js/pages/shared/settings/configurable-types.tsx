import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { DataTable, Field, Panel, Select, StatusBadge } from '@/components/erp';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { departmentOf } from '@/components/shell/configuration-layout';
import AppLayout from '@/layouts/app-layout';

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

const iconButton = 'ui-action ui-action-icon';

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
        action: 'save',
        type_id: type?.type_id ?? '',
        name: type?.name ?? '',
        description: type?.description ?? '',
        behavior_key: type?.behavior_key ?? behaviors[0]?.[0] ?? '',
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
                    <DialogTitle>
                        {type ? translate("Edit type: :value1", { value1: type.name }) : translate("Add type")}
                    </DialogTitle>
                </DialogHeader>
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                <form className="space-y-3" onSubmit={submit}>
                    <Field label={translate("Type name")}>
                        <Input
                            required
                            maxLength={spec.maxLength}
                            readOnly={type?.system}
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                        />
                    </Field>
                    {spec.description && (
                        <Field label={translate("Description")}>
                            <textarea
                                className="hr-input min-h-16 w-full"
                                maxLength={255}
                                rows={3}
                                value={form.data.description}
                                onChange={(e) =>
                                    form.setData('description', e.target.value)
                                }
                            />
                        </Field>
                    )}
                    {spec.behaviors && (
                        <Field label={translate("Classification")}>
                            <Select
                                disabled={lockedBehavior}
                                options={behaviors.map(([value, label]) => ({
                                    value,
                                    label,
                                }))}
                                value={form.data.behavior_key}
                                onChange={(e) =>
                                    form.setData('behavior_key', e.target.value)
                                }
                            />
                        </Field>
                    )}
                    {type && type.used > 0 && !type.system && (
                        <p className="text-sm text-muted-foreground">
                            {translate("This type is in use. Renaming it updates the linked records, while its classification stays locked. You can also deactivate it for new records.")}</p>
                    )}
                    <Field label={translate("Display order")}>
                        <Input
                            type="number"
                            min={0}
                            max={9999}
                            value={form.data.sort_order}
                            onChange={(e) =>
                                form.setData('sort_order', e.target.value)
                            }
                        />
                    </Field>
                    {type?.system ? (
                        <p className="text-sm text-muted-foreground">
                            {translate("This built-in type is needed by a system workflow and stays active.")}</p>
                    ) : inactive ? (
                        <p className="text-sm text-muted-foreground">
                            {translate("This workflow is handled in Leave and cannot be offered as a shift request, so it stays inactive.")}</p>
                    ) : (
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.is_active}
                                onChange={(e) =>
                                    form.setData('is_active', e.target.checked)
                                }
                            />
                            {translate("Active (offered in new records)")}</label>
                    )}
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" onClick={close}>
                            {translate("Cancel")}</Button>
                        <Button type="submit" disabled={form.processing}>
                            {translate("Save type")}</Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function ConfigurableTypes(props: Props) {
    const { related } = props;
    const [status, setStatus] = useState('');
    const rows = props.types.filter(
        (t) => !status || t.is_active === (status === 'active'),
    );
    const [editing, setEditing] = useState<Type | null | 'new'>(null);
    const { spec } = props;
    function remove(type: Type) {
        const question =
            type.used > 0
                ? `${type.name} is used by ${type.used} record(s). Deactivate it instead of deleting?`
                : `Delete ${type.name}?`;
        if (window.confirm(question)) {
            router.post(
                props.paths[props.group],
                { group: props.group, action: 'remove', type_id: type.type_id },
                { preserveScroll: true },
            );
        }
    }
    const columns = [
        {
            label: translate("Type name"),
            cell: (t: Type) => (
                <>
                    <strong>{t.name}</strong>
                    {t.system && (
                        <small className="ml-1.5 text-muted-foreground">
                            {translate("Built in")}</small>
                    )}
                </>
            ),
        },
        ...(spec.description
            ? [
                  {
                      label: translate("Description"),
                      cell: (t: Type) => t.description || '—',
                  },
              ]
            : []),
        ...(spec.behaviors
            ? [
                  {
                      label: translate("Classification"),
                      cell: (t: Type) =>
                          (t.behavior_key &&
                              spec.behaviors?.[t.behavior_key]) ||
                          '—',
                  },
              ]
            : []),
        {
            label: translate("Status"),
            sort: (t: Type) => (t.is_active ? 'Active' : 'Inactive'),
            cell: (t: Type) => (
                <StatusBadge status={t.is_active ? 'Active' : 'Inactive'} />
            ),
        },
        { label: translate("Usage"), numeric: true, cell: (t: Type) => t.used },
        { label: translate("Sort order"), numeric: true, cell: (t: Type) => t.sort_order },
        {
            label: translate("Actions"),
            cell: (t: Type) => (
                <div className="flex gap-1.5">
                    <button
                        type="button"
                        className={`${iconButton} ui-action-edit`}
                        aria-label={translate("Edit :value1", { value1: t.name })}
                        title={translate("Edit :value1", { value1: t.name })}
                        onClick={() => setEditing(t)}
                    >
                        <Pencil className="size-4" />
                    </button>
                    {!t.system && (t.used === 0 || t.is_active) && (
                        // A type in use is deactivated instead: the confirmation says so before anything changes.
                        <button
                            type="button"
                            className={`${iconButton} ui-action-delete`}
                            aria-label={`${t.used > 0 ? 'Deactivate' : 'Delete'} ${t.name}`}
                            title={t.used > 0 ? translate("Deactivate") : translate("Delete")}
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
            <Head title={spec.label} />
            <PageTitle title={translate("Configurable Types")} fallback />
            <Panel
                title={spec.label}
                actions={
                    <Button onClick={() => setEditing('new')}>
                        <Plus className="size-4" />
                        {translate("Add type")}</Button>
                }
            >
                <DataTable
                    filters={
                        <select
                            className="hr-input"
                            aria-label={translate("Filter by status")}
                            value={status}
                            onChange={(e) => setStatus(e.target.value)}
                        >
                            <option value="">{translate("All statuses")}</option>
                            <option value="active">{translate("Active")}</option>
                            <option value="inactive">{translate("Inactive")}</option>
                        </select>
                    }
                    label={spec.label}
                    rows={rows}
                    rowKey={(t) => t.type_id}
                    empty={
                        props.types.length
                            ? translate("No matching types. Try changing your filters.")
                            : translate("Choose Add type to create the first option.")
                    }
                    columns={columns}
                />
            </Panel>
            {departmentOf(props.group).startsWith('HR3 ') &&
                related.length > 0 && (
                    <details className="rounded-xl border bg-card p-4 text-sm">
                        <summary className="cursor-pointer font-medium">
                            {translate("Related HR3 settings (")}{related.length})
                        </summary>
                        <nav
                            aria-label={translate("HR3 configuration pages")}
                            className="mt-3 flex flex-wrap gap-x-5 gap-y-2"
                        >
                            {related.map((r) => (
                                <a
                                    key={r.href}
                                    className="hr-link"
                                    href={r.href}
                                >
                                    {r.label}
                                </a>
                            ))}
                        </nav>
                    </details>
                )}
            {editing !== null && (
                <TypeDialog
                    key={editing === 'new' ? 'new' : editing.type_id}
                    props={props}
                    type={editing === 'new' ? null : editing}
                    close={() => setEditing(null)}
                />
            )}
        </>
    );
}

ConfigurableTypes.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
