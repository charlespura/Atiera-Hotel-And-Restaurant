import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Tab = 'fuel' | 'costs';
type Amount = number | string;
type FuelRow = {
    fuel_id: string;
    fuel_date: string;
    liters: Amount;
    amount: Amount;
    station: string | null;
    receipt_no: string | null;
    plate_no: string;
    department_name: string | null;
    trip_no: string | null;
};
type VehicleCost = { vehicle_id: string; plate_no: string; name: string; trips: number; km: number; liters: number; fuel: number; repairs: number };
type Report = {
    vehicles: VehicleCost[];
    byDepartment: { name: string | null; count: number; amount: number }[];
    byType: { trip_type: string; count: number; km: number }[];
    revenue: number;
    totalCost: number;
    totalKm: number;
};
type Props = {
    tabs: Partial<Record<Tab, string>>;
    tab: Tab;
    from: string;
    to: string;
    today: string;
    report: Report | null;
    logs: FuelRow[];
    vehicles: { value: string; label: string }[];
    cashAccounts: { account_code: string; name: string }[];
    departments: { department_id: string; name: string }[];
};

const base = '/log2/fleet/costs';
const selectClass = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const currency = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
const money = (amount: Amount) => currency.format(Number(amount));
const qty = (amount: Amount) => new Intl.NumberFormat('en-US', { maximumFractionDigits: 3 }).format(Number(amount));
const whole = (amount: Amount) => new Intl.NumberFormat('en-US').format(Number(amount));
const date = (value: string) => new Date(value + 'T00:00:00').toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' });

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return <label className="grid gap-1.5 text-sm font-medium">
        <span>{label}</span>{children}<InputError message={error} />
    </label>;
}

function Period({ tab, from, to }: Pick<Props, 'tab' | 'from' | 'to'>) {
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        router.get(base, { tab, from: String(data.get('from') ?? ''), to: String(data.get('to') ?? '') });
    }

    return <form onSubmit={submit} className="flex flex-wrap items-end gap-3">
        <label className="grid gap-1 text-sm">From<Input type="date" name="from" defaultValue={from} /></label>
        <label className="grid gap-1 text-sm">To<Input type="date" name="to" defaultValue={to} /></label>
        <Button type="submit" variant="outline">Show</Button>
    </form>;
}

function Table({ label, head, children, footer }: { label: string; head: ReactNode; children: ReactNode; footer?: ReactNode }) {
    return <div className="overflow-x-auto rounded-lg border">
        <table aria-label={label} className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2 [&_tbody_tr]:border-b [&_tbody_tr:last-child]:border-0">
            <thead className="border-b bg-muted/40">{head}</thead>
            <tbody>{children}</tbody>
            {footer && <tfoot className="border-t">{footer}</tfoot>}
        </table>
    </div>;
}

function Empty({ columns, children }: { columns: number; children: ReactNode }) {
    return <tr><td colSpan={columns} className="text-muted-foreground">{children}</td></tr>;
}

function Stat({ label, value, detail }: { label: string; value: string; detail?: string }) {
    return <Card className="gap-2 py-4">
        <CardHeader><CardTitle className="text-sm text-muted-foreground">{label}</CardTitle></CardHeader>
        <CardContent>
            <p className="text-lg font-semibold tabular-nums">{value}</p>
            {detail && <p className="text-sm text-muted-foreground">{detail}</p>}
        </CardContent>
    </Card>;
}

