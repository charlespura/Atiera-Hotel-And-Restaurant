import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { dateTime, money, whole } from '@/lib/format';
import type { Amount } from '@/lib/format';
import { t } from '@/lib/i18n';
import { BILL, base, placeOf } from './types';
import type { Order } from './types';

export type Paper = {
    print_id: string;
    paper: 'Bill' | 'Receipt' | 'Room slip';
    copy: number;
    printed_at: string;
    hotel: { name: string; address: string; tin: string };
    cashier: string;
    dishes: { name: string; unit_price: Amount; qty: Amount; amount: Amount }[];
    people: { kind: string; full_name: string; id_no: string }[];
    vat: number | null;
    payments: {
        method: string;
        reference: string | null;
        amount: number;
        received: number;
        change: number;
    }[];
    order: Order;
};

function Row({
    label,
    children,
    strong = false,
}: {
    label: ReactNode;
    children: ReactNode;
    strong?: boolean;
}) {
    return (
        <p className={strong ? 'pos-receipt-grand' : undefined}>
            <span>{label}</span>
            <strong>{children}</strong>
        </p>
    );
}

/** One printed copy, 72 mm wide for an 80 mm roll. The amounts come from the server as they were saved. */
export function PaperSheet({ paper }: { paper: Paper }) {
    const { order, hotel, dishes, people, payments } = paper;
    const less = (label: string, amount: Amount) =>
        Number(amount) > 0 && <Row label={label}>−{money(amount)}</Row>;
    const title = {
        Bill: t('Bill'),
        Receipt: t('Receipt'),
        'Room slip': t('Room charge'),
    }[paper.paper];
    return (
        <>
            {/* Not a <header>: hr-modules.css hides those on paper. */}
            <div className="pos-receipt-head">
                <strong>{hotel.name}</strong>
                {hotel.address && <span>{hotel.address}</span>}
                {hotel.tin && (
                    <span>{t('TIN: :number', { number: hotel.tin })}</span>
                )}
                <span>{order.outlet}</span>
                <b>{title}</b>
                {paper.copy > 1 && (
                    <b className="pos-receipt-reprint">
                        {t('Reprint · copy :number', { number: paper.copy })}
                    </b>
                )}
            </div>
            <section className="pos-receipt-meta">
                <Row label={t('Bill number')}>{order.order_no}</Row>
                <Row label={t('Date')}>
                    {dateTime(order.closed_at ?? paper.printed_at)}
                </Row>
                <Row label={t('Served at')}>{placeOf(order)}</Row>
                <Row label={t('Guests')}>{whole(order.covers)}</Row>
                {order.guest_name && (
                    <Row label={t('Guest')}>{order.guest_name}</Row>
                )}
                {paper.cashier && (
                    <Row label={t('Cashier')}>{paper.cashier}</Row>
                )}
                {paper.copy > 1 && (
                    <Row label={t('Printed again')}>
                        {dateTime(paper.printed_at)}
                    </Row>
                )}
            </section>
            <table className="pos-receipt-items">
                <thead>
                    <tr>
                        <th>{t('Dish')}</th>
                        <th>{t('Qty')}</th>
                        <th>{t('Amount')}</th>
                    </tr>
                </thead>
                <tbody>
                    {dishes.map((dish) => (
                        <tr key={`${dish.name}|${dish.unit_price}`}>
                            <td>
                                {dish.name}
                                {Number(dish.qty) > 1 && (
                                    <small>
                                        {t(':amount each', {
                                            amount: money(dish.unit_price),
                                        })}
                                    </small>
                                )}
                            </td>
                            <td>{whole(dish.qty)}</td>
                            <td>{money(dish.amount)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <section className="pos-receipt-totals">
                <Row label={t('Subtotal')}>{money(order.subtotal)}</Row>
                {less(t('Discount'), order.discount)}
                {less(t('Senior/PWD: no VAT'), order.benefit_vat)}
                {less(t('Senior/PWD: 20% off'), order.benefit_discount)}
                {less(
                    t('Loyalty points (:points)', {
                        points: whole(order.points_used),
                    }),
                    order.points_discount,
                )}
                {Number(order.service_charge) > 0 && (
                    <Row label={t('Service charge')}>
                        {money(order.service_charge)}
                    </Row>
                )}
                <Row strong label={t('Total')}>
                    {money(order.total)}
                </Row>
                {paper.vat !== null && (
                    <Row label={t('VAT in the total')}>{money(paper.vat)}</Row>
                )}
            </section>
            {people.length > 0 && (
                <section className="pos-receipt-payment">
                    {people.map((person) => (
                        <Row
                            key={person.kind + person.full_name + person.id_no}
                            label={t(person.kind)}
                        >
                            {person.full_name}
                            <br />
                            {t('ID :number', { number: person.id_no })}
                        </Row>
                    ))}
                </section>
            )}
            {payments.length > 0 && (
                <section className="pos-receipt-payment">
                    {payments.map((payment, index) => (
                        <div key={index}>
                            <Row
                                label={t('Paid by :method', {
                                    method: t(
                                        payment.method,
                                        undefined,
                                        'status',
                                    ),
                                })}
                            >
                                {money(payment.amount)}
                            </Row>
                            {payment.reference && (
                                <Row label={t('Reference')}>
                                    {payment.reference}
                                </Row>
                            )}
                            {payment.method === 'Cash' && (
                                <>
                                    <Row label={t('Cash received')}>
                                        {money(payment.received)}
                                    </Row>
                                    <Row label={t('Change due')}>
                                        {money(payment.change)}
                                    </Row>
                                </>
                            )}
                        </div>
                    ))}
                </section>
            )}
            {paper.paper === 'Room slip' && (
                <section className="pos-receipt-sign">
                    <p>
                        {t('Charged to room :room. Pay at check-out.', {
                            room: order.room_no ?? '',
                        })}
                    </p>
                    <div>{t("Guest's signature")}</div>
                </section>
            )}
            <footer>
                {paper.paper === 'Bill' && (
                    <p>
                        <strong>{t('Not paid yet')}</strong>
                    </p>
                )}
                <p>{t('This is not an official invoice.')}</p>
                <p>{t('Thank you!')}</p>
            </footer>
        </>
    );
}

/**
 * Prints the paper of an order: the server records the copy, then this page hands that one copy to the printer and
 * lets it go, so printing it again always counts as a reprint.
 */
export function usePaper(orderId: string) {
    const [paper, setPaper] = useState<Paper | null>(null);
    const [printing, setPrinting] = useState(false);
    const sheet = useRef<HTMLElement>(null);

    useEffect(() => {
        if (!paper || !sheet.current) {
            return;
        }
        // The page is as long as the paper: a roll printer stops there, and "Save as PDF" gives one narrow page.
        const height = Math.ceil(
            (sheet.current.getBoundingClientRect().height * 25.4) / 96 + 12,
        );
        const size = document.createElement('style');
        size.textContent = `@page { size: 80mm ${Math.max(height, 100)}mm; margin: 4mm; }`;
        document.head.append(size);
        document.body.classList.add('pos-receipt-page');
        const done = () => setPaper(null);
        window.addEventListener('afterprint', done, { once: true });
        const timer = window.setTimeout(() => window.print(), 50);
        return () => {
            window.clearTimeout(timer);
            window.removeEventListener('afterprint', done);
            document.body.classList.remove('pos-receipt-page');
            size.remove();
        };
    }, [paper]);

    return {
        printing,
        print: () =>
            router.post(
                `${base}/${orderId}/print`,
                {},
                {
                    only: [...BILL, 'paper'],
                    preserveScroll: true,
                    onStart: () => setPrinting(true),
                    onFinish: () => setPrinting(false),
                    onSuccess: (page) =>
                        setPaper((page.props.paper as Paper | null) ?? null),
                },
            ),
        paper:
            paper &&
            createPortal(
                <article
                    ref={sheet}
                    className="pos-print-receipt"
                    aria-hidden="true"
                >
                    <PaperSheet paper={paper} />
                </article>,
                document.body,
            ),
    };
}
