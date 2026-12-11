import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type Budget = {
    id: number;
    department_code: string;
    period: string;
    currency: string;
    total_budget: string | number | null;
    allocated: string | number | null;
    spent: string | number | null;
    updated_at: string | null;
    allocated_percent: number;
    spent_percent: number;
};
type Props = {
    locked: boolean;
    revealed: boolean;
    budgetRows?: Budget[];
    stats?: { lines: number; departments: number; overSpent: number };
};
const amount = (value: string | number | null) =>
    value === null
        ? '••••'
        : Number(value).toLocaleString('en-PH', {
              minimumFractionDigits: 2,
              maximumFractionDigits: 2,
          });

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

export default function ClaimsBudgetSummary(props: Props) {
    const flash = usePage<{ flash?: Record<string, string | null> }>().props
        .flash;
    const stats = [
        ['Budget lines', props.stats?.lines ?? 0, 'Department and period'],
        ['Departments', props.stats?.departments ?? 0, 'With a budget'],
        [
            'Over 90% spent',
            props.stats?.overSpent ?? 0,
            'Budget lines close to the limit',
        ],
    ];
    return (
        <>
            <Head title="Budget summary" />
            <main className="space-y-6 p-4 md:p-6">
                <header className="space-y-3">
                    <h1 className="text-2xl font-semibold">Budget summary</h1>
                    <nav className="flex flex-wrap gap-4 text-sm">
                        <Link
                            className="underline"
                            href="/hr3/claims/view-assign-claim"
                        >
                            Claims to review
                        </Link>
                        <Link className="underline" href="/hr3/claims/claims">
                            File a claim
                        </Link>
                    </nav>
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
                        <div className="grid gap-4 sm:grid-cols-3">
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
                                <CardTitle>Department budget summary</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <Verification
                                    key={props.revealed ? 'hide' : 'reveal'}
                                    locked={false}
                                    revealed={props.revealed}
                                />
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-sm">
                                        <thead>
                                            <tr className="border-b">
                                                {[
                                                    'Department',
                                                    'Period',
                                                    'Currency',
                                                    'Total budget',
                                                    'Allocated',
                                                    'Spent',
                                                    'Used',
                                                    'Last updated',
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
                                            {props.budgetRows?.map((row) => (
                                                <tr
                                                    key={row.id}
                                                    className="border-b"
                                                >
                                                    <td className="p-2 font-medium">
                                                        {row.department_code}
                                                    </td>
                                                    <td className="p-2">
                                                        {row.period
                                                            .charAt(0)
                                                            .toUpperCase() +
                                                            row.period.slice(1)}
                                                    </td>
                                                    <td className="p-2">
                                                        {row.currency}
                                                    </td>
                                                    <td className="p-2">
                                                        {amount(
                                                            row.total_budget,
                                                        )}
                                                    </td>
                                                    <td className="p-2">
                                                        {amount(row.allocated)}{' '}
                                                        <span className="text-xs text-muted-foreground">
                                                            {Math.round(
                                                                row.allocated_percent,
                                                            )}
                                                            %
                                                        </span>
                                                    </td>
                                                    <td className="p-2">
                                                        {amount(row.spent)}
                                                    </td>
                                                    <td className="p-2">
                                                        <progress
                                                            className="h-2 w-24"
                                                            aria-label={`${row.department_code} ${row.period} budget spent`}
                                                            max={100}
                                                            value={Math.min(
                                                                100,
                                                                Math.max(
                                                                    0,
                                                                    Math.round(
                                                                        row.spent_percent,
                                                                    ),
                                                                ),
                                                            )}
                                                            style={{
                                                                accentColor:
                                                                    row.spent_percent >
                                                                    90
                                                                        ? '#dc2626'
                                                                        : row.spent_percent >
                                                                            70
                                                                          ? '#d97706'
                                                                          : '#3b82f6',
                                                            }}
                                                        />
                                                        <p className="text-xs text-muted-foreground">
                                                            {Math.round(
                                                                row.spent_percent,
                                                            )}
                                                            % spent
                                                        </p>
                                                    </td>
                                                    <td className="p-2">
                                                        {row.updated_at
                                                            ? new Date(
                                                                  row.updated_at.replace(
                                                                      ' ',
                                                                      'T',
                                                                  ),
                                                              ).toLocaleString(
                                                                  'en-PH',
                                                              )
                                                            : '—'}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                    {!props.budgetRows?.length && (
                                        <p className="py-5 text-sm text-muted-foreground">
                                            No department budgets yet.
                                        </p>
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    </>
                )}
            </main>
        </>
    );
}
ClaimsBudgetSummary.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
