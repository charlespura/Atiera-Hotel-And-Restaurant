import { t as translate } from '@/lib/i18n';
import { FlashMessage, FormModal, EmptyState } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from '@inertiajs/react';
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

function Field({ label, error, children }: { label: ReactNode; error?: string; children: ReactNode }) {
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

    return <Panel title={translate("Book a facility")}>
        <form onSubmit={submit} className="space-y-3">
            <Field label={translate("Facility")} error={form.errors.facility_id}>
                <select required className={selectClass} value={form.data.facility_id} onChange={(e) => form.setData('facility_id', e.target.value)}>
                    <option value="">{translate("Select a facility")}</option>
                    {facilities.filter((facility) => Boolean(facility.is_active)).map((facility) =>
                        <option key={facility.facility_id} value={facility.facility_id}>
                            {facility.name}  {translate("·")} {facility.type}{facility.capacity ? ' · ' + facility.capacity + ' people' : ''}
                        </option>
                    )}
                </select>
            </Field>
            <Field label={translate("Date")} error={form.errors.date}>
                <Input type="date" required min={today} value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} />
            </Field>
            <div className="grid grid-cols-2 gap-3">
                <Field label={translate("From")} error={form.errors.start_time}>
                    <Input type="time" required value={form.data.start_time} onChange={(e) => form.setData('start_time', e.target.value)} />
                </Field>
                <Field label={translate("To")} error={form.errors.end_time}>
                    <Input type="time" required value={form.data.end_time} onChange={(e) => form.setData('end_time', e.target.value)} />
                </Field>
            </div>
            <Field label={translate("People (optional)")} error={form.errors.attendees}>
                <Input type="number" min="1" value={form.data.attendees} onChange={(e) => form.setData('attendees', e.target.value)} />
            </Field>
            <Field label={translate("Purpose")} error={form.errors.purpose}>
                <Input required maxLength={255} value={form.data.purpose} onChange={(e) => form.setData('purpose', e.target.value)} />
            </Field>
            <p className="text-sm text-muted-foreground">
                {canManage ? translate("Your booking is approved immediately if the facility is available.") : translate("The Administrative office reviews your booking request.")}
            </p>
            <Button disabled={form.processing}>{canManage ? translate("Book") : translate("Request booking")}</Button>
        </form>
        <a className={linkClass + ' text-sm'} href="/log2/fleet/trips.php?new=1">{translate("Request a vehicle trip")}</a>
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
        <Field label={translate("Review note (required to reject)")} error={form.errors.note}>
            <Input maxLength={500} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
        </Field>
        <div className="flex gap-2">
            <Button size="sm" value="approve" disabled={form.processing || Boolean(booking.clash)}>{translate("Approve")}</Button>
            <Button size="sm" value="reject" variant="outline" disabled={form.processing}>{translate("Reject")}</Button>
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

    return <Panel title={editing ? translate("Edit facility") : translate("Add facility")}>
        <form className="space-y-3" onSubmit={submit}>
            <Field label={translate("Name")} error={form.errors.name}>
                <Input required maxLength={128} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
            </Field>
            <Field label={<>{translate("Type")}{canManageTypes && <>  {translate("·")} <a className={linkClass} href="/adm/administrative/facility-types">{translate("Manage types")}</a></>}</>} error={form.errors.type}>
                <select required className={selectClass} value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>
                    {choices.map((type) => <option key={type}>{type}</option>)}
                </select>
            </Field>
            <Field label={translate("Location")} error={form.errors.location}>
                <Input maxLength={128} value={form.data.location} onChange={(e) => form.setData('location', e.target.value)} />
            </Field>
            <Field label={translate("Capacity (people)")} error={form.errors.capacity}>
                <Input type="number" min="1" value={form.data.capacity} onChange={(e) => form.setData('capacity', e.target.value)} />
            </Field>
            <Field label={translate("Description")} error={form.errors.description}>
                <Input maxLength={500} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
            </Field>
            <Field label={translate("Status")} error={form.errors.is_active}>
                <select className={selectClass} value={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.value)}>
                    <option value="1">{translate("Active")}</option>
                    <option value="0">{translate("Inactive")}</option>
                </select>
            </Field>
            <div className="flex items-center gap-3">
                <Button disabled={form.processing}>{translate("Save facility")}</Button>
                {editing && <Link className={linkClass + ' text-sm'} href={base + '?from=' + from} preserveScroll>{translate("Cancel edit")}</Link>}
            </div>
        </form>
    </Panel>;
}

