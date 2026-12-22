import { Head, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { DataTable, FormErrors, Notice, Page, Panel } from '@/components/erp';
import {
    FaceNotice,
    HrDataNotice,
    PolicyLink,
} from '@/components/privacy/notice-text';
import AppLayout from '@/layouts/app-layout';
import { dateTime } from '@/lib/format';
import { t, tk } from '@/lib/i18n';

type Decision = 'acknowledged' | 'given' | 'declined' | 'withdrawn';
type Answer = { decision: Decision; decided_at: string } | null;
type HistoryRow = {
    consent_id: number;
    notice: 'hr_data' | 'face';
    version: string;
    decision: Decision;
    decided_at: string;
};
type Props = {
    ready: boolean;
    notice: Answer;
    face: Answer;
    history: HistoryRow[];
};

const DECISIONS: Record<Decision, [string, string]> = {
    acknowledged: [tk('Read'), 'success'],
    given: [tk('Agreed'), 'success'],
    declined: [tk('Did not agree'), 'neutral'],
    withdrawn: [tk('Consent withdrawn'), 'warning'],
};
const NOTICES: Record<HistoryRow['notice'], string> = {
    hr_data: tk('Your employee records'),
    face: tk('Face recognition at the time clock'),
};

function DecisionBadge({ answer }: { answer: Decision | undefined }) {
    const [label, tone] = answer
        ? DECISIONS[answer]
        : [tk('Not answered yet'), 'warning'];

    return <span className={`hr-badge hr-badge-${tone}`}>{t(label)}</span>;
}

function FaceChoice({ agreed }: { agreed: boolean }) {
    const form = useForm({ face: agreed ? 'no' : 'yes' });
    form.transform(() => ({ face: agreed ? 'no' : 'yes' }));

    function submit(event: FormEvent) {
        event.preventDefault();
        if (
            agreed &&
            !confirm(
                t(
                    'Withdraw your consent? Your reference photo is deleted and the time clock will no longer recognize you.',
                ),
            )
        ) {
            return;
        }
        form.post('/shared/user/privacy', { preserveScroll: true });
    }

    return (
        <form onSubmit={submit}>
            <FormErrors errors={form.errors} />
            <button
                type="submit"
                className={`ui-button ${agreed ? 'ui-button-secondary' : 'ui-button-primary'}`}
                disabled={form.processing}
            >
                {agreed
                    ? t('Withdraw consent')
                    : t('Agree to face recognition')}
            </button>
        </form>
    );
}

/** Data privacy: what ATIERA keeps about the person, their face recognition choice, and every answer they gave. */
export default function Privacy({ ready, notice, face, history }: Props) {
    return (
        <Page title={t('Data privacy')}>
            <Head title={t('Data privacy')} />
            {!ready && (
                <Notice>
                    {t(
                        'Privacy choices are not set up yet. Ask an administrator to apply the latest database update.',
                    )}
                </Notice>
            )}
            <Panel
                title={t('Your employee records')}
                actions={<DecisionBadge answer={notice?.decision} />}
            >
                <HrDataNotice />
                <p className="text-sm">
                    <PolicyLink />
                </p>
            </Panel>
            <Panel
                title={t('Face recognition at the time clock')}
                actions={<DecisionBadge answer={face?.decision} />}
            >
                <FaceNotice />
                {ready && <FaceChoice agreed={face?.decision === 'given'} />}
            </Panel>
            <Panel title={t('Your answers')}>
                <DataTable
                    label={t('Your answers')}
                    rows={history}
                    rowKey={(row) => String(row.consent_id)}
                    empty={t('You have not answered a privacy notice yet.')}
                    columns={[
                        {
                            label: t('Date'),
                            sort: (row) => row.decided_at,
                            cell: (row) => dateTime(row.decided_at),
                        },
                        {
                            label: t('Notice'),
                            cell: (row) => t(NOTICES[row.notice]),
                        },
                        { label: t('Version'), cell: (row) => row.version },
                        {
                            label: t('Answer'),
                            cell: (row) => (
                                <DecisionBadge answer={row.decision} />
                            ),
                        },
                    ]}
                />
            </Panel>
        </Page>
    );
}

Privacy.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
