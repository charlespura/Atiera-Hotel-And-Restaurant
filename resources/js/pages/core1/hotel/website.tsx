import { t as translate } from '@/lib/i18n';
import { RowAction, DataTable } from '@/components/erp';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Photo = { id: string; url: string; caption: string | null; sample: boolean };

type Outlet = {
    name: string;
    show_online: number | boolean;
    takes_bookings: number | boolean;
    opens_at: string | null;
    closes_at: string | null;
};

type Props = {
    info: {
        tagline: string;
        intro: string;
        highlights: string[];
        events: string;
        address: string;
        phone: string;
        email: string;
        max_party: number;
        sample: boolean;
    };
    slots: { hero: Photo[]; events: Photo[] };
    photoLimit: number;
    outlets: Outlet[];
    waiting: { rooms: number; tables: number };
    canManageTables: boolean;
    canManageMenu: boolean;
};

const base = '/core1/hotel/website';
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

function SlotPhotos({
    slot,
    title,
    subtitle,
    photos,
    photoLimit,
}: {
    slot: 'hero' | 'events';
    title: string;
    subtitle: string;
    photos: Photo[];
    photoLimit: number;
}) {
    const form = useForm<{ photo: File | null; caption: string }>({ photo: null, caption: '' });

    return (
        <Card>
            <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                <CardTitle>{title}</CardTitle>
                <span className={muted}>{subtitle}</span>
            </CardHeader>
            <CardContent className="space-y-4">
                <div className="grid gap-3 sm:grid-cols-2">
                    {photos.map((photo, idx) => (
                        <div key={photo.id} className="overflow-hidden rounded-md border">
                            <img src={photo.url} alt={photo.caption ?? title} className="h-36 w-full object-cover" />
                            <div className="flex flex-wrap items-center justify-between gap-2 p-2 text-xs">
                                <span className={muted}>{photo.caption || translate("Photo :value1", { value1: idx + 1 })}</span>
                                <div className="flex gap-1">
                                    {idx > 0 && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => router.post(`${base}/photos/${slot}/${photo.id}/first`)}
                                        >
                                            {translate("Show first")}</Button>
                                    )}
                                    <RowAction kind="delete" label={translate("Remove")} onClick={() => router.delete(`${base}/photos/${slot}/${photo.id}`)} />
                                </div>
                            </div>
                        </div>
                    ))}
                </div>
                {photos.length < photoLimit && (
                    <form
                        className="flex flex-wrap items-end gap-2"
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            form.post(`${base}/photos/${slot}`, {
                                forceFormData: true,
                                onSuccess: () => form.reset(),
                            });
                        }}
                    >
                        <Field label={translate("Add photo (JPG/PNG, ≥ 800×500)")} error={form.errors.photo}>
                            <Input
                                type="file"
                                accept=".jpg,.jpeg,.png"
                                required
                                onChange={(e) => form.setData('photo', e.target.files?.[0] ?? null)}
                            />
                        </Field>
                        <Field label={translate("Caption (optional)")} error={form.errors.caption}>
                            <Input
                                maxLength={160}
                                value={form.data.caption}
                                onChange={(e) => form.setData('caption', e.target.value)}
                            />
                        </Field>
                        <Button type="submit" variant="secondary" disabled={form.processing}>
                            {translate("Upload")}</Button>
                    </form>
                )}
            </CardContent>
        </Card>
    );
}

