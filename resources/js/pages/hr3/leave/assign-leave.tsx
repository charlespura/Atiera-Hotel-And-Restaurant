import { t as translate } from '@/lib/i18n';
import { FlashMessage, DataTable } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Leave = { leave_request_id: number; employee_id: string; employee_name: string; department_name: string | null; leave_name: string; start_date: string; end_date: string; total_days: number; days_text: string; half_day: string | null; status: string; reason: string | null; attachment: string | null; review_note: string | null; cancel_reason: string | null; approver_name: string | null; created_at: string; approved_date: string | null; cancelled_at: string | null; canceller_name: string | null };
type Props = { view: Leave | null; mine: boolean; canDecide: boolean; canCancel: boolean; isApprover: boolean; canRequest: boolean; tab: string; tabs: Record<string, string>; requests: Leave[]; stats: Record<string, number>; toApprove: number; showForm: boolean; types: LeaveTypeOption[]; employees: { employee_id: string; first_name: string; last_name: string }[]; balances: { leave_name: string; total_days: number; used_days: number }[]; selectedEmployee: string };
type LeaveTypeOption = { leave_type_id: number; leave_name: string; gender: string; balance_rule: string; total: number | null; used: number | null; pending: number | null; remaining: number | null; max_days: number | null; max_events: number | null; used_events: number | null; available: boolean; note: string | null };
const base = '/hr3/leave/assign-leave';
const days = (n: number) => `${Number(n.toFixed(2))} day${Number(n.toFixed(2)) === 1 ? '' : 's'}`;
const optionLabel = (t: LeaveTypeOption) => {
    const gender = t.gender !== 'Both' ? ` (${t.gender.toLowerCase()})` : '';
    if (t.balance_rule === 'yearly' && t.total !== null) return `${t.leave_name}${gender} — ${days(t.remaining ?? 0)} left of ${t.total}`;
    if (t.balance_rule === 'per_event' && t.max_events !== null) return `${t.leave_name}${gender} — ${Math.max(0, t.max_events - (t.used_events ?? 0))} of ${t.max_events} use(s) left`;
    return `${t.leave_name}${gender}${t.available ? '' : ' — not available'}`;
};
const input = 'w-full rounded-md border bg-background px-3 py-2 text-sm';
const label = 'grid gap-1 text-sm font-medium';

