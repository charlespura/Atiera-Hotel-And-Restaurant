import { t as translate } from '@/lib/i18n';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { DataTable, Details, Field, FlashMessage, FormErrors, Page, Panel, Select, StatusBadge, linkClass, selectClass } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { date, dateTime, money, qty, whole } from '@/lib/format';
import { nothing, paging } from '@/lib/paged';
import type { Paged } from '@/lib/paged';

type Option = { value: string; label: string; disabled?: boolean };
type Trip = {
    trip_id: string;
    trip_no: string;
    trip_type: string;
    purpose: string;
    pickup: string;
    destination: string;
    depart_at: string;
    return_at: string;
    status: string;
    plate_no: string | null;
    driver_name: string | null;
    requester: string | null;
};
type View = Trip & {
    passengers: number | string;
    vehicle_name: string | null;
    department_name: string | null;
    res_no: string | null;
    po_id: string | null;
    po_no: string | null;
    charge_amount: number | string;
    odometer_start: number | string | null;
    odometer_end: number | string | null;
    review_note: string | null;
};
type Detail = {
    fuel: { fuel_id: string; fuel_date: string; liters: number | string; amount: number | string; station: string | null }[];
    canAssign: boolean;
    canStart: boolean;
    canFinish: boolean;
    canCancel: boolean;
    odometer: number;
    vehicles: Option[];
    drivers: Option[];
    cashAccounts: { account_code: string; name: string }[];
};
type RequestForm = {
    types: string[];
    defaultType: string;
    canManageTypes: boolean;
    pickAnyDepartment: boolean;
    departments: { department_id: string; name: string }[];
    myDepartment: string | null;
    purchaseOrders: Option[];
    transferFee: number;
    reservation: { reservation_id: string; res_no: string; guest_name: string; arrival: string; passengers: number } | null;
    now: { date: string; depart: string; return: string };
};
type Props = {
    tabs: Record<string, string>;
    tab: string;
    view: View | null;
    detail: Detail | null;
    /** Not sent while one trip is open. */
    trips: Paged<Trip> | null;
    form: RequestForm | null;
    canRequest: boolean;
};

const base = '/log2/fleet/trips';
const weekdays = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const time = (value: string) => {
    const [, hh, mm] = value.match(/[ T](\d{2}):(\d{2})/) ?? [];
    const hour = Number(hh);
    return hh ? ((hour % 12) || 12) + ':' + mm + ' ' + (hour < 12 ? 'AM' : 'PM') : '';
};
const day = (value: string) => {
    const d = new Date(value.slice(0, 10) + 'T00:00:00');
    return weekdays[d.getDay()] + ', ' + date(value).replace(/, \d{4}$/, '');
};

function Assign({ view, detail }: { view: View; detail: Detail }) {
    const form = useForm({ vehicle_id: '', driver_id: '', note: '' });
    const send = (action: 'approve' | 'reject') => form.post(base + '/' + view.trip_id + '/' + action, { preserveScroll: true });

    return <Panel title={translate("Approve and assign")}>
        <form onSubmit={(e) => { e.preventDefault(); send('approve'); }} className="space-y-3">
            <FormErrors errors={form.errors} />
            <Field label={translate("Vehicle")}><Select blank={translate("Select vehicle…")} options={detail.vehicles} value={form.data.vehicle_id} onChange={(e) => form.setData('vehicle_id', e.target.value)} /></Field>
            <Field label={translate("Driver (HR3 shift and leave checked)")}>
                <select className={selectClass} value={form.data.driver_id} onChange={(e) => form.setData('driver_id', e.target.value)}>
                    <option value="">{translate("Select driver…")}</option>
                    {detail.drivers.map((d) => <option key={d.value} value={d.value} disabled={d.disabled}>{d.label}</option>)}
                </select>
            </Field>
            <Field label={translate("Note (needed to reject)")}><Input maxLength={255} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
            <div className="flex gap-2">
                <Button disabled={form.processing}>{translate("Approve")}</Button>
                <Button type="button" variant="secondary" disabled={form.processing} onClick={() => send('reject')}>{translate("Reject")}</Button>
            </div>
        </form>
    </Panel>;
}

