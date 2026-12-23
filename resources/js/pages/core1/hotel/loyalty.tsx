import { Head } from '@inertiajs/react';
import { Notice, Page } from '@/components/erp';
import { Enroll } from '@/components/loyalty/enroll';
import { MemberDetail } from '@/components/loyalty/member-detail';
import { MemberList } from '@/components/loyalty/member-list';
import { Reports } from '@/components/loyalty/reports';
import { Rules } from '@/components/loyalty/rules';
import { base } from '@/components/loyalty/types';
import type {
    EnrollData,
    Member,
    MembersData,
    ReportData,
    RulesData,
} from '@/components/loyalty/types';
import AppLayout from '@/layouts/app-layout';
import { t as translate } from '@/lib/i18n';

type Props = {
    tab: 'members' | 'enroll' | 'reports' | 'rules';
    enabled: boolean;
    canEnroll: boolean;
    canManage: boolean;
    member: Member | null;
    data: MembersData | EnrollData | ReportData | RulesData;
};

export default function Loyalty({
    tab,
    enabled,
    canEnroll,
    canManage,
    member,
    data,
}: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: translate('Loyalty'), href: base }]}>
            <Head
                title={
                    member
                        ? `${member.guest_name} | ${translate('Loyalty')}`
                        : translate('Loyalty')
                }
            />
            <Page title={translate('Loyalty')}>
                {!enabled && (
                    <Notice tone="warning">
                        {translate(
                            'The loyalty program is paused. Members keep their points, but nobody can earn or use them.',
                        )}
                    </Notice>
                )}
                {member ? (
                    <MemberDetail
                        key={member.member_id}
                        member={member}
                        canEnroll={canEnroll}
                        canManage={canManage}
                    />
                ) : tab === 'enroll' ? (
                    <Enroll data={data as EnrollData} />
                ) : tab === 'reports' ? (
                    <Reports data={data as ReportData} />
                ) : tab === 'rules' ? (
                    <Rules data={data as RulesData} />
                ) : (
                    <MemberList
                        data={data as MembersData}
                        canEnroll={canEnroll}
                    />
                )}
            </Page>
        </AppLayout>
    );
}
