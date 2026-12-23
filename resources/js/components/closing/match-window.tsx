import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    EmptyState,
    Field,
    FormModal,
    ModalFooter,
    Select,
    wasRefused,
} from '@/components/erp';
import { Choices } from '@/components/erp/choices';
import { Input } from '@/components/ui/input';
import { date, money } from '@/lib/format';
import { t } from '@/lib/i18n';
import { base, cents } from './types';
import type { AccountOption, BankLine, BookLine, StatementView } from './types';

const SHOWN = 30;

/** One bank line: tick the entries it is made of, or, when the books do not have it yet, prepare its entry. */
export function MatchWindow({
    view,
    line,
    accounts,
    onClose,
}: {
    view: StatementView;
    line: BankLine;
    accounts: AccountOption[];
    onClose: () => void;
}) {
    const [way, setWay] = useState<'entries' | 'new'>('entries');
    const [search, setSearch] = useState('');
    const [day, setDay] = useState('');
    const address = `${base}/statements/${view.statement.statement_id}`;
    const amount = cents(line.amount);
    const free = view.open.filter((entry) => !entry.later);
    const same = free.filter((entry) => cents(entry.amount) === amount);
    const match = useForm({
        bank_line_id: line.bank_line_id,
        // The one entry with this amount is ticked already.
        entries: same.length === 1 ? [same[0].line_id] : ([] as string[]),
    });
    const record = useForm({
        bank_line_id: line.bank_line_id,
        account_code: '',
        description: line.description,
    });
    const picked = match.data.entries;
    const sum = free
        .filter((entry) => picked.includes(entry.line_id))
        .reduce((total, entry) => total + cents(entry.amount), 0);
    const days = (entry: BookLine) =>
        Math.abs(Date.parse(entry.entry_date) - Date.parse(line.line_date));
    const words = search.trim().toLowerCase();
    const shown = free
        .filter(
            (entry) =>
                (day === '' || entry.entry_date === day) &&
                `${entry.entry_no} ${entry.description} ${entry.memo ?? ''} ${entry.amount}`
                    .toLowerCase()
                    .includes(words),
        )
        .sort(
            (a, b) =>
                Number(cents(b.amount) === amount) -
                    Number(cents(a.amount) === amount) || days(a) - days(b),
        );
    const done = {
        preserveScroll: true,
        onSuccess: (page: { props: object }) => {
            if (!wasRefused(page)) {
                onClose();
            }
        },
    };
    return (
        <FormModal wide title={t('Match a bank line')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (way === 'entries') {
                        match.post(`${address}/match`, done);
                    } else {
                        record.post(`${address}/record`, done);
                    }
                }}
            >
                <p className="hr-due">
                    <span>
                        {[
                            date(line.line_date),
                            line.description,
                            line.reference,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </span>
                    <strong>{money(line.amount)}</strong>
                </p>
                <Choices
                    label={t('Is it in the books?')}
                    value={way}
                    onChange={setWay}
                    items={[
                        { value: 'entries', label: t('Yes, choose the entry') },
                        {
                            value: 'new',
                            label: t('No, it is new'),
                            sub: t('Bank fee, interest…'),
                            disabled: line.entry_no !== null,
                        },
                    ]}
                />
                {way === 'entries' ? (
                    <>
                        {free.length > 8 && (
                            <div className="hr-form-row">
                                <Input
                                    type="search"
                                    aria-label={t('Search entries')}
                                    placeholder={t('Search entries…')}
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                                <Input
                                    type="date"
                                    aria-label={t('Only this day')}
                                    title={t('Only this day')}
                                    max={view.statement.date_to}
                                    value={day}
                                    onChange={(event) =>
                                        setDay(event.target.value)
                                    }
                                />
                            </div>
                        )}
                        {/* The bank often pays a whole day of card sales as one amount. */}
                        {(words !== '' || day !== '') && shown.length > 1 && (
                            <button
                                type="button"
                                className="ui-button ui-button-secondary"
                                onClick={() =>
                                    match.setData(
                                        'entries',
                                        shown.map((entry) => entry.line_id),
                                    )
                                }
                            >
                                {t('Tick all :count: :sum', {
                                    count: shown.length,
                                    sum: money(
                                        shown.reduce(
                                            (total, entry) =>
                                                total + cents(entry.amount),
                                            0,
                                        ) / 100,
                                    ),
                                })}
                            </button>
                        )}
                        {shown.length === 0 ? (
                            <EmptyState>
                                {t(
                                    'No open entry in the books up to the end of this statement.',
                                )}
                            </EmptyState>
                        ) : (
                            <ul className="hr-pick">
                                {shown.slice(0, SHOWN).map((entry) => (
                                    <li key={entry.line_id}>
                                        <label>
                                            <input
                                                type="checkbox"
                                                checked={picked.includes(
                                                    entry.line_id,
                                                )}
                                                onChange={(event) =>
                                                    match.setData(
                                                        'entries',
                                                        event.target.checked
                                                            ? [
                                                                  ...picked,
                                                                  entry.line_id,
                                                              ]
                                                            : picked.filter(
                                                                  (id) =>
                                                                      id !==
                                                                      entry.line_id,
                                                              ),
                                                    )
                                                }
                                            />
                                            <span>
                                                {entry.description}
                                                <small>
                                                    {date(entry.entry_date)} ·{' '}
                                                    {entry.entry_no}
                                                </small>
                                            </span>
                                            <b>{money(entry.amount)}</b>
                                        </label>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {shown.length > SHOWN && (
                            <p className="hr-muted">
                                {t(
                                    'The nearest :count of :all are shown. Search to find another.',
                                    { count: SHOWN, all: shown.length },
                                )}
                            </p>
                        )}
                        {picked.length > 0 && sum !== amount && (
                            <p className="hr-muted" role="status">
                                {t('Chosen: :sum. Still missing: :rest.', {
                                    sum: money(sum / 100),
                                    rest: money((amount - sum) / 100),
                                })}
                            </p>
                        )}
                        <ModalFooter
                            onCancel={onClose}
                            label={t('Match')}
                            processing={
                                match.processing ||
                                picked.length === 0 ||
                                sum !== amount
                            }
                        />
                    </>
                ) : (
                    <>
                        <div className="hr-form-row">
                            <Field
                                label={
                                    amount < 0
                                        ? t('What was it paid for?')
                                        : t('Where did the money come from?')
                                }
                                error={record.errors.account_code}
                            >
                                <Select
                                    required
                                    blank={t('Choose an account…')}
                                    options={accounts.filter(
                                        (account) =>
                                            account.value !==
                                            view.statement.account_code,
                                    )}
                                    value={record.data.account_code}
                                    onChange={(event) =>
                                        record.setData(
                                            'account_code',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label={t('Description')}
                                error={record.errors.description}
                            >
                                <Input
                                    maxLength={200}
                                    value={record.data.description}
                                    onChange={(event) =>
                                        record.setData(
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                        <p className="hr-muted">
                            {t(
                                'It is saved as a draft entry. When another person posts it, this line matches by itself.',
                            )}
                        </p>
                        <ModalFooter
                            onCancel={onClose}
                            label={t('Prepare the entry')}
                            processing={record.processing}
                        />
                    </>
                )}
            </form>
        </FormModal>
    );
}
