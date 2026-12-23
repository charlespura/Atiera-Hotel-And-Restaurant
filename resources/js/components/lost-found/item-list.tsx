import { Link } from '@inertiajs/react';
import { useState } from 'react';
import {
    DataTable,
    FilterPills,
    Panel,
    StatusBadge,
    linkClass,
} from '@/components/erp';
import { date, dateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import { InquiryTable } from './inquiries';
import { itemUrl } from './types';
import type { ItemsData, LostItem } from './types';

const place = (item: LostItem) =>
    item.room_no
        ? t('Room :value1', { value1: item.room_no })
        : item.outlet_name || item.found_place || item.found_area;

/** The list on the Found items, Disposals, History and My reports tabs. */
export function ItemList({ title, data }: { title: string; data: ItemsData }) {
    const [status, setStatus] = useState('all');
    const statuses = [...new Set(data.rows.map((item) => item.status))];
    const rows = data.rows.filter(
        (item) => status === 'all' || item.status === status,
    );
    return (
        <>
            <Panel title={title}>
                {statuses.length > 1 && (
                    <FilterPills
                        label={t('Show items by status')}
                        active={status}
                        onChange={setStatus}
                        items={[
                            {
                                key: 'all',
                                label: t('All'),
                                count: data.rows.length,
                            },
                            ...statuses.map((key) => ({
                                key,
                                label: t(key, undefined, 'status'),
                                count: data.rows.filter(
                                    (item) => item.status === key,
                                ).length,
                            })),
                        ]}
                    />
                )}
                <DataTable
                    key={status}
                    label={title}
                    rows={rows}
                    rowKey={(item) => item.item_id}
                    empty={t('No items here.')}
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
            {data.closedInquiries && data.closedInquiries.length > 0 && (
                <Panel title={t('Inquiries closed as not found')}>
                    <InquiryTable
                        label={t('Inquiries closed as not found')}
                        rows={data.closedInquiries}
                    />
                </Panel>
            )}
        </>
    );
}
