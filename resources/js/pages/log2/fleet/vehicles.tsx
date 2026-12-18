import { t as translate } from '@/lib/i18n';
import { EmployeePicker } from '@/components/erp/employee-picker';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { DataTable, Details, Field, FlashMessage, Notice, Page, Panel, Select, StatusBadge, linkClass } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { date, money, qty, whole } from '@/lib/format';

type Vehicle = {
    vehicle_id: string;
    plate_no: string;
    name: string;
    type: string;
    seats: number | string;
    fuel_type: string;
    odometer: number | string;
    or_cr_expiry: string | null;
    insurance_expiry: string | null;
    department_id: string | null;
    asset_id: string | null;
    notes: string | null;
    status: string;
    upcoming?: number | string;
};
type Driver = {
    employee_id: string;
    name: string;
    license_no: string;
    license_type: string;
    license_expiry: string;
    is_active: number | string;
    trips: number | string;
    km: number | string;
};
type Order = { wo_id: string; wo_no: string; issue: string; status: string; parts_cost: string | number };
type Option = { value: string; label: string };
type Props = {
    tabs: Record<string, string>;
    tab: 'vehicles' | 'drivers';
    today: string;
    expiring: { what: string; name: string; date: string }[];
    view: Vehicle | null;
    detail: { fuelLiters: number; fuelAmount: number; orders: Order[] } | null;
    vehicles: Vehicle[];
    drivers: Driver[];
    vehicleTypes: string[];
    fuelTypes: string[];
    canManageTypes: boolean;
    departments: { department_id: string; name: string }[];
    assets: Option[];
    employees: Option[];
};

const base = '/log2/fleet/vehicles';
const shown = (status: string) => status === 'Available' ? 'Active' : status;
const expired = (value: string | null, today: string) => !!value && value < today;

function VehicleList({ vehicles, today }: Pick<Props, 'vehicles' | 'today'>) {
    return <DataTable label={translate("Vehicles")} rows={vehicles} rowKey={(v) => v.vehicle_id} empty={translate("No vehicles yet.")} columns={[
        {
            label: translate("Vehicle"), cell: (v) => <>
                <Link className={linkClass} href={base + '?id=' + v.vehicle_id}><strong>{v.plate_no}</strong> {v.name}</Link><br />
                <small className="text-muted-foreground">{v.type}  {translate("·")} {Number(v.seats)}  {translate("seats ·")} {Number(v.upcoming ?? 0)}  {translate("upcoming trip(s)")}</small>
            </>,
        },
        { label: translate("Status"), cell: (v) => <StatusBadge status={shown(v.status)} /> },
        { label: translate("Odometer"), numeric: true, cell: (v) => whole(v.odometer) },
        { label: translate("Registration"), cell: (v) => <>{date(v.or_cr_expiry)} {expired(v.or_cr_expiry, today) && <StatusBadge status="Expired" />}</> },
        { label: translate("Insurance"), cell: (v) => <>{date(v.insurance_expiry)} {expired(v.insurance_expiry, today) && <StatusBadge status="Expired" />}</> },
    ]} />;
}

function MaintenanceForm({ vehicle }: { vehicle: Vehicle }) {
    const form = useForm({ vehicle_id: vehicle.vehicle_id, issue: '', type: 'Repair', priority: 'Medium' });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/maintenance', { preserveScroll: true, onSuccess: () => form.reset('issue') });
    }

    return <form onSubmit={submit} className="space-y-3">
        <div className="grid gap-3 sm:grid-cols-[1fr_140px_140px]">
            <Field label={translate("Send to maintenance")} error={form.errors.issue}>
                <Input maxLength={500} placeholder={translate("Change oil, check brakes, aircon not cold…")} value={form.data.issue} onChange={(e) => form.setData('issue', e.target.value)} />
            </Field>
            <Field label={translate("Kind")}><Select options={[{value: "Repair", label: translate("Repair", undefined, 'status')}, {value: "Preventive", label: translate("Preventive", undefined, 'status')}]} value={form.data.type} onChange={(e) => form.setData('type', e.target.value)} /></Field>
            <Field label={translate("Priority")}><Select options={[{value: "Low", label: translate("Low", undefined, 'status')}, {value: "Medium", label: translate("Medium", undefined, 'status')}, {value: "High", label: translate("High", undefined, 'status')}, {value: "Urgent", label: translate("Urgent", undefined, 'status')}]} value={form.data.priority} onChange={(e) => form.setData('priority', e.target.value)} /></Field>
        </div>
        <Button variant="secondary" disabled={form.processing}>{translate("Create work order")}</Button>
    </form>;
}

