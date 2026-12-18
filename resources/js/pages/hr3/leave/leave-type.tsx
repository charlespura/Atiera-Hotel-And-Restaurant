import { t as translate } from '@/lib/i18n';
import { RowAction, FlashMessage, DataTable } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type LeaveType = { leave_type_id: number; leave_name: string; description: string | null; max_days_per_year: number | null; gender: string; is_paid: number;
    balance_rule: string; count_rule: string; min_service_months: number; max_events: number | null; carry_over_max: number; convertible: number;
    attachment_after_days: number | null; notice_days: number };
type Props = { types: LeaveType[]; canManage: boolean; editing: LeaveType | Record<string, never> | null;
    balanceRules: Record<string, string>; countRules: Record<string, string> };
const base = '/hr3/leave/leave-type';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';
const empty: Omit<LeaveType, 'leave_type_id'> = { leave_name: '', description: '', max_days_per_year: null, gender: 'Both', is_paid: 1,
    balance_rule: 'yearly', count_rule: 'work_days', min_service_months: 0, max_events: null, carry_over_max: 0, convertible: 0, attachment_after_days: null, notice_days: 0 };

function LeaveTypeForm({ props }: { props: Props }) {
    const current = { ...empty, ...props.editing } as LeaveType;
    const form = useForm({ action: 'save', leave_type_id: String(current.leave_type_id ?? ''), leave_name: current.leave_name,
        description: current.description ?? '', max_days_per_year: current.max_days_per_year == null ? '' : String(current.max_days_per_year),
        gender: current.gender, is_paid: String(current.is_paid), balance_rule: current.balance_rule, count_rule: current.count_rule,
        min_service_months: String(current.min_service_months), max_events: current.max_events == null ? '' : String(current.max_events),
        carry_over_max: String(current.carry_over_max), attachment_after_days: current.attachment_after_days == null ? '' : String(current.attachment_after_days),
        notice_days: String(current.notice_days), convertible: current.convertible ? '1' : '' });
    const label = 'block space-y-1 text-sm';
    return <Card><CardHeader><CardTitle>{props.editing ? (current.leave_type_id ? `Edit ${current.leave_name}` : 'New leave type') : translate("How leave types work")}</CardTitle></CardHeader><CardContent>
        {props.editing ? <form className="space-y-3" onSubmit={(event) => { event.preventDefault(); form.post(base); }}>
            <label className={label}><span>{translate("Leave name")}</span><Input required maxLength={100} value={form.data.leave_name} onChange={(event) => form.setData('leave_name', event.target.value)} /></label>
            <label className={label}><span>{translate("Days per year, or each time for per-event leave; 0 = no limit")}</span><Input type="number" min="0" step="1" value={form.data.max_days_per_year} onChange={(event) => form.setData('max_days_per_year', event.target.value)} /></label>
            <label className={label}><span>{translate("For")}</span><select className={control} value={form.data.gender} onChange={(event) => form.setData('gender', event.target.value)}><option value="Both">{translate("Everyone")}</option><option value="Male">{translate("Male employees")}</option><option value="Female">{translate("Female employees")}</option></select></label>
            <label className={label}><span>{translate("Paid")}</span><select className={control} value={form.data.is_paid} onChange={(event) => form.setData('is_paid', event.target.value)}><option value="1">{translate("Yes (paid)")}</option><option value="0">{translate("No (unpaid)")}</option></select></label>
            <label className={label}><span>{translate("Balance")}</span><select className={control} value={form.data.balance_rule} onChange={(event) => form.setData('balance_rule', event.target.value)}>{Object.entries(props.balanceRules).map(([key, title]) => <option key={key} value={key}>{title}</option>)}</select></label>
            <label className={label}><span>{translate("Count")}</span><select className={control} value={form.data.count_rule} onChange={(event) => form.setData('count_rule', event.target.value)}>{Object.entries(props.countRules).map(([key, title]) => <option key={key} value={key}>{title}</option>)}</select></label>
            <label className={label}><span>{translate("Months of service needed")}</span><Input type="number" min="0" step="1" value={form.data.min_service_months} onChange={(event) => form.setData('min_service_months', event.target.value)} /></label>
            <label className={label}><span>{translate("Most times per employee")}</span><Input type="number" min="0" step="1" placeholder={translate("No limit")} value={form.data.max_events} onChange={(event) => form.setData('max_events', event.target.value)} /></label>
            <label className={label}><span>{translate("Carry over up to (days)")}</span><Input type="number" min="0" step="0.5" value={form.data.carry_over_max} onChange={(event) => form.setData('carry_over_max', event.target.value)} /></label>
            <label className={label}><span>{translate("Attachment above (days)")}</span><Input type="number" min="0" step="0.5" placeholder={translate("Never")} value={form.data.attachment_after_days} onChange={(event) => form.setData('attachment_after_days', event.target.value)} /></label>
            <label className={label}><span>{translate("File ahead (days)")}</span><Input type="number" min="0" step="1" value={form.data.notice_days} onChange={(event) => form.setData('notice_days', event.target.value)} /></label>
            <label className={label}><span>{translate("Description")}</span><textarea className={control} rows={2} maxLength={1000} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} /></label>
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.convertible === '1'} onChange={(event) => form.setData('convertible', event.target.checked ? '1' : '')} />{translate("Unused days paid in cash at year end (SIL)")}</label>
            {Object.values(form.errors).map((message, index) => <p key={index} role="alert" className="text-sm text-destructive">{message}</p>)}
            <div className="flex gap-3"><Button disabled={form.processing}>{translate("Save leave type")}</Button><Link className="self-center text-sm underline" href={base}>{translate("Close")}</Link></div>
        </form> : <><ol className="hr-timeline"><li><strong>{translate("Yearly")}</strong>  {translate("types need a balance HR gives each year.")}</li><li><strong>{translate("Each time")}</strong>  {translate("types allow up to their days on every request.")}</li><li><strong>{translate("None")}</strong>  {translate("needs no balance, such as leave without pay.")}</li><li>{translate("Blackout dates are configured separately.")}</li></ol>{props.canManage && <Link className="ui-button ui-button-primary mt-5 inline-flex" href={base + '?edit=new'}>{translate("+ New leave type")}</Link>}</>}
    </CardContent></Card>;
}

