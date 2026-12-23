import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Trash2, Undo2, Wand2 } from 'lucide-react';
import { Fragment, useState } from 'react';
import {
    DataTable,
    FilterPills,
    Notice,
    Panel,
    StatusBadge,
    query,
} from '@/components/erp';
import { date, dateRange, money } from '@/lib/format';
import { t, tc } from '@/lib/i18n';
import { MatchWindow } from './match-window';
import { base, cents } from './types';
import type { AccountOption, BankLine, BookLine, StatementView } from './types';

const EntryLink = ({
    entry,
}: {
    entry: { entry_id: string | null; entry_no: string | null };
}) => (
    <Link
        className="hr-link"
        href={`/fin/financials/ledger?id=${entry.entry_id}`}
    >
        {entry.entry_no}
    </Link>
);

/** What a bank line is matched with, or what it waits for. */
function LineState({ line }: { line: BankLine }) {
    if (line.matches.length > 0) {
        return (
            <>
                <span className="hr-badge hr-badge-success">
                    {t('Matched')}
                </span>
                <div className="hr-muted">
                    {line.matches.map((entry, index) => (
                        <Fragment key={entry.line_id}>
                            {index > 0 && ', '}
                            <EntryLink entry={entry} />
                        </Fragment>
                    ))}
                </div>
            </>
        );
    }
    return line.entry_no ? (
        <>
            <span className="hr-badge hr-badge-info">
                {t('Waiting for posting')}
            </span>
            <div className="hr-muted">
                <EntryLink entry={line} />
            </div>
        </>
    ) : (
        <span className="hr-badge hr-badge-warning">{t('To match')}</span>
    );
}

