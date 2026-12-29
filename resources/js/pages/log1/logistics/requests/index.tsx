import { t as translate } from '@/lib/i18n';
import { DataTable } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { nothing, paging } from '@/lib/paged';
import type { Paged } from '@/lib/paged';

type Tab = { label: string; count: number | null };
type PurchaseRequest = {
    pr_id: string; pr_no: string; department_name: string; purpose: string; estimated_total: number | string;
    status: string; over_budget: boolean | number; po_no: string | null; needed_by: string | null;
};
type Props = { tab: string; tabs: Record<string, Tab>; requests: Paged<PurchaseRequest>; checks: Record<string, { ok: boolean }> };

const money = (value: number | string) => new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(Number(value));
const base = '/log1/logistics/requests';

export default function PurchaseRequests({ tab, tabs, requests, checks }: Props) {
    return (
        <>
            <Head title={translate("Purchase Requests | :value1", { value1: tabs[tab]?.label ?? 'Requests' })} />
            <div className="space-y-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <PageTitle title={translate("Purchase requests")} fallback />
                    </div>
                    {tabs.new && <Link className="ui-button ui-button-primary font-medium" href={`${base}/create`}>{translate("New request")}</Link>}
                </header>
                {/* The module tabs are in main's tab row above the page (components/shell). */}
                <Card>
                    <CardContent className="overflow-x-auto p-0">
                        <DataTable label={translate("Records")} rows={requests.rows} rowKey={(pr) => String(pr.pr_id)} empty={nothing(requests.q, translate("No purchase requests here."))} server={paging(base, requests, { tab }, translate("Request, department, purpose or order"), ['requests', 'checks'])} columns={[
    { label: translate("PR"), cell: (pr) => <><Link className="hr-link" href={`${base}/${pr.pr_id}`}>{pr.pr_no}</Link></> },
    { label: translate("Department"), cell: (pr) => pr.department_name },
    { label: translate("Purpose"), cell: (pr) => pr.purpose },
    { label: translate("Estimate"), numeric: true, cell: (pr) => money(pr.estimated_total) },
    { label: translate("Status"), cell: (pr) => <><Badge variant={pr.status === 'Rejected' || pr.status === 'Cancelled' ? 'destructive' : 'secondary'}>{pr.status}</Badge>{Boolean(pr.over_budget) && <Badge className="ml-1" variant="destructive">{translate("Over budget")}</Badge>}{tab === 'budget' && checks[pr.pr_id] && !checks[pr.pr_id].ok && <Badge className="ml-1" variant="outline">{translate("Over budget")}</Badge>}</> },
    { label: translate("PO"), cell: (pr) => pr.po_no ?? '—' },
]} />
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

PurchaseRequests.layout = (page: React.ReactNode) => <AppLayout>{page}</AppLayout>;
