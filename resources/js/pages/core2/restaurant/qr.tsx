import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Money = string | number;
type Flag = boolean | number;

type QrLine = {
    name: string;
    qty: number;
    unit_price: Money;
    notes: string | null;
};

type QrOrder = {
    qr_order_id: string;
    ref_no: string;
    outlet_id: string;
    outlet: string;
    place: string;
    order_type: string;
    guest_name: string | null;
    notes: string | null;
    created_at: string;
    lines: QrLine[];
};

type TableCode = { table_id: string; name: string; seats: number; qr_key: string };
type RoomCode = { room_id: string; room_no: string; floor: number; qr_key: string };

type Kiosk = {
    kiosk_id: string;
    name: string;
    device_key: string;
    outlet_id: string | null;
    outlet_name: string | null;
    takes_rooms: Flag;
    is_active: Flag;
};

type IncomingTabData = { orders: QrOrder[] };
type CodesTabData = {
    outlets: { outlet_id: string; name: string }[];
    outletId: string;
    qrEnabled: boolean;
    tables: TableCode[];
    rooms: RoomCode[];
};
type KiosksTabData = {
    kiosks: Kiosk[];
    outlets: { outlet_id: string; name: string }[];
    kioskEnabled: boolean;
    kioskAiEnabled: boolean;
};

type Props = {
    tabs: Record<string, string>;
    tab: string;
    canTake: boolean;
    canCodes: boolean;
    data: IncomingTabData | CodesTabData | KiosksTabData;
};

const base = '/core2/restaurant/qr';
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

