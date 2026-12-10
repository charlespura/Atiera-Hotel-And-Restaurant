import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Money = string | number;
type Flag = boolean | number;
type RoomType = {
    type_id: string; code: string; name: string; description: string | null; max_guests: number;
    base_rate: Money; extra_person_rate: Money; amenities: string | null; sort_order: number; is_active: Flag; room_count: number;
};
type Room = {
    room_id: string; room_no: string; floor: number; type_id: string; type_name: string;
    housekeeping_status: string; is_active: Flag;
};
type State = 'Occupied' | 'Vacant ready' | 'Dirty' | 'Out of order';
type BoardRoom = {
    room_no: string; code: string; type_name: string; housekeeping_status: string; status_note: string | null;
    guest: string | null; arriving: string | null; reservation_id: string | null; departure: string | null; state: State;
};
type BoardData = {
    board: {
        counts: Record<State, number>;
        floors: { floor: number; rooms: BoardRoom[] }[];
        forecast: { date: string; arrivals: number; sold: number; rooms: number; pct: number }[];
    };
    canOpenFolio: boolean;
};
type Photo = { id: string; url: string; caption: string | null; sample: boolean };
type TypeData = {
    types: RoomType[];
    rooms: Room[];
    galleries: Record<string, { cover: string; photos: Photo[] }>;
    photoLimit: number;
    editingType: RoomType | null;
    editingRoom: Room | null;
    createRoom: boolean;
    departments: { department_id: string; name: string }[];
    revenueDepartment: string;
};
type Rate = { rate_id: string; name: string; type_name: string; start_date: string; end_date: string; rate: Money; base_rate: Money };
type RateData = { types: RoomType[]; rates: Rate[] };
type Props = { tabs: Record<string, string>; today: string } & (
    { tab: 'board'; data: BoardData } | { tab: 'types'; data: TypeData } | { tab: 'rates'; data: RateData }
);

const base = '/core1/hotel/rooms';
const typeTab = base + '?tab=types';
const selectClass = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const muted = 'text-sm text-muted-foreground';
const linkClass = 'font-medium underline underline-offset-4';
const money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
const price = (value: Money) => money.format(Number(value));
const typeUrl = (id: string) => typeTab + '&type=' + encodeURIComponent(id);
const photoUrl = (id: string) => base + '/types/' + encodeURIComponent(id) + '/photos';
const badgeVariant = { Occupied: 'default', 'Vacant ready': 'secondary', Dirty: 'outline', 'Out of order': 'destructive' } as const;

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return <label className="grid gap-1 text-sm font-medium">
        {label}{children}<InputError message={error} />
    </label>;
}

function Panel({ title, children, action }: { title: string; children: ReactNode; action?: ReactNode }) {
    return <Card className="min-w-0">
        <CardHeader className="flex flex-wrap items-center justify-between gap-2"><CardTitle>{title}</CardTitle>{action}</CardHeader>
        <CardContent className="space-y-3">{children}</CardContent>
    </Card>;
}

function Table({ headers, rows, empty }: { headers: string[]; rows: { id: string; cells: ReactNode[] }[]; empty: string }) {
    return <div className="overflow-x-auto rounded-md border">
        <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
            <thead className="border-b bg-muted/40"><tr>{headers.map((label, index) => <th key={index} scope="col">{label}</th>)}</tr></thead>
            <tbody>
                {rows.map(({ id, cells }) => <tr key={id} className="border-b last:border-0">
                    {cells.map((cell, index) => <td key={index}>{cell}</td>)}
                </tr>)}
                {rows.length === 0 && <tr><td colSpan={headers.length}>{empty}</td></tr>}
            </tbody>
        </table>
    </div>;
}

