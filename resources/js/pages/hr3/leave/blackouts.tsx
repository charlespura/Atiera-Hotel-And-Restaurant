import { t as translate } from '@/lib/i18n';
import { RowAction, FlashMessage, DataTable } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm } from '@inertiajs/react';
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
    const add = useForm({ action: 'add', name: '', start_date: '', end_date: '', department_id: '' });
    const exemptions = useForm({ action: 'exempt', exempt: props.types.filter(type => Number(type.ignores_blackout) === 1).map(type => String(type.leave_type_id)) });
    return <><Head title={translate("Leave blackout dates")}/><div className="space-y-6">
        <header><PageTitle title={translate("Leave blackout dates")} fallback /><p className="text-sm text-muted-foreground">{translate("Set peak dates when planned leave cannot be filed. Requests already filed remain in place, with a warning for approvers.")}</p><nav className="hr-actions text-sm"><Link className="hr-link" href="/hr3/leave/leave-type">{translate("Leave types")}</Link></nav></header>
        <FlashMessage />
        <div className="hr-split hr-split-form">
            <div className="space-y-5"><Card><CardHeader><CardTitle>{translate("Blackout dates")}</CardTitle><p className="text-sm text-muted-foreground">{translate("Recent dates and dates ending within the past 90 days.")}</p></CardHeader><CardContent><div className="ui-table-scroll overflow-x-auto"><DataTable label={translate("Blackout dates")} rows={props.rows} rowKey={(row) => String(row.blackout_id)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Name"), cell: (row) => <>{row.name}{row.end_date < new Date().toISOString().slice(0, 10) && <span className="ml-2 rounded bg-muted px-2 py-1 text-xs">{translate("Past")}</span>}</> },
    { label: translate("Dates"), cell: (row) => row.start_date === row.end_date ? row.start_date : `${row.start_date} – ${row.end_date}` },
    { label: translate("For"), cell: (row) => row.department_name || 'Everyone' },
    { label: translate("Actions"), cell: (row) => <><DeleteBlackout row={row}/></> },
]} />{props.rows.length === 0 && <p className="py-5 text-sm text-muted-foreground">{translate("No blackout dates. Add the hotel’s peak dates.")}</p>}</div></CardContent></Card>
                <Card><CardHeader><CardTitle>{translate("Leave types exempt from blackout dates")}</CardTitle><p className="text-sm text-muted-foreground">{translate("These types can still be filed during a blackout, such as sick leave.")}</p></CardHeader><CardContent><form onSubmit={(e: FormEvent) => { e.preventDefault(); exemptions.post(base); }} className="space-y-4"><div className="grid gap-3 sm:grid-cols-2">{props.types.map(type => <label key={type.leave_type_id} className="flex items-center gap-2 text-sm"><input type="checkbox" checked={exemptions.data.exempt.includes(String(type.leave_type_id))} onChange={event => exemptions.setData('exempt', event.target.checked ? [...exemptions.data.exempt, String(type.leave_type_id)] : exemptions.data.exempt.filter(id => id !== String(type.leave_type_id)))}/>{type.leave_name}</label>)}</div>{Object.values(exemptions.errors).map((message, i) => <p key={i} role="alert" className="text-sm text-destructive">{message}</p>)}<Button disabled={exemptions.processing}>{translate("Save exemptions")}</Button></form></CardContent></Card></div>
            <Card><CardHeader><CardTitle>{translate("Add a blackout")}</CardTitle><p className="text-sm text-muted-foreground">{translate("A blackout can cover at most 32 calendar days inclusive.")}</p></CardHeader><CardContent><form onSubmit={(e: FormEvent) => { e.preventDefault(); add.post(base); }} className="space-y-3"><label className={label}>{translate("Name")}<input required maxLength={120} className={control} placeholder={translate("Christmas and New Year peak")} value={add.data.name} onChange={e => add.setData('name', e.target.value)}/></label><label className={label}>{translate("From")}<input required type="date" className={control} value={add.data.start_date} onChange={e => add.setData('start_date', e.target.value)}/></label><label className={label}>{translate("To")}<input required type="date" className={control} value={add.data.end_date} onChange={e => add.setData('end_date', e.target.value)}/></label><label className={label}>{translate("For")}<select className={control} value={add.data.department_id} onChange={e => add.setData('department_id', e.target.value)}><option value="">{translate("Everyone")}</option>{props.departments.map(department => <option key={department.department_id} value={department.department_id}>{department.name}</option>)}</select></label>{Object.values(add.errors).map((message, i) => <p key={i} role="alert" className="text-sm text-destructive">{message}</p>)}<Button disabled={add.processing}>{translate("Add blackout")}</Button></form></CardContent></Card>
        </div>
    </div></>;
}

function DeleteBlackout({ row }: { row: Row }) {
    const form = useForm({ action: 'delete', blackout_id: String(row.blackout_id) });
    return <form onSubmit={event => { event.preventDefault(); if (window.confirm(translate("Remove blackout “:value1”?", { value1: row.name }))) form.post(base); }}><RowAction kind="delete" label={translate("Remove blackout")} type="submit" disabled={form.processing} /></form>;
}

LeaveBlackouts.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