function IncomingOrderCard({ order }: { order: QrOrder }) {
    const [covers, setCovers] = useState('1');
    const [reason, setReason] = useState('');

    return (
        <Card>
            <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                <CardTitle className="text-base">
                    {order.ref_no} · {order.place}
                </CardTitle>
                <span className={muted}>
                    {order.outlet} · {order.order_type}
                </span>
            </CardHeader>
            <CardContent className="space-y-3">
                {order.guest_name && <p className="text-sm">Guest: {order.guest_name}</p>}
                {order.notes && <p className={muted}>Note: {order.notes}</p>}
                <div className="space-y-1 text-sm">
                    {order.lines.map((l, idx) => (
                        <div key={idx} className="flex justify-between gap-2">
                            <span>
                                {l.qty}× {l.name}
                                {l.notes ? ` (${l.notes})` : ''}
                            </span>
                            <span className="tabular-nums">₱{(Number(l.qty) * Number(l.unit_price)).toFixed(2)}</span>
                        </div>
                    ))}
                </div>
                <div className="flex flex-wrap items-center gap-2 pt-2">
                    <Input
                        type="number"
                        min={1}
                        max={60}
                        className="h-8 w-20"
                        aria-label="Covers"
                        value={covers}
                        onChange={(e) => setCovers(e.target.value)}
                    />
                    <Button size="sm" onClick={() => router.post(`${base}/${order.qr_order_id}/accept`, { covers })}>
                        Accept
                    </Button>
                    <Button
                        size="sm"
                        variant="secondary"
                        onClick={() => router.post(`${base}/${order.qr_order_id}/accept`, { covers, open: true })}
                    >
                        Accept &amp; Open POS
                    </Button>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Input
                        className="h-8 w-56"
                        maxLength={255}
                        placeholder="Reject reason"
                        value={reason}
                        onChange={(e) => setReason(e.target.value)}
                    />
                    <Button
                        size="sm"
                        variant="destructive"
                        onClick={() => router.post(`${base}/${order.qr_order_id}/reject`, { reason })}
                    >
                        Reject
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}

export default function Qr({ tabs, tab, data }: Props) {
    useEffect(() => {
        if (tab !== 'incoming') {
            return;
        }
        const timer = window.setInterval(() => {
            router.reload({ only: ['data', 'tabs'] });
        }, 20000);

        return () => window.clearInterval(timer);
    }, [tab]);

    const codesData = tab === 'codes' ? (data as CodesTabData) : null;
    const kiosksData = tab === 'kiosks' ? (data as KiosksTabData) : null;
    const incomingData = tab === 'incoming' ? (data as IncomingTabData) : null;

    const kioskForm = useForm({
        kiosk_id: '',
        name: '',
        outlet_id: kiosksData?.outlets[0]?.outlet_id ?? '',
        takes_rooms: true,
    });

    return (
        <AppLayout>
            <Head title={`QR & Kiosks | ${tabs[tab] ?? 'QR'}`} />
            <div className="space-y-4">
                <div className="flex flex-wrap gap-2">
                    {Object.entries(tabs).map(([key, label]) => (
                        <Button key={key} asChild size="sm" variant={tab === key ? 'default' : 'outline'}>
                            <Link href={`${base}?tab=${encodeURIComponent(key)}`}>{label}</Link>
                        </Button>
                    ))}
                </div>

                {tab === 'incoming' && incomingData && (
                    <div className="space-y-3">
                        {incomingData.orders.length === 0 ? (
                            <Card>
                                <CardContent className="py-8 text-center">
                                    <p className={muted}>No incoming QR or kiosk orders right now.</p>
                                </CardContent>
                            </Card>
                        ) : (
                            <div className="grid gap-4 md:grid-cols-2">
                                {incomingData.orders.map((order) => (
                                    <IncomingOrderCard key={order.qr_order_id} order={order} />
                                ))}
                            </div>
                        )}
                    </div>
                )}

                {tab === 'codes' && codesData && (
                    <div className="space-y-4">
                        <Card>
                            <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                                <CardTitle>QR ordering switch</CardTitle>
                                <Button
                                    size="sm"
                                    variant={codesData.qrEnabled ? 'destructive' : 'default'}
                                    onClick={() => router.post(`${base}/toggle`, { on: !codesData.qrEnabled })}
                                >
                                    {codesData.qrEnabled ? 'Turn QR ordering off' : 'Turn QR ordering on'}
                                </Button>
                            </CardHeader>
                        </Card>

                        <Card>
                            <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                                <CardTitle>Table QR codes</CardTitle>
                                <select
                                    aria-label="Outlet"
                                    className="h-9 rounded-md border bg-background px-3 text-sm"
                                    value={codesData.outletId}
                                    onChange={(e) => router.get(base, { tab: 'codes', outlet: e.target.value })}
                                >
                                    {codesData.outlets.map((o) => (
                                        <option key={o.outlet_id} value={o.outlet_id}>
                                            {o.name}
                                        </option>
                                    ))}
                                </select>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto rounded-md border">
                                    <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                        <thead className="border-b bg-muted/40">
                                            <tr>
                                                <th>Table</th>
                                                <th>Ordering link</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {codesData.tables.map((t) => (
                                                <tr key={t.table_id} className="border-b last:border-0">
                                                    <td>
                                                        <strong>{t.name}</strong> ({t.seats} seats)
                                                    </td>
                                                    <td>
                                                        <a
                                                            className="underline underline-offset-4"
                                                            href={`/booking/order.php?k=${encodeURIComponent(t.qr_key)}`}
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                        >
                                                            /booking/order.php?k={t.qr_key}
                                                        </a>
                                                    </td>
                                                    <td className="text-right">
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                router.post(`${base}/codes`, {
                                                                    kind: 'table',
                                                                    id: t.table_id,
                                                                    outlet: codesData.outletId,
                                                                })
                                                            }
                                                        >
                                                            New code
                                                        </Button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Room QR codes</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto rounded-md border">
                                    <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                        <thead className="border-b bg-muted/40">
                                            <tr>
                                                <th>Room</th>
                                                <th>Ordering link</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {codesData.rooms.map((r) => (
                                                <tr key={r.room_id} className="border-b last:border-0">
                                                    <td>
                                                        <strong>Room {r.room_no}</strong> (floor {r.floor})
                                                    </td>
                                                    <td>
                                                        <a
                                                            className="underline underline-offset-4"
                                                            href={`/booking/order.php?k=${encodeURIComponent(r.qr_key)}`}
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                        >
                                                            /booking/order.php?k={r.qr_key}
                                                        </a>
                                                    </td>
                                                    <td className="text-right">
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                router.post(`${base}/codes`, {
                                                                    kind: 'room',
                                                                    id: r.room_id,
                                                                    outlet: codesData.outletId,
                                                                })
                                                            }
                                                        >
                                                            New code
                                                        </Button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {tab === 'kiosks' && kiosksData && (
                    <div className="space-y-4">
                        <Card>
                            <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                                <CardTitle>Global kiosk settings</CardTitle>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        size="sm"
                                        variant={kiosksData.kioskEnabled ? 'destructive' : 'default'}
                                        onClick={() =>
                                            router.post(`${base}/kiosks/settings`, {
                                                setting: 'kiosk_enabled',
                                                on: !kiosksData.kioskEnabled,
                                            })
                                        }
                                    >
                                        {kiosksData.kioskEnabled ? 'Pause all kiosks' : 'Enable all kiosks'}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            router.post(`${base}/kiosks/settings`, {
                                                setting: 'kiosk_ai_enabled',
                                                on: !kiosksData.kioskAiEnabled,
                                            })
                                        }
                                    >
                                        {kiosksData.kioskAiEnabled ? 'Hide AI helper' : 'Show AI helper'}
                                    </Button>
                                </div>
                            </CardHeader>
                        </Card>

                        <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                            <Card>
                                <CardHeader>
                                    <CardTitle>Kiosks</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <div className="overflow-x-auto rounded-md border">
                                        <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                            <thead className="border-b bg-muted/40">
                                                <tr>
                                                    <th>Kiosk</th>
                                                    <th>Features</th>
                                                    <th>Status</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {kiosksData.kiosks.map((k) => (
                                                    <tr key={k.kiosk_id} className="border-b last:border-0">
                                                        <td>
                                                            <strong>{k.name}</strong>
                                                            <div className={muted}>
                                                                <a
                                                                    className="underline underline-offset-4"
                                                                    href={`/kiosk/index.php?k=${encodeURIComponent(k.device_key)}`}
                                                                    target="_blank"
                                                                    rel="noopener noreferrer"
                                                                >
                                                                    Open kiosk link ↗
                                                                </a>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            {k.outlet_name ?? 'No food orders'}
                                                            {k.takes_rooms ? ' · Room requests' : ''}
                                                        </td>
                                                        <td>
                                                            <Badge variant={k.is_active ? 'default' : 'outline'}>
                                                                {k.is_active ? 'Active' : 'Paused'}
                                                            </Badge>
                                                        </td>
                                                        <td>
                                                            <div className="flex flex-wrap gap-1">
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                    onClick={() =>
                                                                        kioskForm.setData({
                                                                            kiosk_id: k.kiosk_id,
                                                                            name: k.name,
                                                                            outlet_id: k.outlet_id ?? '',
                                                                            takes_rooms: Boolean(k.takes_rooms),
                                                                        })
                                                                    }
                                                                >
                                                                    Edit
                                                                </Button>
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                    onClick={() => router.post(`${base}/kiosks/${k.kiosk_id}/key`)}
                                                                >
                                                                    New link
                                                                </Button>
                                                                <Button
                                                                    size="sm"
                                                                    variant="secondary"
                                                                    onClick={() =>
                                                                        router.post(`${base}/kiosks/${k.kiosk_id}/active`, {
                                                                            on: !k.is_active,
                                                                        })
                                                                    }
                                                                >
                                                                    {k.is_active ? 'Turn off' : 'Turn on'}
                                                                </Button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                ))}
                                                {kiosksData.kiosks.length === 0 && (
                                                    <tr>
                                                        <td colSpan={4} className={muted}>
                                                            No kiosks configured yet.
                                                        </td>
                                                    </tr>
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </CardContent>
                            </Card>

                            <Card className="h-fit">
                                <CardHeader>
                                    <CardTitle>{kioskForm.data.kiosk_id ? 'Edit kiosk' : 'Add kiosk'}</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        className="space-y-3"
                                        onSubmit={(e: FormEvent) => {
                                            e.preventDefault();
                                            kioskForm.post(`${base}/kiosks`, {
                                                onSuccess: () => kioskForm.reset('kiosk_id', 'name'),
                                            });
                                        }}
                                    >
                                        <Field label="Kiosk name" error={kioskForm.errors.name}>
                                            <Input
                                                required
                                                maxLength={80}
                                                placeholder="Lobby kiosk"
                                                value={kioskForm.data.name}
                                                onChange={(e) => kioskForm.setData('name', e.target.value)}
                                            />
                                        </Field>
                                        <Field label="Food orders outlet">
                                            <select
                                                className={selectClass}
                                                value={kioskForm.data.outlet_id}
                                                onChange={(e) => kioskForm.setData('outlet_id', e.target.value)}
                                            >
                                                <option value="">No food orders</option>
                                                {kiosksData.outlets.map((o) => (
                                                    <option key={o.outlet_id} value={o.outlet_id}>
                                                        {o.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={kioskForm.data.takes_rooms}
                                                onChange={(e) => kioskForm.setData('takes_rooms', e.target.checked)}
                                            />
                                            Accept room requests
                                        </label>
                                        <Button type="submit" disabled={kioskForm.processing}>
                                            Save kiosk
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