export default function Website({ info, slots, photoLimit, outlets, waiting, canManageTables, canManageMenu }: Props) {
    const form = useForm({
        tagline: info.tagline,
        intro: info.intro,
        highlights: info.highlights.join('\n'),
        events_text: info.events,
        address: info.address,
        phone: info.phone,
        email: info.email,
        max_party: String(info.max_party),
    });

    return (
        <AppLayout>
            <Head title={translate("Website")} />
            <div className="space-y-4">
                {info.sample && (
                    <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                        {translate("The website still shows")} <strong>{translate("sample")}</strong>  {translate("details (address, phone, email and text). Replace them with ATIERA's real details below.")}</p>
                )}

                <div className="grid gap-3 sm:grid-cols-3">
                    <a
                        className="rounded-lg border bg-card p-3 transition hover:bg-muted/40"
                        href="/booking/index.php"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <div className={muted}>{translate("Guest website")}</div>
                        <div className="text-lg font-semibold">{translate("Open /booking/")}</div>
                        <div className={muted}>{translate("Opens in a new tab")}</div>
                    </a>
                    <Link
                        className="rounded-lg border bg-card p-3 transition hover:bg-muted/40"
                        href="/core1/hotel/reservations?tab=requests"
                    >
                        <div className={muted}>{translate("Room requests waiting")}</div>
                        <div className="text-lg font-semibold">{waiting.rooms}</div>
                        <div className={muted}>{translate("Reservations → Online requests")}</div>
                    </Link>
                    {canManageTables && (
                        <Link
                            className="rounded-lg border bg-card p-3 transition hover:bg-muted/40"
                            href="/core2/restaurant/tables.php?tab=requests"
                        >
                            <div className={muted}>{translate("Table requests waiting")}</div>
                            <div className="text-lg font-semibold">{waiting.tables}</div>
                            <div className={muted}>{translate("Restaurant → Tables")}</div>
                        </Link>
                    )}
                </div>

                <div className="hr-split hr-split-form">
                    <div className="space-y-4">
                        <SlotPhotos
                            slot="hero"
                            title={translate("Landing page photos")}
                            subtitle="The first three show next to the headline"
                            photos={slots.hero}
                            photoLimit={photoLimit}
                        />
                        <SlotPhotos
                            slot="events"
                            title={translate("Events photos")}
                            subtitle="The first two show in the events section"
                            photos={slots.events}
                            photoLimit={photoLimit}
                        />
                        <Card>
                            <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                                <CardTitle>{translate("Restaurants on the website")}</CardTitle>
                                <span className={muted}>
                                    {translate("Edit them in")}{' '}
                                    {canManageMenu ? (
                                        <Link className={linkClass} href="/core2/restaurant/menu.php?tab=outlets">
                                            {translate("Menu → Outlets")}</Link>
                                    ) : (
                                        'CORE2 Menu → Outlets'
                                    )}
                                </span>
                            </CardHeader>
                            <CardContent>
                                <DataTable label={translate("Restaurants on the website")} rows={outlets} rowKey={(o) => String(o.name)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Outlet"), cell: (o) => o.name },
    { label: translate("On the website"), cell: (o) => <><Badge variant={o.show_online ? 'default' : 'outline'}>
                                                            {o.show_online ? translate("Yes") : translate("No")}
                                                        </Badge></> },
    { label: translate("Table requests"), cell: (o) => <><Badge variant={o.takes_bookings ? 'default' : 'outline'}>
                                                            {o.takes_bookings ? translate("Yes") : translate("No")}
                                                        </Badge></> },
    { label: translate("Hours"), cell: (o) => o.opens_at && o.closes_at
                                                            ? `${o.opens_at.slice(0, 5)} – ${o.closes_at.slice(0, 5)}`
                                                            : '—' },
]} />
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="h-fit">
                        <CardHeader>
                            <CardTitle>{translate("Hotel details")}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                className="space-y-3"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    form.post(base);
                                }}
                            >
                                <Field label={translate("Headline (a comma starts the gold italic part)")} error={form.errors.tagline}>
                                    <Input
                                        required
                                        maxLength={80}
                                        value={form.data.tagline}
                                        onChange={(e) => form.setData('tagline', e.target.value)}
                                    />
                                </Field>
                                <Field label={translate("Introduction")} error={form.errors.intro}>
                                    <textarea
                                        className="w-full rounded-md border bg-background p-2 text-sm"
                                        rows={3}
                                        maxLength={255}
                                        value={form.data.intro}
                                        onChange={(e) => form.setData('intro', e.target.value)}
                                    />
                                </Field>
                                <Field label={translate("Highlights (one per line, up to 6)")} error={form.errors.highlights}>
                                    <textarea
                                        className="w-full rounded-md border bg-background p-2 text-sm"
                                        rows={4}
                                        value={form.data.highlights}
                                        onChange={(e) => form.setData('highlights', e.target.value)}
                                    />
                                </Field>
                                <Field label={translate("Events section")} error={form.errors.events_text}>
                                    <textarea
                                        className="w-full rounded-md border bg-background p-2 text-sm"
                                        rows={3}
                                        maxLength={255}
                                        value={form.data.events_text}
                                        onChange={(e) => form.setData('events_text', e.target.value)}
                                    />
                                </Field>
                                <Field label={translate("Address")} error={form.errors.address}>
                                    <Input
                                        required
                                        maxLength={200}
                                        value={form.data.address}
                                        onChange={(e) => form.setData('address', e.target.value)}
                                    />
                                </Field>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Field label={translate("Phone")} error={form.errors.phone}>
                                        <Input
                                            required
                                            maxLength={40}
                                            value={form.data.phone}
                                            onChange={(e) => form.setData('phone', e.target.value)}
                                        />
                                    </Field>
                                    <Field label={translate("Email")} error={form.errors.email}>
                                        <Input
                                            type="email"
                                            maxLength={128}
                                            value={form.data.email}
                                            onChange={(e) => form.setData('email', e.target.value)}
                                        />
                                    </Field>
                                </div>
                                <Field label={translate("Largest party that can request a table online")} error={form.errors.max_party}>
                                    <Input
                                        type="number"
                                        min={1}
                                        max={40}
                                        value={form.data.max_party}
                                        onChange={(e) => form.setData('max_party', e.target.value)}
                                    />
                                </Field>
                                <p className={muted}>
                                    {translate("Check-in and check-out times and the deposit come from the hotel settings used by the front desk.")}</p>
                                <Button type="submit" disabled={form.processing}>
                                    {translate("Save details")}</Button>
                            </form>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