function Board({ board, canOpenFolio, today }: BoardData & { today: string }) {
    const { counts, floors, forecast } = board;
    const roomTotal = Object.values(counts).reduce((sum, count) => sum + count, 0);

    return <>
        <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
            {(Object.keys(counts) as State[]).map((state) => <div className="rounded-lg border bg-card p-3" key={state}>
                <dt className={muted}>{state}</dt><dd className="text-lg font-semibold tabular-nums">{counts[state]}</dd>
                {state === 'Occupied' && roomTotal > 0 && <dd className={muted}>{Math.round(counts.Occupied / roomTotal * 100)}% of {roomTotal} rooms</dd>}
            </div>)}
        </dl>
        <Panel title="Room status">
            {floors.map(({ floor, rooms }) => <section key={floor} className="space-y-2">
                <h2 className="text-sm font-semibold">Floor {floor}</h2>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                    {rooms.map((room) => <article key={room.room_no} className="space-y-1 rounded-md border bg-card p-3 text-sm">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <strong>{room.room_no} / {room.code}</strong>
                            <Badge variant={badgeVariant[room.state]}>{room.state === 'Dirty' ? 'Vacant dirty' : room.state}</Badge>
                        </div>
                        <p>{room.guest ? room.guest + ' leaves ' + room.departure + (room.departure === today ? ' (today)' : '') : room.type_name}</p>
                        {room.arriving && <p>Arriving today: {room.arriving}</p>}
                        {!room.reservation_id && <p className={muted}>Cleaning: {room.housekeeping_status}{room.status_note ? ' / ' + room.status_note : ''}</p>}
                        {room.reservation_id && canOpenFolio && <a className={linkClass} href={'/core1/hotel/frontdesk.php?id=' + encodeURIComponent(room.reservation_id)}>Folio</a>}
                    </article>)}
                </div>
            </section>)}
            {floors.length === 0 && <p className={muted}>No active rooms.</p>}
        </Panel>
        <Panel title="Next 7 days">
            <Table headers={['Night', 'Arrivals', 'Rooms sold', 'Occupancy']} empty="No forecast."
                rows={forecast.map((day) => ({ id: day.date, cells: [day.date, day.arrivals, day.sold + ' / ' + day.rooms,
                    <div className="flex items-center gap-2">
                        <progress className="w-24" max={100} value={Math.min(100, day.pct)} aria-label={'Room occupancy on ' + day.date} />
                        <span className="tabular-nums">{day.pct}%</span>
                    </div>,
                ] }))}
            />
        </Panel>
    </>;
}

function TypePicker({ value, change, types, include }: { value: string; change: (id: string) => void; types: RoomType[]; include?: string }) {
    return <select required className={selectClass} value={value} onChange={(event) => change(event.target.value)}>
        <option value="">Choose a room type</option>
        {types.filter((type) => Boolean(type.is_active) || type.type_id === include).map((type) =>
            <option key={type.type_id} value={type.type_id}>{type.name} / {price(type.base_rate)} per night</option>)}
    </select>;
}

function TypeForm({ type }: { type: RoomType | null }) {
    const form = useForm({
        code: type?.code ?? '', name: type?.name ?? '', base_rate: String(type?.base_rate ?? ''),
        extra_person_rate: String(type?.extra_person_rate ?? '0'), max_guests: String(type?.max_guests ?? '2'),
        sort_order: String(type?.sort_order ?? '0'), amenities: type?.amenities ?? '', description: type?.description ?? '',
        is_active: type ? Boolean(type.is_active) : true,
    });
    const numberFields = [
        ['base_rate', 'Base rate per night', 0.01, 0.01, true],
        ['extra_person_rate', 'Extra person per night', 0, 0.01, false],
        ['max_guests', 'Maximum guests', 1, 1, false],
        ['sort_order', 'Display order', -32768, 1, false],
    ] as const;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/types' + (type ? '/' + encodeURIComponent(type.type_id) : ''), { preserveScroll: true, preserveState: 'errors' });
    }

    return <Panel title={type ? 'Edit room type' : 'New room type'} action={type && <Link href={typeTab} className={linkClass}>New type</Link>}>
        <form className="space-y-3" onSubmit={submit}>
            <Field label="Code" error={form.errors.code}><Input required maxLength={12} value={form.data.code} onChange={(event) => form.setData('code', event.target.value)} /></Field>
            <Field label="Name" error={form.errors.name}><Input required maxLength={80} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} /></Field>
            <div className="grid gap-2 sm:grid-cols-2">
                {numberFields.map(([key, label, minimum, step, required]) => <Field key={key} label={label} error={form.errors[key]}>
                    <Input required={required} type="number" min={minimum} max={key === 'max_guests' ? 12 : undefined} step={step} value={form.data[key]}
                        onChange={(event) => form.setData(key, event.target.value)} />
                </Field>)}
            </div>
            <Field label="Amenities" error={form.errors.amenities}><Input maxLength={255} value={form.data.amenities} onChange={(event) => form.setData('amenities', event.target.value)} /></Field>
            <Field label="Description on the booking website" error={form.errors.description}>
                <textarea className="rounded-md border bg-background p-2" rows={2} maxLength={500} value={form.data.description}
                    onChange={(event) => form.setData('description', event.target.value)} />
            </Field>
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.is_active} onChange={(event) => form.setData('is_active', event.target.checked)} /> Active</label>
            <Button type="submit" disabled={form.processing}>Save room type</Button>
        </form>
    </Panel>;
}

