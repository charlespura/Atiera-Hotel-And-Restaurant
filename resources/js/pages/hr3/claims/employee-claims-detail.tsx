import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type Employee = {
    employee_id: string;
    first_name: string;
    last_name: string;
    department_name: string | null;
    position_title: string | null;
};
type Claim = {
    claim_id: string;
    reference_id: string;
    event_name: string | null;
    currency_code: string;
    submitted_date: string | null;
    status: string;
    total_amount: string | number | null;
    remarks: string | null;
};
type Props = {
    locked: boolean;
    revealed: boolean;
    employee?: Employee;
    claims?: Claim[];
    counts?: Record<string, number>;
    total_amount?: number | null;
};
const amount = (value: string | number | null | undefined) =>
    value === null || value === undefined
        ? '••••'
        : Number(value).toLocaleString('en-PH', {
              minimumFractionDigits: 2,
              maximumFractionDigits: 2,
          });
const date = (value: string | null) =>
    value
        ? new Date(`${value}T00:00:00`).toLocaleDateString('en-PH', {
              month: 'short',
              day: 'numeric',
              year: 'numeric',
          })
        : '—';

function Verification({
    locked,
    revealed,
}: {
    locked: boolean;
    revealed: boolean;
}) {
    const url = usePage().url;
    const form = useForm({
        user_password: '',
        money_password: '',
        ...(locked
            ? { verify_password: '1' }
            : { amounts: revealed ? 'hide' : 'reveal' }),
    });
    return (
        <form
            className="flex flex-wrap items-end gap-3"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(url, {
                    preserveScroll: true,
                    onFinish: () =>
                        form.reset('user_password', 'money_password'),
                });
            }}
        >
            {(locked || !revealed) && (
                <label className="space-y-1 text-sm">
                    <span>
                        {locked ? 'Your password' : 'Password to show amounts'}
                    </span>
                    <Input
                        type="password"
                        required
                        autoComplete="current-password"
                        value={
                            locked
                                ? form.data.user_password
                                : form.data.money_password
                        }
                        onChange={(e) =>
                            form.setData(
                                locked ? 'user_password' : 'money_password',
                                e.target.value,
                            )
                        }
                    />
                </label>
            )}
            <Button
                variant={locked ? 'default' : 'outline'}
                disabled={form.processing}
            >
                {locked ? 'Verify' : revealed ? 'Hide amounts' : 'Show amounts'}
            </Button>
            {Object.entries(form.errors).map(([key, error]) => (
                <p key={key} role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            ))}
        </form>
    );
}

export default function EmployeeClaimsDetail(props: Props) {
    const flash = usePage<{ flash?: Record<string, string | null> }>().props
        .flash;
    const name = props.employee
        ? `${props.employee.first_name} ${props.employee.last_name}`.trim()
        : '';
    const title = name ? `Claims of ${name}` : 'Employee claims';
    const counts = props.counts ?? {};
    const stats = [
        ['Total claims', props.claims?.length ?? 0, 'All statuses'],
        [
            'Waiting for approval',
            (counts.Submitted ?? 0) + (counts.Endorsed ?? 0),
            'Submitted or endorsed',
        ],
        ['Approved', counts.Approved ?? 0, `${counts.Paid ?? 0} paid`],
        [
            'Drafts',
            counts.Initiated ?? 0,
            `${counts.Rejected ?? 0} rejected, ${counts.Cancelled ?? 0} cancelled`,
        ],
    ];
    return (
        <>
            <Head title={title} />
            <div className="space-y-6">
                <header className="space-y-3">
                    <h2 className="hr-card-title" style={{ margin: 0 }}>{title}</h2>
                    <Link
                        className="text-sm underline"
                        href="/hr3/claims/view-assign-claim"
                    >
                        Back to claims
                    </Link>
                </header>
                {Object.entries(flash ?? {})
                    .filter(([, value]) => value)
                    .map(([key, value]) => (
                        <p
                            key={key}
                            role={key === 'danger' ? 'alert' : 'status'}
                            className="rounded border p-3 text-sm"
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
                        <CardContent className="space-y-3">
                            <Verification
                                key="locked"
                                locked
                                revealed={false}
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
                        <Card>
                            <CardHeader>
                                <CardTitle>{name}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid grid-cols-2 gap-2 text-sm">
                                    <dt className="font-medium">Department</dt>
                                    <dd>
                                        {props.employee?.department_name ?? '—'}
                                    </dd>
                                    <dt className="font-medium">Position</dt>
                                    <dd>
                                        {props.employee?.position_title ?? '—'}
                                    </dd>
                                </dl>
                            </CardContent>
                        </Card>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            {stats.map(([label, value, description]) => (
                                <Card key={label}>
                                    <CardHeader>
                                        <CardTitle>{label}</CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <p className="text-2xl font-semibold">
                                            {value}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {description}
                                        </p>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                        <Card>
                            <CardHeader>
                                <CardTitle>Claim history</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <Verification
                                    key={props.revealed ? 'hide' : 'reveal'}
                                    locked={false}
                                    revealed={props.revealed}
                                />
                                <div className="ui-table-scroll overflow-x-auto">
                                    <table className="ui-table w-full text-left text-sm">
                                        <thead>
                                            <tr className="border-b">
                                                {[
                                                    'Reference',
                                                    'Event',
                                                    'Currency',
                                                    'Created',
                                                    'Status',
                                                    'Amount',
                                                    'Remarks',
                                                    'Actions',
                                                ].map((label) => (
                                                    <th
                                                        key={label}
                                                        className="p-2"
                                                    >
                                                        {label}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {props.claims?.map((claim) => (
                                                <tr
                                                    key={claim.claim_id}
                                                    className="border-b"
                                                >
                                                    <td className="p-2 font-medium">
                                                        {claim.reference_id}
                                                    </td>
                                                    <td className="p-2">
                                                        {claim.event_name ??
                                                            '—'}
                                                    </td>
                                                    <td className="p-2">
                                                        {claim.currency_code}
                                                    </td>
                                                    <td className="p-2">
                                                        {date(
                                                            claim.submitted_date,
                                                        )}
                                                    </td>
                                                    <td className="p-2">
                                                        {claim.status}
                                                    </td>
                                                    <td className="p-2">
                                                        {amount(
                                                            claim.total_amount,
                                                        )}
                                                    </td>
                                                    <td className="p-2">
                                                        {claim.remarks ?? ''}
                                                    </td>
                                                    <td className="p-2">
                                                        <Link
                                                            className="underline"
                                                            href={`/hr3/claims/claims?claim_id=${encodeURIComponent(claim.claim_id)}`}
                                                        >
                                                            Open
                                                        </Link>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                    {!props.claims?.length && (
                                        <p className="py-5 text-sm text-muted-foreground">
                                            This employee has no claims.
                                        </p>
                                    )}
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    Total of all claims:{' '}
                                    {amount(props.total_amount)}
                                </p>
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
        </>
    );
}
EmployeeClaimsDetail.layout = (page: ReactNode) => (
    <AppLayout>{page}</AppLayout>
);
