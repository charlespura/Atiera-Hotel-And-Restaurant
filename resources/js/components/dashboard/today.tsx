import { CalendarCheck } from 'lucide-react';
import { t } from '@/lib/i18n';
import { TabIcon } from '@/components/shell/tab-icon';
import { Avatar, Badge, Card, CardLink, List, ListRow, Section } from './parts';
import type { TodayList } from './types';

/** "Today": the names behind the work, one card for each list that has something on it. */
export function Today({ lists }: { lists: TodayList[] }) {
    if (lists.length === 0) {
        return null;
    }
    return (
        <Section
            id="dash-today-title"
            icon={CalendarCheck}
            title={t('Today')}
            note={t('The people, guests and items to look after today.')}
        >
            <div className="dash-grid dash-grid-fit">
                {lists.map((list) => (
                    <Card
                        key={list.key}
                        title={
                            <>
                                {list.title}{' '}
                                <span className="dash-count-pill">
                                    {list.count}
                                </span>
                            </>
                        }
                        aside={
                            <CardLink href={list.link}>
                                {list.count > list.rows.length
                                    ? t('See all :count', {
                                          count: list.count,
                                      })
                                    : t('Open')}
                            </CardLink>
                        }
                    >
                        <List label={list.title}>
                            {list.rows.map((row, index) => (
                                <ListRow
                                    key={index}
                                    lead={
                                        <Avatar tone={row.tone}>
                                            <TabIcon name={list.icon} />
                                        </Avatar>
                                    }
                                    title={row.title}
                                    sub={row.sub}
                                    end={
                                        <Badge tone={row.tone}>{row.end}</Badge>
                                    }
                                />
                            ))}
                        </List>
                    </Card>
                ))}
            </div>
        </Section>
    );
}
