import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    Field,
    FormModal,
    ModalFooter,
    Select,
    StepForm,
    wasRefused,
} from '@/components/erp';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { base } from './types';
import type { LostItem, ViewItem } from './types';

type Props = { item: LostItem; onClose: () => void };

/** Sends one action on the item; the window stays open when a rule says no, so nothing typed is lost. */
const options = (onClose: () => void) => ({
    preserveScroll: true,
    onSuccess: (page: { props: object }) => {
        if (!wasRefused(page)) {
            onClose();
        }
    },
});

export function ReceiveForm({ item, onClose }: Props) {
    const form = useForm({
        storage_location: '',
        seal_no: '',
        second_custodian: '',
        cash_amount: '',
        fin_receipt_no: '',
    });
    const { data, setData, errors } = form;
    const cash = item.behavior === 'cash';
    return (
        <FormModal title={t('Receive into storage')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    form.post(
                        `${base}/${item.item_id}/receive`,
                        options(onClose),
                    );
                }}
            >
                <Field
                    label={t('Storage location')}
                    error={errors.storage_location}
                >
                    <Input
                        required={!cash}
                        maxLength={64}
                        placeholder={
                            cash
                                ? t('FIN cashier')
                                : t('Shelf B2, Safe, Fridge…')
                        }
                        value={data.storage_location}
                        onChange={(event) =>
                            setData('storage_location', event.target.value)
                        }
                    />
                </Field>
                {item.behavior === 'valuable' && (
                    <>
                        <Field label={t('Seal number')} error={errors.seal_no}>
                            <Input
                                required
                                maxLength={40}
                                value={data.seal_no}
                                onChange={(event) =>
                                    setData('seal_no', event.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label={t('Second custodian')}
                            error={errors.second_custodian}
                        >
                            <Input
                                required
                                maxLength={128}
                                value={data.second_custodian}
                                onChange={(event) =>
                                    setData(
                                        'second_custodian',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                    </>
                )}
                {cash && (
                    <>
                        <Field
                            label={t('Cash amount')}
                            error={errors.cash_amount}
                        >
                            <Input
                                required
                                type="number"
                                min="0.01"
                                step="0.01"
                                value={data.cash_amount}
                                onChange={(event) =>
                                    setData('cash_amount', event.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label={t('FIN receipt number')}
                            error={errors.fin_receipt_no}
                        >
                            <Input
                                required
                                maxLength={40}
                                value={data.fin_receipt_no}
                                onChange={(event) =>
                                    setData(
                                        'fin_receipt_no',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                    </>
                )}
                <ModalFooter
                    onCancel={onClose}
                    label={t('Receive')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

export function MoveForm({ item, onClose }: Props) {
    const form = useForm({ storage_location: '' });
    return (
        <FormModal title={t('Move storage')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    form.post(`${base}/${item.item_id}/move`, options(onClose));
                }}
            >
                <Field
                    label={t('New shelf / bin')}
                    error={form.errors.storage_location}
                >
                    <Input
                        required
                        maxLength={64}
                        placeholder={item.storage_location ?? ''}
                        value={form.data.storage_location}
                        onChange={(event) =>
                            form.setData('storage_location', event.target.value)
                        }
                    />
                </Field>
                <ModalFooter
                    onCancel={onClose}
                    label={t('Move')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

/** One reason, then one action: a wrong match, or a proposal to dispose of the item. */
export function ReasonForm({
    item,
    onClose,
    action,
}: Props & { action: 'unmatch' | 'propose-disposal' }) {
    const form = useForm({ reason: '' });
    const wrongMatch = action === 'unmatch';
    return (
        <FormModal
            title={wrongMatch ? t('Wrong match') : t('Propose disposal')}
            onClose={onClose}
        >
            <form
                className="hr-form"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    form.post(
                        `${base}/${item.item_id}/${action}`,
                        options(onClose),
                    );
                }}
            >
                <p className="hr-muted">
                    {wrongMatch
                        ? t(
                              'The item goes back to storage and the inquiry opens again.',
                          )
                        : t(
                              'Another person decides on the disposal. The item stays in storage until then.',
                          )}
                </p>
                <Field label={t('Reason')} error={form.errors.reason}>
                    <Input
                        required
                        maxLength={wrongMatch ? 400 : 255}
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                    />
                </Field>
                <ModalFooter
                    onCancel={onClose}
                    label={
                        wrongMatch
                            ? t('Unmatch')
                            : t('Send for disposal approval')
                    }
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

export function DisposeForm({ item, onClose }: Props) {
    const methods = item.disposal_methods ?? [];
    const form = useForm({
        decision: 'dispose' as 'keep' | 'dispose',
        method: methods[0] ?? 'Donate',
        witness: '',
        note: '',
    });
    const { data, setData, errors } = form;
    return (
        <FormModal title={t('Disposal approval')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    form.post(
                        `${base}/${item.item_id}/dispose`,
                        options(onClose),
                    );
                }}
            >
                <Field label={t('Decision')}>
                    <Select
                        value={data.decision}
                        options={[
                            {
                                value: 'dispose',
                                label: t('Approve disposal'),
                            },
                            { value: 'keep', label: t('Keep 30 more days') },
                        ]}
                        onChange={(event) =>
                            setData(
                                'decision',
                                event.target.value === 'keep'
                                    ? 'keep'
                                    : 'dispose',
                            )
                        }
                    />
                </Field>
                {data.decision === 'dispose' && (
                    <>
                        <Field label={t('Method')} error={errors.method}>
                            <Select
                                value={data.method}
                                options={methods}
                                onChange={(event) =>
                                    setData('method', event.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label={t('Witness (another person)')}
                            error={errors.witness}
                        >
                            <Input
                                required
                                maxLength={128}
                                value={data.witness}
                                onChange={(event) =>
                                    setData('witness', event.target.value)
                                }
                            />
                        </Field>
                    </>
                )}
                <Field label={t('Note (optional)')} error={errors.note}>
                    <Input
                        maxLength={300}
                        value={data.note}
                        onChange={(event) =>
                            setData('note', event.target.value)
                        }
                    />
                </Field>
                <ModalFooter
                    onCancel={onClose}
                    label={t('Save')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

/** Release in two steps: how it leaves, then the proof (pickup) or the address (courier). */
export function ReleaseForm({
    view,
    onClose,
}: {
    view: ViewItem;
    onClose: () => void;
}) {
    const { item } = view;
    const form = useForm<{
        method: 'Pickup' | 'Courier';
        claim_code: string;
        claimant_name: string;
        claimant_id_type: string;
        ship_address: string;
        courier: string;
        tracking_no: string;
        authorization: File | null;
    }>({
        method: 'Pickup',
        claim_code: '',
        claimant_name: item.owner_name ?? '',
        claimant_id_type: view.idTypes[0] ?? '',
        ship_address: '',
        courier: view.couriers[0] ?? '',
        tracking_no: '',
        authorization: null,
    });
    const { data, setData, errors } = form;
    const pickup = data.method === 'Pickup';
    const same = (a: string, b: string) =>
        a.trim().replace(/\s+/g, ' ').toLowerCase() ===
        b.trim().replace(/\s+/g, ' ').toLowerCase();
    const needsLetter = !same(data.claimant_name, item.owner_name ?? '');
    const byHandOnly = ['cash', 'perishable'].includes(item.behavior);

    const method = (
        <Field label={t('Method')} error={errors.method}>
            <Select
                value={data.method}
                options={[
                    { value: 'Pickup', label: t('Pickup at desk') },
                    ...(byHandOnly
                        ? []
                        : [{ value: 'Courier', label: t('Courier (COD)') }]),
                ]}
                onChange={(event) =>
                    setData(
                        'method',
                        event.target.value === 'Courier' ? 'Courier' : 'Pickup',
                    )
                }
            />
            {byHandOnly && (
                <small>
                    {t(
                        'Cash and perishables are not sent by courier: the guest picks them up.',
                    )}
                </small>
            )}
        </Field>
    );
    const proof = (
        <>
            <Field label={t('Claim code')} error={errors.claim_code}>
                <Input
                    required
                    autoComplete="off"
                    maxLength={20}
                    value={data.claim_code}
                    onChange={(event) =>
                        setData('claim_code', event.target.value)
                    }
                />
                <small>
                    {t(
                        'The guest has it in their email, or was told it by phone.',
                    )}
                </small>
            </Field>
            <Field label={t('Claimant name')} error={errors.claimant_name}>
                <Input
                    required
                    maxLength={128}
                    value={data.claimant_name}
                    onChange={(event) =>
                        setData('claimant_name', event.target.value)
                    }
                />
            </Field>
            <Field label={t('ID type shown')} error={errors.claimant_id_type}>
                <Select
                    value={data.claimant_id_type}
                    options={view.idTypes}
                    onChange={(event) =>
                        setData('claimant_id_type', event.target.value)
                    }
                />
            </Field>
            {needsLetter && (
                <Field
                    label={t('Authorization letter (if not the owner)')}
                    error={errors.authorization}
                >
                    <Input
                        required
                        type="file"
                        accept=".pdf,.jpg,.jpeg,.png"
                        onChange={(event) =>
                            setData(
                                'authorization',
                                event.target.files?.[0] ?? null,
                            )
                        }
                    />
                </Field>
            )}
        </>
    );
    const shipping = (
        <>
            <Field label={t('Shipping address')} error={errors.ship_address}>
                <Input
                    required
                    maxLength={255}
                    value={data.ship_address}
                    onChange={(event) =>
                        setData('ship_address', event.target.value)
                    }
                />
            </Field>
            <Field label={t('Courier')} error={errors.courier}>
                <Select
                    value={data.courier}
                    options={view.couriers}
                    onChange={(event) => setData('courier', event.target.value)}
                />
            </Field>
            <Field label={t('Tracking number')} error={errors.tracking_no}>
                <Input
                    required
                    maxLength={60}
                    value={data.tracking_no}
                    onChange={(event) =>
                        setData('tracking_no', event.target.value)
                    }
                />
            </Field>
        </>
    );
    return (
        <FormModal title={t('Release to owner')} onClose={onClose}>
            <StepForm
                label={t('Release to owner')}
                submitLabel={t('Release item')}
                errors={errors}
                processing={form.processing}
                onCancel={onClose}
                onFinish={() =>
                    form.post(`${base}/${item.item_id}/release`, {
                        ...options(onClose),
                        forceFormData: true,
                    })
                }
                steps={[
                    {
                        title: t('How it leaves'),
                        fields: ['method'],
                        content: method,
                    },
                    {
                        title: pickup ? t('Check the person') : t('Ship to'),
                        fields: [
                            'claim_code',
                            'claimant_name',
                            'claimant_id_type',
                            'authorization',
                            'ship_address',
                            'courier',
                            'tracking_no',
                        ],
                        content: pickup ? proof : shipping,
                    },
                ]}
            />
        </FormModal>
    );
}
