import { t as translate } from '@/lib/i18n';
import { RowAction, DataTable } from '@/components/erp';
import { Head, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Flag = boolean | number;

type Outlet = { outlet_id: string; name: string };
type TableRow = { table_id: string; name: string; seats: number; is_active: Flag };
type BookingRow = {
    booking_id: string;
    booking_no: string;
    guest_name: string;
    phone: string | null;
    email: string | null;
    party_size: number;
    reserved_at: string;
    table_id: string | null;
    table_name: string | null;
    notes: string | null;
    status: string;
};

type Props = {
    tabs: Record<string, string>;
    tab: string;
    day: string;
    outlets: Outlet[];
    outletId: string;
    tables: TableRow[];
    activeTables: TableRow[];
    bookings: BookingRow[];
    requests: BookingRow[];
};

const base = '/core2/restaurant/tables';
const selectClass = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const muted = 'text-sm text-muted-foreground';

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return (
        <label className="grid gap-1 text-sm font-medium">
            {label}
            {children}
            <InputError message={error} />
        </label>
    );
}

function BookingActions({ b, activeTables }: { b: BookingRow; activeTables: TableRow[] }) {
    const [tableId, setTableId] = useState(b.table_id ?? '');

    if (b.status !== 'Booked') {
        return <Badge variant="outline">{b.status}</Badge>;
    }

    return (
        <div className="flex flex-wrap items-center gap-2">
            <select
                aria-label={translate("Table")}
                className="hr-input h-8 text-xs"
                value={tableId}
                onChange={(e) => setTableId(e.target.value)}
            >
                <option value="">{translate("Select table…")}</option>
                {activeTables.map((t) => (
                    <option key={t.table_id} value={t.table_id}>
                        {t.name}  {translate("·")} {t.seats}  {translate("seats")}</option>
                ))}
            </select>
            <Button size="sm" onClick={() => router.post(`${base}/${b.booking_id}/seat`, { table_id: tableId })}>
                {translate("Seat")}</Button>
            <Button
                size="sm"
                variant="outline"
                onClick={() => router.post(`${base}/${b.booking_id}/close`, { status: 'No-show' })}
            >
                {translate("No-show")}</Button>
            <Button
                size="sm"
                variant="destructive"
                onClick={() => router.post(`${base}/${b.booking_id}/close`, { status: 'Cancelled' })}
            >
                {translate("Cancel")}</Button>
        </div>
    );
}

function RequestActions({ r, activeTables }: { r: BookingRow; activeTables: TableRow[] }) {
    const [tableId, setTableId] = useState('');
    const [note, setNote] = useState('');

    return (
        <div className="flex flex-wrap items-center gap-2">
                    <select
                        aria-label={translate("Table")}
                        className="hr-input h-8 text-xs"
                        value={tableId}
                        onChange={(e) => setTableId(e.target.value)}
                    >
                        <option value="">{translate("Any table")}</option>
                        {activeTables.map((t) => (
                            <option key={t.table_id} value={t.table_id}>
                                {t.name}  {translate("·")} {t.seats}  {translate("seats")}</option>
                        ))}
                    </select>
                    <Button size="sm" onClick={() => router.post(`${base}/${r.booking_id}/confirm`, { table_id: tableId })}>
                        {translate("Confirm")}</Button>
                    <Input
                        className="h-8 w-40"
                        maxLength={255}
                        placeholder={translate("Decline note")}
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                    />
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => router.post(`${base}/${r.booking_id}/decline`, { note })}
                    >
                        {translate("Decline")}</Button>
                </div>
    );
}

