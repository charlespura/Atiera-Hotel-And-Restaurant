import { tk, t as translate  } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router } from "@inertiajs/react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    linkClass,
    Notice,
    Panel,
    Stat,
    Stats,
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";
import { money } from "@/lib/format";

type Rooms = {
    rooms: number;
    available: number;
    sold: number;
    revenue: number;
    occupancy: number;
    adr: number;
    revpar: number;
};
type Revenue = {
    rooms: number;
    fnb: number;
    banquets: number;
    other: number;
    total: number;
};
type Trend = {
    labels: string[];
    days: string[];
    rooms: number[];
    fnb: number[];
    other: number[];
    occupancy: number[];
};
type Figures = {
    rooms: Rooms;
    roomsBefore: Rooms;
    revenue: Revenue;
    revenueBefore: Revenue;
    restaurant: {
        bills: number;
        covers: number;
        sales: number;
        service_charge: number;
        average_check: number;
    };
    labor: number;
    laborPct: number | null;
    today: {
        in_house: number;
        occupancy_tonight: number;
        arrivals: number;
        departures: number;
        out_of_order: number;
        headcount: number;
        clocked_in: number;
        on_leave: number;
        open_tables: number;
        table_bookings: number;
        trips: number;
        events_week: { events: number; guests: number };
    };
    money: {
        cash: number;
        receivables: number;
        payables: number;
        service_charge: number;
        budget: number;
        budget_used: number;
        budget_pct: number | null;
        year: number;
    };
    logistics: {
        low_stock: number;
        open_pos: number;
        open_po_value: number;
        work_orders: number;
        vehicles: number;
    };
    waiting: Record<string, [string, number, number][]>;
    waitingTotal: number;
    highSecurityAlerts: number;
    trend: Trend;
};
type Props = {
    month: string;
    maxMonth: string;
    periodLabel: string;
    compareLabel: string;
    figures: Figures;
    escalationDays: number;
};

const base = "/shared/executive/dashboard";
/** Validated categorical palette (light / dark), in fixed order: rooms, food and beverage, banquets and other. */
const SERIES = [
    {
        key: "rooms",
        label: tk("Rooms"),
        className: "fill-[#2a78d6] dark:fill-[#3987e5]",
        swatch: "bg-[#2a78d6] dark:bg-[#3987e5]",
    },
    {
        key: "fnb",
        label: tk("Food and beverage"),
        className: "fill-[#eb6834] dark:fill-[#d95926]",
        swatch: "bg-[#eb6834] dark:bg-[#d95926]",
    },
    {
        key: "other",
        label: tk("Banquets and other"),
        className: "fill-[#1baf7a] dark:fill-[#199e70]",
        swatch: "bg-[#1baf7a] dark:bg-[#199e70]",
    },
] as const;

const pct = (v: number | null) =>
    v === null ? "—" : `${Number(v.toFixed(1))}%`;
const whole = (n: number) => Number(n).toLocaleString("en-US");

/** exec_delta(): change against the same days of the month before. */
function delta(
    now: number,
    before: number,
    kind: "count" | "money" | "points" = "count",
): string {
    const diff = now - before;
    if (Math.abs(before) < 0.005 && Math.abs(now) >= 0.005)
        return "No figures for the month before";
    if (Math.abs(diff) < 0.005) return "Same as the month before";
    const sign = diff > 0 ? "+" : "−";
    if (kind === "points")
        return `${sign}${Math.abs(diff).toFixed(1)} pts vs the month before`;
    if (kind === "money") {
        return `${sign}${money(Math.abs(diff))}${before > 0 ? ` (${sign}${Math.round((Math.abs(diff) / before) * 100)}%)` : ""} vs the month before`;
    }
    return `${sign}${whole(Math.round(Math.abs(diff)))} vs the month before`;
}

function Tile({
    label,
    value,
    note,
    href,
}: {
    label: string;
    value: string;
    note: string;
    href?: string;
}) {
    return (
        <Stat
            label={label}
            value={value}
            detail={
                <>
                    {note}
                    {href && (
                        <>
                            {translate(" · ")}
                            <a className={linkClass} href={href}>
                                {translate("Open")}</a>
                        </>
                    )}
                </>
            }
        />
    );
}

const W = 640;
const H = 240;
const LEFT = 52;
const RIGHT = 8;
const TOP = 12;
const BOTTOM = 28;
const tickEvery = (n: number) => Math.max(1, Math.ceil(n / 8));

