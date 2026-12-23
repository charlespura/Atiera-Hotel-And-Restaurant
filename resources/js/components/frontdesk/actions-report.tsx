import { router } from '@inertiajs/react';
import { DataTable, Panel, Stat, Stats } from '@/components/erp';
import { Input } from '@/components/ui/input';
import { dateTime, money } from '@/lib/format';
import { t, tc } from '@/lib/i18n';
import { base } from './types';
import type { ReportData } from './types';

/** A day's discounts and refunds: who asked for them and who approved. */
export function ActionsReport({ data }: { data: ReportData }) {
    return (
        <>
            {data.byClerk.length > 0 && (
                <Stats>
                    {data.byClerk.map((clerk) => (
                        <Stat
                            key={clerk.clerk}
                            label={clerk.clerk}
                            value={money(clerk.amount)}
                            detail={tc(
                                ':count action|:count actions',
                                clerk.count,
                            )}
                        />
                    ))}
                </Stats>
            )}
            <Panel
                title={t('Voids, discounts and refunds')}
                actions={
                    <Input
                        type="date"
                        className="w-auto"
                        aria-label={t('Day')}
                        value={data.day}
                        onChange={(event) =>
                            router.get(base, {
                                tab: 'reports',
                                day: event.target.value,
                            })
                        }
                    />
                }
            >
                <DataTable
                    label={t('Discounts and refunds')}
                    rows={data.actions}
                    rowKey={(event) => JSON.stringify(event)}
                    empty={t('No discounts or refunds for this date.')}
                    columns={[
                        {
                            label: t('Reservation'),
                            cell: (event) => event.reference,
                        },
                        {
                            label: t('Time'),
                            sort: (event) => event.event_at,
                            cell: (event) => dateTime(event.event_at),
                        },
                        { label: t('Action'), cell: (event) => event.action },
                        {
                            label: t('Reason'),
                            cell: (event) => event.reason ?? '—',
                        },
                        {
                            label: t('Requested by'),
                            cell: (event) => event.requested_by ?? '—',
                        },
                        {
                            label: t('Approved by'),
                            cell: (event) =>
                                event.approved_by ?? t('Within limit'),
                        },
                        {
                            label: t('Amount'),
                            numeric: true,
                            sort: (event) => Number(event.amount),
                            cell: (event) => money(event.amount),
                        },
                    ]}
                />
            </Panel>
        </>
    );
}