function DeleteType({ id, name }: { id: number; name: string }) {
    const form = useForm({ action: 'delete', leave_type_id: String(id) });
    return <form onSubmit={(event) => { event.preventDefault(); if (window.confirm(translate("Delete :value1? A type with requests or used balances is kept for the record.", { value1: name }))) form.post(base); }}><RowAction kind="delete" disabled={form.processing} /></form>;
}

export default function LeaveTypes(props: Props) {
    return <><Head title={translate("Leave types")} /><div className="space-y-6">
        <header><PageTitle title={translate("Leave types")} fallback /><p className="text-sm text-muted-foreground">{translate("Rules for balances, eligibility, attachments and leave requests.")}</p><Link className="text-sm underline" href="/hr3/leave/assign-leave">{translate("Leave requests")}</Link></header>
        <FlashMessage />
        <div className="hr-split hr-split-form"><Card><CardHeader><CardTitle>{translate("Leave types")}</CardTitle><p className="text-sm text-muted-foreground">{props.canManage ? translate("Select a name to change its rules.") : translate("Only HR changes leave types.")}</p></CardHeader><CardContent><div className="ui-table-scroll overflow-x-auto"><DataTable label={translate("Leave types")} rows={props.types} rowKey={(type) => String(type.leave_type_id)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Leave type"), cell: (type) => <>{props.canManage ? <Link className="font-semibold underline" href={`${base}?edit=${type.leave_type_id}`}>{type.leave_name}</Link> : <strong>{type.leave_name}</strong>}{type.description && <p className="text-muted-foreground">{type.description}</p>}</> },
    { label: translate("Days"), cell: (type) => type.max_days_per_year && type.max_days_per_year > 0 ? type.max_days_per_year : '—' },
    { label: translate("Balance"), cell: (type) => ({ yearly: 'Yearly', per_event: 'Each time', none: 'None' } as Record<string, string>)[type.balance_rule] ?? type.balance_rule },
    { label: translate("Rules"), cell: (type) => rulesText(type) },
    { label: translate("For"), cell: (type) => type.gender === 'Both' ? 'Everyone' : type.gender },
    { label: translate("Paid"), cell: (type) => type.is_paid ? 'Paid' : 'Unpaid' },
    ...(props.canManage ? [{ label: translate("Actions"), cell: (type: NonNullable<typeof props.types>[number]) => <><DeleteType id={type.leave_type_id} name={type.leave_name} /></> }] : []),
]} />{props.types.length === 0 && <p className="py-4 text-sm text-muted-foreground">{translate("No leave types yet.")}</p>}</div></CardContent></Card>
            {props.canManage && <LeaveTypeForm props={props} />}
        </div>
    </div></>;
}

function rulesText(type: LeaveType): string {
    const parts = [type.count_rule === 'calendar_days' ? 'Calendar days' : 'Work days'];
    if (type.min_service_months > 0) parts.push(`${type.min_service_months} months of service`);
    if (type.max_events !== null) parts.push(`up to ${type.max_events} times`);
    if (type.carry_over_max > 0) parts.push(`carry over ${formatNumber(type.carry_over_max)}`);
    if (type.attachment_after_days !== null) parts.push(type.attachment_after_days > 0 ? `attachment above ${formatNumber(type.attachment_after_days)} day(s)` : 'attachment needed');
    if (type.notice_days > 0) parts.push(`file ${type.notice_days} days ahead`);
    if (type.convertible) parts.push('cash at year end');
    return parts.join(' · ');
}
// MariaDB sends decimal columns as strings ("5.00"), so convert before formatting.
function formatNumber(value: number | string): string { return Number(value).toFixed(2).replace(/\.00$/, '').replace(/(\.\d)0$/, '$1'); }
LeaveTypes.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