function Costs({ report, tab, from, to }: { report: Report } & Pick<Props, 'tab' | 'from' | 'to'>) {
    return <>
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <Stat label="Transport cost" value={money(report.totalCost)} detail="Fuel and repair parts" />
            <Stat label="Distance" value={whole(report.totalKm) + ' km'} />
            <Stat label="Cost per km" value={report.totalKm ? money(report.totalCost / report.totalKm) : '—'} />
            <Stat label="Guest transfer revenue" value={money(report.revenue)} detail="Charged to room folios" />
        </div>
        <Card>
            <CardHeader><CardTitle>Fleet</CardTitle></CardHeader>
            <CardContent className="space-y-4">
                <Period tab={tab} from={from} to={to} />
                <Table label="Cost per vehicle" head={<tr>
                    <th>Vehicle</th><th className="text-right">Trips</th><th className="text-right">km</th><th className="text-right">Fuel</th>
                    <th className="text-right">km / L</th><th className="text-right">Repairs</th><th className="text-right">Cost / km</th>
                </tr>}>
                    {report.vehicles.map((vehicle) => <tr key={vehicle.vehicle_id}>
                        <td><strong>{vehicle.plate_no}</strong> {vehicle.name}</td>
                        <td className="text-right tabular-nums">{vehicle.trips}</td>
                        <td className="text-right tabular-nums">{whole(vehicle.km)}</td>
                        <td className="text-right tabular-nums">{money(vehicle.fuel)}<br /><small className="text-muted-foreground">{qty(vehicle.liters)} L</small></td>
                        <td className="text-right tabular-nums">{vehicle.liters > 0 ? (vehicle.km / vehicle.liters).toFixed(1) : '—'}</td>
                        <td className="text-right tabular-nums">{money(vehicle.repairs)}</td>
                        <td className="text-right tabular-nums">{vehicle.km ? money((vehicle.fuel + vehicle.repairs) / vehicle.km) : '—'}</td>
                    </tr>)}
                    {report.vehicles.length === 0 && <Empty columns={7}>No vehicles yet.</Empty>}
                </Table>
                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <Table label="Fuel per department" head={<tr><th>Department (fuel)</th><th className="text-right">Fill-ups</th><th className="text-right">Amount</th></tr>}>
                        {report.byDepartment.map((row) => <tr key={row.name ?? ''}>
                            <td>{row.name ?? 'No department'}</td><td className="text-right tabular-nums">{row.count}</td><td className="text-right tabular-nums">{money(row.amount)}</td>
                        </tr>)}
                        {report.byDepartment.length === 0 && <Empty columns={3}>No fuel in this period.</Empty>}
                    </Table>
                    <Table label="Trips per type" head={<tr><th>Trip type</th><th className="text-right">Trips</th><th className="text-right">km</th></tr>}>
                        {report.byType.map((row) => <tr key={row.trip_type}>
                            <td>{row.trip_type}</td><td className="text-right tabular-nums">{row.count}</td><td className="text-right tabular-nums">{whole(row.km)}</td>
                        </tr>)}
                        {report.byType.length === 0 && <Empty columns={3}>No completed trips.</Empty>}
                    </Table>
                </div>
            </CardContent>
        </Card>
    </>;
}

function FuelForm({ today, vehicles, cashAccounts, departments }: Pick<Props, 'today' | 'vehicles' | 'cashAccounts' | 'departments'>) {
    const form = useForm({
        vehicle_id: '',
        fuel_date: today,
        odometer: '',
        liters: '',
        amount: '',
        station: '',
        receipt_no: '',
        paid_from: cashAccounts.some((account) => account.account_code === '1020') ? '1020' : (cashAccounts[0]?.account_code ?? ''),
        department_id: '',
    });

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base, { preserveScroll: true, onSuccess: () => form.reset('vehicle_id', 'odometer', 'liters', 'amount', 'station', 'receipt_no', 'department_id') });
    }

    return <Card>
        <CardHeader><CardTitle>Record fuel</CardTitle></CardHeader>
        <CardContent>
            <form onSubmit={save} className="space-y-3">
                <Field label="Vehicle" error={form.errors.vehicle_id}>
                    <select className={selectClass} value={form.data.vehicle_id} onChange={(event) => form.setData('vehicle_id', event.target.value)} required>
                        <option value="">Select vehicle…</option>
                        {vehicles.map((vehicle) => <option key={vehicle.value} value={vehicle.value}>{vehicle.label}</option>)}
                    </select>
                </Field>
                <div className="grid grid-cols-2 gap-3">
                    <Field label="Date" error={form.errors.fuel_date}>
                        <Input type="date" max={today} value={form.data.fuel_date} onChange={(event) => form.setData('fuel_date', event.target.value)} />
                    </Field>
                    <Field label="Odometer" error={form.errors.odometer}>
                        <Input type="number" min="0" value={form.data.odometer} onChange={(event) => form.setData('odometer', event.target.value)} />
                    </Field>
                    <Field label="Liters" error={form.errors.liters}>
                        <Input type="number" min="0.01" step="0.01" value={form.data.liters} onChange={(event) => form.setData('liters', event.target.value)} required />
                    </Field>
                    <Field label="Amount" error={form.errors.amount}>
                        <Input type="number" min="0.01" step="0.01" value={form.data.amount} onChange={(event) => form.setData('amount', event.target.value)} required />
                    </Field>
                    <Field label="Station" error={form.errors.station}>
                        <Input maxLength={120} value={form.data.station} onChange={(event) => form.setData('station', event.target.value)} />
                    </Field>
                    <Field label="Receipt no." error={form.errors.receipt_no}>
                        <Input maxLength={40} value={form.data.receipt_no} onChange={(event) => form.setData('receipt_no', event.target.value)} />
                    </Field>
                </div>
                <Field label="Paid from" error={form.errors.paid_from}>
                    <select className={selectClass} value={form.data.paid_from} onChange={(event) => form.setData('paid_from', event.target.value)}>
                        {cashAccounts.map((account) => <option key={account.account_code} value={account.account_code}>{account.account_code} · {account.name}</option>)}
                    </select>
                </Field>
                <Field label="Department (blank: the vehicle's)" error={form.errors.department_id}>
                    <select className={selectClass} value={form.data.department_id} onChange={(event) => form.setData('department_id', event.target.value)}>
                        <option value="">—</option>
                        {departments.map((department) => <option key={department.department_id} value={department.department_id}>{department.name}</option>)}
                    </select>
                </Field>
                <Button disabled={form.processing}>Record fuel</Button>
            </form>
        </CardContent>
    </Card>;
}

