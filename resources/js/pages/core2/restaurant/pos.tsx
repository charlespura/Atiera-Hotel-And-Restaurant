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

type Outlet = { outlet_id: string; name: string };
type TableRow = { table_id: string; name: string; seats: number };
type InhouseGuest = { reservation_id: string; room_no: string | null; guest_name: string };
type MenuItem = { menu_item_id: string; name: string; category: string; price: Money };
type Option = { value: string; label: string };

type OrderRow = {
    order_id: string;
    order_no: string;
    outlet_id: string;
    outlet: string;
    order_type: string;
    source?: string | null;
    table_id: string | null;
    table_name: string | null;
    reservation_id: string | null;
    room_no: string | null;
    guest_name: string | null;
    covers: number;
    subtotal: Money;
    discount: Money;
    discount_reason: string | null;
    service_charge: Money;
    total: Money;
    status: string;
    payment_method: string | null;
    opened_at?: string;
    closed_at?: string;
};

type OrderLine = {
    line_id: string;
    menu_item_id: string;
    name: string;
    kind: string;
    qty: number;
    unit_price: Money;
    notes: string | null;
    sent_at: string | null;
    kitchen_status: string;
    qr_order_id?: string | null;
};

type OrderViewData = {
    order: OrderRow;
    lines: OrderLine[];
    menu: MenuItem[];
    photos: Record<string, string>;
    cashAccounts: Option[];
    inhouseGuests: InhouseGuest[];
    discountLimitPercent: number;
};

type FloorTabData = {
    tables: TableRow[];
    openOrders: OrderRow[];
    inhouseGuests: InhouseGuest[];
};

type SalesTabData = {
    day: string;
    sales: OrderRow[];
    actions: {
        event_at: string;
        action: string;
        reference: string;
        item: string;
        amount: Money;
        reason: string | null;
        requested_by: string | null;
        approved_by: string | null;
    }[];
};

type Props = {
    tabs: Record<string, string>;
    tab: string;
    outlets: Outlet[];
    outletId: string;
    canUse: boolean;
    canSupervise: boolean;
    hasOrder: boolean;
    data: OrderViewData | FloorTabData | SalesTabData;
};

const base = '/core2/restaurant/pos';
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

