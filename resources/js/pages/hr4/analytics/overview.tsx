import { PageTitle } from '@/components/shell/page-title';
import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Panel, Pills, Stat, Stats, query } from '@/components/erp';
import AppLayout from '@/layouts/app-layout';
import { money } from '@/lib/format';

type Chart = {
    type: 'bar' | 'hbar' | 'line';
    labels: string[];
    values: number[];
    unit: string;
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
    charts: { stages: Chart; departments: Chart; payroll: Chart };
};

const BASE = '/hr4/analytics/overview';
const PERIODS = [
    { value: 30, label: 'Last 30 days' },
    { value: 90, label: 'Last 90 days' },
    { value: 365, label: 'Last 12 months' },
];

const whole = (n: number) => Number(n).toLocaleString('en-US');
const decimals = (n: number, digits: number) =>
    Number(n).toLocaleString('en-US', {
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

/** The chart's figures as a table, collapsed under "Show data" like the legacy page. */
function ChartData({ chart }: { chart: Chart }) {
    const digits = chart.unit === 'PHP gross' ? 2 : 0;
    return (
        <details className="text-sm">
            <summary className="cursor-pointer text-muted-foreground">
                Show data
            </summary>
            <div className="mt-2 max-h-72 overflow-auto rounded border">
                <table className="ui-table w-full text-left [&_td]:px-2 [&_td]:py-1 [&_th]:px-2 [&_th]:py-1">
                    <thead className="bg-muted/50">
                        <tr>
                            <th>Label</th>
                            <th className="text-right">{chart.unit}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {chart.labels.length === 0 && (
                            <tr>
                                <td
                                    colSpan={2}
                                    className="text-muted-foreground"
                                >
                                    No data
                                </td>
                            </tr>
                        )}
                        {chart.labels.map((label, i) => (
                            <tr key={`${label}-${i}`} className="border-t">
                                <td>{label}</td>
                                <td className="text-right tabular-nums">
                                    {decimals(chart.values[i], digits)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </details>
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
        return <p className="text-sm text-muted-foreground">No data</p>;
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

/** Gross pay per released period as a line, oldest period on the left; the axis is in thousands of pesos. */
function LineChart({ chart, aria }: { chart: Chart; aria: string }) {
    const width = 640,
        height = 220,
        left = 56,
        right = 24,
        top = 16,
        bottom = 36;
    const max = Math.max(1, ...chart.values);
    const n = chart.values.length;
    const x = (i: number) =>
        n < 2
            ? (left + width - right) / 2
            : left + (i / (n - 1)) * (width - left - right);
    const y = (v: number) => top + (1 - v / max) * (height - top - bottom);
    const path = chart.values
        .map((v, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(v).toFixed(1)}`)
        .join(' ');
    return (
        <svg
            viewBox={`0 0 ${width} ${height}`}
            className="h-56 w-full"
            role="img"
            aria-label={aria}
        >
            {[0, 0.5, 1].map((f) => (
                <g key={f}>
                    <line
                        x1={left}
                        x2={width - right}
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
                        {`₱${whole(Math.round((max * f) / 1000))}k`}
                    </text>
                </g>
            ))}
            <path
                d={path}
                className="fill-none stroke-primary"
                strokeWidth={2}
            />
            {chart.values.map((v, i) => (
                <g key={`${chart.labels[i]}-${i}`}>
                    <circle
                        cx={x(i)}
                        cy={y(v)}
                        r={4}
                        className="fill-primary stroke-background"
                        strokeWidth={2}
                    >
                        <title>{`${chart.labels[i]}: ${money(v)}`}</title>
                    </circle>
                    <text
                        x={x(i)}
                        y={height - 12}
                        textAnchor="middle"
                        className="fill-muted-foreground text-[10px]"
                    >
                        {chart.labels[i]}
                    </text>
                </g>
            ))}
        </svg>
    );
}

export default function AnalyticsOverview({
    days,
    deptOnly,
    figures: f,
    charts,
}: Props) {
    return (
        <>
            <Head title="HR analytics" />
            <div className="space-y-6 p-4">
                <div className="space-y-2">
                    <PageTitle title="HR Analytics" fallback />
                    <Pills
                        label="Period"
                        current={String(days)}
                        items={PERIODS.map((p) => ({
                            value: String(p.value),
                            label: p.label,
                            href: BASE + query({ days: p.value }),
                        }))}
                    />
                    <p className="text-sm text-muted-foreground">
                        {deptOnly ? 'Your department only' : 'All departments'}{' '}
                        · recruitment and turnover use the selected range; HR3
                        figures use the last 30 days
                    </p>
                </div>

                <Section title="Workforce (HR4)">
                    <Stat label="Active headcount" value={whole(f.headcount)} />
                    <Stat
                        label="New hires"
                        value={whole(f.newHires)}
                        detail={`last ${days} days`}
                    />
                    <Stat
                        label="Separations"
                        value={whole(f.separated)}
                        detail={`last ${days} days`}
                    />
                    <Stat
                        label="Turnover rate"
                        value={`${f.turnover}%`}
                        detail="separations ÷ (headcount + separations)"
                    />
                </Section>

                <Section title="Recruitment (HR1)">
                    <Stat
                        label="Open job postings"
                        value={whole(f.openPostings)}
                    />
                    <Stat
                        label="Applications"
                        value={whole(f.applications)}
                        detail={`last ${days} days`}
                    />
                    <Stat
                        label="Average time to hire"
                        value={
                            f.timeToHire !== null ? `${f.timeToHire} days` : '—'
                        }
                        detail="application → hired"
                    />
                    <Stat
                        label="Offer acceptance"
                        value={f.acceptance !== null ? `${f.acceptance}%` : '—'}
                        detail="accepted ÷ answered offers"
                    />
                </Section>

                <Section title="Operations (HR3) and development (HR2)">
                    <Stat
                        label="Clock-ins"
                        value={whole(f.attendance30)}
                        detail="last 30 days"
                    />
                    <Stat
                        label="Attendance anomalies"
                        value={whole(f.anomalies30)}
                        detail={`${whole(f.late30)} late minutes in timesheets`}
                    />
                    <Stat
                        label="Approved leave days"
                        value={leaveDays(f.leave30)}
                        detail="last 30 days"
                    />
                    <Stat
                        label="Course completion"
                        value={f.completion !== null ? `${f.completion}%` : '—'}
                        detail={`${f.mandatoryGap} required course(s) not finished`}
                    />
                </Section>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Panel
                        title={
                            <>
                                Applications by stage{' '}
                                <small className="font-normal text-muted-foreground">
                                    last {days} days
                                </small>
                            </>
                        }
                    >
                        <BarChart
                            chart={charts.stages}
                            aria="Bar chart of applications by stage"
                        />
                        <ChartData chart={charts.stages} />
                    </Panel>
                    <Panel title="Headcount by department">
                        <HorizontalBars
                            chart={charts.departments}
                            aria="Bar chart of active employees by department"
                        />
                        <ChartData chart={charts.departments} />
                    </Panel>
                </div>

                <Panel
                    title={
                        <>
                            Gross payroll per released period{' '}
                            <small className="font-normal text-muted-foreground">
                                PHP
                            </small>
                        </>
                    }
                >
                    {charts.payroll.values.length > 0 ? (
                        <LineChart
                            chart={charts.payroll}
                            aria="Line chart of gross payroll per period"
                        />
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            No released payroll yet.
                        </p>
                    )}
                    <ChartData chart={charts.payroll} />
                </Panel>
            </div>
        </>
    );
}

AnalyticsOverview.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
