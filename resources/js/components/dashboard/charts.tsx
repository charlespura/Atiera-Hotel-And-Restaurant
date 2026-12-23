import { ChartColumn } from 'lucide-react';
import { Suspense, lazy } from 'react';
import { StatusBadge } from '@/components/erp';
import { money } from '@/lib/format';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import {
    Bar,
    Card,
    CardLink,
    ChartTable,
    EmptyState,
    Section,
    capitalize,
    day,
    num,
    plural,
    weekDay,
} from './parts';
import type { DashboardProps, Workforce } from './types';

const TrendChart = lazy(() => import('./trend-chart'));

const CLAIM_STATUSES = [
    'Initiated',
    'Submitted',
    'Endorsed',
    'Approved',
    'Paid',
    'Rejected',
    'Cancelled',
];

/** Today's shifts as a ring, with the number present in the middle. */
function TodayRing({
    parts,
    present,
    expected,
}: {
    parts: { key: string; value: number; label: string }[];
    present: number;
    expected: number;
}) {
    const total = parts.reduce((sum, part) => sum + part.value, 0);
    const radius = 40;
    const around = 2 * Math.PI * radius;
    const arcs = parts.map((part, index) => ({
        ...part,
        length: (part.value / Math.max(total, 1)) * around,
        before:
            (parts.slice(0, index).reduce((sum, p) => sum + p.value, 0) /
                Math.max(total, 1)) *
            around,
    }));
    return (
        <svg
            viewBox="0 0 100 100"
            className="dash-ring"
            role="img"
            aria-label={t(
                'Doughnut chart: :value1 on time, :value2 late, :value3 not in, :value4 shifts not started, out of :value5 expected employees',
                {
                    value1: parts[0].value,
                    value2: parts[1].value,
                    value3: parts[2].value,
                    value4: parts[3].value,
                    value5: expected,
                },
            )}
        >
            <circle cx={50} cy={50} r={radius} />
            {expected > 0 &&
                arcs.map((arc) => (
                    <circle
                        key={arc.key}
                        cx={50}
                        cy={50}
                        r={radius}
                        className={`is-${arc.key}`}
                        strokeDasharray={`${arc.length} ${around - arc.length}`}
                        strokeDashoffset={-arc.before}
                        transform="rotate(-90 50 50)"
                    />
                ))}
            <text x={50} y={52} textAnchor="middle" className="is-number">
                {present}
            </text>
            <text x={50} y={65} textAnchor="middle" className="is-word">
                {t('present')}
            </text>
        </svg>
    );
}

function TodayCard({
    w,
    grace,
    link,
}: {
    w: Workforce;
    grace: number;
    link: string | null;
}) {
    const state = w.today_state;
    const expected = Math.max(0, state.scheduled - state.leave);
    const parts = [
        {
            key: 'on-time',
            value: Math.max(0, state.present - state.late),
            label: t('On time'),
        },
        {
            key: 'late',
            value: state.late,
            label: t('Late'),
            title: t('More than :count minutes after shift start', {
                count: grace,
            }),
        },
        {
            key: 'not-in',
            value: state.not_in,
            label: t('Not in'),
            title: t('Shift started, no clock-in or approved leave'),
        },
        {
            key: 'upcoming',
            value: state.upcoming,
            label: t('Shift not started'),
        },
    ];
    return (
        <Card
            title={t("Today's attendance")}
            aside={<CardLink href={link}>{t('Attendance')}</CardLink>}
        >
            <p className="hr-muted">
                {t(
                    ':present present of :expected expected · approved leave excluded',
                    { present: state.present, expected },
                )}
            </p>
            <div className="dash-today-summary">
                <TodayRing
                    parts={parts}
                    present={state.present}
                    expected={expected}
                />
                <ul
                    className="dash-today-legend"
                    aria-label={t("Today's shift status")}
                >
                    {parts.map((part) => (
                        <li key={part.key} title={part.title}>
                            <span
                                className={`dash-today-swatch is-${part.key}`}
                                aria-hidden="true"
                            />
                            {part.label}
                            <strong>{part.value}</strong>
                        </li>
                    ))}
                </ul>
            </div>
        </Card>
    );
}

function TrendCard({ w, period }: { w: Workforce; period: string }) {
    const days = Object.entries(w.trend);
    return (
        <Card
            title={t('Attendance, :value1', { value1: period })}
            aside={
                <small>
                    {t('Present against expected (scheduled, not on leave)')}
                </small>
            }
        >
            <ul className="dash-legend" aria-hidden="true">
                <li>
                    <i className="is-line is-present" />
                    {t('Present')}
                </li>
                <li>
                    <i className="is-dashed" />
                    {t('Expected')}
                </li>
                <li>
                    <i className="is-late" />
                    {t('Late')}
                </li>
                <li>
                    <i className="is-absent" />
                    {t('Absent')}
                </li>
            </ul>
            {days.length === 0 ? (
                <EmptyState>
                    {t('No attendance data for this period.')}
                </EmptyState>
            ) : (
                <div className="hr-chart">
                    <Suspense
                        fallback={
                            <p className="hr-muted">{t('Loading chart…')}</p>
                        }
                    >
                        <TrendChart trend={w.trend} />
                    </Suspense>
                </div>
            )}
            <ChartTable>
                <thead>
                    <tr>
                        <th>{t('Day')}</th>
                        <th className="hr-num">{t('Expected')}</th>
                        <th className="hr-num">{t('Present')}</th>
                        <th className="hr-num">{t('Late')}</th>
                        <th className="hr-num">{t('Absent')}</th>
                        <th className="hr-num">{t('On leave')}</th>
                    </tr>
                </thead>
                <tbody>
                    {days.toReversed().map(([date, row]) => (
                        <tr key={date}>
                            <td>{weekDay(date)}</td>
                            <td className="hr-num">
                                {row.scheduled - row.leave}
                            </td>
                            <td className="hr-num">{row.present}</td>
                            <td className="hr-num">{row.late}</td>
                            <td className="hr-num">{row.absent}</td>
                            <td className="hr-num">{row.leave}</td>
                        </tr>
                    ))}
                </tbody>
            </ChartTable>
        </Card>
    );
}

