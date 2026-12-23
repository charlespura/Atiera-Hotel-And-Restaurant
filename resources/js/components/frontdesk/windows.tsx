import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    EmptyState,
    Field,
    FormModal,
    ModalFooter,
    Select,
    wasRefused,
} from '@/components/erp';
import { Choices } from '@/components/erp/choices';
import { LoyaltyCard, UsePoints } from '@/components/erp/loyalty-card';
import { ManagerFields, noManager } from '@/components/erp/manager-fields';
import {
    AccountField,
    PaymentFields,
    accountFor,
    newPayment,
} from '@/components/erp/payment-fields';
import { Input } from '@/components/ui/input';
import { newFormKey } from '@/lib/form-key';
import { money, whole } from '@/lib/format';
import { t, tk } from '@/lib/i18n';
import { base } from './types';
import type { MoveRoom, StayView } from './types';

type WindowProps = { view: StayView; onClose: () => void };

/** The window closes when the server accepted it, and stays open with the reason when it did not. */
const closing = (onClose: () => void) => ({
    preserveScroll: true,
    onSuccess: (page: { props: object }) => {
        if (!wasRefused(page)) {
            onClose();
        }
    },
});

const urlOf = (view: StayView, path: string) =>
    `${base}/${view.reservation.reservation_id}/${path}`;

function AmountField({
    label,
    value,
    error,
    max,
    onChange,
}: {
    label: ReactNode;
    value: string;
    error?: string;
    max?: number;
    onChange: (value: string) => void;
}) {
    return (
        <Field label={label} error={error}>
            <Input
                required
                type="number"
                inputMode="decimal"
                min="0.01"
                max={max}
                step="0.01"
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </Field>
    );
}