function RoomEditor({ room, types, returnTo }: { room: Room | null; types: RoomType[]; returnTo: string }) {
    const form = useForm({
        room_no: room?.room_no ?? '', floor: String(room?.floor ?? '1'), type_id: room?.type_id ?? '',
        is_active: room ? Boolean(room.is_active) : true,
    });
    const { flash } = usePage<{ flash: { danger?: string } }>().props;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/register' + (room ? '/' + encodeURIComponent(room.room_id) : ''), { preserveScroll: true });
    }

    return <Dialog open onOpenChange={(open) => { if (!open) router.visit(returnTo, { preserveScroll: true }); }}>
        <DialogContent>
            <DialogHeader><DialogTitle>{room ? 'Edit room ' + room.room_no : 'Add room'}</DialogTitle></DialogHeader>
            {flash?.danger && <p role="alert" className="text-sm text-destructive">{flash.danger}</p>}
            <form className="space-y-3" onSubmit={submit}>
                <Field label="Room number" error={form.errors.room_no}><Input required maxLength={10} value={form.data.room_no} onChange={(event) => form.setData('room_no', event.target.value)} /></Field>
                <Field label="Floor" error={form.errors.floor}><Input type="number" min={0} max={99} value={form.data.floor} onChange={(event) => form.setData('floor', event.target.value)} /></Field>
                <Field label="Room type" error={form.errors.type_id}><TypePicker include={room?.type_id} value={form.data.type_id} change={(id) => form.setData('type_id', id)} types={types} /></Field>
                <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.is_active} onChange={(event) => form.setData('is_active', event.target.checked)} /> Active</label>
                <Button type="submit" disabled={form.processing}>Save room</Button>
            </form>
        </DialogContent>
    </Dialog>;
}

function PhotoGallery({ type, photos, limit }: { type: RoomType; photos: Photo[]; limit: number }) {
    const form = useForm<{ photo: File | null; caption: string }>({ photo: null, caption: '' });
    const endpoint = photoUrl(type.type_id);

    function upload(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const element = event.currentTarget;
        form.post(endpoint, { preserveScroll: true, onSuccess: (page) => {
            const flash = page.props.flash as { success?: string } | undefined;
            if (flash?.success) {
                form.reset();
                element.reset();
            }
        } });
    }

    return <Panel title="Photos on the website" action={<a href="/booking/index.php#stay" target="_blank" rel="noreferrer" className={linkClass}>View website</a>}>
        {photos.length > 0 ? <div className="grid grid-cols-2 gap-3">
            {photos.map((photo, position) => <figure key={photo.id} className="space-y-1">
                <img className="aspect-video w-full rounded-md object-cover" alt={photo.caption ?? ''} src={photo.url} loading="lazy" />
                <figcaption className={muted}>{position === 0 ? 'First / ' : ''}{photo.caption}{photo.sample ? ' (sample)' : ''}</figcaption>
                <div className="flex flex-wrap gap-1">
                    {position > 0 && <Button type="button" variant="outline" size="sm" onClick={() => router.post(endpoint + '/' + encodeURIComponent(photo.id) + '/first', {}, { preserveScroll: true })}>Show first</Button>}
                    <Button type="button" variant="ghost" size="sm" onClick={() => {
                        if (window.confirm('Remove this photo from the website?')) router.delete(endpoint + '/' + encodeURIComponent(photo.id), { preserveScroll: true });
                    }}>Remove</Button>
                </div>
            </figure>)}
        </div> : <p className={muted}>The website uses a sample photo until you upload one.</p>}
        {photos.length < limit && <form className="space-y-2" onSubmit={upload}>
            <Field label="Photo (JPG or PNG, at least 800 by 500 pixels)" error={form.errors.photo}>
                <Input type="file" required accept="image/jpeg,image/png" onChange={(event) => form.setData('photo', event.target.files?.[0] ?? null)} />
            </Field>
            <Field label="Caption" error={form.errors.caption}><Input maxLength={160} value={form.data.caption} onChange={(event) => form.setData('caption', event.target.value)} /></Field>
            <Button type="submit" variant="outline" disabled={form.processing}>Upload photo</Button>
        </form>}
    </Panel>;
}