export default function LeaveRequests(props: Props) {
    const post = useForm({ action: '', leave_request_id: '', review_note: '', cancel_reason: '', back: '', tab: '' });
    const act = (action: string, id: number, back = false) => router.post(base, { ...post.data, action, leave_request_id: String(id), back: back ? 'list' : '', tab: props.tab });
    return <><Head title={translate("Leave requests")}/><div className="space-y-6">
        <header><PageTitle title={translate("Leave requests")} fallback /><p className="text-sm text-muted-foreground">File leave, check its status, and review requests in your approval scope.</p><Link href="/hr3/leave/leave-type" className="text-sm underline">{translate("Leave types")}</Link></header>
        <FlashMessage />
        {props.view ? <div className="hr-split hr-split-form"><Card><CardHeader><CardTitle>{props.view.leave_name} <span className="text-sm font-normal">{props.view.status}</span></CardTitle><p className="text-sm text-muted-foreground">Request #{props.view.leave_request_id} · {props.view.employee_name} · {props.view.department_name || 'No department'}</p></CardHeader><CardContent className="space-y-4"><Link href={props.mine ? base : `${base}?tab=${props.view.status === 'Pending' ? 'approve' : 'all'}`} className="text-sm underline">← Leave requests</Link><dl className="grid gap-3 text-sm sm:grid-cols-[130px_1fr]"><dt className="text-muted-foreground">{translate("Dates")}</dt><dd>{props.view.start_date === props.view.end_date ? props.view.start_date : `${props.view.start_date} to ${props.view.end_date}`}</dd><dt className="text-muted-foreground">{translate("Days")}</dt><dd>{props.view.days_text} work day(s)</dd><dt className="text-muted-foreground">{translate("Reason")}</dt><dd>{props.view.reason || '—'}</dd><dt className="text-muted-foreground">{translate("Attachment")}</dt><dd>{props.view.attachment ? <a className="underline" href={`/hr3/leave/attachment/${props.view.leave_request_id}`} target="_blank" rel="noreferrer">View attachment</a> : translate("None")}</dd>{props.view.review_note && <><dt className="text-muted-foreground">Approver note</dt><dd>{props.view.review_note}</dd></>}{props.view.cancel_reason && <><dt className="text-muted-foreground">Cancellation reason</dt><dd>{props.view.cancel_reason}</dd></>}<dt className="text-muted-foreground">{translate("Filed")}</dt><dd>{props.view.created_at}</dd><dt className="text-muted-foreground">{translate("Approved by")}</dt><dd>{props.view.approver_name || '—'}</dd></dl></CardContent></Card>
            <Card><CardHeader><CardTitle>{translate("Actions")}</CardTitle></CardHeader><CardContent className="space-y-4">{props.canDecide && <form className="space-y-3" onSubmit={(e: FormEvent) => e.preventDefault()}><label className={label}>{translate("Review note")}<textarea className={input} maxLength={500} value={post.data.review_note} onChange={e => post.setData('review_note', e.target.value)}/></label><div className="flex gap-2"><Button type="button" disabled={post.processing} onClick={() => act('approve', props.view!.leave_request_id)}>{translate("Approve")}</Button><Button type="button" variant="outline" disabled={post.processing} onClick={() => act('reject', props.view!.leave_request_id)}>{translate("Reject")}</Button></div></form>}{props.canCancel && <form onSubmit={(e: FormEvent) => { e.preventDefault(); if (window.confirm('Cancel this leave request?')) act('cancel', props.view!.leave_request_id); }} className="space-y-3"><label className={label}>Cancellation reason{props.view.status === 'Approved' ? ' (required)' : ' (optional)'}<input className={input} maxLength={500} value={post.data.cancel_reason} onChange={e => post.setData('cancel_reason', e.target.value)}/></label><Button type="submit" variant="destructive" disabled={post.processing}>Cancel leave</Button></form>}{!props.canDecide && !props.canCancel && <p className="text-sm text-muted-foreground">{props.view.status === 'Pending' ? 'Waiting for an approver.' : `This request is ${props.view.status.toLowerCase()}.`}</p>}</CardContent></Card></div> : <>
            {props.isApprover && <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">{Object.entries(props.stats).map(([key, value]) => <Card key={key}><CardContent className="p-4"><p className="text-xs capitalize text-muted-foreground">{key}</p><p className="text-2xl font-semibold">{value}</p></CardContent></Card>)}</div>}
            <div className="hr-split hr-split-form"><Card><CardHeader><CardTitle>{translate("Requests")}</CardTitle><div className="flex gap-4">{Object.entries(props.tabs).map(([key, title]) => <Link key={key} className={`text-sm underline ${props.tab === key ? 'font-semibold' : 'text-muted-foreground'}`} href={`${base}?tab=${key}`}>{title}{key === 'approve' && props.toApprove ? ` (${props.toApprove})` : ''}</Link>)}</div></CardHeader><CardContent><div className="ui-table-scroll overflow-x-auto"><DataTable label={translate("Requests")} rows={props.requests} rowKey={(row) => String(row.leave_request_id)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Request"), cell: (row) => <><Link className="font-semibold underline" href={`${base}?id=${row.leave_request_id}`}>{row.leave_name}</Link><p className="text-xs text-muted-foreground">#{row.leave_request_id}</p></> },
    ...(props.tab !== 'mine' ? [{ label: translate("Employee"), cell: (row: NonNullable<typeof props.requests>[number]) => <>{row.employee_name}<p className="text-xs text-muted-foreground">{row.department_name}</p></> }] : []),
    { label: translate("Dates"), cell: (row) => <>{row.start_date}{row.end_date !== row.start_date ? ` – ${row.end_date}` : ''}</> },
    { label: translate("Days"), cell: (row) => row.days_text },
    { label: translate("Status"), cell: (row) => row.status },
    { label: translate("Actions"), cell: (row) => props.tab === 'approve' && row.status === 'Pending' ? <InlineDecision row={row} tab={props.tab}/> : <Link className="underline" href={`${base}?id=${row.leave_request_id}`}>{translate("Open")}</Link> },
]} />{props.requests.length === 0 && <p className="py-6 text-sm text-muted-foreground">{props.tab === 'approve' ? translate("Nothing waiting for you.") : 'No leave requests yet.'}</p>}</div></CardContent></Card>
                <aside className="space-y-5">{props.showForm ? <FileForm {...props}/> : <><Card><CardHeader><CardTitle>How leave works</CardTitle></CardHeader><CardContent><ol className="hr-timeline"><li>File dates and any required supporting document.</li><li>Your approver reviews the request.</li><li>Approved leave uses the yearly balance when applicable.</li><li>Pending leave can be cancelled; approved leave can be cancelled before it starts.</li></ol>{props.canRequest && <Link href={`${base}?new=1`} className="ui-button ui-button-primary mt-4 inline-flex">+ File leave</Link>}</CardContent></Card>{props.balances.length > 0 && <Card><CardHeader><CardTitle>My {new Date().getFullYear()} balance</CardTitle></CardHeader><CardContent className="space-y-2">{props.balances.map(b => <p key={b.leave_name} className="flex justify-between text-sm"><span>{b.leave_name}</span><span>{Number(b.total_days) - Number(b.used_days)} / {b.total_days}</span></p>)}</CardContent></Card>}</>}</aside>
            </div></>}
    </div></>;
}

