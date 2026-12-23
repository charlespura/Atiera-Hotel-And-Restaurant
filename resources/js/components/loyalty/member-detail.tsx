import { Link } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    DataTable,
    Details,
    Notice,
    Panel,
    Stat,
    Stats,
    StatusBadge,
} from '@/components/erp';
import { date, dateTime, money, whole } from '@/lib/format';
import { t as translate } from '@/lib/i18n';
import { loyaltyWord } from '@/lib/loyalty';
import { LevelBadge, birthdayText } from './fields';
import {
    BirthdayForm,
    EmailForm,
    PointsForm,
    StatusForm,
} from './member-forms';
import { base } from './types';
import type { Member } from './types';

export function MemberDetail({
    member,
    canEnroll,
    canManage,
}: {
    member: Member;
    canEnroll: boolean;
    canManage: boolean;
}) {
    const [open, setOpen] = useState<
        'points' | 'email' | 'birthday' | 'status' | null
    >(null);
    const close = () => setOpen(null);
    const paused = member.status === 'Paused';
    const button = (key: NonNullable<typeof open>, label: string) => (
        <button
            type="button"
            className="ui-button ui-button-secondary"
            onClick={() => setOpen(key)}
        >
            {label}
        </button>
    );
    const rows: [ReactNode, ReactNode][] = [
        [translate('Member number'), member.member_no],
        [translate('Email'), member.email],
        [translate('Phone'), member.phone || '—'],
        [
            translate('Birthday'),
            birthdayText(member.birth_month, member.birth_day),
        ],
        [
            translate('Joined'),
            `${date(member.joined_at)} · ${loyaltyWord(member.join_source)}`,
        ],
        [
            translate('Last earned or used points'),
            date(member.last_activity_at),
        ],
        [
            translate('Points good until'),
            member.use_by ? date(member.use_by) : '—',
        ],
    ];
    return (
        <>
            <p>
                <Link className="hr-link" href={base}>
                    {translate('← Members')}
                </Link>
            </p>
            <Stats>
                <Stat
                    label={translate('Points')}
                    value={whole(member.balance)}
                    detail={translate('Worth :amount off a bill', {
                        amount: money(member.worth),
                    })}
                />
                <Stat
                    label={translate('Level')}
                    value={loyaltyWord(member.level)}
                    detail={
                        member.next_level
                            ? translate(':amount more to reach :level', {
                                  amount: money(member.next_level.pesos),
                                  level: loyaltyWord(member.next_level.level),
                              })
                            : translate('The highest level')
                    }
                />
                <Stat
                    label={translate('Spent in the last 12 months')}
                    value={money(member.spent)}
                />
            </Stats>
            {paused && (
                <Notice tone="warning">
                    {translate('This membership is paused: :reason', {
                        reason: member.status_note ?? '—',
                    })}
                </Notice>
            )}
            <Panel
                title={
                    <span className="flex flex-wrap items-center gap-2">
                        {member.guest_name} <LevelBadge level={member.level} />{' '}
                        <StatusBadge status={member.status} />
                    </span>
                }
                actions={
                    <>
                        {button('points', translate('Change points'))}
                        {button('email', translate('Change email'))}
                        {canEnroll && button('birthday', translate('Birthday'))}
                        {canManage &&
                            button(
                                'status',
                                paused
                                    ? translate('Make active')
                                    : translate('Pause'),
                            )}
                    </>
                }
            >
                <Details items={rows} />
            </Panel>
            <Panel title={translate('Points history')}>
                <DataTable
                    label={translate('Points history')}
                    rows={member.history}
                    rowKey={(entry) => String(entry.entry_id)}
                    empty={translate(
                        'No points yet. The first ones come with the next stay or restaurant bill.',
                    )}
                    columns={[
                        {
                            label: translate('Date'),
                            cell: (entry) => dateTime(entry.created_at),
                            sort: (entry) => entry.entry_id,
                        },
                        {
                            label: translate('What'),
                            cell: (entry) => (
                                <>
                                    <strong>{loyaltyWord(entry.kind)}</strong>
                                    <div className="hr-muted">
                                        {entry.description}
                                    </div>
                                </>
                            ),
                        },
                        {
                            label: translate('Amount'),
                            numeric: true,
                            cell: (entry) =>
                                Number(entry.amount) > 0
                                    ? money(entry.amount)
                                    : '',
                            sort: (entry) => Number(entry.amount),
                        },
                        {
                            label: translate('Points'),
                            numeric: true,
                            cell: (entry) => (
                                <strong>
                                    {entry.points > 0 ? '+' : ''}
                                    {whole(entry.points)}
                                </strong>
                            ),
                            sort: (entry) => entry.points,
                        },
                        {
                            label: translate('By'),
                            cell: (entry) =>
                                entry.approved_by
                                    ? translate(
                                          ':requester, approved by :approver',
                                          {
                                              requester:
                                                  entry.requested_by ?? '—',
                                              approver: entry.approved_by,
                                          },
                                      )
                                    : (entry.requested_by ?? ''),
                        },
                    ]}
                />
            </Panel>
            {open === 'points' && (
                <PointsForm member={member} onClose={close} />
            )}
            {open === 'email' && <EmailForm member={member} onClose={close} />}
            {open === 'birthday' && (
                <BirthdayForm member={member} onClose={close} />
            )}
            {open === 'status' && (
                <StatusForm member={member} onClose={close} />
            )}
        </>
    );
}
