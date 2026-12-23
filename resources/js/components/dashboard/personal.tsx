import { PencilLine, Plane, Receipt, Timer, UserRound } from 'lucide-react';
import { StatusBadge } from '@/components/erp';
import { t, tk } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import {
    Avatar,
    Bar,
    Card,
    CardLink,
    EmptyState,
    Kpi,
    List,
    ListRow,
    Section,
    day,
    num,
    plural,
    weekDay,
} from './parts';
import type { DashboardProps, Personal } from './types';

const STATES: Record<string, string> = {
    on_time: tk('Present'),
    late: tk('Late'),
    absent: tk('Absent'),
    not_in: tk('Not in'),
    leave: tk('Leave'),
    holiday: tk('Holiday'),
    upcoming: tk('Shift'),
    off: tk('Off'),
};
const REQUESTS = {
    leave: { icon: Plane, tone: 'purple' },
    claim: { icon: Receipt, tone: 'warning' },
    overtime: { icon: Timer, tone: 'info' },
    correction: { icon: PencilLine, tone: 'info' },
} as const;

/** "Tue, Dec 22 (clocked in late)": what the person has to look at in their own attendance. */
function attendanceNote(item: Personal['attendance_todo'][number]): string {
    const summary =
        item.summary.charAt(0).toLowerCase() + item.summary.slice(1);
    return ['late_pattern', 'absence_pattern'].includes(item.type)
        ? summary
        : `${weekDay(item.work_date)} (${summary})`;
}

function MonthFigures({ p }: { p: Personal }) {
    const m = p.month;
    return (
        <div className="dash-kpis">
            <Kpi
                label={t('Present this month')}
                icon="calendar-check"
                value={
                    <>
                        {m.present}{' '}
                        <small>
                            {t('of :count shifts', { count: m.scheduled })}
                        </small>
                    </>
                }
                note={
                    m.absent
                        ? t(':value1 without a clock-in', {
                              value1: plural(m.absent, 'shift'),
                          })
                        : m.scheduled
                          ? t('No missed shifts')
                          : t('No shifts yet this month')
                }
            />
            <Kpi
                label={t('Late this month')}
                icon="alarm-clock"
                value={m.late}
                note={
                    m.late
                        ? t(':value1 min in total', { value1: m.late_minutes })
                        : t('Always on time')
                }
                warn={m.late > 0}
            />
            {p.leave_main && (
                <Kpi
                    label={t(':value1 left', { value1: p.leave_main.name })}
                    icon="plane"
                    value={
                        <>
                            {num(p.leave_main.left)}{' '}
                            <small>
                                {t('of :count days', {
                                    count: num(p.leave_main.total),
                                })}
                            </small>
                        </>
                    }
                    note={
                        p.leave_sick
                            ? t(':value1 days of sick leave left', {
                                  value1: num(p.leave_sick.left),
                              })
                            : t('See all balances below')
                    }
                />
            )}
            <Kpi
                label={t('Pending requests')}
                icon="hourglass"
                value={p.pending}
                note={
                    p.pending
                        ? t('Leave, claims or overtime waiting for a decision')
                        : t('Nothing waiting')
                }
            />
            {p.payslip && (
                <Kpi
                    label={t('Last net pay')}
                    icon="wallet"
                    value={p.payslip.net_pay_text}
                    note={p.payslip.name}
                />
            )}
        </div>
    );
}

function LastDays({ p, today }: { p: Personal; today: string }) {
    return (
        <ol className="dash-strip">
            {p.strip.map((item) => {
                const state = t(STATES[item.state]);
                const text =
                    `${day(item.date, { weekday: 'long', month: 'short', day: 'numeric' })}: ${state}` +
                    (item.holiday ? ` · ${item.holiday}` : '') +
                    (item.shift ? ` · ${item.shift}` : '') +
                    (item.in_at
                        ? ` · ${t('in :time', { time: item.in_at })}`
                        : '') +
                    (item.minutes
                        ? ` · ${t(':minutes min late', { minutes: item.minutes })}`
                        : '');
                return (
                    <li
                        key={item.date}
                        title={text}
                        aria-label={text}
                        className={cn(
                            'dash-day',
                            `is-${item.state}`,
                            item.date === today && 'is-today',
                        )}
                    >
                        <span>{day(item.date, { weekday: 'short' })}</span>
                        <b>{Number(item.date.slice(8, 10))}</b>
                        <em>{state}</em>
                    </li>
                );
            })}
        </ol>
    );
}

