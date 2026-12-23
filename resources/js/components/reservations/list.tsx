import { Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import {
    DataTable,
    Panel,
    StatusBadge,
    linkClass,
    query,
} from '@/components/erp';
import { dateRange, money } from '@/lib/format';
import { t, tc } from '@/lib/i18n';
import { base, reservationUrl } from './types';
import type { ListData } from './types';

/** Reservations of one tab, page by page. The search looks through all of them, not only this page. */
export function ReservationList({
    data,
    tab,
    today,
}: {
    data: ListData;
    tab: string;
    today: string;
}) {
    const requests = tab === 'requests';
    return (
        <Panel
            title={
                requests
                    ? t('Online requests')
                    : tab === 'all'
                      ? t('All reservations')
                      : t('Arrivals (14 days)')
            }
            actions={
                <Link
                    className="ui-button ui-button-primary"
                    href={`${base}?tab=new`}
                >
                    <Plus aria-hidden="true" />
                    {t('New reservation')}
                </Link>
            }
        >
            <DataTable
                label={t('Reservations')}
                rows={data.rows}
                rowKey={(row) => row.reservation_id}
                empty={
                    data.q
                        ? t('Nothing found for “:text”.', { text: data.q })
                        : requests
                          ? t('No online requests waiting.')
                          : t('No reservations here.')
                }
                server={{
                    page: data.page,
                    pages: data.pages,
                    total: data.total,
                    href: (page) => `${base}${query({ tab, q: data.q, page })}`,
                    search: {
                        value: data.q,
                        label: t('Reference, guest, phone or room'),
                        onSearch: (q) =>
                            router.get(
                                base,
                                { tab, q },
                                {
                                    only: ['data'],
                                    preserveState: true,
                                    preserveScroll: true,
                                    replace: true,
                                },
                            ),
                    },
                }}
                columns={[
                    {
                        label: t('Guest'),
                        sort: (row) => row.guest_name,
                        cell: (row) => (
                            <>
                                <Link
                                    className={linkClass}
                                    href={reservationUrl(row.reservation_id)}
                                >
                                    {row.guest_name}
                                </Link>{' '}
                                {Boolean(row.vip) && (
                                    <span className="hr-badge hr-badge-info">
                                        {t('VIP')}
                                    </span>
                                )}
                                <div className="hr-muted">
                                    {row.res_no} ·{' '}
                                    {t(row.source, undefined, 'status')}
                                </div>
                            </>
                        ),
                    },
                    {
                        label: t('Stay'),
                        sort: (row) => row.arrival,
                        cell: (row) => (
                            <>
                                {dateRange(row.arrival, row.departure)}
                                <div className="hr-muted">
                                    {row.arrival === today &&
                                        `${t('Today')} · `}
                                    {tc(
                                        ':count night|:count nights',
                                        row.nights ?? 0,
                                    )}
                                </div>
                            </>
                        ),
                    },
                    {
                        label: t('Room'),
                        sort: (row) => row.room_no ?? row.code,
                        cell: (row) =>
                            [row.code, row.room_no].filter(Boolean).join(' · '),
                    },
                    {
                        label: t('Total'),
                        numeric: true,
                        sort: (row) => Number(row.stay_total),
                        cell: (row) => money(row.stay_total),
                    },
                    {
                        label: t('Status'),
                        cell: (row) => <StatusBadge status={row.status} />,
                    },
                ]}
            />
        </Panel>
    );
}
