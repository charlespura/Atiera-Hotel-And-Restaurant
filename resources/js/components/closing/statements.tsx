import { Link, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import {
    DataTable,
    Field,
    FormErrors,
    FormModal,
    ModalFooter,
    Panel,
    Pills,
    StatusBadge,
    linkClass,
    query,
    wasRefused,
} from '@/components/erp';
import { Input } from '@/components/ui/input';
import { date, dateRange, money } from '@/lib/format';
import { t, tc } from '@/lib/i18n';
import { base } from './types';
import type { BankData, Statement } from './types';

/** Column names stay English: the server looks for them. */
const SAMPLE = [
    'Date,Description,Withdrawal,Deposit',
    '2026-12-01,Card sales,,15000.00',
    '2026-12-02,Service charge,250.00,',
].join('\n');

type ListData = Extract<BankData, { view: null }>;

/** One bank statement: its dates and balances, and its lines from the bank's CSV file or pasted from a sheet. */
function StatementWindow({
    data,
    today,
    onClose,
}: {
    data: ListData;
    today: string;
    onClose: () => void;
}) {
    const { next } = data;
    const first = next.date_from === null;
    const form = useForm({
        account_code: data.account,
        date_from: next.date_from ?? '',
        date_to: '',
        opening_balance: String(next.opening_balance ?? ''),
        closing_balance: '',
        file: null as File | null,
        lines: '',
    });
    const { data: values, setData, errors } = form;
    return (
        <FormModal wide title={t('Add a bank statement')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(`${base}/statements`, {
                        onSuccess: (page) => {
                            if (!wasRefused(page)) {
                                onClose();
                            }
                        },
                    });
                }}
            >
                <div className="hr-form-row">
                    <Field label={t('First day')} error={errors.date_from}>
                        <Input
                            type="date"
                            required
                            readOnly={!first}
                            max={today}
                            value={values.date_from}
                            onChange={(event) =>
                                setData('date_from', event.target.value)
                            }
                        />
                    </Field>
                    <Field label={t('Last day')} error={errors.date_to}>
                        <Input
                            type="date"
                            required
                            min={values.date_from || undefined}
                            max={today}
                            value={values.date_to}
                            onChange={(event) =>
                                setData('date_to', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label={t('Opening balance')}
                        error={errors.opening_balance}
                    >
                        <Input
                            type="number"
                            required
                            readOnly={!first}
                            step="0.01"
                            inputMode="decimal"
                            value={values.opening_balance}
                            onChange={(event) =>
                                setData('opening_balance', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label={t('Closing balance')}
                        error={errors.closing_balance}
                    >
                        <Input
                            type="number"
                            required
                            step="0.01"
                            inputMode="decimal"
                            value={values.closing_balance}
                            onChange={(event) =>
                                setData('closing_balance', event.target.value)
                            }
                        />
                    </Field>
                </div>
                {!first && (
                    <p className="hr-muted">
                        {t('It starts where the last statement ended.')}
                    </p>
                )}
                <Field label={t('The bank’s file (CSV)')} error={errors.file}>
                    <input
                        type="file"
                        className="hr-input"
                        accept=".csv,.txt,text/csv,text/plain"
                        required={values.lines.trim() === ''}
                        onChange={(event) =>
                            setData('file', event.target.files?.[0] ?? null)
                        }
                    />
                </Field>
                <p className="hr-muted">
                    {t(
                        'The first row names the columns: Date, Description, and either Amount, or Withdrawal and Deposit. From Excel: Save as, then CSV.',
                    )}
                </p>
                <details className="hr-more">
                    <summary>{t('No file? Paste the rows here')}</summary>
                    <textarea
                        className="hr-input"
                        rows={6}
                        aria-label={t('Rows of the statement')}
                        placeholder={SAMPLE}
                        value={values.lines}
                        onChange={(event) =>
                            setData('lines', event.target.value)
                        }
                    />
                </details>
                <FormErrors
                    errors={{
                        account_code: errors.account_code,
                        lines: errors.lines,
                    }}
                />
                <ModalFooter
                    onCancel={onClose}
                    label={t('Save and match')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

export function Statements({
    data,
    today,
    canMatch,
}: {
    data: ListData;
    today: string;
    canMatch: boolean;
}) {
    const [adding, setAdding] = useState(false);
    const account = data.accounts.find(
        (one) => one.account_code === data.account,
    );
    const url = (statement: Statement) =>
        `${base}${query({ tab: 'bank', id: statement.statement_id })}`;
    return (
        <>
            <Pills
                label={t('Bank account')}
                current={data.account}
                items={data.accounts.map((one) => ({
                    value: one.account_code,
                    label: one.name,
                    count: Number(one.open_statements) || undefined,
                    href: `${base}${query({ tab: 'bank', account: one.account_code })}`,
                }))}
            />
            <Panel
                title={account?.name ?? t('Bank statements')}
                actions={
                    canMatch &&
                    account && (
                        <button
                            type="button"
                            className="ui-button ui-button-primary"
                            onClick={() => setAdding(true)}
                        >
                            <Plus aria-hidden="true" />
                            {t('Add a bank statement')}
                        </button>
                    )
                }
            >
                <p className="hr-muted">
                    {account?.matched_to
                        ? t('Matched with the bank up to :date.', {
                              date: date(account.matched_to),
                          })
                        : t('Not matched with the bank yet.')}
                </p>
                <DataTable
                    label={t('Bank statements')}
                    rows={data.statements}
                    rowKey={(statement) => statement.statement_id}
                    empty={t(
                        'No bank statement yet. Add the first one with the file from your online banking.',
                    )}
                    columns={[
                        {
                            label: t('Period'),
                            sort: (statement) => statement.date_from,
                            cell: (statement) => (
                                <Link
                                    className={linkClass}
                                    href={url(statement)}
                                >
                                    {dateRange(
                                        statement.date_from,
                                        statement.date_to,
                                    )}
                                </Link>
                            ),
                        },
                        {
                            label: t('Status'),
                            cell: (statement) => (
                                <>
                                    <StatusBadge status={statement.status} />
                                    <div className="hr-muted">
                                        {Number(statement.unmatched) > 0
                                            ? tc(
                                                  ':count line to match|:count lines to match',
                                                  Number(statement.unmatched),
                                              )
                                            : tc(
                                                  ':count line, all matched|:count lines, all matched',
                                                  Number(statement.line_count),
                                              )}
                                    </div>
                                </>
                            ),
                        },
                        {
                            label: t('Opening balance'),
                            numeric: true,
                            sort: (statement) =>
                                Number(statement.opening_balance),
                            cell: (statement) =>
                                money(statement.opening_balance),
                        },
                        {
                            label: t('Closing balance'),
                            numeric: true,
                            sort: (statement) =>
                                Number(statement.closing_balance),
                            cell: (statement) =>
                                money(statement.closing_balance),
                        },
                    ]}
                />
            </Panel>
            {adding && (
                <StatementWindow
                    data={data}
                    today={today}
                    onClose={() => setAdding(false)}
                />
            )}
        </>
    );
}