function RevenueDepartment({ departments, selected }: { departments: TypeData['departments']; selected: string }) {
    const form = useForm({ department_id: selected });

    return <Panel title="Revenue department">
        <form className="space-y-2" onSubmit={(event) => { event.preventDefault(); form.post(base + '/revenue-department', { preserveScroll: true }); }}>
            <Field label="Room revenue is earned by" error={form.errors.department_id}>
                <select className={selectClass} value={form.data.department_id} onChange={(event) => form.setData('department_id', event.target.value)}>
                    <option value="">None</option>
                    {departments.map((department) => <option key={department.department_id} value={department.department_id}>{department.name}</option>)}
                </select>
            </Field>
            <Button type="submit" variant="outline" disabled={form.processing}>Save department</Button>
        </form>
    </Panel>;
}

function Register({ types, rooms, editingType, editingRoom, galleries, photoLimit, departments, revenueDepartment, createRoom }: TypeData) {
    const returnTo = editingType ? typeUrl(editingType.type_id) : typeTab;

    return <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_380px]">
        <div className="min-w-0 space-y-4">
            <Panel title="Room types">
                <p className={muted}>Rates are per night and include VAT.</p>
                <Table headers={['Type', 'Guests', 'Base rate', 'Extra person', 'Rooms', '']} empty="No room types yet."
                    rows={types.map((type) => ({ id: type.type_id, cells: [
                        <div className="flex min-w-52 items-center gap-2">
                            <img src={galleries[type.type_id].cover} alt="" className="size-12 rounded-md object-cover" loading="lazy" />
                            <div><strong>{type.code} / {type.name}</strong>{!type.is_active && <Badge variant="outline">Inactive</Badge>}
                                <p className={muted}>{type.amenities}</p>
                                <p className={muted}>{galleries[type.type_id].photos.length ? galleries[type.type_id].photos.length + ' photos' : 'Sample photo on the website'}</p></div>
                        </div>,
                        type.max_guests, price(type.base_rate), price(type.extra_person_rate), type.room_count,
                        <Link href={typeUrl(type.type_id)} className={linkClass} aria-label={'Edit ' + type.name}>Edit</Link>,
                    ] }))}
                />
            </Panel>
            <Panel title="Rooms" action={<Button size="sm" asChild><Link href={returnTo + '&room=new'}>Add room</Link></Button>}>
                <Table headers={['Room', 'Type', 'Floor', 'Cleaning', '']} empty="No rooms yet."
                    rows={rooms.map((room) => ({ id: room.room_id, cells: [
                        <>{room.room_no} {!room.is_active && <Badge variant="outline">Inactive</Badge>}</>,
                        room.type_name, room.floor, room.housekeeping_status,
                        <Link href={returnTo + '&room=' + encodeURIComponent(room.room_id)} className={linkClass} aria-label={'Edit room ' + room.room_no}>Edit</Link>,
                    ] }))}
                />
            </Panel>
        </div>
        <div className="min-w-0 space-y-4">
            <TypeForm key={editingType?.type_id ?? 'new'} type={editingType} />
            {editingType && <PhotoGallery key={editingType.type_id} type={editingType} photos={galleries[editingType.type_id].photos} limit={photoLimit} />}
            <RevenueDepartment departments={departments} selected={revenueDepartment} />
        </div>
        {(editingRoom || createRoom) && <RoomEditor key={editingRoom?.room_id ?? 'new'} room={editingRoom} types={types} returnTo={returnTo} />}
    </div>;
}

