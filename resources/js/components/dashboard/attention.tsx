import { router } from '@inertiajs/react';
import {
    BellRing,
    ChevronRight,
    ChevronsDown,
    CircleCheckBig,
    Inbox,
    RefreshCw,
} from 'lucide-react';
import { useState } from 'react';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { TabIcon } from '@/components/shell/tab-icon';
import { Section } from './parts';
import type { DashboardProps, Todo } from './types';

/** Lines shown before "Show more": the most urgent ones, so the page starts short. */
const FIRST = 6;

function TodoLine({ todo }: { todo: Todo }) {
    return (
        <a
            href={todo.href}
            className={cn('dash-todo', todo.overdue && 'is-overdue')}
        >
            <span className={`dash-icon tone-${todo.tone}`} aria-hidden="true">
                <TabIcon name={todo.icon} />
            </span>
            <span className="dash-todo-text">
                <span className="dash-todo-label">
                    <span>{todo.label}</span>
                    <span className="dash-tag">
                        {todo.dept === 'ME' ? t('You') : todo.dept}
                    </span>
                </span>
                <span className="dash-todo-note">
                    {todo.overdue && (
                        <>
                            <span className="is-late">{t('Overdue')}</span>
                            {' · '}
                        </>
                    )}
                    {todo.note}
                </span>
            </span>
            <span className="dash-todo-count">{todo.count}</span>
            <ChevronRight aria-hidden="true" />
        </a>
    );
}

/** "Needs your attention": what waits for this person, most urgent first. */
export function Attention({ props }: { props: DashboardProps }) {
    const [all, setAll] = useState(false);
    const { todos, links } = props;
    const shown = all ? todos : todos.slice(0, FIRST);
    return (
        <Section
            id="dash-todo-title"
            icon={BellRing}
            title={
                <>
                    {t('Needs your attention')}
                    {todos.length > 0 && (
                        <span className="dash-count-pill">
                            {todos.reduce((n, todo) => n + todo.count, 0)}
                        </span>
                    )}
                </>
            }
            note={
                props.covering.length
                    ? t(
                          'Includes requests you cover for :value1 while they are away.',
                          { value1: props.covering.join(', ') },
                      )
                    : t(
                          'Overdue and decisions first. Approvals turn red after :value1 days.',
                          { value1: props.escalationDays },
                      )
            }
            actions={
                <div className="dash-meta">
                    <span>
                        {t('As of')} {props.asOf}
                    </span>
                    <button
                        type="button"
                        className="hr-link"
                        onClick={() => router.reload()}
                    >
                        <RefreshCw aria-hidden="true" />
                        {t('Refresh')}
                    </button>
                    {links.inbox && props.approvals > 0 && (
                        <a className="hr-link" href={links.inbox}>
                            <Inbox aria-hidden="true" />
                            {t('My approvals')}
                        </a>
                    )}
                </div>
            }
        >
            {todos.length === 0 ? (
                <div className="dash-clear">
                    <CircleCheckBig aria-hidden="true" />
                    <div>
                        <strong>{t('You are all caught up')}</strong>
                        {t('Nothing is waiting for you right now.')}
                    </div>
                </div>
            ) : (
                <>
                    <div className="dash-todos" id="dash-todos">
                        {shown.map((todo) => (
                            <TodoLine
                                key={todo.dept + todo.label}
                                todo={todo}
                            />
                        ))}
                    </div>
                    {todos.length > FIRST && (
                        <div className="dash-more">
                            <button
                                type="button"
                                aria-controls="dash-todos"
                                aria-expanded={all}
                                onClick={() => setAll(!all)}
                                className="ui-button ui-button-secondary"
                            >
                                <ChevronsDown aria-hidden="true" />
                                {all
                                    ? t('Show fewer')
                                    : t('Show :count more', {
                                          count: todos.length - FIRST,
                                      })}
                            </button>
                        </div>
                    )}
                </>
            )}
        </Section>
    );
}
