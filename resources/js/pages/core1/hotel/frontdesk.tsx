import { Head } from '@inertiajs/react';
import { Page } from '@/components/erp';
import { ActionsReport } from '@/components/frontdesk/actions-report';
import { Arrivals, InHouse } from '@/components/frontdesk/lists';
import { NightAudit } from '@/components/frontdesk/night-audit';
import { StayScreen } from '@/components/frontdesk/stay';
import type {
    ArrivalsData,
    AuditData,
    InHouseData,
    ReportData,
    StayView,
} from '@/components/frontdesk/types';
import AppLayout from '@/layouts/app-layout';
import { date } from '@/lib/format';
import { t } from '@/lib/i18n';

type Props = {
    tabs: Record<string, string>;
    tab: string;
    today: string;
    checkinTime: string;
    checkoutTime: string;
    view: StayView | null;
    data: ArrivalsData | InHouseData | AuditData | ReportData;
};

/** CORE1 Front desk (App\Http\Controllers\Core1\Hotel\FrontdeskController). Its parts are in components/frontdesk. */
export default function Frontdesk({
    tabs,
    tab,
    today,
    checkinTime,
    checkoutTime,
    view,
    data,
}: Props) {
    return (
        <AppLayout>
            <Head
                title={t('Front Desk | :value1', {
                    value1: view?.reservation.guest_name ?? tabs[tab],
                })}
            />
            <Page title={t('Front Desk')}>
                {view ? (
                    <StayScreen
                        key={view.reservation.reservation_id}
                        view={view}
                        tab={tab}
                    />
                ) : tab === 'reports' ? (
                    <ActionsReport data={data as ReportData} />
                ) : tab === 'audit' ? (
                    <NightAudit data={data as AuditData} today={today} />
                ) : (
                    <>
                        {tab === 'arrivals' ? (
                            <Arrivals
                                data={data as ArrivalsData}
                                today={today}
                            />
                        ) : (
                            <InHouse
                                key={tab}
                                data={data as InHouseData}
                                today={today}
                                departures={tab === 'departures'}
                            />
                        )}
                        <p className="hr-muted">
                            {t(
                                ':day · check-in from :in · check-out until :out',
                                {
                                    day: date(today),
                                    in: checkinTime,
                                    out: checkoutTime,
                                },
                            )}
                        </p>
                    </>
                )}
            </Page>
        </AppLayout>
    );
}
