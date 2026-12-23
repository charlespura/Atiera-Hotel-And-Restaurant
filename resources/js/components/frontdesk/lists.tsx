import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { DataTable, Panel, StatusBadge, linkClass } from '@/components/erp';
import { useRefresh } from '@/hooks/use-refresh';
import { date, dateRange, money } from '@/lib/format';
import { t, tc } from '@/lib/i18n';
import { CheckInWindow } from './check-in';
import { SettleWindow } from './settle';
import { stayUrl } from './types';
import type { ArrivalsData, InHouseData, Stay } from './types';

function Guest({ stay }: { stay: Stay }) {
    return (
        <>
            <Link className={linkClass} href={stayUrl(stay.reservation_id)}>
                {stay.guest_name}
            </Link>{' '}
            {Boolean(stay.vip) && (
                <span className="hr-badge hr-badge-info">{t('VIP')}</span>
            )}
            <div className="hr-muted">
                {[
                    stay.res_no,
                    tc(
                        ':count guest|:count guests',
                        Number(stay.adults) + Number(stay.children),
                    ),
                ].join(' · ')}
            </div>
        </>
    );
}

/** Who arrives today, and who should have come before: check in from the list. */
export function Arrivals({
    data,
    today,
}: {
    data: ArrivalsData;
    today: string;
}) {
    const [open, setOpen] = useState('');
    const stay = data.reservations.find((row) => row.reservation_id === open);
    useRefresh(['data', 'tabs'], 60, open !== '');
    const roomsFor = (one: Stay) => data.rooms[one.reservation_id] ?? [];
    return (
        <Panel title={t('Arrivals')}>
            <DataTable
                label={t('Arrivals')}
                rows={data.reservations}
                rowKey={(row) => row.reservation_id}
                empty={t('No guest is expected right now.')}
                columns={[
                    {
                        label: t('Guest'),
                        sort: (row) => `${row.guest_name} ${row.res_no}`,
                        cell: (row) => <Guest stay={row} />,
                    },
                    {
                        label: t('Stay'),
                        sort: (row) => row.arrival,
                        cell: (row) => (
                            <>
                                {dateRange(row.arrival, row.departure)}{' '}
                                {row.arrival < today && (
                                    <span className="hr-badge hr-badge-danger">
                                        {t('Late')}
                                    </span>
                                )}
                            </>
                        ),
                    },
                    {
                        label: t('Room'),
                        sort: (row) => row.room_no ?? row.type_name,
                        cell: (row) => (
                            <>
                                {row.room_no ? (
                                    <>
                                        <strong>{row.room_no}</strong>{' '}
                                        <StatusBadge
                                            status={row.housekeeping_status}
                                        />
                                    </>
                                ) : (
                                    <span
                                        className={`hr-badge hr-badge-${roomsFor(row).length ? 'success' : 'warning'}`}
                                    >
                                        {roomsFor(row).length
                                            ? tc(
                                                  ':count clean room free|:count clean rooms free',
                                                  roomsFor(row).length,
                                              )
                                            : t('No clean room yet')}
                                    </span>
                                )}
                                <div className="hr-muted">{row.type_name}</div>
                            </>
                        ),
                    },
                    {
                        label: t('Balance'),
                        numeric: true,
                        sort: (row) => Number(row.balance ?? 0),
                        cell: (row) => money(row.balance),
                    },
                    {
                        label: t('Actions'),
                        cell: (row) => (
                            <button
                                type="button"
                                className="ui-button ui-button-secondary"
                                onClick={() => setOpen(row.reservation_id)}
                            >
                                {t('Check in')}
                            </button>
                        ),
                    },
                ]}
            />
            {stay && (
                <CheckInWindow
                    stay={stay}
                    rooms={roomsFor(stay)}
                    onClose={() => setOpen('')}
                />
            )}
        </Panel>
    );
}

/** Guests in house, or only those who leave today: open the bill, or take the payment and check out from here. */
export function InHouse({
    data,
    today,
    departures,
}: {
    data: InHouseData;
    today: string;
    departures: boolean;
}) {
    const [open, setOpen] = useState('');
    const stay = data.reservations.find((row) => row.reservation_id === open);
    useRefresh(['data', 'tabs'], 60, open !== '');
    const title = departures ? t('Departures') : t('In house');
    return (
        <Panel title={title}>
            <DataTable
                label={title}
                rows={data.reservations}
                rowKey={(row) => row.reservation_id}
                empty={
                    departures
                        ? t('No guest leaves today.')
                        : t('Nobody in house.')
                }
                columns={[
                    {
                        label: t('Room'),
                        sort: (row) => row.room_no,
                        cell: (row) => (
                            <>
                                <strong>{row.room_no}</strong>
                                <div className="hr-muted">{row.type_name}</div>
                            </>
                        ),
                    },
                    {
                        label: t('Guest'),
                        sort: (row) => `${row.guest_name} ${row.res_no}`,
                        cell: (row) => <Guest stay={row} />,
                    },
                    {
                        label: t('Leaves'),
                        sort: (row) => row.departure,
                        cell: (row) => (
                            <>
                                {date(row.departure)}{' '}
                                {row.departure === today && !departures && (
                                    <span className="hr-badge hr-badge-info">
                                        {t('Today')}
                                    </span>
                                )}
                                {row.departure < today && (
                                    <span className="hr-badge hr-badge-danger">
                                        {t('Late')}
                                    </span>
                                )}
                            </>
                        ),
                    },
                    {
                        label: departures ? t('To pay') : t('Balance'),
                        numeric: true,
                        sort: (row) =>
                            Number(departures ? row.due?.total : row.balance),
                        cell: (row) =>
                            money(departures ? row.due?.total : row.balance),
                    },
                    {
                        label: t('Actions'),
                        cell: (row) => (
                            <div className="hr-actions">
                                <Link
                                    className="ui-button ui-button-secondary"
                                    href={stayUrl(row.reservation_id)}
                                >
                                    {t('Open')}
                                </Link>
                                {row.departure <= today && (
                                    <button
                                        type="button"
                                        className="ui-button ui-button-secondary"
                                        onClick={() =>
                                            setOpen(row.reservation_id)
                                        }
                                    >
                                        {t('Check out')}
                                    </button>
                                )}
                            </div>
                        ),
                    },
                ]}
            />
            {stay?.due && (
                <SettleWindow
                    stay={stay}
                    due={stay.due}
                    payMethods={data.payMethods}
                    cashAccounts={data.cashAccounts}
                    onClose={() => setOpen('')}
                />
            )}
        </Panel>
    );
}
