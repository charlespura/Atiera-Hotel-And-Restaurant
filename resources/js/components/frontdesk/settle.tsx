import { useForm } from '@inertiajs/react';
import { FormModal, ModalFooter, Notice, wasRefused } from '@/components/erp';
import { PaymentFields, newPayment } from '@/components/erp/payment-fields';
import type { Account } from '@/components/erp/payment-fields';
import { newFormKey } from '@/lib/form-key';
import { dateTime, money } from '@/lib/format';
import { t, tc } from '@/lib/i18n';
import { base } from './types';
import type { Due, Stay } from './types';

/** Check out in one step: the bill with the nights still to charge, the payment, done. */
export function SettleWindow({
    stay,
    due,
    payMethods,
    cashAccounts,
    onClose,
}: {
    stay: Stay;
    due: Due;
    payMethods: string[];
    cashAccounts: Account[];
    onClose: () => void;
}) {
    const form = useForm({
        ...newPayment(cashAccounts),
        form_key: newFormKey(),
    });
    const early = due.nights === 0 ? null : due;
    const guest = stay.guest_name;
    const rides = due.transfers.reduce((sum, trip) => sum + trip.amount, 0);
    const submit = () => {
        form.transform((data) => ({ ...data, total: due.total }));
        form.post(`${base}/${stay.reservation_id}/settle`, {
            onSuccess: (page) => {
                if (!wasRefused(page)) {
                    onClose();
                }
            },
        });
    };
    return (
        <FormModal title={t('Check out :guest', { guest })} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    submit();
                }}
            >
                <dl className="hr-sum">
                    <div>
                        <dt>{t('On the bill now')}</dt>
                        <dd>{money(due.total - due.amount - rides)}</dd>
                    </div>
                    {early && (
                        <div>
                            <dt>
                                {tc(
                                    ':count night not charged yet|:count nights not charged yet',
                                    early.nights,
                                )}
                            </dt>
                            <dd>{money(early.amount)}</dd>
                        </div>
                    )}
                    {due.transfers.map((trip) => (
                        <div key={trip.trip_no}>
                            <dt>
                                {t(':transfer on :date, not finished yet', {
                                    transfer: t('Transfer :number', {
                                        number: trip.trip_no,
                                    }),
                                    date: dateTime(trip.depart_at),
                                })}
                            </dt>
                            <dd>{money(trip.amount)}</dd>
                        </div>
                    ))}
                </dl>
                {due.transfers.length > 0 && (
                    <Notice tone="info">
                        {t(
                            'The guest pays the transfer now. If they will not take it, cancel it in Trips first.',
                        )}
                    </Notice>
                )}
                <p className="hr-due">
                    <span>{t('To pay')}</span>
                    <strong>{money(due.total)}</strong>
                </p>
                {due.total > 0 && (
                    <PaymentFields
                        methods={payMethods}
                        accounts={cashAccounts}
                        value={form.data}
                        onChange={(payment) =>
                            form.setData((now) => ({ ...now, ...payment }))
                        }
                        errors={form.errors}
                    />
                )}
                {due.total < 0 ? (
                    <>
                        <Notice>
                            {t(
                                'The guest paid too much. Open the stay and refund the difference first.',
                            )}
                        </Notice>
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
                    <ModalFooter
                        onCancel={onClose}
                        processing={form.processing}
                        label={
                            due.total > 0
                                ? t('Take :amount and check out', {
                                      amount: money(due.total),
                                  })
                                : t('Check out')
                        }
                    />
                )}
            </form>
        </FormModal>
    );
}
