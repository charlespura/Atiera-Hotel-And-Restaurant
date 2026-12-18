import { t as translate } from '@/lib/i18n';
import { DataTable } from '@/components/erp';
import { Head, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';

type Row = { request_id: string; employee_id: string; field_name: string; old_value: string | null; new_value: string; reason: string | null; status: string; created_at: string; name?: string };
type Props = {
    labels: Record<string, string>; employee: Record<string, string | null> | null;
    canRequest: boolean; mine: Row[]; queue: Row[];
};
const date = (value: string) => new Date(value.replace(' ', 'T')).toLocaleString();

function RequestForm({ labels }: { labels: Props['labels'] }) {
    const form = useForm({ action: 'request', field_name: '', new_value: '', reason: '' });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post('/hr2/ess/profile-requests');
    }
    const type = labels[form.data.field_name] || '';
    return <form onSubmit={submit} className="hr-card space-y-4">
        <h2 className="font-semibold">{translate("Request a change")}</h2>
        <label className="block space-y-1 text-sm"><span>{translate("Detail")}</span><select required className="w-full rounded border bg-background p-2" value={form.data.field_name} onChange={(e) => form.setData('field_name', e.target.value)}><option value="">{translate("Choose a detail")}</option>{Object.entries(labels).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
        <label className="block space-y-1 text-sm"><span>{translate("New value")}</span><input required maxLength={254} type={form.data.field_name === 'personal_email' ? 'email' : 'text'} className="w-full rounded border bg-background p-2" value={form.data.new_value} onChange={(e) => form.setData('new_value', e.target.value)} /></label>
        <label className="block space-y-1 text-sm"><span>{translate("Reason")}</span><input maxLength={500} className="w-full rounded border bg-background p-2" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></label>
        <p className="text-xs text-muted-foreground">{translate("Your current value for")} {type || translate("this detail")}  {translate("is shown beside the form. A manager or HR person must approve the change.")}</p>
        <button disabled={form.processing} className="rounded bg-primary px-4 py-2 text-sm text-primary-foreground">{translate("Send request")}</button>
    </form>;
}

function QueueActions({ row }: { row: Row }) {
    const form = useForm({ request_id: row.request_id, action: '' });
    return <div className="flex gap-2">{['approve', 'reject'].map((action) => <button key={action} disabled={form.processing} className="rounded border px-2 py-1 text-xs capitalize" onClick={() => { form.transform((data) => ({ ...data, action })); form.post('/hr2/ess/profile-requests'); }}>{action}</button>)}</div>;
}

export default function ProfileRequests({ labels, employee, canRequest, mine, queue }: Props) {
    return <><Head title={translate("Profile requests")} /><div className="hr-split hr-split-form">
        <div className="space-y-5">
            {queue.length > 0 && <section className="overflow-hidden rounded-lg border bg-card"><header className="border-b p-4"><h2 className="font-semibold">{translate("Waiting for your approval")}</h2></header><DataTable<Row> label={translate("Waiting for your approval")} rows={queue.map((row) => ({ ...row, field_name: labels[row.field_name] || row.field_name }))} rowKey={(row) => String(row.request_id)} empty={translate("Nothing waiting.")} columns={[
                { label: translate("Employee"), cell: (row) => row.name },
                { label: translate("Change"), cell: (row) => row.field_name },
                { label: translate("Values"), sort: (row) => row.new_value, cell: (row) => <><s className="text-muted-foreground">{row.old_value || '—'}</s><span className="px-2">{translate("to")}</span><strong>{row.new_value}</strong></> },
                { label: translate("Reason"), cell: (row) => row.reason || '—' },
                { label: '', cell: (row) => <QueueActions row={row} /> },
            ]} /></section>}
            <section className="overflow-hidden rounded-lg border bg-card"><header className="border-b p-4"><h2 className="font-semibold">{translate("My requests")}</h2></header><DataTable label={translate("My requests")} rows={mine} rowKey={(row) => String(row.request_id)} empty={translate("No requests yet.")} columns={[
    { label: translate("Detail"), cell: (row) => labels[row.field_name] || row.field_name },
    { label: translate("New value"), cell: (row) => row.new_value },
    { label: translate("Requested"), cell: (row) => date(row.created_at) },
    { label: translate("Status"), cell: (row) => row.status },
]} /></section>
        </div>
        {canRequest && employee && <aside className="space-y-4"><section className="rounded-lg border bg-card p-4"><h2 className="mb-3 font-semibold">{translate("Your current details")}</h2><dl className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-2 text-sm">{Object.entries(labels).map(([field, label]) => <div key={field} className="contents"><dt className="text-muted-foreground">{label}</dt><dd className="text-right">{employee[field] || '—'}</dd></div>)}</dl></section><RequestForm labels={labels} /></aside>}
    </div></>;
}
ProfileRequests.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;