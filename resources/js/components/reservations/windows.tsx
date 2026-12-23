import { useForm } from '@inertiajs/react';
import { Field, FormModal, ModalFooter, wasRefused } from '@/components/erp';
import { Choices, CounterField } from '@/components/erp/choices';
import {
    AccountField,
    PaymentFields,
    accountFor,
    newPayment,
} from '@/components/erp/payment-fields';
import { Input } from '@/components/ui/input';
import { newFormKey } from '@/lib/form-key';
import { money } from '@/lib/format';
import { t } from '@/lib/i18n';
import { addDays, base } from './types';
import type { ReservationView } from './types';

type WindowProps = { view: ReservationView; onClose: () => void };

const closing = (onClose: () => void) => ({
    preserveScroll: true,
    onSuccess: (page: { props: object }) => {
        if (!wasRefused(page)) {
            onClose();
        }
    },
});
const urlOf = (view: ReservationView, path: string) =>
    `${base}/${view.reservation.reservation_id}/${path}`;

export function DeclineWindow({ view, onClose }: WindowProps) {
    const form = useForm({ note: '' });
    return (
        <FormModal
            title={t('Decline :no', { no: view.reservation.res_no })}
            onClose={onClose}
        >
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(urlOf(view, 'decline'), closing(onClose));
                }}
            >
                <Field label={t('Reason')} error={form.errors.note}>
                    <Input
                        required
                        maxLength={255}
                        value={form.data.note}
                        onChange={(event) =>
                            form.setData('note', event.target.value)
                        }
                    />
                </Field>
                <ModalFooter
                    onCancel={onClose}
                    label={t('Decline the request')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

export function RoomWindow({ view, onClose }: WindowProps) {
    const form = useForm({ room_id: view.reservation.room_id ?? '' });
    return (
        <FormModal title={t('Choose the room')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(urlOf(view, 'assign'), closing(onClose));
                }}
            >
                {view.freeRooms.length === 0 ? (
                    <p className="hr-empty-state">
                        {t('No :type room is free for these nights.', {
                            type: view.reservation.type_name,
                        })}
                    </p>
                ) : (
                    <Choices
                        required
                        label={t('Free for the whole stay')}
                        items={view.freeRooms.map((room) => ({
                            value: room.room_id,
                            label: t('Room :value1', { value1: room.room_no }),
                            sub: t(
                                room.housekeeping_status,
                                undefined,
                                'status',
                            ),
                        }))}
                        value={form.data.room_id}
                        onChange={(room) => form.setData('room_id', room)}
                        error={form.errors.room_id}
                    />
                )}
                <ModalFooter
                    onCancel={onClose}
                    label={t('Save')}
                    processing={form.processing || view.freeRooms.length === 0}
                />
            </form>
        </FormModal>
    );
}

