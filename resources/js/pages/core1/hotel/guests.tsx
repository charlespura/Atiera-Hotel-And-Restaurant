import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Flag = number | boolean;
type Guest = {
    guest_id: string;
    first_name: string;
    last_name: string;
    email: string | null;
    phone: string | null;
    vip: Flag;
    blacklisted: Flag;
};
type Profile = Guest & {
    address: string | null;
    nationality: string | null;
    id_type: string | null;
    masked_id: string | null;
    blacklist_reason: string | null;
    notes: string | null;
    customer_id: string | null;
};
type Stay = {
    reservation_id: string;
    res_no: string;
    arrival: string;
    departure: string;
    status: string;
    type_name: string;
    room_no: string | null;
    spent: string | number;
    rating: number | null;
    comments: string | null;
};
type Feedback = {
    feedback_id: string;
    guest_id: string;
    guest_name: string;
    res_no: string;
    rating: number;
    comments: string | null;
    source: string;
    created_at: string;
};
type Props = {
    tabs: Record<string, string>;
    tab: string;
    search: string;
    guests: (Guest & { stays: number; last_arrival: string | null })[];
    guest: Profile | null;
    stays: Stay[];
    stats: { stays: number; nights: number; spent: number; rating: number | null } | null;
    customers: { customer_id: string; name: string }[];
    feedback: Feedback[];
};

const base = '/core1/hotel/guests';
const selectClass = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const linkClass = 'font-medium underline underline-offset-4';
const muted = 'text-sm text-muted-foreground';
const currency = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
const money = (value: string | number) => currency.format(Number(value));
const guestUrl = (id: string) => base + '?id=' + encodeURIComponent(id);
const name = (guest: Guest) => guest.first_name + ' ' + guest.last_name;

function Status({ guest }: { guest: Guest }) {
    return <span className="inline-flex gap-1">
        {Boolean(guest.vip) && <Badge variant="secondary">VIP</Badge>}
        {Boolean(guest.blacklisted) && <Badge variant="destructive">Blacklisted</Badge>}
    </span>;
}

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return <label className="grid gap-1 text-sm font-medium">
        {label}
        {children}
        <InputError message={error} />
    </label>;
}

function Table({ headers, rows, empty }: {
    headers: string[];
    rows: { id: string; cells: ReactNode[] }[];
    empty: string;
}) {
    return <div className="overflow-x-auto rounded-lg border">
        <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
            <thead className="border-b bg-muted/40"><tr>{headers.map((value) => <th key={value} scope="col">{value}</th>)}</tr></thead>
            <tbody>
                {rows.map(({ id, cells }) => <tr key={id} className="border-b last:border-0">
                    {cells.map((cell, index) => <td key={headers[index]}>{cell}</td>)}
                </tr>)}
                {rows.length === 0 && <tr><td colSpan={headers.length}>{empty}</td></tr>}
            </tbody>
        </table>
    </div>;
}

function Stats({ items }: { items: [string, string | number][] }) {
    return <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        {items.map(([label, value]) => <div key={label} className="rounded-lg border bg-card p-3">
            <dt className={muted}>{label}</dt>
            <dd className="text-lg font-semibold tabular-nums">{value}</dd>
        </div>)}
    </dl>;
}

