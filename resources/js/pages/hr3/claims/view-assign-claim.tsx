import { t as translate } from '@/lib/i18n';
import { DataTable } from '@/components/erp';
import { ClaimsVerifyCard } from '@/components/claims-verify';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type Filters = {
    employee_name: string;
    reference_id: string;
    department_id: string;
    event_type: string;
    status: string;
    from_date: string;
    to_date: string;
    amount_range: string;
    claim_age: string;
    currency: string;
    current_only: boolean;
};
type Employee = {
    employee_id: string;
    employee_name: string;
    department_name: string | null;
    total_claims: number;
    initiated_claims: number;
    pending_claims: number;
    approved_claims: number;
    paid_claims: number;
    rejected_claims: number;
    cancelled_claims: number;
    total_amount: string | number | null;
};
type Metrics = {
    employees: number;
    total: number;
    pending: number | null;
    approved: number | null;
    paid: number | null;
    cancelled: number | null;
    rate: number;
    today: number | null;
    amount: string | number | null;
    average: number | null;
};
type Props = {
    locked: boolean;
    revealed: boolean;
    scope: string;
    filters?: Filters;
    employees?: Employee[];
    metrics?: Metrics | null;
    departments?: { department_id: string; name: string }[];
    eventTypes?: { event_name: string }[];
    currencies?: { currency_code: string }[];
    statuses?: string[];
    amountRanges?: Record<string, string>;
    claimAges?: Record<string, string>;
    quick?: Record<string, Record<string, string>>;
};
const base = '/hr3/claims/view-assign-claim';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';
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

function FilterForm({ props }: { props: Props & { filters: Filters } }) {
    const form = useForm(props.filters);
    type Field = {
        key: Exclude<keyof Filters, 'current_only'>;
        label: string;
        type?: 'date';
        options?: Record<string, string>;
    };
    const fields: Field[] = [
        { key: 'employee_name', label: translate("Employee name") },
        { key: 'reference_id', label: translate("Reference") },
        ...(props.departments?.length
            ? [
                  {
                      key: 'department_id' as const,
                      label: translate("Department"),
                      options: Object.fromEntries(
                          props.departments.map((d) => [
                              d.department_id,
                              d.name,
                          ]),
                      ),
                  },
              ]
            : []),
        {
            key: 'event_type',
            label: translate("Event"),
            options: Object.fromEntries(
                (props.eventTypes ?? []).map((e) => [
                    e.event_name,
                    e.event_name,
                ]),
            ),
        },
        {
            key: 'status',
            label: translate("Status"),
            options: Object.fromEntries(
                (props.statuses ?? []).map((s) => [s, s]),
            ),
        },
        { key: 'from_date', label: translate("From"), type: 'date' },
        { key: 'to_date', label: translate("To"), type: 'date' },
        {
            key: 'amount_range',
            label: translate("Amount"),
            options: props.amountRanges ?? {},
        },
        {
            key: 'claim_age',
            label: translate("Claim age"),
            options: props.claimAges ?? {},
        },
        {
            key: 'currency',
            label: translate("Currency"),
            options: Object.fromEntries(
                (props.currencies ?? []).map((c) => [
                    c.currency_code,
                    c.currency_code,
                ]),
            ),
        },
    ];
    return (
        <Card>
            <CardHeader>
                <CardTitle>{translate("Filters")}</CardTitle>
                <Link className="text-sm underline" href={base}>
                    {translate("Clear filters")}</Link>
            </CardHeader>
            <CardContent className="space-y-4">
                <nav
                    aria-label={translate("Quick claim filters")}
                    className="flex flex-wrap gap-3 text-sm"
                >
                    {Object.entries(props.quick ?? {}).map(([label, query]) => (
                        <Link
                            key={label}
                            className="underline"
                            aria-current={
                                Object.entries(query).every(
                                    ([key, value]) =>
                                        form.data[key as keyof Filters] ===
                                        value,
                                )
                                    ? 'page'
                                    : undefined
                            }
                            href={`${base}?${new URLSearchParams(query)}`}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
                <form
                    className="grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.transform(({ current_only, ...data }) =>
                            current_only
                                ? { ...data, current_only: '1' }
                                : data,
                        );
                        form.get(base);
                    }}
                >
                    {fields.map((field) => (
                        <label key={field.key} className="space-y-1 text-sm">
                            <span>{field.label}</span>
                            {field.options ? (
                                <select
                                    className={control}
                                    value={form.data[field.key]}
                                    onChange={(e) =>
                                        form.setData(field.key, e.target.value)
                                    }
                                >
                                    <option value="">{translate("All")}</option>
                                    {Object.entries(field.options).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            ) : (
                                <Input
                                    type={field.type ?? 'text'}
                                    value={form.data[field.key]}
                                    onChange={(e) =>
                                        form.setData(field.key, e.target.value)
                                    }
                                />
                            )}
                        </label>
                    ))}
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.current_only}
                            onChange={(e) =>
                                form.setData('current_only', e.target.checked)
                            }
                        />
                        {translate("Current employees only")}</label>
                    <Button disabled={form.processing}>{translate("Filter")}</Button>
                </form>
                {props.scope !== 'own' && (
                    <a
                        className="text-sm underline"
                        href="/hr3/claims/event-types"
                    >
                        {translate("Manage event types")}</a>
                )}
            </CardContent>
        </Card>
    );
}

