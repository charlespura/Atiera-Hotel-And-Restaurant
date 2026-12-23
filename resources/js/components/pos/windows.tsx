import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import {
    Field,
    FormModal,
    ModalFooter,
    Notice,
    wasRefused,
} from '@/components/erp';
import { Choices, CounterField } from '@/components/erp/choices';
import { LoyaltyCard, UsePoints } from '@/components/erp/loyalty-card';
import { ManagerFields, noManager } from '@/components/erp/manager-fields';
import { Input } from '@/components/ui/input';
import { money } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { ShownLine } from './order-lines';
import { base } from './types';
import type { Bill } from './types';

/** Sends one action on the bill; the window stays open when a rule says no, so nothing typed is lost. */
const options = (onClose: () => void) => ({
    preserveScroll: true,
    onSuccess: (page: { props: object }) => {
        if (!wasRefused(page)) {
            onClose();
        }
    },
});

/** A dish not sent yet: how many, and what the kitchen should know. */
export function LineWindow({
    line,
    onSave,
    onClose,
}: {
    line: ShownLine;
    onSave: (qty: number, notes: string) => void;
    onClose: () => void;
}) {
    const [qty, setQty] = useState(Number(line.qty));
    const [notes, setNotes] = useState(line.notes ?? '');
    const save = (count: number) => {
        onSave(count, notes.trim());
        onClose();
    };
    return (
        <FormModal title={line.name} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    save(qty);
                }}
            >
                <Field label={t('Note for the kitchen')}>
                    <Input
                        maxLength={255}
                        placeholder={t('No ice, less salt…')}
                        value={notes}
                        onChange={(event) => setNotes(event.target.value)}
                    />
                </Field>
                <CounterField
                    label={t('How many')}
                    min={1}
                    max={50}
                    value={qty}
                    onChange={setQty}
                />
                <ModalFooter onCancel={onClose} label={t('Save')}>
                    <button
                        type="button"
                        className="ui-button ui-button-secondary"
                        onClick={() => save(0)}
                    >
                        {t('Remove')}
                    </button>
                </ModalFooter>
            </form>
        </FormModal>
    );
}

/** Take back a dish the kitchen has, or the whole order: a manager approves it. */
export function VoidWindow({
    bill,
    line,
    onClose,
}: {
    bill: Bill;
    line: ShownLine | null;
    onClose: () => void;
}) {
    const form = useForm({ reason: '', ...noManager });
    const address = `${base}/${bill.order.order_id}`;
    return (
        <FormModal
            title={
                line
                    ? t('Void :count × :dish', {
                          count: line.qty,
                          dish: line.name,
                      })
                    : t('Void :order', { order: bill.order.order_no })
            }
            onClose={onClose}
        >
            <form
                className="hr-form"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    form.post(
                        line
                            ? `${address}/lines/${line.line_id}/void`
                            : `${address}/void`,
                        options(onClose),
                    );
                }}
            >
                <Field label={t('Reason for void')} error={form.errors.reason}>
                    <Input
                        required
                        maxLength={255}
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                    />
                </Field>
                <ManagerFields
                    value={form.data}
                    onChange={(manager) =>
                        form.setData((now) => ({ ...now, ...manager }))
                    }
                    reason={t('A manager approves every void.')}
                />
                <ModalFooter
                    onCancel={onClose}
                    label={line ? t('Void dish') : t('Void order')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

/** Two discounts never go together: say so before anything is typed. */
export function OneOrTheOther({
    title,
    onClose,
    children,
}: {
    title: string;
    onClose: () => void;
    children: ReactNode;
}) {
    return (
        <FormModal title={title} onClose={onClose}>
            <Notice>{children}</Notice>
            <div className="ui-modal-footer">
                <button
                    type="button"
                    className="ui-button ui-button-primary"
                    onClick={onClose}
                >
                    {t('Close')}
                </button>
            </div>
        </FormModal>
    );
}

const PERCENTS = [5, 10, 20];

export function DiscountWindow({
    bill,
    onClose,
}: {
    bill: Bill;
    onClose: () => void;
}) {
    const { order, discountLimitPercent } = bill;
    const form = useForm({
        kind: 'percent' as 'percent' | 'amount',
        value: '',
        reason: order.discount_reason ?? '',
        ...noManager,
    });
    const { data, setData, errors } = form;
    const subtotal = Number(order.subtotal);
    const amount =
        data.kind === 'percent'
            ? (subtotal * Math.min(100, Number(data.value))) / 100
            : Number(data.value);
    const needsManager = amount > (subtotal * discountLimitPercent) / 100;
    const address = `${base}/${order.order_id}/discount`;
    return (
        <FormModal title={t('Discount')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    form.post(address, options(onClose));
                }}
            >
                <Choices
                    label={t('Type')}
                    value={data.kind}
                    onChange={(kind) =>
                        setData((now) => ({ ...now, kind, value: '' }))
                    }
                    items={[
                        { value: 'percent', label: t('Percent (%)') },
                        { value: 'amount', label: t('Amount (₱)') },
                    ]}
                />
                {data.kind === 'percent' && (
                    <div className="hr-quick">
                        {PERCENTS.map((percent) => (
                            <button
                                key={percent}
                                type="button"
                                className="ui-button ui-button-secondary"
                                onClick={() =>
                                    setData('value', String(percent))
                                }
                            >
                                {percent}%
                            </button>
                        ))}
                    </div>
                )}
                <div className="hr-form-row">
                    <Field label={t('Value')} error={errors.value}>
                        <Input
                            required
                            type="number"
                            inputMode="decimal"
                            min="0.01"
                            step="0.01"
                            value={data.value}
                            onChange={(event) =>
                                setData('value', event.target.value)
                            }
                        />
                    </Field>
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
                </div>
                {amount > 0 && (
                    <p className="hr-muted">
                        {t(':amount off the bill.', { amount: money(amount) })}
                    </p>
                )}
                {needsManager && (
                    <ManagerFields
                        value={data}
                        onChange={(manager) =>
                            setData((now) => ({ ...now, ...manager }))
                        }
                        reason={t(
                            'A manager approves discounts over :percent%.',
                            { percent: discountLimitPercent },
                        )}
                    />
                )}
                <ModalFooter
                    onCancel={onClose}
                    label={t('Apply discount')}
                    processing={form.processing}
                >
                    {Number(order.discount) > 0 && (
                        <button
                            type="button"
                            className="ui-button ui-button-secondary"
                            onClick={() =>
                                router.delete(address, options(onClose))
                            }
                        >
                            {t('Take the discount off')}
                        </button>
                    )}
                </ModalFooter>
            </form>
        </FormModal>
    );
}