function Start({ view, detail }: { view: View; detail: Detail }) {
    const form = useForm({ odometer_start: String(detail.odometer) });
    return <Panel title={translate("Start the trip")}>
        <form onSubmit={(e) => { e.preventDefault(); form.post(base + '/' + view.trip_id + '/start', { preserveScroll: true }); }} className="space-y-3">
            <FormErrors errors={form.errors} />
            <Field label={translate("Odometer now (km)")}><Input type="number" min="0" value={form.data.odometer_start} onChange={(e) => form.setData('odometer_start', e.target.value)} /></Field>
            <Button disabled={form.processing}>{translate("Start")}</Button>
        </form>
    </Panel>;
}

function Finish({ view, detail }: { view: View; detail: Detail }) {
    const form = useForm({
        odometer_end: '', liters: '', fuel_amount: '', station: '', receipt_no: '',
        paid_from: detail.cashAccounts.some((a) => a.account_code === '1020') ? '1020' : (detail.cashAccounts[0]?.account_code ?? ''),
    });
    return <Panel title={translate("Finish the trip")}>
        <form onSubmit={(e) => { e.preventDefault(); form.post(base + '/' + view.trip_id + '/finish', { preserveScroll: true }); }} className="space-y-3">
            <FormErrors errors={form.errors} />
            <Field label={translate("Odometer at the end (km)")}><Input type="number" required min={Number(view.odometer_start ?? 0)} value={form.data.odometer_end} onChange={(e) => form.setData('odometer_end', e.target.value)} /></Field>
            <h3 className="font-semibold">{translate("Fuel bought on this trip (optional)")}</h3>
            <div className="grid grid-cols-2 gap-3">
                <Field label={translate("Liters")}><Input type="number" min="0" step="0.01" value={form.data.liters} onChange={(e) => form.setData('liters', e.target.value)} /></Field>
                <Field label={translate("Amount")}><Input type="number" min="0" step="0.01" value={form.data.fuel_amount} onChange={(e) => form.setData('fuel_amount', e.target.value)} /></Field>
                <Field label={translate("Station")}><Input maxLength={120} value={form.data.station} onChange={(e) => form.setData('station', e.target.value)} /></Field>
                <Field label={translate("Receipt no.")}><Input maxLength={40} value={form.data.receipt_no} onChange={(e) => form.setData('receipt_no', e.target.value)} /></Field>
            </div>
            <Field label={translate("Paid from")}>
                <Select options={detail.cashAccounts.map((a) => ({ value: a.account_code, label: a.account_code + ' · ' + a.name }))} value={form.data.paid_from} onChange={(e) => form.setData('paid_from', e.target.value)} />
            </Field>
            <Button disabled={form.processing}>{translate("Finish trip")}</Button>
        </form>
    </Panel>;
}

function Cancel({ view }: { view: View }) {
    const form = useForm({ note: '' });
    return <form onSubmit={(e) => { e.preventDefault(); form.post(base + '/' + view.trip_id + '/cancel', { preserveScroll: true }); }} className="flex gap-2">
        <FormErrors errors={form.errors} />
        <Input maxLength={255} placeholder={translate("Reason")} aria-label={translate("Reason")} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
        <Button variant="destructive" disabled={form.processing}>{translate("Cancel trip")}</Button>
    </form>;
}

