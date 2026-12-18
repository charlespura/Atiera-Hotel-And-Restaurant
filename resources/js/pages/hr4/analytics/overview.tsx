import { intlLocale, tk, t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    Bar,
    BarChart as RechartsBarChart,
    CartesianGrid,
    Legend,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { Panel, Pills, Stat, Stats, query } from '@/components/erp';
import AppLayout from '@/layouts/app-layout';
import { money } from '@/lib/format';

type Chart = {
    labels: string[];
    values: number[];
    unit: string;
};

type PayrollPeriod = {
    id: string;
    label: string;
    gross: number;
    net: number;
    deductions: number;
};

type Figures = {
    headcount: number;
    newHires: number;
    separated: number;
    turnover: number;
    openPostings: number;
    applications: number;
    timeToHire: number | string | null;
    acceptance: number | null;
    attendance30: number;
    anomalies30: number;
    late30: number;
    leave30: number;
    completion: number | null;
    mandatoryGap: number;
};

type Props = {
    days: number;
    deptOnly: boolean;
    figures: Figures;
    charts: { stages: Chart; departments: Chart; payroll: PayrollPeriod[] };
};

const BASE = '/hr4/analytics/overview';
const PERIODS = [
    { value: 30, label: tk('Last 30 days') },
    { value: 90, label: tk('Last 90 days') },
    { value: 365, label: tk('Last 12 months') },
];

const whole = (n: number) => Number(n).toLocaleString(intlLocale());
const compactMoney = new Intl.NumberFormat(intlLocale(), {
    style: 'currency',
    currency: 'PHP',
    notation: 'compact',
    maximumFractionDigits: 1,
});
const decimals = (n: number, digits: number) =>
    Number(n).toLocaleString(intlLocale(), {
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
    });

/** Approved leave days with one decimal and trailing zeros dropped, like the legacy page (2.0 → 2, 1.5 → 1.5). */
const leaveDays = (n: number) => decimals(n, 1).replace(/\.0$/, '');

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="space-y-3">
            <h2 className="text-base font-semibold">{title}</h2>
            <Stats>{children}</Stats>
        </section>
    );
}

