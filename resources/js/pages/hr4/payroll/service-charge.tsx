import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import {
    DataTable,
    FlashMessage,
    linkClass,
    Notice,
    Panel,
    Stat,
    StatusBadge,
} from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { money } from '@/lib/format';
import type { Amount } from '@/lib/format';

type Pool = {
    period_id: string;
    name: string;
    status: string;
    collected: Amount;
    available: Amount;
    distributed: Amount;
    carried: Amount;
    covered_count: number | string;
    days_shown: string;
    per_day: Amount;
};
type Share = {
    name: string;
    employee_code: string | null;
    department_name: string | null;
    position_title: string | null;
    days_shown: string;
    service_charge: Amount;
};
type Position = {
    position_id: string;
    title: string;
    is_managerial: number | string | boolean;
    department_name: string | null;
    people: number | string;
};

type Props = {
    canEdit: boolean;
    pools: Pool[];
    selected: { period_id: string; name: string; per_day: Amount } | null;
    shares: Share[];
    positions: Position[];
    ratePercent: string;
    allOrderTypes: string[];
    orderTypes: string[];
    banquets: boolean;
    collectedThisMonth: Amount;
    waiting: Amount;
    maxRate: number;
};

const base = '/hr4/payroll/service-charge';
const readOnly = 'Only the HR head (payroll approver) changes these.';