function ProfileForm({ guest, customers }: { guest: Profile; customers: Props['customers'] }) {
    const form = useForm({
        first_name: guest.first_name, last_name: guest.last_name, email: guest.email ?? '', phone: guest.phone ?? '',
        address: guest.address ?? '', nationality: guest.nationality ?? '', notes: guest.notes ?? '',
        customer_id: customers.some((customer) => customer.customer_id === guest.customer_id) ? guest.customer_id ?? '' : '',
        vip: Boolean(guest.vip), blacklisted: Boolean(guest.blacklisted), blacklist_reason: guest.blacklist_reason ?? '',
    });
    const textFields = [
        ['first_name', 'First name', 80], ['last_name', 'Last name', 80], ['email', 'Email', 128], ['phone', 'Phone', 40],
        ['address', 'Address', 255], ['nationality', 'Nationality', 60],
    ] as const;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/' + encodeURIComponent(guest.guest_id), { preserveScroll: true });
    }

    return <Card>
        <CardHeader><CardTitle>Profile</CardTitle></CardHeader>
        <CardContent>
            <form className="space-y-3" onSubmit={submit}>
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-1 2xl:grid-cols-2">
                    {textFields.map(([key, label, length]) => <Field key={key} label={label} error={form.errors[key]}>
                        <Input value={form.data[key]} type={key === 'email' ? 'email' : 'text'} maxLength={length}
                            onChange={(event) => form.setData(key, event.target.value)} />
                    </Field>)}
                </div>
                <Field label="Preferences and notes" error={form.errors.notes}>
                    <textarea className="rounded-md border bg-background p-2" rows={2} maxLength={500} value={form.data.notes}
                        onChange={(event) => form.setData('notes', event.target.value)} />
                </Field>
                <Field label="Company that pays (city ledger)" error={form.errors.customer_id}>
                    <select className={selectClass} value={form.data.customer_id} onChange={(event) => form.setData('customer_id', event.target.value)}>
                        <option value="">None</option>
                        {customers.map((customer) => <option key={customer.customer_id} value={customer.customer_id}>{customer.name}</option>)}
                    </select>
                </Field>
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={form.data.vip} onChange={(event) => form.setData('vip', event.target.checked)} />
                    VIP
                </label>
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={form.data.blacklisted} onChange={(event) => form.setData('blacklisted', event.target.checked)} />
                    Blacklisted
                </label>
                {form.data.blacklisted && <Field label="Blacklist reason" error={form.errors.blacklist_reason}>
                    <Input required maxLength={255} value={form.data.blacklist_reason}
                        onChange={(event) => form.setData('blacklist_reason', event.target.value)} />
                </Field>}
                <Button type="submit" disabled={form.processing}>Save profile</Button>
            </form>
        </CardContent>
    </Card>;
}

function FeedbackForm({ id, stays }: { id: string; stays: Stay[] }) {
    const form = useForm({ reservation_id: stays[0].reservation_id, rating: '5', comments: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/' + encodeURIComponent(id) + '/feedback', { preserveScroll: true, onSuccess: () => form.reset('comments') });
    }

    return <form onSubmit={submit} className="space-y-3">
        <h3 className="font-semibold">Record feedback given in person</h3>
        <div className="grid items-start gap-3 md:grid-cols-2">
            <Field label="Stay" error={form.errors.reservation_id}>
                <select className={selectClass} value={form.data.reservation_id} onChange={(event) => form.setData('reservation_id', event.target.value)}>
                    {stays.map((stay) => <option key={stay.reservation_id} value={stay.reservation_id}>{stay.res_no}</option>)}
                </select>
            </Field>
            <Field label="Rating" error={form.errors.rating}>
                <select className={selectClass} value={form.data.rating} onChange={(event) => form.setData('rating', event.target.value)}>
                    {['5 - Excellent', '4 - Good', '3 - OK', '2 - Poor', '1 - Very poor'].map((option) => <option key={option} value={option[0]}>{option}</option>)}
                </select>
            </Field>
        </div>
        <Field label="Comments" error={form.errors.comments}>
            <Input maxLength={2000} value={form.data.comments} onChange={(event) => form.setData('comments', event.target.value)} />
        </Field>
        <Button type="submit" variant="outline" disabled={form.processing}>Save feedback</Button>
    </form>;
}

function ProfilePanel({ guest, stats, stays, customers }: { guest: Profile; stats: NonNullable<Props['stats']>; stays: Stay[]; customers: Props['customers'] }) {
    const finished = stays.filter((stay) => stay.status === 'Checked out');

    return <>
        <Link href={base} className={linkClass}>Back to guests</Link>
        <Stats items={[['Stays', stats.stays], ['Nights', stats.nights], ['Total spent', money(stats.spent)], ['Average rating', stats.rating === null ? '-' : stats.rating.toFixed(1) + ' / 5']]} />
        <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_360px]">
            <Card>
                <CardHeader>
                    <CardTitle className="flex flex-wrap items-center gap-2">{name(guest)} <Status guest={guest} /></CardTitle>
                    <p className={muted}>{guest.id_type ? guest.id_type + ' ' + guest.masked_id : 'No ID on file'}</p>
                    {Boolean(guest.blacklisted) && <p className="text-sm text-destructive">{guest.blacklist_reason}</p>}
                </CardHeader>
                <CardContent className="space-y-4">
                    <Table headers={['Stay', 'Room', 'Spent', 'Feedback', 'Status']} empty="No stays yet."
                        rows={stays.map((stay) => ({ id: stay.reservation_id, cells: [
                            <><a href={'/core1/hotel/reservations.php?id=' + encodeURIComponent(stay.reservation_id)} className={linkClass}>{stay.res_no}</a>
                                <p className={muted}>{stay.arrival} to {stay.departure}</p></>,
                            stay.room_no ? stay.type_name + ' / ' + stay.room_no : stay.type_name,
                            money(stay.spent),
                            stay.rating ? <>{stay.rating} / 5 <p className={muted}>{stay.comments}</p></> : '-',
                            <Badge variant="outline">{stay.status}</Badge>,
                        ] }))}
                    />
                    {finished.length > 0 && <FeedbackForm key={guest.guest_id} id={guest.guest_id} stays={finished} />}
                </CardContent>
            </Card>
            <ProfileForm key={guest.guest_id} guest={guest} customers={customers} />
        </div>
    </>;
}

