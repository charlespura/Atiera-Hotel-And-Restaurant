import { Head, Link, router, useForm } from '@inertiajs/react';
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
                aria-label="Table"
                className="h-8 rounded-md border bg-background px-2 text-xs"
                value={tableId}
                onChange={(e) => setTableId(e.target.value)}
            >
                <option value="">Select table…</option>
                {activeTables.map((t) => (
                    <option key={t.table_id} value={t.table_id}>
                        {t.name} · {t.seats} seats
                    </option>
                ))}
            </select>
            <Button size="sm" onClick={() => router.post(`${base}/${b.booking_id}/seat`, { table_id: tableId })}>
                Seat
            </Button>
            <Button
                size="sm"
                variant="outline"
                onClick={() => router.post(`${base}/${b.booking_id}/close`, { status: 'No-show' })}
            >
                No-show
            </Button>
            <Button
                size="sm"
                variant="destructive"
                onClick={() => router.post(`${base}/${b.booking_id}/close`, { status: 'Cancelled' })}
            >
                Cancel
            </Button>
        </div>
    );
}

function RequestRow({ r, activeTables }: { r: BookingRow; activeTables: TableRow[] }) {
    const [tableId, setTableId] = useState('');
    const [note, setNote] = useState('');

    return (
        <tr className="border-b last:border-0">
            <td>
                <strong>{r.booking_no}</strong>
                <div className={muted}>{r.reserved_at}</div>
            </td>
            <td>
                {r.guest_name} ({r.party_size})
                <div className={muted}>{[r.phone, r.email].filter(Boolean).join(' ')}</div>
            </td>
            <td>{r.notes ?? '—'}</td>
            <td>
                <div className="flex flex-wrap items-center gap-2">
                    <select
                        aria-label="Table"
                        className="h-8 rounded-md border bg-background px-2 text-xs"
                        value={tableId}
                        onChange={(e) => setTableId(e.target.value)}
                    >
                        <option value="">Any table</option>
                        {activeTables.map((t) => (
                            <option key={t.table_id} value={t.table_id}>
                                {t.name} · {t.seats} seats
                            </option>
                        ))}
                    </select>
                    <Button size="sm" onClick={() => router.post(`${base}/${r.booking_id}/confirm`, { table_id: tableId })}>
                        Confirm
                    </Button>
                    <Input
                        className="h-8 w-40"
                        maxLength={255}
                        placeholder="Decline note"
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                    />
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => router.post(`${base}/${r.booking_id}/decline`, { note })}
                    >
                        Decline
                    </Button>
                </div>
            </td>
        </tr>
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
            <Head title={`Tables | ${tabs[tab] ?? 'Tables'}`} />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap gap-2">
                        {Object.entries(tabs).map(([key, label]) => (
                            <Button key={key} asChild size="sm" variant={tab === key ? 'default' : 'outline'}>
                                <Link href={`${base}?outlet=${encodeURIComponent(outletId)}&day=${encodeURIComponent(day)}&tab=${encodeURIComponent(key)}`}>
                                    {label}
                                </Link>
                            </Button>
                        ))}
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <select
                            aria-label="Outlet"
                            className="h-9 rounded-md border bg-background px-3 text-sm"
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
                            <CardTitle>New table booking</CardTitle>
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
                                    <Field label="Guest name" error={newForm.errors.guest_name}>
                                        <Input
                                            required
                                            maxLength={120}
                                            value={newForm.data.guest_name}
                                            onChange={(e) => newForm.setData('guest_name', e.target.value)}
                                        />
                                    </Field>
                                    <Field label="Phone" error={newForm.errors.phone}>
                                        <Input
                                            maxLength={40}
                                            value={newForm.data.phone}
                                            onChange={(e) => newForm.setData('phone', e.target.value)}
                                        />
                                    </Field>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-3">
                                    <Field label="Time" error={newForm.errors.time}>
                                        <Input
                                            type="time"
                                            required
                                            value={newForm.data.time}
                                            onChange={(e) => newForm.setData('time', e.target.value)}
                                        />
                                    </Field>
                                    <Field label="Party size" error={newForm.errors.party_size}>
                                        <Input
                                            type="number"
                                            min={1}
                                            max={60}
                                            value={newForm.data.party_size}
                                            onChange={(e) => newForm.setData('party_size', e.target.value)}
                                        />
                                    </Field>
                                    <Field label="Table" error={newForm.errors.table_id}>
                                        <select
                                            className={selectClass}
                                            value={newForm.data.table_id}
                                            onChange={(e) => newForm.setData('table_id', e.target.value)}
                                        >
                                            <option value="">Any table</option>
                                            {activeTables.map((t) => (
                                                <option key={t.table_id} value={t.table_id}>
                                                    {t.name} · {t.seats} seats
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                </div>
                                <Field label="Notes" error={newForm.errors.notes}>
                                    <Input maxLength={255} value={newForm.data.notes} onChange={(e) => newForm.setData('notes', e.target.value)} />
                                </Field>
                                <Button type="submit" disabled={newForm.processing}>
                                    Book table
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                ) : tab === 'setup' ? (
                    <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                        <Card>
                            <CardHeader>
                                <CardTitle>Tables</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto rounded-md border">
                                    <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                        <thead className="border-b bg-muted/40">
                                            <tr>
                                                <th>Table</th>
                                                <th>Seats</th>
                                                <th>Status</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {tables.map((t) => (
                                                <tr key={t.table_id} className="border-b last:border-0">
                                                    <td>
                                                        <strong>{t.name}</strong>
                                                    </td>
                                                    <td>{t.seats}</td>
                                                    <td>
                                                        <Badge variant={t.is_active ? 'default' : 'outline'}>
                                                            {t.is_active ? 'Active' : 'Inactive'}
                                                        </Badge>
                                                    </td>
                                                    <td>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                tableForm.setData({
                                                                    outlet_id: outletId,
                                                                    table_id: t.table_id,
                                                                    name: t.name,
                                                                    seats: String(t.seats),
                                                                    is_active: Boolean(t.is_active),
                                                                })
                                                            }
                                                        >
                                                            Edit
                                                        </Button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>
                        <Card className="h-fit">
                            <CardHeader>
                                <CardTitle>{tableForm.data.table_id ? 'Edit table' : 'Add table'}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <form
                                    className="space-y-3"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        tableForm.post(`${base}/setup`, { onSuccess: () => tableForm.reset('table_id', 'name') });
                                    }}
                                >
                                    <Field label="Table name" error={tableForm.errors.name}>
                                        <Input
                                            required
                                            maxLength={20}
                                            value={tableForm.data.name}
                                            onChange={(e) => tableForm.setData('name', e.target.value)}
                                        />
                                    </Field>
                                    <Field label="Seats" error={tableForm.errors.seats}>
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
                                        Active
                                    </label>
                                    <Button type="submit" disabled={tableForm.processing}>
                                        Save table
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>
                    </div>
                ) : tab === 'requests' ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>Online requests</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                    <thead className="border-b bg-muted/40">
                                        <tr>
                                            <th>Request</th>
                                            <th>Guest</th>
                                            <th>Notes</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {requests.map((r) => (
                                            <RequestRow key={r.booking_id} r={r} activeTables={activeTables} />
                                        ))}
                                        {requests.length === 0 && (
                                            <tr>
                                                <td colSpan={4} className={muted}>
                                                    No online table requests waiting.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                ) : (
                    <Card>
                        <CardHeader>
                            <CardTitle>Bookings for {day}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                    <thead className="border-b bg-muted/40">
                                        <tr>
                                            <th>Ref</th>
                                            <th>Guest</th>
                                            <th>Time</th>
                                            <th>Table</th>
                                            <th>Status / Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {bookings.map((b) => (
                                            <tr key={b.booking_id} className="border-b last:border-0">
                                                <td>
                                                    <strong>{b.booking_no}</strong>
                                                </td>
                                                <td>
                                                    {b.guest_name} ({b.party_size})
                                                    {b.phone && <div className={muted}>{b.phone}</div>}
                                                </td>
                                                <td>{b.reserved_at}</td>
                                                <td>{b.table_name ?? 'Any'}</td>
                                                <td>
                                                    <BookingActions b={b} activeTables={activeTables} />
                                                </td>
                                            </tr>
                                        ))}
                                        {bookings.length === 0 && (
                                            <tr>
                                                <td colSpan={5} className={muted}>
                                                    No bookings for this day.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
