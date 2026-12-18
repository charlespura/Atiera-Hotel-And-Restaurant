import { t as translate } from '@/lib/i18n';
import { FlashMessage, DataTable } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm } from '@inertiajs/react';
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
    return <>
        <Head title={translate(":value1 | Purchase request", { value1: pr.pr_no })} />
        <div className="space-y-6">
            <header className="flex flex-wrap items-start justify-between gap-3"><div><Link href={base} className="text-sm text-muted-foreground hover:underline">{translate("Purchase requests")}</Link><PageTitle title={translate("Purchase Requests | :value1", { value1: pr.pr_no })} /><p className="text-sm text-muted-foreground">{pr.department_name}  {translate("· Requested by")} {pr.requester}</p></div><div className="flex gap-2"><Badge variant="secondary">{pr.status}</Badge>{Boolean(pr.over_budget) && <Badge variant="destructive">{translate("Over budget")}</Badge>}</div></header>
            <FlashMessage />
            <Card><CardHeader><CardTitle>{translate("Request details")}</CardTitle></CardHeader><CardContent className="grid gap-4 sm:grid-cols-2"><div><p className="text-xs text-muted-foreground">{translate("Purpose")}</p><p>{pr.purpose}</p></div><div><p className="text-xs text-muted-foreground">{translate("Needed by")}</p><p>{pr.needed_by ?? translate("Not specified")}</p></div><div><p className="text-xs text-muted-foreground">{translate("Estimate")}</p><p className="font-semibold">{money(pr.estimated_total)}</p></div><div><p className="text-xs text-muted-foreground">{translate("PO")}</p><p>{purchaseOrder
                    ? <><a className="underline underline-offset-4" href={'/log1/logistics/orders.php?id=' + encodeURIComponent(purchaseOrder.po_id)}>{purchaseOrder.po_no}</a>  {translate("&middot;")} {purchaseOrder.status}</>
                    : translate("Not ordered yet")}</p></div>
                {helpdeskUrl && <a className="text-sm underline underline-offset-4" href={helpdeskUrl}>{translate("Open related helpdesk ticket")}</a>}
                {can.documents && <a className="text-sm underline underline-offset-4" href={'/log1/logistics/documents.php?q=' + encodeURIComponent(pr.pr_no)}>{translate("Documents and attachments")}</a>}
                {pr.review_note && <div className="sm:col-span-2"><p className="text-xs text-muted-foreground">{translate("Review note")}</p><p>{pr.review_note}</p></div>}
            </CardContent></Card>
            <Card><CardHeader><CardTitle>{translate("Line items")}</CardTitle></CardHeader><CardContent className="overflow-x-auto p-0"><DataTable label={translate("Line items")} rows={lines} rowKey={(line) => String(line.line_id)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Description"), cell: (line) => line.description },
    { label: translate("Qty"), cell: (line) => <>{line.qty} {line.unit}</> },
    { label: translate("Account"), cell: (line) => line.account_code },
    { label: translate("Unit cost"), numeric: true, cell: (line) => money(line.est_unit_cost) },
    { label: translate("Line total"), numeric: true, cell: (line) => money(Number(line.qty) * Number(line.est_unit_cost)) },
]} /></CardContent></Card>
            {approverNames.length > 0 && <p className="text-sm text-muted-foreground">{translate("Department approvers:")} {approverNames.join(', ')}</p>}
            {check && <Card><CardHeader><CardTitle>{translate("Finance budget check")}</CardTitle></CardHeader><CardContent className="space-y-2">{check.lines.map((line) => <div key={line.account} className="flex flex-wrap justify-between gap-2 border-b py-2 text-sm last:border-0"><span>{line.account}  {translate("·")} {line.name}  {translate("· need")} {money(line.need)}</span><span>{money(Math.max(0, line.available))}  {translate("available")} {line.ok ? '' : translate("· over budget")}</span></div>)}</CardContent></Card>}
            {can.review && <DecisionCard title={translate("Department head approval")} action="review" prId={pr.pr_id} />}
            {can.budget && <DecisionCard title={translate("Finance budget check")} action="budget" prId={pr.pr_id} />}
            {can.budget && can.override && check && !check.ok && <DecisionCard title={translate("Finance Manager override")} action="override" allowReject={false} noteLabel="Reason for approving over budget (at least 10 characters)" approveLabel="Approve over budget" prId={pr.pr_id} />}
            {can.order && <Button asChild><a href={'/log1/logistics/orders.php?pr=' + encodeURIComponent(pr.pr_id)}>{translate("Get quotations and order")}</a></Button>}
            {can.cancel && <div className="flex justify-end"><Button variant="outline" disabled={cancel.processing} onClick={() => cancel.post(`${base}/${pr.pr_id}/cancel`)}>{translate("Cancel request")}</Button></div>}
            {mine && <p className="text-sm text-muted-foreground">{translate("You raised this request. Another person must review it.")}</p>}
        </div>
    </>;
}

ShowPurchaseRequest.layout = (page: React.ReactNode) => <AppLayout>{page}</AppLayout>;