export default function Tables({ tabs, tab, day, outlets, outletId, tables, activeTables, bookings, requests }: Props) {
    const newForm = useForm({
        outlet_id: outletId,
        day,
        time: '18:00',
        guest_name: '',
        party_size: '2',
        table_id: '',
        phone: '',
        notes: '',
    });

    const tableForm = useForm({
        outlet_id: outletId,
        table_id: '',
        name: '',
        seats: '4',
        is_active: true,
    });

    return (
        <AppLayout>
            <Head title={translate("Tables | :value1", { value1: tabs[tab] ?? 'Tables' })} />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    {/* The module tabs are in main's tab row above the page (components/shell). */}
                    <div className="flex flex-wrap items-center gap-2">
                        <select
                            aria-label={translate("Outlet")}
                            className="hr-input h-9"
                            value={outletId}
                            onChange={(e) => router.get(base, { outlet: e.target.value, day, tab })}
                        >
                            {outlets.map((o) => (
                                <option key={o.outlet_id} value={o.outlet_id}>
                                    {o.name}
                                </option>
                            ))}
                        </select>
                        <Input
                            type="date"
                            className="w-auto"
                            value={day}
                            onChange={(e) => router.get(base, { outlet: outletId, day: e.target.value, tab })}
                        />
                    </div>
                </div>

                {tab === 'new' ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>{translate("New table booking")}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                className="max-w-lg space-y-3"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    newForm.post(base);
                                }}
                            >
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Field label={translate("Guest name")} error={newForm.errors.guest_name}>
                                        <Input
                                            required
                                            maxLength={120}
                                            value={newForm.data.guest_name}
                                            onChange={(e) => newForm.setData('guest_name', e.target.value)}
                                        />
                                    </Field>
                                    <Field label={translate("Phone")} error={newForm.errors.phone}>
                                        <Input
                                            maxLength={40}
                                            value={newForm.data.phone}
                                            onChange={(e) => newForm.setData('phone', e.target.value)}
                                        />
                                    </Field>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-3">
                                    <Field label={translate("Time")} error={newForm.errors.time}>
                                        <Input
                                            type="time"
                                            required
                                            value={newForm.data.time}
                                            onChange={(e) => newForm.setData('time', e.target.value)}
                                        />
                                    </Field>
                                    <Field label={translate("Party size")} error={newForm.errors.party_size}>
                                        <Input
                                            type="number"
                                            min={1}
                                            max={60}
                                            value={newForm.data.party_size}
                                            onChange={(e) => newForm.setData('party_size', e.target.value)}
                                        />
                                    </Field>
                                    <Field label={translate("Table")} error={newForm.errors.table_id}>
                                        <select
                                            className={selectClass}
                                            value={newForm.data.table_id}
                                            onChange={(e) => newForm.setData('table_id', e.target.value)}
                                        >
                                            <option value="">{translate("Any table")}</option>
                                            {activeTables.map((t) => (
                                                <option key={t.table_id} value={t.table_id}>
                                                    {t.name}  {translate("·")} {t.seats}  {translate("seats")}</option>
                                            ))}
                                        </select>
                                    </Field>
                                </div>
                                <Field label={translate("Notes")} error={newForm.errors.notes}>
                                    <Input maxLength={255} value={newForm.data.notes} onChange={(e) => newForm.setData('notes', e.target.value)} />
                                </Field>
                                <Button type="submit" disabled={newForm.processing}>
                                    {translate("Book table")}</Button>
                            </form>
                        </CardContent>
                    </Card>
                ) : tab === 'setup' ? (
                    <div className="hr-split hr-split-form">
                        <Card>
                            <CardHeader>
                                <CardTitle>{translate("Tables")}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <DataTable label={translate("Tables")} rows={tables} rowKey={(t) => String(t.table_id)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Table"), cell: (t) => <><strong>{t.name}</strong></> },
    { label: translate("Seats"), cell: (t) => t.seats },
    { label: translate("Status"), cell: (t) => <><Badge variant={t.is_active ? 'default' : 'outline'}>
                                                            {t.is_active ? translate("Active") : translate("Inactive")}
                                                        </Badge></> },
    { label: translate("Actions"), cell: (t) => <><RowAction kind="edit"
                                                            onClick={() =>
                                                                tableForm.setData({
                                                                    outlet_id: outletId,
                                                                    table_id: t.table_id,
                                                                    name: t.name,
                                                                    seats: String(t.seats),
                                                                    is_active: Boolean(t.is_active),
                                                                })
                                                            } /></> },
]} />
                            </CardContent>
                        </Card>
                        <Card className="h-fit">
                            <CardHeader>
                                <CardTitle>{tableForm.data.table_id ? translate("Edit table") : translate("Add table")}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <form
                                    className="space-y-3"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        tableForm.post(`${base}/setup`, { onSuccess: () => tableForm.reset('table_id', 'name') });
                                    }}
                                >
                                    <Field label={translate("Table name")} error={tableForm.errors.name}>
                                        <Input
                                            required
                                            maxLength={20}
                                            value={tableForm.data.name}
                                            onChange={(e) => tableForm.setData('name', e.target.value)}
                                        />
                                    </Field>
                                    <Field label={translate("Seats")} error={tableForm.errors.seats}>
                                        <Input
                                            type="number"
                                            min={1}
                                            max={30}
                                            value={tableForm.data.seats}
                                            onChange={(e) => tableForm.setData('seats', e.target.value)}
                                        />
                                    </Field>
                                    <label className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={tableForm.data.is_active}
                                            onChange={(e) => tableForm.setData('is_active', e.target.checked)}
                                        />
                                        {translate("Active")}</label>
                                    <Button type="submit" disabled={tableForm.processing}>
                                        {translate("Save table")}</Button>
                                </form>
                            </CardContent>
                        </Card>
                    </div>
                ) : tab === 'requests' ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>{translate("Online requests")}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <DataTable<BookingRow>
                                label={translate("Online table requests")}
                                rows={requests}
                                rowKey={(r) => r.booking_id}
                                empty={translate("No online table requests waiting.")}
                                columns={[
                                    { label: translate("Request"), sort: (r) => r.reserved_at, cell: (r) => <><strong>{r.booking_no}</strong><div className={muted}>{r.reserved_at}</div></> },
                                    { label: translate("Guest"), sort: (r) => r.guest_name, cell: (r) => <>{r.guest_name} ({r.party_size})<div className={muted}>{[r.phone, r.email].filter(Boolean).join(' ')}</div></> },
                                    { label: translate("Notes"), cell: (r) => r.notes ?? '—' },
                                    { label: translate("Action"), cell: (r) => <RequestActions r={r} activeTables={activeTables} /> },
                                ]}
                            />
                        </CardContent>
                    </Card>
                ) : (
                    <Card>
                        <CardHeader>
                            <CardTitle>{translate("Bookings for")} {day}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <DataTable label={translate("Online requests")} rows={bookings} rowKey={(b) => String(b.booking_id)} empty={translate("No bookings for this day.")} columns={[
    { label: translate("Ref"), cell: (b) => <><strong>{b.booking_no}</strong></> },
    { label: translate("Guest"), cell: (b) => <>{b.guest_name} ({b.party_size})
                                                    {b.phone && <div className={muted}>{b.phone}</div>}</> },
    { label: translate("Time"), cell: (b) => b.reserved_at },
    { label: translate("Table"), cell: (b) => b.table_name ?? 'Any' },
    { label: translate("Status / Action"), cell: (b) => <><BookingActions b={b} activeTables={activeTables} /></> },
]} />
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
