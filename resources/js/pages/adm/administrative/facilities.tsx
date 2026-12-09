import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Facility = {
    facility_id: string;
    name: string;
    type: string;
    location: string | null;
    capacity: number | null;
    description: string | null;
    is_active: number | boolean;
};
type Booking = {
    reservation_id: string;
    facility: string;
    purpose: string;
    span: string;
    status: string;
    name?: string;
    department_name?: string | null;
    review_note?: string | null;
    attendees: number | null;
    future: boolean;
    clash?: { name: string } | null;
};
type Props = {
    canManage: boolean;
    canReserve: boolean;
    canManageTypes: boolean;
    facilities: Facility[];
    types: string[];
    from: string;
    today: string;
    tomorrow: string;
    days: { date: string; bookings: Booking[] }[];
    mine: Booking[];
    queue: Booking[];
    editing: Facility | null;
};

const base = '/adm/administrative/facilities';
const selectClass = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const linkClass = 'font-medium underline underline-offset-4';

function Panel({ title, children }: { title: string; children: ReactNode }) {
    return <Card>
        <CardHeader><CardTitle className="text-lg">{title}</CardTitle></CardHeader>
        <CardContent className="space-y-4">{children}</CardContent>
    </Card>;
}

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return <label className="grid gap-1.5 text-sm font-medium">
        <span>{label}</span>
        {children}
        <InputError message={error} />
    </label>;
}

function BookingForm({ canManage, facilities, today, tomorrow }: Pick<Props, 'canManage' | 'facilities' | 'today' | 'tomorrow'>) {
    const form = useForm({ facility_id: '', date: tomorrow, start_time: '', end_time: '', attendees: '', purpose: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/bookings', { preserveScroll: true });
    }

    return <Panel title="Book a facility">
        <form onSubmit={submit} className="space-y-3">
            <Field label="Facility" error={form.errors.facility_id}>
                <select required className={selectClass} value={form.data.facility_id} onChange={(e) => form.setData('facility_id', e.target.value)}>
                    <option value="">Select a facility</option>
                    {facilities.filter((facility) => Boolean(facility.is_active)).map((facility) =>
                        <option key={facility.facility_id} value={facility.facility_id}>
                            {facility.name} · {facility.type}{facility.capacity ? ' · ' + facility.capacity + ' people' : ''}
                        </option>
                    )}
                </select>
            </Field>
            <Field label="Date" error={form.errors.date}>
                <Input type="date" required min={today} value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} />
            </Field>
            <div className="grid grid-cols-2 gap-3">
                <Field label="From" error={form.errors.start_time}>
                    <Input type="time" required value={form.data.start_time} onChange={(e) => form.setData('start_time', e.target.value)} />
                </Field>
                <Field label="To" error={form.errors.end_time}>
                    <Input type="time" required value={form.data.end_time} onChange={(e) => form.setData('end_time', e.target.value)} />
                </Field>
            </div>
            <Field label="People (optional)" error={form.errors.attendees}>
                <Input type="number" min="1" value={form.data.attendees} onChange={(e) => form.setData('attendees', e.target.value)} />
            </Field>
            <Field label="Purpose" error={form.errors.purpose}>
                <Input required maxLength={255} value={form.data.purpose} onChange={(e) => form.setData('purpose', e.target.value)} />
            </Field>
            <p className="text-sm text-muted-foreground">
                {canManage ? 'Your booking is approved immediately if the facility is available.' : 'The Administrative office reviews your booking request.'}
            </p>
            <Button disabled={form.processing}>{canManage ? 'Book' : 'Request booking'}</Button>
        </form>
        <a className={linkClass + ' text-sm'} href="/log2/fleet/trips.php?new=1">Request a vehicle trip</a>
    </Panel>;
}

