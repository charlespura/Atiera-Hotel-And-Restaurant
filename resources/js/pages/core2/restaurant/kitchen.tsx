import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router } from '@inertiajs/react';
import { useEffect } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';

type TicketLine = {
    line_id: string;
    menu_item_id: string;
    name: string;
    qty: number;
    notes: string | null;
    kitchen_status: string;
};

type TicketHead = {
    order_id: string;
    order_no: string;
    order_type: string;
    outlet: string;
    table_name: string | null;
    room_no: string | null;
    sent_at: string;
};

type Props = {
    outletId: string;
    outlets: { outlet_id: string; name: string }[];
    tickets: { head: TicketHead; lines: TicketLine[] }[];
    photos: Record<string, string>;
};

const base = '/core2/restaurant/kitchen';
const muted = 'text-sm text-muted-foreground';

export default function Kitchen({ outletId, outlets, tickets, photos }: Props) {
    useEffect(() => {
        const timer = window.setInterval(() => {
            router.reload({ only: ['tickets', 'photos'] });
        }, 20000);

        return () => window.clearInterval(timer);
    }, []);

    const move = (action: 'preparing' | 'ready' | 'ready_all', lineId: string, orderId: string) => {
        router.post(base, { action, line_id: lineId, order_id: orderId, outlet: outletId });
    };

    return (
        <AppLayout>
            <Head title={translate("Kitchen display")} />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <PageTitle title={translate("Kitchen display")} fallback />
                    <select
                        aria-label={translate("Outlet")}
                        className="hr-input h-9"
                        value={outletId}
                        onChange={(e) => router.get(base, e.target.value ? { outlet: e.target.value } : {})}
                    >
                        <option value="">{translate("All outlets")}</option>
                        {outlets.map((o) => (
                            <option key={o.outlet_id} value={o.outlet_id}>
                                {o.name}
                            </option>
                        ))}
                    </select>
                </div>

                {tickets.length === 0 ? (
                    <Card>
                        <CardContent className="py-8 text-center">
                            <p className={muted}>{translate("No active dishes in the kitchen right now.")}</p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {tickets.map(({ head, lines }) => (
                            <Card key={head.order_id}>
                                <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                                    <CardTitle className="text-base">
                                        {head.order_no}  {translate("·")}{' '}
                                        {head.table_name
                                            ? translate("Table :value1", { value1: head.table_name })
                                            : head.room_no
                                              ? translate("Room :value1", { value1: head.room_no })
                                              : head.order_type}
                                    </CardTitle>
                                    <span className={muted}>{head.outlet}</span>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    <div className="space-y-2">
                                        {lines.map((line) => (
                                            <div key={line.line_id} className="flex items-center justify-between gap-2 rounded border p-2 text-sm">
                                                <div className="flex items-center gap-2">
                                                    {photos[line.menu_item_id] && (
                                                        <img src={photos[line.menu_item_id]} alt="" className="h-8 w-8 rounded object-cover" />
                                                    )}
                                                    <div>
                                                        <strong>
                                                            {line.qty}× {line.name}
                                                        </strong>
                                                        {line.notes && <div className={muted}>{line.notes}</div>}
                                                    </div>
                                                </div>
                                                <div className="flex items-center gap-2">
                                                    <Badge variant={line.kitchen_status === 'Ready' ? 'default' : 'outline'}>
                                                        {line.kitchen_status}
                                                    </Badge>
                                                    {line.kitchen_status === 'New' && (
                                                        <Button size="sm" variant="outline" onClick={() => move('preparing', line.line_id, head.order_id)}>
                                                            {translate("Preparing")}</Button>
                                                    )}
                                                    {line.kitchen_status === 'Preparing' && (
                                                        <Button size="sm" onClick={() => move('ready', line.line_id, head.order_id)}>
                                                            {translate("Ready")}</Button>
                                                    )}
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                    {lines.some((l) => l.kitchen_status !== 'Ready') && (
                                        <Button
                                            size="sm"
                                            variant="secondary"
                                            className="w-full"
                                            onClick={() => move('ready_all', '', head.order_id)}
                                        >
                                            {translate("Mark all ready")}</Button>
                                    )}
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