/** A bank statement next to the books: every line gets its entry, and the two balances must agree. */
export function Matching({
    view,
    accounts,
    canMatch,
}: {
    view: StatementView;
    accounts: AccountOption[];
    canMatch: boolean;
}) {
    const { statement } = view;
    const address = `${base}/statements/${statement.statement_id}`;
    const open = statement.status === 'Open';
    const canChange = open && canMatch;
    const [show, setShow] = useState<'open' | 'all'>(
        view.unmatched > 0 ? 'open' : 'all',
    );
    const [matching, setMatching] = useState('');
    const [ticked, setTicked] = useState<string[]>([]);
    const line = view.lines.find((one) => one.bank_line_id === matching);
    const unmatched = view.lines.filter((one) => one.matches.length === 0);
    const chosen = view.open.filter((entry) => ticked.includes(entry.line_id));
    const cancels =
        chosen.length > 1 &&
        chosen.reduce((sum, entry) => sum + cents(entry.amount), 0) === 0;
    const agrees = cents(view.difference) === 0;
    const act = (path: string, data = {}) =>
        router.post(`${address}/${path}`, data, { preserveScroll: true });
    const label = (entry: BookLine) => (
        <>
            {entry.description}
            <div className="hr-muted">
                <EntryLink entry={entry} />
            </div>
        </>
    );

    return (
        <>
            <section className="hr-card hr-stay">
                <header>
                    <Link
                        className="ui-icon-button"
                        href={`${base}${query({ tab: 'bank', account: statement.account_code })}`}
                        aria-label={t('Bank statements')}
                        title={t('Bank statements')}
                    >
                        <ArrowLeft aria-hidden="true" />
                    </Link>
                    <div>
                        <h2>{statement.account_name}</h2>
                        <p className="hr-muted">
                            {dateRange(statement.date_from, statement.date_to)}
                        </p>
                        <p className="hr-stay-marks">
                            <StatusBadge status={statement.status} />
                            {view.unmatched > 0 && (
                                <span className="hr-badge hr-badge-warning">
                                    {tc(
                                        ':count line to match|:count lines to match',
                                        view.unmatched,
                                    )}
                                </span>
                            )}
                            {statement.finished_by_name && (
                                <span className="hr-muted">
                                    {statement.finished_by_name}
                                </span>
                            )}
                        </p>
                    </div>
                    <div className="hr-stay-due">
                        <span className="hr-muted">{t('Difference')}</span>
                        <strong>{money(view.difference)}</strong>
                        <span
                            className={`hr-badge hr-badge-${agrees ? 'success' : 'warning'}`}
                        >
                            {agrees
                                ? t('The balances agree')
                                : t('Not equal yet')}
                        </span>
                    </div>
                </header>
                <dl className="hr-sum">
                    <div>
                        <dt>
                            {t('In the books on :date', {
                                date: date(statement.date_to),
                            })}
                        </dt>
                        <dd>{money(view.books)}</dd>
                    </div>
                    <div>
                        <dt>{t('In the books, but not at the bank yet')}</dt>
                        <dd>{money(-view.outstanding)}</dd>
                    </div>
                    <div>
                        <dt>{t('The bank’s closing balance')}</dt>
                        <dd>{money(-Number(statement.closing_balance))}</dd>
                    </div>
                </dl>
                {cents(view.start_difference) !== 0 && (
                    <Notice>
                        {t(
                            'Before the first statement, on :date, the books had :amount and the bank did not agree. Correct the opening balance of this account in the journal.',
                            {
                                date: date(view.start_date),
                                amount: money(view.start_difference),
                            },
                        )}
                    </Notice>
                )}
                {canMatch && (
                    <div className="hr-tools">
                        {open && (
                            <>
                                <button
                                    type="button"
                                    className="is-main"
                                    disabled={view.unmatched > 0 || !agrees}
                                    onClick={() => act('finish')}
                                >
                                    {t('Finish')}
                                </button>
                                {view.unmatched > 0 && (
                                    <button
                                        type="button"
                                        onClick={() => act('auto')}
                                    >
                                        <Wand2 aria-hidden="true" />
                                        {t('Auto match')}
                                    </button>
                                )}
                                {view.is_last && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            if (
                                                window.confirm(
                                                    t(
                                                        'Delete this bank statement and its matches? The books do not change.',
                                                    ),
                                                )
                                            ) {
                                                router.delete(address);
                                            }
                                        }}
                                    >
                                        <Trash2 aria-hidden="true" />
                                        {t('Delete statement')}
                                    </button>
                                )}
                            </>
                        )}
                        {!open && view.is_last && (
                            <button type="button" onClick={() => act('reopen')}>
                                <Undo2 aria-hidden="true" />
                                {t('Open again')}
                            </button>
                        )}
                    </div>
                )}
            </section>

            <Panel title={t('Lines of the bank')}>
                <DataTable
                    label={t('Lines of the bank')}
                    rows={show === 'open' ? unmatched : view.lines}
                    rowKey={(one) => one.bank_line_id}
                    empty={t('Every line is matched.')}
                    filters={
                        <FilterPills
                            label={t('Show')}
                            active={show}
                            onChange={setShow}
                            items={[
                                {
                                    key: 'open',
                                    label: t('To match'),
                                    count: unmatched.length,
                                },
                                {
                                    key: 'all',
                                    label: t('All'),
                                    count: view.lines.length,
                                },
                            ]}
                        />
                    }
                    columns={[
                        {
                            label: t('Description'),
                            cell: (one) => (
                                <>
                                    {one.description}
                                    {one.reference && (
                                        <div className="hr-muted">
                                            {one.reference}
                                        </div>
                                    )}
                                </>
                            ),
                        },
                        {
                            label: t('Date'),
                            sort: (one) => one.line_date,
                            cell: (one) => date(one.line_date),
                        },
                        {
                            label: t('Amount'),
                            numeric: true,
                            sort: (one) => Number(one.amount),
                            cell: (one) => money(one.amount),
                        },
                        {
                            label: t('Status'),
                            cell: (one) => <LineState line={one} />,
                        },
                        ...(canChange
                            ? [
                                  {
                                      label: t('Actions'),
                                      cell: (one: BankLine) =>
                                          one.matches.length > 0 ? (
                                              <button
                                                  type="button"
                                                  className="ui-button ui-button-secondary"
                                                  onClick={() =>
                                                      act('unmatch', {
                                                          match: one.bank_line_id,
                                                      })
                                                  }
                                              >
                                                  {t('Undo')}
                                              </button>
                                          ) : (
                                              <button
                                                  type="button"
                                                  className="ui-button ui-button-secondary"
                                                  onClick={() =>
                                                      setMatching(
                                                          one.bank_line_id,
                                                      )
                                                  }
                                              >
                                                  {t('Match')}
                                              </button>
                                          ),
                                  },
                              ]
                            : []),
                    ]}
                />
            </Panel>

            <Panel
                title={t('In the books, but not at the bank yet')}
                actions={
                    canChange &&
                    cancels && (
                        <button
                            type="button"
                            className="ui-button ui-button-secondary"
                            onClick={() => {
                                act('match', {
                                    bank_line_id: null,
                                    entries: ticked,
                                });
                                setTicked([]);
                            }}
                        >
                            {t('These cancel each other')}
                        </button>
                    )
                }
            >
                <p className="hr-muted">
                    {t(
                        'Checks nobody cashed yet, or card sales the bank pays later. A payment and its reversal: tick both, so they leave this list.',
                    )}
                </p>
                <DataTable
                    label={t('In the books, but not at the bank yet')}
                    rows={view.open}
                    rowKey={(entry) => entry.line_id}
                    empty={t('Everything in the books is at the bank too.')}
                    columns={[
                        {
                            label: t('Entry'),
                            sort: (entry) =>
                                `${entry.description} ${entry.entry_no}`,
                            cell: (entry) =>
                                canChange && !entry.later ? (
                                    <label className="hr-check">
                                        <input
                                            type="checkbox"
                                            checked={ticked.includes(
                                                entry.line_id,
                                            )}
                                            onChange={(event) =>
                                                setTicked(
                                                    event.target.checked
                                                        ? [
                                                              ...ticked,
                                                              entry.line_id,
                                                          ]
                                                        : ticked.filter(
                                                              (id) =>
                                                                  id !==
                                                                  entry.line_id,
                                                          ),
                                                )
                                            }
                                        />
                                        <span>{label(entry)}</span>
                                    </label>
                                ) : (
                                    label(entry)
                                ),
                        },
                        {
                            label: t('Date'),
                            sort: (entry) => entry.entry_date,
                            cell: (entry) => date(entry.entry_date),
                        },
                        {
                            label: t('Amount'),
                            numeric: true,
                            sort: (entry) => Number(entry.amount),
                            cell: (entry) => money(entry.amount),
                        },
                    ]}
                />
            </Panel>

            {view.cancelled.length > 0 && (
                <Panel title={t('Entries that cancel each other')}>
                    <DataTable
                        label={t('Entries that cancel each other')}
                        rows={view.cancelled}
                        rowKey={(group) => String(group[0].cancel_group)}
                        empty=""
                        columns={[
                            {
                                label: t('Entries'),
                                cell: (group) =>
                                    group
                                        .map(
                                            (entry) =>
                                                `${entry.entry_no} (${money(entry.amount)})`,
                                        )
                                        .join(', '),
                            },
                            ...(canChange
                                ? [
                                      {
                                          label: t('Actions'),
                                          cell: (group: BookLine[]) => (
                                              <button
                                                  type="button"
                                                  className="ui-button ui-button-secondary"
                                                  onClick={() =>
                                                      act('unmatch', {
                                                          match: group[0]
                                                              .cancel_group,
                                                      })
                                                  }
                                              >
                                                  {t('Undo')}
                                              </button>
                                          ),
                                      },
                                  ]
                                : []),
                        ]}
                    />
                </Panel>
            )}

            {line && (
                <MatchWindow
                    key={line.bank_line_id}
                    view={view}
                    line={line}
                    accounts={accounts}
                    onClose={() => setMatching('')}
                />
            )}
        </>
    );
}
