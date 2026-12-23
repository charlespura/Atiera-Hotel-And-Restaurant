import { Link, router } from '@inertiajs/react';
import { DataTable, Panel, linkClass, query } from '@/components/erp';
import { Input } from '@/components/ui/input';
import { dateTime, money } from '@/lib/format';
import { t } from '@/lib/i18n';
import { base } from './types';
import type { SalesData } from './types';

/** A day's closed bills, and the voids and discounts on them. */
export function Sales({
    data,
    outletId,
}: {
    data: SalesData;
    outletId: string;
}) {
    return (
        <>
            <Panel
                title={t('Closed bills')}
                actions={
                    <Input
                        type="date"
                        aria-label={t('Day')}
                        className="w-auto"
                        value={data.day}
                        onChange={(event) =>
                            router.get(base, {
                                outlet: outletId,
                                tab: 'sales',
                                day: event.target.value,
                            })
                        }
                    />
                }
            >
                <DataTable
                    label={t('Closed bills')}
                    rows={data.sales}
                    rowKey={(sale) => sale.order_id}
                    empty={t('No closed sales on this day.')}
                    columns={[
                        {
                            label: t('Order'),
                            cell: (sale) => (
                                <Link
                                    className={linkClass}
                                    href={`${base}${query({ outlet: outletId, order: sale.order_id })}`}
                                >
                                    {sale.order_no}
                                </Link>
                            ),
                        },
                        {
                            label: t('Type'),
                            cell: (sale) =>
                                t(sale.order_type, undefined, 'status'),
                        },
                        {
                            label: t('Guest'),
                            cell: (sale) => sale.guest_name ?? '—',
                        },
                        {
                            label: t('Payment'),
                            cell: (sale) =>
                                t(
                                    sale.payment_method ?? sale.status,
                                    undefined,
                                    'status',
                                ),
                        },
                        {
                            label: t('Total'),
                            numeric: true,
                            sort: (sale) => Number(sale.total),
                            cell: (sale) => money(sale.total),
                        },
                    ]}
                />
            </Panel>
            <Panel title={t('Voids and discounts')}>
                <DataTable
                    label={t('Voids and discounts')}
                    rows={data.actions}
                    rowKey={(action) => JSON.stringify(action)}
                    empty={t('No voids or discounts on this day.')}
                    columns={[
                        {
                            label: t('Item'),
                            cell: (action) => action.item,
                        },
                        { label: t('Action'), cell: (action) => action.action },
                        {
                            label: t('Order'),
                            cell: (action) => action.reference,
                        },
                        {
                            label: t('Time'),
                            sort: (action) => action.event_at,
                            cell: (action) => dateTime(action.event_at),
                        },
                        {
                            label: t('Reason'),
                            cell: (action) => action.reason ?? '—',
                        },
                        {
                            label: t('Approved by'),
                            cell: (action) =>
                                action.approved_by ?? t('Within limit'),
                        },
                        {
                            label: t('Amount'),
                            numeric: true,
                            sort: (action) => Number(action.amount),
                            cell: (action) => money(action.amount),
                        },
                    ]}
                />
            </Panel>
        </>
    );
}
