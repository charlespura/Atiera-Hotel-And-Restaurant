import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    DataTable,
    FilterPills,
    Panel,
    StatusBadge,
    linkClass,
    query,
} from '@/components/erp';
import { date, dateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import { nothing, paging } from '@/lib/paged';
import { InquiryTable } from './inquiries';
import { base, itemUrl } from './types';
import type { ItemsData, LostItem } from './types';

const place = (item: LostItem) =>
    item.room_no
        ? t('Room :value1', { value1: item.room_no })
        : item.outlet_name || item.found_place || item.found_area;

/** The list on the Found items, Disposals, History and My reports tabs. */
export function ItemList({ title, data }: { title: string; data: ItemsData }) {
    const { history, closedInquiries } = data;
    const [picked, setPicked] = useState('all');
    const status = history ? history.status || 'all' : picked;
    const counts =
        history?.counts ??
        data.rows.reduce<Record<string, number>>(
            (all, item) => ({
                ...all,
                [item.status]: (all[item.status] ?? 0) + 1,
            }),
            {},
        );
    const statuses = Object.keys(counts);
    const rows = history
        ? data.rows
        : data.rows.filter(
              (item) => status === 'all' || item.status === status,
          );
    // The history has its status in the address, because the server picks its rows.
    const pick = (key: string) =>
        history
            ? router.get(
                  base +
                      query({
                          tab: 'history',
                          q: history.q,
                          status: key === 'all' ? '' : key,
                      }),
                  {},
                  { preserveScroll: true },
              )
            : setPicked(key);
    return (
        <>
            <Panel title={title}>
                {statuses.length > 1 && (
                    <FilterPills
                        label={t('Show items by status')}
                        active={status}
                        onChange={pick}
                        items={[
                            {
                                key: 'all',
                                label: t('All'),
                                count: Object.values(counts).reduce(
                                    (sum, count) => sum + count,
                                    0,
                                ),
                            },
                            ...statuses.map((key) => ({
                                key,
                                label: t(key, undefined, 'status'),
                                count: counts[key],
                            })),
                        ]}
                    />
                )}
                <DataTable
                    key={status}
                    label={title}
                    rows={rows}
                    rowKey={(item) => item.item_id}
                    empty={nothing(history?.q ?? '', t('No items here.'))}
                    server={
                        history &&
                        paging(
                            base,
                            history,
                            { tab: 'history', status: history.status },
                            t('Item, tag, place or owner'),
                            ['data'],
                        )
                    }
                    columns={[
                        {
                            label: t('Item'),
                            cell: (item) => (
                                <>
                                    <Link
                                        className={linkClass}
                                        href={itemUrl(item.item_id)}
                                    >
                                        {item.description}
                                    </Link>
                                    <div className="hr-muted">
                                        {item.tag_no} · {item.category}
                                    </div>
                                </>
                            ),
                            sort: (item) =>
                                `${item.description} ${item.tag_no} ${item.category}`,
                        },
                        {
                            label: t('Found'),
                            cell: (item) => (
                                <>
                                    {place(item)}
                                    <div className="hr-muted">
                                        {dateTime(item.found_at)}
                                    </div>
                                </>
                            ),
                            sort: (item) => item.found_at,
                        },
                        {
                            label: t('Storage'),
                            cell: (item) => (
                                <>
                                    {item.storage_location ?? '—'}
                                    {item.hold_until && (
                                        <div className="hr-muted">
                                            {t('Keep until :date', {
                                                date: date(item.hold_until),
                                            })}
                                        </div>
                                    )}
                                </>
                            ),
                            sort: (item) => item.storage_location,
                        },
                        {
                            label: t('Status'),
                            cell: (item) => (
                                <StatusBadge status={item.status} />
                            ),
                        },
                    ]}
                />
            </Panel>
            {closedInquiries && (closedInquiries.total > 0 || closedInquiries.q) && (
                <Panel title={t('Inquiries closed as not found')}>
                    <InquiryTable
                        label={t('Inquiries closed as not found')}
                        rows={closedInquiries.rows}
                        empty={nothing(closedInquiries.q, t('No inquiries here.'))}
                        server={paging(
                            base,
                            closedInquiries,
                            { tab: 'history' },
                            t('Item, reference or guest'),
                            ['data'],
                            'closed_',
                        )}
                    />
                </Panel>
            )}
        </>
    );
}
