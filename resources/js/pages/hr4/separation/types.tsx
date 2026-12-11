import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import {
    DataTable,
    Field,
    FlashMessage,
    Panel,
    StatusBadge,
    linkClass,
} from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type SeparationType = {
    separation_type_id: string;
    name: string;
    is_active: number | string;
    used: number | string;
    system_key: string | null;
};
type Props = {
    types: SeparationType[];
    editing: Partial<SeparationType> | null;
    editingUsed: number;
};

const base = '/hr4/separation/types';

function TypeForm({
    type,
    used,
}: {
    type: Partial<SeparationType>;
    used: number;
}) {
    const form = useForm({
        action: 'save',
        separation_type_id: type.separation_type_id ?? '',
        name: type.name ?? '',
        is_active: Number(type.is_active ?? 1) ? '1' : '',
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    return (
        <Panel
            title={
                type.separation_type_id
                    ? `Edit ${type.name}`
                    : 'New separation type'
            }
            actions={
                <Link className={linkClass} href={base}>
                    Close
                </Link>
            }
        >
            <form onSubmit={submit} className="space-y-4">
                <Field label="Type name" error={form.errors.name}>
                    <Input
                        required
                        maxLength={100}
                        readOnly={used > 0}
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
                {used > 0 && (
                    <p className="text-sm text-muted-foreground">
                        This type is already in use, so its name is locked to
                        preserve the history.
                    </p>
                )}
                {type.system_key ? (
                    <p className="text-sm text-muted-foreground">
                        Required by the employee resignation or probation
                        workflow; it must stay active.
                    </p>
                ) : (
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.is_active === '1'}
                            onChange={(e) =>
                                form.setData(
                                    'is_active',
                                    e.target.checked ? '1' : '',
                                )
                            }
                        />
                        Active
                    </label>
                )}
                <Button disabled={form.processing}>Save separation type</Button>
            </form>
        </Panel>
    );
}

function remove(type: SeparationType) {
    if (window.confirm(`Remove ${type.name}?`)) {
        router.post(
            base,
            { action: 'delete', separation_type_id: type.separation_type_id },
            { preserveScroll: true },
        );
    }
}

export default function SeparationTypes({
    types,
    editing,
    editingUsed,
}: Props) {
    return (
        <>
            <Head title="Separation types" />
            <main className="space-y-4 p-4 md:p-6">
                <header>
                    <h1 className="text-2xl font-semibold">Separation types</h1>
                    <p className="text-sm text-muted-foreground">
                        Used when HR records an employee separation.
                    </p>
                </header>
                <FlashMessage />
                <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                    <DataTable
                        label="Separation types"
                        rows={types}
                        rowKey={(type) => type.separation_type_id}
                        empty="No separation types yet."
                        columns={[
                            {
                                label: 'Type',
                                cell: (type) => (
                                    <>
                                        <Link
                                            className={linkClass}
                                            href={`${base}?edit=${type.separation_type_id}`}
                                        >
                                            {type.name}
                                        </Link>
                                        {type.system_key && (
                                            <span className="block text-xs text-muted-foreground">
                                                Required by workflow
                                            </span>
                                        )}
                                    </>
                                ),
                            },
                            {
                                label: 'Status',
                                cell: (type) => (
                                    <StatusBadge
                                        status={
                                            Number(type.is_active)
                                                ? 'Active'
                                                : 'Inactive'
                                        }
                                    />
                                ),
                            },
                            {
                                label: 'Records',
                                numeric: true,
                                cell: (type) => Number(type.used),
                            },
                            {
                                label: 'Actions',
                                cell: (type) =>
                                    type.system_key ? null : (
                                        <Button
                                            size="sm"
                                            variant="destructive"
                                            onClick={() => remove(type)}
                                        >
                                            Delete
                                        </Button>
                                    ),
                            },
                        ]}
                    />
                    {editing !== null ? (
                        <TypeForm
                            key={editing.separation_type_id ?? 'new'}
                            type={editing}
                            used={editingUsed}
                        />
                    ) : (
                        <Panel title="How separation types work">
                            <ol className="list-decimal space-y-1 pl-5 text-sm">
                                <li>
                                    Active types appear on the HR separation
                                    form.
                                </li>
                                <li>
                                    Types used by records can be deactivated but
                                    cannot be renamed or deleted.
                                </li>
                                <li>
                                    Resignation and End of Contract stay active
                                    for Self-Service and probation workflows.
                                </li>
                            </ol>
                            <Button asChild>
                                <Link href={`${base}?edit=new`}>
                                    + New separation type
                                </Link>
                            </Button>
                        </Panel>
                    )}
                </div>
            </main>
        </>
    );
}

SeparationTypes.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
