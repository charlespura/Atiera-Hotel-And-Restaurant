import { Link } from '@inertiajs/react';
import { DataTable, Panel, Stat, Stats, StatusBadge } from '@/components/erp';
import { date, money, whole } from '@/lib/format';
import { t as translate } from '@/lib/i18n';
import { nothing, paging } from '@/lib/paged';
import { LevelBadge } from './fields';
import { base, memberUrl } from './types';
import type { MembersData } from './types';

export function MemberList({
    data,
    canEnroll,
}: {
    data: MembersData;
    canEnroll: boolean;
}) {
    return (
        <>
            <Stats>
                <Stat
                    label={translate('Members')}
                    value={whole(data.counts.members)}
                    detail={translate(':count active', {
                        count: whole(data.counts.active),
                    })}
                />
                <Stat
                    label={translate('Points guests still have')}
                    value={whole(data.counts.owed)}
                    detail={translate('Worth :amount off a bill', {
                        amount: money(data.counts.owed * data.pointValue),
                    })}
                />
            </Stats>
            <Panel
                title={translate('Members')}
                actions={
                    canEnroll && (
                        <Link
                            href={`${base}?tab=enroll`}
                            className="ui-button ui-button-primary"
                        >
                            {translate('Enroll a guest')}
                        </Link>
                    )
                }
            >
                <DataTable
                    label={translate('Loyalty members')}
                    rows={data.members.rows}
                    rowKey={(row) => row.member_id}
                    empty={nothing(
                        data.members.q,
                        translate('No members yet. Enroll a guest to start.'),
                    )}
                    server={paging(
                        base,
                        data.members,
                        { tab: 'members' },
                        translate('Name, member number, email or phone'),
                        ['data'],
                    )}
                    columns={[
                        {
                            label: translate('Member'),
                            cell: (row) => (
                                <>
                                    <Link
                                        className="hr-link"
                                        href={memberUrl(row.member_id)}
                                    >
                                        {row.guest_name}
                                    </Link>
                                    <div className="hr-muted">
                                        {row.member_no}
                                    </div>
                                </>
                            ),
                        },
                        {
                            label: translate('Contact'),
                            cell: (row) => (
                                <>
                                    {row.email}
                                    <div className="hr-muted">{row.phone}</div>
                                </>
                            ),
                        },
                        {
                            label: translate('Level'),
                            cell: (row) => <LevelBadge level={row.level} />,
                        },
                        {
                            label: translate('Points'),
                            numeric: true,
                            cell: (row) => whole(row.balance),
                            sort: (row) => row.balance,
                        },
                        {
                            label: translate('Last activity'),
                            cell: (row) => date(row.last_activity_at),
                            sort: (row) => row.last_activity_at,
                        },
                        {
                            label: translate('Status'),
                            cell: (row) => <StatusBadge status={row.status} />,
                        },
                    ]}
                />
            </Panel>
        </>
    );
}
