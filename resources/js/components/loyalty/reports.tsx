import { Link, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { DataTable, Field, Panel, Stat, Stats } from '@/components/erp';
import { Input } from '@/components/ui/input';
import { date, dateTime, money, whole } from '@/lib/format';
import { formText } from '@/lib/form-post';
import { t as translate } from '@/lib/i18n';
import { base, memberUrl } from './types';
import type { ChangeRow, MonthRow, ReportData, StaffRow } from './types';

export function Reports({ data }: { data: ReportData }) {
    const { totals } = data;
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        router.get(base, {
            tab: 'reports',
            from: formText(form, 'from'),
            to: formText(form, 'to'),
        });
    };
    const member = (row: {
        member_id: string;
        guest_name: string;
        member_no: string;
    }) => (
        <>
            <Link className="hr-link" href={memberUrl(row.member_id)}>
                {row.guest_name}
            </Link>
            <div className="hr-muted">{row.member_no}</div>
        </>
    );
    return (
        <>
            <form
                onSubmit={submit}
                className="flex flex-wrap items-end gap-3"
                key={`${data.from}-${data.to}`}
            >
                <Field label={translate('From')}>
                    <Input type="date" name="from" defaultValue={data.from} />
                </Field>
                <Field label={translate('To')}>
                    <Input type="date" name="to" defaultValue={data.to} />
                </Field>
                <button type="submit" className="ui-button ui-button-secondary">
                    {translate('Show')}
                </button>
            </form>
            <Stats>
                <Stat
                    label={translate('Points given')}
                    value={whole(totals.given)}
                    detail={translate(':count new members', {
                        count: whole(totals.joined),
                    })}
                />
                <Stat
                    label={translate('Points used')}
                    value={whole(totals.used)}
                    detail={translate(':amount taken off bills', {
                        amount: money(totals.pesos),
                    })}
                />
                <Stat
                    label={translate('Points expired')}
                    value={whole(totals.expired)}
                />
                <Stat
                    label={translate('Points guests still have today')}
                    value={whole(totals.owed)}
                    detail={translate('Worth :amount off a bill', {
                        amount: money(totals.owed_worth),
                    })}
                />
            </Stats>
            <Panel title={translate('Points per month')}>
                <DataTable<MonthRow>
                    label={translate('Points per month')}
                    rows={data.months}
                    rowKey={(row) => row.month}
                    empty={translate('No points in this period.')}
                    columns={[
                        {
                            label: translate('Month'),
                            cell: (row) => {
                                const [month, , year] = date(row.month).split(
                                    ' ',
                                );
                                return `${month} ${year}`;
                            },
                            sort: (row) => row.month,
                        },
                        {
                            label: translate('Given'),
                            numeric: true,
                            cell: (row) => whole(row.given),
                            sort: (row) => row.given,
                        },
                        {
                            label: translate('Used'),
                            numeric: true,
                            cell: (row) => whole(row.used),
                            sort: (row) => row.used,
                        },
                        {
                            label: translate('Taken off bills'),
                            numeric: true,
                            cell: (row) => money(row.pesos),
                            sort: (row) => row.pesos,
                        },
                        {
                            label: translate('Removed by a manager'),
                            numeric: true,
                            cell: (row) => whole(row.removed),
                            sort: (row) => row.removed,
                        },
                        {
                            label: translate('Expired'),
                            numeric: true,
                            cell: (row) => whole(row.expired),
                            sort: (row) => row.expired,
                        },
                        {
                            label: translate('Still owed at month end'),
                            numeric: true,
                            cell: (row) => whole(row.owed),
                            sort: (row) => row.owed,
                        },
                    ]}
                />
            </Panel>
            <Panel title={translate('Members added to restaurant bills')}>
                <p className="hr-muted">
                    {translate(
                        'The same staff member adding the same member very often can mean points are collected on other guests’ bills. Check those bills.',
                    )}
                </p>
                <DataTable<StaffRow>
                    label={translate('Members added to restaurant bills')}
                    rows={data.staff}
                    rowKey={(row) => `${row.member_added_by}-${row.member_id}`}
                    empty={translate(
                        'No restaurant bills with a member in this period.',
                    )}
                    columns={[
                        {
                            label: translate('Added by'),
                            cell: (row) => row.staff_name,
                            sort: (row) => row.staff_name,
                        },
                        { label: translate('Member'), cell: member },
                        {
                            label: translate('Bills'),
                            numeric: true,
                            cell: (row) => whole(row.bills),
                            sort: (row) => Number(row.bills),
                        },
                        {
                            label: translate('Total'),
                            numeric: true,
                            cell: (row) => money(row.total),
                            sort: (row) => Number(row.total),
                        },
                        {
                            label: translate('Points used'),
                            numeric: true,
                            cell: (row) => whole(row.points_used),
                            sort: (row) => Number(row.points_used),
                        },
                    ]}
                />
            </Panel>
            <Panel title={translate('Points changed by hand')}>
                <DataTable<ChangeRow>
                    label={translate('Points changed by hand')}
                    rows={data.changes}
                    rowKey={(row) => String(row.entry_id)}
                    empty={translate(
                        'Nobody changed points by hand in this period.',
                    )}
                    columns={[
                        {
                            label: translate('Date'),
                            cell: (row) => dateTime(row.created_at),
                            sort: (row) => row.created_at,
                        },
                        { label: translate('Member'), cell: member },
                        {
                            label: translate('Points'),
                            numeric: true,
                            cell: (row) =>
                                (row.points > 0 ? '+' : '') + whole(row.points),
                            sort: (row) => Number(row.points),
                        },
                        {
                            label: translate('Reason'),
                            cell: (row) => row.description,
                        },
                        {
                            label: translate('Asked by'),
                            cell: (row) => row.requested_by ?? '—',
                        },
                        {
                            label: translate('Approved by'),
                            cell: (row) => row.approved_by ?? '—',
                        },
                    ]}
                />
            </Panel>
        </>
    );
}
