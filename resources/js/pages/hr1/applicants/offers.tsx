import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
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
        <Head title="Job offers" />
        <div className="space-y-4">
            <header><p className="text-sm text-muted-foreground">HR1 · Applicants</p><PageTitle title="Job offers" fallback /><p className="mt-1 text-sm text-muted-foreground">Offers need approval by someone other than the person who prepared them.</p></header>
            <Card>
                <CardHeader><CardTitle>Offers</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <nav className="flex flex-wrap gap-2" aria-label="Filter offers">
                        {props.filters.map((filter) => <Link key={filter.value || 'all'} className={'rounded-full border px-3 py-1.5 text-sm ' + (props.status === filter.value ? 'bg-primary text-primary-foreground' : 'hover:bg-muted')} href={filter.value ? `${base}?status=${encodeURIComponent(filter.value)}` : base}>{filter.label}</Link>)}
                    </nav>
                    {props.offers.length === 0 ? <p className="py-5 text-sm text-muted-foreground">No offers.</p> : <div className="ui-table-scroll overflow-x-auto"><table className="ui-table w-full min-w-[850px] text-left text-sm">
                        <thead><tr className="border-b text-muted-foreground"><th className="p-2 font-medium">Applicant</th><th className="p-2 font-medium">Position</th><th className="p-2 font-medium">Salary</th><th className="p-2 font-medium">Start</th><th className="p-2 font-medium">Prepared by</th><th className="p-2 font-medium">Status</th><th className="p-2" /></tr></thead>
                        <tbody>{props.offers.map((offer) => <tr key={offer.offer_id} className="border-b last:border-0">
                            <td className="p-2">{offer.applicant}<span className="block text-xs text-muted-foreground">{offer.reference_no}</span></td>
                            <td className="p-2">{offer.position_title ?? '—'}<span className="block text-xs text-muted-foreground">{offer.department_name ?? '—'}</span></td>
                            <td className="p-2 tabular-nums">{money.format(Number(offer.salary_amount))}</td>
                            <td className="p-2">{dateLabel(offer.start_date)}</td>
                            <td className="p-2">{offer.prepared_by ?? '—'}<span className="block text-xs text-muted-foreground">{dateLabel(offer.created_at)}</span></td>
                            <td className="p-2"><Badge variant="secondary">{offer.status}</Badge></td>
                            <td className="p-2"><Link className="inline-flex h-8 items-center rounded-md border px-3 text-sm" href={'/hr1/applicants/application?id=' + encodeURIComponent(offer.application_id)}>{offer.can_review && offer.status === 'Pending Approval' ? 'Review' : 'Open'}</Link></td>
                        </tr>)}</tbody>
                    </table></div>}
                </CardContent>
            </Card>
        </div>
    </>;
}

Offers.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
