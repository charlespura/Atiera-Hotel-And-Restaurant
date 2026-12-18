import { t as translate } from '@/lib/i18n';
import { DataTable, FlashMessage } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formText } from '@/lib/form-post';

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
        router.get(base, { tab, from: formText(data, 'from'), to: formText(data, 'to') });
    }

    return <form onSubmit={submit} className="flex flex-wrap items-end gap-3">
        <label className="grid gap-1 text-sm">{translate("From")}<Input type="date" name="from" defaultValue={from} /></label>
        <label className="grid gap-1 text-sm">{translate("To")}<Input type="date" name="to" defaultValue={to} /></label>
        <Button type="submit" variant="outline">{translate("Show")}</Button>
    </form>;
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
            <Stat label={translate("Transport cost")} value={money(report.totalCost)} detail={translate("Fuel and repair parts")} />
            <Stat label={translate("Distance")} value={whole(report.totalKm) + ' km'} />
            <Stat label={translate("Cost per km")} value={report.totalKm ? money(report.totalCost / report.totalKm) : '—'} />
            <Stat label={translate("Guest transfer revenue")} value={money(report.revenue)} detail={translate("Charged to room folios")} />
        </div>
        <Card>
            <CardHeader><CardTitle>{translate("Fleet")}</CardTitle></CardHeader>
            <CardContent className="space-y-4">
                <Period tab={tab} from={from} to={to} />
                <DataTable<VehicleCost>
                    label={translate("Cost per vehicle")}
                    rows={report.vehicles}
                    rowKey={(vehicle) => vehicle.vehicle_id}
                    empty={translate("No vehicles yet.")}
                    columns={[
                        { label: translate("Vehicle"), sort: (vehicle) => vehicle.plate_no, cell: (vehicle) => <><strong>{vehicle.plate_no}</strong> {vehicle.name}</> },
                        { label: translate("Trips"), numeric: true, cell: (vehicle) => vehicle.trips },
                        { label: 'km', numeric: true, sort: (vehicle) => vehicle.km, cell: (vehicle) => whole(vehicle.km) },
                        { label: translate("Fuel"), numeric: true, sort: (vehicle) => vehicle.fuel, cell: (vehicle) => <>{money(vehicle.fuel)}<br /><small className="text-muted-foreground">{qty(vehicle.liters)}  {translate("L")}</small></> },
                        { label: translate("km / L"), numeric: true, sort: (vehicle) => vehicle.liters > 0 ? vehicle.km / vehicle.liters : 0, cell: (vehicle) => vehicle.liters > 0 ? (vehicle.km / vehicle.liters).toFixed(1) : '—' },
                        { label: translate("Repairs"), numeric: true, sort: (vehicle) => vehicle.repairs, cell: (vehicle) => money(vehicle.repairs) },
                        { label: translate("Cost / km"), numeric: true, sort: (vehicle) => vehicle.km ? (vehicle.fuel + vehicle.repairs) / vehicle.km : 0, cell: (vehicle) => vehicle.km ? money((vehicle.fuel + vehicle.repairs) / vehicle.km) : '—' },
                    ]}
                />
                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <DataTable<Report['byDepartment'][number]>
                        label={translate("Fuel per department")}
                        rows={report.byDepartment}
                        rowKey={(row) => row.name ?? ''}
                        empty={translate("No fuel in this period.")}
                        columns={[
                            { label: translate("Department (fuel)"), cell: (row) => row.name ?? 'No department' },
                            { label: translate("Fill-ups"), numeric: true, cell: (row) => row.count },
                            { label: translate("Amount"), numeric: true, sort: (row) => row.amount, cell: (row) => money(row.amount) },
                        ]}
                    />
                    <DataTable<Report['byType'][number]>
                        label={translate("Trips per type")}
                        rows={report.byType}
                        rowKey={(row) => row.trip_type}
                        empty={translate("No completed trips.")}
                        columns={[
                            { label: translate("Trip type"), cell: (row) => row.trip_type },
                            { label: translate("Trips"), numeric: true, cell: (row) => row.count },
                            { label: 'km', numeric: true, sort: (row) => row.km, cell: (row) => whole(row.km) },
                        ]}
                    />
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
        <CardHeader><CardTitle>{translate("Record fuel")}</CardTitle></CardHeader>
        <CardContent>
            <form onSubmit={save} className="space-y-3">
                <Field label={translate("Vehicle")} error={form.errors.vehicle_id}>
                    <select className={selectClass} value={form.data.vehicle_id} onChange={(event) => form.setData('vehicle_id', event.target.value)} required>
                        <option value="">{translate("Select vehicle…")}</option>
                        {vehicles.map((vehicle) => <option key={vehicle.value} value={vehicle.value}>{vehicle.label}</option>)}
                    </select>
                </Field>
                <div className="grid grid-cols-2 gap-3">
                    <Field label={translate("Date")} error={form.errors.fuel_date}>
                        <Input type="date" max={today} value={form.data.fuel_date} onChange={(event) => form.setData('fuel_date', event.target.value)} />
                    </Field>
                    <Field label={translate("Odometer")} error={form.errors.odometer}>
                        <Input type="number" min="0" value={form.data.odometer} onChange={(event) => form.setData('odometer', event.target.value)} />
                    </Field>
                    <Field label={translate("Liters")} error={form.errors.liters}>
                        <Input type="number" min="0.01" step="0.01" value={form.data.liters} onChange={(event) => form.setData('liters', event.target.value)} required />
                    </Field>
                    <Field label={translate("Amount")} error={form.errors.amount}>
                        <Input type="number" min="0.01" step="0.01" value={form.data.amount} onChange={(event) => form.setData('amount', event.target.value)} required />
                    </Field>
                    <Field label={translate("Station")} error={form.errors.station}>
                        <Input maxLength={120} value={form.data.station} onChange={(event) => form.setData('station', event.target.value)} />
                    </Field>
                    <Field label={translate("Receipt no.")} error={form.errors.receipt_no}>
                        <Input maxLength={40} value={form.data.receipt_no} onChange={(event) => form.setData('receipt_no', event.target.value)} />
                    </Field>
                </div>
                <Field label={translate("Paid from")} error={form.errors.paid_from}>
                    <select className={selectClass} value={form.data.paid_from} onChange={(event) => form.setData('paid_from', event.target.value)}>
                        {cashAccounts.map((account) => <option key={account.account_code} value={account.account_code}>{account.account_code}  {translate("·")} {account.name}</option>)}
                    </select>
                </Field>
                <Field label={translate("Department (blank: the vehicle's)")} error={form.errors.department_id}>
                    <select className={selectClass} value={form.data.department_id} onChange={(event) => form.setData('department_id', event.target.value)}>
                        <option value="">—</option>
                        {departments.map((department) => <option key={department.department_id} value={department.department_id}>{department.name}</option>)}
                    </select>
                </Field>
                <Button disabled={form.processing}>{translate("Record fuel")}</Button>
            </form>
        </CardContent>
    </Card>;
}

