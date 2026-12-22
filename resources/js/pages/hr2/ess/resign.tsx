import { t as translate } from '@/lib/i18n';
import { EmptyState } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';

type Separation = { separation_id: string; type: string; status: string; last_day: string; filed_by: string; reason: string | null; created_at: string };
type Props = { me: { user_id: string }; open: Separation | null; history: Separation[]; notice: string; canWithdraw: boolean };
const date = (value: string) => new Date(value + (value.length === 10 ? 'T12:00:00' : '')).toLocaleDateString();

export default function Resign({ open, history, notice, canWithdraw }: Props) {
    const form = useForm({ action: '', last_day: notice, reason: '' });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post('/hr2/ess/resign');
    }
    const today = new Date().toISOString().slice(0, 10);
    return <><Head title={translate("Resignation")} /><div className="hr-split">
        <section className="hr-card space-y-4">
            <PageTitle title={translate("Resignation")} fallback />
            {open ? <><p role="status" className="rounded border border-amber-600 p-3 text-sm">{translate("Your separation is")} <strong>{open.status}</strong>{translate(". Last day:")} {date(open.last_day)}.</p>
                {canWithdraw && <form onSubmit={(e) => { e.preventDefault(); form.setData('action', 'withdraw'); form.post('/hr2/ess/resign'); }}><button className="rounded border px-3 py-2 text-sm">{translate("Withdraw resignation")}</button></form>}
            </> : <>
                <p className="text-sm text-muted-foreground">{translate("The Labor Code asks for at least 30 days' written notice. After HR approves, you go through clearance (department, HR3, IT, payroll, finance), then receive your final pay and Certificate of Employment.")}</p>
                <form onSubmit={submit} className="space-y-4">
                    <label className="block space-y-1 text-sm"><span>{translate("Intended last working day")}</span><input type="date" required min={today} className="block w-full rounded border bg-background p-2" value={form.data.last_day} onChange={(e) => form.setData('last_day', e.target.value)} /><small className="text-muted-foreground">{translate("30 days from today is")} {date(notice)}.</small></label>
                    <label className="block space-y-1 text-sm"><span>{translate("Reason")}</span><textarea required minLength={10} maxLength={2000} rows={4} className="block w-full rounded border bg-background p-2" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></label>
                    <button disabled={form.processing} className="rounded bg-destructive px-4 py-2 text-sm text-destructive-foreground">{translate("File resignation")}</button>
                </form>
            </>}
        </section>
        <aside className="hr-card space-y-3"><h2 className="font-semibold">{translate("History")}</h2>{history.map((item) => <div key={item.separation_id} className="flex justify-between gap-3 rounded border p-3 text-sm"><strong>{item.type}</strong><span className="text-right">{translate("Last day")} {date(item.last_day)}  {translate("·")} {item.status}</span></div>)}{history.length === 0 && <EmptyState>{translate("None.")}</EmptyState>}</aside>
    </div></>;
}
Resign.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;