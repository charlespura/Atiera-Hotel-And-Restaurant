import { t as translate } from '@/lib/i18n';
import { DataTable } from '@/components/erp';
import { ClaimsVerifyCard } from '@/components/claims-verify';
import { PageTitle } from '@/components/shell/page-title';
import { Head, useForm, usePage } from '@inertiajs/react';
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
                        {locked ? translate("Your password") : translate("Password to show amounts")}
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
                {locked ? translate("Verify") : revealed ? translate("Hide amounts") : translate("Show amounts")}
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
            <Head title={translate("Budget summary")} />
            <div className="space-y-6">
                <header className="space-y-3">
                    <PageTitle title={translate("Budget summary")} fallback />
                    {/* The module tabs are in main's tab row above the page (components/shell). */}
                </header>
                {Object.entries(flash ?? {})
                    .filter(([, value]) => value)
                    .map(([key, value]) => (
                        <p
                            key={key}
                            role={key === 'danger' ? 'alert' : 'status'}
                            className="hr-alert hr-alert-info"
                        >
                            {value}
                        </p>
                    ))}
                {props.locked ? (
                    <ClaimsVerifyCard />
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
                                <CardTitle>{translate("Department budget summary")}</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <Verification
                                    key={props.revealed ? 'hide' : 'reveal'}
                                    locked={false}
                                    revealed={props.revealed}
                                />
                                <div className="ui-table-scroll overflow-x-auto">
                                    <DataTable label={translate("Department budget summary")} rows={props.budgetRows ?? []} rowKey={(row) => String(row.id)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Department"), cell: (row) => row.department_code },
    { label: translate("Period"), cell: (row) => row.period
                                                            .charAt(0)
                                                            .toUpperCase() +
                                                            row.period.slice(1) },
    { label: translate("Currency"), cell: (row) => row.currency },
    { label: translate("Total budget"), cell: (row) => amount(
                                                            row.total_budget,
                                                        ) },
    { label: translate("Allocated"), cell: (row) => <>{amount(row.allocated)}{' '}
                                                        <span className="text-xs text-muted-foreground">
                                                            {Math.round(
                                                                row.allocated_percent,
                                                            )}
                                                            %
                                                        </span></> },
    { label: translate("Spent"), cell: (row) => amount(row.spent) },
    { label: translate("Used"), cell: (row) => <><progress
                                                            className="h-2 w-24"
                                                            aria-label={translate(":value1 :value2 budget spent", { value1: row.department_code, value2: row.period })}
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
                                                            {translate("% spent")}</p></> },
    { label: translate("Last updated"), cell: (row) => row.updated_at
                                                            ? new Date(
                                                                  row.updated_at.replace(
                                                                      ' ',
                                                                      'T',
                                                                  ),
                                                              ).toLocaleString(
                                                                  'en-PH',
                                                              )
                                                            : '—' },
]} />
                                    {!props.budgetRows?.length && (
                                        <p className="py-5 text-sm text-muted-foreground">
                                            {translate("No department budgets yet.")}</p>
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
        </>
    );
}
ClaimsBudgetSummary.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