function SeasonalRates({ types, rates, today }: RateData & { today: string }) {
    const form = useForm({ name: '', type_id: '', start_date: '', end_date: '', rate: '' });

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/rates', { preserveScroll: true, onSuccess: (page) => {
            if ((page.props.flash as { success?: string } | undefined)?.success) form.reset();
        } });
    }

    return <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_350px]">
        <Panel title="Seasonal rates">
            <Table headers={['Season', 'Room type', 'Dates', 'Rate per night', '']} empty="No seasonal rates. The base rate applies every night."
                rows={rates.map((rate) => ({ id: rate.rate_id, cells: [
                    <>{rate.name} {rate.end_date < today && <Badge variant="outline">Closed</Badge>}</>,
                    rate.type_name, rate.start_date + ' to ' + rate.end_date, <>{price(rate.rate)}<p className={muted}>Base {price(rate.base_rate)}</p></>,
                    <Button type="button" variant="ghost" size="sm" onClick={() => {
                        if (window.confirm('Remove this seasonal rate?')) router.delete(base + '/rates/' + encodeURIComponent(rate.rate_id), { preserveScroll: true });
                    }}>Remove</Button>,
                ] }))}
            />
        </Panel>
        <Panel title="New seasonal rate">
            <form className="space-y-3" onSubmit={save}>
                <Field label="Name" error={form.errors.name}><Input required maxLength={80} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} /></Field>
                <Field label="Room type" error={form.errors.type_id}><TypePicker value={form.data.type_id} change={(id) => form.setData('type_id', id)} types={types} /></Field>
                <Field label="From" error={form.errors.start_date}><Input type="date" required value={form.data.start_date} onChange={(event) => form.setData('start_date', event.target.value)} /></Field>
                <Field label="To" error={form.errors.end_date}><Input type="date" required min={form.data.start_date} value={form.data.end_date} onChange={(event) => form.setData('end_date', event.target.value)} /></Field>
                <Field label="Rate per night (VAT included)" error={form.errors.rate}><Input type="number" min="0.01" step="0.01" required value={form.data.rate} onChange={(event) => form.setData('rate', event.target.value)} /></Field>
                <Button type="submit" disabled={form.processing}>Save rate</Button>
            </form>
        </Panel>
    </div>;
}

export default function Rooms(props: Props) {
    const { tabs, tab, today } = props;
    const { flash } = usePage<{ flash: { success?: string; info?: string; danger?: string } }>().props;

    return <AppLayout breadcrumbs={[{ title: 'Rooms & rates', href: base }]}>
        <Head title="Rooms & rates" />
        <div className="space-y-4 p-4 md:p-6">
            <h1 className="text-2xl font-semibold">Rooms & rates</h1>
            <nav className="flex flex-wrap gap-2" aria-label="Rooms and rates">
                {Object.entries(tabs).map(([id, label]) =>
                    <Button key={id} asChild size="sm" variant={tab === id ? 'default' : 'outline'}>
                        <Link href={base + '?tab=' + id} aria-current={tab === id ? 'page' : undefined}>{label}</Link>
                    </Button>)}
            </nav>
            {(flash?.danger || flash?.success || flash?.info) && <p role={flash.danger ? 'alert' : 'status'} className={flash.danger ? 'text-sm text-destructive' : 'text-sm'}>
                {flash.danger || flash.success || flash.info}
            </p>}
            {props.tab === 'board' && <Board {...props.data} today={today} />}
            {props.tab === 'types' && <Register {...props.data} />}
            {props.tab === 'rates' && <SeasonalRates {...props.data} today={today} />}
        </div>
    </AppLayout>;
}