function VehicleView({ view, detail }: { view: Vehicle; detail: NonNullable<Props['detail']> }) {
    return <>
        <p><Link className={linkClass} href={base}>{translate("← All vehicles")}</Link></p>
        <h2 className="text-lg font-semibold">{view.plate_no}  {translate("·")} {view.name} <StatusBadge status={shown(view.status)} /></h2>
        <Details items={[
            ['Type', <>{view.type}  {translate("·")} {Number(view.seats)}  {translate("seats ·")} {view.fuel_type}</>],
            ['Odometer', whole(view.odometer) + ' km'],
            ['Registration', <>{translate("LTO until")} {date(view.or_cr_expiry)}  {translate("· insurance until")} {date(view.insurance_expiry)}</>],
            ['Fuel, last 30 days', <>{qty(detail.fuelLiters)}  {translate("L ·")} {money(detail.fuelAmount)}</>],
            ...(view.notes ? [['Notes', view.notes] as [string, string]] : []),
        ]} />
        <h3 className="font-semibold">{translate("Repairs (LOG1 work orders)")}</h3>
        <div className="space-y-2">
            {detail.orders.map((order) => <div key={order.wo_id} className="rounded-md border p-3 text-sm">
                <strong><a className={linkClass} href={'/log1/logistics/assets.php?tab=maintenance&id=' + order.wo_id}>{order.wo_no}</a> <StatusBadge status={order.status} /></strong>
                <div className="text-muted-foreground">{order.issue}  {translate("· parts")} {money(order.parts_cost)}</div>
            </div>)}
            {detail.orders.length === 0 && <p className="text-sm text-muted-foreground">{translate("No repairs yet.")}</p>}
        </div>
        {view.status !== 'On trip' && <MaintenanceForm key={view.vehicle_id} vehicle={view} />}
    </>;
}

function VehicleForm({ view, vehicleTypes, fuelTypes, canManageTypes, departments, assets }: Props) {
    const v = view;
    const form = useForm({
        vehicle_id: v?.vehicle_id ?? '',
        plate_no: v?.plate_no ?? '',
        name: v?.name ?? '',
        type: v?.type ?? (vehicleTypes.includes('Van') ? 'Van' : vehicleTypes[0] ?? ''),
        seats: String(v?.seats ?? '12'),
        fuel_type: v?.fuel_type ?? (fuelTypes.includes('Diesel') ? 'Diesel' : fuelTypes[0] ?? ''),
        odometer: String(v?.odometer ?? '0'),
        or_cr_expiry: v?.or_cr_expiry ?? '',
        insurance_expiry: v?.insurance_expiry ?? '',
        department_id: v?.department_id ?? '',
        asset_id: v?.asset_id ?? '',
        status: v ? (v.status === 'On trip' ? 'Available' : v.status) : '',
        notes: v?.notes ?? '',
    });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    const manage = (href: string) => canManageTypes
        ? <>  {translate("·")} <a className={linkClass} href={href}>{translate("Manage types")}</a></>
        : null;

    return <Panel title={v ? 'Edit ' + v.plate_no : translate("Register a vehicle")}>
        <form onSubmit={submit} className="space-y-3">
            <div className="grid grid-cols-2 gap-3">
                <Field label={translate("Plate no.")} error={form.errors.plate_no}>
                    <Input required maxLength={15} placeholder={translate("NAB 1234")} value={form.data.plate_no} onChange={(e) => form.setData('plate_no', e.target.value)} />
                </Field>
                <Field label={translate("Name")} error={form.errors.name}>
                    <Input required maxLength={120} placeholder={translate("Toyota Hiace")} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                </Field>
            </div>
            <div className="grid grid-cols-3 gap-3">
                <Field label={<>{translate("Type")}{manage('/log2/fleet/vehicle-types')}</>}><Select options={vehicleTypes} value={form.data.type} onChange={(e) => form.setData('type', e.target.value)} /></Field>
                <Field label={translate("Seats")} error={form.errors.seats}><Input type="number" min="1" max="60" value={form.data.seats} onChange={(e) => form.setData('seats', e.target.value)} /></Field>
                <Field label={<>{translate("Fuel")}{manage('/log2/fleet/fuel-types')}</>}><Select options={fuelTypes} value={form.data.fuel_type} onChange={(e) => form.setData('fuel_type', e.target.value)} /></Field>
            </div>
            <Field label={translate("Odometer (km)")} error={form.errors.odometer}><Input type="number" min="0" value={form.data.odometer} onChange={(e) => form.setData('odometer', e.target.value)} /></Field>
            <div className="grid grid-cols-2 gap-3">
                <Field label={translate("LTO registration until")}><Input type="date" value={form.data.or_cr_expiry} onChange={(e) => form.setData('or_cr_expiry', e.target.value)} /></Field>
                <Field label={translate("Insurance until")}><Input type="date" value={form.data.insurance_expiry} onChange={(e) => form.setData('insurance_expiry', e.target.value)} /></Field>
            </div>
            <Field label={translate("Department (pays fuel when none is given)")}>
                <Select blank={translate("Select department…")} options={departments.map((d) => ({ value: d.department_id, label: d.name }))} value={form.data.department_id} onChange={(e) => form.setData('department_id', e.target.value)} />
            </Field>
            <Field label={translate("LOG1 asset")}><Select blank={translate("Not linked")} options={assets} value={form.data.asset_id} onChange={(e) => form.setData('asset_id', e.target.value)} /></Field>
            {v && <Field label={translate("Status")}><Select options={[{value: "Available", label: translate("Available", undefined, 'status')}, {value: "Under maintenance", label: translate("Under maintenance", undefined, 'status')}, {value: "Out of service", label: translate("Out of service", undefined, 'status')}]} value={form.data.status} onChange={(e) => form.setData('status', e.target.value)} /></Field>}
            <Field label={translate("Notes")}><Input maxLength={500} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} /></Field>
            <div className="flex flex-wrap items-center gap-3">
                <Button disabled={form.processing}>{translate("Save vehicle")}</Button>
                {v && <Link className={linkClass} href={base}>{translate("New vehicle instead")}</Link>}
            </div>
        </form>
    </Panel>;
}