/** Leave days per start month; months ahead are lighter (booked). */
function LeaveCard({ w, thisMonth }: { w: Workforce; thisMonth: string }) {
    const months = Object.entries(w.leave_months);
    const max = Math.max(1, ...months.map(([, month]) => month.days));
    const name = (month: string) =>
        day(month + '-01', { month: 'short', year: 'numeric' });
    return (
        <Card
            title={t('Leave days by month')}
            aside={<small>{t('Approved leave by start month')}</small>}
        >
            <div className="dash-bars">
                {months.map(([month, row]) => (
                    <div
                        key={month}
                        className={cn(month > thisMonth && 'is-ahead')}
                    >
                        <Bar
                            label={
                                month > thisMonth
                                    ? t(':month (booked)', {
                                          month: name(month),
                                      })
                                    : name(month)
                            }
                            value={row.days}
                            max={max}
                            text={t(':month: :days day(s), :count request(s)', {
                                month: name(month),
                                days: num(row.days),
                                count: row.requests,
                            })}
                        />
                    </div>
                ))}
            </div>
        </Card>
    );
}

function HeadcountCard({ w }: { w: Workforce }) {
    const max = Math.max(1, ...w.headcount.map((row) => Number(row.n)));
    const bar = (row: { label: string; n: number | string }) => (
        <Bar
            key={row.label}
            label={row.label.trim()}
            value={Number(row.n)}
            max={max}
            text={`${row.label.trim()}: ${Number(row.n)}`}
        />
    );
    return (
        <Card
            title={
                w.headcount_by === 'position'
                    ? t('Headcount by position')
                    : t('Headcount by department')
            }
            aside={<small>{t('Active and on leave')}</small>}
        >
            {w.headcount.length === 0 ? (
                <EmptyState>{t('No employees in this view.')}</EmptyState>
            ) : (
                <div className="dash-bars">
                    {w.headcount.slice(0, 8).map(bar)}
                    {w.headcount.length > 8 && (
                        <details className="dash-more-rows">
                            <summary>
                                {t('Show :count more', {
                                    count: w.headcount.length - 8,
                                })}
                            </summary>
                            {w.headcount.slice(8).map(bar)}
                        </details>
                    )}
                </div>
            )}
        </Card>
    );
}

function ClaimsCard({
    w,
    period,
    link,
}: {
    w: Workforce;
    period: string;
    link: string | null;
}) {
    const claims = Object.values(w.claims);
    const total = claims.reduce((n, claim) => n + claim.count, 0);
    const foreign = claims.reduce((n, claim) => n + claim.foreign, 0);
    return (
        <Card
            title={t('Claims filed')}
            aside={
                link ? (
                    <CardLink href={link}>{t('Claims')}</CardLink>
                ) : (
                    <small>{capitalize(period)}</small>
                )
            }
        >
            {total === 0 ? (
                <EmptyState>
                    {t('No claims filed in the :period.', { period })}
                </EmptyState>
            ) : (
                <div>
                    {CLAIM_STATUSES.filter((status) => w.claims[status]).map(
                        (status) => (
                            <div key={status} className="dash-status-row">
                                <span>
                                    <StatusBadge status={status} />
                                </span>
                                <span className="hr-num">
                                    {w.claims[status].count}
                                </span>
                                <span className="hr-num">
                                    {money(w.claims[status].amount)}
                                </span>
                            </div>
                        ),
                    )}
                    <p className="dash-foot">
                        {t(':claims in the :period.', {
                            claims: plural(total, 'claim'),
                            period,
                        })}
                        {foreign > 0 &&
                            t(
                                ' Amounts add up peso claims only; :value1 in other currencies are counted, not added.',
                                { value1: foreign },
                            )}
                    </p>
                </div>
            )}
        </Card>
    );
}

/** The workforce charts, last on the page. */
export function Charts({
    props,
    w,
    period,
}: {
    props: DashboardProps;
    w: Workforce;
    period: string;
}) {
    return (
        <Section
            id="dash-charts-title"
            icon={ChartColumn}
            title={t('Charts')}
            note={t('Attendance, leave, headcount and claims · :period', {
                period,
            })}
        >
            <div className="dash-stack">
                <div className="dash-grid dash-grid-2-1">
                    <TrendCard w={w} period={period} />
                    <TodayCard
                        w={w}
                        grace={props.grace}
                        link={props.links.time}
                    />
                </div>
                <div className="dash-grid dash-grid-3">
                    <LeaveCard w={w} thisMonth={props.thisMonth} />
                    <HeadcountCard w={w} />
                    <ClaimsCard
                        w={w}
                        period={period}
                        link={props.links.claims}
                    />
                </div>
            </div>
        </Section>
    );
}
