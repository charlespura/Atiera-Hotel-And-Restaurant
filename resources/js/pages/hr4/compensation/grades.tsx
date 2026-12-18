import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { DataTable, Field, FlashMessage, Panel, StatusBadge, linkClass, selectClass, RowActionLink, FormModal } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Amount = number | string;
type Grade = {
    grade_id: string;
    code: string;
    name: string;
    min_salary: Amount;
    max_salary: Amount;
    positions: Amount;
    employees: Amount;
    outside: Amount;
};
type Position = {
    position_id: string;
    title: string;
    grade: string | null;
    department_name: string | null;
};
type Props = {
    grades: Grade[];
    positions: Position[];
    codes: string[];
    editing: Partial<Grade> | null;
};

const base = '/hr4/compensation/grades';
const peso = new Intl.NumberFormat('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});
const money = (amount: Amount) => '₱' + peso.format(Number(amount));

function GradeForm({ grade }: { grade: Partial<Grade> }) {
    const form = useForm({
        action: 'save',
        grade_id: grade.grade_id ?? '',
        code: grade.code ?? '',
        name: grade.name ?? '',
        min_salary: String(grade.min_salary ?? ''),
        max_salary: String(grade.max_salary ?? ''),
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    return (
        <Panel
            title={
                grade.grade_id
                    ? translate("Edit grade: :value1 · :value2", { value1: grade.code, value2: grade.name })
                    : translate("Add grade")
            }
            actions={
                <Link className={linkClass} href={base}>
                    {translate("Close")}</Link>
            }
        >
            <form onSubmit={submit} className="grid gap-4 md:grid-cols-2">
                <Field label={translate("Code")}>
                    <Input
                        required
                        maxLength={16}
                        placeholder={translate("SG-5")}
                        value={form.data.code}
                        onChange={(e) => form.setData('code', e.target.value)}
                    />
                </Field>
                <Field label={translate("Name")}>
                    <Input
                        required
                        maxLength={64}
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
                <Field label={translate("Minimum")}>
                    <Input
                        required
                        type="number"
                        step="0.01"
                        value={form.data.min_salary}
                        onChange={(e) =>
                            form.setData('min_salary', e.target.value)
                        }
                    />
                </Field>
                <Field label={translate("Maximum")}>
                    <Input
                        required
                        type="number"
                        step="0.01"
                        value={form.data.max_salary}
                        onChange={(e) =>
                            form.setData('max_salary', e.target.value)
                        }
                    />
                </Field>
                {form.errors.code && (
                    <p
                        role="alert"
                        className="text-sm text-destructive md:col-span-2"
                    >
                        {form.errors.code}
                    </p>
                )}
                <div className="md:col-span-2">
                    <Button disabled={form.processing}>{translate("Save")}</Button>
                </div>
            </form>
        </Panel>
    );
}

function assign(position: Position, grade: string) {
    router.post(
        base,
        { action: 'assign', position_id: position.position_id, grade },
        { preserveScroll: true },
    );
}

export default function SalaryGrades({
    grades,
    positions,
    codes,
    editing,
}: Props) {
    return (
        <>
            <Head title={translate("Salary grades")} />
            <div className="space-y-4">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <PageTitle title={translate("Salary grades")} fallback />
                        <p className="text-sm text-muted-foreground">
                            {translate("Monthly ranges; employees outside their range are flagged.")}</p>
                    </div>
                    <Button asChild>
                        <Link href={`${base}?edit=new`}>{translate("Add grade")}</Link>
                    </Button>
                </header>
                <FlashMessage />
                {editing !== null && (
                    <FormModal onClose={() => router.visit(base, { preserveScroll: true })}><GradeForm
                        key={editing.grade_id ?? 'new'}
                        grade={editing}
                    /></FormModal>
                )}
                <DataTable
                    label={translate("Salary grades")}
                    rows={grades}
                    rowKey={(grade) => grade.grade_id}
                    empty={translate("No salary grades yet.")}
                    columns={[
                        {
                            label: translate("Grade"),
                            cell: (grade) => (
                                <>
                                    <strong>{grade.code}</strong>  {translate("·")} {grade.name}
                                </>
                            ),
                        },
                        {
                            label: translate("Range"),
                            numeric: true,
                            cell: (grade) =>
                                `${money(grade.min_salary)} – ${money(grade.max_salary)}`,
                        },
                        {
                            label: translate("Positions"),
                            numeric: true,
                            cell: (grade) => Number(grade.positions),
                        },
                        {
                            label: translate("Employees"),
                            cell: (grade) => (
                                <>
                                    {Number(grade.employees)}
                                    {Number(grade.outside) > 0 && (
                                        <>
                                            {' '}
                                            {translate("·")} <StatusBadge status="Hold" />{' '}
                                            {Number(grade.outside)}  {translate("outside range")}</>
                                    )}
                                </>
                            ),
                        },
                        {
                            label: translate("Actions"),
                            cell: (grade) => (
                                <RowActionLink kind="edit" label={translate("Edit :value1", { value1: grade.code })} href={`${base}?edit=${grade.grade_id}`} />
                            ),
                        },
                    ]}
                />
                <h2 className="text-lg font-semibold">{translate("Position grades")}</h2>
                <DataTable
                    label={translate("Position grades")}
                    rows={positions}
                    rowKey={(position) => position.position_id}
                    empty={translate("No positions yet.")}
                    columns={[
                        {
                            label: translate("Position"),
                            cell: (position) => (
                                <>
                                    {position.title}{' '}
                                    <small className="text-muted-foreground">
                                        {position.department_name}
                                    </small>
                                </>
                            ),
                        },
                        {
                            label: translate("Grade"),
                            cell: (position) => (
                                <select
                                    aria-label={translate("Grade of :value1", { value1: position.title })}
                                    className={selectClass + ' max-w-48'}
                                    value={position.grade ?? ''}
                                    onChange={(e) =>
                                        assign(position, e.target.value)
                                    }
                                >
                                    <option value="">—</option>
                                    {codes.map((code) => (
                                        <option key={code} value={code}>
                                            {code}
                                        </option>
                                    ))}
                                </select>
                            ),
                        },
                    ]}
                />
            </div>
        </>
    );
}

SalaryGrades.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