function TripView({ view, detail }: { view: View; detail: Detail }) {
    const km = view.odometer_end !== null ? Number(view.odometer_end) - Number(view.odometer_start) : null;
    const details: [string, ReactNode][] = [
        ['Purpose', view.purpose],
        ['Route', <>{view.pickup} → {view.destination}  {translate("·")} {Number(view.passengers)}  {translate("passenger(s)")}</>],
        ['When', <>{dateTime(view.depart_at)} → {dateTime(view.return_at)}</>],
        ['Requested by', <>{view.requester}{view.department_name ? ' · ' + view.department_name : ''}</>],
        ['Vehicle', <>{view.plate_no ? view.plate_no + ' · ' + view.vehicle_name : translate("Not assigned")}{view.driver_name ? ' · driver ' + view.driver_name : ''}</>],
    ];
    if (view.res_no) {
        details.push(['Guest', <>{view.res_no}  {translate("· transfer fee")} {money(view.charge_amount)}  {translate("(to the folio when completed)")}</>]);
    }
    if (view.po_no) {
        details.push(['Pick up for', <a className={linkClass} href={'/log1/logistics/orders.php?id=' + view.po_id}>{view.po_no}</a>]);
    }
    if (km !== null) {
        details.push(['Distance', <>{whole(km)}  {translate("km (")}{whole(view.odometer_start)} → {whole(view.odometer_end)})</>]);
    }
    if (view.review_note) {
        details.push(['Note', view.review_note]);
    }

    return <>
        <p><Link className={linkClass} href={base}>{translate("← Trips")}</Link></p>
        <div className="hr-split hr-split-form">
            <Panel title={<>{view.trip_no} <StatusBadge status={view.status} /> <small className="font-normal text-muted-foreground">{view.trip_type}</small></>}>
                <Details items={details} />
                {detail.fuel.map((f) => <div key={f.fuel_id} className="rounded-md border p-3 text-sm">
                    <strong>{translate("Fuel")} {qty(f.liters)}  {translate("L ·")} {money(f.amount)}</strong>
                    <div className="text-muted-foreground">{date(f.fuel_date)}  {translate("·")} {f.station ?? ''}</div>
                </div>)}
            </Panel>
            <div className="space-y-4">
                {detail.canAssign ? <Assign view={view} detail={detail} />
                    : detail.canStart ? <Start view={view} detail={detail} />
                        : detail.canFinish ? <Finish view={view} detail={detail} />
                            : <Panel title={translate("Status")}><p className="text-sm text-muted-foreground">{view.status}.</p></Panel>}
                {detail.canCancel && <Cancel view={view} />}
            </div>
        </div>
    </>;
}

function RequestTrip({ form: options }: { form: RequestForm }) {
    const res = options.reservation;
    const form = useForm({
        trip_type: options.defaultType,
        passengers: String(res ? res.passengers : 1),
        purpose: res ? 'Airport transfer for ' + res.guest_name + ' (' + res.res_no + ')' : '',
        pickup: res ? 'NAIA Terminal 3' : 'Hotel',
        destination: res ? 'Hotel' : '',
        depart_date: res?.arrival ?? options.now.date,
        depart_time: options.now.depart,
        return_date: res?.arrival ?? options.now.date,
        return_time: options.now.return,
        reservation_id: res?.reservation_id ?? '',
        charge_amount: String(options.transferFee),
        po_id: '',
        department_id: options.myDepartment ?? '',
    });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base, { preserveScroll: true, preserveState: true });
    }
    const set = (key: keyof typeof form.data) => (e: { target: { value: string } }) => form.setData(key, e.target.value);

    return <Panel title={translate("Request a vehicle")} actions={<Link className={linkClass + ' text-sm'} href={base}>{translate("Close")}</Link>}>
        <form onSubmit={submit} className="space-y-3">
            <FormErrors errors={form.errors} />
            <div className="grid grid-cols-2 gap-3">
                <Field label={<>{translate("Type")}{options.canManageTypes && <>  {translate("·")} <a className={linkClass} href="/log2/fleet/trip-types">{translate("Manage types")}</a></>}</>}>
                    <Select options={options.types} value={form.data.trip_type} onChange={set('trip_type')} />
                </Field>
                <Field label={translate("Passengers")}><Input type="number" min="1" max="60" value={form.data.passengers} onChange={set('passengers')} /></Field>
            </div>
            <Field label={translate("Purpose")}><Input required maxLength={255} value={form.data.purpose} onChange={set('purpose')} /></Field>
            <div className="grid grid-cols-2 gap-3">
                <Field label={translate("Pickup")}><Input required maxLength={160} value={form.data.pickup} onChange={set('pickup')} /></Field>
                <Field label={translate("Destination")}><Input required maxLength={160} value={form.data.destination} onChange={set('destination')} /></Field>
            </div>
            <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                <Field label={translate("Departure")}><Input type="date" required min={options.now.date} value={form.data.depart_date} onChange={set('depart_date')} /></Field>
                <Field label={translate("Time")}><Input type="time" required value={form.data.depart_time} onChange={set('depart_time')} /></Field>
                <Field label={translate("Back by")}><Input type="date" required value={form.data.return_date} onChange={set('return_date')} /></Field>
                <Field label={translate("Time")}><Input type="time" required value={form.data.return_time} onChange={set('return_time')} /></Field>
            </div>
            {res
                ? <Field label={translate("Transfer fee for the guest folio (VAT incl.)")}><Input type="number" min="0" step="0.01" value={form.data.charge_amount} onChange={set('charge_amount')} /></Field>
                : <Field label={translate("Supplier pickup for PO (optional)")}><Select blank={translate("Not a supplier pickup")} options={options.purchaseOrders} value={form.data.po_id} onChange={set('po_id')} /></Field>}
            {options.pickAnyDepartment && <Field label={translate("Department paying for fuel")}>
                <Select blank={translate("Select department…")} options={options.departments.map((d) => ({ value: d.department_id, label: d.name }))} value={form.data.department_id} onChange={set('department_id')} />
            </Field>}
            <Button disabled={form.processing}>{translate("Send request")}</Button>
        </form>
    </Panel>;
}