function DriverForm({ employees }: Pick<Props, 'employees'>) {
    const form = useForm({ employee_id: '', license_no: '', license_type: 'Professional', license_expiry: '', is_active: '1', notes: '' });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/drivers', { preserveScroll: true, onSuccess: () => form.reset() });
    }

    return <Panel title={translate("Register a driver")}>
        <form onSubmit={submit} className="space-y-3">
            <Field label={translate("Employee")} error={form.errors.employee_id}>
                <EmployeePicker required options={employees} value={form.data.employee_id} onChange={(id) => form.setData('employee_id', id)} />
            </Field>
            <div className="grid grid-cols-2 gap-3">
                <Field label={translate("License no.")} error={form.errors.license_no}><Input required maxLength={30} value={form.data.license_no} onChange={(e) => form.setData('license_no', e.target.value)} /></Field>
                <Field label={translate("Type")}><Select options={[{value: "Professional", label: translate("Professional", undefined, 'status')}, {value: "Non-professional", label: translate("Non-professional", undefined, 'status')}]} value={form.data.license_type} onChange={(e) => form.setData('license_type', e.target.value)} /></Field>
            </div>
            <Field label={translate("License expiry")} error={form.errors.license_expiry}><Input type="date" required value={form.data.license_expiry} onChange={(e) => form.setData('license_expiry', e.target.value)} /></Field>
            <Field label={translate("Status")}><Select options={[{ value: '1', label: translate("Active") }, { value: '0', label: translate("Inactive") }]} value={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.value)} /></Field>
            <Field label={translate("Notes")}><Input maxLength={255} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} /></Field>
            <Button disabled={form.processing}>{translate("Save driver")}</Button>
        </form>
    </Panel>;
}

export default function Vehicles(props: Props) {
    const { tabs, tab, today, expiring, view, detail, vehicles, drivers } = props;

    return <AppLayout breadcrumbs={[{ title: translate("Vehicles & drivers"), href: base }]}>
        <Head title={'Vehicles & Drivers | ' + tabs[tab]} />
        <Page title={translate("Vehicles & drivers")}>
            {/* The module tabs are in main's tab row above the page (components/shell). */}
            <FlashMessage />
            {expiring.length > 0 && <Notice><strong>{translate("Renew soon:")}</strong> {expiring.map((e) => e.what + ' of ' + e.name + (e.date < today ? ' expired ' : ' expires ') + date(e.date)).join(' · ')}</Notice>}
            <div className="hr-split hr-split-form">
                <Panel title={translate("Fleet")}>
                    {tab === 'drivers'
                        ? <DataTable label={translate("Drivers")} rows={drivers} rowKey={(d) => d.employee_id} empty={translate("No drivers yet.")} columns={[
                            { label: translate("Driver"), cell: (d) => <><strong>{d.name}</strong> {Number(d.is_active) ? null : <StatusBadge status="Inactive" />}</> },
                            { label: translate("License"), cell: (d) => <>{d.license_no}<br /><small className="text-muted-foreground">{d.license_type}</small></> },
                            { label: translate("Expires"), cell: (d) => <>{date(d.license_expiry)} {d.license_expiry < today && <StatusBadge status="Expired" />}</> },
                            { label: translate("Trips"), numeric: true, cell: (d) => Number(d.trips) },
                            { label: 'km', numeric: true, cell: (d) => whole(d.km) },
                        ]} />
                        : view && detail ? <VehicleView view={view} detail={detail} /> : <VehicleList vehicles={vehicles} today={today} />}
                </Panel>
                {tab === 'drivers' ? <DriverForm employees={props.employees} /> : <VehicleForm key={view?.vehicle_id ?? 'new'} {...props} />}
            </div>
        </Page>
    </AppLayout>;
}
