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

type BenefitType = {
    benefit_type_id: string;
    name: string;
    is_active: number | string;
    used: number | string;
};
type Props = {
    types: BenefitType[];
    editing: Partial<BenefitType> | null;
    editingUsed: number;
};

const base = '/hr4/benefits/types';

function TypeForm({
    type,
    used,
}: {
    type: Partial<BenefitType>;
    used: number;
}) {
    const form = useForm({
        action: 'save',
        benefit_type_id: type.benefit_type_id ?? '',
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
                type.benefit_type_id ? `Edit ${type.name}` : 'New benefit type'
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
                        This type is already used by plans, so its name is
                        locked to preserve their records.
                    </p>
                )}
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
                    Active (available for new plans)
                </label>
                <Button disabled={form.processing}>Save benefit type</Button>
            </form>
        </Panel>
    );
}

function remove(type: BenefitType) {
    if (window.confirm(`Remove ${type.name}?`)) {
        router.post(
            base,
            { action: 'delete', benefit_type_id: type.benefit_type_id },
            { preserveScroll: true },
        );
    }
}

export default function BenefitTypes({ types, editing, editingUsed }: Props) {
    return (
        <>
            <Head title="Benefit types" />
            <main className="space-y-4 p-4 md:p-6">
                <header>
                    <h1 className="text-2xl font-semibold">Benefit types</h1>
                    <p className="text-sm text-muted-foreground">
                        Used when HR creates a benefit plan.
                    </p>
                </header>
                <FlashMessage />
                <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                    <DataTable
                        label="Benefit types"
                        rows={types}
                        rowKey={(type) => type.benefit_type_id}
                        empty="No benefit types yet."
                        columns={[
                            {
                                label: 'Type',
                                cell: (type) => (
                                    <Link
                                        className={linkClass}
                                        href={`${base}?edit=${type.benefit_type_id}`}
                                    >
                                        {type.name}
                                    </Link>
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
                                label: 'Plans',
                                numeric: true,
                                cell: (type) => Number(type.used),
                            },
                            {
                                label: 'Actions',
                                cell: (type) => (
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
                            key={editing.benefit_type_id ?? 'new'}
                            type={editing}
                            used={editingUsed}
                        />
                    ) : (
                        <Panel title="How benefit types work">
                            <ol className="list-decimal space-y-1 pl-5 text-sm">
                                <li>
                                    Active types appear when HR creates a plan.
                                </li>
                                <li>
                                    Types used by plans can be deactivated but
                                    not deleted or renamed.
                                </li>
                                <li>
                                    Plan enrollments and payroll deductions
                                    continue to use their existing plans.
                                </li>
                            </ol>
                            <Button asChild>
                                <Link href={`${base}?edit=new`}>
                                    + New benefit type
                                </Link>
                            </Button>
                        </Panel>
                    )}
                </div>
            </main>
        </>
    );
}

BenefitTypes.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