export default function Trips({ tabs, tab, view, detail, trips, form, canRequest }: Props) {
    const heading = 'Trips | ' + (view ? view.trip_no : (tabs[tab] ?? ''));

    return <AppLayout breadcrumbs={[{ title: translate("Trips"), href: base }]}>
        <Head title={heading} />
        <Page title={translate("Trips")}>
            {/* The module tabs are in main's tab row above the page (components/shell). */}
            <FlashMessage />
            {view && detail ? <TripView view={view} detail={detail} /> : <>
                {form && <RequestTrip form={form} />}
                <div className="hr-split hr-split-form">
                    <Panel title={translate("Trips")}>
                        {trips && <DataTable label={translate("Trips")} rows={trips.rows} rowKey={(t) => t.trip_id} empty={nothing(trips.q, translate("No trips here."))} server={paging(base, trips, { tab }, translate("Trip, route, person or plate"), ['trips'])} columns={[
                            { label: translate("Trip"), cell: (t) => <><Link className={linkClass} href={base + '?id=' + t.trip_id}><strong>{t.trip_no}</strong></Link><br /><small className="text-muted-foreground">{t.trip_type}  {translate("·")} {t.requester}</small></> },
                            { label: translate("When"), cell: (t) => <>{day(t.depart_at)}<br /><small className="text-muted-foreground">{time(t.depart_at)}–{time(t.return_at)}</small></> },
                            { label: translate("Route"), cell: (t) => <>{t.pickup} → {t.destination}<br /><small className="text-muted-foreground">{t.purpose}</small></> },
                            { label: translate("Vehicle and driver"), cell: (t) => <>{t.plate_no ?? '—'}{t.driver_name && <><br /><small className="text-muted-foreground">{t.driver_name}</small></>}</> },
                            { label: translate("Status"), cell: (t) => <StatusBadge status={t.status} /> },
                        ]} />}
                    </Panel>
                    <Panel title={translate("Vehicle trips")}>
                        <ol className="hr-timeline">
                            <li>{translate("Ask for a vehicle with the purpose, route and times.")}</li>
                            <li>{translate("The dispatcher assigns a vehicle and a licensed driver; you are notified.")}</li>
                            <li>{translate("The driver records the odometer at the start and end, and any fuel bought.")}</li>
                            <li>{translate("Guest transfers are added to the guest's room folio.")}</li>
                        </ol>
                        {canRequest && !form && <Button asChild><Link href={base + '?new=1'}>{translate("+ Request a vehicle")}</Link></Button>}
                    </Panel>
                </div>
            </>}
        </Page>
    </AppLayout>;
}