/** Stacked daily revenue; hover a day for its streams and total. */
function RevenueChart({ trend }: { trend: Trend }) {
    const [hover, setHover] = useState<number | null>(null);
    const n = trend.labels.length;
    const totals = trend.labels.map(
        (_, i) => trend.rooms[i] + trend.fnb[i] + trend.other[i],
    );
    const max = Math.max(1, ...totals);
    const slot = (W - LEFT - RIGHT) / Math.max(n, 1);
    const bar = Math.min(18, slot - 2);
    const y = (v: number) => TOP + (1 - v / max) * (H - TOP - BOTTOM);
    return (
        <div className="relative">
            <svg
                viewBox={`0 0 ${W} ${H}`}
                className="h-60 w-full"
                role="img"
                aria-label={translate("Stacked bar chart of daily revenue by stream for the last 30 days")}
                onMouseLeave={() => setHover(null)}
            >
                {[0, 0.5, 1].map((f) => (
                    <g key={f}>
                        <line
                            x1={LEFT}
                            x2={W - RIGHT}
                            y1={y(max * f)}
                            y2={y(max * f)}
                            className="stroke-border"
                        />
                        <text
                            x={LEFT - 6}
                            y={y(max * f) + 4}
                            textAnchor="end"
                            className="fill-muted-foreground text-[10px]"
                        >
                            {translate("₱:value1k", { value1: whole(Math.round((max * f) / 1000)) })}
                        </text>
                    </g>
                ))}
                {trend.labels.map((label, i) => {
                    const cx = LEFT + slot * i + slot / 2;
                    let acc = 0;
                    return (
                        <g
                            key={trend.days[i]}
                            onMouseEnter={() => setHover(i)}
                            opacity={hover === null || hover === i ? 1 : 0.55}
                        >
                            <rect
                                x={LEFT + slot * i}
                                y={TOP}
                                width={slot}
                                height={H - TOP - BOTTOM}
                                fill="transparent"
                            />
                            {SERIES.map((s) => {
                                const v = trend[s.key][i];
                                if (v <= 0) return null;
                                const y0 = y(acc);
                                acc += v;
                                const y1 = y(acc);
                                return (
                                    <rect
                                        key={s.key}
                                        x={cx - bar / 2}
                                        y={y1}
                                        width={bar}
                                        height={Math.max(0, y0 - y1 - 1)}
                                        rx={2}
                                        className={s.className}
                                    />
                                );
                            })}
                            {i % tickEvery(n) === 0 && (
                                <text
                                    x={cx}
                                    y={H - 8}
                                    textAnchor="middle"
                                    className="fill-muted-foreground text-[10px]"
                                >
                                    {label}
                                </text>
                            )}
                        </g>
                    );
                })}
            </svg>
            {hover !== null && (
                <div className="pointer-events-none absolute top-1 right-1 rounded-md border bg-popover px-3 py-2 text-xs shadow">
                    <div className="mb-1 font-semibold">
                        {trend.labels[hover]}
                    </div>
                    {SERIES.map((s) => (
                        <div key={s.key} className="flex items-center gap-2">
                            <i
                                className={`inline-block size-2.5 rounded-sm ${s.swatch}`}
                            />
                            {translate(s.label)}: {money(trend[s.key][hover])}
                        </div>
                    ))}
                    <div className="mt-1 font-medium">
                        {translate("Total:")} {money(totals[hover])}
                    </div>
                </div>
            )}
        </div>
    );
}