function ReviewForm({ booking }: { booking: Booking }) {
    const form = useForm({ decision: '', note: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const button = (event.nativeEvent as SubmitEvent).submitter;
        if (button instanceof HTMLButtonElement && button.value) {
            form.transform((data) => ({ ...data, decision: button.value }));
            form.post(base + '/bookings/' + booking.reservation_id + '/review', { preserveScroll: true });
        }
    }

    return <form className="space-y-2" onSubmit={submit}>
        <Field label="Review note (required to reject)" error={form.errors.note}>
            <Input maxLength={500} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
        </Field>
        <div className="flex gap-2">
            <Button size="sm" value="approve" disabled={form.processing || Boolean(booking.clash)}>Approve</Button>
            <Button size="sm" value="reject" variant="outline" disabled={form.processing}>Reject</Button>
        </div>
    </form>;
}

function FacilityForm({ editing, from, types, canManageTypes }: Pick<Props, 'editing' | 'from' | 'types' | 'canManageTypes'>) {
    const oldType = editing?.type;
    const choices = oldType && !types.includes(oldType) ? [...types, oldType] : types;
    const form = useForm({
        facility_id: editing?.facility_id ?? '',
        name: editing?.name ?? '',
        type: oldType ?? (types.includes('Room') ? 'Room' : (types[0] ?? '')),
        location: editing?.location ?? '',
        capacity: editing?.capacity?.toString() ?? '',
        description: editing?.description ?? '',
        is_active: editing && !editing.is_active ? '0' : '1',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/rooms?from=' + from, { preserveScroll: true });
    }

    return <Panel title={editing ? 'Edit facility' : 'Add facility'}>
        <form className="space-y-3" onSubmit={submit}>
            <Field label="Name" error={form.errors.name}>
                <Input required maxLength={128} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
            </Field>
            <Field label="Type" error={form.errors.type}>
                <select required className={selectClass} value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>
                    {choices.map((type) => <option key={type}>{type}</option>)}
                </select>
            </Field>
            {canManageTypes && <a className={linkClass + ' text-sm'} href="/shared/settings/configurable-types.php?group=facility_type">Manage facility types</a>}
            <Field label="Location" error={form.errors.location}>
                <Input maxLength={128} value={form.data.location} onChange={(e) => form.setData('location', e.target.value)} />
            </Field>
            <Field label="Capacity (people)" error={form.errors.capacity}>
                <Input type="number" min="1" value={form.data.capacity} onChange={(e) => form.setData('capacity', e.target.value)} />
            </Field>
            <Field label="Description" error={form.errors.description}>
                <Input maxLength={500} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
            </Field>
            <Field label="Status" error={form.errors.is_active}>
                <select className={selectClass} value={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.value)}>
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>
            </Field>
            <div className="flex items-center gap-3">
                <Button disabled={form.processing}>Save facility</Button>
                {editing && <Link className={linkClass + ' text-sm'} href={base + '?from=' + from} preserveScroll>Cancel edit</Link>}
            </div>
        </form>
    </Panel>;
}

export default function Facilities(props: Props) {
    const { canManage, canReserve, editing, facilities, from, days, queue, mine } = props;
    const flash = usePage<{ flash?: { danger?: string; success?: string; info?: string } }>().props.flash;
    const message = flash?.danger ?? flash?.success ?? flash?.info;

    return <>
        <Head title="Facilities" />
        <main className="mx-auto w-full max-w-7xl space-y-5 p-4 md:p-6">
            <h1 className="text-2xl font-semibold">Facilities</h1>
            {message && <p role={flash?.danger ? 'alert' : 'status'} className="rounded-md border bg-muted p-3 text-sm">{message}</p>}
            <div className="grid gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <div className="space-y-5">
                    {canManage && <Panel title="Bookings to approve">
                        {queue.length === 0 && <p className="text-sm text-muted-foreground">No bookings awaiting review.</p>}
                        {queue.map((booking) => <article key={booking.reservation_id} className="grid gap-3 rounded-md border p-3 sm:grid-cols-2">
                            <div className="space-y-1 text-sm">
                                <h3 className="font-semibold">{booking.facility}</h3>
                                <p>{booking.span}</p>
                                <p>{booking.purpose}{booking.attendees ? ' · ' + booking.attendees + ' people' : ''}</p>
                                <p className="text-muted-foreground">{booking.name}{booking.department_name ? ' · ' + booking.department_name : ''}</p>
                                {booking.clash && <p><Badge variant="destructive">Conflict</Badge> {booking.clash.name} already has it.</p>}
                            </div>
                            <ReviewForm booking={booking} />
                        </article>)}
                    </Panel>}
                    <Panel title="Schedule">
                        <div className="max-w-48">
                            <Field label="Week starting">
                                <Input type="date" value={from} onChange={(e) => {
                                    if (e.target.value) router.get(base, { from: e.target.value }, { preserveScroll: true });
                                }} />
                            </Field>
                        </div>
                        {days.map((day) => <section key={day.date} className="border-t pt-3 text-sm">
                            <h3 className="mb-2 font-semibold">{day.date}</h3>
                            {day.bookings.length === 0 && <p className="text-muted-foreground">No bookings.</p>}
                            {day.bookings.map((booking) => <article key={booking.reservation_id} className="mb-2 rounded-md bg-muted/50 p-3">
                                <p><strong>{booking.facility}</strong> · {booking.span}</p>
                                <p>{booking.purpose} · {booking.name} {booking.status === 'Pending' && <Badge variant="secondary">Pending</Badge>}</p>
                            </article>)}
                        </section>)}
                    </Panel>
                    {canReserve && <Panel title="My bookings">
                        {mine.length === 0 && <p className="text-sm text-muted-foreground">No bookings yet.</p>}
                        {mine.map((booking) => <article key={booking.reservation_id} className="flex flex-wrap items-start justify-between gap-2 rounded-md border p-3 text-sm">
                            <div>
                                <p><strong>{booking.facility}</strong> · {booking.span}</p>
                                <p>{booking.purpose}</p>
                                {booking.review_note && <p className="text-muted-foreground">Admin: {booking.review_note}</p>}
                            </div>
                            <div className="flex items-center gap-2">
                                <Badge variant="secondary">{booking.status}</Badge>
                                {booking.future && ['Pending', 'Approved'].includes(booking.status) &&
                                    <Button type="button" size="sm" variant="outline" onClick={() => {
                                        if (window.confirm('Cancel this booking?')) router.post(base + '/bookings/' + booking.reservation_id + '/cancel', {}, { preserveScroll: true });
                                    }}>Cancel</Button>}
                            </div>
                        </article>)}
                    </Panel>}
                    {canManage && <Panel title="Facility register">
                        {facilities.map((facility) => <article key={facility.facility_id} className="flex flex-wrap items-start justify-between gap-2 rounded-md border p-3 text-sm">
                            <div>
                                <p><strong>{facility.name}</strong> · {facility.type}</p>
                                <p>{[facility.location, facility.capacity ? facility.capacity + ' people' : null, facility.description].filter(Boolean).join(' · ')}</p>
                            </div>
                            <div className="flex items-center gap-3">
                                <Badge variant="outline">{facility.is_active ? 'Active' : 'Inactive'}</Badge>
                                <Link className={linkClass} href={base + '?from=' + from + '&edit=' + encodeURIComponent(facility.facility_id)} preserveScroll>
                                    Edit<span className="sr-only"> {facility.name}</span>
                                </Link>
                            </div>
                        </article>)}
                    </Panel>}
                </div>
                <aside className="space-y-5">
                    {canReserve && <BookingForm {...props} />}
                    {canManage && <FacilityForm key={editing?.facility_id ?? 'new'} {...props} />}
                </aside>
            </div>
        </main>
    </>;
}

Facilities.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
