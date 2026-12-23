import { Link, router, useForm } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    DataTable,
    Field,
    FormModal,
    ModalFooter,
    Notice,
    Panel,
    StatusBadge,
    wasRefused,
} from '@/components/erp';
import { confirmBefore } from '@/components/shell/step-up-dialog';
import { Input } from '@/components/ui/input';
import { date, money, monthYear } from '@/lib/format';
import { t, tc } from '@/lib/i18n';
import { base } from './types';
import type { Check, Finding, Month } from './types';

function Findings({
    items,
    tone,
}: {
    items: Finding[];
    tone: 'danger' | 'warning';
}) {
    return items.map((item) => (
        <Notice key={item.text} tone={tone}>
            {item.text}{' '}
            {item.url && (
                <Link className="hr-link" href={item.url}>
                    {t('Open')}
                </Link>
            )}
        </Notice>
    ));
}

/** What stands in the way first; then a password, and nothing can be dated in the month any more. */
function CloseWindow({
    month,
    check,
    onClose,
}: {
    month: string;
    check?: Check;
    onClose: () => void;
}) {
    const form = useForm({ month, note: '' });
    const result = check?.month === month ? check : null;
    const name = monthYear(month);
    useEffect(() => {
        router.reload({ only: ['check'], data: { month }, preserveUrl: true });
    }, [month]);
    return (
        <FormModal title={t('Close :month', { month: name })} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    void confirmBefore('close a month', () =>
                        form.post(`${base}/close`, {
                            onSuccess: (page) => {
                                if (!wasRefused(page)) {
                                    onClose();
                                }
                            },
                        }),
                    );
                }}
            >
                {result === null ? (
                    <p className="hr-muted" role="status">
                        {t('Checking the month…')}
                    </p>
                ) : (
                    <>
                        <Findings items={result.blockers} tone="danger" />
                        <Findings items={result.warnings} tone="warning" />
                        {result.blockers.length === 0 &&
                            result.warnings.length === 0 && (
                                <Notice tone="success">
                                    {t(
                                        'Everything is ready to close this month.',
                                    )}
                                </Notice>
                            )}
                        {result.earlier > 0 && (
                            <p>
                                {tc(
                                    ':count earlier month closes with it.|:count earlier months close with it.',
                                    result.earlier,
                                )}
                            </p>
                        )}
                    </>
                )}
                <p className="hr-muted">
                    {t(
                        'After closing, no entry, sale, bill or payment can be dated in this month. A manager of Finance can open the last closed month again.',
                    )}
                </p>
                <Field label={t('Note (optional)')} error={form.errors.note}>
                    <Input
                        maxLength={255}
                        value={form.data.note}
                        onChange={(event) =>
                            form.setData('note', event.target.value)
                        }
                    />
                </Field>
                <ModalFooter
                    onCancel={onClose}
                    label={t('Close the month')}
                    processing={
                        form.processing ||
                        result === null ||
                        result.blockers.length > 0
                    }
                />
            </form>
        </FormModal>
    );
}

function ReopenWindow({
    month,
    onClose,
}: {
    month: string;
    onClose: () => void;
}) {
    const form = useForm({ month, reason: '' });
    return (
        <FormModal
            title={t('Open :month again', { month: monthYear(month) })}
            onClose={onClose}
        >
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    void confirmBefore('open a closed month again', () =>
                        form.post(`${base}/reopen`, {
                            onSuccess: (page) => {
                                if (!wasRefused(page)) {
                                    onClose();
                                }
                            },
                        }),
                    );
                }}
            >
                <Field label={t('Reason')} error={form.errors.reason}>
                    <Input
                        required
                        maxLength={255}
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                    />
                </Field>
                <ModalFooter
                    onCancel={onClose}
                    label={t('Open the month again')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

export function Months({
    months,
    check,
    canClose,
}: {
    months: Month[];
    check?: Check;
    canClose: boolean;
}) {
    const [closing, setClosing] = useState('');
    const [reopening, setReopening] = useState('');
    // Months close in order: the oldest open one with entries comes next, and empty months before it close with it.
    const waiting = months.filter((month) => month.status === 'Open');
    const next =
        waiting.findLast(
            (month) => month.revenue !== 0 || month.expenses !== 0,
        ) ?? waiting[0];
    return (
        <Panel
            title={t('Months')}
            actions={
                canClose &&
                next && (
                    <button
                        type="button"
                        className="ui-button ui-button-primary"
                        onClick={() => setClosing(next.month)}
                    >
                        <Lock aria-hidden="true" />
                        {t('Close :month', { month: monthYear(next.month) })}
                    </button>
                )
            }
        >
            <p className="hr-muted">
                {t(
                    'Match the bank, post the drafts, then close the month. A closed month cannot be changed: a mistake found later is corrected in the open month.',
                )}
            </p>
            <DataTable
                label={t('Months')}
                rows={months}
                rowKey={(month) => month.month}
                empty={t('No posted entries yet.')}
                columns={[
                    {
                        label: t('Month'),
                        sort: (month) => month.month,
                        cell: (month) => (
                            <strong>{monthYear(month.month)}</strong>
                        ),
                    },
                    {
                        label: t('Status'),
                        cell: (month) => (
                            <>
                                <StatusBadge status={month.status} />
                                {month.last && (
                                    <div className="hr-muted">
                                        {[
                                            month.last.action === month.status
                                                ? null
                                                : t(
                                                      month.last.action,
                                                      undefined,
                                                      'status',
                                                  ),
                                            month.last.done_by_name,
                                            date(month.last.done_at),
                                            month.last.note,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </div>
                                )}
                            </>
                        ),
                    },
                    {
                        label: t('Revenue'),
                        numeric: true,
                        sort: (month) => month.revenue,
                        cell: (month) => money(month.revenue),
                    },
                    {
                        label: t('Expenses'),
                        numeric: true,
                        sort: (month) => month.expenses,
                        cell: (month) => money(month.expenses),
                    },
                    {
                        label: t('Net income'),
                        numeric: true,
                        sort: (month) => month.revenue - month.expenses,
                        cell: (month) => money(month.revenue - month.expenses),
                    },
                    ...(canClose
                        ? [
                              {
                                  label: t('Actions'),
                                  cell: (month: Month) =>
                                      month.latest_closed ? (
                                          <button
                                              type="button"
                                              className="ui-button ui-button-secondary"
                                              onClick={() =>
                                                  setReopening(month.month)
                                              }
                                          >
                                              {t('Open again')}
                                          </button>
                                      ) : (
                                          month.status === 'Open' && (
                                              <button
                                                  type="button"
                                                  className="ui-button ui-button-secondary"
                                                  onClick={() =>
                                                      setClosing(month.month)
                                                  }
                                              >
                                                  {t('Check')}
                                              </button>
                                          )
                                      ),
                              },
                          ]
                        : []),
                ]}
            />
            {closing !== '' && (
                <CloseWindow
                    key={closing}
                    month={closing}
                    check={check}
                    onClose={() => setClosing('')}
                />
            )}
            {reopening !== '' && (
                <ReopenWindow
                    month={reopening}
                    onClose={() => setReopening('')}
                />
            )}
        </Panel>
    );
}