/** Daily occupancy line; hover a day for its value. */
function OccupancyChart({ trend }: { trend: Trend }) {
    const [hover, setHover] = useState<number | null>(null);
    const n = trend.occupancy.length;
    const max = Math.max(100, ...trend.occupancy);
    const x = (i: number) =>
        n < 2
            ? (LEFT + W - RIGHT) / 2
            : LEFT + (i / (n - 1)) * (W - LEFT - RIGHT);
    const y = (v: number) => TOP + (1 - v / max) * (H - TOP - BOTTOM);
    const path = trend.occupancy
        .map((v, i) => `${i ? "L" : "M"}${x(i).toFixed(1)},${y(v).toFixed(1)}`)
        .join(" ");
    const step = n > 1 ? (W - LEFT - RIGHT) / (n - 1) : W;
    return (
        <div className="relative">
            <svg
                viewBox={`0 0 ${W} ${H}`}
                className="h-60 w-full"
                role="img"
                aria-label={translate("Line chart of daily occupancy percent for the last 30 days")}
                onMouseLeave={() => setHover(null)}
            >
                {[0, 0.5, 1].map((f) => (
                    <g key={f}>
                        <line
                            x1={LEFT}
                            x2={W - RIGHT}
                            y1={y(max * f)}
                            y2={y(max * f)}
                            className="stroke-border"
                        />
                        <text
                            x={LEFT - 6}
                            y={y(max * f) + 4}
                            textAnchor="end"
                            className="fill-muted-foreground text-[10px]"
                        >
                            {`${Math.round(max * f)}%`}
                        </text>
                    </g>
                ))}
                <path
                    d={path}
                    fill="none"
                    strokeWidth={2}
                    className="stroke-[#2a78d6] dark:stroke-[#3987e5]"
                />
                {hover !== null && (
                    <>
                        <line
                            x1={x(hover)}
                            x2={x(hover)}
                            y1={TOP}
                            y2={H - BOTTOM}
                            className="stroke-muted-foreground"
                            strokeDasharray="3 3"
                        />
                        <circle
                            cx={x(hover)}
                            cy={y(trend.occupancy[hover])}
                            r={5}
                            strokeWidth={2}
                            className="fill-[#2a78d6] stroke-background dark:fill-[#3987e5]"
                        />
                    </>
                )}
                {trend.labels.map((label, i) => (
                    <g key={trend.days[i]}>
                        <rect
                            x={x(i) - step / 2}
                            y={TOP}
                            width={step}
                            height={H - TOP - BOTTOM}
                            fill="transparent"
                            onMouseEnter={() => setHover(i)}
                        />
                        {i % tickEvery(n) === 0 && (
                            <text
                                x={x(i)}
                                y={H - 8}
                                textAnchor="middle"
                                className="fill-muted-foreground text-[10px]"
                            >
                                {label}
                            </text>
                        )}
                    </g>
                ))}
            </svg>
            {hover !== null && (
                <div className="pointer-events-none absolute top-1 right-1 rounded-md border bg-popover px-3 py-2 text-xs shadow">
                    <span className="font-semibold">{trend.labels[hover]}</span>{" "}
                    {translate("· Occupancy:")} {trend.occupancy[hover]}%
                </div>
            )}
        </div>
    );
}

