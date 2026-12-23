import type { Account } from '@/components/erp/payment-fields';
import type {
    LoyaltyMember,
    PendingCode,
    PointsUse,
} from '@/components/erp/loyalty-card';
import type { SeniorPwd } from '@/components/erp/senior-pwd';
import type { Amount } from '@/lib/format';
import { t } from '@/lib/i18n';

export const base = '/core2/restaurant/pos';

/** What an action on a bill brings back: the menu and the till stay as they are. */
export const BILL = ['bill', 'flash', 'errors'];

export type Order = {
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
    subtotal: Amount;
    discount: Amount;
    discount_reason: string | null;
    points_used: number;
    points_discount: Amount;
    benefit_count: number;
    benefit_vat: Amount;
    benefit_discount: Amount;
    service_charge: Amount;
    total: Amount;
    status: string;
    payment_method: string | null;
    amount_tendered?: Amount;
    opened_at: string;
    closed_at?: string | null;
};

export type OpenOrder = Order & { ready: number; unsent: number };

export type Line = {
    line_id: string;
    menu_item_id: string;
    name: string;
    qty: number;
    unit_price: Amount;
    notes: string | null;
    sent_at: string | null;
    kitchen_status: string;
    qr_order_id?: string | null;
};

export type Dish = {
    menu_item_id: string;
    name: string;
    category: string;
    price: Amount;
    photo: string | null;
};

export type Loyalty = {
    enabled: boolean;
    member: LoyaltyMember | null;
    earned: number;
    use: PointsUse | null;
    pending: PendingCode | null;
};

export type Bill = {
    order: Order;
    lines: Line[];
    people: SeniorPwd[];
    loyalty: Loyalty;
    discountLimitPercent: number;
};

export type InhouseGuest = {
    reservation_id: string;
    room_no: string | null;
    guest_name: string;
};

export type Till = { cashAccounts: Account[]; inhouseGuests: InhouseGuest[] };

export type Table = { table_id: string; name: string; seats: number };

export type FloorData = { tables: Table[]; openOrders: OpenOrder[] };

export type SalesData = {
    day: string;
    sales: Order[];
    actions: {
        event_at: string;
        action: string;
        reference: string;
        item: string;
        amount: Amount;
        reason: string | null;
        approved_by: string | null;
    }[];
};

/** Where the food goes: the table, the room, or the counter. */
export const placeOf = (order: Order): string =>
    order.table_name
        ? t('Table :value1', { value1: order.table_name })
        : order.room_no
          ? t('Room :value1', { value1: order.room_no })
          : t(order.order_type, undefined, 'status');

export const roomGuest = (guest: InhouseGuest) => ({
    value: guest.reservation_id,
    label: `${t('Room :value1', { value1: guest.room_no ?? '?' })} · ${guest.guest_name}`,
});
