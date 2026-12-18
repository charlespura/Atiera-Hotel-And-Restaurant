import { t as translate } from '@/lib/i18n';
import { RowAction, FlashMessage, DataTable } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Balance = { balance_id: number; employee_id: string; year: number; leave_name: string; total_days: number | string; used_days: number | string; remaining_days: number | string; carried_over: number | string; closed_at: string | null; canManage: boolean };
type Person = { name: string; department: string | null; rows: Balance[]; total: number; used: number; over: number };
type Props = { canManageBalance: boolean; people: Record<string, Person>; person: Person | null; open: string; sumTotal: number; sumUsed: number; thisYear: number; year: number };
const base = '/hr3/leave/employee-leave-balance';

export default function EmployeeLeaveBalances(props: Props) {
    const percent = props.sumTotal > 0 ? Math.round(props.sumUsed / props.sumTotal * 100) : 0;
    return <><Head title={props.person ? translate(":value1 · leave balances", { value1: props.person.name }) : translate("Staff leave balances")}/><div className="space-y-5">
        <header>{props.person ? <h2 className="hr-card-title" style={{ margin: 0 }}>{translate(":value1 · leave balances", { value1: props.person.name })}</h2> : <PageTitle title={translate("Staff leave balances")} fallback />}<p className="text-sm text-muted-foreground">{translate("Yearly leave credits, used days, and remaining balances.")}</p>{/* The module tabs are in main's tab row above the page (components/shell). */}</header>
        <FlashMessage />
        {props.person ? <><Link className="text-sm underline" href={`${base}?year=${props.year}`}>{translate("← Staff balances")}</Link><Card><CardHeader><CardTitle>{props.person.name}</CardTitle><p className="text-sm text-muted-foreground">{props.person.department || translate("No department")}  {translate("·")} {props.year}  {translate("·")} {format(props.person.used)}  {translate("of")} {format(props.person.total)}  {translate("days used")}</p></CardHeader><CardContent><DataTable label={translate("Records")} rows={props.person.rows} rowKey={(balance) => String(balance.balance_id)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Leave type"), cell: (balance) => <>{balance.leave_name}{Number(balance.carried_over) > 0 && <p className="text-xs font-normal text-muted-foreground">+{format(balance.carried_over)}  {translate("carried over")}</p>}{balance.closed_at && <span className="mt-1 inline-block rounded bg-muted px-2 py-0.5 text-xs">{translate("Closed")}</span>}</> },
    { label: translate("Total days"), cell: (balance) => balance.canManage && !balance.closed_at ? <UpdateBalance balance={balance} year={props.year} employee={props.open}/> : format(balance.total_days) },
    { label: translate("Used"), numeric: true, cell: (balance) => format(balance.used_days) },
    { label: translate("Remaining"), numeric: true, cell: (balance) => <><span className={`inline-block rounded px-2 py-1 ${Number(balance.remaining_days) <= 0 ? 'bg-destructive/10 text-destructive' : Number(balance.remaining_days) < 2 ? 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-100' : 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-100'}`}>{format(balance.remaining_days)}  {translate("day(s)")}</span></> },
    { label: translate("Actions"), cell: (balance) => balance.canManage && Number(balance.used_days) === 0 && !balance.closed_at && <DeleteBalance balance={balance} year={props.year} employee={props.open}/> },
]} /><p className="mt-3 text-xs text-muted-foreground">{translate("Carried-over days are included in the total. A total cannot go below days already used, and a closed year cannot change.")}</p></CardContent></Card></> : <>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"><Stat title={translate("Employees")} value={Object.keys(props.people).length} hint={`With a ${props.year} balance`}/><Stat title={translate("Days entitled")} value={format(props.sumTotal)} hint="Carried-over days included"/><Stat title={translate("Days used")} value={format(props.sumUsed)} hint={`${percent}% of entitlement`}/><Stat title={translate("Days remaining")} value={format(props.sumTotal - props.sumUsed)} hint="Still available to file"/></div>
            <Card><CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3"><CardTitle>{translate("Staff leave balances")}</CardTitle><label className="flex items-center gap-2 text-sm">{translate("Year")}<select className="hr-input" value={props.year} onChange={event => router.get(base, { year: event.target.value }, { preserveScroll: true })}>{Array.from({ length: 5 }, (_, index) => props.thisYear + 1 - index).map(year => <option key={year} value={year}>{year}</option>)}</select></label></CardHeader><CardContent><DataTable label={translate("Staff leave balances")} rows={Object.entries(props.people)} rowKey={([id]) => id} empty={translate("No leave balances for :value1.", { value1: props.year })} columns={[
    { label: translate("Employee"), cell: ([id, person]) => <><Link className="font-semibold underline" href={`${base}?year=${props.year}&employee=${encodeURIComponent(id)}`}>{person.name}</Link>{person.over > 0 && <span className="ml-2 rounded bg-destructive/10 px-2 py-1 text-xs text-destructive">{person.over}  {translate("overdrawn")}</span>}<p className="text-xs text-muted-foreground">{person.department || translate("No department")}</p></> },
    { label: translate("Leave types"), numeric: true, cell: ([, person]) => person.rows.length },
    { label: translate("Entitled"), numeric: true, cell: ([, person]) => format(person.total) },
    { label: translate("Used"), cell: ([, person]) => { const usedPercent = person.total > 0 ? Math.min(100, Math.round(person.used / person.total * 100)) : 0; return <div className="min-w-36">{format(person.used)} <span className="text-xs text-muted-foreground">{translate("of")} {format(person.total)}</span><div className="mt-1 h-1.5 overflow-hidden rounded bg-muted"><div className="h-full bg-primary" style={{ width: `${usedPercent}%` }}/></div></div>; } },
    { label: translate("Remaining"), numeric: true, cell: ([, person]) => { const left = person.total - person.used; return <span className={`rounded px-2 py-1 ${left <= 0 ? 'bg-destructive/10 text-destructive' : 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-100'}`}>{format(left)}  {translate("day(s)")}</span>; } },
]} />{props.canManageBalance && <Link href="/hr3/leave/leave-balance.php" className="ui-button ui-button-primary mt-4 inline-flex">{translate("+ Give a leave balance")}</Link>}</CardContent></Card>
        </>}
    </div></>;
}