function Fuel(props: Props) {
    const { logs, tab, from, to } = props;
    const liters = logs.reduce((sum, row) => sum + Number(row.liters), 0);
    const amount = logs.reduce((sum, row) => sum + Number(row.amount), 0);

    return <div className="hr-split hr-split-form">
        <Card className="min-w-0">
            <CardHeader><CardTitle>{translate("Fleet")}</CardTitle></CardHeader>
            <CardContent className="space-y-4">
                <Period tab={tab} from={from} to={to} />
                <DataTable<FuelRow>
                    label={translate("Fuel log")}
                    rows={logs}
                    rowKey={(row) => row.fuel_id}
                    empty={translate("No fuel in this period.")}
                    columns={[
                        { label: translate("Date"), sort: (row) => row.fuel_date, cell: (row) => date(row.fuel_date) },
                        { label: translate("Vehicle"), sort: (row) => row.plate_no, cell: (row) => <>{row.plate_no}{row.trip_no && <><br /><small className="text-muted-foreground">{row.trip_no}</small></>}</> },
                        { label: translate("Liters"), numeric: true, sort: (row) => Number(row.liters), cell: (row) => qty(row.liters) },
                        { label: translate("Amount"), numeric: true, sort: (row) => Number(row.amount), cell: (row) => <>{money(row.amount)}<br /><small className="text-muted-foreground">{[row.station, row.receipt_no].filter(Boolean).join(' ')}</small></> },
                        { label: translate("Charged to"), cell: (row) => row.department_name ?? '—' },
                    ]}
                    footer={<tr><th colSpan={2}>{translate("Total")}</th><td className="hr-num font-semibold tabular-nums">{qty(liters)}</td><td className="hr-num font-semibold tabular-nums">{money(amount)}</td><td /></tr>}
                />
            </CardContent>
        </Card>
        <FuelForm {...props} />
    </div>;
}

export default function FuelCosts(props: Props) {
    const { tabs, tab, report, from, to } = props;
    const title = tabs[tab] ?? 'Fuel & costs';

    return <AppLayout breadcrumbs={[{ title: translate("Fuel & costs"), href: base }]}>
        <Head title={'Fuel & Costs | ' + title} />
        <div className="space-y-4">
            <PageTitle title={translate("Fuel & costs")} fallback />
            {/* The module tabs are in main's tab row above the page (components/shell). */}
            <FlashMessage />
            {tab === 'costs' && report ? <Costs report={report} tab={tab} from={from} to={to} /> : <Fuel {...props} />}
        </div>
    </AppLayout>;
}
