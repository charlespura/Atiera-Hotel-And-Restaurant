import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type Row = Record<string, string | number | null>;
type Field = {
    name: string;
    label: string;
    type?:
        | 'text'
        | 'number'
        | 'password'
        | 'date'
        | 'file'
        | 'checkbox'
        | 'select'
        | 'textarea';
    value?: string;
    required?: boolean;
    options?: { value: string; label: string }[];
    max?: string;
    min?: string;
    maxLength?: number;
};
type Props = {
    locked: boolean;
    revealed: boolean;
    canManage: boolean;
    claim?: Row | null;
    editable?: boolean;
    actions?: string[];
    expenses?: Row[];
    attachments?: Row[];
    deciderNames?: Record<string, string>;
    myClaims?: Row[];
    events?: Row[];
    currencies?: Row[];
    expenseTypes?: Row[];
    people?: Row[];
    selfEmployeeId?: string;
    filingDays?: number;
    today?: string;
    earliestExpenseDate?: string;
};
const root = '/hr3/claims/';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';
const text = (value: Row[string] | undefined) =>
    value === null || value === undefined ? '—' : String(value);
const amount = (value: Row[string] | undefined) =>
    value === null || value === undefined
        ? '••••'
        : Number(value).toLocaleString('en-PH', {
              minimumFractionDigits: 2,
              maximumFractionDigits: 2,
          });
const options = (rows: Row[], value: string, label: string) =>
    rows.map((row) => ({
        value: String(row[value]),
        label: String(row[label]),
    }));

