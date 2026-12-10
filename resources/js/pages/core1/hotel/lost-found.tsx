import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type LostItem = {
    item_id: string;
    tag_no: string;
    category: string;
    behavior: string;
    description: string;
    found_area: string;
    room_id: string | null;
    room_no: string | null;
    outlet_name: string | null;
    found_place: string | null;
    place_label?: string;
    found_at: string;
    finder_name: string | null;
    reported_by: string;
    photo_path: string | null;
    authorization_path: string | null;
    notes: string | null;
    status: string;
    storage_location: string | null;
    seal_no: string | null;
    second_custodian: string | null;
    cash_amount: string | number | null;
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
    release_method: string | null;
    claimant_name: string | null;
    courier: string | null;
    tracking_no: string | null;
    score?: number;
};

type LostEvent = {
    event_id: string;
    action: string;
    note: string | null;
    who: string | null;
    created_at: string;
};

type Inquiry = {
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
    item_id: string | null;
    tag_no: string | null;
    item_status?: string | null;
    close_note?: string | null;
    score?: number;
};

type RoomGuest = {
    reservation_id: string;
    res_no: string;
    guest_name: string;
    arrival: string;
    departure: string;
};

type ViewItem = {
    item: LostItem;
    events: LostEvent[];
    roomGuests: RoomGuest[];
    suggestions: Inquiry[];
    idTypes: string[];
    couriers: string[];
};

type ViewInquiry = {
    inquiry: Inquiry;
    suggestions: LostItem[];
};

type ReportTabData = {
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

type InquiriesTabData = {
    rows: Inquiry[];
    categories: string[];
    sources: string[];
};

type HistoryTabData = {
    rows: LostItem[];
    closedInquiries: Inquiry[];
};

type ItemsTabData = {
    rows: LostItem[];
};

type Props = {
    tabs: Record<string, string>;
    tab: string;
    canManage: boolean;
    canDispose: boolean;
    myUserId: string;
    viewItem: ViewItem | null;
    viewInquiry: ViewInquiry | null;
    data: ReportTabData | InquiriesTabData | HistoryTabData | ItemsTabData | Record<string, never>;
};

const base = '/core1/hotel/lost-found';
const selectClass = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const muted = 'text-sm text-muted-foreground';
const linkClass = 'font-medium underline underline-offset-4';

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return (
        <label className="grid gap-1 text-sm font-medium">
            {label}
            {children}
            <InputError message={error} />
        </label>
    );
}

