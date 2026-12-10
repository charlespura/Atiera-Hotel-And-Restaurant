import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type Balance = { id: number; leave_name: string; total_days: number; used_days: number; remaining_days: number; carried_over: number; converted_days: number; pending_days: number; closed_at: string | null };
type Person = { employee_id: string; name: string };
type LeaveType = { leave_type_id: number; leave_name: string; gender: string; balance_rule: string };
type Props = { year: number; thisYear: number; balances: Balance[]; canManageBalance: boolean; canStartClose: boolean; people: Person[]; leaveTypes: LeaveType[] };
const base = '/hr3/leave/leave-balance';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';

function Action({ action, year, label, confirm }: { action: string; year: number; label: string; confirm: string }) {
    const form = useForm({ action, year: String(year) });
    return <form onSubmit={(event) => { event.preventDefault(); if (window.confirm(confirm)) form.post(base); }}>
        <Button variant="outline" disabled={form.processing}>{label}</Button>
        {Object.values(form.errors).map((message, index) => <span key={index} role="alert" className="ml-2 text-xs text-destructive">{message}</span>)}
    </form>;
}

function Assign({ people, types, year, thisYear }: { people: Person[]; types: LeaveType[]; year: number; thisYear: number }) {
    const assignYear = Math.min(thisYear + 1, Math.max(thisYear - 1, year));
    const form = useForm({ action: 'assign', year: String(assignYear), employee_id: '', total_days: '', leave_type_ids: [] as string[] });
    const toggle = (id: string) => form.setData('leave_type_ids', form.data.leave_type_ids.includes(id) ? form.data.leave_type_ids.filter((item) => item !== id) : [...form.data.leave_type_ids, id]);
    return <Card><CardHeader><CardTitle>Assign yearly credits</CardTitle></CardHeader><CardContent><form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(base); }}>
        <label className="block space-y-1 text-sm"><span>Employee</span><select required className={control} value={form.data.employee_id} onChange={(event) => form.setData('employee_id', event.target.value)}><option value="">Choose an employee</option>{people.map((person) => <option key={person.employee_id} value={person.employee_id}>{person.name}</option>)}</select></label>
        <label className="block space-y-1 text-sm"><span>Leave year</span><select className={control} value={form.data.year} onChange={(event) => form.setData('year', event.target.value)}>{[year, year - 1, year + 1].sort((a, b) => b - a).map((value) => <option key={value} value={value}>{value}</option>)}</select></label>
        <label className="block space-y-1 text-sm"><span>Total days for each selected type</span><Input type="number" min="0" max="999.99" step="0.5" required value={form.data.total_days} onChange={(event) => form.setData('total_days', event.target.value)} /></label>
        <fieldset className="space-y-2"><legend className="mb-2 text-sm font-medium">Yearly leave types</legend>{types.filter((type) => type.balance_rule === 'yearly').map((type) => <label key={type.leave_type_id} className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.leave_type_ids.includes(String(type.leave_type_id))} onChange={() => toggle(String(type.leave_type_id))} />{type.leave_name}{type.gender !== 'Both' && <span className="text-muted-foreground">({type.gender})</span>}</label>)}{types.every((type) => type.balance_rule !== 'yearly') && <p className="text-sm text-muted-foreground">No yearly leave types are configured.</p>}</fieldset>
        <p className="text-xs text-muted-foreground">Closed years and totals below days already used are skipped. Gender restricted types are skipped when they do not match the employee.</p>
        {Object.values(form.errors).map((message, index) => <p key={index} role="alert" className="text-sm text-destructive">{message}</p>)}
        <Button disabled={form.processing || !form.data.employee_id || !form.data.total_days || form.data.leave_type_ids.length === 0}>Assign selected credits</Button>
    </form></CardContent></Card>;
}

export default function LeaveBalance(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string } }>().props.flash;
    const years = Array.from({ length: 5 }, (_, index) => props.thisYear - index);
    return <><Head title="Leave balance" /><main className="space-y-6 p-4 md:p-6">
        <header className="space-y-2"><h1 className="text-2xl font-semibold">Leave balance</h1><p className="text-sm text-muted-foreground">Your credits, used leave and remaining days for the selected year.</p><nav className="flex flex-wrap gap-4 text-sm"><Link className="underline" href="/hr3/leave/employee-leave-balance">Staff balances</Link><Link className="underline" href="/hr3/leave/assign-leave">Leave requests</Link><Link className="underline" href="/hr3/leave/leave-type">Leave types</Link></nav></header>
        {(flash?.success || flash?.danger) && <p role={flash?.danger ? 'alert' : 'status'} className="rounded border p-3 text-sm">{flash.success || flash.danger}</p>}
        <section className="flex flex-wrap items-end justify-between gap-4"><form method="get" action={base} className="flex items-end gap-2"><label className="space-y-1 text-sm"><span>Leave year</span><select name="year" defaultValue={props.year} className={control}>{years.map((year) => <option key={year} value={year}>{year}</option>)}</select></label><Button variant="outline">View</Button></form>
            {props.canStartClose && <div className="flex flex-wrap gap-2"><Action action="start_year" year={props.thisYear + 1} label={`Start ${props.thisYear + 1}`} confirm={`Create next year's yearly balances for active employees? Existing balances will stay unchanged.`} /><Action action="close_year" year={props.thisYear - 1} label={`Close ${props.thisYear - 1}`} confirm={`Close ${props.thisYear - 1}? Unused eligible days will carry forward and convertible leave will be recorded for cash conversion.`} /></div>}
        </section>
        <Card><CardHeader><CardTitle>{props.year} balances</CardTitle></CardHeader><CardContent><div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr className="border-b"><th className="p-2">Leave type</th><th className="p-2">Total</th><th className="p-2">Used</th><th className="p-2">Pending</th><th className="p-2">Remaining</th><th className="p-2">Year status</th></tr></thead><tbody>{props.balances.map((balance) => <tr key={balance.id} className="border-b"><td className="p-2 font-medium">{balance.leave_name}{Number(balance.carried_over) > 0 && <span className="block text-xs text-muted-foreground">Includes {format(balance.carried_over)} carried over</span>}{Number(balance.converted_days) > 0 && <span className="block text-xs text-muted-foreground">{format(balance.converted_days)} converted to cash</span>}</td><td className="p-2">{format(balance.total_days)}</td><td className="p-2">{format(balance.used_days)}</td><td className="p-2">{format(balance.pending_days)}</td><td className="p-2">{format(balance.remaining_days)}</td><td className="p-2">{balance.closed_at ? 'Closed' : 'Open'}</td></tr>)}</tbody></table>{props.balances.length === 0 && <p className="py-5 text-sm text-muted-foreground">No leave balances for this year.</p>}</div></CardContent></Card>
        {props.canManageBalance && <Assign people={props.people} types={props.leaveTypes} year={props.year} thisYear={props.thisYear} />}
    </main></>;
}

function format(value: number): string { return Number(value ?? 0).toFixed(2).replace(/\.00$/, '').replace(/(\.\d)0$/, '$1'); }
LeaveBalance.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