function InlineDecision({ row, tab }: { row: Leave; tab: string }) {
    const form = useForm({ action: '', leave_request_id: String(row.leave_request_id), review_note: '', back: 'list', tab });
    return <form className="flex flex-wrap gap-1" onSubmit={e => e.preventDefault()}><input className="w-24 rounded border px-2 py-1" aria-label={translate("Review note")} placeholder={translate("Note")} value={form.data.review_note} onChange={e => form.setData('review_note', e.target.value)}/><Button size="sm" type="button" onClick={() => router.post(base, { ...form.data, action: 'approve' })}>{translate("Approve")}</Button><Button size="sm" type="button" variant="outline" onClick={() => router.post(base, { ...form.data, action: 'reject' })}>{translate("Reject")}</Button></form>;
}

function FileForm(props: Props) {
    const form = useForm<{ action: string; employee_id: string; leave_type_id: string; start_date: string; end_date: string; half_day: string; reason: string; attachment: File | null }>({ action: 'file', employee_id: props.selectedEmployee, leave_type_id: '', start_date: '', end_date: '', half_day: '', reason: '', attachment: null });
    const chosen = props.types.find(t => String(t.leave_type_id) === form.data.leave_type_id) ?? null;
    return <Card><CardHeader><CardTitle>File leave</CardTitle></CardHeader><CardContent><form className="space-y-3" onSubmit={e => { e.preventDefault(); form.post(base, { forceFormData: true }); }}>
        {props.isApprover && <label className={label}>{translate("Employee")}<select required className={input} value={form.data.employee_id} onChange={e => { form.setData(d => ({ ...d, employee_id: e.target.value, leave_type_id: '' })); router.get(base, { new: 1, employee: e.target.value }, { preserveState: true, preserveScroll: true, replace: true, only: ['types', 'balances', 'selectedEmployee'] }); }}><option value="">Choose employee</option>{props.employees.map(emp => <option key={emp.employee_id} value={emp.employee_id}>{emp.first_name} {emp.last_name}</option>)}</select></label>}
        <label className={label}>{translate("Leave type")}<select required className={input} value={form.data.leave_type_id} onChange={e => form.setData('leave_type_id', e.target.value)}><option value="">{translate("Select type")}</option>{props.types.map(type => <option key={type.leave_type_id} value={type.leave_type_id} disabled={!type.available}>{optionLabel(type)}</option>)}</select></label>
        <BalanceCard type={chosen} types={props.types} year={new Date().getFullYear()}/>
        <div className="grid grid-cols-2 gap-2"><label className={label}>{translate("From")}<input required type="date" className={input} value={form.data.start_date} onChange={e => form.setData('start_date', e.target.value)}/></label><label className={label}>{translate("To")}<input required type="date" className={input} value={form.data.end_date} onChange={e => form.setData('end_date', e.target.value)}/></label></div>
        <label className={label}>{translate("Duration")}<select className={input} value={form.data.half_day} onChange={e => form.setData('half_day', e.target.value)}><option value="">Full day(s)</option><option value="AM">Half day: morning</option><option value="PM">Half day: afternoon</option></select></label>
        <label className={label}>{translate("Reason")}<textarea className={input} rows={2} maxLength={1000} value={form.data.reason} onChange={e => form.setData('reason', e.target.value)}/></label>
        <label className={label}>Attachment (PDF, JPG or PNG up to 5 MB)<input type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={e => form.setData('attachment', e.target.files?.[0] ?? null)}/></label>
        {Object.values(form.errors).map((error, i) => <p key={i} role="alert" className="text-sm text-destructive">{error}</p>)}<div className="flex gap-3"><Button disabled={form.processing || props.types.length === 0}>File leave</Button><Link className="self-center text-sm underline" href={base}>{translate("Close")}</Link></div>
    </form></CardContent></Card>;
}

