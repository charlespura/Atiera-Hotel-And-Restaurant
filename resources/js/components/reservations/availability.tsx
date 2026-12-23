import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { EmptyState, Panel, query } from '@/components/erp';
import { Input } from '@/components/ui/input';
import { date } from '@/lib/format';
import { t } from '@/lib/i18n';
import { addDays, base } from './types';
import type { AvailabilityData } from './types';

/** Free rooms for two weeks. A number is a link: it starts a booking of that room type on that day. */
export function Availability({
    data,
    today,
}: {
    data: AvailabilityData;
    today: string;
}) {
    const { dates, rows } = data.matrix;
    const go = (from: string) =>
        router.get(base, { tab: 'availability', from });
    return (
        <Panel
            title={t('Availability')}
            actions={
                <div className="flex items-center gap-1">
                    <button
                        type="button"
                        className="ui-icon-button"
                        aria-label={t('Two weeks earlier')}
                        onClick={() => go(addDays(data.from, -14))}
                    >
                        <ChevronLeft aria-hidden="true" />
                    </button>
                    <Input
                        type="date"
                        className="w-auto"
                        aria-label={t('From')}
                        value={data.from}
                        onChange={(event) => go(event.target.value)}
                    />
                    <button
                        type="button"
                        className="ui-icon-button"
                        aria-label={t('Two weeks later')}
                        onClick={() => go(addDays(data.from, 14))}
                    >
                        <ChevronRight aria-hidden="true" />
                    </button>
                </div>
            }
        >
            {rows.length === 0 ? (
                <EmptyState>{t('No room types yet.')}</EmptyState>
            ) : (
                <div
                    className="hr-rooms-free"
                    tabIndex={0}
                    role="region"
                    aria-label={t('Availability')}
                >
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">{t('Room type')}</th>
                                {dates.map((day) => (
                                    <th key={day} scope="col">
                                        {date(day).split(',')[0]}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row) => (
                                <tr key={row.type_id}>
                                    <th scope="row">{row.name}</th>
                                    {row.free.map((free, index) => {
                                        const day = dates[index];
                                        return (
                                            <td key={day}>
                                                {free > 0 && day >= today ? (
                                                    <Link
                                                        href={`${base}${query({ tab: 'new', arrival: day, type: row.type_id })}`}
                                                        title={t(
                                                            'Book :type from :day',
                                                            {
                                                                type: row.name,
                                                                day: date(day),
                                                            },
                                                        )}
                                                    >
                                                        {free}
                                                    </Link>
                                                ) : (
                                                    <span
                                                        className={
                                                            free > 0
                                                                ? undefined
                                                                : 'is-full'
                                                        }
                                                    >
                                                        {free}
                                                    </span>
                                                )}
                                            </td>
                                        );
                                    })}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <p className="hr-muted">
                {t(
                    'Rooms still free each night. Tap a number to book that room type from that day.',
                )}
            </p>
        </Panel>
    );
}