function UpdateBalance({ balance, year, employee }: { balance: Balance; year: number; employee: string }) {
    const form = useForm({ action: 'update', balance_id: String(balance.balance_id), total_days: String(balance.total_days), year: String(year), employee });
    return <form className="flex flex-wrap items-center gap-1" onSubmit={(event: FormEvent) => { event.preventDefault(); form.post(base); }}><input type="hidden" name="year" value={year}/><input className="hr-input w-24" type="number" name="total_days" min={Number(balance.used_days)} max="999.99" step="0.01" required aria-label={translate("Total days for :value1", { value1: balance.leave_name })} value={form.data.total_days} onChange={event => form.setData('total_days', event.target.value)}/><Button size="sm" disabled={form.processing}>{translate("Save")}</Button>{Object.values(form.errors).map((error, i) => <span key={i} role="alert" className="text-xs text-destructive">{error}</span>)}</form>;
}

function DeleteBalance({ balance, year, employee }: { balance: Balance; year: number; employee: string }) {
    const form = useForm({ action: 'delete', balance_id: String(balance.balance_id), year: String(year), employee });
    return <form onSubmit={(event: FormEvent) => { event.preventDefault(); if (window.confirm(translate("Delete :value1 balance for :value2? No days have been used.", { value1: balance.leave_name, value2: year }))) form.post(base); }}><RowAction kind="delete" disabled={form.processing} /></form>;
}

function Stat({ title, value, hint }: { title: string; value: string | number; hint: string }) { return <Card><CardContent className="p-4"><p className="text-xs text-muted-foreground">{title}</p><p className="text-2xl font-semibold">{value}</p><p className="text-xs text-muted-foreground">{hint}</p></CardContent></Card>; }
function format(value: number | string): string { const number = Number(value) || 0; return number.toFixed(2).replace(/\.00$/, '').replace(/(\.\d)0$/, '$1'); }

EmployeeLeaveBalances.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
