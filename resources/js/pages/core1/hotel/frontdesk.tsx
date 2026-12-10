import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Money = string | number;
type Flag = boolean | number;

type ReservationRow = {
    reservation_id: string;
    res_no: string;
    guest_name: string;
    vip: Flag;
    type_name: string;
    code?: string;
    room_id: string | null;
    room_no: string | null;
    housekeeping_status?: string | null;
    arrival: string;
    departure: string;
    rate: Money;
    status: string;
    customer_id: string | null;
    special_requests: string | null;
    feedback_token?: string | null;
    balance?: Money;
    charged?: number;
};

type FolioItem = {
    item_id: string;
    posted_date: string;
    kind: string;
    description: string;
    amount: Money;
    method: string | null;
    reference_no: string | null;
    requested_by: string | null;
    approved_by: string | null;
    requester_name: string | null;
    approver_name: string | null;
};

type CleanRoom = {
    room_id: string;
    room_no: string;
    housekeeping_status: string;
};

type Option = { value: string; label: string };

type DetailView = {
    reservation: ReservationRow;
    items: FolioItem[];
    balance: number;
    cleanRooms: CleanRoom[];
    customers: { customer_id: string; name: string }[];
    chargeKinds: string[];
    payMethods: string[];
    cashAccounts: Option[];
    discountLimitAmount: number;
    discountLimitPercent: number;
    feedbackLink: string | null;
    today: string;
};

type ReportTabData = {
    day: string;
    byClerk: { clerk: string; count: number; amount: number }[];
    actions: {
        event_at: string;
        action: string;
        reference: string;
        reason: string;
        amount: Money;
        requested_by: string | null;
        approved_by: string | null;
    }[];
};

type AuditTabData = {
    inhouse: ReservationRow[];
    noShows: { reservation_id: string; res_no: string; guest_name: string; arrival: string }[];
};

type ListTabData = {
    reservations: ReservationRow[];
};

type Props = {
    tabs: Record<string, string>;
    tab: string;
    today: string;
    checkinTime: string;
    checkoutTime: string;
    view: DetailView | null;
    data: ReportTabData | AuditTabData | ListTabData | Record<string, never>;
};

const base = '/core1/hotel/frontdesk';
const selectClass = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const muted = 'text-sm text-muted-foreground';
const linkClass = 'font-medium underline underline-offset-4';
const moneyFmt = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
const money = (value: Money) => moneyFmt.format(Number(value));

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return (
        <label className="grid gap-1 text-sm font-medium">
            {label}
            {children}
            <InputError message={error} />
        </label>
    );
}

