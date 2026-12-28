import { Link, router } from '@inertiajs/react';
import {
    BadgePercent,
    Ban,
    ChefHat,
    IdCard,
    Printer,
    Star,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import { query } from '@/components/erp';
import { SeniorPwdForm } from '@/components/erp/senior-pwd';
import { useRefresh } from '@/hooks/use-refresh';
import { money } from '@/lib/format';
import { t, tc } from '@/lib/i18n';
import { BillPanel } from './bill-panel';
import { DishMenu } from './dish-menu';
import type { ShownLine } from './order-lines';
import { usePaper } from './paper';
import { PayWindow } from './pay';
import { BILL, base } from './types';
import type { Bill, Dish, Till } from './types';
import { useTaps } from './use-taps';
import {
    DiscountWindow,
    LineWindow,
    MemberWindow,
    OneOrTheOther,
    VoidWindow,
} from './windows';

type Window =
    | { name: 'pay' | 'discount' | 'senior' | 'member' | 'void' }
    | { name: 'line' | 'void-line'; line: ShownLine };

/** An open order: tap dishes on the left, the bill on the right (one of the two on a phone). */
export function OrderScreen({
    bill,
    menu,
    till,
    canUse,
}: {
    bill: Bill;
    menu: Dish[];
    till: Till;
    canUse: boolean;
}) {
    const { order, loyalty } = bill;
    const canChange = canUse && order.status === 'Open';
    const taps = useTaps(bill);
    const { paper, printing, print } = usePaper(order.order_id);
    const [open, setOpen] = useState<Window | null>(null);
    const [side, setSide] = useState<'menu' | 'bill'>(
        canChange && bill.lines.length === 0 ? 'menu' : 'bill',
    );
    useRefresh(['bill'], 20, taps.busy || !canChange);

    const address = `${base}/${order.order_id}`;
    const on = taps.lines.filter((line) => line.kitchen_status !== 'Void');
    const unsent = on.filter((line) => !line.sent_at);
    const count = (lines: ShownLine[]) =>
        lines.reduce((sum, line) => sum + Number(line.qty), 0);
    const ready = on.filter((line) => line.kitchen_status === 'Ready');
    const close = () => setOpen(null);
    const act = (path: string) =>
        taps.whenSaved(() =>
            router.post(
                `${address}/${path}`,
                {},
                { only: BILL, preserveScroll: true },
            ),
        );
    const show = (window: Window) => taps.whenSaved(() => setOpen(window));
    const tools = [
        {
            name: 'senior',
            icon: IdCard,
            label: t('Senior / PWD'),
            shown: true,
        },
        {
            name: 'discount',
            icon: BadgePercent,
            label: t('Discount'),
            shown: true,
        },
        {
            name: 'member',
            icon: Star,
            label: t('Loyalty'),
            shown: loyalty.enabled || loyalty.member !== null,
        },
        { name: 'void', icon: Ban, label: t('Void order'), shown: true },
    ] as const;
    const printLabel = {
        Open: t('Print bill'),
        Paid: t('Print receipt'),
        'Charged to room': t('Print room slip'),
    }[order.status];
    const printButton = printLabel && (
        <button
            type="button"
            className="ui-button ui-button-secondary"
            disabled={printing || Number(order.total) <= 0}
            onClick={() => taps.whenSaved(print)}
        >
            <Printer aria-hidden="true" />
            {printLabel}
        </button>
    );

    return (
        <>
            {paper}
            <div className="pos-order" data-side={canChange ? side : 'closed'}>
                <div className="pos-columns">
                    {canChange && (
                        <DishMenu
                            dishes={menu}
                            lines={taps.lines}
                            onTap={taps.tap}
                        />
                    )}
                    <BillPanel
                        bill={bill}
                        lines={taps.lines}
                        busy={taps.busy}
                        canChange={canChange}
                        onChange={(line, qty) => taps.change(line, qty)}
                        onOpen={(line) => setOpen({ name: 'line', line })}
                        onVoid={(line) => show({ name: 'void-line', line })}
                    >
                        {canChange && (
                            <>
                                <div className="pos-actions">
                                    {ready.length > 0 && (
                                        <button
                                            type="button"
                                            className="ui-button ui-button-success"
                                            onClick={() => act('served')}
                                        >
                                            {t('Served (:count)', {
                                                count: count(ready),
                                            })}
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        className={`ui-button ${unsent.length > 0 ? 'ui-button-primary' : 'ui-button-secondary'}`}
                                        disabled={unsent.length === 0}
                                        onClick={() => act('send')}
                                    >
                                        <ChefHat aria-hidden="true" />
                                        {unsent.length > 0
                                            ? t('Send :count to the kitchen', {
                                                  count: count(unsent),
                                              })
                                            : t('All sent')}
                                    </button>
                                    <button
                                        type="button"
                                        className={`ui-button ${unsent.length > 0 ? 'ui-button-secondary' : 'ui-button-primary'}`}
                                        disabled={on.length === 0}
                                        onClick={() => show({ name: 'pay' })}
                                    >
                                        <Wallet aria-hidden="true" />
                                        {t('Pay')}
                                    </button>
                                </div>
                                {printButton}
                                <div className="hr-tools pos-tools">
                                    {tools
                                        .filter((tool) => tool.shown)
                                        .map(({ name, icon: Icon, label }) => (
                                            <button
                                                key={name}
                                                type="button"
                                                onClick={() => show({ name })}
                                            >
                                                <Icon aria-hidden="true" />
                                                {label}
                                            </button>
                                        ))}
                                </div>
                            </>
                        )}
                        {!canChange && printButton}
                        {order.status !== 'Open' && (
                            <Link
                                className="ui-button ui-button-primary"
                                href={`${base}${query({ outlet: order.outlet_id })}`}
                            >
                                {t('Back to the tables')}
                            </Link>
                        )}
                    </BillPanel>
                </div>
                {canChange && (
                    <button
                        type="button"
                        className={`ui-button pos-switch ${side === 'menu' ? 'ui-button-primary' : 'ui-button-secondary'}`}
                        onClick={() =>
                            setSide(side === 'menu' ? 'bill' : 'menu')
                        }
                    >
                        {side === 'menu'
                            ? `${tc(':count dish|:count dishes', count(on))} · ${taps.busy ? '…' : money(order.total)} · ${t('Open the bill')}`
                            : t('Add dishes')}
                    </button>
                )}
            </div>
            {open?.name === 'pay' && (
                <PayWindow
                    bill={bill}
                    till={till}
                    unsent={count(unsent)}
                    onSend={() => act('send')}
                    onClose={close}
                />
            )}
            {open?.name === 'discount' &&
                (bill.people.length > 0 ? (
                    <OneOrTheOther title={t('Discount')} onClose={close}>
                        {t(
                            'This bill has the senior citizen / PWD discount. A guest gets one or the other: take that one off first.',
                        )}
                    </OneOrTheOther>
                ) : (
                    <DiscountWindow bill={bill} onClose={close} />
                ))}
            {open?.name === 'member' && (
                <MemberWindow bill={bill} onClose={close} />
            )}
            {open?.name === 'senior' && Number(order.discount) > 0 && (
                <OneOrTheOther
                    title={t('Senior citizen or PWD discount')}
                    onClose={close}
                >
                    {t(
                        'This bill already has a discount. A guest gets one or the other: take that discount off first.',
                    )}
                </OneOrTheOther>
            )}
            {open?.name === 'senior' && Number(order.discount) === 0 && (
                <SeniorPwdForm
                    address={`${address}/senior-pwd`}
                    people={bill.people}
                    sharing={order.covers}
                    sharingLabel={t('Guests sharing this bill')}
                    amount={Number(order.subtotal)}
                    amountLabel={(off) =>
                        t('About :amount off this bill.', { amount: off })
                    }
                    only={BILL}
                    onClose={close}
                />
            )}
            {(open?.name === 'void' || open?.name === 'void-line') && (
                <VoidWindow
                    bill={bill}
                    line={open.name === 'void-line' ? open.line : null}
                    onClose={close}
                />
            )}
            {open?.name === 'line' && (
                <LineWindow
                    line={open.line}
                    onSave={(qty, notes) => taps.change(open.line, qty, notes)}
                    onClose={close}
                />
            )}
        </>
    );
}
