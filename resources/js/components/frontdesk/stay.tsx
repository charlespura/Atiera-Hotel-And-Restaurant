import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    BadgePercent,
    BedDouble,
    Building2,
    CarFront,
    IdCard,
    Plus,
    Star,
    Undo2,
    Wallet,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import type { ComponentType } from 'react';
import {
    List,
    ListRow,
    Notice,
    Panel,
    StatusBadge,
    query,
} from '@/components/erp';
import { SeniorPwdForm } from '@/components/erp/senior-pwd';
import { date, dateRange, dateTime, money } from '@/lib/format';
import { t, tc } from '@/lib/i18n';
import { CheckInWindow } from './check-in';
import { Folio } from './folio';
import { PrintBill } from './print-bill';
import { SettleWindow } from './settle';
import { base } from './types';
import type { StayView } from './types';
import {
    ChargeWindow,
    CompanyWindow,
    DiscountWindow,
    LoyaltyWindow,
    MoveWindow,
    PaymentWindow,
    RefundWindow,
} from './windows';

const WINDOWS = {
    charge: ChargeWindow,
    payment: PaymentWindow,
    discount: DiscountWindow,
    move: MoveWindow,
    company: CompanyWindow,
    refund: RefundWindow,
    loyalty: LoyaltyWindow,
};
type Tool = {
    name: keyof typeof WINDOWS | 'senior';
    icon: ComponentType<{ 'aria-hidden': 'true' }>;
    label: string;
    shown: boolean;
};

function useAskedToCheckIn(): boolean {
    const { url } = usePage();
    return new URLSearchParams(url.split('?')[1]).get('open') === 'check-in';
}

/** What became of the email with the final bill. */
function BillEmailNote({
    stay,
    state: { email, status, late },
}: {
    stay: string;
    state: NonNullable<StayView['billEmail']>;
}) {
    const [busy, setBusy] = useState(false);
    if (status === 'Failed') {
        return (
            <Notice>
                {t('The final bill could not be emailed to :email.', { email })}{' '}
                <button
                    type="button"
                    className="ui-action"
                    disabled={busy}
                    onClick={() =>
                        router.post(
                            `${base}/${stay}/bill-email`,
                            {},
                            {
                                onStart: () => setBusy(true),
                                onFinish: () => setBusy(false),
                            },
                        )
                    }
                >
                    {t('Email it again')}
                </button>
            </Notice>
        );
    }
    if (late) {
        return (
            <Notice>
                {t(
                    'The final bill is still waiting to be emailed to :email. Ask IT to check that the queue worker is running.',
                    { email },
                )}
            </Notice>
        );
    }
    return status === '' ? null : (
        <p className="hr-muted">
            {status === 'Sent'
                ? t('The final bill was emailed to :email.', { email })
                : t('The final bill is being emailed to :email.', { email })}
        </p>
    );
}