export function ChargeWindow({ view, onClose }: WindowProps) {
    const form = useForm({
        kind: '',
        amount: '',
        description: '',
        own_use: false,
        form_key: newFormKey(),
    });
    const { data, setData, errors } = form;
    const words = view.chargeKinds.map((kind) => t(kind, undefined, 'status'));
    // The kind is a good description by itself: the desk types one only to say more.
    const choose = (kind: string) =>
        setData((now) => ({
            ...now,
            kind,
            description:
                now.description === '' || words.includes(now.description)
                    ? kind === 'Other'
                        ? ''
                        : t(kind, undefined, 'status')
                    : now.description,
        }));
    return (
        <FormModal title={t('Add a charge')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(urlOf(view, 'charge'), closing(onClose));
                }}
            >
                <Choices
                    required
                    label={t('What is it for?')}
                    items={view.chargeKinds.map((kind, index) => ({
                        value: kind,
                        label: words[index],
                    }))}
                    value={data.kind}
                    onChange={choose}
                    error={errors.kind}
                />
                <div className="hr-form-row">
                    <AmountField
                        label={t('Amount (VAT incl.)')}
                        value={data.amount}
                        error={errors.amount}
                        onChange={(amount) => setData('amount', amount)}
                    />
                    <Field label={t('Description')} error={errors.description}>
                        <Input
                            required
                            maxLength={200}
                            placeholder={t('Late check-out, extra bed…')}
                            value={data.description}
                            onChange={(event) =>
                                setData('description', event.target.value)
                            }
                        />
                    </Field>
                </div>
                {view.people.length > 0 && (
                    <label className="hr-check">
                        <input
                            type="checkbox"
                            checked={data.own_use}
                            onChange={(event) =>
                                setData('own_use', event.target.checked)
                            }
                        />
                        {t(
                            'Only the senior citizen or PWD used it: no VAT and 20% off',
                        )}
                    </label>
                )}
                <ModalFooter
                    onCancel={onClose}
                    label={t('Add the charge')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

export function DiscountWindow({ view, onClose }: WindowProps) {
    const form = useForm({
        discount: true,
        amount: '',
        description: '',
        form_key: newFormKey(),
        ...noManager,
    });
    const { data, setData, errors } = form;
    const amount = Number(data.amount);
    const needsManager =
        amount > view.discountLimitAmount ||
        (view.balance > 0 &&
            amount > (view.balance * view.discountLimitPercent) / 100);
    return (
        <FormModal title={t('Discount')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(urlOf(view, 'charge'), closing(onClose));
                }}
            >
                <p className="hr-muted">
                    {t('Balance now: :amount', { amount: money(view.balance) })}
                </p>
                <div className="hr-form-row">
                    <AmountField
                        label={t('Amount (₱)')}
                        value={data.amount}
                        error={errors.amount}
                        onChange={(value) => setData('amount', value)}
                    />
                    <Field label={t('Reason')} error={errors.description}>
                        <Input
                            required
                            maxLength={200}
                            value={data.description}
                            onChange={(event) =>
                                setData('description', event.target.value)
                            }
                        />
                    </Field>
                </div>
                {needsManager && (
                    <ManagerFields
                        value={data}
                        onChange={(manager) =>
                            setData((now) => ({ ...now, ...manager }))
                        }
                        reason={t(
                            'A manager approves discounts over :amount or :percent% of the balance.',
                            {
                                amount: money(view.discountLimitAmount),
                                percent: view.discountLimitPercent,
                            },
                        )}
                    />
                )}
                <ModalFooter
                    onCancel={onClose}
                    label={t('Apply discount')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

export function PaymentWindow({ view, onClose }: WindowProps) {
    const form = useForm({
        ...newPayment(view.cashAccounts),
        amount: view.balance > 0 ? view.balance.toFixed(2) : '',
        form_key: newFormKey(),
    });
    const { data, setData, errors } = form;
    return (
        <FormModal title={t('Take a payment')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(urlOf(view, 'payment'), closing(onClose));
                }}
            >
                <AmountField
                    label={t('Amount')}
                    value={data.amount}
                    error={errors.amount}
                    onChange={(amount) => setData('amount', amount)}
                />
                <PaymentFields
                    methods={view.payMethods}
                    accounts={view.cashAccounts}
                    value={data}
                    onChange={(payment) =>
                        setData((now) => ({ ...now, ...payment }))
                    }
                    errors={errors}
                />
                <ModalFooter
                    onCancel={onClose}
                    label={t('Take :amount', { amount: money(data.amount) })}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

const REASONS = [
    tk('Aircon or shower problem'),
    tk('Too noisy'),
    tk('The guest asked for it'),
    tk('Upgrade'),
];

/** Another room during the stay. The rate stays unless the desk says so; housekeeping cleans the old room. */
export function MoveWindow({ view, onClose }: WindowProps) {
    const stay = view.reservation;
    const rooms = view.moveRooms;
    const form = useForm({
        room_id: '',
        reason: '',
        new_rate: false,
        needs_repair: false,
    });
    const { data, setData, errors } = form;
    const [others, setOthers] = useState(!rooms.some((room) => room.same_type));
    const chosen = rooms.find((room) => room.room_id === data.room_id);
    const shown = rooms.filter((room) => others || room.same_type);
    const newRate =
        chosen && Number(chosen.rate) !== Number(stay.rate) ? chosen : null;
    const tile = (room: MoveRoom) => ({
        value: room.room_id,
        label: t('Room :value1', { value1: room.room_no }),
        sub: room.same_type
            ? t(room.housekeeping_status, undefined, 'status')
            : `${room.type_name} · ${money(room.rate)}`,
    });
    return (
        <FormModal
            title={t('Move :guest from room :room', {
                guest: stay.guest_name,
                room: stay.room_no ?? '',
            })}
            onClose={onClose}
        >
            {rooms.length === 0 ? (
                <>
                    <EmptyState>
                        {t(
                            'No clean room is free for the nights left. Ask housekeeping to finish one.',
                        )}
                    </EmptyState>
                    <div className="ui-modal-footer">
                        <button
                            type="button"
                            className="ui-button ui-button-secondary"
                            onClick={onClose}
                        >
                            {t('Close')}
                        </button>
                    </div>
                </>
            ) : (
                <form
                    className="hr-form"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(urlOf(view, 'move'), closing(onClose));
                    }}
                >
                    <Choices
                        required
                        label={t('New room (clean and free)')}
                        items={shown.map(tile)}
                        value={data.room_id}
                        onChange={(room) =>
                            setData((now) => ({
                                ...now,
                                room_id: room,
                                new_rate: false,
                            }))
                        }
                        error={errors.room_id}
                    />
                    {!others && rooms.some((room) => !room.same_type) && (
                        <button
                            type="button"
                            className="ui-button ui-button-secondary"
                            onClick={() => setOthers(true)}
                        >
                            {t('Show other room types')}
                        </button>
                    )}
                    {newRate && (
                        <Choices
                            label={t('Rate for the nights left')}
                            items={[
                                {
                                    value: 'keep',
                                    label: t('Keep :rate a night', {
                                        rate: money(stay.rate),
                                    }),
                                },
                                {
                                    value: 'new',
                                    label: t('Charge :rate a night', {
                                        rate: money(newRate.rate),
                                    }),
                                },
                            ]}
                            value={data.new_rate ? 'new' : 'keep'}
                            onChange={(rate) =>
                                setData('new_rate', rate === 'new')
                            }
                        />
                    )}
                    <Field label={t('Reason')} error={errors.reason}>
                        <Input
                            required
                            maxLength={255}
                            value={data.reason}
                            onChange={(event) =>
                                setData('reason', event.target.value)
                            }
                        />
                    </Field>
                    <div className="hr-quick">
                        {REASONS.map((reason) => (
                            <button
                                key={reason}
                                type="button"
                                className="ui-button ui-button-secondary"
                                onClick={() => setData('reason', t(reason))}
                            >
                                {t(reason)}
                            </button>
                        ))}
                    </div>
                    <label className="hr-check">
                        <input
                            type="checkbox"
                            checked={data.needs_repair}
                            onChange={(event) =>
                                setData('needs_repair', event.target.checked)
                            }
                        />
                        {t(
                            'Room :room needs repair: close it and tell maintenance',
                            { room: stay.room_no ?? '' },
                        )}
                    </label>
                    <ModalFooter
                        onCancel={onClose}
                        label={
                            chosen
                                ? t('Move to room :room', {
                                      room: chosen.room_no,
                                  })
                                : t('Move the guest')
                        }
                        processing={form.processing}
                    />
                </form>
            )}
        </FormModal>
    );
}

export function CompanyWindow({ view, onClose }: WindowProps) {
    const form = useForm({
        customer_id: view.reservation.customer_id ?? '',
    });
    return (
        <FormModal title={t('Bill to company (city ledger)')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(urlOf(view, 'city-ledger'), closing(onClose));
                }}
            >
                <Field
                    label={t('Company or agency')}
                    error={form.errors.customer_id}
                >
                    <Select
                        required
                        blank={t('Select…')}
                        options={view.customers.map((customer) => ({
                            value: customer.customer_id,
                            label: customer.name,
                        }))}
                        value={form.data.customer_id}
                        onChange={(event) =>
                            form.setData('customer_id', event.target.value)
                        }
                    />
                </Field>
                <p className="hr-muted">
                    {t(
                        'Finance gets an invoice for :amount, and the guest’s bill becomes zero.',
                        { amount: money(view.balance) },
                    )}
                </p>
                <ModalFooter
                    onCancel={onClose}
                    label={t('Move :amount to their account', {
                        amount: money(view.balance),
                    })}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

export function RefundWindow({ view, onClose }: WindowProps) {
    const form = useForm({
        cash_account: accountFor('Cash', view.cashAccounts),
        ...noManager,
    });
    return (
        <FormModal title={t('Refund overpayment')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(urlOf(view, 'refund'), closing(onClose));
                }}
            >
                <p className="hr-due">
                    <span>{t('To give back')}</span>
                    <strong>{money(-view.balance)}</strong>
                </p>
                <AccountField
                    label={t('The money comes from')}
                    accounts={view.cashAccounts}
                    value={form.data.cash_account}
                    onChange={(account) =>
                        form.setData('cash_account', account)
                    }
                />
                <ManagerFields
                    value={form.data}
                    onChange={(manager) =>
                        form.setData((now) => ({ ...now, ...manager }))
                    }
                    reason={t('A manager approves every refund.')}
                />
                <ModalFooter
                    onCancel={onClose}
                    label={t('Refund :amount', {
                        amount: money(-view.balance),
                    })}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

export function LoyaltyWindow({ view, onClose }: WindowProps) {
    const { loyalty, reservation } = view;
    const inHouse = reservation.status === 'Checked in';
    return (
        <FormModal title={t('Loyalty points')} onClose={onClose}>
            <div className="hr-form">
                {loyalty.member ? (
                    <LoyaltyCard member={loyalty.member}>
                        {loyalty.earned > 0 ? (
                            <p className="hr-muted">
                                {t('This stay earned :points points.', {
                                    points: whole(loyalty.earned),
                                })}
                            </p>
                        ) : (
                            inHouse &&
                            loyalty.enabled &&
                            loyalty.member.status === 'Active' && (
                                <p className="hr-muted">
                                    {t(
                                        'This stay earns points at check-out, for what the guest pays.',
                                    )}
                                </p>
                            )
                        )}
                        {inHouse && loyalty.use && (
                            <UsePoints
                                key={`${loyalty.use.max}-${loyalty.pending?.points ?? 0}`}
                                address={urlOf(view, 'points')}
                                use={loyalty.use}
                                pending={loyalty.pending}
                            />
                        )}
                    </LoyaltyCard>
                ) : (
                    <p>{t('Not a loyalty member.')}</p>
                )}
                <div className="ui-modal-footer">
                    <button
                        type="button"
                        className="ui-button ui-button-secondary"
                        onClick={onClose}
                    >
                        {t('Close')}
                    </button>
                    {!loyalty.member && loyalty.enroll && (
                        <Link
                            className="ui-button ui-button-primary"
                            href={loyalty.enroll}
                        >
                            {t('Enroll')}
                        </Link>
                    )}
                </div>
            </div>
        </FormModal>
    );
}
