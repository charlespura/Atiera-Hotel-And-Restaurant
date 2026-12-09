import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';

type Tab = { label: string; count: number | null };
type PurchaseRequest = {
    pr_id: string; pr_no: string; department_name: string; purpose: string; estimated_total: number | string;
    status: string; over_budget: boolean | number; po_no: string | null; needed_by: string | null;
};
type Props = { tab: string; tabs: Record<string, Tab>; requests: PurchaseRequest[]; checks: Record<string, { ok: boolean }> };

const money = (value: number | string) => new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(Number(value));
const base = '/log1/logistics/requests';

export default function PurchaseRequests({ tab, tabs, requests, checks }: Props) {
    return (
        <>
            <Head title={`Purchase Requests | ${tabs[tab]?.label ?? 'Requests'}`} />
            <main className="mx-auto w-full max-w-7xl space-y-6 p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p className="text-sm text-muted-foreground">LOG1 · Logistics</p>
                        <h1 className="text-2xl font-semibold">Purchase requests</h1>
                    </div>
                    {tabs.new && <Link className="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground" href={`${base}/create`}>New request</Link>}
                </header>
                <nav className="flex flex-wrap gap-2 border-b pb-3" aria-label="Purchase request tabs">
                    {Object.entries(tabs).filter(([key]) => key !== 'new').map(([key, item]) => (
                        <Link key={key} href={`${base}?tab=${key}`} className={`rounded-md px-3 py-2 text-sm ${tab === key ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'}`}>
                            {item.label}{item.count !== null ? ` · ${item.count}` : ''}
                        </Link>
                    ))}
                </nav>
                <Card>
                    <CardContent className="overflow-x-auto p-0">
                        <table className="w-full min-w-[760px] text-left text-sm">
                            <thead className="border-b bg-muted/50 text-muted-foreground"><tr>
                                <th className="p-3">PR</th><th className="p-3">Department</th><th className="p-3">Purpose</th>
                                <th className="p-3 text-right">Estimate</th><th className="p-3">Status</th><th className="p-3">PO</th>
                            </tr></thead>
                            <tbody>
                                {requests.map((pr) => <tr key={pr.pr_id} className="border-b last:border-0">
                                    <td className="p-3"><Link className="font-medium text-primary underline-offset-4 hover:underline" href={`${base}/${pr.pr_id}`}>{pr.pr_no}</Link></td>
                                    <td className="p-3">{pr.department_name}</td><td className="max-w-sm truncate p-3">{pr.purpose}</td>
                                    <td className="p-3 text-right tabular-nums">{money(pr.estimated_total)}</td>
                                    <td className="p-3"><Badge variant={pr.status === 'Rejected' || pr.status === 'Cancelled' ? 'destructive' : 'secondary'}>{pr.status}</Badge>{Boolean(pr.over_budget) && <Badge className="ml-1" variant="destructive">Over budget</Badge>}{tab === 'budget' && checks[pr.pr_id] && !checks[pr.pr_id].ok && <Badge className="ml-1" variant="outline">Over budget</Badge>}</td>
                                    <td className="p-3">{pr.po_no ?? '—'}</td>
                                </tr>)}
                                {requests.length === 0 && <tr><td colSpan={6} className="p-8 text-center text-muted-foreground">No purchase requests here.</td></tr>}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            </main>
        </>
    );
}

PurchaseRequests.layout = (page: React.ReactNode) => <AppLayout>{page}</AppLayout>;