function TrendTable({
    trend,
    occupancy,
}: {
    trend: Trend;
    occupancy?: boolean;
}) {
    return (
        <details className="mt-2 text-sm">
            <summary className="cursor-pointer text-muted-foreground">
                {translate("Show as table")}</summary>
            <div className="mt-2 max-h-72 overflow-auto rounded border">
                <table className="ui-table w-full text-left [&_td]:px-2 [&_td]:py-1 [&_th]:px-2 [&_th]:py-1">
                    <thead className="bg-muted/50">
                        <tr>
                            <th>{translate("Day")}</th>
                            {occupancy ? (
                                <th className="text-right">{translate("Occupancy")}</th>
                            ) : (
                                <>
                                    {SERIES.map((s) => (
                                        <th key={s.key} className="text-right">
                                            {translate(s.label)}
                                        </th>
                                    ))}
                                    <th className="text-right">{translate("Total")}</th>
                                </>
                            )}
                        </tr>
                    </thead>
                    <tbody>
                        {trend.labels.map((label, i) => (
                            <tr key={trend.days[i]} className="border-t">
                                <td>{label}</td>
                                {occupancy ? (
                                    <td className="text-right tabular-nums">
                                        {pct(trend.occupancy[i])}
                                    </td>
                                ) : (
                                    <>
                                        {SERIES.map((s) => (
                                            <td
                                                key={s.key}
                                                className="text-right tabular-nums"
                                            >
                                                {money(trend[s.key][i])}
                                            </td>
                                        ))}
                                        <td className="text-right tabular-nums">
                                            {money(
                                                trend.rooms[i] +
                                                    trend.fnb[i] +
                                                    trend.other[i],
                                            )}
                                        </td>
                                    </>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </details>
    );
}

export default function ExecutiveDashboard(props: Props) {
    const f = props.figures;
    const [month, setMonth] = useState(props.month);
    function show(event: FormEvent) {
        event.preventDefault();
        router.get(base, { month });
    }
    const kv =
        "grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-2 text-sm [&_dt]:text-muted-foreground [&_dd]:text-right";
    return (
        <>
            <Head title={translate("GM dashboard")} />
            <div className="space-y-4">
                <PageTitle title={translate("GM dashboard")} fallback />
                {f.highSecurityAlerts > 0 && (
                    <Notice tone="danger">
                        <strong>
                            {f.highSecurityAlerts}  {translate("unchecked High security alert")}{f.highSecurityAlerts === 1 ? "" : "s"}.
                        </strong>{" "}
                        <a
                            className={linkClass}
                            href="/shared/settings/security-alerts"
                        >
                            {translate("Review security alerts")}</a>
                    </Notice>
                )}
                <form
                    onSubmit={show}
                    aria-label={translate("Period")}
                    className="flex flex-wrap items-center gap-2 text-sm"
                >
                    <label htmlFor="gm-month" className="text-muted-foreground">
                        {translate("Period")}</label>
                    <Input
                        id="gm-month"
                        type="month"
                        className="w-44"
                        value={month}
                        max={props.maxMonth}
                        onChange={(e) => setMonth(e.target.value)}
                    />
                    <Button variant="outline" type="submit">
                        {translate("Show")}</Button>
                    <span className="text-muted-foreground">
                        {props.periodLabel}  {translate("· compared with")} {props.compareLabel}
                    </span>
                </form>

                <h2 className="text-base font-semibold">{translate("Hotel and revenue")}</h2>
                <Stats>
                    <Tile
                        label={translate("Occupancy")}
                        value={pct(f.rooms.occupancy)}
                        note={translate(":value1 of :value2 room nights · :value3", { value1: f.rooms.sold, value2: whole(f.rooms.available), value3: delta(f.rooms.occupancy, f.roomsBefore.occupancy, "points") })}
                        href="/core1/hotel/rooms"
                    />
                    <Tile
                        label={translate("ADR (average daily rate)")}
                        value={money(f.rooms.adr)}
                        note={delta(f.rooms.adr, f.roomsBefore.adr, "money")}
                    />
                    <Tile
                        label={translate("RevPAR")}
                        value={money(f.rooms.revpar)}
                        note={translate("Room revenue per available room night · :value1", { value1: delta(f.rooms.revpar, f.roomsBefore.revpar, "money") })}
                    />
                    <Tile
                        label={translate("Total revenue")}
                        value={money(f.revenue.total)}
                        note={translate("Without VAT · :value1", { value1: delta(f.revenue.total, f.revenueBefore.total, "money") })}
                        href="/fin/financials/reports"
                    />
                </Stats>
                <Stats>
                    <Tile
                        label={translate("Food and beverage")}
                        value={money(f.revenue.fnb)}
                        note={translate(":value1 bills · :value2 covers · average check :value3", { value1: f.restaurant.bills, value2: whole(f.restaurant.covers), value3: money(f.restaurant.average_check) })}
                        href="/core2/restaurant/pos"
                    />
                    <Tile
                        label={translate("Banquets and events")}
                        value={money(f.revenue.banquets)}
                        note={translate(":value1 event(s) in the next 7 days · :value2 guests", { value1: f.today.events_week.events, value2: whole(f.today.events_week.guests) })}
                        href="/core2/restaurant/banquets"
                    />
                    <Tile
                        label={translate("Labor cost")}
                        value={pct(f.laborPct)}
                        note={translate(":value1 payroll for work in the period (incl. employer share) of revenue", { value1: money(f.labor) })}
                    />
                    <Tile
                        label={translate("Waiting for a decision")}
                        value={String(f.waitingTotal)}
                        note={
                            f.waitingTotal
                                ? translate("Across all departments, see below")
                                : translate("Nothing waiting anywhere")
                        }
                    />
                </Stats>
                <div className="grid gap-4 lg:grid-cols-2">
                    <Panel title={translate("Revenue, last 30 days · without VAT, by day, from the general ledger")}>
                        <ul
                            className="mb-2 flex flex-wrap gap-4 text-sm text-muted-foreground"
                            aria-label={translate("Legend")}
                        >
                            {SERIES.map((s) => (
                                <li
                                    key={s.key}
                                    className="inline-flex items-center gap-1.5"
                                >
                                    <i
                                        className={`inline-block size-2.5 rounded-sm ${s.swatch}`}
                                        aria-hidden
                                    />
                                    {translate(s.label)}
                                </li>
                            ))}
                        </ul>
                        <RevenueChart trend={f.trend} />
                        <TrendTable trend={f.trend} />
                    </Panel>
                    <Panel
                        title={translate("Occupancy, last 30 days · room nights sold ÷ :value1 rooms", { value1: f.rooms.rooms })}
                    >
                        <OccupancyChart trend={f.trend} />
                        <TrendTable trend={f.trend} occupancy />
                    </Panel>
                </div>

                <h2 className="text-base font-semibold">{translate("Today")}</h2>
                <Stats>
                    <Tile
                        label={translate("In-house tonight")}
                        value={`${f.today.in_house} room(s)`}
                        note={translate(":value1 occupancy · :value2 arrival(s), :value3 departure(s)", { value1: pct(f.today.occupancy_tonight), value2: f.today.arrivals, value3: f.today.departures })}
                        href="/core1/hotel/frontdesk"
                    />
                    <Tile
                        label={translate("Staff")}
                        value={`${f.today.clocked_in} clocked in`}
                        note={translate(":value1 active · :value2 on leave today", { value1: f.today.headcount, value2: f.today.on_leave })}
                        href="/hr3/time-attendance/time"
                    />
                    <Tile
                        label={translate("Restaurant")}
                        value={`${f.today.open_tables} open bill(s)`}
                        note={translate(":value1 table booking(s) today", { value1: f.today.table_bookings })}
                        href="/core2/restaurant/tables"
                    />
                    <Tile
                        label={translate("Rooms out of order")}
                        value={String(f.today.out_of_order)}
                        note={translate(":value1 vehicle trip(s) today", { value1: f.today.trips })}
                        href="/core1/hotel/housekeeping"
                    />
                </Stats>
                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <Panel title={translate("Money today · from the general ledger")}>
                        <dl className={kv}>
                            <dt>{translate("Cash and bank")}</dt>
                            <dd>
                                <strong>{money(f.money.cash)}</strong>
                            </dd>
                            <dt>{translate("Owed by guests and companies")}</dt>
                            <dd>{money(f.money.receivables)}</dd>
                            <dt>{translate("Owed to suppliers")}</dt>
                            <dd>{money(f.money.payables)}</dd>
                            <dt>{translate("Service charge for staff")}</dt>
                            <dd>
                                {money(f.money.service_charge)}{" "}
                                <small className="text-muted-foreground">
                                    {translate("collected, waiting for the next payroll")}</small>
                            </dd>
                            <dt>{translate("Budget used in")} {f.money.year}</dt>
                            <dd>
                                {f.money.budget_pct === null
                                    ? translate("No budget set")
                                    : translate(":value1 · :value2 of :value3", { value1: pct(f.money.budget_pct), value2: money(f.money.budget_used), value3: money(f.money.budget) })}
                            </dd>
                        </dl>
                        <h3 className="mt-4 mb-2 text-sm font-semibold">
                            {translate("Logistics")}</h3>
                        <dl className={kv}>
                            <dt>{translate("Items at or below reorder level")}</dt>
                            <dd>{f.logistics.low_stock}</dd>
                            <dt>{translate("Open purchase orders")}</dt>
                            <dd>
                                {f.logistics.open_pos}  {translate("·")}{" "}
                                {money(f.logistics.open_po_value)}
                            </dd>
                            <dt>{translate("Open work orders")}</dt>
                            <dd>{f.logistics.work_orders}</dd>
                        </dl>
                    </Panel>
                    <Panel title={translate("Waiting for a decision · company-wide, by department · oldest in days")}>
                        <div className="ui-table-scroll overflow-x-auto rounded-lg border">
                            <table className="ui-table w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                <thead className="border-b bg-muted/40">
                                    <tr>
                                        <th>{translate("Department")}</th>
                                        <th>{translate("Kind")}</th>
                                        <th className="text-right">{translate("Waiting")}</th>
                                        <th className="text-right">{translate("Oldest")}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {Object.entries(f.waiting).flatMap(
                                        ([department, list]) =>
                                            list.map(
                                                ([label, count, oldest], i) => (
                                                    <tr
                                                        key={`${department}-${label}`}
                                                        className="border-b last:border-0"
                                                    >
                                                        <td>
                                                            {i === 0 ? (
                                                                <strong>
                                                                    {department}
                                                                </strong>
                                                            ) : null}
                                                        </td>
                                                        <td>{label}</td>
                                                        <td className="text-right tabular-nums">
                                                            {count}
                                                        </td>
                                                        <td className="text-right whitespace-nowrap tabular-nums">
                                                            {oldest >=
                                                                props.escalationDays && (
                                                                <StatusBadge status="Overdue" />
                                                            )}{" "}
                                                            {oldest}  {translate("d")}</td>
                                                    </tr>
                                                ),
                                            ),
                                    )}
                                    {Object.keys(f.waiting).length === 0 && (
                                        <tr>
                                            <td
                                                colSpan={4}
                                                className="text-muted-foreground"
                                            >
                                                {translate("Nothing is waiting for a decision.")}</td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </Panel>
                </div>
            </div>
        </>
    );
}

ExecutiveDashboard.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