function ChartData({
    label = 'Label',
    columns,
    rows,
}: {
    label?: string;
    columns: string[];
    rows: { id: string; label: string; values: string[] }[];
}) {
    return (
        <details className="text-sm">
            <summary className="cursor-pointer text-muted-foreground">
                {translate("Show data")}</summary>
            <div className="mt-2 max-h-72 overflow-auto rounded border">
                <table className="ui-table w-full text-left [&_td]:px-2 [&_td]:py-1 [&_th]:px-2 [&_th]:py-1">
                    <thead className="bg-muted/50">
                        <tr>
                            <th scope="col">{label}</th>
                            {columns.map((column) => (
                                <th
                                    key={column}
                                    scope="col"
                                    className="text-right"
                                >
                                    {column}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 && (
                            <tr>
                                <td
                                    colSpan={columns.length + 1}
                                    className="text-muted-foreground"
                                >
                                    {translate("No data")}</td>
                            </tr>
                        )}
                        {rows.map((row) => (
                            <tr key={row.id} className="border-t">
                                <th scope="row" className="font-normal">
                                    {row.label}
                                </th>
                                {row.values.map((value, index) => (
                                    <td
                                        key={columns[index]}
                                        className="text-right tabular-nums"
                                    >
                                        {value}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </details>
    );
}

function CountChartData({ chart }: { chart: Chart }) {
    return (
        <ChartData
            columns={[chart.unit]}
            rows={chart.labels.map((label, index) => ({
                id: `${label}-${index}`,
                label,
                values: [whole(chart.values[index])],
            }))}
        />
    );
}

/** Vertical bars, one per label, with the count above each bar. */
function BarChart({ chart, aria }: { chart: Chart; aria: string }) {
    const width = 640,
        height = 240,
        left = 32,
        bottom = 44,
        top = 16;
    const max = Math.max(1, ...chart.values);
    const slot = (width - left) / Math.max(chart.labels.length, 1);
    const bar = Math.min(28, slot * 0.6);
    const y = (v: number) => top + (1 - v / max) * (height - top - bottom);
    return (
        <svg
            viewBox={`0 0 ${width} ${height}`}
            className="h-60 w-full"
            role="img"
            aria-label={aria}
        >
            {[0, 0.5, 1].map((f) => (
                <g key={f}>
                    <line
                        x1={left}
                        x2={width}
                        y1={y(max * f)}
                        y2={y(max * f)}
                        className="stroke-border"
                    />
                    <text
                        x={left - 6}
                        y={y(max * f) + 4}
                        textAnchor="end"
                        className="fill-muted-foreground text-[10px]"
                    >
                        {Math.round(max * f)}
                    </text>
                </g>
            ))}
            {chart.labels.map((label, i) => {
                const cx = left + slot * i + slot / 2;
                const v = chart.values[i];
                return (
                    <g key={label}>
                        <rect
                            x={cx - bar / 2}
                            y={y(v)}
                            width={bar}
                            height={y(0) - y(v)}
                            rx={4}
                            className="fill-primary"
                        >
                            <title>{`${label}: ${v} ${chart.unit}`}</title>
                        </rect>
                        <text
                            x={cx}
                            y={height - bottom + 16}
                            textAnchor="middle"
                            className="fill-muted-foreground text-[10px]"
                        >
                            {label}
                        </text>
                    </g>
                );
            })}
        </svg>
    );
}

/** Horizontal bars, one row per label, with the count at the end of the row. */
function HorizontalBars({ chart, aria }: { chart: Chart; aria: string }) {
    const max = Math.max(1, ...chart.values);
    if (chart.labels.length === 0) {
        return <p className="text-sm text-muted-foreground">{translate("No data")}</p>;
    }
    return (
        <div className="space-y-2" role="img" aria-label={aria}>
            {chart.labels.map((label, i) => (
                <div
                    key={`${label}-${i}`}
                    className="grid grid-cols-[minmax(0,10rem)_1fr_3rem] items-center gap-2 text-sm"
                >
                    <span className="truncate" title={label}>
                        {label}
                    </span>
                    <div className="h-3 overflow-hidden rounded bg-muted">
                        <div
                            className="h-full rounded bg-primary"
                            style={{
                                width: `${(chart.values[i] / max) * 100}%`,
                            }}
                        />
                    </div>
                    <span className="text-right tabular-nums">
                        {whole(chart.values[i])}
                    </span>
                </div>
            ))}
        </div>
    );
}

function PayrollChart({ periods }: { periods: PayrollPeriod[] }) {
    if (periods.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                {translate("No released payroll yet.")}</p>
        );
    }

    const byId = new Map(periods.map((period) => [period.id, period]));

    return (
        <>
            <div className="h-64 min-w-0">
                <ResponsiveContainer width="100%" height="100%">
                    <RechartsBarChart
                        data={periods}
                        title={translate("Gross and net pay by released payroll period")}
                        accessibilityLayer
                        maxBarSize={32}
                        margin={{ top: 8, right: 8, bottom: 0, left: 0 }}
                    >
                        <CartesianGrid
                            stroke="var(--border)"
                            vertical={false}
                        />
                        <XAxis
                            dataKey="id"
                            tickFormatter={(id: string) =>
                                byId.get(id)?.label ?? ''
                            }
                            tick={{ fill: 'var(--muted)', fontSize: 11 }}
                            tickLine={false}
                            axisLine={false}
                            minTickGap={16}
                        />
                        <YAxis
                            tickFormatter={(value: number) =>
                                compactMoney.format(value)
                            }
                            tick={{ fill: 'var(--muted)', fontSize: 11 }}
                            tickLine={false}
                            axisLine={false}
                            width="auto"
                        />
                        <Tooltip
                            cursor={{ fill: 'var(--surface-muted)' }}
                            content={({ active, label }) => {
                                const period =
                                    typeof label === 'string'
                                        ? byId.get(label)
                                        : undefined;

                                return active && period ? (
                                    <div
                                        className="rounded-lg border bg-popover p-3 text-xs text-popover-foreground shadow-sm"
                                        role="status"
                                    >
                                        <p className="mb-1 font-medium">
                                            {period.label}
                                        </p>
                                        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                                            <dt>{translate("Gross pay")}</dt>
                                            <dd className="text-right tabular-nums">
                                                {money(period.gross)}
                                            </dd>
                                            <dt>{translate("Net pay")}</dt>
                                            <dd className="text-right tabular-nums">
                                                {money(period.net)}
                                            </dd>
                                            <dt>{translate("Total deductions")}</dt>
                                            <dd className="text-right tabular-nums">
                                                {money(period.deductions)}
                                            </dd>
                                        </dl>
                                    </div>
                                ) : null;
                            }}
                        />
                        <Legend wrapperStyle={{ fontSize: 12 }} />
                        <Bar
                            dataKey="gross"
                            name={translate('Gross pay')}
                            fill="var(--accent)"
                            isAnimationActive={false}
                        />
                        <Bar
                            dataKey="net"
                            name={translate('Net pay')}
                            fill="var(--success-text)"
                            isAnimationActive={false}
                        />
                    </RechartsBarChart>
                </ResponsiveContainer>
            </div>
            <ChartData
                label={translate("Payroll period")}
                columns={[translate('Gross pay'), translate('Net pay'), translate('Total deductions')]}
                rows={periods.map((period) => ({
                    id: period.id,
                    label: period.label,
                    values: [
                        money(period.gross),
                        money(period.net),
                        money(period.deductions),
                    ],
                }))}
            />
        </>
    );
}

export default function AnalyticsOverview({
    days,
    deptOnly,
    figures: f,
    charts,
}: Props) {
    const stages = { ...charts.stages, labels: charts.stages.labels.map((label) => translate(label)) };
    return (
        <>
            <Head title={translate("HR analytics")} />
            <div className="space-y-6 p-4">
                <div className="space-y-2">
                    <PageTitle title={translate("HR Analytics")} fallback />
                    <Pills
                        label={translate("Period")}
                        current={String(days)}
                        items={PERIODS.map((p) => ({
                            value: String(p.value),
                            label: translate(p.label),
                            href: BASE + query({ days: p.value }),
                        }))}
                    />
                    <p className="text-sm text-muted-foreground">
                        {translate(':scope · recruitment and turnover use the selected range; HR3 figures use the last 30 days', {
                            scope: deptOnly ? translate('Your department only') : translate('All departments'),
                        })}
                    </p>
                </div>

                <Section title={translate("Workforce (HR4)")}>
                    <Stat label={translate("Active headcount")} value={whole(f.headcount)} />
                    <Stat
                        label={translate("New hires")}
                        value={whole(f.newHires)}
                        detail={translate('last :count days', { count: days })}
                    />
                    <Stat
                        label={translate("Separations")}
                        value={whole(f.separated)}
                        detail={translate('last :count days', { count: days })}
                    />
                    <Stat
                        label={translate("Turnover rate")}
                        value={`${f.turnover}%`}
                        detail={translate("separations ÷ (headcount + separations)")}
                    />
                </Section>

                <Section title={translate("Recruitment (HR1)")}>
                    <Stat
                        label={translate("Open job postings")}
                        value={whole(f.openPostings)}
                    />
                    <Stat
                        label={translate("Applications")}
                        value={whole(f.applications)}
                        detail={translate('last :count days', { count: days })}
                    />
                    <Stat
                        label={translate("Average time to hire")}
                        value={
                            f.timeToHire !== null ? translate(':count days', { count: f.timeToHire }) : '—'
                        }
                        detail={translate("application → hired")}
                    />
                    <Stat
                        label={translate("Offer acceptance")}
                        value={f.acceptance !== null ? `${f.acceptance}%` : '—'}
                        detail={translate("accepted ÷ answered offers")}
                    />
                </Section>

                <Section title={translate("Operations (HR3) and development (HR2)")}>
                    <Stat
                        label={translate("Clock-ins")}
                        value={whole(f.attendance30)}
                        detail={translate("last 30 days")}
                    />
                    <Stat
                        label={translate("Attendance anomalies")}
                        value={whole(f.anomalies30)}
                        detail={translate(':count late minutes in timesheets', { count: whole(f.late30) })}
                    />
                    <Stat
                        label={translate("Approved leave days")}
                        value={leaveDays(f.leave30)}
                        detail={translate("last 30 days")}
                    />
                    <Stat
                        label={translate("Course completion")}
                        value={f.completion !== null ? `${f.completion}%` : '—'}
                        detail={translate(':count required course(s) not finished', { count: f.mandatoryGap })}
                    />
                </Section>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Panel
                        title={
                            <>
                                {translate("Applications by stage")}{' '}
                                <small className="font-normal text-muted-foreground">
                                    {translate('last :count days', { count: days })}</small>
                            </>
                        }
                    >
                        <BarChart
                            chart={stages}
                            aria="Bar chart of applications by stage"
                        />
                        <CountChartData chart={stages} />
                    </Panel>
                    <Panel title={translate("Headcount by department")}>
                        <HorizontalBars
                            chart={charts.departments}
                            aria="Bar chart of active employees by department"
                        />
                        <CountChartData chart={charts.departments} />
                    </Panel>
                </div>

                <Panel
                    title={
                        <>
                            {translate("Gross and net pay by payroll period")}{' '}
                            <small className="font-normal text-muted-foreground">
                                {translate("Last six released periods · PHP")}</small>
                        </>
                    }
                >
                    <PayrollChart periods={charts.payroll} />
                </Panel>
            </div>
        </>
    );
}

AnalyticsOverview.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
