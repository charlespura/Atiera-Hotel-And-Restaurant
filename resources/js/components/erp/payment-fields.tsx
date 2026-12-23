import { useId } from 'react';
import { Field, Select } from '@/components/erp';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { Choices } from './choices';

export type Payment = {
    method: string;
    reference: string;
    cash_account: string;
};
export type Account = { value: string; label: string };

/** Cash goes to the cash account and everything else to the bank, unless the desk chooses another account. */
export function accountFor(method: string, accounts: Account[]): string {
    const usual = method === 'Cash' ? '1000' : '1010';
    return accounts.some((account) => account.value === usual)
        ? usual
        : (accounts[0]?.value ?? '');
}

export const newPayment = (accounts: Account[], method = 'Cash'): Payment => ({
    method,
    reference: '',
    cash_account: accountFor(method, accounts),
});

/** Which account the money goes to: shown in a line, and changed only when it is not the usual one. */
export function AccountField({
    accounts,
    value,
    onChange,
    label = t('The money goes to'),
}: {
    accounts: Account[];
    value: string;
    onChange: (value: string) => void;
    label?: string;
}) {
    const id = useId();
    const chosen = accounts.find((account) => account.value === value);
    return (
        <details className="hr-more">
            <summary>
                {label} <strong>{chosen?.label ?? '—'}</strong>
            </summary>
            <Select
                id={id}
                aria-label={label}
                options={accounts}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </details>
    );
}

/** How a guest pays: the method, its reference, and the account. */
export function PaymentFields({
    methods,
    accounts,
    value,
    onChange,
    errors = {},
}: {
    methods: string[];
    accounts: Account[];
    value: Payment;
    onChange: (value: Payment) => void;
    errors?: Partial<Record<string, string>>;
}) {
    return (
        <>
            <Choices
                label={t('How does the guest pay?')}
                items={methods.map((method) => ({
                    value: method,
                    label: t(method, undefined, 'status'),
                }))}
                value={value.method}
                onChange={(method) =>
                    onChange({
                        ...value,
                        method,
                        cash_account: accountFor(method, accounts),
                    })
                }
                error={errors.method}
            />
            {value.method !== 'Cash' && (
                <Field
                    label={t('Approval or reference number')}
                    error={errors.reference}
                >
                    <Input
                        required
                        maxLength={64}
                        autoComplete="off"
                        value={value.reference}
                        onChange={(event) =>
                            onChange({
                                ...value,
                                reference: event.target.value,
                            })
                        }
                    />
                </Field>
            )}
            <AccountField
                accounts={accounts}
                value={value.cash_account}
                onChange={(cash_account) =>
                    onChange({ ...value, cash_account })
                }
            />
        </>
    );
}
