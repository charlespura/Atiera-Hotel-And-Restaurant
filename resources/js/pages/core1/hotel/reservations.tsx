import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Money = string | number;
type Flag = boolean | number;

type RoomType = {
    type_id: string;
    code: string;
    name: string;
    base_rate: Money;
    max_guests: number;
};

type ReservationRow = {
    reservation_id: string;
    res_no: string;
    guest_id: string;
    guest_name: string;
    guest_email: string | null;
    guest_phone: string | null;
    vip: Flag;
    blacklisted: Flag;
    type_id: string;
    type_name: string;
    code?: string;
    type_code?: string;
    room_id: string | null;
    room_no: string | null;
    arrival: string;
    departure: string;
    nights?: number;
    adults: number;
    children: number;
    rate: Money;
    stay_total: Money;
    deposit_required: Money;
    source: string;
    customer_id: string | null;
    customer_name: string | null;
    status: string;
    special_requests: string | null;
    cancel_reason: string | null;
    created_by: string | null;
};

type FolioItem = {
    item_id: string;
    posted_date: string;
    kind: string;
    description: string;
    amount: Money;
};

type FreeRoom = {
    room_id: string;
    room_no: string;
    housekeeping_status: string;
};

type Trip = {
    trip_no: string;
    depart_at: string;
    status: string;
};

type Option = { value: string; label: string };

type DetailView = {
    reservation: ReservationRow;
    nights: number;
    heldDeposit: number;
    balance: number;
    availableCount: number | null;
    items: FolioItem[];
    freeRooms: FreeRoom[];
    trips: Trip[];
    payMethods: string[];
    cashAccounts: Option[];
    canOpenFrontdesk: boolean;
    canRequestTrip: boolean;
    today: string;
};

type NewTabData = {
    types: RoomType[];
    customers: { customer_id: string; name: string }[];
    sources: string[];
    depositNights: number;
};

type AvailabilityTabData = {
    from: string;
    matrix: {
        dates: string[];
        rows: { type_id: string; code: string; name: string; free: number[] }[];
    };
};

type ListTabData = {
    q: string;
    reservations: ReservationRow[];
};

type Props = {
    tabs: Record<string, string>;
    tab: string;
    today: string;
    view: DetailView | null;
    data: NewTabData | AvailabilityTabData | ListTabData | Record<string, never>;
};

const base = '/core1/hotel/reservations';
const selectClass = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const muted = 'text-sm text-muted-foreground';
const linkClass = 'font-medium underline underline-offset-4';
const moneyFmt = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
const money = (value: Money) => moneyFmt.format(Number(value));

function statusVariant(status: string): 'default' | 'secondary' | 'outline' | 'destructive' {
    switch (status) {
        case 'Confirmed':
        case 'Checked in':
            return 'default';
        case 'Request':
            return 'secondary';
        case 'Cancelled':
        case 'No-show':
            return 'destructive';
        default:
            return 'outline';
    }
}

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return (
        <label className="grid gap-1 text-sm font-medium">
            {label}
            {children}
            <InputError message={error} />
        </label>
    );
}

