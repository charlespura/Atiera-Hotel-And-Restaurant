import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import {
    DataTable,
    Field,
    FlashMessage,
    Panel,
    StatusBadge,
    linkClass,
    selectClass,
} from '@/components/erp';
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
                    ? `Edit grade: ${grade.code} · ${grade.name}`
                    : 'Add grade'
            }
            actions={
                <Link className={linkClass} href={base}>
                    Close
                </Link>
            }
        >
            <form onSubmit={submit} className="grid gap-4 md:grid-cols-2">
                <Field label="Code">
                    <Input
                        required
                        maxLength={16}
                        placeholder="SG-5"
                        value={form.data.code}
                        onChange={(e) => form.setData('code', e.target.value)}
                    />
                </Field>
                <Field label="Name">
                    <Input
                        required
                        maxLength={64}
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
                <Field label="Minimum">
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
                <Field label="Maximum">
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
                    <Button disabled={form.processing}>Save</Button>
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
            <Head title="Salary grades" />
            <main className="space-y-4 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Salary grades
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Monthly ranges; employees outside their range are
                            flagged.
                        </p>
                    </div>
                    <Button asChild>
                        <Link href={`${base}?edit=new`}>Add grade</Link>
                    </Button>
                </header>
                <FlashMessage />
                {editing !== null && (
                    <GradeForm
                        key={editing.grade_id ?? 'new'}
                        grade={editing}
                    />
                )}
                <DataTable
                    label="Salary grades"
                    rows={grades}
                    rowKey={(grade) => grade.grade_id}
                    empty="No salary grades yet."
                    columns={[
                        {
                            label: 'Grade',
                            cell: (grade) => (
                                <>
                                    <strong>{grade.code}</strong> · {grade.name}
                                </>
                            ),
                        },
                        {
                            label: 'Range',
                            numeric: true,
                            cell: (grade) =>
                                `${money(grade.min_salary)} – ${money(grade.max_salary)}`,
                        },
                        {
                            label: 'Positions',
                            numeric: true,
                            cell: (grade) => Number(grade.positions),
                        },
                        {
                            label: 'Employees',
                            cell: (grade) => (
                                <>
                                    {Number(grade.employees)}
                                    {Number(grade.outside) > 0 && (
                                        <>
                                            {' '}
                                            · <StatusBadge status="Hold" />{' '}
                                            {Number(grade.outside)} outside
                                            range
                                        </>
                                    )}
                                </>
                            ),
                        },
                        {
                            label: 'Actions',
                            cell: (grade) => (
                                <Link
                                    className={linkClass}
                                    href={`${base}?edit=${grade.grade_id}`}
                                    aria-label={`Edit ${grade.code}`}
                                >
                                    Edit
                                </Link>
                            ),
                        },
                    ]}
                />
                <h2 className="text-lg font-semibold">Position grades</h2>
                <DataTable
                    label="Position grades"
                    rows={positions}
                    rowKey={(position) => position.position_id}
                    empty="No positions yet."
                    columns={[
                        {
                            label: 'Position',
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
                            label: 'Grade',
                            cell: (position) => (
                                <select
                                    aria-label={`Grade of ${position.title}`}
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
            </main>
        </>
    );
}

SalaryGrades.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
