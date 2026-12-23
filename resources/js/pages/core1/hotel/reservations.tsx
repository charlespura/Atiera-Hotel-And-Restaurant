import { Head } from '@inertiajs/react';
import { Page } from '@/components/erp';
import { Availability } from '@/components/reservations/availability';
import { ReservationScreen } from '@/components/reservations/detail';
import { ReservationList } from '@/components/reservations/list';
import { NewBooking } from '@/components/reservations/new-booking';
import type {
    AvailabilityData,
    ListData,
    NewData,
    ReservationView,
} from '@/components/reservations/types';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';

type Props = {
    tabs: Record<string, string>;
    tab: string;
    today: string;
    view: ReservationView | null;
    data: NewData | AvailabilityData | ListData;
};

/** CORE1 Reservations (App\Http\Controllers\Core1\Hotel\ReservationsController). Its parts are in components/reservations. */
export default function Reservations({ tabs, tab, today, view, data }: Props) {
    return (
        <AppLayout>
            <Head
                title={t('Reservations | :value1', {
                    value1: view?.reservation.res_no ?? tabs[tab],
                })}
            />
            <Page title={t('Reservations')}>
                {view ? (
                    <ReservationScreen
                        key={view.reservation.reservation_id}
                        view={view}
                        tab={tab}
                    />
                ) : tab === 'new' ? (
                    <NewBooking data={data as NewData} today={today} />
                ) : tab === 'availability' ? (
                    <Availability
                        data={data as AvailabilityData}
                        today={today}
                    />
                ) : (
                    <ReservationList
                        key={tab}
                        data={data as ListData}
                        tab={tab}
                        today={today}
                    />
                )}
                <p>
                    <a
                        className="hr-link"
                        href="/booking/index.php"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        {t('Guest website ↗')}
                    </a>
                </p>
            </Page>
        </AppLayout>
    );
}
