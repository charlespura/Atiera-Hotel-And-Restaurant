import type { Paged } from '@/lib/paged';

export type MemberRow = {
    member_id: string;
    member_no: string;
    guest_name: string;
    email: string;
    phone: string | null;
    status: string;
    balance: number;
    level: string;
    last_activity_at: string;
};
export type Entry = {
    entry_id: number;
    kind: string;
    points: number;
    amount: string | number;
    description: string;
    requested_by: string | null;
    approved_by: string | null;
    created_at: string;
};
export type Member = MemberRow & {
    guest_id: string;
    spent: number;
    worth: number;
    birth_month: number | null;
    birth_day: number | null;
    joined_at: string;
    join_source: string;
    status_note: string | null;
    use_by: string | null;
    next_level: { level: string; pesos: number } | null;
    history: Entry[];
};
export type Guest = {
    guest_id: string;
    first_name: string;
    last_name: string;
    email: string | null;
    phone: string | null;
};
export type MembersData = {
    members: Paged<MemberRow>;
    counts: { members: number; active: number; owed: number };
    pointValue: number;
};
export type EnrollData = {
    search: string;
    matches: Guest[];
    guest: Guest | null;
};
export type Limit = { min: number; max: number; whole: boolean };
export type RulesData = {
    rules: Record<string, number | boolean>;
    limits: Record<string, Limit>;
};
export type MonthRow = {
    month: string;
    given: number;
    used: number;
    pesos: number;
    removed: number;
    expired: number;
    owed: number;
};
export type StaffRow = {
    member_added_by: string;
    member_id: string;
    staff_name: string;
    guest_name: string;
    member_no: string;
    bills: number;
    total: string | number;
    points_used: number;
};
export type ChangeRow = {
    entry_id: number;
    created_at: string;
    points: number;
    description: string;
    member_id: string;
    member_no: string;
    guest_name: string;
    requested_by: string | null;
    approved_by: string | null;
};
export type ReportData = {
    from: string;
    to: string;
    totals: {
        given: number;
        used: number;
        pesos: number;
        expired: number;
        owed: number;
        owed_worth: number;
        joined: number;
    };
    months: MonthRow[];
    staff: StaffRow[];
    changes: ChangeRow[];
};

export const base = '/core1/hotel/loyalty';
export const memberUrl = (id: string) => `${base}?id=${encodeURIComponent(id)}`;