function Fuel(props: Props) {
    const { logs, tab, from, to } = props;
    const liters = logs.reduce((sum, row) => sum + Number(row.liters), 0);
    const amount = logs.reduce((sum, row) => sum + Number(row.amount), 0);

    return <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_360px]">
        <Card className="min-w-0">
            <CardHeader><CardTitle>Fleet</CardTitle></CardHeader>
            <CardContent className="space-y-4">
                <Period tab={tab} from={from} to={to} />
                <Table label="Fuel log" head={<tr><th>Date</th><th>Vehicle</th><th className="text-right">Liters</th><th className="text-right">Amount</th><th>Charged to</th></tr>}
                    footer={<tr><th colSpan={2}>Total</th><td className="text-right font-semibold tabular-nums">{qty(liters)}</td><td className="text-right font-semibold tabular-nums">{money(amount)}</td><td /></tr>}>
                    {logs.map((row) => <tr key={row.fuel_id}>
                        <td>{date(row.fuel_date)}</td>
                        <td>{row.plate_no}{row.trip_no && <><br /><small className="text-muted-foreground">{row.trip_no}</small></>}</td>
                        <td className="text-right tabular-nums">{qty(row.liters)}</td>
                        <td className="text-right tabular-nums">{money(row.amount)}<br /><small className="text-muted-foreground">{[row.station, row.receipt_no].filter(Boolean).join(' ')}</small></td>
                        <td>{row.department_name ?? '—'}</td>
                    </tr>)}
                    {logs.length === 0 && <Empty columns={5}>No fuel in this period.</Empty>}
                </Table>
            </CardContent>
        </Card>
        <FuelForm {...props} />
    </div>;
}

export default function FuelCosts(props: Props) {
    const { tabs, tab, report, from, to } = props;
    const { flash } = usePage<{ flash: { success?: string; info?: string; danger?: string } }>().props;
    const title = tabs[tab] ?? 'Fuel & costs';

    return <AppLayout breadcrumbs={[{ title: 'Fuel & costs', href: base }]}>
        <Head title={'Fuel & Costs | ' + title} />
        <div className="space-y-4 p-4 md:p-6">
            <h1 className="text-2xl font-semibold">Fuel &amp; costs</h1>
            {Object.keys(tabs).length > 1 && <nav className="flex flex-wrap gap-2" aria-label="Fuel and costs">
                {(Object.entries(tabs) as [Tab, string][]).map(([key, label]) => <Button key={key} asChild size="sm" variant={key === tab ? 'default' : 'outline'}>
                    <Link href={base + '?' + new URLSearchParams({ tab: key, from, to })} aria-current={key === tab ? 'page' : undefined}>{label}</Link>
                </Button>)}
            </nav>}
            {(flash?.success || flash?.info || flash?.danger) && <p role={flash.danger ? 'alert' : 'status'} className={flash.danger ? 'text-destructive' : 'text-sm'}>
                {flash.danger || flash.success || flash.info}
            </p>}
            {tab === 'costs' && report ? <Costs report={report} tab={tab} from={from} to={to} /> : <Fuel {...props} />}
        </div>
    </AppLayout>;
}