function Dashboard({ metrics }: { metrics: Metrics }) {
    const stats = [
        ['Employees with claims', metrics.employees],
        ['Total claims', metrics.total],
        ['Waiting for approval', metrics.pending ?? 0],
        ['Approved', metrics.approved ?? 0],
        ['Paid', metrics.paid ?? 0],
        ['Cancelled', metrics.cancelled ?? 0],
        ['Approval rate', `${metrics.rate}%`],
        ["Today's claims", metrics.today ?? 0],
    ];
    return (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {stats.map(([label, value]) => (
                <Card key={label}>
                    <CardHeader>
                        <CardTitle>{label}</CardTitle>
                    </CardHeader>
                    <CardContent className="text-2xl font-semibold">
                        {value}
                    </CardContent>
                </Card>
            ))}
        </div>
    );
}

export default function ClaimsToReview(props: Props) {
    const flash = usePage<{ flash?: Record<string, string | null> }>().props
        .flash;
    const title = props.scope === 'own' ? 'My claims' : 'Claims to review';
    return (
        <>
            <Head title={title} />
            <div className="space-y-6">
                <header className="space-y-3">
                    <PageTitle title={title} fallback />
                    <nav className="hr-actions text-sm"><Link
                            className="hr-link"
                            href="/hr3/claims/employee-claims-list"
                        >
                            {translate("Employees with claims")}</Link></nav>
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
                        {props.metrics && <Dashboard metrics={props.metrics} />}
                        {props.filters && (
                            <FilterForm
                                key={JSON.stringify(props.filters)}
                                props={{ ...props, filters: props.filters }}
                            />
                        )}
                        <Card>
                            <CardHeader>
                                <CardTitle>{translate("Claims by employee")}</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <Verification
                                    key={props.revealed ? 'hide' : 'reveal'}
                                    locked={false}
                                    revealed={props.revealed}
                                />
                                <DataTable label={translate("Employees")} rows={props.employees ?? []} rowKey={(e) => String(e.employee_id)} empty={translate("No claims match these filters.")} columns={[
    { label: translate("Employee"), cell: (e) => <span className="font-medium">{e.employee_name}</span> },
    { label: translate("Department"), cell: (e) => e.department_name ?? '—' },
    { label: translate("Total"), numeric: true, cell: (e) => e.total_claims },
    { label: translate("Draft"), numeric: true, cell: (e) => e.initiated_claims },
    { label: translate("Waiting"), numeric: true, cell: (e) => e.pending_claims },
    { label: translate("Approved"), numeric: true, cell: (e) => e.approved_claims },
    { label: translate("Paid"), numeric: true, cell: (e) => e.paid_claims },
    { label: translate("Rejected"), numeric: true, cell: (e) => e.rejected_claims },
    { label: translate("Cancelled"), numeric: true, cell: (e) => e.cancelled_claims },
    { label: translate("Amount"), numeric: true, cell: (e) => amount(e.total_amount) },
    { label: translate("Actions"), cell: (e) => <Link className="underline" href={`/hr3/claims/employee-claims-detail?employee_id=${encodeURIComponent(e.employee_id)}`}>{translate("View claims")}</Link> },
]} />
                                {props.metrics && (
                                    <p className="text-sm text-muted-foreground">
                                        {translate("Total amount in scope:")}{' '}
                                        {amount(props.metrics.amount)}  {translate("· average per claim:")}{' '}
                                        {amount(props.metrics.average)}
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
        </>
    );
}
ClaimsToReview.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
