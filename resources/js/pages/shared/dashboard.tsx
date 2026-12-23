import { Head } from '@inertiajs/react';
import { CalendarClock, Clock, Eye } from 'lucide-react';
import type { ReactNode } from 'react';
import { Attention } from '@/components/dashboard/attention';
import { Charts } from '@/components/dashboard/charts';
import { Figures } from '@/components/dashboard/figures';
import { day } from '@/components/dashboard/parts';
import { PersonalView } from '@/components/dashboard/personal';
import { TeamView } from '@/components/dashboard/team';
import { Today } from '@/components/dashboard/today';
import type { DashboardProps } from '@/components/dashboard/types';
import { TabIcon } from '@/components/shell/tab-icon';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';

function Welcome({ props }: { props: DashboardProps }) {
    const { myDay, links } = props;
    const about = [
        day(props.todayDate, {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        }),
        props.displayRole,
        props.departmentName,
    ];
    return (
        <section className="dash-hero" aria-labelledby="dash-hello">
            <div>
                <h2 className="dash-hello" id="dash-hello">
                    {props.greeting}, {props.firstName}
                </h2>
                <p className="dash-sub">{about.filter(Boolean).join(' · ')}</p>
                <span className="dash-scope">
                    <Eye aria-hidden="true" />
                    {props.scopeLabel}
                </span>
                {props.quick.length > 0 && (
                    <nav
                        className="dash-actions"
                        aria-label={t('Quick actions')}
                    >
                        {props.quick.map((action) => (
                            <a
                                key={action.href}
                                href={action.href}
                                className="ui-button ui-button-hero dash-action"
                            >
                                <TabIcon name={action.icon} />
                                {action.label}
                                {action.count > 0 && (
                                    <span
                                        className="dash-action-count"
                                        aria-label={t(':value1 waiting', {
                                            value1: action.count,
                                        })}
                                    >
                                        {action.count}
                                    </span>
                                )}
                            </a>
                        ))}
                    </nav>
                )}
            </div>
            {myDay && (
                <aside className="dash-myday" aria-label={t('My day')}>
                    <div className="dash-myday-head">
                        <span>{t('My day')}</span>
                        {links.timesheet && (
                            <a href={links.timesheet}>{t('My timesheet')}</a>
                        )}
                    </div>
                    <div className="dash-myday-status">
                        <span
                            className={`dash-myday-dot tone-${myDay.tone}`}
                            aria-hidden="true"
                        />
                        {myDay.text}
                    </div>
                    {myDay.detail !== '' && (
                        <div className="dash-myday-detail">{myDay.detail}</div>
                    )}
                    <div className="dash-myday-shift">
                        {myDay.shift ? (
                            <Clock aria-hidden="true" />
                        ) : (
                            <CalendarClock aria-hidden="true" />
                        )}
                        {myDay.footer}
                    </div>
                </aside>
            )}
        </section>
    );
}

/**
 * The first page after sign-in, in the order a day is worked: what waits for a decision, the people and items to look
 * after today, then the figures, and the charts last. The parts are in components/dashboard/.
 */
export default function Dashboard(props: DashboardProps) {
    const { workforce, personal } = props;
    const period = t('last :count days', { count: props.days });
    return (
        <>
            <Head title={t('Dashboard')} />
            <div className="dash">
                <Welcome props={props} />
                <Attention props={props} />
                <Today lists={props.todayLists} />
                {personal && <PersonalView props={props} p={personal} />}
                <Figures cards={props.cards} groups={props.groups} />
                {workforce && (
                    <>
                        <TeamView props={props} w={workforce} period={period} />
                        <Charts props={props} w={workforce} period={period} />
                    </>
                )}
            </div>
        </>
    );
}

Dashboard.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