function OrderScreen({ data, canUse }: { data: OrderViewData; canUse: boolean }) {
    const { order, lines, menu, photos, cashAccounts, inhouseGuests, discountLimitPercent } = data;
    const isOpen = order.status === 'Open';

    const [overrideState, setOverrideState] = useState<
        | { type: 'void_line'; lineId: string }
        | { type: 'void_order' }
        | { type: 'discount' }
        | null
    >(null);
    const [voidReason, setVoidReason] = useState('');
    const [managerUsername, setManagerUsername] = useState('');
    const [managerPin, setManagerPin] = useState('');

    const addForm = useForm({
        menu_item_id: menu[0]?.menu_item_id ?? '',
        qty: '1',
        notes: '',
    });

    const discountForm = useForm({
        kind: 'percent' as 'percent' | 'amount',
        value: '',
        reason: '',
        manager_username: '',
        manager_pin: '',
    });

    const payForm = useForm({
        method: 'Cash',
        tendered: String(order.total),
        reference: '',
        cash_account: '1000',
    });

    const roomForm = useForm({
        reservation_id: order.reservation_id ?? '',
    });

    const submitDiscount = (e: FormEvent) => {
        e.preventDefault();
        const subtotal = Number(order.subtotal);
        const val = Number(discountForm.data.value || 0);
        const amt = discountForm.data.kind === 'percent' ? (subtotal * Math.min(100, val)) / 100 : val;
        if (amt > (subtotal * discountLimitPercent) / 100) {
            setOverrideState({ type: 'discount' });
            return;
        }
        discountForm.post(`${base}/${order.order_id}/discount`);
    };

    const submitOverride = (e: FormEvent) => {
        e.preventDefault();
        if (!overrideState) {
            return;
        }
        if (overrideState.type === 'discount') {
            discountForm.transform((d) => ({ ...d, manager_username: managerUsername, manager_pin: managerPin }));
            discountForm.post(`${base}/${order.order_id}/discount`, { onSuccess: () => setOverrideState(null) });
        } else if (overrideState.type === 'void_line') {
            router.post(
                `${base}/${order.order_id}/lines/${overrideState.lineId}/void`,
                { reason: voidReason, manager_username: managerUsername, manager_pin: managerPin },
                { onSuccess: () => setOverrideState(null) },
            );
        } else {
            router.post(
                `${base}/${order.order_id}/void`,
                { reason: voidReason, manager_username: managerUsername, manager_pin: managerPin },
                { onSuccess: () => setOverrideState(null) },
            );
        }
    };

    const unsentCount = lines.filter((l) => !l.sent_at && l.kitchen_status === 'New').length;
    const readyCount = lines.filter((l) => l.kitchen_status === 'Ready').length;

    return (
        <div className="space-y-4">
            <p>
                <Link className={linkClass} href={`${base}?outlet=${encodeURIComponent(order.outlet_id)}`}>
                    ← Tables and orders
                </Link>
            </p>

            <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <div className="space-y-4">
                    <Card>
                        <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle className="flex flex-wrap items-center gap-2">
                                <span>{order.order_no}</span>
                                <Badge>{order.status}</Badge>
                                <Badge variant="outline">{order.order_type}</Badge>
                                {order.source && <Badge variant="secondary">{order.source} order</Badge>}
                            </CardTitle>
                            <span className={muted}>
                                {order.table_name ? `Table ${order.table_name}` : order.room_no ? `Room ${order.room_no}` : order.guest_name} ·{' '}
                                {order.covers} cover(s)
                            </span>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                    <thead className="border-b bg-muted/40">
                                        <tr>
                                            <th>Dish</th>
                                            <th className="text-right">Qty</th>
                                            <th className="text-right">Amount</th>
                                            <th>Kitchen</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {lines.map((line) => (
                                            <tr key={line.line_id} className="border-b last:border-0">
                                                <td>
                                                    <div className="flex items-center gap-2">
                                                        {photos[line.menu_item_id] && (
                                                            <img src={photos[line.menu_item_id]} alt="" className="h-8 w-8 rounded object-cover" />
                                                        )}
                                                        <div>
                                                            <strong>{line.name}</strong>
                                                            {line.qr_order_id && <Badge variant="secondary" className="ml-2">QR</Badge>}
                                                            {line.notes && <div className={muted}>{line.notes}</div>}
                                                        </div>
                                                    </div>
                                                </td>
                                                <td className="text-right tabular-nums">{line.qty}</td>
                                                <td className="text-right tabular-nums">
                                                    {money(Number(line.qty) * Number(line.unit_price))}
                                                </td>
                                                <td>
                                                    <Badge variant={line.kitchen_status === 'Void' ? 'destructive' : 'outline'}>
                                                        {line.kitchen_status}
                                                    </Badge>
                                                </td>
                                                <td className="text-right">
                                                    {isOpen && canUse && !line.sent_at && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() => router.delete(`${base}/${order.order_id}/lines/${line.line_id}`)}
                                                        >
                                                            Remove
                                                        </Button>
                                                    )}
                                                    {isOpen && canUse && line.sent_at && line.kitchen_status !== 'Void' && (
                                                        <Button
                                                            size="sm"
                                                            variant="destructive"
                                                            onClick={() => {
                                                                setVoidReason('');
                                                                setOverrideState({ type: 'void_line', lineId: line.line_id });
                                                            }}
                                                        >
                                                            Void
                                                        </Button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                        {lines.length === 0 && (
                                            <tr>
                                                <td colSpan={5} className={muted}>
                                                    No dishes yet. Add one below.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                    <tfoot className="border-t bg-muted/20 text-sm">
                                        <tr>
                                            <td colSpan={2}>Subtotal</td>
                                            <td className="text-right tabular-nums">{money(order.subtotal)}</td>
                                            <td colSpan={2}></td>
                                        </tr>
                                        {Number(order.discount) > 0 && (
                                            <tr>
                                                <td colSpan={2}>Discount ({order.discount_reason})</td>
                                                <td className="text-right tabular-nums">-{money(order.discount)}</td>
                                                <td colSpan={2}></td>
                                            </tr>
                                        )}
                                        {Number(order.service_charge) > 0 && (
                                            <tr>
                                                <td colSpan={2}>Service charge</td>
                                                <td className="text-right tabular-nums">{money(order.service_charge)}</td>
                                                <td colSpan={2}></td>
                                            </tr>
                                        )}
                                        <tr className="font-semibold">
                                            <td colSpan={2}>Total (VAT incl.)</td>
                                            <td className="text-right tabular-nums">{money(order.total)}</td>
                                            <td colSpan={2}></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>

                            {isOpen && canUse && (
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        disabled={unsentCount === 0}
                                        onClick={() => router.post(`${base}/${order.order_id}/send`)}
                                    >
                                        Send to kitchen ({unsentCount})
                                    </Button>
                                    {readyCount > 0 && (
                                        <Button
                                            variant="secondary"
                                            onClick={() => router.post(`${base}/${order.order_id}/served`)}
                                        >
                                            Mark ready dishes served ({readyCount})
                                        </Button>
                                    )}
                                </div>
                            )}

                            {isOpen && canUse && (
                                <form
                                    className="flex flex-wrap items-end gap-2 border-t pt-4"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        addForm.post(`${base}/${order.order_id}/lines`, {
                                            onSuccess: () => addForm.setData({ ...addForm.data, qty: '1', notes: '' }),
                                        });
                                    }}
                                >
                                    <Field label="Dish">
                                        <select
                                            className={selectClass}
                                            value={addForm.data.menu_item_id}
                                            onChange={(e) => addForm.setData('menu_item_id', e.target.value)}
                                        >
                                            {menu.map((m) => (
                                                <option key={m.menu_item_id} value={m.menu_item_id}>
                                                    {m.category}: {m.name} · {money(m.price)}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Field label="Qty">
                                        <Input
                                            type="number"
                                            min={1}
                                            max={50}
                                            className="w-20"
                                            value={addForm.data.qty}
                                            onChange={(e) => addForm.setData('qty', e.target.value)}
                                        />
                                    </Field>
                                    <Field label="Notes (optional)">
                                        <Input
                                            maxLength={255}
                                            placeholder="No ice, less salt…"
                                            value={addForm.data.notes}
                                            onChange={(e) => addForm.setData('notes', e.target.value)}
                                        />
                                    </Field>
                                    <Button type="submit" variant="secondary" disabled={addForm.processing}>
                                        Add dish
                                    </Button>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {isOpen && canUse && (
                    <Card className="h-fit">
                        <CardContent className="space-y-6 pt-6">
                            <form className="space-y-3" onSubmit={submitDiscount}>
                                <h3 className="font-semibold">Discount</h3>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Field label="Type">
                                        <select
                                            className={selectClass}
                                            value={discountForm.data.kind}
                                            onChange={(e) => discountForm.setData('kind', e.target.value as 'percent' | 'amount')}
                                        >
                                            <option value="percent">Percent (%)</option>
                                            <option value="amount">Amount (₱)</option>
                                        </select>
                                    </Field>
                                    <Field label="Value" error={discountForm.errors.value}>
                                        <Input
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            required
                                            value={discountForm.data.value}
                                            onChange={(e) => discountForm.setData('value', e.target.value)}
                                        />
                                    </Field>
                                </div>
                                <Field label="Reason" error={discountForm.errors.reason}>
                                    <Input
                                        required
                                        maxLength={255}
                                        value={discountForm.data.reason}
                                        onChange={(e) => discountForm.setData('reason', e.target.value)}
                                    />
                                </Field>
                                <Button type="submit" variant="outline" disabled={discountForm.processing}>
                                    Apply discount
                                </Button>
                            </form>

                            <form
                                className="space-y-3 border-t pt-4"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    payForm.post(`${base}/${order.order_id}/pay`);
                                }}
                            >
                                <h3 className="font-semibold">Pay bill</h3>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Field label="Method">
                                        <select
                                            className={selectClass}
                                            value={payForm.data.method}
                                            onChange={(e) => payForm.setData('method', e.target.value)}
                                        >
                                            {['Cash', 'Card', 'E-wallet'].map((m) => (
                                                <option key={m} value={m}>
                                                    {m}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Field label="Tendered" error={payForm.errors.tendered}>
                                        <Input
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            value={payForm.data.tendered}
                                            onChange={(e) => payForm.setData('tendered', e.target.value)}
                                        />
                                    </Field>
                                </div>
                                <Field label="Reference (card/e-wallet)" error={payForm.errors.reference}>
                                    <Input
                                        maxLength={64}
                                        value={payForm.data.reference}
                                        onChange={(e) => payForm.setData('reference', e.target.value)}
                                    />
                                </Field>
                                <Field label="Cash / bank account">
                                    <select
                                        className={selectClass}
                                        value={payForm.data.cash_account}
                                        onChange={(e) => payForm.setData('cash_account', e.target.value)}
                                    >
                                        {cashAccounts.map((acc) => (
                                            <option key={acc.value} value={acc.value}>
                                                {acc.label}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Button type="submit" disabled={payForm.processing}>
                                    Close &amp; Pay {money(order.total)}
                                </Button>
                            </form>

                            <form
                                className="space-y-3 border-t pt-4"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    roomForm.post(`${base}/${order.order_id}/room`);
                                }}
                            >
                                <h3 className="font-semibold">Charge to room</h3>
                                <Field label="In-house guest" error={roomForm.errors.reservation_id}>
                                    <select
                                        className={selectClass}
                                        value={roomForm.data.reservation_id}
                                        onChange={(e) => roomForm.setData('reservation_id', e.target.value)}
                                    >
                                        <option value="">Select in-house guest…</option>
                                        {inhouseGuests.map((g) => (
                                            <option key={g.reservation_id} value={g.reservation_id}>
                                                Room {g.room_no ?? '?'} · {g.guest_name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Button type="submit" variant="secondary" disabled={roomForm.processing}>
                                    Post to room folio
                                </Button>
                            </form>

                            <div className="border-t pt-4">
                                <Button
                                    type="button"
                                    variant="destructive"
                                    onClick={() => {
                                        setVoidReason('');
                                        setOverrideState({ type: 'void_order' });
                                    }}
                                >
                                    Void entire order
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>

            <Dialog open={overrideState !== null} onOpenChange={(open) => !open && setOverrideState(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Manager approval required</DialogTitle>
                    </DialogHeader>
                    <form className="space-y-3" onSubmit={submitOverride}>
                        {overrideState?.type !== 'discount' && (
                            <Field label="Reason for void">
                                <Input required maxLength={255} value={voidReason} onChange={(e) => setVoidReason(e.target.value)} />
                            </Field>
                        )}
                        <Field label="Manager username">
                            <Input required value={managerUsername} onChange={(e) => setManagerUsername(e.target.value)} />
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
                            <Button type="button" variant="outline" onClick={() => setOverrideState(null)}>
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

export default function Pos({ tabs, tab, outlets, outletId, canUse, hasOrder, data }: Props) {
    const floorData = !hasOrder && tab === 'floor' ? (data as FloorTabData) : null;
    const salesData = !hasOrder && tab === 'sales' ? (data as SalesTabData) : null;

    const openForm = useForm({
        outlet_id: outletId,
        order_type: 'Dine-in',
        table_id: '',
        reservation_id: '',
        guest_name: '',
        covers: '2',
    });

    return (
        <AppLayout>
            <Head title={`POS | ${tabs[tab] ?? 'POS'}`} />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap gap-2">
                        {Object.entries(tabs).map(([key, label]) => (
                            <Button key={key} asChild size="sm" variant={tab === key && !hasOrder ? 'default' : 'outline'}>
                                <Link href={`${base}?outlet=${encodeURIComponent(outletId)}&tab=${encodeURIComponent(key)}`}>{label}</Link>
                            </Button>
                        ))}
                    </div>
                    <select
                        aria-label="Outlet"
                        className="h-9 rounded-md border bg-background px-3 text-sm"
                        value={outletId}
                        onChange={(e) => router.get(base, { outlet: e.target.value, tab })}
                    >
                        {outlets.map((o) => (
                            <option key={o.outlet_id} value={o.outlet_id}>
                                {o.name}
                            </option>
                        ))}
                    </select>
                </div>

                {hasOrder ? (
                    <OrderScreen data={data as OrderViewData} canUse={canUse} />
                ) : tab === 'sales' && salesData ? (
                    <div className="space-y-4">
                        <Card>
                            <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                                <CardTitle>Closed bills</CardTitle>
                                <Input
                                    type="date"
                                    className="w-auto"
                                    value={salesData.day}
                                    onChange={(e) => router.get(base, { outlet: outletId, tab: 'sales', day: e.target.value })}
                                />
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto rounded-md border">
                                    <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                        <thead className="border-b bg-muted/40">
                                            <tr>
                                                <th>Order</th>
                                                <th>Type</th>
                                                <th>Guest</th>
                                                <th>Payment</th>
                                                <th className="text-right">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {salesData.sales.map((s) => (
                                                <tr key={s.order_id} className="border-b last:border-0">
                                                    <td>
                                                        <Link className={linkClass} href={`${base}?outlet=${encodeURIComponent(outletId)}&order=${encodeURIComponent(s.order_id)}`}>
                                                            {s.order_no}
                                                        </Link>
                                                    </td>
                                                    <td>{s.order_type}</td>
                                                    <td>{s.guest_name ?? '—'}</td>
                                                    <td>{s.payment_method ?? s.status}</td>
                                                    <td className="text-right tabular-nums">{money(s.total)}</td>
                                                </tr>
                                            ))}
                                            {salesData.sales.length === 0 && (
                                                <tr>
                                                    <td colSpan={5} className={muted}>
                                                        No closed sales on this day.
                                                    </td>
                                                </tr>
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Voids and discounts</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto rounded-md border">
                                    <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                        <thead className="border-b bg-muted/40">
                                            <tr>
                                                <th>Time</th>
                                                <th>Action</th>
                                                <th>Order</th>
                                                <th>Item</th>
                                                <th>Reason</th>
                                                <th>Approved by</th>
                                                <th className="text-right">Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {salesData.actions.map((a, idx) => (
                                                <tr key={idx} className="border-b last:border-0">
                                                    <td>{a.event_at}</td>
                                                    <td>{a.action}</td>
                                                    <td>{a.reference}</td>
                                                    <td>{a.item}</td>
                                                    <td>{a.reason ?? '—'}</td>
                                                    <td>{a.approved_by ?? 'Within limit'}</td>
                                                    <td className="text-right tabular-nums">{money(a.amount)}</td>
                                                </tr>
                                            ))}
                                            {salesData.actions.length === 0 && (
                                                <tr>
                                                    <td colSpan={7} className={muted}>
                                                        No voids or discounts on this day.
                                                    </td>
                                                </tr>
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                ) : (
                    floorData && (
                        <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                            <Card>
                                <CardHeader>
                                    <CardTitle>Open orders</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <div className="overflow-x-auto rounded-md border">
                                        <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                            <thead className="border-b bg-muted/40">
                                                <tr>
                                                    <th>Order</th>
                                                    <th>Where</th>
                                                    <th>Guest</th>
                                                    <th className="text-right">Total</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {floorData.openOrders.map((o) => (
                                                    <tr key={o.order_id} className="border-b last:border-0">
                                                        <td>
                                                            <Link
                                                                className={linkClass}
                                                                href={`${base}?outlet=${encodeURIComponent(outletId)}&order=${encodeURIComponent(o.order_id)}`}
                                                            >
                                                                <strong>{o.order_no}</strong>
                                                            </Link>
                                                            <div className={muted}>{o.order_type}</div>
                                                        </td>
                                                        <td>
                                                            {o.table_name ? `Table ${o.table_name}` : o.room_no ? `Room ${o.room_no}` : 'Counter'}
                                                        </td>
                                                        <td>{o.guest_name ?? '—'}</td>
                                                        <td className="text-right tabular-nums">{money(o.total)}</td>
                                                    </tr>
                                                ))}
                                                {floorData.openOrders.length === 0 && (
                                                    <tr>
                                                        <td colSpan={4} className={muted}>
                                                            No open orders in this outlet.
                                                        </td>
                                                    </tr>
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </CardContent>
                            </Card>

                            {canUse && (
                                <Card className="h-fit">
                                    <CardHeader>
                                        <CardTitle>Open an order</CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <form
                                            className="space-y-3"
                                            onSubmit={(e: FormEvent) => {
                                                e.preventDefault();
                                                openForm.post(`${base}/open`);
                                            }}
                                        >
                                            <Field label="Order type">
                                                <select
                                                    className={selectClass}
                                                    value={openForm.data.order_type}
                                                    onChange={(e) => openForm.setData('order_type', e.target.value)}
                                                >
                                                    {['Dine-in', 'Take-out', 'Room service'].map((t) => (
                                                        <option key={t} value={t}>
                                                            {t}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                            {openForm.data.order_type === 'Dine-in' && (
                                                <Field label="Table" error={openForm.errors.table_id}>
                                                    <select
                                                        className={selectClass}
                                                        required
                                                        value={openForm.data.table_id}
                                                        onChange={(e) => openForm.setData('table_id', e.target.value)}
                                                    >
                                                        <option value="">Select table…</option>
                                                        {floorData.tables.map((t) => (
                                                            <option key={t.table_id} value={t.table_id}>
                                                                {t.name} ({t.seats} seats)
                                                            </option>
                                                        ))}
                                                    </select>
                                                </Field>
                                            )}
                                            {openForm.data.order_type === 'Room service' && (
                                                <Field label="In-house guest" error={openForm.errors.reservation_id}>
                                                    <select
                                                        className={selectClass}
                                                        required
                                                        value={openForm.data.reservation_id}
                                                        onChange={(e) => openForm.setData('reservation_id', e.target.value)}
                                                    >
                                                        <option value="">Select in-house guest…</option>
                                                        {floorData.inhouseGuests.map((g) => (
                                                            <option key={g.reservation_id} value={g.reservation_id}>
                                                                Room {g.room_no ?? '?'} · {g.guest_name}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </Field>
                                            )}
                                            <div className="grid gap-3 sm:grid-cols-2">
                                                <Field label="Guest name (optional)">
                                                    <Input
                                                        maxLength={120}
                                                        value={openForm.data.guest_name}
                                                        onChange={(e) => openForm.setData('guest_name', e.target.value)}
                                                    />
                                                </Field>
                                                <Field label="Covers">
                                                    <Input
                                                        type="number"
                                                        min={1}
                                                        max={60}
                                                        value={openForm.data.covers}
                                                        onChange={(e) => openForm.setData('covers', e.target.value)}
                                                    />
                                                </Field>
                                            </div>
                                            <Button type="submit" disabled={openForm.processing}>
                                                Open order
                                            </Button>
                                        </form>
                                    </CardContent>
                                </Card>
                            )}
                        </div>
                    )
                )}
            </div>
        </AppLayout>
    );
}
