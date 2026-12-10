import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Row = { blackout_id: number; name: string; start_date: string; end_date: string; department_id: string | null; department_name: string | null };
type Department = { department_id: string; name: string };
type LeaveType = { leave_type_id: number; leave_name: string; ignores_blackout: number };
type Props = { rows: Row[]; departments: Department[]; types: LeaveType[] };
const base = '/hr3/leave/blackouts';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';
const label = 'grid gap-1 text-sm font-medium';

export default function LeaveBlackouts(props: Props) {
    const flash = usePage<{ flash?: { success?: string; info?: string; danger?: string } }>().props.flash;
    const add = useForm({ action: 'add', name: '', start_date: '', end_date: '', department_id: '' });
    const exemptions = useForm({ action: 'exempt', exempt: props.types.filter(type => Number(type.ignores_blackout) === 1).map(type => String(type.leave_type_id)) });
    return <><Head title="Leave blackout dates"/><main className="space-y-6 p-4 md:p-6">
        <header><h1 className="text-2xl font-semibold">Leave blackout dates</h1><p className="text-sm text-muted-foreground">Set peak dates when planned leave cannot be filed. Requests already filed remain in place, with a warning for approvers.</p><nav className="flex gap-4 text-sm"><Link className="underline" href="/hr3/leave/assign-leave">Leave requests</Link><Link className="underline" href="/hr3/leave/leave-type">Leave types</Link></nav></header>
        {(flash?.success || flash?.info || flash?.danger) && <p role={flash?.danger ? 'alert' : 'status'} className="rounded border p-3 text-sm">{flash.success || flash.info || flash.danger}</p>}
        <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
            <div className="space-y-5"><Card><CardHeader><CardTitle>Blackout dates</CardTitle><p className="text-sm text-muted-foreground">Recent dates and dates ending within the past 90 days.</p></CardHeader><CardContent><div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr className="border-b"><th className="p-2">Name</th><th className="p-2">Dates</th><th className="p-2">For</th><th className="p-2"/></tr></thead><tbody>{props.rows.map(row => <tr key={row.blackout_id} className="border-b"><td className="p-2 font-medium">{row.name}{row.end_date < new Date().toISOString().slice(0, 10) && <span className="ml-2 rounded bg-muted px-2 py-1 text-xs">Past</span>}</td><td className="p-2">{row.start_date === row.end_date ? row.start_date : `${row.start_date} – ${row.end_date}`}</td><td className="p-2">{row.department_name || 'Everyone'}</td><td className="p-2"><DeleteBlackout row={row}/></td></tr>)}</tbody></table>{props.rows.length === 0 && <p className="py-5 text-sm text-muted-foreground">No blackout dates. Add the hotel’s peak dates.</p>}</div></CardContent></Card>
                <Card><CardHeader><CardTitle>Leave types exempt from blackout dates</CardTitle><p className="text-sm text-muted-foreground">These types can still be filed during a blackout, such as sick leave.</p></CardHeader><CardContent><form onSubmit={(e: FormEvent) => { e.preventDefault(); exemptions.post(base); }} className="space-y-4"><div className="grid gap-3 sm:grid-cols-2">{props.types.map(type => <label key={type.leave_type_id} className="flex items-center gap-2 text-sm"><input type="checkbox" checked={exemptions.data.exempt.includes(String(type.leave_type_id))} onChange={event => exemptions.setData('exempt', event.target.checked ? [...exemptions.data.exempt, String(type.leave_type_id)] : exemptions.data.exempt.filter(id => id !== String(type.leave_type_id)))}/>{type.leave_name}</label>)}</div>{Object.values(exemptions.errors).map((message, i) => <p key={i} role="alert" className="text-sm text-destructive">{message}</p>)}<Button disabled={exemptions.processing}>Save exemptions</Button></form></CardContent></Card></div>
            <Card><CardHeader><CardTitle>Add a blackout</CardTitle><p className="text-sm text-muted-foreground">A blackout can cover at most 32 calendar days inclusive.</p></CardHeader><CardContent><form onSubmit={(e: FormEvent) => { e.preventDefault(); add.post(base); }} className="space-y-3"><label className={label}>Name<input required maxLength={120} className={control} placeholder="Christmas and New Year peak" value={add.data.name} onChange={e => add.setData('name', e.target.value)}/></label><label className={label}>From<input required type="date" className={control} value={add.data.start_date} onChange={e => add.setData('start_date', e.target.value)}/></label><label className={label}>To<input required type="date" className={control} value={add.data.end_date} onChange={e => add.setData('end_date', e.target.value)}/></label><label className={label}>For<select className={control} value={add.data.department_id} onChange={e => add.setData('department_id', e.target.value)}><option value="">Everyone</option>{props.departments.map(department => <option key={department.department_id} value={department.department_id}>{department.name}</option>)}</select></label>{Object.values(add.errors).map((message, i) => <p key={i} role="alert" className="text-sm text-destructive">{message}</p>)}<Button disabled={add.processing}>Add blackout</Button></form></CardContent></Card>
        </div>
    </main></>;
}

function DeleteBlackout({ row }: { row: Row }) {
    const form = useForm({ action: 'delete', blackout_id: String(row.blackout_id) });
    return <form onSubmit={event => { event.preventDefault(); if (window.confirm(`Remove blackout “${row.name}”?`)) form.post(base); }}><Button type="submit" size="sm" variant="destructive" disabled={form.processing}>Remove</Button></form>;
}

LeaveBlackouts.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
