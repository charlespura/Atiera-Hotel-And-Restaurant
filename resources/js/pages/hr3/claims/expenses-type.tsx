import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type ExpenseType = {
    expense_type_id: string;
    expense_name: string;
    description: string | null;
    is_active: number;
    max_amount: string | number | null;
    receipt_required: number;
    used: number;
};
type Props = {
    expenses: ExpenseType[];
    canEdit: boolean;
    editing: Partial<ExpenseType> | null;
};
const base = '/hr3/claims/expenses-type';

function TypeForm({ type }: { type: Partial<ExpenseType> }) {
    const form = useForm({
        action: 'save',
        expense_type_id: type.expense_type_id ?? '',
        expense_name: type.expense_name ?? '',
        description: type.description ?? '',
        max_amount: String(type.max_amount ?? ''),
        is_active: Number(type.is_active ?? 1) ? '1' : '',
        receipt_required: Number(type.receipt_required ?? 1) ? '1' : '',
    });
    return (
        <Card>
            <CardHeader>
                <CardTitle>
                    {type.expense_type_id
                        ? 'Edit expense type'
                        : 'Add expense type'}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(base);
                    }}
                >
                    <label className="block space-y-1 text-sm">
                        <span>Expense name</span>
                        <Input
                            required
                            maxLength={100}
                            value={form.data.expense_name}
                            onChange={(e) =>
                                form.setData('expense_name', e.target.value)
                            }
                        />
                    </label>
                    <label className="block space-y-1 text-sm">
                        <span>Description</span>
                        <textarea
                            className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                            rows={3}
                            maxLength={255}
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                        />
                    </label>
                    <label className="block space-y-1 text-sm">
                        <span>Maximum per expense (blank for no limit)</span>
                        <Input
                            type="number"
                            min="0"
                            step="0.01"
                            value={form.data.max_amount}
                            onChange={(e) =>
                                form.setData('max_amount', e.target.value)
                            }
                        />
                    </label>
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
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.receipt_required === '1'}
                            onChange={(e) =>
                                form.setData(
                                    'receipt_required',
                                    e.target.checked ? '1' : '',
                                )
                            }
                        />
                        Receipt required
                    </label>
                    {Object.entries(form.errors).map(([key, message]) => (
                        <p
                            key={key}
                            role="alert"
                            className="text-sm text-destructive"
                        >
                            {message}
                        </p>
                    ))}
                    <div className="flex items-center gap-4">
                        <Button disabled={form.processing}>
                            Save expense type
                        </Button>
                        <Link className="text-sm underline" href={base}>
                            Cancel
                        </Link>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}

function DeleteType({ type }: { type: ExpenseType }) {
    const form = useForm({
        action: 'delete',
        expense_type_id: type.expense_type_id,
    });
    const used = Number(type.used) > 0;
    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                if (
                    window.confirm(
                        used
                            ? `Switch off ${type.expense_name}? Existing claim records will keep it.`
                            : `Delete ${type.expense_name}?`,
                    )
                )
                    form.post(base, { preserveScroll: true });
            }}
        >
            <Button
                size="sm"
                variant={used ? 'outline' : 'destructive'}
                disabled={form.processing}
            >
                {used ? 'Switch off' : 'Delete'}
            </Button>
        </form>
    );
}

export default function ExpenseTypes({ expenses, canEdit, editing }: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string } }>()
        .props.flash;
    return (
        <>
            <Head title="Claim expense types" />
            <main className="space-y-6 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Claim expense types
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Set the expense limits and receipt requirements
                            checked when a claim is submitted.
                        </p>
                    </div>
                    {canEdit && (
                        <Button asChild>
                            <Link href={`${base}?edit=new`}>
                                Add expense type
                            </Link>
                        </Button>
                    )}
                </header>
                <nav className="flex flex-wrap gap-4 text-sm">
                    <a className="underline" href="/hr3/claims/claims.php">
                        File a claim
                    </a>
                    <a
                        className="underline"
                        href="/hr3/claims/view-assign-claim.php"
                    >
                        Claims to review / My claims
                    </a>
                </nav>
                {(flash?.success || flash?.danger) && (
                    <p
                        role={flash.danger ? 'alert' : 'status'}
                        className="rounded border p-3 text-sm"
                    >
                        {flash.danger || flash.success}
                    </p>
                )}
                {canEdit && editing !== null && (
                    <TypeForm
                        key={editing.expense_type_id ?? 'new'}
                        type={editing}
                    />
                )}
                <Card>
                    <CardHeader>
                        <CardTitle>Expense types</CardTitle>
                        {!canEdit && (
                            <p className="text-sm text-muted-foreground">
                                Only Finance or Admin can change expense types.
                            </p>
                        )}
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b">
                                        {[
                                            'Expense',
                                            'Description',
                                            'Maximum per expense',
                                            'Receipt',
                                            'Status',
                                            'Claim lines',
                                            ...(canEdit ? ['Actions'] : []),
                                        ].map((label) => (
                                            <th key={label} className="p-2">
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {expenses.map((type) => (
                                        <tr
                                            key={type.expense_type_id}
                                            className="border-b"
                                        >
                                            <td className="p-2 font-medium">
                                                {canEdit ? (
                                                    <Link
                                                        className="underline"
                                                        href={`${base}?edit=${type.expense_type_id}`}
                                                    >
                                                        {type.expense_name}
                                                    </Link>
                                                ) : (
                                                    type.expense_name
                                                )}
                                            </td>
                                            <td className="p-2">
                                                {type.description || '—'}
                                            </td>
                                            <td className="p-2">
                                                {type.max_amount === null
                                                    ? 'No limit'
                                                    : `₱${Number(type.max_amount).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`}
                                            </td>
                                            <td className="p-2">
                                                {Number(type.receipt_required)
                                                    ? 'Required'
                                                    : 'Optional'}
                                            </td>
                                            <td className="p-2">
                                                {Number(type.is_active)
                                                    ? 'Active'
                                                    : 'Inactive'}
                                            </td>
                                            <td className="p-2">{type.used}</td>
                                            {canEdit && (
                                                <td className="p-2">
                                                    <DeleteType type={type} />
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            {expenses.length === 0 && (
                                <p className="py-5 text-sm text-muted-foreground">
                                    No expense types yet.
                                </p>
                            )}
                        </div>
                    </CardContent>
                </Card>
                <p className="text-sm text-muted-foreground">
                    An expense type used in a claim is switched off instead of
                    deleted, preserving the claim history.
                </p>
            </main>
        </>
    );
}

ExpenseTypes.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