function SettingsForm({
    canEdit,
    ratePercent,
    allOrderTypes,
    orderTypes,
    banquets,
    maxRate,
}: Pick<
    Props,
    | 'canEdit'
    | 'ratePercent'
    | 'allOrderTypes'
    | 'orderTypes'
    | 'banquets'
    | 'maxRate'
>) {
    const form = useForm({
        action: 'settings',
        rate_percent: ratePercent,
        order_types: orderTypes,
        banquets: banquets ? '1' : '',
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    const toggle = (type: string, on: boolean) =>
        form.setData(
            'order_types',
            on
                ? [...form.data.order_types, type]
                : form.data.order_types.filter((t) => t !== type),
        );
    return (
        <form onSubmit={submit} className="space-y-3 text-sm">
            <label className="grid gap-1">
                <span>{translate("Rate (%)")}</span>
                <Input
                    type="number"
                    min={0}
                    max={maxRate}
                    step="0.5"
                    className="w-32"
                    name="rate_percent"
                    value={form.data.rate_percent}
                    disabled={!canEdit}
                    onChange={(e) =>
                        form.setData('rate_percent', e.target.value)
                    }
                />
            </label>
            <fieldset className="space-y-1">
                <legend className="mb-1">{translate("Bills that carry it")}</legend>
                {allOrderTypes.map((type) => (
                    <label key={type} className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            name="order_types[]"
                            value={type}
                            checked={form.data.order_types.includes(type)}
                            disabled={!canEdit}
                            onChange={(e) => toggle(type, e.target.checked)}
                        />
                        {type}
                    </label>
                ))}
                <label className="flex items-center gap-2">
                    <input
                        type="checkbox"
                        name="banquets"
                        value="1"
                        checked={form.data.banquets === '1'}
                        disabled={!canEdit}
                        onChange={(e) =>
                            form.setData(
                                'banquets',
                                e.target.checked ? '1' : '',
                            )
                        }
                    />
                    {translate("Banquets and events")}</label>
            </fieldset>
            {canEdit ? (
                <Button type="submit" disabled={form.processing}>
                    {translate("Save settings")}</Button>
            ) : (
                <p className="text-muted-foreground">{readOnly}</p>
            )}
        </form>
    );
}

function PositionsForm({
    canEdit,
    positions,
}: Pick<Props, 'canEdit' | 'positions'>) {
    const form = useForm({
        action: 'positions',
        managerial: Object.fromEntries(
            positions
                .filter((p) => Number(p.is_managerial) === 1)
                .map((p) => [p.position_id, '1']),
        ) as Record<string, string>,
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    const toggle = (id: string, on: boolean) => {
        const next = { ...form.data.managerial };
        if (on) {
            next[id] = '1';
        } else {
            delete next[id];
        }
        form.setData('managerial', next);
    };
    return (
        <form onSubmit={submit} className="space-y-3">
            <div className="max-h-[420px] overflow-y-auto">
                <DataTable
                    label={translate("Managerial positions")}
                    rows={positions}
                    rowKey={(p) => p.position_id}
                    empty={translate("No positions yet.")}
                    columns={[
                        {
                            label: translate("Position"),
                            cell: (p) => (
                                <>
                                    {p.title}
                                    <br />
                                    <small className="text-muted-foreground">
                                        {p.department_name ?? translate("No department")}
                                    </small>
                                </>
                            ),
                        },
                        {
                            label: translate("People"),
                            numeric: true,
                            cell: (p) => Number(p.people),
                        },
                        {
                            label: translate("Managerial"),
                            cell: (p) => (
                                <input
                                    type="checkbox"
                                    name={`managerial[${p.position_id}]`}
                                    value="1"
                                    aria-label={translate(":value1 is managerial", { value1: p.title })}
                                    checked={
                                        form.data.managerial[p.position_id] ===
                                        '1'
                                    }
                                    disabled={!canEdit}
                                    onChange={(e) =>
                                        toggle(p.position_id, e.target.checked)
                                    }
                                />
                            ),
                        },
                    ]}
                />
            </div>
            {canEdit && (
                <Button
                    type="submit"
                    variant="secondary"
                    disabled={form.processing}
                >
                    {translate("Save positions")}</Button>
            )}
        </form>
    );
}

export default function ServiceCharge(props: Props) {
    const {
        pools,
        selected,
        shares,
        ratePercent,
        orderTypes,
        banquets,
        collectedThisMonth,
        waiting,
    } = props;
    const bills =
        orderTypes.map((type) => type.toLowerCase()).join(' and ') || 'no';
    const last = pools[0];
    return (
        <>
            <Head title={translate("Service charge")} />
            <div className="space-y-4 p-4">
                <PageTitle title={translate("Service charge")} fallback />
                <FlashMessage />
                <Notice tone="info">
                    {translate("RA 11360 (Service Charge Law): 100% of the service charge collected goes to the covered employees, shared equally by days worked, at least twice a month. Managerial employees are not covered. ATIERA adds")} {ratePercent}{translate("% to")} {bills}  {translate("bills")}{banquets ? translate(" and banquets") : ''}{translate("; the part without VAT is shared here by every regular payroll.")}</Notice>
                <div className="grid gap-3 sm:grid-cols-3">
                    <Stat
                        label={translate("Collected this month")}
                        value={money(collectedThisMonth)}
                        detail={translate("Without VAT, from closed bills and banquets")}
                    />
                    <Stat
                        label={translate("Waiting to be shared")}
                        value={money(waiting)}
                        detail={translate("The next regular payroll shares it")}
                    />
                    <Stat
                        label={translate("Shared by the last payroll")}
                        value={money(last?.distributed ?? 0)}
                        detail={
                            last
                                ? translate(":value1 · :value2 employee(s)", { value1: last.name, value2: Number(last.covered_count) })
                                : translate("No payroll yet")
                        }
                    />
                </div>
                <div className="hr-split hr-split-form">
                    <div className="space-y-4">
                        <Panel
                            title={
                                <>
                                    {translate("By payroll")}{' '}
                                    <small className="font-normal text-muted-foreground">
                                        {translate("Available = collected up to the period end, minus what other payrolls shared")}</small>
                                </>
                            }
                        >
                            <DataTable
                                label={translate("Service charge by payroll")}
                                rows={pools}
                                rowKey={(p) => p.period_id}
                                empty={translate("No regular payroll has been computed since the service charge started.")}
                                columns={[
                                    {
                                        label: translate("Payroll"),
                                        cell: (p) => (
                                            <span
                                                aria-current={
                                                    selected?.period_id ===
                                                    p.period_id
                                                        ? 'true'
                                                        : undefined
                                                }
                                            >
                                                <Link
                                                    className={linkClass}
                                                    href={`${base}?period=${encodeURIComponent(p.period_id)}`}
                                                >
                                                    {p.name}
                                                </Link>{' '}
                                                <StatusBadge
                                                    status={p.status}
                                                />
                                            </span>
                                        ),
                                    },
                                    {
                                        label: translate("Collected"),
                                        numeric: true,
                                        cell: (p) => money(p.collected),
                                    },
                                    {
                                        label: translate("Available"),
                                        numeric: true,
                                        cell: (p) => money(p.available),
                                    },
                                    {
                                        label: translate("Shared"),
                                        numeric: true,
                                        cell: (p) => (
                                            <strong>
                                                {money(p.distributed)}
                                            </strong>
                                        ),
                                    },
                                    {
                                        label: translate("Staff · days"),
                                        numeric: true,
                                        cell: (p) =>
                                            `${Number(p.covered_count)} · ${p.days_shown}`,
                                    },
                                    {
                                        label: translate("Per day"),
                                        numeric: true,
                                        cell: (p) => money(p.per_day),
                                    },
                                    {
                                        label: translate("Carried"),
                                        numeric: true,
                                        cell: (p) => money(p.carried),
                                    },
                                ]}
                            />
                        </Panel>
                        {selected && (
                            <Panel
                                title={
                                    <>
                                        {selected.name}{' '}
                                        <small className="font-normal text-muted-foreground">
                                            {shares.length}  {translate("employee(s) ·")}{' '}
                                            {money(selected.per_day)}  {translate("per day worked")}</small>
                                    </>
                                }
                            >
                                <DataTable
                                    label={translate("Shares in :value1", { value1: selected.name })}
                                    rows={shares}
                                    rowKey={(s) =>
                                        `${s.employee_code}-${s.name}`
                                    }
                                    empty={translate("Nobody received a share in this payroll (no service charge, or no days worked by covered staff).")}
                                    columns={[
                                        {
                                            label: translate("Employee"),
                                            cell: (s) => (
                                                <>
                                                    {s.name}
                                                    <br />
                                                    <small className="text-muted-foreground">
                                                        {s.employee_code}  {translate("·")}{' '}
                                                        {s.department_name ??
                                                            ''}
                                                    </small>
                                                </>
                                            ),
                                        },
                                        {
                                            label: translate("Position"),
                                            cell: (s) =>
                                                s.position_title ?? '—',
                                        },
                                        {
                                            label: translate("Days worked"),
                                            numeric: true,
                                            cell: (s) => s.days_shown,
                                        },
                                        {
                                            label: translate("Share"),
                                            numeric: true,
                                            cell: (s) =>
                                                money(s.service_charge),
                                        },
                                    ]}
                                />
                            </Panel>
                        )}
                    </div>
                    <aside className="space-y-4">
                        <Panel title={translate("Settings")}>
                            <SettingsForm {...props} />
                        </Panel>
                        <Panel
                            title={
                                <>
                                    {translate("Managerial positions")}{' '}
                                    <small className="font-normal text-muted-foreground">
                                        {translate("Not covered: no share")}</small>
                                </>
                            }
                        >
                            <PositionsForm {...props} />
                        </Panel>
                    </aside>
                </div>
            </div>
        </>
    );
}

ServiceCharge.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