function ItemDetail({
    view,
    canManage,
    canDispose,
    myUserId,
}: {
    view: ViewItem;
    canManage: boolean;
    canDispose: boolean;
    myUserId: string;
}) {
    const item = view.item;
    const receiveForm = useForm({
        storage_location: '',
        seal_no: '',
        second_custodian: '',
        cash_amount: '',
        fin_receipt_no: '',
    });
    const moveForm = useForm({ storage_location: '' });
    const releaseForm = useForm<{
        method: 'Pickup' | 'Courier';
        claim_code: string;
        claimant_name: string;
        claimant_id_type: string;
        ship_address: string;
        courier: string;
        tracking_no: string;
        authorization: File | null;
    }>({
        method: 'Pickup',
        claim_code: '',
        claimant_name: item.owner_name ?? '',
        claimant_id_type: view.idTypes[0] ?? '',
        ship_address: '',
        courier: view.couriers[0] ?? 'LBC',
        tracking_no: '',
        authorization: null,
    });
    const unmatchForm = useForm({ reason: '' });
    const proposeForm = useForm({ reason: '' });
    const disposeForm = useForm({
        decision: 'dispose' as 'keep' | 'dispose',
        method: (item.disposal_methods ?? [])[0] ?? 'Donate',
        witness: '',
        note: '',
    });

    return (
        <div className="space-y-4">
            <p>
                <Link className={linkClass} href={base}>
                    ← Lost &amp; Found
                </Link>
            </p>
            <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <div className="space-y-4">
                    <Card>
                        <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle className="flex flex-wrap items-center gap-2">
                                <span>{item.tag_no}</span>
                                <Badge>{item.status}</Badge>
                                <Badge variant="outline">{item.category}</Badge>
                            </CardTitle>
                            <span className={muted}>Found {item.found_at}</span>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <p>{item.description}</p>
                            <dl className="grid gap-2 text-sm sm:grid-cols-[130px_1fr]">
                                <dt className={muted}>Found at</dt>
                                <dd>{item.place_label || item.found_area}</dd>
                                <dt className={muted}>Finder</dt>
                                <dd>{item.finder_name ?? 'Staff'}</dd>
                                {item.storage_location && (
                                    <>
                                        <dt className={muted}>Storage</dt>
                                        <dd>
                                            {item.storage_location}
                                            {item.seal_no ? ` · Seal ${item.seal_no} (with ${item.second_custodian})` : ''}
                                            {item.fin_receipt_no ? ` · FIN receipt ${item.fin_receipt_no}` : ''}
                                        </dd>
                                    </>
                                )}
                                {item.hold_until && (
                                    <>
                                        <dt className={muted}>Hold until</dt>
                                        <dd>{item.hold_until}</dd>
                                    </>
                                )}
                                {item.inquiry_ref && (
                                    <>
                                        <dt className={muted}>Matched inquiry</dt>
                                        <dd>
                                            <Link className={linkClass} href={`${base}?inquiry=${encodeURIComponent(item.inquiry_id ?? '')}`}>
                                                {item.inquiry_ref}
                                            </Link>{' '}
                                            · {item.owner_name} ({[item.owner_phone, item.owner_email].filter(Boolean).join(' ')})
                                        </dd>
                                    </>
                                )}
                                {item.disposal_reason && (
                                    <>
                                        <dt className={muted}>Disposal reason</dt>
                                        <dd>{item.disposal_reason}</dd>
                                    </>
                                )}
                                {item.notes && (
                                    <>
                                        <dt className={muted}>Notes</dt>
                                        <dd>{item.notes}</dd>
                                    </>
                                )}
                            </dl>
                            <div className="flex flex-wrap gap-3 text-sm">
                                {item.photo_path && (
                                    <a className={linkClass} href={`${base}/${item.item_id}/file/photo`} target="_blank" rel="noopener noreferrer">
                                        View photo ↗
                                    </a>
                                )}
                                {item.authorization_path && (canManage || canDispose) && (
                                    <a className={linkClass} href={`${base}/${item.item_id}/file/letter`} target="_blank" rel="noopener noreferrer">
                                        Authorization letter ↗
                                    </a>
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    {canManage && (item.status === 'Reported' || item.status === 'In storage') && (
                        <Card>
                            <CardHeader>
                                <CardTitle>Find the owner</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {view.roomGuests.length > 0 && (
                                    <div className="space-y-2">
                                        <h4 className="text-sm font-semibold">Recent guests in this room</h4>
                                        {view.roomGuests.map((g) => (
                                            <div key={g.reservation_id} className="flex flex-wrap items-center justify-between gap-2 rounded border px-3 py-2 text-sm">
                                                <span>
                                                    <strong>{g.guest_name}</strong> ({g.res_no} · {g.arrival} → {g.departure})
                                                </span>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        router.post(`${base}/${item.item_id}/inquiry-from-stay`, {
                                                            reservation_id: g.reservation_id,
                                                        })
                                                    }
                                                >
                                                    Create inquiry
                                                </Button>
                                            </div>
                                        ))}
                                    </div>
                                )}

                                <div className="space-y-2">
                                    <h4 className="text-sm font-semibold">Open guest inquiries</h4>
                                    {view.suggestions.length === 0 ? (
                                        <p className={muted}>No matching open inquiries yet.</p>
                                    ) : (
                                        view.suggestions.map((q) => (
                                            <div key={q.inquiry_id} className="flex flex-wrap items-center justify-between gap-2 rounded border px-3 py-2 text-sm">
                                                <div>
                                                    <Link className={linkClass} href={`${base}?inquiry=${encodeURIComponent(q.inquiry_id)}`}>
                                                        <strong>{q.ref_no}</strong>
                                                    </Link>{' '}
                                                    · {q.guest_name}
                                                    <div className={muted}>{q.description}</div>
                                                </div>
                                                {item.status === 'In storage' && (
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            router.post(`${base}/${item.item_id}/match`, {
                                                                inquiry_id: q.inquiry_id,
                                                            })
                                                        }
                                                    >
                                                        Match
                                                    </Button>
                                                )}
                                            </div>
                                        ))
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    )}

                    <Card>
                        <CardHeader>
                            <CardTitle>Chain of custody</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="space-y-2 text-sm">
                                {view.events.map((ev) => (
                                    <div key={ev.event_id} className="flex flex-wrap justify-between gap-2 border-b pb-2 last:border-0">
                                        <div>
                                            <strong>{ev.action}</strong>
                                            {ev.note ? ` · ${ev.note}` : ''}
                                        </div>
                                        <span className={muted}>
                                            {ev.who ?? 'System'} · {ev.created_at}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <Card className="h-fit">
                    <CardContent className="space-y-6 pt-6">
                        {canManage && item.status === 'Reported' && (
                            <form
                                className="space-y-3"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    receiveForm.post(`${base}/${item.item_id}/receive`);
                                }}
                            >
                                <h3 className="font-semibold">Receive into storage</h3>
                                <Field label="Storage location" error={receiveForm.errors.storage_location}>
                                    <Input
                                        maxLength={64}
                                        placeholder={item.behavior === 'cash' ? 'FIN cashier' : 'Shelf B2, Safe, Fridge…'}
                                        value={receiveForm.data.storage_location}
                                        onChange={(e) => receiveForm.setData('storage_location', e.target.value)}
                                    />
                                </Field>
                                {item.behavior === 'valuable' && (
                                    <>
                                        <Field label="Seal number" error={receiveForm.errors.seal_no}>
                                            <Input
                                                required
                                                maxLength={40}
                                                value={receiveForm.data.seal_no}
                                                onChange={(e) => receiveForm.setData('seal_no', e.target.value)}
                                            />
                                        </Field>
                                        <Field label="Second custodian" error={receiveForm.errors.second_custodian}>
                                            <Input
                                                required
                                                maxLength={128}
                                                value={receiveForm.data.second_custodian}
                                                onChange={(e) => receiveForm.setData('second_custodian', e.target.value)}
                                            />
                                        </Field>
                                    </>
                                )}
                                {item.behavior === 'cash' && (
                                    <>
                                        <Field label="Cash amount" error={receiveForm.errors.cash_amount}>
                                            <Input
                                                required
                                                type="number"
                                                min="0.01"
                                                step="0.01"
                                                value={receiveForm.data.cash_amount}
                                                onChange={(e) => receiveForm.setData('cash_amount', e.target.value)}
                                            />
                                        </Field>
                                        <Field label="FIN receipt number" error={receiveForm.errors.fin_receipt_no}>
                                            <Input
                                                required
                                                maxLength={40}
                                                value={receiveForm.data.fin_receipt_no}
                                                onChange={(e) => receiveForm.setData('fin_receipt_no', e.target.value)}
                                            />
                                        </Field>
                                    </>
                                )}
                                <Button type="submit" disabled={receiveForm.processing}>
                                    Receive
                                </Button>
                            </form>
                        )}

                        {canManage && (item.status === 'In storage' || item.status === 'Matched') && (
                            <form
                                className="space-y-3"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    moveForm.post(`${base}/${item.item_id}/move`);
                                }}
                            >
                                <h3 className="font-semibold">Move storage</h3>
                                <div className="flex gap-2">
                                    <Input
                                        required
                                        maxLength={64}
                                        placeholder="New shelf / bin"
                                        value={moveForm.data.storage_location}
                                        onChange={(e) => moveForm.setData('storage_location', e.target.value)}
                                    />
                                    <Button type="submit" variant="secondary" disabled={moveForm.processing}>
                                        Move
                                    </Button>
                                </div>
                            </form>
                        )}

                        {canManage && item.status === 'Matched' && (
                            <>
                                <form
                                    className="space-y-3"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        releaseForm.post(`${base}/${item.item_id}/release`, { forceFormData: true });
                                    }}
                                >
                                    <h3 className="font-semibold">Release to owner</h3>
                                    <Field label="Method">
                                        <select
                                            className={selectClass}
                                            value={releaseForm.data.method}
                                            onChange={(e) => releaseForm.setData('method', e.target.value as 'Pickup' | 'Courier')}
                                        >
                                            <option value="Pickup">Pickup at desk</option>
                                            <option value="Courier">Courier (COD)</option>
                                        </select>
                                    </Field>
                                    {releaseForm.data.method === 'Pickup' ? (
                                        <>
                                            <Field label="Claim code" error={releaseForm.errors.claim_code}>
                                                <Input
                                                    required
                                                    maxLength={20}
                                                    value={releaseForm.data.claim_code}
                                                    onChange={(e) => releaseForm.setData('claim_code', e.target.value)}
                                                />
                                            </Field>
                                            <Field label="Claimant name" error={releaseForm.errors.claimant_name}>
                                                <Input
                                                    required
                                                    maxLength={128}
                                                    value={releaseForm.data.claimant_name}
                                                    onChange={(e) => releaseForm.setData('claimant_name', e.target.value)}
                                                />
                                            </Field>
                                            <Field label="ID type shown" error={releaseForm.errors.claimant_id_type}>
                                                <select
                                                    className={selectClass}
                                                    value={releaseForm.data.claimant_id_type}
                                                    onChange={(e) => releaseForm.setData('claimant_id_type', e.target.value)}
                                                >
                                                    {view.idTypes.map((t) => (
                                                        <option key={t} value={t}>
                                                            {t}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                            <Field label="Authorization letter (if not the owner)" error={releaseForm.errors.authorization}>
                                                <Input
                                                    type="file"
                                                    accept=".pdf,.jpg,.jpeg,.png"
                                                    onChange={(e) => releaseForm.setData('authorization', e.target.files?.[0] ?? null)}
                                                />
                                            </Field>
                                        </>
                                    ) : (
                                        <>
                                            <Field label="Shipping address" error={releaseForm.errors.ship_address}>
                                                <Input
                                                    required
                                                    maxLength={255}
                                                    value={releaseForm.data.ship_address}
                                                    onChange={(e) => releaseForm.setData('ship_address', e.target.value)}
                                                />
                                            </Field>
                                            <Field label="Courier" error={releaseForm.errors.courier}>
                                                <select
                                                    className={selectClass}
                                                    value={releaseForm.data.courier}
                                                    onChange={(e) => releaseForm.setData('courier', e.target.value)}
                                                >
                                                    {view.couriers.map((c) => (
                                                        <option key={c} value={c}>
                                                            {c}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                            <Field label="Tracking number" error={releaseForm.errors.tracking_no}>
                                                <Input
                                                    required
                                                    maxLength={60}
                                                    value={releaseForm.data.tracking_no}
                                                    onChange={(e) => releaseForm.setData('tracking_no', e.target.value)}
                                                />
                                            </Field>
                                        </>
                                    )}
                                    <Button type="submit" disabled={releaseForm.processing}>
                                        Release item
                                    </Button>
                                </form>

                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(`${base}/${item.item_id}/resend-code`)}
                                    >
                                        New claim code
                                    </Button>
                                </div>

                                <form
                                    className="space-y-2"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        unmatchForm.post(`${base}/${item.item_id}/unmatch`);
                                    }}
                                >
                                    <Field label="Wrong match? Reason" error={unmatchForm.errors.reason}>
                                        <Input
                                            required
                                            maxLength={400}
                                            value={unmatchForm.data.reason}
                                            onChange={(e) => unmatchForm.setData('reason', e.target.value)}
                                        />
                                    </Field>
                                    <Button type="submit" size="sm" variant="outline" disabled={unmatchForm.processing}>
                                        Unmatch
                                    </Button>
                                </form>
                            </>
                        )}

                        {canManage && item.status === 'In storage' && (
                            <form
                                className="space-y-3"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    proposeForm.post(`${base}/${item.item_id}/propose-disposal`);
                                }}
                            >
                                <h3 className="font-semibold">Propose disposal</h3>
                                <Field label="Reason" error={proposeForm.errors.reason}>
                                    <Input
                                        required
                                        maxLength={255}
                                        value={proposeForm.data.reason}
                                        onChange={(e) => proposeForm.setData('reason', e.target.value)}
                                    />
                                </Field>
                                <Button type="submit" variant="outline" disabled={proposeForm.processing}>
                                    Send for disposal approval
                                </Button>
                            </form>
                        )}

                        {canDispose && item.status === 'For disposal' && item.disposal_proposed_by !== myUserId && (
                            <form
                                className="space-y-3"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    disposeForm.post(`${base}/${item.item_id}/dispose`);
                                }}
                            >
                                <h3 className="font-semibold">Disposal approval</h3>
                                <Field label="Decision">
                                    <select
                                        className={selectClass}
                                        value={disposeForm.data.decision}
                                        onChange={(e) => disposeForm.setData('decision', e.target.value as 'keep' | 'dispose')}
                                    >
                                        <option value="dispose">Approve disposal</option>
                                        <option value="keep">Keep 30 more days</option>
                                    </select>
                                </Field>
                                {disposeForm.data.decision === 'dispose' && (
                                    <>
                                        <Field label="Method" error={disposeForm.errors.method}>
                                            <select
                                                className={selectClass}
                                                value={disposeForm.data.method}
                                                onChange={(e) => disposeForm.setData('method', e.target.value)}
                                            >
                                                {(item.disposal_methods ?? []).map((m) => (
                                                    <option key={m} value={m}>
                                                        {m}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        <Field label="Witness (another person)" error={disposeForm.errors.witness}>
                                            <Input
                                                required
                                                maxLength={128}
                                                value={disposeForm.data.witness}
                                                onChange={(e) => disposeForm.setData('witness', e.target.value)}
                                            />
                                        </Field>
                                    </>
                                )}
                                <Field label="Note (optional)" error={disposeForm.errors.note}>
                                    <Input
                                        maxLength={300}
                                        value={disposeForm.data.note}
                                        onChange={(e) => disposeForm.setData('note', e.target.value)}
                                    />
                                </Field>
                                <Button type="submit" variant="destructive" disabled={disposeForm.processing}>
                                    Save decision
                                </Button>
                            </form>
                        )}
                    </CardContent>
                </Card>
            </div>
        </div>
    );
}

function InquiryDetail({ view }: { view: ViewInquiry }) {
    const q = view.inquiry;
    const closeForm = useForm({ note: '' });

    return (
        <div className="space-y-4">
            <p>
                <Link className={linkClass} href={`${base}?tab=inquiries`}>
                    ← Guest inquiries
                </Link>
            </p>
            <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <Card>
                    <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="flex items-center gap-2">
                            <span>{q.ref_no}</span>
                            <Badge>{q.status}</Badge>
                        </CardTitle>
                        <span className={muted}>{q.source}</span>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <p>{q.description}</p>
                        <dl className="grid gap-2 text-sm sm:grid-cols-[120px_1fr]">
                            <dt className={muted}>Guest</dt>
                            <dd>
                                {q.guest_name} · {[q.phone, q.email].filter(Boolean).join(' ')}
                            </dd>
                            {q.category && (
                                <>
                                    <dt className={muted}>Category</dt>
                                    <dd>{q.category}</dd>
                                </>
                            )}
                            {q.lost_place && (
                                <>
                                    <dt className={muted}>Place</dt>
                                    <dd>{q.lost_place}</dd>
                                </>
                            )}
                            {q.lost_on && (
                                <>
                                    <dt className={muted}>Lost on</dt>
                                    <dd>{q.lost_on}</dd>
                                </>
                            )}
                        </dl>

                        {q.status === 'Open' && (
                            <div className="space-y-2 pt-2">
                                <h3 className="text-sm font-semibold">Possible matches in storage</h3>
                                {view.suggestions.length === 0 ? (
                                    <p className={muted}>No matching items found yet.</p>
                                ) : (
                                    view.suggestions.map((i) => (
                                        <div key={i.item_id} className="flex flex-wrap items-center justify-between gap-2 rounded border px-3 py-2 text-sm">
                                            <div>
                                                <Link className={linkClass} href={`${base}?item=${encodeURIComponent(i.item_id)}`}>
                                                    <strong>{i.tag_no}</strong>
                                                </Link>{' '}
                                                · {i.category} ({i.status})
                                                <div className={muted}>{i.description}</div>
                                            </div>
                                            {i.status === 'In storage' && (
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        router.post(`${base}/${i.item_id}/match`, {
                                                            inquiry_id: q.inquiry_id,
                                                        })
                                                    }
                                                >
                                                    Match
                                                </Button>
                                            )}
                                        </div>
                                    ))
                                )}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {q.status === 'Open' && (
                    <Card className="h-fit">
                        <CardHeader>
                            <CardTitle>Close inquiry</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                className="space-y-3"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    closeForm.post(`${base}/inquiries/${q.inquiry_id}/close`);
                                }}
                            >
                                <Field label="Note to guest (optional)" error={closeForm.errors.note}>
                                    <Input
                                        maxLength={255}
                                        value={closeForm.data.note}
                                        onChange={(e) => closeForm.setData('note', e.target.value)}
                                    />
                                </Field>
                                <Button type="submit" variant="secondary" disabled={closeForm.processing}>
                                    Close as not found
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                )}
            </div>
        </div>
    );
}