/** The person's own month, shifts, leave and requests, for people who see only their own records. */
export function PersonalView({
    props,
    p,
}: {
    props: DashboardProps;
    p: Personal;
}) {
    const { links } = props;
    const requestLinks = {
        leave: links.leave,
        claim: links.claims,
        overtime: links.overtime,
        correction: links.corrections,
    };
    return (
        <Section
            id="dash-me-title"
            icon={UserRound}
            title={t('My attendance and requests')}
            note={t(':value1 so far, and the last 14 days', {
                value1: props.monthName,
            })}
            actions={<CardLink href={links.ess}>{t('Self-Service')}</CardLink>}
        >
            <div className="dash-stack">
                {p.attendance_todo.length > 0 && (
                    <div role="status" className="hr-alert hr-alert-warning">
                        {t('Your attendance needs a look:')}{' '}
                        {p.attendance_todo.map(attendanceNote).join('; ')}.{' '}
                        <CardLink href={links.exceptions}>
                            {t('Fix or explain it')}
                        </CardLink>
                    </div>
                )}
                <MonthFigures p={p} />
                <Card
                    title={t('My last 14 days')}
                    aside={
                        <CardLink href={links.timesheet}>
                            {t('My timesheet')}
                        </CardLink>
                    }
                >
                    <LastDays p={p} today={props.todayDate} />
                </Card>
                <div className="dash-grid dash-grid-3">
                    <Card
                        title={t('My next 7 days')}
                        aside={
                            <CardLink href={links.schedule}>
                                {t('Schedule')}
                            </CardLink>
                        }
                    >
                        {p.shifts.length === 0 ? (
                            <EmptyState>
                                {t('No shifts scheduled in the next 7 days.')}
                            </EmptyState>
                        ) : (
                            <List>
                                {p.shifts.map((shift) => (
                                    <ListRow
                                        key={shift.work_date + shift.name}
                                        lead={
                                            <Avatar>
                                                {Number(
                                                    shift.work_date.slice(
                                                        8,
                                                        10,
                                                    ),
                                                )}
                                            </Avatar>
                                        }
                                        title={
                                            shift.work_date === props.todayDate
                                                ? t('Today')
                                                : day(shift.work_date, {
                                                      weekday: 'long',
                                                  })
                                        }
                                        sub={shift.name}
                                        end={
                                            shift.starts_at ? (
                                                <>
                                                    <strong>
                                                        {shift.starts_at}
                                                    </strong>
                                                    {t('to :time', {
                                                        time:
                                                            shift.ends_at ?? '',
                                                    })}
                                                </>
                                            ) : (
                                                t('Time not set')
                                            )
                                        }
                                    />
                                ))}
                            </List>
                        )}
                    </Card>
                    <Card
                        title={t('Leave balances')}
                        aside={
                            <CardLink href={links.balance}>
                                {t('Details')}
                            </CardLink>
                        }
                    >
                        {p.balances.length === 0 ? (
                            <EmptyState>
                                {t('No leave allowance set up yet. Ask HR.')}
                            </EmptyState>
                        ) : (
                            <div className="dash-bars">
                                {p.balances.map((balance) => {
                                    const total = Number(balance.total_days);
                                    const left = Math.max(
                                        0,
                                        total - Number(balance.used_days),
                                    );
                                    return (
                                        <Bar
                                            key={balance.leave_name}
                                            label={balance.leave_name}
                                            value={left}
                                            max={total}
                                            text={t(
                                                ':name: :left of :total days left',
                                                {
                                                    name: balance.leave_name,
                                                    left: num(left),
                                                    total: num(total),
                                                },
                                            )}
                                        />
                                    );
                                })}
                                <p className="dash-foot">
                                    {t(
                                        'Days left this year. The bar shows what is left of each allowance.',
                                    )}
                                </p>
                            </div>
                        )}
                    </Card>
                    <Card title={t('My recent requests')}>
                        {p.requests.length === 0 ? (
                            <EmptyState>
                                {t('You have not filed any requests yet.')}
                            </EmptyState>
                        ) : (
                            <List>
                                {p.requests.map((request, index) => {
                                    const { icon: Glyph, tone } =
                                        REQUESTS[request.type];
                                    const href = requestLinks[request.type];
                                    return (
                                        <ListRow
                                            key={index}
                                            lead={
                                                <Avatar tone={tone}>
                                                    <Glyph />
                                                </Avatar>
                                            }
                                            title={
                                                href ? (
                                                    <a href={href}>
                                                        {request.title}
                                                    </a>
                                                ) : (
                                                    request.title
                                                )
                                            }
                                            sub={request.detail}
                                            end={
                                                <>
                                                    <StatusBadge
                                                        status={request.status}
                                                    />
                                                    <div>{request.ago}</div>
                                                </>
                                            }
                                        />
                                    );
                                })}
                            </List>
                        )}
                    </Card>
                </div>
            </div>
        </Section>
    );
}
