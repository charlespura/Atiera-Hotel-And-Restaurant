import { Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    BedDouble,
    CalendarX2,
    CarFront,
    Pencil,
    UserX,
    Wallet,
    X,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    DataTable,
    Details,
    List,
    ListRow,
    Notice,
    Panel,
    StatusBadge,
    query,
} from '@/components/erp';
import { PrintBill, PrintSlip } from '@/components/frontdesk/print-bill';
import { date, dateRange, dateTime, money } from '@/lib/format';
import { t, tc } from '@/lib/i18n';
import { base } from './types';
import type { ReservationView } from './types';
import {
    CancelWindow,
    ChangeWindow,
    DeclineWindow,
    DepositWindow,
    RoomWindow,
} from './windows';

type Open = 'decline' | 'room' | 'deposit' | 'change' | 'cancel' | 'no-show';

/** One reservation: the facts, one main button for the next step, and the rest one tap away. */
export function ReservationScreen({
    view,
    tab,
}: {
    view: ReservationView;
    tab: string;
}) {
    const res = view.reservation;
    const [open, setOpen] = useState<Open | null>(null);
    const [busy, setBusy] = useState(false);
    const close = () => setOpen(null);
    const request = res.status === 'Request';
    const confirmed = res.status === 'Confirmed';
    const inHouse = res.status === 'Checked in';
    const asked = Number(res.deposit_required);
    const deskUrl = `/core1/hotel/frontdesk${query({ id: res.reservation_id, open: confirmed ? 'check-in' : null })}`;

    const facts: [ReactNode, ReactNode][] = [
        [
            t('Contact'),
            [res.guest_phone, res.guest_email].filter(Boolean).join(' · ') ||
                '—',
        ],
        [
            t('Rate'),
            t(':rate a night, :total for the stay (VAT included)', {
                rate: money(res.rate),
                total: money(res.stay_total),
            }),
        ],
        [
            t('Deposit'),
            asked > 0
                ? t(':received received of :asked asked', {
                      received: money(view.heldDeposit),
                      asked: money(asked),
                  })
                : t(':received received', {
                      received: money(view.heldDeposit),
                  }),
        ],
        [
            t('Booked by'),
            [
                t(res.source, undefined, 'status'),
                res.created_by ? null : t('from the booking page'),
            ]
                .filter(Boolean)
                .join(', '),
        ],
    ];
    if (res.customer_name) {
        facts.push([
            t('Bill to'),
            t(':company (city ledger)', { company: res.customer_name }),
        ]);
    }
    if (res.cancel_reason) {
        facts.push([t('Reason'), res.cancel_reason]);
    }

    const tool = (name: Open, icon: ReactNode, label: string) => (
        <button key={name} type="button" onClick={() => setOpen(name)}>
            {icon}
            {label}
        </button>
    );

    return (
        <>
            <section className="hr-card hr-stay">
                <header>
                    <Link
                        className="ui-icon-button"
                        href={`${base}${query({ tab })}`}
                        aria-label={t('Reservations')}
                        title={t('Reservations')}
                    >
                        <ArrowLeft aria-hidden="true" />
                    </Link>
                    <div>
                        <h2>
                            <Link
                                className="hr-link"
                                href={`/core1/hotel/guests${query({ id: res.guest_id })}`}
                            >
                                {res.guest_name}
                            </Link>
                        </h2>
                        <p className="hr-muted hr-stay-facts">
                            <span>{dateRange(res.arrival, res.departure)}</span>
                            <span>
                                {tc(':count night|:count nights', view.nights)}
                            </span>
                            <span>
                                {tc(
                                    ':count adult|:count adults',
                                    Number(res.adults),
                                )}
                                {Number(res.children) > 0 &&
                                    `, ${tc(':count child|:count children', Number(res.children))}`}
                            </span>
                            <span>
                                {res.type_name},{' '}
                                {res.room_no
                                    ? t('Room :value1', {
                                          value1: res.room_no,
                                      })
                                    : t('no room chosen yet')}
                            </span>
                            <span>{res.res_no}</span>
                        </p>
                        <p className="hr-stay-marks">
                            <StatusBadge status={res.status} />
                            {Boolean(res.vip) && (
                                <span className="hr-badge hr-badge-info">
                                    {t('VIP')}
                                </span>
                            )}
                        </p>
                    </div>
                    <div className="hr-stay-due">
                        <span className="hr-muted">{t('For the stay')}</span>
                        <strong>{money(res.stay_total)}</strong>
                    </div>
                </header>
                {Boolean(res.blacklisted) && (
                    <Notice tone="danger">
                        {t(
                            'This guest is on the blacklist. See the guest profile.',
                        )}
                    </Notice>
                )}
                {request && (
                    <Notice
                        tone={
                            (view.availableCount ?? 0) > 0 ? 'info' : 'warning'
                        }
                    >
                        {(view.availableCount ?? 0) > 0
                            ? tc(
                                  ':count :type is free for these nights.|:count :type rooms are free for these nights.',
                                  view.availableCount ?? 0,
                                  { type: res.type_name },
                              )
                            : t('No :type room is free for these nights.', {
                                  type: res.type_name,
                              })}
                    </Notice>
                )}
                {res.special_requests && (
                    <Notice tone="info">
                        {t('Requests:')} {res.special_requests}
                    </Notice>
                )}
                <div className="hr-tools">
                    {request && (
                        <button
                            type="button"
                            className="is-main"
                            disabled={busy}
                            onClick={() =>
                                router.post(
                                    `${base}/${res.reservation_id}/confirm`,
                                    {},
                                    {
                                        onStart: () => setBusy(true),
                                        onFinish: () => setBusy(false),
                                    },
                                )
                            }
                        >
                            {t('Confirm')}
                        </button>
                    )}
                    {view.canOpenFrontdesk &&
                        (inHouse ||
                            (confirmed && res.arrival <= view.today)) && (
                            <Link className="is-main" href={deskUrl}>
                                {inHouse
                                    ? t('Open at the front desk')
                                    : t('Check in')}
                            </Link>
                        )}
                    {view.canOpenFrontdesk && res.status === 'Checked out' && (
                        <PrintBill stay={res.reservation_id} />
                    )}
                    {request &&
                        tool('decline', <X aria-hidden="true" />, t('Decline'))}
                    {confirmed && (
                        <>
                            {tool(
                                'room',
                                <BedDouble aria-hidden="true" />,
                                res.room_no
                                    ? t('Change the room')
                                    : t('Choose the room'),
                            )}
                            {tool(
                                'deposit',
                                <Wallet aria-hidden="true" />,
                                t('Take a deposit'),
                            )}
                        </>
                    )}
                    {(request || confirmed) &&
                        tool(
                            'change',
                            <Pencil aria-hidden="true" />,
                            t('Change the stay'),
                        )}
                    {(confirmed || inHouse) && view.canRequestTrip && (
                        <Link
                            href={`/log2/fleet/trips${query({ new: 1, reservation: res.reservation_id })}`}
                        >
                            <CarFront aria-hidden="true" />
                            {t('Airport transfer')}
                        </Link>
                    )}
                    {confirmed &&
                        res.arrival <= view.today &&
                        tool(
                            'no-show',
                            <UserX aria-hidden="true" />,
                            t('Did not arrive'),
                        )}
                    {(request || confirmed) &&
                        tool(
                            'cancel',
                            <CalendarX2 aria-hidden="true" />,
                            t('Cancel the booking'),
                        )}
                </div>
                <Details items={facts} />
            </section>

            {view.trips.length > 0 && (
                <Panel title={t('Transfers')}>
                    <List label={t('Transfers')}>
                        {view.trips.map((trip) => (
                            <ListRow
                                key={trip.trip_no}
                                title={trip.trip_no}
                                sub={dateTime(trip.depart_at)}
                                end={<StatusBadge status={trip.status} />}
                            />
                        ))}
                    </List>
                </Panel>
            )}

            {view.items.length > 0 && (
                <Panel
                    title={t('Bill')}
                    actions={
                        <span className="hr-muted">
                            {t('Balance: :amount', {
                                amount: money(view.balance),
                            })}
                        </span>
                    }
                >
                    <DataTable
                        label={t('Bill')}
                        rows={view.items}
                        rowKey={(item) => item.item_id}
                        empty={t('No charges or payments yet.')}
                        columns={[
                            {
                                label: t('Date'),
                                sort: (item) => item.posted_date,
                                cell: (item) => date(item.posted_date),
                            },
                            {
                                label: t('Item'),
                                cell: (item) => (
                                    <>
                                        {item.description}
                                        <div className="hr-muted">
                                            {t(item.kind, undefined, 'status')}
                                        </div>
                                        <PrintSlip item={item} />
                                    </>
                                ),
                            },
                            {
                                label: t('Amount'),
                                numeric: true,
                                sort: (item) => Number(item.amount),
                                cell: (item) => money(item.amount),
                            },
                        ]}
                    />
                </Panel>
            )}

            {open === 'decline' && (
                <DeclineWindow view={view} onClose={close} />
            )}
            {open === 'room' && <RoomWindow view={view} onClose={close} />}
            {open === 'deposit' && (
                <DepositWindow view={view} onClose={close} />
            )}
            {open === 'change' && <ChangeWindow view={view} onClose={close} />}
            {(open === 'cancel' || open === 'no-show') && (
                <CancelWindow
                    view={view}
                    noShow={open === 'no-show'}
                    onClose={close}
                />
            )}
        </>
    );
}