function FrontdeskDetail({ view }: { view: DetailView }) {
    const res = view.reservation;
    const [overrideTarget, setOverrideTarget] = useState<'discount' | 'refund' | null>(null);
    const [managerUsername, setManagerUsername] = useState('');
    const [managerPin, setManagerPin] = useState('');

    const checkInForm = useForm({
        room_id: res.room_id ?? '',
        id_type: '',
        id_number: '',
        nationality: '',
        address: '',
    });

    const chargeForm = useForm({
        discount: false,
        kind: 'Other',
        amount: '',
        description: '',
        manager_username: '',
        manager_pin: '',
    });

    const paymentForm = useForm({
        amount: view.balance > 0 ? view.balance.toFixed(2) : '',
        method: 'Card',
        reference: '',
        cash_account: '1000',
    });

    const cityLedgerForm = useForm({
        customer_id: res.customer_id ?? '',
    });

    const refundForm = useForm({
        cash_account: '1000',
        manager_username: '',
        manager_pin: '',
    });

    const checkoutForm = useForm({});

    const submitDiscount = () => {
        const amt = Number(chargeForm.data.amount || 0);
        const needsOverride =
            amt > view.discountLimitAmount ||
            (view.balance > 0 && amt > (view.balance * view.discountLimitPercent) / 100);
        if (needsOverride) {
            setOverrideTarget('discount');
            return;
        }
        chargeForm.transform((data) => ({ ...data, discount: true, manager_username: '', manager_pin: '' }));
        chargeForm.post(`${base}/${res.reservation_id}/charge`);
    };

    const confirmOverride = (e: FormEvent) => {
        e.preventDefault();
        if (overrideTarget === 'discount') {
            chargeForm.transform((data) => ({
                ...data,
                discount: true,
                manager_username: managerUsername,
                manager_pin: managerPin,
            }));
            chargeForm.post(`${base}/${res.reservation_id}/charge`, {
                onSuccess: () => setOverrideTarget(null),
            });
        } else if (overrideTarget === 'refund') {
            refundForm.transform((data) => ({
                ...data,
                manager_username: managerUsername,
                manager_pin: managerPin,
            }));
            refundForm.post(`${base}/${res.reservation_id}/refund`, {
                onSuccess: () => setOverrideTarget(null),
            });
        }
    };

    return (
        <div className="space-y-4">
            <p className="flex flex-wrap gap-2 text-sm">
                <Link className={linkClass} href={base}>
                    ← Front desk
                </Link>
                <span className={muted}>·</span>
                <Link className={linkClass} href={`/core1/hotel/reservations?id=${encodeURIComponent(res.reservation_id)}`}>
                    Reservation
                </Link>
            </p>

            <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <Card>
                    <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="flex flex-wrap items-center gap-2">
                            <span>
                                {res.guest_name} · {res.room_no ? `Room ${res.room_no}` : res.type_name}
                            </span>
                            <Badge>{res.status}</Badge>
                        </CardTitle>
                        <span className={muted}>
                            {res.res_no} · {res.arrival} → {res.departure} · {money(res.rate)}/night
                        </span>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {res.special_requests && (
                            <p className="rounded-md border bg-muted/40 px-3 py-2 text-sm">Requests: {res.special_requests}</p>
                        )}
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                <thead className="border-b bg-muted/40">
                                    <tr>
                                        <th>Date</th>
                                        <th>Item</th>
                                        <th>Method</th>
                                        <th className="text-right">Charges</th>
                                        <th className="text-right">Payments</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {view.items.map((item) => {
                                        const amt = Number(item.amount);
                                        return (
                                            <tr key={item.item_id} className="border-b last:border-0">
                                                <td>{item.posted_date}</td>
                                                <td>
                                                    <div>{item.description}</div>
                                                    <div className={muted}>
                                                        {item.kind}
                                                        {item.requested_by
                                                            ? ` · requested by ${item.requester_name ?? '—'}${
                                                                  item.approved_by
                                                                      ? ` · approved by ${item.approver_name ?? '—'}`
                                                                      : ' · within limit'
                                                              }`
                                                            : ''}
                                                    </div>
                                                </td>
                                                <td>{[item.method, item.reference_no].filter(Boolean).join(' ')}</td>
                                                <td className="text-right tabular-nums">{amt > 0 ? money(amt) : ''}</td>
                                                <td className="text-right tabular-nums">{amt < 0 ? money(-amt) : ''}</td>
                                            </tr>
                                        );
                                    })}
                                    {view.items.length === 0 && (
                                        <tr>
                                            <td colSpan={5} className={muted}>
                                                No charges yet. Room nights are posted by the night audit and at check-out.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                                <tfoot className="border-t bg-muted/20 font-semibold">
                                    <tr>
                                        <td colSpan={3}>Balance (VAT included)</td>
                                        <td colSpan={2} className="text-right tabular-nums">
                                            {money(view.balance)}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        {view.feedbackLink && (
                            <p className={muted}>Feedback link for the guest: {view.feedbackLink}</p>
                        )}
                    </CardContent>
                </Card>

                <Card className="h-fit">
                    <CardContent className="space-y-6 pt-6">
                        {res.status === 'Confirmed' && (
                            <div className="space-y-3">
                                <h3 className="font-semibold">Check in</h3>
                                {res.arrival > view.today ? (
                                    <p className={muted}>Arrives on {res.arrival}.</p>
                                ) : (
                                    <form
                                        className="space-y-3"
                                        onSubmit={(e: FormEvent) => {
                                            e.preventDefault();
                                            checkInForm.post(`${base}/${res.reservation_id}/checkin`);
                                        }}
                                    >
                                        <Field label="Room (clean and free)" error={checkInForm.errors.room_id}>
                                            <select
                                                className={selectClass}
                                                required
                                                value={checkInForm.data.room_id}
                                                onChange={(e) => checkInForm.setData('room_id', e.target.value)}
                                            >
                                                <option value="">Select room…</option>
                                                {view.cleanRooms.map((room) => (
                                                    <option key={room.room_id} value={room.room_id}>
                                                        Room {room.room_no} · {room.housekeeping_status}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <Field label="ID type" error={checkInForm.errors.id_type}>
                                                <select
                                                    className={selectClass}
                                                    value={checkInForm.data.id_type}
                                                    onChange={(e) => checkInForm.setData('id_type', e.target.value)}
                                                >
                                                    <option value="">—</option>
                                                    {['Passport', "Driver's license", 'UMID', 'PhilSys ID', 'Other'].map((t) => (
                                                        <option key={t} value={t}>
                                                            {t}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                            <Field label="ID number (stored encrypted)" error={checkInForm.errors.id_number}>
                                                <Input
                                                    maxLength={60}
                                                    autoComplete="off"
                                                    value={checkInForm.data.id_number}
                                                    onChange={(e) => checkInForm.setData('id_number', e.target.value)}
                                                />
                                            </Field>
                                        </div>
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <Field label="Nationality" error={checkInForm.errors.nationality}>
                                                <Input
                                                    maxLength={60}
                                                    value={checkInForm.data.nationality}
                                                    onChange={(e) => checkInForm.setData('nationality', e.target.value)}
                                                />
                                            </Field>
                                            <Field label="Address" error={checkInForm.errors.address}>
                                                <Input
                                                    maxLength={255}
                                                    value={checkInForm.data.address}
                                                    onChange={(e) => checkInForm.setData('address', e.target.value)}
                                                />
                                            </Field>
                                        </div>
                                        {view.cleanRooms.length === 0 && (
                                            <p className={muted}>
                                                No clean {res.type_name} room is free. Ask housekeeping to finish one.
                                            </p>
                                        )}
                                        <Button type="submit" disabled={checkInForm.processing}>
                                            Check in
                                        </Button>
                                    </form>
                                )}
                            </div>
                        )}

                        {res.status === 'Checked in' && (
                            <div className="space-y-3">
                                <h3 className="font-semibold">Post a charge</h3>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Field label="Kind" error={chargeForm.errors.kind}>
                                        <select
                                            className={selectClass}
                                            value={chargeForm.data.kind}
                                            onChange={(e) => chargeForm.setData('kind', e.target.value)}
                                        >
                                            {view.chargeKinds.map((kind) => (
                                                <option key={kind} value={kind}>
                                                    {kind}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Field label="Amount (VAT incl.)" error={chargeForm.errors.amount}>
                                        <Input
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            value={chargeForm.data.amount}
                                            onChange={(e) => chargeForm.setData('amount', e.target.value)}
                                        />
                                    </Field>
                                </div>
                                <Field label="Description / discount reason" error={chargeForm.errors.description}>
                                    <Input
                                        maxLength={200}
                                        placeholder="Late check-out, laundry, minibar…"
                                        value={chargeForm.data.description}
                                        onChange={(e) => chargeForm.setData('description', e.target.value)}
                                    />
                                </Field>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        disabled={chargeForm.processing}
                                        onClick={() => {
                                            chargeForm.transform((data) => ({ ...data, discount: false, manager_username: '', manager_pin: '' }));
                                            chargeForm.post(`${base}/${res.reservation_id}/charge`);
                                        }}
                                    >
                                        Post charge
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        disabled={chargeForm.processing}
                                        onClick={submitDiscount}
                                    >
                                        Give discount
                                    </Button>
                                </div>
                            </div>
                        )}

                        {(res.status === 'Checked in' || res.status === 'Checked out') && view.balance > 0 && (
                            <>
                                <form
                                    className="space-y-3"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        paymentForm.post(`${base}/${res.reservation_id}/payment`);
                                    }}
                                >
                                    <h3 className="font-semibold">Payment</h3>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <Field label="Amount" error={paymentForm.errors.amount}>
                                            <Input
                                                type="number"
                                                min="0.01"
                                                step="0.01"
                                                value={paymentForm.data.amount}
                                                onChange={(e) => paymentForm.setData('amount', e.target.value)}
                                            />
                                        </Field>
                                        <Field label="Method" error={paymentForm.errors.method}>
                                            <select
                                                className={selectClass}
                                                value={paymentForm.data.method}
                                                onChange={(e) => paymentForm.setData('method', e.target.value)}
                                            >
                                                {view.payMethods.map((m) => (
                                                    <option key={m} value={m}>
                                                        {m}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                    </div>
                                    <Field label="Reference" error={paymentForm.errors.reference}>
                                        <Input
                                            maxLength={64}
                                            value={paymentForm.data.reference}
                                            onChange={(e) => paymentForm.setData('reference', e.target.value)}
                                        />
                                    </Field>
                                    <Field label="Into" error={paymentForm.errors.cash_account}>
                                        <select
                                            className={selectClass}
                                            value={paymentForm.data.cash_account}
                                            onChange={(e) => paymentForm.setData('cash_account', e.target.value)}
                                        >
                                            {view.cashAccounts.map((acc) => (
                                                <option key={acc.value} value={acc.value}>
                                                    {acc.label}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Button type="submit" variant="secondary" disabled={paymentForm.processing}>
                                        Record payment
                                    </Button>
                                </form>

                                {res.status === 'Checked in' && (
                                    <form
                                        className="space-y-3"
                                        onSubmit={(e: FormEvent) => {
                                            e.preventDefault();
                                            if (window.confirm(`Move ${money(view.balance)} to the city ledger?`)) {
                                                cityLedgerForm.post(`${base}/${res.reservation_id}/city-ledger`);
                                            }
                                        }}
                                    >
                                        <h3 className="font-semibold">Bill to company (city ledger)</h3>
                                        <Field label="Company or agency" error={cityLedgerForm.errors.customer_id}>
                                            <select
                                                className={selectClass}
                                                value={cityLedgerForm.data.customer_id}
                                                onChange={(e) => cityLedgerForm.setData('customer_id', e.target.value)}
                                            >
                                                <option value="">Select…</option>
                                                {view.customers.map((c) => (
                                                    <option key={c.customer_id} value={c.customer_id}>
                                                        {c.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        <Button type="submit" variant="secondary" disabled={cityLedgerForm.processing}>
                                            Move {money(view.balance)} to their account
                                        </Button>
                                    </form>
                                )}
                            </>
                        )}

                        {view.balance < 0 && (
                            <div className="space-y-3">
                                <Field label={`Refund ${money(-view.balance)} from`} error={refundForm.errors.cash_account}>
                                    <select
                                        className={selectClass}
                                        value={refundForm.data.cash_account}
                                        onChange={(e) => refundForm.setData('cash_account', e.target.value)}
                                    >
                                        {view.cashAccounts.map((acc) => (
                                            <option key={acc.value} value={acc.value}>
                                                {acc.label}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    disabled={refundForm.processing}
                                    onClick={() => setOverrideTarget('refund')}
                                >
                                    Refund overpayment
                                </Button>
                            </div>
                        )}

                        {res.status === 'Checked in' && (
                            <div className="space-y-3">
                                <Button
                                    type="button"
                                    disabled={checkoutForm.processing}
                                    onClick={() => {
                                        if (
                                            window.confirm(
                                                `Check out ${res.guest_name}? Any room nights not charged yet are posted first. The balance must be zero.`,
                                            )
                                        ) {
                                            checkoutForm.post(`${base}/${res.reservation_id}/checkout`);
                                        }
                                    }}
                                >
                                    Check out
                                </Button>
                                <p className="flex flex-wrap gap-2 text-sm">
                                    <Link
                                        className={linkClass}
                                        href={`/log2/fleet/trips?new=1&reservation=${encodeURIComponent(res.reservation_id)}`}
                                    >
                                        Request airport transfer (LOG2)
                                    </Link>
                                    <span className={muted}>·</span>
                                    <Link className={linkClass} href="/log1/logistics/assets?tab=maintenance">
                                        Report a room problem (LOG1)
                                    </Link>
                                </p>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>

            <Dialog open={overrideTarget !== null} onOpenChange={(open) => !open && setOverrideTarget(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Manager approval required</DialogTitle>
                    </DialogHeader>
                    <form className="space-y-3" onSubmit={confirmOverride}>
                        <Field label="Manager username">
                            <Input
                                required
                                autoComplete="username"
                                value={managerUsername}
                                onChange={(e) => setManagerUsername(e.target.value)}
                            />
                        </Field>
                        <Field label="Manager 6-digit PIN">
                            <Input
                                required
                                type="password"
                                inputMode="numeric"
                                pattern="\d{6}"
                                maxLength={6}
                                value={managerPin}
                                onChange={(e) => setManagerPin(e.target.value)}
                            />
                        </Field>
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={() => setOverrideTarget(null)}>
                                Cancel
                            </Button>
                            <Button type="submit">Approve</Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

export default function Frontdesk({ tabs, tab, today, checkinTime, checkoutTime, view, data }: Props) {
    const auditForm = useForm({ date: today });

    return (
        <AppLayout>
            <Head title={`Front Desk | ${tabs[tab] ?? 'Front Desk'}`} />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap gap-2">
                        {Object.entries(tabs).map(([key, label]) => (
                            <Button key={key} asChild size="sm" variant={tab === key && !view ? 'default' : 'outline'}>
                                <Link href={`${base}?tab=${encodeURIComponent(key)}`}>{label}</Link>
                            </Button>
                        ))}
                    </div>
                    <span className={muted}>
                        {today} · check-in {checkinTime} · check-out {checkoutTime}
                    </span>
                </div>

                {view ? (
                    <FrontdeskDetail view={view} />
                ) : tab === 'reports' ? (
                    <Card>
                        <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle>Voids, discounts and refunds</CardTitle>
                            <Input
                                type="date"
                                className="w-auto"
                                aria-label="Day"
                                value={(data as ReportTabData).day}
                                onChange={(e) => router.get(base, { tab: 'reports', day: e.target.value })}
                            />
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {(data as ReportTabData).byClerk.length > 0 ? (
                                <dl className="grid gap-3 sm:grid-cols-3">
                                    {(data as ReportTabData).byClerk.map((item) => (
                                        <div key={item.clerk} className="rounded-lg border p-3">
                                            <dt className={muted}>{item.clerk}</dt>
                                            <dd className="text-lg font-semibold">{item.count} actions</dd>
                                            <dd className={muted}>{money(item.amount)} total</dd>
                                        </div>
                                    ))}
                                </dl>
                            ) : (
                                <p className={muted}>No discounts or refunds for this date.</p>
                            )}
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                    <thead className="border-b bg-muted/40">
                                        <tr>
                                            <th>Time</th>
                                            <th>Action</th>
                                            <th>Reservation</th>
                                            <th>Reason</th>
                                            <th>Requested by</th>
                                            <th>Approved by</th>
                                            <th className="text-right">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {(data as ReportTabData).actions.map((event, idx) => (
                                            <tr key={idx} className="border-b last:border-0">
                                                <td>{event.event_at}</td>
                                                <td>{event.action}</td>
                                                <td>{event.reference}</td>
                                                <td>{event.reason}</td>
                                                <td>{event.requested_by ?? '—'}</td>
                                                <td>{event.approved_by ?? 'Within limit'}</td>
                                                <td className="text-right tabular-nums">{money(event.amount)}</td>
                                            </tr>
                                        ))}
                                        {(data as ReportTabData).actions.length === 0 && (
                                            <tr>
                                                <td colSpan={7} className={muted}>
                                                    No discounts or refunds for this date.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                ) : tab === 'audit' ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>Night audit</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className={muted}>
                                Run the night audit once each night, before midnight or the next morning. It posts one room charge per in-house guest for that night (never twice) and plans the next day&apos;s stay-over cleaning.
                            </p>
                            <form
                                className="flex flex-wrap items-center gap-3"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    auditForm.post(`${base}/night-audit`);
                                }}
                            >
                                <label className="flex items-center gap-2 text-sm text-muted-foreground">
                                    Night of
                                    <Input
                                        type="date"
                                        className="w-auto"
                                        max={today}
                                        value={auditForm.data.date}
                                        onChange={(e) => auditForm.setData('date', e.target.value)}
                                    />
                                </label>
                                <Button type="submit" disabled={auditForm.processing}>
                                    Run night audit
                                </Button>
                            </form>
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                    <thead className="border-b bg-muted/40">
                                        <tr>
                                            <th>Room</th>
                                            <th>Guest stay</th>
                                            <th className="text-right">Rate</th>
                                            <th>Tonight</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {(data as AuditTabData).inhouse.map((r) => (
                                            <tr key={r.reservation_id} className="border-b last:border-0">
                                                <td>{r.room_no}</td>
                                                <td>
                                                    <Link className={linkClass} href={`${base}?id=${encodeURIComponent(r.reservation_id)}`}>
                                                        {r.res_no}
                                                    </Link>{' '}
                                                    · until {r.departure}
                                                </td>
                                                <td className="text-right tabular-nums">{money(r.rate)}</td>
                                                <td>
                                                    <Badge variant={r.charged ? 'default' : 'outline'}>
                                                        {r.charged ? 'Posted' : 'Pending'}
                                                    </Badge>
                                                </td>
                                            </tr>
                                        ))}
                                        {(data as AuditTabData).inhouse.length === 0 && (
                                            <tr>
                                                <td colSpan={4} className={muted}>
                                                    Nobody in house.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                            {(data as AuditTabData).noShows.length > 0 && (
                                <div className="space-y-2 pt-2">
                                    <h3 className="text-sm font-semibold">Did not arrive</h3>
                                    {(data as AuditTabData).noShows.map((n) => (
                                        <div key={n.reservation_id} className="flex flex-wrap items-center justify-between gap-2 rounded border px-3 py-2 text-sm">
                                            <strong>
                                                {n.res_no} · {n.guest_name}
                                            </strong>
                                            <span>
                                                Expected {n.arrival} ·{' '}
                                                <Link className={linkClass} href={`/core1/hotel/reservations?id=${encodeURIComponent(n.reservation_id)}`}>
                                                    mark no-show or cancel
                                                </Link>
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                ) : (
                    <Card>
                        <CardHeader>
                            <CardTitle>{tabs[tab]}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                    <thead className="border-b bg-muted/40">
                                        <tr>
                                            <th>Guest</th>
                                            <th>Stay</th>
                                            <th>Room</th>
                                            <th className="text-right">Balance</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {(data as ListTabData).reservations.map((r) => (
                                            <tr key={r.reservation_id} className="border-b last:border-0">
                                                <td>
                                                    <strong>{r.guest_name}</strong> {Boolean(r.vip) && <Badge variant="secondary">VIP</Badge>}
                                                    <div className={muted}>{r.res_no}</div>
                                                </td>
                                                <td>
                                                    {r.arrival} → {r.departure}{' '}
                                                    {tab === 'arrivals' && r.arrival < today && <Badge variant="destructive">Overdue</Badge>}
                                                </td>
                                                <td>
                                                    {r.code}
                                                    {r.room_no ? (
                                                        <>
                                                            {' · '}
                                                            {r.room_no}{' '}
                                                            {tab === 'arrivals' && r.housekeeping_status && (
                                                                <Badge variant="outline">{r.housekeeping_status}</Badge>
                                                            )}
                                                        </>
                                                    ) : (
                                                        <span className={muted}> · not assigned</span>
                                                    )}
                                                </td>
                                                <td className="text-right tabular-nums">{money(r.balance ?? 0)}</td>
                                                <td>
                                                    <Button asChild size="sm" variant="outline">
                                                        <Link href={`${base}?id=${encodeURIComponent(r.reservation_id)}`}>
                                                            {tab === 'arrivals' ? 'Check in' : tab === 'departures' ? 'Check out' : 'Folio'}
                                                        </Link>
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                        {(data as ListTabData).reservations.length === 0 && (
                                            <tr>
                                                <td colSpan={5} className={muted}>
                                                    Nobody here right now.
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
