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
    return <form onSubmit={submit} className="space-y-4 rounded-lg border bg-card p-4">
        <h2 className="font-semibold">Request a change</h2>
        <label className="block space-y-1 text-sm"><span>Detail</span><select required className="w-full rounded border bg-background p-2" value={form.data.field_name} onChange={(e) => form.setData('field_name', e.target.value)}><option value="">Choose a detail</option>{Object.entries(labels).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
        <label className="block space-y-1 text-sm"><span>New value</span><input required maxLength={254} type={form.data.field_name === 'personal_email' ? 'email' : 'text'} className="w-full rounded border bg-background p-2" value={form.data.new_value} onChange={(e) => form.setData('new_value', e.target.value)} /></label>
        <label className="block space-y-1 text-sm"><span>Reason</span><input maxLength={500} className="w-full rounded border bg-background p-2" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></label>
        <p className="text-xs text-muted-foreground">Your current value for {type || 'this detail'} is shown beside the form. A manager or HR person must approve the change.</p>
        <button disabled={form.processing} className="rounded bg-primary px-4 py-2 text-sm text-primary-foreground">Send request</button>
    </form>;
}

function QueueRow({ row }: { row: Row }) {
    const form = useForm({ request_id: row.request_id, action: '' });
    return <tr className="border-b align-top"><td className="p-3">{row.name}</td><td className="p-3">{row.field_name}</td><td className="p-3"><s className="text-muted-foreground">{row.old_value || '—'}</s><span className="px-2">to</span><strong>{row.new_value}</strong></td><td className="p-3">{row.reason || '—'}</td><td className="p-3"><div className="flex gap-2">{['approve', 'reject'].map((action) => <button key={action} disabled={form.processing} className="rounded border px-2 py-1 text-xs capitalize" onClick={() => { form.transform((data) => ({ ...data, action })); form.post('/hr2/ess/profile-requests'); }}>{action}</button>)}</div></td></tr>;
}

export default function ProfileRequests({ labels, employee, canRequest, mine, queue }: Props) {
    return <><Head title="Profile requests" /><main className="grid items-start gap-5 p-4 md:p-6 xl:grid-cols-[minmax(0,2fr)_minmax(280px,1fr)]">
        <div className="space-y-5">
            {queue.length > 0 && <section className="overflow-hidden rounded-lg border bg-card"><header className="border-b p-4"><h2 className="font-semibold">Waiting for your approval</h2></header><div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr className="border-b"><th className="p-3">Employee</th><th className="p-3">Change</th><th className="p-3">Values</th><th className="p-3">Reason</th><th className="p-3" /></tr></thead><tbody>{queue.map((row) => <QueueRow key={row.request_id} row={{ ...row, field_name: labels[row.field_name] || row.field_name }} />)}</tbody></table></div></section>}
            <section className="overflow-hidden rounded-lg border bg-card"><header className="border-b p-4"><h2 className="font-semibold">My requests</h2></header><div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr className="border-b"><th className="p-3">Detail</th><th className="p-3">New value</th><th className="p-3">Requested</th><th className="p-3">Status</th></tr></thead><tbody>{mine.map((row) => <tr key={row.request_id} className="border-b"><td className="p-3">{labels[row.field_name] || row.field_name}</td><td className="p-3">{row.new_value}</td><td className="p-3">{date(row.created_at)}</td><td className="p-3">{row.status}</td></tr>)}{mine.length === 0 && <tr><td colSpan={4} className="p-4 text-muted-foreground">No requests yet.</td></tr>}</tbody></table></div></section>
        </div>
        {canRequest && employee && <aside className="space-y-4"><section className="rounded-lg border bg-card p-4"><h2 className="mb-3 font-semibold">Your current details</h2><dl className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-2 text-sm">{Object.entries(labels).map(([field, label]) => <div key={field} className="contents"><dt className="text-muted-foreground">{label}</dt><dd className="text-right">{employee[field] || '—'}</dd></div>)}</dl></section><RequestForm labels={labels} /></aside>}
    </main></>;
}
ProfileRequests.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;