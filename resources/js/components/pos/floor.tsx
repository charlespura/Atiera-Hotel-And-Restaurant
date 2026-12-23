import { Link, router } from '@inertiajs/react';
import { BedDouble, ShoppingBag, Users } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import {
    EmptyState,
    Field,
    FormModal,
    Panel,
    Select,
    query,
    wasRefused,
} from '@/components/erp';
import { Input } from '@/components/ui/input';
import { useRefresh } from '@/hooks/use-refresh';
import { money } from '@/lib/format';
import { t, tc } from '@/lib/i18n';
import { base, placeOf, roomGuest } from './types';
import type { FloorData, InhouseGuest, OpenOrder, Table } from './types';

/** How long ago an order was opened: "25 min", "1 h 10 min". */
function ago(since: string): string {
    const minutes = Math.max(
        0,
        Math.floor(
            (Date.now() - new Date(since.replace(' ', 'T')).getTime()) / 60000,
        ),
    );
    return minutes < 60
        ? t(':count min', { count: minutes })
        : t(':hours h :minutes min', {
              hours: Math.floor(minutes / 60),
              minutes: minutes % 60,
          });
}

/** What the waiter should do next at a table. */
function Signs({ order }: { order: OpenOrder }) {
    const ready = Number(order.ready);
    const unsent = Number(order.unsent);
    return (
        <span className="pos-signs">
            {ready > 0 && (
                <span className="hr-badge hr-badge-success">
                    {t(':count ready', { count: ready })}
                </span>
            )}
            {unsent > 0 && (
                <span className="hr-badge hr-badge-warning">
                    {t(':count not sent', { count: unsent })}
                </span>
            )}
        </span>
    );
}

function OrderTile({ order, title }: { order: OpenOrder; title: ReactNode }) {
    return (
        <Link
            className="pos-table is-busy"
            href={`${base}${query({ outlet: order.outlet_id, order: order.order_id })}`}
        >
            <strong>{title}</strong>
            <span className="pos-amount">{money(order.total)}</span>
            <small>
                {ago(order.opened_at)}
                {order.guest_name && ` · ${order.guest_name}`}
            </small>
            <Signs order={order} />
        </Link>
    );
}

type Opening = {
    outlet_id: string;
    order_type: string;
    table_id?: string;
    reservation_id?: string;
    covers?: number;
    guest_name?: string;
};

/** The server answers with the new order, ready for its first dish. */
const openOrder = (opening: Opening, onRefused: () => void) =>
    router.post(`${base}/open`, opening, {
        onSuccess: (page) => {
            if (wasRefused(page)) {
                onRefused();
            }
        },
    });

/** A free table: one tap on the number of guests opens the order. */
function OpenTable({
    table,
    outletId,
    onClose,
}: {
    table: Table;
    outletId: string;
    onClose: () => void;
}) {
    const [name, setName] = useState('');
    const [busy, setBusy] = useState(false);
    const most = Math.max(8, Number(table.seats) + 2);
    const open = (covers: number) => {
        setBusy(true);
        openOrder(
            {
                outlet_id: outletId,
                order_type: 'Dine-in',
                table_id: table.table_id,
                covers,
                guest_name: name,
            },
            () => setBusy(false),
        );
    };
    return (
        <FormModal
            title={t('Table :value1', { value1: table.name })}
            onClose={onClose}
        >
            <p className="hr-label">{t('How many guests?')}</p>
            <div className="pos-guests">
                {Array.from({ length: Math.min(most, 20) }, (_, index) => (
                    <button
                        key={index}
                        type="button"
                        className="ui-button ui-button-secondary"
                        disabled={busy}
                        onClick={() => open(index + 1)}
                    >
                        {index + 1}
                    </button>
                ))}
            </div>
            <details className="hr-more">
                <summary>{t('Guest name or a larger group')}</summary>
                <form
                    className="hr-form"
                    onSubmit={(event: FormEvent<HTMLFormElement>) => {
                        event.preventDefault();
                        open(
                            Number(
                                new FormData(event.currentTarget).get('covers'),
                            ) || 1,
                        );
                    }}
                >
                    <div className="hr-form-row">
                        <Field label={t('Guest name (optional)')}>
                            <Input
                                maxLength={120}
                                value={name}
                                onChange={(event) =>
                                    setName(event.target.value)
                                }
                            />
                        </Field>
                        <Field label={t('Guests')}>
                            <Input
                                name="covers"
                                type="number"
                                min={1}
                                max={60}
                                defaultValue={table.seats}
                            />
                        </Field>
                    </div>
                    <button
                        type="submit"
                        className="ui-button ui-button-primary"
                        disabled={busy}
                    >
                        {t('Open order')}
                    </button>
                </form>
            </details>
        </FormModal>
    );
}

