import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type Line = { line_id: string; description: string; unit: string; qty: number | string; est_unit_cost: number | string; account_code: string };
type Pr = { pr_id: string; pr_no: string; department_id: string; department_name: string; employee_id: string; created_by: string; requester: string; requester_user_id: string; purpose: string; needed_by: string | null; estimated_total: number | string; status: string; over_budget: boolean | number; review_note: string | null };
type Check = { ok: boolean; lines: { account: string; name: string; need: number; budget: number; available: number; ok: boolean }[] };
type Props = { pr: Pr; lines: Line[]; purchaseOrder: { po_id: string; po_no: string; status: string } | null; helpdeskUrl: string | null; approverNames: string[]; check: Check | null; mine: boolean; can: { review: boolean; budget: boolean; override: boolean; order: boolean; documents: boolean; cancel: boolean } };
const base = '/log1/logistics/requests';
const money = (value: number | string) => new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(Number(value));

function DecisionCard({ title, action, rejectLabel = 'Reject', approveLabel = 'Approve', allowReject = true, showNote = true, noteLabel = 'Note (needed to reject)', prId }: { title: string; action: string; rejectLabel?: string; approveLabel?: string; allowReject?: boolean; showNote?: boolean; noteLabel?: string; prId: string }) {
    const form = useForm({ decision: 'approve', note: '' });
    const submit = (decision: string) => { form.transform((data) => ({ ...data, decision })); form.post(`${base}/${prId}/${action}`, { preserveScroll: true }); };
    return <Card><CardHeader><CardTitle>{title}</CardTitle></CardHeader><CardContent className="space-y-3">
        {showNote && <label className="block space-y-1 text-sm">{noteLabel}<Input maxLength={500} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} /></label>}
        {form.errors.note && <p className="text-sm text-destructive">{form.errors.note}</p>}
        <div className="flex flex-wrap gap-2"><Button disabled={form.processing} onClick={() => submit('approve')}>{approveLabel}</Button>{allowReject && <Button type="button" variant="outline" disabled={form.processing} onClick={() => submit('reject')}>{rejectLabel}</Button>}</div>
    </CardContent></Card>;
}

export default function ShowPurchaseRequest({ pr, lines, purchaseOrder, helpdeskUrl, approverNames, check, mine, can }: Props) {
    const cancel = useForm({});
    const { flash } = usePage<{ flash: { success?: string; info?: string; danger?: string } }>().props;
    return <>
        <Head title={`${pr.pr_no} | Purchase request`} />
        <div className="space-y-6">
            <header className="flex flex-wrap items-start justify-between gap-3"><div><Link href={base} className="text-sm text-muted-foreground hover:underline">Purchase requests</Link><PageTitle title={`Purchase Requests | ${pr.pr_no}`} /><p className="text-sm text-muted-foreground">{pr.department_name} · Requested by {pr.requester}</p></div><div className="flex gap-2"><Badge variant="secondary">{pr.status}</Badge>{Boolean(pr.over_budget) && <Badge variant="destructive">Over budget</Badge>}</div></header>
            {(flash?.success || flash?.info || flash?.danger) && <p role={flash.danger ? 'alert' : 'status'} className={flash.danger ? 'text-sm text-destructive' : 'text-sm'}>
                {flash.danger || flash.success || flash.info}
            </p>}
            <Card><CardHeader><CardTitle>Request details</CardTitle></CardHeader><CardContent className="grid gap-4 sm:grid-cols-2"><div><p className="text-xs text-muted-foreground">Purpose</p><p>{pr.purpose}</p></div><div><p className="text-xs text-muted-foreground">Needed by</p><p>{pr.needed_by ?? 'Not specified'}</p></div><div><p className="text-xs text-muted-foreground">Estimate</p><p className="font-semibold">{money(pr.estimated_total)}</p></div><div><p className="text-xs text-muted-foreground">PO</p><p>{purchaseOrder
                    ? <><a className="underline underline-offset-4" href={'/log1/logistics/orders.php?id=' + encodeURIComponent(purchaseOrder.po_id)}>{purchaseOrder.po_no}</a> &middot; {purchaseOrder.status}</>
                    : 'Not ordered yet'}</p></div>
                {helpdeskUrl && <a className="text-sm underline underline-offset-4" href={helpdeskUrl}>Open related helpdesk ticket</a>}
                {can.documents && <a className="text-sm underline underline-offset-4" href={'/log1/logistics/documents.php?q=' + encodeURIComponent(pr.pr_no)}>Documents and attachments</a>}
                {pr.review_note && <div className="sm:col-span-2"><p className="text-xs text-muted-foreground">Review note</p><p>{pr.review_note}</p></div>}
            </CardContent></Card>
            <Card><CardHeader><CardTitle>Line items</CardTitle></CardHeader><CardContent className="overflow-x-auto p-0"><table className="ui-table w-full text-left text-sm"><thead className="border-b bg-muted/50"><tr><th className="p-3">Description</th><th className="p-3">Qty</th><th className="p-3">Account</th><th className="p-3 text-right">Unit cost</th><th className="p-3 text-right">Line total</th></tr></thead><tbody>{lines.map((line) => <tr key={line.line_id} className="border-b last:border-0"><td className="p-3">{line.description}</td><td className="p-3">{line.qty} {line.unit}</td><td className="p-3">{line.account_code}</td><td className="p-3 text-right">{money(line.est_unit_cost)}</td><td className="p-3 text-right">{money(Number(line.qty) * Number(line.est_unit_cost))}</td></tr>)}</tbody></table></CardContent></Card>
            {approverNames.length > 0 && <p className="text-sm text-muted-foreground">Department approvers: {approverNames.join(', ')}</p>}
            {check && <Card><CardHeader><CardTitle>Finance budget check</CardTitle></CardHeader><CardContent className="space-y-2">{check.lines.map((line) => <div key={line.account} className="flex flex-wrap justify-between gap-2 border-b py-2 text-sm last:border-0"><span>{line.account} · {line.name} · need {money(line.need)}</span><span>{money(Math.max(0, line.available))} available {line.ok ? '' : '· over budget'}</span></div>)}</CardContent></Card>}
            {can.review && <DecisionCard title="Department head approval" action="review" prId={pr.pr_id} />}
            {can.budget && <DecisionCard title="Finance budget check" action="budget" prId={pr.pr_id} />}
            {can.budget && can.override && check && !check.ok && <DecisionCard title="Finance Manager override" action="override" allowReject={false} noteLabel="Reason for approving over budget (at least 10 characters)" approveLabel="Approve over budget" prId={pr.pr_id} />}
            {can.order && <Button asChild><a href={'/log1/logistics/orders.php?pr=' + encodeURIComponent(pr.pr_id)}>Get quotations and order</a></Button>}
            {can.cancel && <div className="flex justify-end"><Button variant="outline" disabled={cancel.processing} onClick={() => cancel.post(`${base}/${pr.pr_id}/cancel`)}>Cancel request</Button></div>}
            {mine && <p className="text-sm text-muted-foreground">You raised this request. Another person must review it.</p>}
        </div>
    </>;
}

ShowPurchaseRequest.layout = (page: React.ReactNode) => <AppLayout>{page}</AppLayout>;