/** One stay: what the guest owes, one main button for what comes next, and everything else one tap away. */
export function StayScreen({ view, tab }: { view: StayView; tab: string }) {
    const stay = view.reservation;
    const [open, setOpen] = useState<
        Tool['name'] | 'check-in' | 'check-out' | null
    >(
        // “Check in” on a reservation opens the check-in window here directly.
        useAskedToCheckIn() &&
            stay.status === 'Confirmed' &&
            stay.arrival <= view.today
            ? 'check-in'
            : null,
    );
    const close = () => setOpen(null);
    const inHouse = stay.status === 'Checked in';
    const { loyalty, people } = view;
    const guests = Number(stay.adults) + Number(stay.children);

    const tools: Tool[] = [
        {
            name: 'charge',
            icon: Plus,
            label: t('Add a charge'),
            shown: inHouse,
        },
        {
            name: 'payment',
            icon: Wallet,
            label: t('Take a payment'),
            shown:
                (inHouse || stay.status === 'Checked out') && view.balance > 0,
        },
        {
            name: 'refund',
            icon: Undo2,
            label: t('Refund overpayment'),
            shown: view.balance < 0,
        },
        {
            name: 'senior',
            icon: IdCard,
            label: t('Senior / PWD'),
            shown: inHouse || stay.status === 'Confirmed',
        },
        {
            name: 'discount',
            icon: BadgePercent,
            label: t('Discount'),
            shown: inHouse && view.balance > 0,
        },
        {
            name: 'move',
            icon: BedDouble,
            label: t('Move room'),
            shown: inHouse,
        },
        {
            name: 'company',
            icon: Building2,
            label: t('Bill to company'),
            shown: inHouse && view.balance > 0,
        },
        {
            name: 'loyalty',
            icon: Star,
            label: t('Loyalty points'),
            shown:
                loyalty.member !== null ||
                (loyalty.enabled && loyalty.enroll !== null),
        },
    ];
    const Window =
        open && open in WINDOWS ? WINDOWS[open as keyof typeof WINDOWS] : null;
    const facts = [
        dateRange(stay.arrival, stay.departure),
        tc(':count guest|:count guests', guests),
        stay.type_name,
        t(':rate a night', { rate: money(stay.rate) }),
        stay.res_no,
    ];

    return (
        <>
            <section className="hr-card hr-stay">
                <header>
                    <Link
                        className="ui-icon-button"
                        href={`${base}${query({ tab })}`}
                        aria-label={t('Front desk')}
                        title={t('Front desk')}
                    >
                        <ArrowLeft aria-hidden="true" />
                    </Link>
                    <div>
                        <h2>
                            {stay.guest_name}
                            {stay.room_no &&
                                ` · ${t('Room :value1', { value1: stay.room_no })}`}
                        </h2>
                        <p className="hr-muted hr-stay-facts">
                            {facts.map((fact) => (
                                <span key={fact}>{fact}</span>
                            ))}
                        </p>
                        <p className="hr-stay-marks">
                            <StatusBadge status={stay.status} />
                            {Boolean(stay.vip) && (
                                <span className="hr-badge hr-badge-info">
                                    {t('VIP')}
                                </span>
                            )}
                            {people.map((person) => (
                                <span
                                    key={person.person_id}
                                    className="hr-badge hr-badge-success"
                                >
                                    {t(person.kind)}: {person.full_name}
                                </span>
                            ))}
                        </p>
                    </div>
                    <div className="hr-stay-due">
                        <span className="hr-muted">
                            {inHouse ? t('To pay when leaving') : t('Balance')}
                        </span>
                        <strong>
                            {money(view.due?.total ?? view.balance)}
                        </strong>
                        {view.due && view.due.nights > 0 && (
                            <span className="hr-muted">
                                {tc(
                                    'with :count night not charged yet|with :count nights not charged yet',
                                    view.due.nights,
                                )}
                            </span>
                        )}
                        {view.due && view.due.transfers.length > 0 && (
                            <span className="hr-muted">
                                {tc(
                                    'with :count transfer not finished yet|with :count transfers not finished yet',
                                    view.due.transfers.length,
                                )}
                            </span>
                        )}
                    </div>
                </header>
                {stay.special_requests && (
                    <Notice tone="info">
                        {t('Requests:')} {stay.special_requests}
                    </Notice>
                )}
                {stay.status === 'Confirmed' && stay.arrival > view.today && (
                    <Notice tone="info">
                        {t('This guest arrives on :date.', {
                            date: date(stay.arrival),
                        })}
                    </Notice>
                )}
                {view.feedbackLink && (
                    <p className="hr-muted">
                        {t('Feedback link for the guest:')}{' '}
                        <a className="hr-link" href={view.feedbackLink}>
                            {view.feedbackLink}
                        </a>
                    </p>
                )}
                {view.billEmail && (
                    <BillEmailNote
                        stay={stay.reservation_id}
                        state={view.billEmail}
                    />
                )}
                <div className="hr-tools">
                    {inHouse && (
                        <button
                            type="button"
                            className="is-main"
                            onClick={() => setOpen('check-out')}
                        >
                            {t('Check out')}
                        </button>
                    )}
                    {stay.status === 'Confirmed' &&
                        stay.arrival <= view.today && (
                            <button
                                type="button"
                                className="is-main"
                                onClick={() => setOpen('check-in')}
                            >
                                {t('Check in')}
                            </button>
                        )}
                    {(inHouse || stay.status === 'Checked out') && (
                        <PrintBill stay={stay.reservation_id} />
                    )}
                    {tools
                        .filter((tool) => tool.shown)
                        .map(({ name, icon: Icon, label }) => (
                            <button
                                key={name}
                                type="button"
                                onClick={() => setOpen(name)}
                            >
                                <Icon aria-hidden="true" />
                                {label}
                            </button>
                        ))}
                    {inHouse && (
                        <>
                            <Link
                                href={`/log2/fleet/trips${query({ new: 1, reservation: stay.reservation_id })}`}
                            >
                                <CarFront aria-hidden="true" />
                                {t('Airport transfer')}
                            </Link>
                            <Link href="/log1/logistics/assets?tab=maintenance">
                                <Wrench aria-hidden="true" />
                                {t('Room problem')}
                            </Link>
                        </>
                    )}
                </div>
                <p>
                    <Link
                        className="hr-link"
                        href={`/core1/hotel/reservations${query({ id: stay.reservation_id })}`}
                    >
                        {t('Open the reservation')}
                    </Link>
                </p>
            </section>

            <Folio view={view} />

            {view.moves.length > 0 && (
                <Panel title={t('Room moves')}>
                    <List label={t('Room moves')}>
                        {view.moves.map((move) => (
                            <ListRow
                                key={move.move_id}
                                title={t('Room :from → room :to', {
                                    from: move.from_room,
                                    to: move.to_room,
                                })}
                                sub={[
                                    dateTime(move.moved_at),
                                    move.reason,
                                    move.moved_by_name,
                                    Number(move.needs_repair) === 1
                                        ? t('old room needs repair')
                                        : null,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                                end={
                                    Number(move.old_rate) ===
                                    Number(move.new_rate)
                                        ? t('Same rate')
                                        : `${money(move.old_rate)} → ${money(move.new_rate)}`
                                }
                            />
                        ))}
                    </List>
                </Panel>
            )}

            {Window && <Window view={view} onClose={close} />}
            {open === 'check-in' && (
                <CheckInWindow
                    stay={stay}
                    rooms={view.cleanRooms}
                    onClose={close}
                />
            )}
            {open === 'check-out' && view.due && (
                <SettleWindow
                    stay={stay}
                    due={view.due}
                    payMethods={view.payMethods}
                    cashAccounts={view.cashAccounts}
                    onClose={close}
                />
            )}
            {open === 'senior' && (
                <SeniorPwdForm
                    address={`${base}/${stay.reservation_id}/senior-pwd`}
                    people={people}
                    sharing={Number(stay.benefit_sharing) || guests}
                    sharingLabel={t('Guests sharing the room')}
                    amount={Number(stay.rate)}
                    amountLabel={(off) =>
                        t('About :amount off each night.', { amount: off })
                    }
                    onClose={close}
                />
            )}
        </>
    );
}
