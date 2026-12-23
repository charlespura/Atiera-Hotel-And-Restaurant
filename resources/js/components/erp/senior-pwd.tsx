import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import {
    Field,
    FormModal,
    ModalFooter,
    Notice,
    wasRefused,
} from '@/components/erp';
import { Input } from '@/components/ui/input';
import { money } from '@/lib/format';
import { t, tk } from '@/lib/i18n';
import { Choices, CounterField } from './choices';

/** App\Core1\Hotel\SeniorPwdDiscount::people(): the ID number is masked. */
export type SeniorPwd = {
    person_id: string;
    kind: string;
    full_name: string;
    id_no: string;
};
type Row = SeniorPwd & { saved: string };

const KINDS = [tk('Senior citizen'), tk('PWD')];
const VAT = 0.12;
const newRow = (): Row => ({
    person_id: '',
    kind: KINDS[0],
    full_name: '',
    id_no: '',
    saved: '',
});

/**
 * Who gets the senior citizen / PWD discount on a stay or a restaurant bill, and how many people share it. `amount`
 * is the bill or one night, for the example under the form.
 */
export function SeniorPwdForm({
    address,
    people,
    sharing,
    sharingLabel,
    amount,
    amountLabel,
    only,
    onClose,
}: {
    address: string;
    people: SeniorPwd[];
    sharing: number;
    sharingLabel: string;
    amount: number;
    amountLabel: (off: string) => string;
    only?: string[];
    onClose: () => void;
}) {
    const form = useForm({
        sharing: Math.max(1, sharing),
        people: people.length
            ? people.map((person) => ({
                  ...person,
                  id_no: '',
                  saved: person.id_no,
              }))
            : [newRow()],
    });
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;
    const change = (index: number, part: Partial<Row>) =>
        setData(
            'people',
            data.people.map((row, at) =>
                at === index ? { ...row, ...part } : row,
            ),
        );
    const share =
        amount * Math.min(1, data.people.length / Math.max(1, data.sharing));
    const net = share / (1 + VAT);
    const off = share - net * 0.8;
    const send = (rows: Row[]) => {
        form.transform((now) => ({
            sharing: now.sharing,
            people: rows.map(({ person_id, kind, full_name, id_no }) => ({
                person_id,
                kind,
                full_name,
                id_no,
            })),
        }));
        form.post(address, {
            preserveScroll: true,
            ...(only ? { only } : {}),
            onSuccess: (page) => {
                if (!wasRefused(page)) {
                    onClose();
                }
            },
        });
    };
    return (
        <FormModal
            title={t('Senior citizen or PWD discount')}
            onClose={onClose}
        >
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    send(data.people);
                }}
            >
                <CounterField
                    label={sharingLabel}
                    min={1}
                    max={60}
                    value={data.sharing}
                    onChange={(value) => setData('sharing', value)}
                />
                {errors.sharing && (
                    <Notice tone="danger">{errors.sharing}</Notice>
                )}
                {data.people.map((row, index) => (
                    <div key={index} className="hr-form hr-form-part">
                        <Choices
                            label={t('Person :number', { number: index + 1 })}
                            items={KINDS.map((kind) => ({
                                value: kind,
                                label: t(kind),
                            }))}
                            value={row.kind}
                            onChange={(kind) => change(index, { kind })}
                            error={errors[`people.${index}.kind`]}
                        />
                        <div className="hr-form-row">
                            <Field
                                label={t('Name on the ID')}
                                error={errors[`people.${index}.full_name`]}
                            >
                                <Input
                                    required
                                    maxLength={160}
                                    autoComplete="off"
                                    value={row.full_name}
                                    onChange={(event) =>
                                        change(index, {
                                            full_name: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <Field
                                label={t('ID number')}
                                error={errors[`people.${index}.id_no`]}
                            >
                                <Input
                                    required={!row.saved}
                                    maxLength={60}
                                    autoComplete="off"
                                    placeholder={row.saved}
                                    value={row.id_no}
                                    onChange={(event) =>
                                        change(index, {
                                            id_no: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                        </div>
                        {data.people.length > 1 && (
                            <button
                                type="button"
                                className="ui-button ui-button-secondary"
                                onClick={() =>
                                    setData(
                                        'people',
                                        data.people.filter(
                                            (_, at) => at !== index,
                                        ),
                                    )
                                }
                            >
                                {t('Remove this person')}
                            </button>
                        )}
                    </div>
                ))}
                {data.people.length < data.sharing && (
                    <button
                        type="button"
                        className="ui-button ui-button-secondary"
                        onClick={() =>
                            setData('people', [...data.people, newRow()])
                        }
                    >
                        <Plus aria-hidden="true" />
                        {t('Add another person')}
                    </button>
                )}
                <p className="hr-muted">
                    {t(
                        'By law their share has no VAT and 20% off. Check the ID card first.',
                    )}{' '}
                    {amount > 0 && amountLabel(money(off))}
                </p>
                <ModalFooter
                    onCancel={onClose}
                    label={t('Give the discount')}
                    processing={form.processing}
                >
                    {people.length > 0 && (
                        <button
                            type="button"
                            className="ui-button ui-button-secondary"
                            disabled={form.processing}
                            onClick={() => send([])}
                        >
                            {t('Take the discount off')}
                        </button>
                    )}
                </ModalFooter>
            </form>
        </FormModal>
    );
}