export function DepositWindow({ view, onClose }: WindowProps) {
    const asked = Number(view.reservation.deposit_required);
    const missing = Math.max(0, asked - view.heldDeposit);
    const form = useForm({
        ...newPayment(view.cashAccounts, 'Bank transfer'),
        amount: missing > 0 ? missing.toFixed(2) : '',
        form_key: newFormKey(),
    });
    const { data, setData, errors } = form;
    return (
        <FormModal title={t('Take a deposit')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(urlOf(view, 'deposit'), closing(onClose));
                }}
            >
                <p className="hr-muted">
                    {t(':received received of :asked asked', {
                        received: money(view.heldDeposit),
                        asked: money(asked),
                    })}
                </p>
                <Field label={t('Amount')} error={errors.amount}>
                    <Input
                        required
                        type="number"
                        inputMode="decimal"
                        min="0.01"
                        step="0.01"
                        value={data.amount}
                        onChange={(event) =>
                            setData('amount', event.target.value)
                        }
                    />
                </Field>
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

export function ChangeWindow({ view, onClose }: WindowProps) {
    const res = view.reservation;
    const form = useForm({
        arrival: res.arrival,
        departure: res.departure,
        adults: Number(res.adults),
        rate: '',
    });
    const { data, setData, errors } = form;
    return (
        <FormModal title={t('Change the stay')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(urlOf(view, 'modify'), closing(onClose));
                }}
            >
                <div className="hr-form-row">
                    <Field label={t('Arrival')} error={errors.arrival}>
                        <Input
                            type="date"
                            required
                            min={
                                res.arrival < view.today
                                    ? res.arrival
                                    : view.today
                            }
                            value={data.arrival}
                            onChange={(event) =>
                                setData('arrival', event.target.value)
                            }
                        />
                    </Field>
                    <Field label={t('Departure')} error={errors.departure}>
                        <Input
                            type="date"
                            required
                            min={
                                data.arrival
                                    ? addDays(data.arrival, 1)
                                    : undefined
                            }
                            value={data.departure}
                            onChange={(event) =>
                                setData('departure', event.target.value)
                            }
                        />
                    </Field>
                </div>
                <div className="hr-form-row">
                    <CounterField
                        label={t('Adults')}
                        min={1}
                        max={12}
                        value={data.adults}
                        onChange={(adults) => setData('adults', adults)}
                    />
                    <Field
                        label={t('Agreed rate (blank: price list)')}
                        error={errors.rate}
                    >
                        <Input
                            type="number"
                            inputMode="decimal"
                            min="0"
                            step="0.01"
                            value={data.rate}
                            onChange={(event) =>
                                setData('rate', event.target.value)
                            }
                        />
                    </Field>
                </div>
                <ModalFooter
                    onCancel={onClose}
                    label={t('Save')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

/** Cancel a booking, or mark a guest who never came. A deposit is kept as a fee or given back. */
export function CancelWindow({
    view,
    onClose,
    noShow = false,
}: WindowProps & { noShow?: boolean }) {
    const res = view.reservation;
    const form = useForm({
        no_show: noShow,
        note: '',
        deposit: (noShow ? 'keep' : 'refund') as 'keep' | 'refund',
        cash_account: accountFor('Bank transfer', view.cashAccounts),
    });
    const { data, setData, errors } = form;
    return (
        <FormModal
            title={
                noShow
                    ? t(':guest did not arrive', { guest: res.guest_name })
                    : t('Cancel :no', { no: res.res_no })
            }
            onClose={onClose}
        >
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(urlOf(view, 'cancel'), closing(onClose));
                }}
            >
                <Field
                    label={noShow ? t('Note (optional)') : t('Reason')}
                    error={errors.note}
                >
                    <Input
                        required={!noShow}
                        maxLength={255}
                        value={data.note}
                        onChange={(event) =>
                            setData('note', event.target.value)
                        }
                    />
                </Field>
                {view.heldDeposit > 0 && (
                    <>
                        <Choices
                            label={t('Deposit of :value1', {
                                value1: money(view.heldDeposit),
                            })}
                            items={[
                                { value: 'refund', label: t('Refund it') },
                                {
                                    value: 'keep',
                                    label: t('Keep it as a cancellation fee'),
                                },
                            ]}
                            value={data.deposit}
                            onChange={(deposit) => setData('deposit', deposit)}
                        />
                        {data.deposit === 'refund' && (
                            <AccountField
                                label={t('The money comes from')}
                                accounts={view.cashAccounts}
                                value={data.cash_account}
                                onChange={(account) =>
                                    setData('cash_account', account)
                                }
                            />
                        )}
                    </>
                )}
                <div className="ui-modal-footer">
                    <button
                        type="button"
                        className="ui-button ui-button-secondary"
                        onClick={onClose}
                    >
                        {t('Keep the booking')}
                    </button>
                    <button
                        type="submit"
                        className="ui-button ui-button-danger"
                        disabled={form.processing}
                    >
                        {noShow
                            ? t('Mark as no-show')
                            : t('Cancel the booking')}
                    </button>
                </div>
            </form>
        </FormModal>
    );
}
