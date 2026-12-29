import type { Paged } from '@/lib/paged';

export type LostItem = {
    item_id: string;
    tag_no: string;
    category: string;
    behavior: string;
    description: string;
    found_area: string;
    room_no: string | null;
    outlet_name: string | null;
    found_place: string | null;
    place_label?: string;
    found_at: string;
    finder_name: string | null;
    photo_path: string | null;
    authorization_path: string | null;
    notes: string | null;
    status: string;
    storage_location: string | null;
    seal_no: string | null;
    second_custodian: string | null;
    fin_receipt_no: string | null;
    hold_until: string | null;
    inquiry_id: string | null;
    inquiry_ref: string | null;
    owner_name: string | null;
    owner_email: string | null;
    owner_phone: string | null;
    disposal_reason: string | null;
    disposal_proposed_by: string | null;
    disposal_method: string | null;
    disposal_witness: string | null;
    disposal_methods?: string[];
    claimant_name: string | null;
    courier: string | null;
    tracking_no: string | null;
};

export type LostEvent = {
    event_id: string;
    action: string;
    note: string | null;
    who: string | null;
    created_at: string;
};

export type Inquiry = {
    inquiry_id: string;
    ref_no: string;
    source: string;
    guest_name: string;
    email: string | null;
    phone: string | null;
    category: string | null;
    description: string;
    lost_place: string | null;
    lost_on: string | null;
    status: string;
    close_note?: string | null;
};

export type RoomGuest = {
    reservation_id: string;
    res_no: string;
    guest_name: string;
    arrival: string;
    departure: string;
};

export type ViewItem = {
    item: LostItem;
    events: LostEvent[];
    roomGuests: RoomGuest[];
    suggestions: Inquiry[];
    idTypes: string[];
    couriers: string[];
};

export type ViewInquiry = { inquiry: Inquiry; suggestions: LostItem[] };

export type ReportData = {
    categories: string[];
    areas: string[];
    rooms: { room_id: string; room_no: string }[];
    outlets: { outlet_id: string; name: string }[];
    employees: { value: string; label: string }[];
    defaultArea: string;
    defaultRoomId: string;
    defaultFoundAt: string;
    holdDays: number;
};

export type InquiriesData = {
    rows: Inquiry[];
    categories: string[];
    sources: string[];
};

export type ItemsData = {
    rows: LostItem[];
    /** Only on the History tab, whose rows and closed inquiries come page by page. */
    history?: Omit<Paged<LostItem>, 'rows'> & {
        status: string;
        counts: Record<string, number>;
    };
    closedInquiries?: Paged<Inquiry>;
};

/** What the person may do here; the server checks it again on every action. */
export type Rights = {
    canManage: boolean;
    canDispose: boolean;
    myUserId: string;
};

export const base = '/core1/hotel/lost-found';
export const itemUrl = (id: string) => `${base}?item=${encodeURIComponent(id)}`;
export const inquiryUrl = (id: string) =>
    `${base}?inquiry=${encodeURIComponent(id)}`;
export const contact = (...parts: (string | null)[]) =>
    parts.filter(Boolean).join(' · ');