function ReportItemForm({ data, canManage }: { data: ReportTabData; canManage: boolean }) {
    const form = useForm<{
        category: string;
        description: string;
        found_area: string;
        room_id: string;
        outlet_id: string;
        found_place: string;
        found_at: string;
        found_by_employee_id: string;
        notes: string;
        photo: File | null;
    }>({
        category: data.categories[0] ?? '',
        description: '',
        found_area: data.defaultArea,
        room_id: data.defaultRoomId,
        outlet_id: '',
        found_place: '',
        found_at: data.defaultFoundAt,
        found_by_employee_id: '',
        notes: '',
        photo: null,
    });

    return (
        <Card>
            <CardHeader>
                <CardTitle>Report a found item</CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    className="max-w-xl space-y-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.post(`${base}/report`, { forceFormData: true });
                    }}
                >
                    <Field label="Category" error={form.errors.category}>
                        <select
                            className={selectClass}
                            required
                            value={form.data.category}
                            onChange={(e) => form.setData('category', e.target.value)}
                        >
                            {data.categories.map((c) => (
                                <option key={c} value={c}>
                                    {c}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Description" error={form.errors.description}>
                        <textarea
                            className="w-full rounded-md border bg-background p-2 text-sm"
                            rows={2}
                            maxLength={500}
                            required
                            placeholder="Colour, brand, what is inside…"
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                        />
                    </Field>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Where found" error={form.errors.found_area}>
                            <select
                                className={selectClass}
                                value={form.data.found_area}
                                onChange={(e) => form.setData('found_area', e.target.value)}
                            >
                                {data.areas.map((a) => (
                                    <option key={a} value={a}>
                                        {a}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="When found" error={form.errors.found_at}>
                            <Input
                                type="datetime-local"
                                required
                                value={form.data.found_at}
                                onChange={(e) => form.setData('found_at', e.target.value)}
                            />
                        </Field>
                    </div>
                    {form.data.found_area === 'Room' && (
                        <Field label="Room" error={form.errors.room_id}>
                            <select
                                className={selectClass}
                                required
                                value={form.data.room_id}
                                onChange={(e) => form.setData('room_id', e.target.value)}
                            >
                                <option value="">Select room…</option>
                                {data.rooms.map((r) => (
                                    <option key={r.room_id} value={r.room_id}>
                                        Room {r.room_no}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    {form.data.found_area === 'Restaurant' && (
                        <Field label="Restaurant or bar" error={form.errors.outlet_id}>
                            <select
                                className={selectClass}
                                required
                                value={form.data.outlet_id}
                                onChange={(e) => form.setData('outlet_id', e.target.value)}
                            >
                                <option value="">Select outlet…</option>
                                {data.outlets.map((o) => (
                                    <option key={o.outlet_id} value={o.outlet_id}>
                                        {o.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    {form.data.found_area === 'Other' && (
                        <Field label="Exact place" error={form.errors.found_place}>
                            <Input
                                required
                                maxLength={160}
                                placeholder="Lobby, pool, parking…"
                                value={form.data.found_place}
                                onChange={(e) => form.setData('found_place', e.target.value)}
                            />
                        </Field>
                    )}
                    {canManage && (
                        <Field label="Found by (optional)" error={form.errors.found_by_employee_id}>
                            <select
                                className={selectClass}
                                value={form.data.found_by_employee_id}
                                onChange={(e) => form.setData('found_by_employee_id', e.target.value)}
                            >
                                <option value="">Me</option>
                                {data.employees.map((emp) => (
                                    <option key={emp.value} value={emp.value}>
                                        {emp.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    <Field label="Photo (optional, JPG/PNG)" error={form.errors.photo}>
                        <Input
                            type="file"
                            accept=".jpg,.jpeg,.png"
                            onChange={(e) => form.setData('photo', e.target.files?.[0] ?? null)}
                        />
                    </Field>
                    <Field label="Notes (optional)" error={form.errors.notes}>
                        <Input maxLength={500} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                    </Field>
                    <p className={muted}>Standard items are held for {data.holdDays} days.</p>
                    <Button type="submit" disabled={form.processing}>
                        Log found item
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}

function InquiriesTab({ data }: { data: InquiriesTabData }) {
    const form = useForm({
        source: 'Front desk',
        guest_name: '',
        email: '',
        phone: '',
        res_no: '',
        category: '',
        description: '',
        lost_place: '',
        lost_on: '',
    });

    return (
        <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <Card>
                <CardHeader>
                    <CardTitle>Guest inquiries</CardTitle>
                </CardHeader>
                <CardContent>
                    <div className="overflow-x-auto rounded-md border">
                        <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                            <thead className="border-b bg-muted/40">
                                <tr>
                                    <th>Ref</th>
                                    <th>Guest</th>
                                    <th>Lost item</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.rows.map((q) => (
                                    <tr key={q.inquiry_id} className="border-b last:border-0">
                                        <td>
                                            <Link className={linkClass} href={`${base}?inquiry=${encodeURIComponent(q.inquiry_id)}`}>
                                                <strong>{q.ref_no}</strong>
                                            </Link>
                                            <div className={muted}>{q.source}</div>
                                        </td>
                                        <td>
                                            {q.guest_name}
                                            <div className={muted}>{[q.phone, q.email].filter(Boolean).join(' ')}</div>
                                        </td>
                                        <td>
                                            {q.description}
                                            {q.lost_on && <div className={muted}>Lost {q.lost_on}</div>}
                                        </td>
                                        <td>
                                            <Badge variant="outline">{q.status}</Badge>
                                        </td>
                                    </tr>
                                ))}
                                {data.rows.length === 0 && (
                                    <tr>
                                        <td colSpan={4} className={muted}>
                                            No open inquiries.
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
                    <CardTitle>New guest inquiry</CardTitle>
                </CardHeader>
                <CardContent>
                    <form
                        className="space-y-3"
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            form.post(`${base}/inquiries`);
                        }}
                    >
                        <Field label="Source">
                            <select
                                className={selectClass}
                                value={form.data.source}
                                onChange={(e) => form.setData('source', e.target.value)}
                            >
                                {data.sources.map((s) => (
                                    <option key={s} value={s}>
                                        {s}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Guest name" error={form.errors.guest_name}>
                            <Input
                                required
                                maxLength={128}
                                value={form.data.guest_name}
                                onChange={(e) => form.setData('guest_name', e.target.value)}
                            />
                        </Field>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field label="Phone" error={form.errors.phone}>
                                <Input maxLength={40} value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />
                            </Field>
                            <Field label="Email" error={form.errors.email}>
                                <Input
                                    type="email"
                                    maxLength={128}
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                />
                            </Field>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field label="Booking ref (optional)" error={form.errors.res_no}>
                                <Input maxLength={30} value={form.data.res_no} onChange={(e) => form.setData('res_no', e.target.value)} />
                            </Field>
                            <Field label="Category" error={form.errors.category}>
                                <select
                                    className={selectClass}
                                    value={form.data.category}
                                    onChange={(e) => form.setData('category', e.target.value)}
                                >
                                    <option value="">Any</option>
                                    {data.categories.map((c) => (
                                        <option key={c} value={c}>
                                            {c}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </div>
                        <Field label="What was lost" error={form.errors.description}>
                            <textarea
                                className="w-full rounded-md border bg-background p-2 text-sm"
                                rows={2}
                                maxLength={500}
                                required
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                            />
                        </Field>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field label="Where lost" error={form.errors.lost_place}>
                                <Input
                                    maxLength={160}
                                    value={form.data.lost_place}
                                    onChange={(e) => form.setData('lost_place', e.target.value)}
                                />
                            </Field>
                            <Field label="Date lost" error={form.errors.lost_on}>
                                <Input
                                    type="date"
                                    value={form.data.lost_on}
                                    onChange={(e) => form.setData('lost_on', e.target.value)}
                                />
                            </Field>
                        </div>
                        <Button type="submit" disabled={form.processing}>
                            Save inquiry
                        </Button>
                    </form>
                </CardContent>
            </Card>
        </div>
    );
}

export default function LostFound({ tabs, tab, canManage, canDispose, myUserId, viewItem, viewInquiry, data }: Props) {
    const itemsRows = !viewItem && !viewInquiry && tab !== 'report' && tab !== 'inquiries' ? (data as ItemsTabData).rows : [];

    return (
        <AppLayout>
            <Head title={`Lost & Found | ${tabs[tab] ?? 'Lost & Found'}`} />
            <div className="space-y-4">
                <div className="flex flex-wrap gap-2">
                    {Object.entries(tabs).map(([key, label]) => (
                        <Button key={key} asChild size="sm" variant={tab === key && !viewItem && !viewInquiry ? 'default' : 'outline'}>
                            <Link href={`${base}?tab=${encodeURIComponent(key)}`}>{label}</Link>
                        </Button>
                    ))}
                </div>

                {viewItem ? (
                    <ItemDetail view={viewItem} canManage={canManage} canDispose={canDispose} myUserId={myUserId} />
                ) : viewInquiry ? (
                    <InquiryDetail view={viewInquiry} />
                ) : tab === 'report' ? (
                    <ReportItemForm data={data as ReportTabData} canManage={canManage} />
                ) : tab === 'inquiries' ? (
                    <InquiriesTab data={data as InquiriesTabData} />
                ) : (
                    <Card>
                        <CardHeader>
                            <CardTitle>{tabs[tab]}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                    <thead className="border-b bg-muted/40">
                                        <tr>
                                            <th>Tag</th>
                                            <th>Item</th>
                                            <th>Found</th>
                                            <th>Storage / Hold</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {itemsRows.map((item) => (
                                            <tr key={item.item_id} className="border-b last:border-0">
                                                <td>
                                                    <Link className={linkClass} href={`${base}?item=${encodeURIComponent(item.item_id)}`}>
                                                        <strong>{item.tag_no}</strong>
                                                    </Link>
                                                    <div className={muted}>{item.category}</div>
                                                </td>
                                                <td>{item.description}</td>
                                                <td>
                                                    {item.room_no ? `Room ${item.room_no}` : item.outlet_name || item.found_place || item.found_area}
                                                    <div className={muted}>{item.found_at}</div>
                                                </td>
                                                <td>
                                                    {item.storage_location ?? '—'}
                                                    {item.hold_until && <div className={muted}>Until {item.hold_until}</div>}
                                                </td>
                                                <td>
                                                    <Badge variant="outline">{item.status}</Badge>
                                                </td>
                                            </tr>
                                        ))}
                                        {itemsRows.length === 0 && (
                                            <tr>
                                                <td colSpan={5} className={muted}>
                                                    No items here.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