function BalanceCard({ type, types, year }: { type: LeaveTypeOption | null; types: LeaveTypeOption[]; year: number }) {
    if (!type) {
        const yearly = types.filter(t => t.balance_rule === 'yearly' && t.total !== null);
        return yearly.length ? <div className="rounded-md border bg-muted/40 p-3 text-sm" aria-live="polite"><p className="mb-1 font-medium">Your {year} leave balance</p>{yearly.map(t => <p key={t.leave_type_id} className="flex justify-between"><span>{t.leave_name}</span><span>{days(t.remaining ?? 0)} left</span></p>)}<p className="mt-1 text-xs text-muted-foreground">Pick a leave type to see its details.</p></div> : null;
    }
    const tone = !type.available ? 'border-destructive/50 bg-destructive/10' : type.remaining !== null && type.total ? (type.remaining / type.total <= 0.25 ? 'border-amber-500/50 bg-amber-500/10' : 'bg-muted/40') : 'bg-muted/40';
    return <div className={`rounded-md border p-3 text-sm ${tone}`} aria-live="polite">
        <p className="mb-1 font-medium">{type.leave_name} — {year}</p>
        {type.balance_rule === 'yearly' && type.total !== null && <><div className="grid grid-cols-4 gap-2 text-center"><span><b className="block text-lg">{type.total}</b>{translate("Total")}</span><span><b className="block text-lg">{type.used}</b>{translate("Used")}</span><span><b className="block text-lg">{type.pending}</b>{translate("Pending")}</span><span><b className="block text-lg">{type.remaining}</b>Left</span></div><p className="mt-2 text-xs text-muted-foreground">Pending requests are held against your balance until they are decided.</p></>}
        {type.balance_rule === 'per_event' && <p>{type.max_events !== null ? `Used ${type.used_events ?? 0} of ${type.max_events} time(s).` : 'No yearly balance; it is approved per event.'}{type.max_days !== null && type.max_days > 0 ? ` Up to ${type.max_days} day(s) each time.` : ''}</p>}
        {type.balance_rule !== 'yearly' && type.balance_rule !== 'per_event' && <p>No yearly balance for this type.{type.max_days !== null && type.max_days > 0 ? ` Up to ${type.max_days} day(s) each time.` : ''}</p>}
        {type.note && <p role="alert" className="mt-1 text-destructive">{type.note}</p>}
    </div>;
}

LeaveRequests.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