/** Find the guest's membership for this bill, by exact member number, email or phone. The bill earns when it is paid. */
export function MemberWindow({
    bill,
    onClose,
}: {
    bill: Bill;
    onClose: () => void;
}) {
    const { order, loyalty } = bill;
    const form = useForm({ lookup: '' });
    const address = `${base}/${order.order_id}/member`;
    if (!loyalty.member) {
        return (
            <FormModal title={t('Loyalty member')} onClose={onClose}>
                <form
                    className="hr-form"
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        form.post(address, { preserveScroll: true });
                    }}
                >
                    <Field
                        label={t('Member number, email or phone')}
                        error={form.errors.lookup}
                    >
                        <Input
                            required
                            maxLength={128}
                            autoComplete="off"
                            value={form.data.lookup}
                            onChange={(event) =>
                                form.setData('lookup', event.target.value)
                            }
                        />
                    </Field>
                    <ModalFooter
                        onCancel={onClose}
                        label={t('Find member')}
                        processing={form.processing}
                    />
                </form>
            </FormModal>
        );
    }
    return (
        <FormModal title={t('Loyalty member')} onClose={onClose}>
            <div className="hr-form">
                <LoyaltyCard member={loyalty.member}>
                    <p className="hr-muted">
                        {t(
                            'Points are added when the bill is paid. A bill charged to a room counts at check-out.',
                        )}
                    </p>
                </LoyaltyCard>
                {loyalty.use && (
                    <UsePoints
                        key={`${loyalty.use.max}-${loyalty.pending?.points ?? 0}`}
                        address={`${base}/${order.order_id}/points`}
                        use={loyalty.use}
                        pending={loyalty.pending}
                    />
                )}
                <div className="ui-modal-footer">
                    {!loyalty.use?.points && (
                        <button
                            type="button"
                            className="ui-button ui-button-secondary"
                            onClick={() =>
                                router.delete(address, options(onClose))
                            }
                        >
                            {t('Remove member')}
                        </button>
                    )}
                    <button
                        type="button"
                        className="ui-button ui-button-primary"
                        onClick={onClose}
                    >
                        {t('Done')}
                    </button>
                </div>
            </div>
        </FormModal>
    );
}