function ReservationDetail({ view }: { view: DetailView }) {
    const res = view.reservation;
    const open = res.status === 'Request' || res.status === 'Confirmed';

    const requestForm = useForm({ note: '' });
    const assignForm = useForm({ room_id: res.room_id ?? '' });
    const depositForm = useForm({
        amount: Math.max(0, Number(res.deposit_required) - view.heldDeposit).toFixed(2),
        method: 'Bank transfer',
        reference: '',
        cash_account: '1010',
    });
    const modifyForm = useForm({
        arrival: res.arrival,
        departure: res.departure,
        adults: String(res.adults),
        rate: '',
    });
    const cancelForm = useForm({
        note: '',
        deposit: 'keep' as 'keep' | 'refund',
        cash_account: '1010',
        no_show: false,
    });

    const submitCancel = (noShow: boolean) => {
        if (!noShow && !window.confirm(`Cancel ${res.res_no}?`)) {
            return;
        }
        cancelForm.transform((data) => ({ ...data, no_show: noShow }));
        cancelForm.post(`${base}/${res.reservation_id}/cancel`);
    };

    return (
        <div className="space-y-4">
            <p>
                <Link className={linkClass} href={base}>
                    ← Reservations
                </Link>
            </p>
            <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <div className="space-y-4">
                    <Card>
                        <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle className="flex flex-wrap items-center gap-2">
                                <span>{res.res_no}</span>
                                <Badge variant={statusVariant(res.status)}>{res.status}</Badge>
                                {Boolean(res.vip) && <Badge variant="secondary">VIP</Badge>}
                            </CardTitle>
                            <span className={muted}>
                                {res.source}
                                {res.created_by ? '' : ' · from the booking page'}
                            </span>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <dl className="grid gap-2 text-sm sm:grid-cols-[110px_1fr]">
                                <dt className={muted}>Guest</dt>
                                <dd>
                                    <Link className={linkClass} href={`/core1/hotel/guests?id=${encodeURIComponent(res.guest_id)}`}>
                                        {res.guest_name}
                                    </Link>{' '}
                                    · {[res.guest_phone, res.guest_email].filter(Boolean).join(' ')}
                                </dd>
                                <dt className={muted}>Stay</dt>
                                <dd>
                                    {res.arrival} → {res.departure} · {view.nights} night(s) · {res.adults} adult(s)
                                    {res.children > 0 ? `, ${res.children} child(ren)` : ''}
                                </dd>
                                <dt className={muted}>Room</dt>
                                <dd>
                                    {res.type_name}
                                    {res.room_no ? (
                                        <>
                                            {' '}
                                            · <strong>Room {res.room_no}</strong>
                                        </>
                                    ) : (
                                        ' · not assigned yet'
                                    )}
                                </dd>
                                <dt className={muted}>Rate</dt>
                                <dd>
                                    {money(res.rate)} / night · {money(res.stay_total)} for the stay (VAT included)
                                </dd>
                                <dt className={muted}>Deposit</dt>
                                <dd>
                                    {money(view.heldDeposit)} received
                                    {Number(res.deposit_required) > 0 ? ` of ${money(res.deposit_required)} asked` : ''}
                                </dd>
                                {res.customer_name && (
                                    <>
                                        <dt className={muted}>Bill to</dt>
                                        <dd>{res.customer_name} (city ledger)</dd>
                                    </>
                                )}
                                {res.special_requests && (
                                    <>
                                        <dt className={muted}>Requests</dt>
                                        <dd>{res.special_requests}</dd>
                                    </>
                                )}
                                {res.cancel_reason && (
                                    <>
                                        <dt className={muted}>Reason</dt>
                                        <dd>{res.cancel_reason}</dd>
                                    </>
                                )}
                            </dl>
                            {Boolean(res.blacklisted) && (
                                <p className="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive">
                                    This guest is on the blacklist. See the guest profile.
                                </p>
                            )}
                            {view.trips.length > 0 && (
                                <div className="space-y-2 pt-2">
                                    <h3 className="text-sm font-semibold">Transfers (LOG2)</h3>
                                    <div className="space-y-1">
                                        {view.trips.map((trip) => (
                                            <div key={trip.trip_no} className="flex items-center justify-between rounded border px-3 py-2 text-sm">
                                                <strong>{trip.trip_no}</strong>
                                                <span className="flex items-center gap-2">
                                                    <span className={muted}>{trip.depart_at}</span>
                                                    <Badge variant="outline">{trip.status}</Badge>
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle>Folio</CardTitle>
                            <span className={muted}>Balance {money(view.balance)}</span>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                    <thead className="border-b bg-muted/40">
                                        <tr>
                                            <th>Date</th>
                                            <th>Item</th>
                                            <th className="text-right">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {view.items.map((item) => (
                                            <tr key={item.item_id} className="border-b last:border-0">
                                                <td>{item.posted_date}</td>
                                                <td>
                                                    {item.kind} · {item.description}
                                                </td>
                                                <td className="text-right tabular-nums">{money(item.amount)}</td>
                                            </tr>
                                        ))}
                                        {view.items.length === 0 && (
                                            <tr>
                                                <td colSpan={3} className={muted}>
                                                    No charges or payments yet.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                            {(res.status === 'Confirmed' || res.status === 'Checked in') && view.canOpenFrontdesk && (
                                <Button asChild variant="secondary">
                                    <Link href={`/core1/hotel/frontdesk?id=${encodeURIComponent(res.reservation_id)}`}>
                                        {res.status === 'Confirmed' ? 'Check in at the front desk' : 'Open at the front desk'}
                                    </Link>
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card className="h-fit">
                    <CardContent className="space-y-6 pt-6">
                        {res.status === 'Request' && (
                            <div className="space-y-3">
                                <h3 className="font-semibold">Online booking request</h3>
                                <p className={muted}>
                                    {view.availableCount ?? 0} {res.type_name} room(s) are free for these nights.
                                </p>
                                <Field label="Reason (needed to decline)" error={requestForm.errors.note}>
                                    <Input
                                        maxLength={255}
                                        value={requestForm.data.note}
                                        onChange={(e) => requestForm.setData('note', e.target.value)}
                                    />
                                </Field>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        disabled={requestForm.processing}
                                        onClick={() => requestForm.post(`${base}/${res.reservation_id}/confirm`)}
                                    >
                                        Confirm
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        disabled={requestForm.processing}
                                        onClick={() => requestForm.post(`${base}/${res.reservation_id}/decline`)}
                                    >
                                        Decline
                                    </Button>
                                </div>
                            </div>
                        )}

                        {(res.status === 'Confirmed' || res.status === 'Checked in') && (
                            <form
                                className="space-y-3"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    assignForm.post(`${base}/${res.reservation_id}/assign`);
                                }}
                            >
                                <h3 className="font-semibold">Room</h3>
                                <div className="flex gap-2">
                                    <select
                                        aria-label="Room"
                                        className={selectClass}
                                        required
                                        value={assignForm.data.room_id}
                                        onChange={(e) => assignForm.setData('room_id', e.target.value)}
                                    >
                                        <option value="">Select room…</option>
                                        {view.freeRooms.map((room) => (
                                            <option key={room.room_id} value={room.room_id}>
                                                Room {room.room_no} · {room.housekeeping_status}
                                            </option>
                                        ))}
                                    </select>
                                    <Button type="submit" variant="secondary" disabled={assignForm.processing}>
                                        Assign
                                    </Button>
                                </div>
                                <InputError message={assignForm.errors.room_id} />
                            </form>
                        )}

                        {res.status === 'Confirmed' && (
                            <form
                                className="space-y-3"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    depositForm.post(`${base}/${res.reservation_id}/deposit`);
                                }}
                            >
                                <h3 className="font-semibold">Deposit</h3>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Field label="Amount" error={depositForm.errors.amount}>
                                        <Input
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            value={depositForm.data.amount}
                                            onChange={(e) => depositForm.setData('amount', e.target.value)}
                                        />
                                    </Field>
                                    <Field label="Method" error={depositForm.errors.method}>
                                        <select
                                            className={selectClass}
                                            value={depositForm.data.method}
                                            onChange={(e) => depositForm.setData('method', e.target.value)}
                                        >
                                            {view.payMethods.map((method) => (
                                                <option key={method} value={method}>
                                                    {method}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                </div>
                                <Field label="Reference" error={depositForm.errors.reference}>
                                    <Input
                                        maxLength={64}
                                        value={depositForm.data.reference}
                                        onChange={(e) => depositForm.setData('reference', e.target.value)}
                                    />
                                </Field>
                                <Field label="Deposited to" error={depositForm.errors.cash_account}>
                                    <select
                                        className={selectClass}
                                        value={depositForm.data.cash_account}
                                        onChange={(e) => depositForm.setData('cash_account', e.target.value)}
                                    >
                                        {view.cashAccounts.map((acc) => (
                                            <option key={acc.value} value={acc.value}>
                                                {acc.label}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Button type="submit" variant="secondary" disabled={depositForm.processing}>
                                    Record deposit
                                </Button>
                            </form>
                        )}

                        {open && (
                            <>
                                <form
                                    className="space-y-3"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        modifyForm.post(`${base}/${res.reservation_id}/modify`);
                                    }}
                                >
                                    <h3 className="font-semibold">Change the stay</h3>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <Field label="Arrival" error={modifyForm.errors.arrival}>
                                            <Input
                                                type="date"
                                                min={view.today}
                                                value={modifyForm.data.arrival}
                                                onChange={(e) => modifyForm.setData('arrival', e.target.value)}
                                            />
                                        </Field>
                                        <Field label="Departure" error={modifyForm.errors.departure}>
                                            <Input
                                                type="date"
                                                value={modifyForm.data.departure}
                                                onChange={(e) => modifyForm.setData('departure', e.target.value)}
                                            />
                                        </Field>
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <Field label="Adults" error={modifyForm.errors.adults}>
                                            <Input
                                                type="number"
                                                min={1}
                                                max={12}
                                                value={modifyForm.data.adults}
                                                onChange={(e) => modifyForm.setData('adults', e.target.value)}
                                            />
                                        </Field>
                                        <Field label="Agreed rate (blank: price list)" error={modifyForm.errors.rate}>
                                            <Input
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                value={modifyForm.data.rate}
                                                onChange={(e) => modifyForm.setData('rate', e.target.value)}
                                            />
                                        </Field>
                                    </div>
                                    <Button type="submit" variant="secondary" disabled={modifyForm.processing}>
                                        Save changes
                                    </Button>
                                </form>

                                <div className="space-y-3">
                                    <h3 className="font-semibold">Cancel</h3>
                                    <Field label="Reason" error={cancelForm.errors.note}>
                                        <Input
                                            maxLength={255}
                                            value={cancelForm.data.note}
                                            onChange={(e) => cancelForm.setData('note', e.target.value)}
                                        />
                                    </Field>
                                    {view.heldDeposit > 0 && (
                                        <>
                                            <Field label={`Deposit of ${money(view.heldDeposit)}`}>
                                                <select
                                                    className={selectClass}
                                                    value={cancelForm.data.deposit}
                                                    onChange={(e) => cancelForm.setData('deposit', e.target.value as 'keep' | 'refund')}
                                                >
                                                    <option value="refund">Refund it</option>
                                                    <option value="keep">Keep it as a cancellation fee</option>
                                                </select>
                                            </Field>
                                            <Field label="Refund from">
                                                <select
                                                    className={selectClass}
                                                    value={cancelForm.data.cash_account}
                                                    onChange={(e) => cancelForm.setData('cash_account', e.target.value)}
                                                >
                                                    {view.cashAccounts.map((acc) => (
                                                        <option key={acc.value} value={acc.value}>
                                                            {acc.label}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                        </>
                                    )}
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            variant="destructive"
                                            disabled={cancelForm.processing}
                                            onClick={() => submitCancel(false)}
                                        >
                                            Cancel reservation
                                        </Button>
                                        {res.status === 'Confirmed' && res.arrival <= view.today && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={cancelForm.processing}
                                                onClick={() => submitCancel(true)}
                                            >
                                                No-show
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            </>
                        )}

                        {(res.status === 'Confirmed' || res.status === 'Checked in') && view.canRequestTrip && (
                            <p className="pt-2">
                                <Link className={linkClass} href={`/log2/fleet/trips?new=1&reservation=${encodeURIComponent(res.reservation_id)}`}>
                                    Request an airport or city transfer (LOG2)
                                </Link>
                            </p>
                        )}
                    </CardContent>
                </Card>
            </div>
        </div>
    );
}

function NewReservationForm({ data, today }: { data: NewTabData; today: string }) {
    const tomorrow = new Date(Date.parse(`${today}T00:00:00Z`) + 86400000).toISOString().slice(0, 10);
    const form = useForm({
        first_name: '',
        last_name: '',
        phone: '',
        email: '',
        type_id: '',
        arrival: today,
        departure: tomorrow,
        adults: '2',
        children: '0',
        source: 'Phone',
        rate: '',
        customer_id: '',
        special_requests: '',
    });

    return (
        <Card>
            <CardHeader>
                <CardTitle>New reservation</CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    className="space-y-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.post(base);
                    }}
                >
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="First name" error={form.errors.first_name}>
                            <Input required maxLength={80} value={form.data.first_name} onChange={(e) => form.setData('first_name', e.target.value)} />
                        </Field>
                        <Field label="Last name" error={form.errors.last_name}>
                            <Input required maxLength={80} value={form.data.last_name} onChange={(e) => form.setData('last_name', e.target.value)} />
                        </Field>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Phone" error={form.errors.phone}>
                            <Input maxLength={40} value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />
                        </Field>
                        <Field label="Email" error={form.errors.email}>
                            <Input type="email" maxLength={128} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                        </Field>
                    </div>
                    <Field label="Room type" error={form.errors.type_id}>
                        <select className={selectClass} required value={form.data.type_id} onChange={(e) => form.setData('type_id', e.target.value)}>
                            <option value="">Select room type…</option>
                            {data.types.map((t) => (
                                <option key={t.type_id} value={t.type_id}>
                                    {t.name} · {money(t.base_rate)}/night
                                </option>
                            ))}
                        </select>
                    </Field>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Arrival" error={form.errors.arrival}>
                            <Input type="date" required min={today} value={form.data.arrival} onChange={(e) => form.setData('arrival', e.target.value)} />
                        </Field>
                        <Field label="Departure" error={form.errors.departure}>
                            <Input type="date" required min={tomorrow} value={form.data.departure} onChange={(e) => form.setData('departure', e.target.value)} />
                        </Field>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Adults" error={form.errors.adults}>
                            <Input type="number" min={1} max={12} value={form.data.adults} onChange={(e) => form.setData('adults', e.target.value)} />
                        </Field>
                        <Field label="Children" error={form.errors.children}>
                            <Input type="number" min={0} max={10} value={form.data.children} onChange={(e) => form.setData('children', e.target.value)} />
                        </Field>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Source" error={form.errors.source}>
                            <select className={selectClass} value={form.data.source} onChange={(e) => form.setData('source', e.target.value)}>
                                {data.sources.map((src) => (
                                    <option key={src} value={src}>
                                        {src}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Agreed rate (blank: price list)" error={form.errors.rate}>
                            <Input type="number" min="0" step="0.01" value={form.data.rate} onChange={(e) => form.setData('rate', e.target.value)} />
                        </Field>
                    </div>
                    <Field label="Bill to company or agency (optional)" error={form.errors.customer_id}>
                        <select className={selectClass} value={form.data.customer_id} onChange={(e) => form.setData('customer_id', e.target.value)}>
                            <option value="">The guest pays</option>
                            {data.customers.map((c) => (
                                <option key={c.customer_id} value={c.customer_id}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Special requests" error={form.errors.special_requests}>
                        <Input
                            maxLength={500}
                            placeholder="Early check-in, extra bed, airport pickup…"
                            value={form.data.special_requests}
                            onChange={(e) => form.setData('special_requests', e.target.value)}
                        />
                    </Field>
                    <p className={muted}>
                        A deposit of {data.depositNights} night(s) is asked to hold the room. The public booking page is at{' '}
                        <a className={linkClass} href="/booking/index.php" target="_blank" rel="noopener noreferrer">
                            /booking/
                        </a>
                        .
                    </p>
                    <Button type="submit" disabled={form.processing}>
                        Book and confirm
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}

export default function Reservations({ tabs, tab, today, view, data }: Props) {
    const searchData = tab !== 'new' && tab !== 'availability' ? (data as ListTabData) : null;

    return (
        <AppLayout>
            <Head title={`Reservations | ${tabs[tab] ?? 'Reservations'}`} />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap gap-2">
                        {Object.entries(tabs).map(([key, label]) => (
                            <Button key={key} asChild size="sm" variant={tab === key && !view ? 'default' : 'outline'}>
                                <Link href={`${base}?tab=${encodeURIComponent(key)}`}>{label}</Link>
                            </Button>
                        ))}
                    </div>
                    <a className={linkClass} href="/booking/index.php" target="_blank" rel="noopener noreferrer">
                        Guest website ↗
                    </a>
                </div>

                {view ? (
                    <ReservationDetail view={view} />
                ) : tab === 'new' ? (
                    <NewReservationForm data={data as NewTabData} today={today} />
                ) : tab === 'availability' ? (
                    <Card>
                        <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle>Availability</CardTitle>
                            <label className="flex items-center gap-2 text-sm text-muted-foreground">
                                From
                                <Input
                                    type="date"
                                    className="w-auto"
                                    value={(data as AvailabilityTabData).from}
                                    onChange={(e) => router.get(base, { tab: 'availability', from: e.target.value })}
                                />
                            </label>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                    <thead className="border-b bg-muted/40">
                                        <tr>
                                            <th>Room type</th>
                                            {(data as AvailabilityTabData).matrix.dates.map((date) => (
                                                <th key={date} className="text-right whitespace-nowrap">
                                                    {date.slice(5)}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {(data as AvailabilityTabData).matrix.rows.map((row) => (
                                            <tr key={row.type_id} className="border-b last:border-0">
                                                <td className="whitespace-nowrap">
                                                    <strong>{row.code}</strong> <span className={muted}>{row.name}</span>
                                                </td>
                                                {row.free.map((count, idx) => (
                                                    <td
                                                        key={idx}
                                                        className={`text-right tabular-nums ${count === 0 ? 'font-semibold text-destructive' : ''}`}
                                                    >
                                                        {count}
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                        {(data as AvailabilityTabData).matrix.rows.length === 0 && (
                                            <tr>
                                                <td colSpan={15} className={muted}>
                                                    No room types yet.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                            <p className={muted}>
                                Rooms still free each night, after confirmed and in-house reservations and rooms that are out of order.
                            </p>
                        </CardContent>
                    </Card>
                ) : (
                    <Card>
                        <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle>Reservations</CardTitle>
                            <form
                                onSubmit={(e: FormEvent<HTMLFormElement>) => {
                                    e.preventDefault();
                                    const q = new FormData(e.currentTarget).get('q')?.toString() ?? '';
                                    router.get(base, { tab, q });
                                }}
                            >
                                <Input
                                    type="search"
                                    name="q"
                                    defaultValue={searchData?.q ?? ''}
                                    placeholder="Reference, guest name or email"
                                    aria-label="Search reservations"
                                    className="w-64"
                                />
                            </form>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                    <thead className="border-b bg-muted/40">
                                        <tr>
                                            <th>Reservation</th>
                                            <th>Guest</th>
                                            <th>Stay</th>
                                            <th>Room</th>
                                            <th className="text-right">Total</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {(searchData?.reservations ?? []).map((r) => (
                                            <tr key={r.reservation_id} className="border-b last:border-0">
                                                <td>
                                                    <Link className={linkClass} href={`${base}?id=${encodeURIComponent(r.reservation_id)}`}>
                                                        <strong>{r.res_no}</strong>
                                                    </Link>
                                                    <div className={muted}>{r.source}</div>
                                                </td>
                                                <td>
                                                    {r.guest_name} {Boolean(r.vip) && <Badge variant="secondary">VIP</Badge>}
                                                </td>
                                                <td>
                                                    {r.arrival} → {r.departure}
                                                    <div className={muted}>{r.nights ?? 0} night(s)</div>
                                                </td>
                                                <td>
                                                    {r.code}
                                                    {r.room_no ? ` · ${r.room_no}` : ''}
                                                </td>
                                                <td className="text-right tabular-nums">{money(r.stay_total)}</td>
                                                <td>
                                                    <Badge variant={statusVariant(r.status)}>{r.status}</Badge>
                                                </td>
                                            </tr>
                                        ))}
                                        {(searchData?.reservations ?? []).length === 0 && (
                                            <tr>
                                                <td colSpan={6} className={muted}>
                                                    {tab === 'requests' ? 'No online requests waiting.' : 'No reservations here.'}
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
