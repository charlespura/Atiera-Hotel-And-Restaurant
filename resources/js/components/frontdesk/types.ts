import type {
    LoyaltyMember,
    PendingCode,
    PointsUse,
} from '@/components/erp/loyalty-card';
import type { Account } from '@/components/erp/payment-fields';
import type { SeniorPwd } from '@/components/erp/senior-pwd';
import type { Amount } from '@/lib/format';

type Flag = boolean | number;

/** What a guest in house pays to leave today: the balance, and the nights and transfers not on the bill yet. */
export type Due = {
    nights: number;
    amount: number;
    transfers: { trip_no: string; depart_at: string; amount: number }[];
    total: number;
};

export type Stay = {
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
    adults: number;
    children: number;
    rate: Amount;
    status: string;
    customer_id: string | null;
    special_requests: string | null;
    benefit_count: number;
    benefit_sharing: number;
    balance?: Amount;
    due?: Due;
};

export type FolioItem = {
    item_id: string;
    posted_date: string;
    kind: string;
    description: string;
    amount: Amount;
    method: string | null;
    reference_no: string | null;
    source: string | null;
    own_use: Flag;
    requested_by: string | null;
    approved_by: string | null;
    requester_name: string | null;
    approver_name: string | null;
};

export type Room = {
    room_id: string;
    room_no: string;
    housekeeping_status: string;
};
export type MoveRoom = Room & {
    type_name: string;
    rate: Amount;
    same_type: boolean;
};
export type Move = {
    move_id: string;
    moved_at: string;
    reason: string;
    old_rate: Amount;
    new_rate: Amount;
    needs_repair: Flag;
    from_room: string;
    to_room: string;
    moved_by_name: string | null;
};

export type LoyaltyData = {
    enabled: boolean;
    member: LoyaltyMember | null;
    earned: number;
    use: PointsUse | null;
    pending: PendingCode | null;
    enroll: string | null;
};

export type StayView = {
    reservation: Stay;
    items: FolioItem[];
    balance: number;
    due: Due | null;
    cleanRooms: Room[];
    moveRooms: MoveRoom[];
    moves: Move[];
    people: SeniorPwd[];
    customers: { customer_id: string; name: string }[];
    chargeKinds: string[];
    payMethods: string[];
    cashAccounts: Account[];
    discountLimitAmount: number;
    discountLimitPercent: number;
    feedbackLink: string | null;
    /** The email with the final bill; status is empty when there was none. */
    billEmail: { email: string; status: string; late: boolean } | null;
    today: string;
    loyalty: LoyaltyData;
};

export type ArrivalsData = {
    reservations: Stay[];
    rooms: Record<string, Room[]>;
};
export type InHouseData = {
    reservations: Stay[];
    cashAccounts: Account[];
    payMethods: string[];
};
export type AuditData = {
    inhouse: (Stay & { charged: number })[];
    noShows: {
        reservation_id: string;
        res_no: string;
        guest_name: string;
        arrival: string;
    }[];
};
export type ReportData = {
    day: string;
    byClerk: { clerk: string; count: number; amount: number }[];
    actions: {
        event_at: string;
        action: string;
        reference: string;
        reason: string | null;
        amount: Amount;
        requested_by: string | null;
        approved_by: string | null;
    }[];
};

export const base = '/core1/hotel/frontdesk';
export const stayUrl = (id: string) => `${base}?id=${encodeURIComponent(id)}`;
