import { router } from '@inertiajs/react';
import { DataTable, Panel } from '@/components/erp';
import { date, money } from '@/lib/format';
import { t } from '@/lib/i18n';
import { PrintSlip } from './print-bill';
import { base } from './types';
import type { FolioItem, StayView } from './types';

/** An extra charge (laundry, airport ride) only the senior or PWD used gets their discount; a tick says so. */
function OwnUse({ view, item }: { view: StayView; item: FolioItem }) {
    const stay = view.reservation;
    if (
        view.people.length === 0 ||
        stay.status !== 'Checked in' ||
        Number(item.amount) <= 0 ||
        item.source === 'rest_orders' ||
        !view.chargeKinds.includes(item.kind)
    ) {
        return null;
    }
    return (
        <label className="hr-check">
            <input
                type="checkbox"
                checked={Boolean(Number(item.own_use))}
                onChange={(event) =>
                    router.post(
                        `${base}/${stay.reservation_id}/items/${item.item_id}/own-use`,
                        { own_use: event.target.checked },
                        { preserveScroll: true },
                    )
                }
            />
            {t('Only the senior/PWD used it')}
        </label>
    );
}

/** Who asked for a discount or refund and who approved it. */
const askedBy = (item: FolioItem) =>
    item.requested_by
        ? [
              t('requested by :name', { name: item.requester_name ?? '—' }),
              item.approved_by
                  ? t('approved by :name', { name: item.approver_name ?? '—' })
                  : t('within limit'),
          ]
        : [];

export function Folio({ view }: { view: StayView }) {
    return (
        <Panel title={t('Bill')}>
            <DataTable
                label={t('Bill')}
                rows={view.items}
                rowKey={(item) => item.item_id}
                empty={t(
                    'No charges yet. Room nights are posted by the night audit and at check-out.',
                )}
                columns={[
                    {
                        label: t('Date'),
                        sort: (item) => item.posted_date,
                        cell: (item) => date(item.posted_date),
                    },
                    {
                        label: t('Item'),
                        cell: (item) => (
                            <>
                                <div>{item.description}</div>
                                <div className="hr-muted">
                                    {[
                                        t(item.kind, undefined, 'status'),
                                        ...askedBy(item),
                                    ].join(' · ')}
                                </div>
                                <OwnUse view={view} item={item} />
                                <PrintSlip item={item} />
                            </>
                        ),
                    },
                    {
                        label: t('Method'),
                        cell: (item) =>
                            [
                                item.method &&
                                    t(item.method, undefined, 'status'),
                                item.reference_no,
                            ]
                                .filter(Boolean)
                                .join(' '),
                    },
                    {
                        label: t('Charges'),
                        numeric: true,
                        sort: (item) => Number(item.amount),
                        cell: (item) =>
                            Number(item.amount) > 0 ? money(item.amount) : '',
                    },
                    {
                        label: t('Payments'),
                        numeric: true,
                        sort: (item) => -Number(item.amount),
                        cell: (item) =>
                            Number(item.amount) < 0
                                ? money(-Number(item.amount))
                                : '',
                    },
                ]}
                footer={
                    <tr>
                        <td colSpan={3}>{t('Balance (VAT included)')}</td>
                        <td colSpan={2} className="text-right tabular-nums">
                            {money(view.balance)}
                        </td>
                    </tr>
                }
            />
        </Panel>
    );
}
