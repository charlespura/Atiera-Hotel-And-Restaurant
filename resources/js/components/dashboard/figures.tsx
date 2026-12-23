import { LayoutGrid } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/erp';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { TabIcon } from '@/components/shell/tab-icon';
import { FilterPills, Section } from './parts';
import type { Figure } from './types';

/** "Department snapshot": one figure per line, for each department the person has a permission in. */
export function Figures({
    cards,
    groups,
}: {
    cards: Figure[];
    groups: Record<string, string>;
}) {
    const [group, setGroup] = useState('all');
    if (cards.length === 0) {
        return null;
    }
    const chips = [
        { key: 'all', label: t('All'), count: cards.length },
        ...Object.entries(groups).map(([key, label]) => ({
            key,
            label,
            count: cards.filter((card) => card.group === key).length,
        })),
    ].filter((chip) => chip.count > 0);
    return (
        <Section
            id="dash-snapshot-title"
            title={t('Department snapshot')}
            icon={LayoutGrid}
            note={t(
                'All figures in one compact list. Select a row to open its page.',
            )}
        >
            {chips.length > 2 && (
                <FilterPills
                    label={t('Show departments')}
                    active={group}
                    onChange={setGroup}
                    items={chips}
                />
            )}
            <DataTable
                key={group}
                label={t('Department snapshot')}
                rows={cards.filter(
                    (card) => group === 'all' || card.group === group,
                )}
                rowKey={(card) => card.dept + card.label}
                empty={t('No figures match this search.')}
                columns={[
                    {
                        label: t('Department figure'),
                        cell: (card) => (
                            <a href={card.href} className="dash-figure">
                                <span
                                    className={`dash-icon tone-${card.tone}`}
                                    aria-hidden="true"
                                >
                                    <TabIcon name={card.icon} />
                                </span>
                                <span>
                                    <strong>{card.label}</strong>{' '}
                                    <span className="dash-tag">
                                        {card.dept}
                                    </span>
                                    <span className="hr-muted">
                                        {card.note}
                                    </span>
                                </span>
                            </a>
                        ),
                        sort: (card) =>
                            `${card.label} ${card.dept} ${card.note}`,
                    },
                    {
                        label: t('Current'),
                        numeric: true,
                        cell: (card) => (
                            <strong
                                className={cn(
                                    'dash-figure-value',
                                    card.alert && 'is-alert',
                                )}
                            >
                                {card.value}
                            </strong>
                        ),
                    },
                ]}
            />
        </Section>
    );
}