function Form({
    url,
    action,
    fields = [],
    hidden = {},
    label,
    confirm,
}: {
    url: string;
    action?: string;
    fields?: Field[];
    hidden?: Record<string, string>;
    label: string;
    confirm?: string;
}) {
    const initial: Record<string, string | File | null> = {
        ...hidden,
        ...(action ? { action } : {}),
    };
    for (const field of fields)
        initial[field.name] =
            field.type === 'file' ? null : (field.value ?? '');
    const form = useForm(initial);
    return (
        <form
            className="space-y-3"
            onSubmit={(event) => {
                event.preventDefault();
                if (confirm && !window.confirm(confirm)) return;
                form.post(url, {
                    preserveScroll: true,
                    onFinish: () => {
                        for (const field of fields)
                            if (field.type === 'password')
                                form.reset(field.name);
                    },
                });
            }}
        >
            {fields.map((field) => (
                <label key={field.name} className="block space-y-1 text-sm">
                    <span>{field.label}</span>
                    {field.type === 'select' ? (
                        <select
                            className={control}
                            required={field.required}
                            value={String(form.data[field.name] ?? '')}
                            onChange={(e) =>
                                form.setData(field.name, e.target.value)
                            }
                        >
                            <option value="">Choose…</option>
                            {field.options?.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    ) : field.type === 'textarea' ? (
                        <textarea
                            className={control}
                            required={field.required}
                            rows={3}
                            maxLength={field.maxLength}
                            value={String(form.data[field.name] ?? '')}
                            onChange={(e) =>
                                form.setData(field.name, e.target.value)
                            }
                        />
                    ) : field.type === 'checkbox' ? (
                        <input
                            type="checkbox"
                            className="ml-2"
                            checked={form.data[field.name] === '1'}
                            onChange={(e) =>
                                form.setData(
                                    field.name,
                                    e.target.checked ? '1' : '',
                                )
                            }
                        />
                    ) : field.type === 'file' ? (
                        <Input
                            type="file"
                            required={field.required}
                            accept=".pdf,.jpg,.jpeg,.png"
                            onChange={(e) =>
                                form.setData(
                                    field.name,
                                    e.target.files?.[0] ?? null,
                                )
                            }
                        />
                    ) : (
                        <Input
                            type={field.type ?? 'text'}
                            autoComplete={
                                field.type === 'password'
                                    ? 'current-password'
                                    : undefined
                            }
                            step={field.type === 'number' ? '0.01' : undefined}
                            max={field.max}
                            min={field.min}
                            maxLength={field.maxLength}
                            required={field.required}
                            value={String(form.data[field.name] ?? '')}
                            onChange={(e) =>
                                form.setData(field.name, e.target.value)
                            }
                        />
                    )}
                </label>
            ))}
            {Object.entries(form.errors).map(([key, error]) => (
                <p key={key} role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            ))}
            <Button disabled={form.processing}>{label}</Button>
        </form>
    );
}

type Column = {
    key: string;
    label: string;
    money?: boolean;
    render?: (row: Row) => ReactNode;
};
function Table({ rows, columns }: { rows: Row[]; columns: Column[] }) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
                <thead>
                    <tr className="border-b">
                        {columns.map((column) => (
                            <th className="p-2" key={column.key}>
                                {column.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, index) => (
                        <tr className="border-b" key={index}>
                            {columns.map((column) => (
                                <td className="p-2" key={column.key}>
                                    {column.render
                                        ? column.render(row)
                                        : column.money
                                          ? amount(row[column.key])
                                          : text(row[column.key])}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
            {!rows.length && (
                <p className="py-5 text-sm text-muted-foreground">
                    No records found.
                </p>
            )}
        </div>
    );
}
const claimColumns: Column[] = [
    {
        key: 'reference_id',
        label: 'Reference',
        render: (row) => (
            <Link
                className="underline"
                href={`${root}claims?claim_id=${row.claim_id}`}
            >
                {row.reference_id}
            </Link>
        ),
    },
    { key: 'event_name', label: 'Event' },
    { key: 'status', label: 'Status' },
    { key: 'total_amount', label: 'Total', money: true },
    { key: 'currency_code', label: 'Currency' },
    {
        key: 'created_at',
        label: 'Created / submitted',
        render: (row) => text(row.created_at ?? row.submitted_date),
    },
];
function ClaimDetail({ props }: { props: Props }) {
    const claim = props.claim!;
    const id = String(claim.claim_id);
    return (
        <>
            <Card>
                <CardHeader>
                    <CardTitle>
                        Claim {claim.reference_id} · {claim.status}
                    </CardTitle>
                </CardHeader>
                <CardContent className="space-y-3">
                    {claim.return_note && claim.status === 'Initiated' && (
                        <p role="alert">
                            Returned for changes: {claim.return_note}
                        </p>
                    )}
                    {!props.editable && (
                        <p className="text-sm text-muted-foreground">
                            This claim is locked; expenses and receipts cannot
                            change.
                        </p>
                    )}
                    <dl className="grid grid-cols-2 gap-2 text-sm">
                        {[
                            ['Employee', claim.employee_name],
                            ['Event', claim.event_name],
                            ['Currency', claim.currency_code],
                            ['Total', amount(claim.total_amount)],
                            ['Remarks', claim.remarks],
                            ['Created', claim.created_at],
                            ['Submitted', claim.submitted_at],
                            ['Endorsed', claim.endorsed_at],
                            ['Approved', claim.approved_at],
                            ['Paid', claim.paid_at],
                            ['Cancelled', claim.cancelled_at],
                            ['Reason', claim.cancelled_reason],
                        ].map(([label, value]) => (
                            <div key={label} className="contents">
                                <dt className="font-medium">{label}</dt>
                                <dd>{text(value)}</dd>
                            </div>
                        ))}
                    </dl>
                    {['endorsed_by', 'approved_by', 'cancelled_by'].map(
                        (key) =>
                            claim[key] && (
                                <p className="text-sm" key={key}>
                                    {key
                                        .replace('_by', '')
                                        .replace(/^./, (c) =>
                                            c.toUpperCase(),
                                        )}{' '}
                                    by{' '}
                                    {props.deciderNames?.[String(claim[key])] ??
                                        claim[key]}
                                </p>
                            ),
                    )}
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>Expenses</CardTitle>
                </CardHeader>
                <CardContent className="space-y-4">
                    {props.editable && (
                        <Form
                            url={root + 'claims'}
                            action="add_expense"
                            hidden={{ claim_id: id }}
                            label="Add expense"
                            fields={[
                                {
                                    name: 'expense_type_id',
                                    label: 'Expense type',
                                    type: 'select',
                                    required: true,
                                    options: (props.expenseTypes ?? []).map(
                                        (row) => ({
                                            value: String(row.expense_type_id),
                                            label: `${row.expense_name}${Number(row.receipt_required) ? ' · receipt required' : ''}`,
                                        }),
                                    ),
                                },
                                {
                                    name: 'expense_date',
                                    label: `Date (within ${props.filingDays} days)`,
                                    type: 'date',
                                    required: true,
                                    min: props.earliestExpenseDate,
                                    max: props.today,
                                },
                                { name: 'note', label: 'Note', maxLength: 500 },
                                {
                                    name: 'amount',
                                    label: 'Amount',
                                    type: 'number',
                                    required: true,
                                    min: '0.01',
                                },
                            ]}
                        />
                    )}
                    <Table
                        rows={props.expenses ?? []}
                        columns={[
                            { key: 'expense_name', label: 'Type' },
                            { key: 'expense_date', label: 'Date' },
                            { key: 'note', label: 'Note' },
                            { key: 'amount', label: 'Amount', money: true },
                        ]}
                    />
                    <p className="font-semibold">
                        Total: {amount(claim.total_amount)}{' '}
                        {claim.currency_code}
                    </p>
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>Receipts and attachments</CardTitle>
                </CardHeader>
                <CardContent className="space-y-4">
                    {props.editable && (
                        <Form
                            url={root + 'claims'}
                            action="add_attachment"
                            hidden={{ claim_id: id }}
                            label="Upload receipt"
                            fields={[
                                {
                                    name: 'file',
                                    label: 'PDF, JPG or PNG, up to 5 MB',
                                    type: 'file',
                                    required: true,
                                },
                                {
                                    name: 'description',
                                    label: 'Description',
                                    maxLength: 255,
                                },
                            ]}
                        />
                    )}
                    <Table
                        rows={props.attachments ?? []}
                        columns={[
                            { key: 'file_name', label: 'File' },
                            { key: 'description', label: 'Description' },
                            { key: 'date_added', label: 'Added' },
                            {
                                key: 'action',
                                label: 'View / download',
                                render: (row) => (
                                    <a
                                        className="underline"
                                        target="_blank"
                                        rel="noopener"
                                        href={`${root}attachments/${row.attachment_id}`}
                                    >
                                        Open receipt
                                    </a>
                                ),
                            },
                        ]}
                    />
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>What you can do</CardTitle>
                </CardHeader>
                <CardContent className="space-y-5">
                    {!(props.actions ?? []).length && (
                        <p>Nothing is waiting on you for this claim.</p>
                    )}
                    {props.actions?.map((action) => (
                        <Form
                            key={action}
                            url={root + 'claims'}
                            action={action}
                            hidden={{ claim_id: id }}
                            label={
                                action === 'return'
                                    ? 'Return to employee'
                                    : action[0].toUpperCase() + action.slice(1)
                            }
                            confirm={
                                [
                                    'submit',
                                    'approve',
                                    'reject',
                                    'cancel',
                                ].includes(action)
                                    ? `${action[0].toUpperCase() + action.slice(1)} claim ${claim.reference_id}?`
                                    : undefined
                            }
                            fields={
                                action === 'submit'
                                    ? []
                                    : [
                                          {
                                              name: 'note',
                                              label: [
                                                  'return',
                                                  'reject',
                                                  'cancel',
                                              ].includes(action)
                                                  ? 'Reason'
                                                  : 'Note (optional)',
                                              type: 'textarea',
                                              required: [
                                                  'return',
                                                  'reject',
                                                  'cancel',
                                              ].includes(action),
                                          },
                                      ]
                            }
                        />
                    ))}
                    <Link
                        className="text-sm underline"
                        href={`${root}claims?reset=1`}
                    >
                        New claim
                    </Link>
                </CardContent>
            </Card>
        </>
    );
}

export default function Claims(props: Props) {
    const flash = usePage<{ flash?: Record<string, string | null> }>().props
        .flash;
    const currentUrl = usePage().url;
    const url = root + 'claims';
    return (
        <>
            <Head title="File a claim" />
            <main className="space-y-6 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">File a claim</h1>
                <nav className="flex flex-wrap gap-4 text-sm">
                    <a
                        className="underline"
                        href="/hr3/claims/view-assign-claim.php"
                    >
                        Claims to review / My claims
                    </a>
                    <Link
                        className="underline"
                        href="/hr3/claims/expenses-type"
                    >
                        Expense types
                    </Link>
                </nav>
                {Object.entries(flash ?? {})
                    .filter(([, value]) => value)
                    .map(([key, value]) => (
                        <p
                            className="rounded border p-3 text-sm"
                            role={key === 'danger' ? 'alert' : 'status'}
                            key={key}
                        >
                            {value}
                        </p>
                    ))}
                {props.locked ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>Verify it&apos;s you</CardTitle>
                            <p className="text-sm text-muted-foreground">
                                Claims show money, so confirm your identity
                                first. The check lasts five minutes.
                            </p>
                        </CardHeader>
                        <CardContent>
                            <Form
                                url={currentUrl}
                                hidden={{ verify_password: '1' }}
                                label="Verify"
                                fields={[
                                    {
                                        name: 'user_password',
                                        label: 'Your password',
                                        type: 'password',
                                        required: true,
                                    },
                                ]}
                            />
                            <a
                                className="text-sm underline"
                                href="/shared/user/forgot-password.php"
                            >
                                Forgot your password?
                            </a>
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        <Form
                            key={props.revealed ? 'hide' : 'reveal'}
                            url={currentUrl}
                            hidden={{
                                amounts: props.revealed ? 'hide' : 'reveal',
                            }}
                            label={
                                props.revealed ? 'Hide amounts' : 'Show amounts'
                            }
                            fields={
                                props.revealed
                                    ? []
                                    : [
                                          {
                                              name: 'money_password',
                                              label: 'Password to show amounts',
                                              type: 'password',
                                              required: true,
                                          },
                                      ]
                            }
                        />
                        {props.claim ? (
                            <ClaimDetail
                                key={String(props.claim.claim_id)}
                                props={props}
                            />
                        ) : (
                            <>
                                <Card>
                                    <CardHeader>
                                        <CardTitle>My claims</CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <Table
                                            rows={props.myClaims ?? []}
                                            columns={claimColumns}
                                        />
                                    </CardContent>
                                </Card>
                                <Card>
                                    <CardHeader>
                                        <CardTitle>
                                            Create claim request
                                        </CardTitle>
                                        <p className="text-sm text-muted-foreground">
                                            Create a draft, add expenses and
                                            receipts, then submit. Your manager
                                            endorses it and Finance approves it
                                            for payment.
                                        </p>
                                    </CardHeader>
                                    <CardContent>
                                        <Form
                                            url={url}
                                            action="create"
                                            hidden={
                                                props.canManage
                                                    ? {}
                                                    : {
                                                          employee_id:
                                                              props.selfEmployeeId ??
                                                              '',
                                                      }
                                            }
                                            label="Create claim"
                                            fields={[
                                                ...(props.canManage
                                                    ? [
                                                          {
                                                              name: 'employee_id',
                                                              label: 'Employee',
                                                              type: 'select' as const,
                                                              required: true,
                                                              options: options(
                                                                  props.people ??
                                                                      [],
                                                                  'employee_id',
                                                                  'name',
                                                              ),
                                                          },
                                                      ]
                                                    : []),
                                                {
                                                    name: 'event_type_id',
                                                    label: 'Event',
                                                    type: 'select',
                                                    required: true,
                                                    options: options(
                                                        props.events ?? [],
                                                        'event_type_id',
                                                        'event_name',
                                                    ),
                                                },
                                                {
                                                    name: 'currency_code',
                                                    label: 'Currency',
                                                    type: 'select',
                                                    value: 'PHP',
                                                    required: true,
                                                    options: options(
                                                        props.currencies ?? [],
                                                        'currency_code',
                                                        'currency_name',
                                                    ),
                                                },
                                                {
                                                    name: 'remarks',
                                                    label: 'Remarks',
                                                    type: 'textarea',
                                                    required: true,
                                                },
                                            ]}
                                        />
                                    </CardContent>
                                </Card>
                            </>
                        )}
                    </>
                )}
            </main>
        </>
    );
}
Claims.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
