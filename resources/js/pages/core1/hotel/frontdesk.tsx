import { tk, t as translate  } from '@/lib/i18n';
import { DataTable, EmptyState } from '@/components/erp';
import { LoyaltyCard, UsePoints } from '@/components/erp/loyalty-card';
import type { LoyaltyMember, PendingCode, PointsUse } from '@/components/erp/loyalty-card';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { newFormKey } from '@/lib/form-key';
import { whole } from '@/lib/format';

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

type LoyaltyData = {
    enabled: boolean;
    member: LoyaltyMember | null;
    earned: number;
    use: PointsUse | null;
    pending: PendingCode | null;
    enroll: string | null;
};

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
    loyalty: LoyaltyData;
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

/** The guest's points on the stay page: who they are, what they have, and what the stay earned or will earn. */
function LoyaltyPanel({ loyalty, status, address }: { loyalty: LoyaltyData; status: string; address: string }) {
    const { member } = loyalty;
    if (!member && (!loyalty.enabled || !loyalty.enroll)) {
        return null;
    }
    return (
        <div className="space-y-3">
            <h3 className="font-semibold">{translate("Loyalty points")}</h3>
            {member ? (
                <LoyaltyCard member={member}>
                    {loyalty.earned > 0 ? (
                        <p className={muted}>{translate("This stay earned :points points.", { points: whole(loyalty.earned) })}</p>
                    ) : status === 'Checked in' && loyalty.enabled && member.status === 'Active' ? (
                        <p className={muted}>{translate("This stay earns points at check-out, for what the guest pays.")}</p>
                    ) : null}
                    {status === 'Checked in' && loyalty.use && (
                        <UsePoints
                            key={`${loyalty.use.max}-${loyalty.pending?.points ?? 0}`}
                            address={address}
                            use={loyalty.use}
                            pending={loyalty.pending}
                        />
                    )}
                </LoyaltyCard>
            ) : (
                <p className={muted}>
                    {translate("Not a loyalty member.")}{' '}
                    {loyalty.enroll && <Link className={linkClass} href={loyalty.enroll}>{translate("Enroll")}</Link>}
                </p>
            )}
        </div>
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
        form_key: newFormKey(),
    });
    // A new key after each success, so the next charge or payment is a new folio line (a resent form is not).
    const renewChargeKey = () => chargeForm.setData('form_key', newFormKey());

    const paymentForm = useForm({
        amount: view.balance > 0 ? view.balance.toFixed(2) : '',
        method: 'Card',
        reference: '',
        cash_account: '1000',
        form_key: newFormKey(),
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
        chargeForm.post(`${base}/${res.reservation_id}/charge`, { onSuccess: renewChargeKey });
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
                onSuccess: () => {
                    setOverrideTarget(null);
                    renewChargeKey();
                },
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
                    {translate("← Front desk")}</Link>
                <span className={muted}>{translate("·")}</span>
                <Link className={linkClass} href={`/core1/hotel/reservations?id=${encodeURIComponent(res.reservation_id)}`}>
                    {translate("Reservation")}</Link>
            </p>

            <div className="hr-split hr-split-form">
                <Card>
                    <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="flex flex-wrap items-center gap-2">
                            <span>
                                {res.guest_name}  {translate("·")} {res.room_no ? translate("Room :value1", { value1: res.room_no }) : res.type_name}
                            </span>
                            <Badge>{res.status}</Badge>
                        </CardTitle>
                        <span className={muted}>
                            {res.res_no}  {translate("·")} {res.arrival} → {res.departure}  {translate("·")} {money(res.rate)}{translate("/night")}</span>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {res.special_requests && (
                            <p className="rounded-md border bg-muted/40 px-3 py-2 text-sm">{translate("Requests:")} {res.special_requests}</p>
                        )}
                        <DataTable label={translate("Folio")} rows={view.items} rowKey={(item) => String(item.item_id)} empty={translate("No charges yet. Room nights are posted by the night audit and at check-out.")} columns={[
    { label: translate("Date"), cell: (item) => item.posted_date },
    { label: translate("Item"), cell: (item) => <><div>{item.description}</div><div className={muted}>{item.kind}{item.requested_by ? translate(" · requested by :value1:value2", { value1: item.requester_name ?? '—', value2: item.approved_by ? ` · approved by ${item.approver_name ?? '—'}` : ' · within limit' }) : ''}</div></> },
    { label: translate("Method"), cell: (item) => [item.method, item.reference_no].filter(Boolean).join(' ') },
    { label: translate("Charges"), numeric: true, cell: (item) => Number(item.amount) > 0 ? money(Number(item.amount)) : '' },
    { label: translate("Payments"), numeric: true, cell: (item) => Number(item.amount) < 0 ? money(-Number(item.amount)) : '' },
]} footer={<tr className="border-t bg-muted/20 font-semibold"><td colSpan={3}>{translate("Balance (VAT included)")}</td><td colSpan={2} className="text-right tabular-nums">{money(view.balance)}</td></tr>} />
                        {view.feedbackLink && (
                            <p className={muted}>{translate("Feedback link for the guest:")} {view.feedbackLink}</p>
                        )}
                    </CardContent>
                </Card>

                <Card className="h-fit">
                    <CardContent className="space-y-6 pt-6">
                        <LoyaltyPanel loyalty={view.loyalty} status={res.status} address={`${base}/${res.reservation_id}/points`} />

                        {res.status === 'Confirmed' && (
                            <div className="space-y-3">
                                <h3 className="font-semibold">{translate("Check in")}</h3>
                                {res.arrival > view.today ? (
                                    <p className={muted}>{translate("Arrives on")} {res.arrival}.</p>
                                ) : (
                                    <form
                                        className="space-y-3"
                                        onSubmit={(e: FormEvent) => {
                                            e.preventDefault();
                                            checkInForm.post(`${base}/${res.reservation_id}/checkin`);
                                        }}
                                    >
                                        <Field label={translate("Room (clean and free)")} error={checkInForm.errors.room_id}>
                                            <select
                                                className={selectClass}
                                                required
                                                value={checkInForm.data.room_id}
                                                onChange={(e) => checkInForm.setData('room_id', e.target.value)}
                                            >
                                                <option value="">{translate("Select room…")}</option>
                                                {view.cleanRooms.map((room) => (
                                                    <option key={room.room_id} value={room.room_id}>
                                                        {translate("Room")} {room.room_no}  {translate("·")} {room.housekeeping_status}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <Field label={translate("ID type")} error={checkInForm.errors.id_type}>
                                                <select
                                                    className={selectClass}
                                                    value={checkInForm.data.id_type}
                                                    onChange={(e) => checkInForm.setData('id_type', e.target.value)}
                                                >
                                                    <option value="">—</option>
                                                    {[tk('Passport'), tk("Driver's license"), tk('UMID'), tk('PhilSys ID'), tk('Other')].map((t) => (
                                                        <option key={t} value={t}>
                                                            {translate(t, undefined, 'status')}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                            <Field label={translate("ID number (stored encrypted)")} error={checkInForm.errors.id_number}>
                                                <Input
                                                    maxLength={60}
                                                    autoComplete="off"
                                                    value={checkInForm.data.id_number}
                                                    onChange={(e) => checkInForm.setData('id_number', e.target.value)}
                                                />
                                            </Field>
                                        </div>
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <Field label={translate("Nationality")} error={checkInForm.errors.nationality}>
                                                <Input
                                                    maxLength={60}
                                                    value={checkInForm.data.nationality}
                                                    onChange={(e) => checkInForm.setData('nationality', e.target.value)}
                                                />
                                            </Field>
                                            <Field label={translate("Address")} error={checkInForm.errors.address}>
                                                <Input
                                                    maxLength={255}
                                                    value={checkInForm.data.address}
                                                    onChange={(e) => checkInForm.setData('address', e.target.value)}
                                                />
                                            </Field>
                                        </div>
                                        {view.cleanRooms.length === 0 && (
                                            <EmptyState>
                                                {translate("No clean")} {res.type_name}  {translate("room is free. Ask housekeeping to finish one.")}</EmptyState>
                                        )}
                                        <Button type="submit" disabled={checkInForm.processing}>
                                            {translate("Check in")}</Button>
                                    </form>
                                )}
                            </div>
                        )}

                        {res.status === 'Checked in' && (
                            <div className="space-y-3">
                                <h3 className="font-semibold">{translate("Post a charge")}</h3>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Field label={translate("Kind")} error={chargeForm.errors.kind}>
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
                                    <Field label={translate("Amount (VAT incl.)")} error={chargeForm.errors.amount}>
                                        <Input
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            value={chargeForm.data.amount}
                                            onChange={(e) => chargeForm.setData('amount', e.target.value)}
                                        />
                                    </Field>
                                </div>
                                <Field label={translate("Description / discount reason")} error={chargeForm.errors.description}>
                                    <Input
                                        maxLength={200}
                                        placeholder={translate("Late check-out, laundry, minibar…")}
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
                                            chargeForm.post(`${base}/${res.reservation_id}/charge`, { onSuccess: renewChargeKey });
                                        }}
                                    >
                                        {translate("Post charge")}</Button>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        disabled={chargeForm.processing}
                                        onClick={submitDiscount}
                                    >
                                        {translate("Give discount")}</Button>
                                </div>
                            </div>
                        )}

                        {(res.status === 'Checked in' || res.status === 'Checked out') && view.balance > 0 && (
                            <>
                                <form
                                    className="space-y-3"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        paymentForm.post(`${base}/${res.reservation_id}/payment`, {
                                            onSuccess: () => paymentForm.setData('form_key', newFormKey()),
                                        });
                                    }}
                                >
                                    <h3 className="font-semibold">{translate("Payment")}</h3>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <Field label={translate("Amount")} error={paymentForm.errors.amount}>
                                            <Input
                                                type="number"
                                                min="0.01"
                                                step="0.01"
                                                value={paymentForm.data.amount}
                                                onChange={(e) => paymentForm.setData('amount', e.target.value)}
                                            />
                                        </Field>
                                        <Field label={translate("Method")} error={paymentForm.errors.method}>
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
                                    <Field label={translate("Reference")} error={paymentForm.errors.reference}>
                                        <Input
                                            maxLength={64}
                                            value={paymentForm.data.reference}
                                            onChange={(e) => paymentForm.setData('reference', e.target.value)}
                                        />
                                    </Field>
                                    <Field label={translate("Into")} error={paymentForm.errors.cash_account}>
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
                                        {translate("Record payment")}</Button>
                                </form>

                                {res.status === 'Checked in' && (
                                    <form
                                        className="space-y-3"
                                        onSubmit={(e: FormEvent) => {
                                            e.preventDefault();
                                            if (window.confirm(translate("Move :value1 to the city ledger?", { value1: money(view.balance) }))) {
                                                cityLedgerForm.post(`${base}/${res.reservation_id}/city-ledger`);
                                            }
                                        }}
                                    >
                                        <h3 className="font-semibold">{translate("Bill to company (city ledger)")}</h3>
                                        <Field label={translate("Company or agency")} error={cityLedgerForm.errors.customer_id}>
                                            <select
                                                className={selectClass}
                                                value={cityLedgerForm.data.customer_id}
                                                onChange={(e) => cityLedgerForm.setData('customer_id', e.target.value)}
                                            >
                                                <option value="">{translate("Select…")}</option>
                                                {view.customers.map((c) => (
                                                    <option key={c.customer_id} value={c.customer_id}>
                                                        {c.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        <Button type="submit" variant="secondary" disabled={cityLedgerForm.processing}>
                                            {translate("Move")} {money(view.balance)}  {translate("to their account")}</Button>
                                    </form>
                                )}
                            </>
                        )}

                        {view.balance < 0 && (
                            <div className="space-y-3">
                                <Field label={translate("Refund :value1 from", { value1: money(-view.balance) })} error={refundForm.errors.cash_account}>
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
                                    {translate("Refund overpayment")}</Button>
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
                                                translate("Check out :value1? Any room nights not charged yet are posted first. The balance must be zero.", { value1: res.guest_name }),
                                            )
                                        ) {
                                            checkoutForm.post(`${base}/${res.reservation_id}/checkout`);
                                        }
                                    }}
                                >
                                    {translate("Check out")}</Button>
                                <p className="flex flex-wrap gap-2 text-sm">
                                    <Link
                                        className={linkClass}
                                        href={`/log2/fleet/trips?new=1&reservation=${encodeURIComponent(res.reservation_id)}`}
                                    >
                                        {translate("Request airport transfer (LOG2)")}</Link>
                                    <span className={muted}>{translate("·")}</span>
                                    <Link className={linkClass} href="/log1/logistics/assets?tab=maintenance">
                                        {translate("Report a room problem (LOG1)")}</Link>
                                </p>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>

            <Dialog open={overrideTarget !== null} onOpenChange={(open) => !open && setOverrideTarget(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{translate("Manager approval required")}</DialogTitle>
                    </DialogHeader>
                    <form className="space-y-3" onSubmit={confirmOverride}>
                        <Field label={translate("Manager username")}>
                            <Input
                                required
                                autoComplete="username"
                                value={managerUsername}
                                onChange={(e) => setManagerUsername(e.target.value)}
                            />
                        </Field>
                        <Field label={translate("Manager 6-digit PIN")}>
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
                                {translate("Cancel")}</Button>
                            <Button type="submit">{translate("Approve")}</Button>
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
            <Head title={translate("Front Desk | :value1", { value1: tabs[tab] ?? 'Front Desk' })} />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    {/* The module tabs are in main's tab row above the page (components/shell). */}
                    <span className={muted}>
                        {today}  {translate("· check-in")} {checkinTime}  {translate("· check-out")} {checkoutTime}
                    </span>
                </div>

                {view ? (
                    <FrontdeskDetail view={view} />
                ) : tab === 'reports' ? (
                    <Card>
                        <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle>{translate("Voids, discounts and refunds")}</CardTitle>
                            <Input
                                type="date"
                                className="w-auto"
                                aria-label={translate("Day")}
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
                                            <dd className="text-lg font-semibold">{item.count}  {translate("actions")}</dd>
                                            <dd className={muted}>{money(item.amount)}  {translate("total")}</dd>
                                        </div>
                                    ))}
                                </dl>
                            ) : (
                                <p className={muted}>{translate("No discounts or refunds for this date.")}</p>
                            )}
                            <DataTable label={translate("Discounts and refunds")} rows={(data as ReportTabData).actions} rowKey={(event) => JSON.stringify(event)} empty={translate("No discounts or refunds for this date.")} columns={[
    { label: translate("Time"), cell: (event) => event.event_at },
    { label: translate("Action"), cell: (event) => event.action },
    { label: translate("Reservation"), cell: (event) => event.reference },
    { label: translate("Reason"), cell: (event) => event.reason },
    { label: translate("Requested by"), cell: (event) => event.requested_by ?? '—' },
    { label: translate("Approved by"), cell: (event) => event.approved_by ?? 'Within limit' },
    { label: translate("Amount"), numeric: true, cell: (event) => money(event.amount) },
]} />
                        </CardContent>
                    </Card>
                ) : tab === 'audit' ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>{translate("Night audit")}</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className={muted}>
                                {translate("Run the night audit once each night, before midnight or the next morning. It posts one room charge per in-house guest for that night (never twice) and plans the next day's stay-over cleaning.")}</p>
                            <form
                                className="flex flex-wrap items-center gap-3"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    auditForm.post(`${base}/night-audit`);
                                }}
                            >
                                <label className="flex items-center gap-2 text-sm text-muted-foreground">
                                    {translate("Night of")}<Input
                                        type="date"
                                        className="w-auto"
                                        max={today}
                                        value={auditForm.data.date}
                                        onChange={(e) => auditForm.setData('date', e.target.value)}
                                    />
                                </label>
                                <Button type="submit" disabled={auditForm.processing}>
                                    {translate("Run night audit")}</Button>
                            </form>
                            <DataTable label={translate("In house tonight")} rows={(data as AuditTabData).inhouse} rowKey={(r) => String(r.reservation_id)} empty={translate("Nobody in house.")} columns={[
    { label: translate("Room"), cell: (r) => r.room_no },
    { label: translate("Guest stay"), cell: (r) => <><Link className={linkClass} href={`${base}?id=${encodeURIComponent(r.reservation_id)}`}>{r.res_no}</Link>  {translate("· until")} {r.departure}</> },
    { label: translate("Rate"), numeric: true, cell: (r) => money(r.rate) },
    { label: translate("Tonight"), cell: (r) => <Badge variant={r.charged ? 'default' : 'outline'}>{r.charged ? translate("Posted") : translate("Pending")}</Badge> },
]} />
                            {(data as AuditTabData).noShows.length > 0 && (
                                <div className="space-y-2 pt-2">
                                    <h3 className="text-sm font-semibold">{translate("Did not arrive")}</h3>
                                    {(data as AuditTabData).noShows.map((n) => (
                                        <div key={n.reservation_id} className="flex flex-wrap items-center justify-between gap-2 rounded border px-3 py-2 text-sm">
                                            <strong>
                                                {n.res_no}  {translate("·")} {n.guest_name}
                                            </strong>
                                            <span>
                                                {translate("Expected")} {n.arrival}  {translate("·")}{' '}
                                                <Link className={linkClass} href={`/core1/hotel/reservations?id=${encodeURIComponent(n.reservation_id)}`}>
                                                    {translate("mark no-show or cancel")}</Link>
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
                            <DataTable label={translate("Reservations")} rows={(data as ListTabData).reservations} rowKey={(r) => String(r.reservation_id)} empty={translate("Nobody here right now.")} columns={[
    { label: translate("Guest"), cell: (r) => <><strong>{r.guest_name}</strong> {Boolean(r.vip) && <Badge variant="secondary">{translate("VIP")}</Badge>}<div className={muted}>{r.res_no}</div></> },
    { label: translate("Stay"), cell: (r) => <>{r.arrival} → {r.departure} {tab === 'arrivals' && r.arrival < today && <Badge variant="destructive">{translate("Overdue")}</Badge>}</> },
    { label: translate("Room"), cell: (r) => <>{r.code}{r.room_no ? <>{translate(" · ")}{r.room_no} {tab === 'arrivals' && r.housekeeping_status && <Badge variant="outline">{r.housekeeping_status}</Badge>}</> : <span className={muted}>  {translate("· not assigned")}</span>}</> },
    { label: translate("Balance"), numeric: true, cell: (r) => money(r.balance ?? 0) },
    { label: translate("Actions"), cell: (r) => <Button asChild size="sm" variant="outline"><Link href={`${base}?id=${encodeURIComponent(r.reservation_id)}`}>{tab === 'arrivals' ? translate("Check in") : tab === 'departures' ? translate("Check out") : translate("Folio")}</Link></Button> },
]} />
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
