import { Link, useForm } from '@inertiajs/react';
import { DataTable, List, ListRow, Panel, linkClass } from '@/components/erp';
import { Input } from '@/components/ui/input';
import { date, money } from '@/lib/format';
import { t } from '@/lib/i18n';
import { base, stayUrl } from './types';
import type { AuditData } from './types';

/** Once a night: one room charge for each guest in house, and the next day's cleaning plan. */
export function NightAudit({
    data,
    today,
}: {
    data: AuditData;
    today: string;
}) {
    const form = useForm({ date: today });
    const waiting = data.inhouse.filter((stay) => !Number(stay.charged)).length;
    return (
        <>
            <Panel title={t('Night audit')}>
                <p className="hr-muted">
                    {t(
                        "Run the night audit once each night, before midnight or the next morning. It posts one room charge per in-house guest for that night (never twice) and plans the next day's stay-over cleaning.",
                    )}
                </p>
                <form
                    className="hr-actions"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(`${base}/night-audit`);
                    }}
                >
                    <label className="hr-check">
                        {t('Night of')}
                        <Input
                            type="date"
                            className="w-auto"
                            max={today}
                            value={form.data.date}
                            onChange={(event) =>
                                form.setData('date', event.target.value)
                            }
                        />
                    </label>
                    <button
                        type="submit"
                        className="ui-button ui-button-primary"
                        disabled={form.processing}
                    >
                        {t('Run night audit')}
                    </button>
                    <span className="hr-muted">
                        {waiting > 0
                            ? t(':count rooms not charged for tonight yet', {
                                  count: waiting,
                              })
                            : t('Every room is charged for tonight.')}
                    </span>
                </form>
                <DataTable
                    label={t('In house tonight')}
                    rows={data.inhouse}
                    rowKey={(stay) => stay.reservation_id}
                    empty={t('Nobody in house.')}
                    columns={[
                        { label: t('Room'), cell: (stay) => stay.room_no },
                        {
                            label: t('Guest stay'),
                            cell: (stay) => (
                                <>
                                    <Link
                                        className={linkClass}
                                        href={stayUrl(stay.reservation_id)}
                                    >
                                        {stay.res_no}
                                    </Link>{' '}
                                    {t('until :date', {
                                        date: date(stay.departure),
                                    })}
                                </>
                            ),
                        },
                        {
                            label: t('Rate'),
                            numeric: true,
                            sort: (stay) => Number(stay.rate),
                            cell: (stay) => money(stay.rate),
                        },
                        {
                            label: t('Tonight'),
                            cell: (stay) => (
                                <span
                                    className={`hr-badge hr-badge-${Number(stay.charged) ? 'success' : 'warning'}`}
                                >
                                    {Number(stay.charged)
                                        ? t('Posted')
                                        : t('Pending')}
                                </span>
                            ),
                        },
                    ]}
                />
            </Panel>
            {data.noShows.length > 0 && (
                <Panel title={t('Did not arrive')}>
                    <List label={t('Did not arrive')}>
                        {data.noShows.map((one) => (
                            <ListRow
                                key={one.reservation_id}
                                title={one.guest_name}
                                sub={`${one.res_no} · ${t('Expected on :date', { date: date(one.arrival) })}`}
                                end={
                                    <Link
                                        className="ui-button ui-button-secondary"
                                        href={`/core1/hotel/reservations?id=${encodeURIComponent(one.reservation_id)}`}
                                    >
                                        {t('Mark no-show or cancel')}
                                    </Link>
                                }
                            />
                        ))}
                    </List>
                </Panel>
            )}
        </>
    );
}