function OpenRoomService({
    guests,
    outletId,
    onClose,
}: {
    guests: InhouseGuest[];
    outletId: string;
    onClose: () => void;
}) {
    const [stay, setStay] = useState('');
    const [busy, setBusy] = useState(false);
    return (
        <FormModal title={t('Room service')} onClose={onClose}>
            {guests.length === 0 ? (
                <EmptyState>{t('No guest is in house now.')}</EmptyState>
            ) : (
                <Field label={t('In-house guest')}>
                    <Select
                        blank={t('Select in-house guest…')}
                        options={guests.map(roomGuest)}
                        value={stay}
                        disabled={busy}
                        onChange={(event) => {
                            setStay(event.target.value);
                            setBusy(true);
                            openOrder(
                                {
                                    outlet_id: outletId,
                                    order_type: 'Room service',
                                    reservation_id: event.target.value,
                                },
                                () => setBusy(false),
                            );
                        }}
                    />
                </Field>
            )}
        </FormModal>
    );
}

/** Tables and orders: a free table opens an order, a busy one opens its bill. */
export function Floor({
    data,
    guests,
    outletId,
    canUse,
    children,
}: {
    data: FloorData;
    guests: InhouseGuest[];
    outletId: string;
    canUse: boolean;
    children?: ReactNode;
}) {
    const [table, setTable] = useState<Table | null>(null);
    const [roomService, setRoomService] = useState(false);
    useRefresh(['data', 'tabs'], 20);

    const byTable = new Map(
        data.openOrders
            .filter((order) => order.table_id)
            .map((order) => [order.table_id, order]),
    );
    const known = new Set(data.tables.map((one) => one.table_id));
    const others = data.openOrders.filter(
        (order) => !order.table_id || !known.has(order.table_id),
    );
    return (
        <>
            <div className="hr-actions">
                {children}
                {canUse && outletId !== '' && (
                    <>
                        <button
                            type="button"
                            className="ui-button ui-button-secondary"
                            onClick={() =>
                                openOrder(
                                    {
                                        outlet_id: outletId,
                                        order_type: 'Take-out',
                                    },
                                    () => undefined,
                                )
                            }
                        >
                            <ShoppingBag aria-hidden="true" />
                            {t('New take-out')}
                        </button>
                        <button
                            type="button"
                            className="ui-button ui-button-secondary"
                            onClick={() => setRoomService(true)}
                        >
                            <BedDouble aria-hidden="true" />
                            {t('Room service')}
                        </button>
                    </>
                )}
            </div>
            <Panel
                title={t('Tables')}
                actions={
                    <span className="hr-muted">
                        {t(':free of :all free', {
                            free: data.tables.length - byTable.size,
                            all: data.tables.length,
                        })}
                    </span>
                }
            >
                {data.tables.length === 0 ? (
                    <EmptyState>
                        {t(
                            'This outlet has no tables yet. Add them in Menu and tables.',
                        )}
                    </EmptyState>
                ) : (
                    <div className="pos-tables">
                        {data.tables.map((one) => {
                            const order = byTable.get(one.table_id);
                            if (order) {
                                return (
                                    <OrderTile
                                        key={one.table_id}
                                        order={order}
                                        title={one.name}
                                    />
                                );
                            }
                            return (
                                <button
                                    key={one.table_id}
                                    type="button"
                                    className="pos-table"
                                    disabled={!canUse}
                                    onClick={() => setTable(one)}
                                >
                                    <strong>{one.name}</strong>
                                    <span className="pos-seats">
                                        <Users aria-hidden="true" />
                                        {tc(
                                            ':count seat|:count seats',
                                            Number(one.seats),
                                        )}
                                    </span>
                                    <small>{t('Free')}</small>
                                </button>
                            );
                        })}
                    </div>
                )}
            </Panel>
            {others.length > 0 && (
                <Panel title={t('Take-out and room service')}>
                    <div className="pos-tables">
                        {others.map((order) => (
                            <OrderTile
                                key={order.order_id}
                                order={order}
                                title={
                                    <>
                                        {placeOf(order)}{' '}
                                        <small>{order.order_no}</small>
                                    </>
                                }
                            />
                        ))}
                    </div>
                </Panel>
            )}
            {table && (
                <OpenTable
                    table={table}
                    outletId={outletId}
                    onClose={() => setTable(null)}
                />
            )}
            {roomService && (
                <OpenRoomService
                    guests={guests}
                    outletId={outletId}
                    onClose={() => setRoomService(false)}
                />
            )}
        </>
    );
}
