import type { Account } from '@/components/erp/payment-fields';
import type { Amount } from '@/lib/format';

type Flag = boolean | number;

export type Reservation = {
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
    room_id: string | null;
    room_no: string | null;
    arrival: string;
    departure: string;
    nights?: number;
    adults: number;
    children: number;
    rate: Amount;
    stay_total: Amount;
    deposit_required: Amount;
    source: string;
    customer_name: string | null;
    status: string;
    special_requests: string | null;
    cancel_reason: string | null;
    created_by: string | null;
};

export type ReservationView = {
    reservation: Reservation;
    nights: number;
    heldDeposit: number;
    balance: number;
    availableCount: number | null;
    items: {
        item_id: string;
        posted_date: string;
        kind: string;
        description: string;
        amount: Amount;
    }[];
    freeRooms: {
        room_id: string;
        room_no: string;
        housekeeping_status: string;
    }[];
    trips: { trip_no: string; depart_at: string; status: string }[];
    payMethods: string[];
    cashAccounts: Account[];
    canOpenFrontdesk: boolean;
    canRequestTrip: boolean;
    today: string;
};

export type StayAsked = {
    arrival: string;
    departure: string;
    adults: number;
    children: number;
};
export type Quote = {
    type_id: string;
    name: string;
    max_guests: number;
    free: number;
    nights: number;
    total: number;
    rate: number;
    fits: boolean;
};
export type NewData = {
    stay: StayAsked;
    quotes: Quote[];
    customers: { customer_id: string; name: string }[];
    sources: string[];
    depositNights: number;
};
export type AvailabilityData = {
    from: string;
    matrix: {
        dates: string[];
        rows: { type_id: string; code: string; name: string; free: number[] }[];
    };
};
export type ListData = {
    q: string;
    rows: Reservation[];
    page: number;
    pages: number;
    total: number;
};

export const base = '/core1/hotel/reservations';
export const reservationUrl = (id: string) =>
    `${base}?id=${encodeURIComponent(id)}`;

/** The day after (or `days` after) a "2026-12-23" date. */
export const addDays = (day: string, days: number) =>
    new Date(Date.parse(`${day}T00:00:00Z`) + days * 86400000)
        .toISOString()
        .slice(0, 10);