export default function Facilities(props: Props) {
    const { canManage, canReserve, editing, facilities, from, days, queue, mine } = props;

    return <>
        <Head title={translate("Facilities")} />
        <div className="space-y-5">
            <PageTitle title={translate("Facilities")} fallback />
            <FlashMessage />
            <div className="hr-split hr-split-form">
                <div className="space-y-5">
                    {canManage && <Panel title={translate("Bookings to approve")}>
                        {queue.length === 0 && <EmptyState>{translate("No bookings awaiting review.")}</EmptyState>}
                        {queue.map((booking) => <article key={booking.reservation_id} className="grid gap-3 rounded-md border p-3 sm:grid-cols-2">
                            <div className="space-y-1 text-sm">
                                <h3 className="font-semibold">{booking.facility}</h3>
                                <p>{booking.span}</p>
                                <p>{booking.purpose}{booking.attendees ? ' · ' + booking.attendees + ' people' : ''}</p>
                                <p className="text-muted-foreground">{booking.name}{booking.department_name ? ' · ' + booking.department_name : ''}</p>
                                {booking.clash && <p><Badge variant="destructive">{translate("Conflict")}</Badge> {booking.clash.name}  {translate("already has it.")}</p>}
                            </div>
                            <ReviewForm booking={booking} />
                        </article>)}
                    </Panel>}
                    <Panel title={translate("Schedule")}>
                        <div className="max-w-48">
                            <Field label={translate("Week starting")}>
                                <Input type="date" value={from} onChange={(e) => {
                                    if (e.target.value) router.get(base, { from: e.target.value }, { preserveScroll: true });
                                }} />
                            </Field>
                        </div>
                        {days.map((day) => <section key={day.date} className="border-t pt-3 text-sm">
                            <h3 className="mb-2 font-semibold">{day.date}</h3>
                            {day.bookings.length === 0 && <EmptyState>{translate("No bookings.")}</EmptyState>}
                            {day.bookings.map((booking) => <article key={booking.reservation_id} className="mb-2 rounded-md bg-muted/50 p-3">
                                <p><strong>{booking.facility}</strong>  {translate("·")} {booking.span}</p>
                                <p>{booking.purpose}  {translate("·")} {booking.name} {booking.status === 'Pending' && <Badge variant="secondary">{translate("Pending")}</Badge>}</p>
                            </article>)}
                        </section>)}
                    </Panel>
                    {canReserve && <Panel title={translate("My bookings")}>
                        {mine.length === 0 && <EmptyState>{translate("No bookings yet.")}</EmptyState>}
                        {mine.map((booking) => <article key={booking.reservation_id} className="flex flex-wrap items-start justify-between gap-2 rounded-md border p-3 text-sm">
                            <div>
                                <p><strong>{booking.facility}</strong>  {translate("·")} {booking.span}</p>
                                <p>{booking.purpose}</p>
                                {booking.review_note && <p className="text-muted-foreground">{translate("Admin:")} {booking.review_note}</p>}
                            </div>
                            <div className="flex items-center gap-2">
                                <Badge variant="secondary">{booking.status}</Badge>
                                {booking.future && ['Pending', 'Approved'].includes(booking.status) &&
                                    <Button type="button" size="sm" variant="outline" onClick={() => {
                                        if (window.confirm(translate("Cancel this booking?"))) router.post(base + '/bookings/' + booking.reservation_id + '/cancel', {}, { preserveScroll: true });
                                    }}>{translate("Cancel")}</Button>}
                            </div>
                        </article>)}
                    </Panel>}
                    {canManage && <Panel title={translate("Facility register")}>
                        {facilities.length === 0 && <EmptyState>{translate("No facilities yet.")}</EmptyState>}
                        {facilities.map((facility) => <article key={facility.facility_id} className="flex flex-wrap items-start justify-between gap-2 rounded-md border p-3 text-sm">
                            <div>
                                <p><strong>{facility.name}</strong>  {translate("·")} {facility.type}</p>
                                <p>{[facility.location, facility.capacity ? facility.capacity + ' people' : null, facility.description].filter(Boolean).join(' · ')}</p>
                            </div>
                            <div className="flex items-center gap-3">
                                <Badge variant="outline">{facility.is_active ? translate("Active") : translate("Inactive")}</Badge>
                                <Link className={linkClass} href={base + '?from=' + from + '&edit=' + encodeURIComponent(facility.facility_id)} preserveScroll>
                                    {translate("Edit")}<span className="sr-only"> {facility.name}</span>
                                </Link>
                            </div>
                        </article>)}
                    </Panel>}
                </div>
                <aside className="space-y-5">
                    {canReserve && <BookingForm {...props} />}
                    {canManage && <FacilityForm key="new" {...props} editing={null} />}
                    {canManage && editing && <FormModal onClose={() => router.visit(base + '?from=' + from, { preserveScroll: true })}><FacilityForm key={editing.facility_id} {...props} /></FormModal>}
                </aside>
            </div>
        </div>
    </>;
}

Facilities.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
