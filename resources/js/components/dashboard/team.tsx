import { router } from '@inertiajs/react';
import { LogIn, Plane, Receipt, Users } from 'lucide-react';
import { useState } from 'react';
import { Select, StatusBadge } from '@/components/erp';
import { money } from '@/lib/format';
import { t } from '@/lib/i18n';
import {
    Avatar,
    Badge,
    Card,
    CardLink,
    EmptyState,
    FilterPills,
    Kpi,
    List,
    ListRow,
    Section,
    capitalize,
    day,
    num,
    pct,
    plural,
    shortDay,
    weekDay,
} from './parts';
import type { DashboardProps, Workforce } from './types';

/** Lines of recent activity shown at first. */
const ACTIVITY = 6;
type ActivityKind = 'all' | Workforce['activity'][number]['type'];
const ACTIVITY_LOOK = {
    attendance: { icon: LogIn, tone: 'success' },
    leave: { icon: Plane, tone: 'purple' },
    claim: { icon: Receipt, tone: 'warning' },
} as const;

/** Department (company scope only) and period; both reload the figures and the charts below. */
function Filters({ props }: { props: DashboardProps }) {
    const show = (dept: string, days: number) =>
        router.get(
            '/shared/dashboard',
            {
                ...(dept ? { dept } : {}),
                ...(days === 30 ? {} : { days }),
            },
            { preserveScroll: true },
        );
    return (
        <div className="dash-filters">
            {props.departments.length > 0 && (
                <Select
                    aria-label={t('Department')}
                    value={props.department}
                    blank={t('All departments')}
                    options={props.departments.map((department) => ({
                        value: department.department_id,
                        label: department.name,
                    }))}
                    onChange={(event) => show(event.target.value, props.days)}
                />
            )}
            <Select
                aria-label={t('Period')}
                value={props.days}
                options={props.periods.map((days) => ({
                    value: String(days),
                    label: t('Last :count days', { count: days }),
                }))}
                onChange={(event) =>
                    show(props.department, Number(event.target.value))
                }
            />
        </div>
    );
}

function TeamFigures({
    props,
    w,
    period,
}: {
    props: DashboardProps;
    w: Workforce;
    period: string;
}) {
    const { links } = props;
    const { people, open_claims: open } = w;
    const pesoClaims = open.count - open.foreign;
    const claimNotes = [
        pesoClaims > 0 &&
            t(':amount in :claims', {
                amount: money(open.amount),
                claims: plural(pesoClaims, 'peso claim'),
            }),
        open.foreign > 0 &&
            t(':count in other currencies', { count: open.foreign }),
    ].filter(Boolean);
    return (
        <div className="dash-kpis">
            <Kpi
                label={t('Headcount')}
                icon="users"
                value={people.active + people.on_leave}
                href={links.employees}
                note={[
                    t(':count active', { count: people.active }),
                    t(':count on leave', { count: people.on_leave }),
                    people.new_this_month > 0 &&
                        t(':count joined this month', {
                            count: people.new_this_month,
                        }),
                ]
                    .filter(Boolean)
                    .join(' · ')}
            />
            <Kpi
                label={t('On leave today')}
                icon="plane"
                value={w.today_state.on_leave}
                href={links.leave}
                note={
                    w.pending_leave
                        ? t(':value1 waiting for a decision', {
                              value1: plural(w.pending_leave, 'leave request'),
                          })
                        : t('No leave requests waiting')
                }
            />
            <Kpi
                label={t('Attendance rate')}
                icon="activity"
                value={pct(w.rate)}
                href={
                    links.exceptions && w.anomalies.count
                        ? links.exceptions
                        : links.time
                }
                note={[
                    t('On time :rate', { rate: pct(w.on_time_rate) }),
                    period,
                    w.anomalies.count > 0 &&
                        plural(w.anomalies.count, 'open exception'),
                ]
                    .filter(Boolean)
                    .join(' · ')}
                extra={
                    <div className="dash-meter" aria-hidden="true">
                        <span
                            className="m-main"
                            style={{ width: `${w.rate ?? 0}%` }}
                        />
                    </div>
                }
            />
            <Kpi
                label={t('Open claims')}
                icon="receipt"
                value={open.count}
                href={links.claims}
                note={
                    open.count
                        ? t(':claims, not yet decided', {
                              claims: claimNotes.join(' · '),
                          })
                        : t('Nothing waiting for a decision')
                }
            />
            {people.payroll !== null && (
                <Kpi
                    label={t('Monthly basic pay')}
                    icon="wallet"
                    value={money(people.payroll)}
                    note={t('Salaries of active staff in this view')}
                    href={links.employees}
                />
            )}
        </div>
    );
}

