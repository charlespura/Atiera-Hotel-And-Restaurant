import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import {
    DataTable,
    Field,
    FlashMessage,
    Panel,
    StatusBadge,
    linkClass, RowAction } from '@/components/erp';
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
                type.benefit_type_id ? translate("Edit :value1", { value1: type.name }) : translate("New benefit type")
            }
            actions={
                <Link className={linkClass} href={base}>
                    {translate("Close")}</Link>
            }
        >
            <form onSubmit={submit} className="space-y-4">
                <Field label={translate("Type name")} error={form.errors.name}>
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
                        {translate("This type is already used by plans, so its name is locked to preserve their records.")}</p>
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
                    {translate("Active (available for new plans)")}</label>
                <Button disabled={form.processing}>{translate("Save benefit type")}</Button>
            </form>
        </Panel>
    );
}

function remove(type: BenefitType) {
    if (window.confirm(translate("Remove :value1?", { value1: type.name }))) {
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
            <Head title={translate("Benefit types")} />
            <div className="space-y-4">
                <header>
                    <PageTitle title={translate("Benefit types")} fallback />
                    <p className="text-sm text-muted-foreground">
                        {translate("Used when HR creates a benefit plan.")}</p>
                </header>
                <FlashMessage />
                <div className="hr-split hr-split-form">
                    <DataTable
                        label={translate("Benefit types")}
                        rows={types}
                        rowKey={(type) => type.benefit_type_id}
                        empty={translate("No benefit types yet.")}
                        columns={[
                            {
                                label: translate("Type"),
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
                                label: translate("Status"),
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
                                label: translate("Plans"),
                                numeric: true,
                                cell: (type) => Number(type.used),
                            },
                            {
                                label: translate("Actions"),
                                cell: (type) => (
                                    <RowAction kind="delete"
                                        onClick={() => remove(type)} />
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
                        <Panel title={translate("How benefit types work")}>
                            <ol className="hr-timeline">
                                <li>
                                    {translate("Active types appear when HR creates a plan.")}</li>
                                <li>
                                    {translate("Types used by plans can be deactivated but not deleted or renamed.")}</li>
                                <li>
                                    {translate("Plan enrollments and payroll deductions continue to use their existing plans.")}</li>
                            </ol>
                            <Button asChild>
                                <Link href={`${base}?edit=new`}>
                                    {translate("+ New benefit type")}</Link>
                            </Button>
                        </Panel>
                    )}
                </div>
            </div>
        </>
    );
}

BenefitTypes.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
