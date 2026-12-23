import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    Field,
    FormModal,
    ModalFooter,
    Notice,
    Select,
    wasRefused,
} from '@/components/erp';
import { Choices } from '@/components/erp/choices';
import { AccountField, accountFor } from '@/components/erp/payment-fields';
import { Input } from '@/components/ui/input';
import { money } from '@/lib/format';
import { t, tk } from '@/lib/i18n';
import { cashChoices } from './order-lines';
import { base, roomGuest } from './types';
import type { Bill, Till } from './types';

const ROOM = 'Room';
const METHODS = [tk('Cash'), tk('Card'), tk('E-wallet')];

/** Close the bill: cash with the change, card or e-wallet with its reference, or on the guest's room. */
export function PayWindow({
    bill,
    till,
    unsent,
    onSend,
    onClose,
}: {
    bill: Bill;
    till: Till;
    unsent: number;
    onSend: () => void;
    onClose: () => void;
}) {
    const { order } = bill;
    const total = Number(order.total);
    const address = `${base}/${order.order_id}`;
    const [how, setHow] = useState(
        order.order_type === 'Room service' ? ROOM : 'Cash',
    );
    const form = useForm({
        method: 'Cash',
        tendered: '',
        reference: '',
        cash_account: accountFor('Cash', till.cashAccounts),
        reservation_id: order.reservation_id ?? '',
    });
    const { data, setData, errors } = form;
    const change = Math.round((Number(data.tendered) - total) * 100) / 100;
    const choose = (method: string) => {
        setHow(method);
        if (method !== ROOM) {
            setData((now) => ({
                ...now,
                method,
                cash_account: accountFor(method, till.cashAccounts),
            }));
        }
    };
    const send = (tendered = data.tendered) => {
        form.transform((now) => ({ ...now, tendered }));
        form.post(`${address}/${how === ROOM ? 'room' : 'pay'}`, {
            preserveScroll: true,
            onSuccess: (page) => {
                if (!wasRefused(page)) {
                    onClose();
                }
            },
        });
    };
    return (
        <FormModal
            title={t('Pay :order', { order: order.order_no })}
            onClose={onClose}
        >
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    send();
                }}
            >
                <p className="hr-due">
                    <span>{t('To pay')}</span>
                    <strong>{money(total)}</strong>
                </p>
                {unsent > 0 && (
                    <Notice>
                        {t('Dishes not sent to the kitchen yet: :count.', {
                            count: unsent,
                        })}{' '}
                        <button
                            type="button"
                            className="hr-link"
                            onClick={onSend}
                        >
                            {t('Send them now')}
                        </button>
                    </Notice>
                )}
                <Choices
                    label={t('How does the guest pay?')}
                    value={how}
                    onChange={choose}
                    items={[
                        ...METHODS.map((method) => ({
                            value: method,
                            label: t(method, undefined, 'status'),
                        })),
                        {
                            value: ROOM,
                            label: t('Charge to room'),
                            disabled: till.inhouseGuests.length === 0,
                        },
                    ]}
                />
                {how === 'Cash' && (
                    <>
                        <div className="hr-quick">
                            {cashChoices(total).map((amount, index) => (
                                <button
                                    key={amount}
                                    type="button"
                                    className="ui-button ui-button-secondary"
                                    onClick={() =>
                                        setData('tendered', amount.toFixed(2))
                                    }
                                >
                                    {index === 0
                                        ? t('Exact amount')
                                        : money(amount).replace(/\.00$/, '')}
                                </button>
                            ))}
                        </div>
                        <Field
                            label={t('Cash received')}
                            error={errors.tendered}
                        >
                            <Input
                                required
                                type="number"
                                inputMode="decimal"
                                min={total}
                                step="0.01"
                                value={data.tendered}
                                onChange={(event) =>
                                    setData('tendered', event.target.value)
                                }
                            />
                        </Field>
                        <p className="hr-due pos-change" aria-live="polite">
                            <span>{t('Change')}</span>
                            <strong>
                                {change >= 0 && data.tendered !== ''
                                    ? money(change)
                                    : '—'}
                            </strong>
                        </p>
                    </>
                )}
                {(how === 'Card' || how === 'E-wallet') && (
                    <Field
                        label={t('Approval or reference number')}
                        error={errors.reference}
                    >
                        <Input
                            required
                            maxLength={64}
                            autoComplete="off"
                            value={data.reference}
                            onChange={(event) =>
                                setData('reference', event.target.value)
                            }
                        />
                    </Field>
                )}
                {how === ROOM ? (
                    <Field
                        label={t('In-house guest')}
                        error={errors.reservation_id}
                    >
                        <Select
                            required
                            blank={t('Select in-house guest…')}
                            options={till.inhouseGuests.map(roomGuest)}
                            value={data.reservation_id}
                            onChange={(event) =>
                                setData('reservation_id', event.target.value)
                            }
                        />
                    </Field>
                ) : (
                    <AccountField
                        accounts={till.cashAccounts}
                        value={data.cash_account}
                        onChange={(value) => setData('cash_account', value)}
                    />
                )}
                <ModalFooter
                    onCancel={onClose}
                    processing={form.processing}
                    label={
                        how === ROOM
                            ? t('Charge :amount to the room', {
                                  amount: money(total),
                              })
                            : t('Take :amount', { amount: money(total) })
                    }
                />
            </form>
        </FormModal>
    );
}