function WhosOut({ w, link }: { w: Workforce; link: string | null }) {
    return (
        <Card
            title={t("Who's out, next 14 days")}
            aside={<CardLink href={link}>{t('Leave')}</CardLink>}
        >
            {w.leave_soon.length === 0 ? (
                <EmptyState>
                    {t('No approved leave in the next 14 days.')}
                </EmptyState>
            ) : (
                <List>
                    {w.leave_soon.map((row) => (
                        <ListRow
                            key={row.employee_id + row.start_date}
                            lead={<Avatar>{row.initials}</Avatar>}
                            title={row.name}
                            sub={`${row.leave_name} · ${t(':count day(s)', { count: num(row.total_days) })}`}
                            end={
                                <>
                                    {row.start_date <= w.today ? (
                                        <Badge tone="purple">
                                            {t('Out today')}
                                        </Badge>
                                    ) : (
                                        <strong>
                                            {weekDay(row.start_date)}
                                        </strong>
                                    )}
                                    <div>
                                        {row.end_date === row.start_date
                                            ? t('one day')
                                            : t('until :value1', {
                                                  value1: shortDay(
                                                      row.end_date,
                                                  ),
                                              })}
                                    </div>
                                </>
                            }
                        />
                    ))}
                </List>
            )}
        </Card>
    );
}

