import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { DataTable, Pills, StatusBadge } from '@/components/erp';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';

type Offer = {
    offer_id: string; application_id: string; reference_no: string; applicant: string; position_title: string | null;
    department_name: string | null; salary_amount: number | string; start_date: string; created_at: string;
    status: string; prepared_by: string | null; created_by: string; can_review: boolean;
};
type Filter = { value: string; label: string };
type Props = { offers: Offer[]; status: string; filters: Filter[]; myUserId: string };

const base = '/hr1/applicants/offers';
const date = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium' });
const money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });

function dateLabel(value: string) {
    if (!value || value.startsWith('0000')) return '—';
    return date.format(new Date(value.slice(0, 10) + 'T00:00:00+08:00'));
}

export default function Offers(props: Props) {
    return <>
        <Head title={translate("Job offers")} />
        <div className="space-y-4">
            <header><PageTitle title={translate("Job offers")} fallback /></header>
            <Card>
                <CardHeader><CardTitle>{translate("Job offers")}</CardTitle><p>{translate("Offers need approval by someone other than the person who prepared them")}</p></CardHeader>
                <CardContent className="space-y-4">
                    <Pills label={translate("Filter offers")} current={props.status} items={props.filters.map((filter) => ({ value: filter.value, label: filter.label, href: filter.value ? `${base}?status=${encodeURIComponent(filter.value)}` : base }))} />
                    <DataTable label={translate("Job offers")} rows={props.offers} rowKey={(offer) => offer.offer_id} empty={translate("No offers.")} columns={[
                        { label: translate("Applicant"), cell: (offer) => <>{offer.applicant}<span className="block text-xs text-muted-foreground">{offer.reference_no}</span></> },
                        { label: translate("Position"), cell: (offer) => <>{offer.position_title ?? '—'}<span className="block text-xs text-muted-foreground">{offer.department_name ?? '—'}</span></> },
                        { label: translate("Salary"), numeric: true, cell: (offer) => money.format(Number(offer.salary_amount)), sort: (offer) => Number(offer.salary_amount) },
                        { label: translate("Start"), cell: (offer) => dateLabel(offer.start_date), sort: (offer) => offer.start_date },
                        { label: translate("Prepared by"), cell: (offer) => <>{offer.prepared_by ?? '—'}<span className="block text-xs text-muted-foreground">{dateLabel(offer.created_at)}</span></> },
                        { label: translate("Status"), cell: (offer) => <StatusBadge status={offer.status} /> },
                        { label: translate("Actions"), cell: (offer) => <Link className="ui-button ui-button-secondary" href={'/hr1/applicants/application?id=' + encodeURIComponent(offer.application_id)}>{offer.can_review && offer.status === 'Pending Approval' ? translate("Review") : translate("Open")}</Link> },
                    ]} />
                </CardContent>
            </Card>
        </div>
    </>;
}

Offers.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