function GuestList({ search, guests }: Pick<Props, 'search' | 'guests'>) {
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const query = String(new FormData(event.currentTarget).get('q') ?? '');
        router.get(base, query ? { q: query } : {});
    }

    return <>
        <form onSubmit={submit} className="flex max-w-lg gap-2">
            <Input key={search} type="search" name="q" aria-label="Search guests" placeholder="Name, email or phone" defaultValue={search} maxLength={80} />
            <Button type="submit">Search</Button>
        </form>
        <Table headers={['Guest', 'Contact', 'Stays', 'Last arrival']} empty={search ? 'No guests match this search.' : 'No guests yet.'}
            rows={guests.map((guest) => ({ id: guest.guest_id, cells: [
                <div className="flex flex-wrap items-center gap-2"><Link href={guestUrl(guest.guest_id)} className={linkClass}>{name(guest)}</Link><Status guest={guest} /></div>,
                <>{guest.email}<p className={muted}>{guest.phone}</p></>, guest.stays, guest.last_arrival ?? '-',
            ] }))}
        />
    </>;
}

function FeedbackList({ feedback }: { feedback: Feedback[] }) {
    const count = feedback.length;
    const average = count ? (feedback.reduce((total, row) => total + row.rating, 0) / count).toFixed(2) + ' / 5' : '-';
    const high = count ? Math.round(feedback.filter((row) => row.rating >= 4).length * 100 / count) + '%' : '-';

    return <>
        <Stats items={[['Average rating', average], ['Responses', count], ['Rated 4 or 5', high], ['Rated 1 or 2', feedback.filter((row) => row.rating <= 2).length]]} />
        <Table headers={['Guest', 'Rating', 'Comments', 'When']} empty="No feedback yet. Guests get a feedback link at check-out."
            rows={feedback.map((row) => ({ id: row.feedback_id, cells: [
                <><Link href={guestUrl(row.guest_id)} className={linkClass}>{row.guest_name}</Link><p className={muted}>{row.res_no} / {row.source}</p></>,
                row.rating + ' / 5', row.comments ?? '', row.created_at,
            ] }))}
        />
    </>;
}

export default function Guests({ tabs, tab, search, guests, guest, stays, stats, customers, feedback }: Props) {
    const { flash } = usePage<{ flash: { success?: string; info?: string; danger?: string } }>().props;

    return <AppLayout breadcrumbs={[{ title: 'Guests & feedback', href: base }]}>
        <Head title={guest ? name(guest) + ' | Guests & feedback' : 'Guests & feedback'} />
        <div className="space-y-4 p-4 md:p-6">
            <h1 className="text-2xl font-semibold">Guests & feedback</h1>
            <nav className="flex flex-wrap gap-2" aria-label="Guests and feedback">
                {Object.entries(tabs).map(([id, label]) => <Button key={id} variant={!guest && tab === id ? 'default' : 'outline'} size="sm" asChild>
                    <Link href={base + '?tab=' + id} aria-current={!guest && tab === id ? 'page' : undefined}>{label}</Link>
                </Button>)}
            </nav>
            {(flash?.danger || flash?.success) && <p role={flash.danger ? 'alert' : 'status'} className={flash.danger ? 'text-sm text-destructive' : 'text-sm'}>
                {flash.danger || flash.success}
            </p>}
            {guest && stats
                ? <ProfilePanel guest={guest} stays={stays} stats={stats} customers={customers} />
                : tab === 'feedback' ? <FeedbackList feedback={feedback} /> : <GuestList search={search} guests={guests} />}
        </div>
    </AppLayout>;
}