function AttendanceWatch({
    w,
    period,
    grace,
}: {
    w: Workforce;
    period: string;
    grace: number;
}) {
    return (
        <Card
            title={t('Attendance watch')}
            aside={<small>{capitalize(period)}</small>}
        >
            {w.watch.length === 0 ? (
                <EmptyState>
                    {t('No late arrivals or absences in the :period.', {
                        period,
                    })}
                </EmptyState>
            ) : (
                <>
                    <List>
                        {w.watch.map((row, index) => (
                            <ListRow
                                key={index}
                                lead={<Avatar>{row.initials}</Avatar>}
                                title={row.name}
                                sub={[
                                    row.department ?? '—',
                                    row.late > 0 &&
                                        t('avg :minutes min late', {
                                            minutes: Math.round(
                                                row.late_minutes / row.late,
                                            ),
                                        }),
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                                end={
                                    <span className="hr-actions">
                                        {row.absent > 0 && (
                                            <Badge tone="danger">
                                                {t(':count absent', {
                                                    count: row.absent,
                                                })}
                                            </Badge>
                                        )}
                                        {row.late > 0 && (
                                            <Badge tone="warning">
                                                {t(':count late', {
                                                    count: row.late,
                                                })}
                                            </Badge>
                                        )}
                                    </span>
                                }
                            />
                        ))}
                    </List>
                    <p className="dash-foot">
                        {t(
                            'Absent: scheduled, no clock-in and no approved leave. Late: more than :count min after the shift started.',
                            { count: grace },
                        )}
                    </p>
                </>
            )}
        </Card>
    );
}

function RecentlyHired({ w, props }: { w: Workforce; props: DashboardProps }) {
    const { links } = props;
    return (
        <Card
            title={t('Recently hired')}
            aside={
                <CardLink href={links.employees}>{t('All employees')}</CardLink>
            }
        >
            {w.hired.length === 0 ? (
                <EmptyState>{t('No employees in this view.')}</EmptyState>
            ) : (
                <List>
                    {w.hired.map((row) => (
                        <ListRow
                            key={row.employee_id}
                            lead={<Avatar>{row.initials}</Avatar>}
                            title={
                                links.details ? (
                                    <a
                                        href={`${links.details}?id=${encodeURIComponent(row.employee_id)}`}
                                    >
                                        {row.name}
                                    </a>
                                ) : (
                                    row.name
                                )
                            }
                            sub={
                                [row.position, row.department]
                                    .filter(Boolean)
                                    .join(' · ') || row.employee_code
                            }
                            end={
                                <>
                                    <strong>
                                        {day(row.hire_date, {
                                            month: 'short',
                                            day: 'numeric',
                                            year: 'numeric',
                                        })}
                                    </strong>
                                    {row.salary_amount !== undefined &&
                                        money(row.salary_amount)}
                                </>
                            }
                        />
                    ))}
                </List>
            )}
        </Card>
    );
}

function RecentActivity({ w }: { w: Workforce }) {
    const [kind, setKind] = useState<ActivityKind>('all');
    const [all, setAll] = useState(false);
    const items = w.activity.filter(
        (item) => kind === 'all' || item.type === kind,
    );
    const kinds: { key: ActivityKind; label: string }[] = [
        { key: 'all', label: t('All') },
        { key: 'attendance', label: t('Clock-ins') },
        { key: 'leave', label: t('Leave') },
        { key: 'claim', label: t('Claims') },
    ];
    return (
        <Card
            title={t('Recent activity')}
            aside={
                <FilterPills
                    label={t('Filter activity')}
                    active={kind}
                    onChange={setKind}
                    items={kinds}
                />
            }
        >
            {items.length === 0 ? (
                <EmptyState>
                    {w.activity.length
                        ? t('Nothing of this kind recently.')
                        : t('No activity yet.')}
                </EmptyState>
            ) : (
                <List>
                    {items
                        .slice(0, all ? undefined : ACTIVITY)
                        .map((item, index) => {
                            const { icon: Glyph, tone } =
                                ACTIVITY_LOOK[item.type];
                            return (
                                <ListRow
                                    key={index}
                                    lead={
                                        <Avatar tone={tone}>
                                            <Glyph />
                                        </Avatar>
                                    }
                                    title={item.who}
                                    sub={item.what}
                                    end={
                                        <>
                                            {item.tone ? (
                                                <Badge tone={item.tone}>
                                                    {item.status}
                                                </Badge>
                                            ) : (
                                                <StatusBadge
                                                    status={item.status}
                                                />
                                            )}
                                            <div>
                                                <time
                                                    dateTime={item.at.replace(
                                                        ' ',
                                                        'T',
                                                    )}
                                                    title={item.when}
                                                >
                                                    {item.ago}
                                                </time>
                                            </div>
                                        </>
                                    }
                                />
                            );
                        })}
                </List>
            )}
            {items.length > ACTIVITY && (
                <button
                    type="button"
                    className="hr-link"
                    aria-expanded={all}
                    onClick={() => setAll(!all)}
                >
                    {all
                        ? t('Show fewer')
                        : t('Show :count more', {
                              count: items.length - ACTIVITY,
                          })}
                </button>
            )}
        </Card>
    );
}

/** The team or the whole company: figures first, then the people to follow up. The charts come after (charts.tsx). */
export function TeamView({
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
            id="dash-team-title"
            icon={Users}
            title={
                props.scope === 'all'
                    ? props.filteredName || t('Workforce')
                    : t('My team')
            }
            note={
                props.scope === 'department' && props.departmentName
                    ? t('Attendance, leave and claims for :name · :period', {
                          name: props.departmentName,
                          period,
                      })
                    : t('Attendance, leave and claims · :period', { period })
            }
            actions={<Filters props={props} />}
        >
            <div className="dash-stack">
                <TeamFigures props={props} w={w} period={period} />
                <div className="dash-grid dash-grid-3">
                    <WhosOut w={w} link={props.links.leave} />
                    <AttendanceWatch
                        w={w}
                        period={period}
                        grace={props.grace}
                    />
                    <RecentlyHired w={w} props={props} />
                </div>
                <RecentActivity w={w} />
            </div>
        </Section>
    );
}
