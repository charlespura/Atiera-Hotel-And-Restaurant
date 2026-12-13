import { RowAction, RowActionLink, FlashMessage } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import AppLayout from '@/layouts/app-layout';
import type { ReactNode } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { FormEvent, useEffect, useRef, useState } from 'react';

type Office = {
    id: number;
    office_name: string;
    latitude: string | number;
    longitude: string | number;
    allowed_radius: number;
    created_at: string;
};

type Kiosk = {
    device_id: string;
    name: string;
    office_location_id: number | null;
    office_name: string | null;
    created_at: string;
    last_used_at: string | null;
    revoked_at: string | null;
};

type MapPoint = Pick<Office, 'latitude' | 'longitude' | 'allowed_radius'>;

type Props = {
    locations: Office[];
    editing: Partial<Office> | null;
    mapPoint: MapPoint;
    kiosks: Kiosk[];
    thisKiosk: Pick<Kiosk, 'device_id' | 'name'> | null;
    officeIps: string;
    clientIp: string;
};

type MapInstance = {
    setView(point: [number, number], zoom: number): MapInstance;
    on(event: 'click', listener: (event: { latlng: { lat: number; lng: number } }) => void): void;
    remove(): void;
    invalidateSize(): void;
};

type MapLayer = {
    addTo(map: MapInstance): MapLayer;
    setLatLng(point: [number, number]): MapLayer;
    setRadius(radius: number): MapLayer;
    bindTooltip(label: string): MapLayer;
};

type Leaflet = {
    map(element: HTMLElement): MapInstance;
    tileLayer(url: string, options: { maxZoom: number; attribution: string }): MapLayer;
    marker(point: [number, number]): MapLayer;
    circle(point: [number, number], options: { radius: number; color?: string }): MapLayer;
};

declare global {
    interface Window {
        L?: Leaflet;
    }
}

const page = '/hr3/time-check/set-office-location';

function post(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const submitter = event.nativeEvent instanceof SubmitEvent ? event.nativeEvent.submitter : null;
    const data: Record<string, string> = {};
    new FormData(form, submitter).forEach((value, key) => {
        if (typeof value === 'string') data[key] = value;
    });
    const confirmation = form.dataset.confirm;
    if (confirmation && !window.confirm(confirmation)) return;
    router.post(page + window.location.search, data, { preserveScroll: true });
}

export default function OfficeLocations(props: Props) {
    const mapElement = useRef<HTMLDivElement>(null);
    const mapRef = useRef<MapInstance | null>(null);
    const markerRef = useRef<MapLayer | null>(null);
    const circleRef = useRef<MapLayer | null>(null);
    const latitudeRef = useRef<HTMLInputElement>(null);
    const longitudeRef = useRef<HTMLInputElement>(null);
    const radiusRef = useRef<HTMLInputElement>(null);
    const movePointRef = useRef<(latitude: number, longitude: number) => void>(() => {});
    const [locationStatus, setLocationStatus] = useState('');
    const pointKey = `${props.mapPoint.latitude}:${props.mapPoint.longitude}:${props.mapPoint.allowed_radius}`;

    useEffect(() => {
        let cancelled = false;
        const initialize = () => {
            const leaflet = window.L;
            if (cancelled || !leaflet || !mapElement.current || mapRef.current) return;
            const start: [number, number] = [Number(props.mapPoint.latitude), Number(props.mapPoint.longitude)];
            const map = leaflet.map(mapElement.current).setView(start, 16);
            leaflet.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors',
            }).addTo(map);
            const marker = leaflet.marker(start).addTo(map);
            const circle = leaflet.circle(start, { radius: Number(props.mapPoint.allowed_radius) || 100 }).addTo(map);
            mapRef.current = map;
            markerRef.current = marker;
            circleRef.current = circle;

            const move = (latitude: number, longitude: number) => {
                const point: [number, number] = [latitude, longitude];
                marker.setLatLng(point);
                circle.setLatLng(point);
                map.setView(point, 16);
            };
            movePointRef.current = move;
            map.on('click', ({ latlng }) => {
                if (!latitudeRef.current || !longitudeRef.current) return;
                latitudeRef.current.value = latlng.lat.toFixed(8);
                longitudeRef.current.value = latlng.lng.toFixed(8);
                move(latlng.lat, latlng.lng);
            });

            props.locations.forEach((location) => {
                if (props.editing?.id && Number(props.editing.id) === location.id) return;
                leaflet.circle([Number(location.latitude), Number(location.longitude)], {
                    radius: Number(location.allowed_radius),
                    color: '#94a3b8',
                }).addTo(map).bindTooltip(location.office_name);
            });
        };

        const stylesheetId = 'atiera-leaflet-css';
        if (!document.getElementById(stylesheetId)) {
            const stylesheet = document.createElement('link');
            stylesheet.id = stylesheetId;
            stylesheet.rel = 'stylesheet';
            stylesheet.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
            document.head.appendChild(stylesheet);
        }
        if (window.L) {
            initialize();
        } else {
            let script = document.getElementById('atiera-leaflet-js') as HTMLScriptElement | null;
            if (!script) {
                script = document.createElement('script');
                script.id = 'atiera-leaflet-js';
                script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
                script.async = true;
                document.body.appendChild(script);
            }
            script.addEventListener('load', initialize, { once: true });
            script.addEventListener('error', () => setLocationStatus('The map could not be loaded. You can still enter coordinates.'), { once: true });
        }

        return () => {
            cancelled = true;
            mapRef.current?.remove();
            mapRef.current = null;
            markerRef.current = null;
            circleRef.current = null;
            movePointRef.current = () => {};
        };
    }, [pointKey, props.locations, props.editing?.id]);

    const moveFromInputs = () => {
        const latitude = Number(latitudeRef.current?.value);
        const longitude = Number(longitudeRef.current?.value);
        if (Number.isFinite(latitude) && Number.isFinite(longitude) && latitudeRef.current?.value && longitudeRef.current?.value) {
            movePointRef.current(latitude, longitude);
        }
        const radius = Number(radiusRef.current?.value);
        if (Number.isFinite(radius) && radius > 0) circleRef.current?.setRadius(radius);
    };

    const useCurrentLocation = () => {
        if (!navigator.geolocation) {
            setLocationStatus('This browser cannot share its location. Type the coordinates instead.');
            return;
        }
        setLocationStatus('Finding your location...');
        navigator.geolocation.getCurrentPosition((position) => {
            const latitude = position.coords.latitude;
            const longitude = position.coords.longitude;
            if (latitudeRef.current) latitudeRef.current.value = latitude.toFixed(8);
            if (longitudeRef.current) longitudeRef.current.value = longitude.toFixed(8);
            movePointRef.current(latitude, longitude);
            setLocationStatus(`Location found (accuracy about ${Math.round(position.coords.accuracy)} m). Check the point on the map, then save.`);
        }, (error) => {
            setLocationStatus(`Could not get your location: ${error.message}. Type the coordinates instead.`);
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
    };

    const editing = props.editing !== null;
    const editingExisting = editing && Boolean(props.editing?.id);
    const formCard = useRef<HTMLElement>(null);

    // Opening the form puts it beside the map: bring it into view and let the map fit its new width.
    useEffect(() => {
        // After Inertia restores the scroll position (preserveScroll), not before it.
        const timer = window.setTimeout(() => {
            mapRef.current?.invalidateSize();
            if (editing) {
                formCard.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                formCard.current?.querySelector<HTMLInputElement>('input[name="office_name"]')?.focus({ preventScroll: true });
            }
        }, 150);
        return () => window.clearTimeout(timer);
    }, [editing, props.editing?.id]);

    return (
        <>
            <Head title="Office location and kiosks" />
            <div className="space-y-6">
                <header>
                    <PageTitle title="Office location and kiosks" fallback />
                    <p className="mt-1 text-sm text-muted-foreground">Manage where and on which devices employees can clock in.</p>
                </header>
                <FlashMessage />

                <section className="hr-card space-y-4">
                    <div className="hr-card-title">
                        <span>Office locations</span>
                        {!editing && <Link className="ui-button ui-button-primary" href={`${page}?edit=new`} preserveScroll>+ New office location</Link>}
                    </div>
                    <div className="ui-table-scroll overflow-x-auto">
                        <table className="ui-table w-full text-left text-sm">
                            <thead><tr className="border-b"><th className="p-2">Office</th><th className="p-2">Latitude</th><th className="p-2">Longitude</th><th className="p-2">Radius</th><th className="p-2">Added</th><th className="p-2 ui-table-actions-heading">Actions</th></tr></thead>
                            <tbody>
                                {props.locations.map((location) => <tr key={location.id} className="border-b">
                                    <td className="p-2 font-medium">{location.office_name}</td>
                                    <td className="p-2 tabular-nums">{location.latitude}</td><td className="p-2 tabular-nums">{location.longitude}</td>
                                    <td className="p-2 whitespace-nowrap">{location.allowed_radius} m</td><td className="p-2 whitespace-nowrap">{location.created_at}</td>
                                    <td className="p-2"><div className="ui-actions">
                                        <RowActionLink kind="edit" label={`Edit ${location.office_name}`} href={`${page}?edit=${location.id}`} preserveScroll />
                                        <form onSubmit={post} data-confirm={`Delete ${location.office_name}? Clock-in checked by location will no longer be accepted here.`}>
                                            <input type="hidden" name="action" value="delete" /><input type="hidden" name="id" value={location.id} />
                                            <RowAction kind="delete" label={`Delete ${location.office_name}`} type="submit" />
                                        </form>
                                    </div></td>
                                </tr>)}
                                {props.locations.length === 0 && <tr><td className="p-4 text-center text-muted-foreground" colSpan={6}>No office locations yet.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                    <p className="text-sm text-muted-foreground">A clock-in checked by location is accepted inside the configured radius.</p>
                </section>

                <div className={editing ? 'hr-split' : ''}>
                    <section className="hr-card space-y-3">
                        <h2 className="hr-card-title">Map</h2>
                        <div ref={mapElement} className={`${editing ? 'h-[420px]' : 'h-80'} rounded-md border`} aria-label="Map of office locations" />
                        {editing && <p className="text-sm text-muted-foreground">Click the map to move the point.</p>}
                    </section>
                    {editing && <section ref={formCard} className="hr-card space-y-4" style={{ scrollMarginTop: 16 }}>
                        <h2 className="hr-card-title">{editingExisting ? `Edit ${props.editing?.office_name}` : 'New office location'}</h2>
                    <form onSubmit={post} className="space-y-3">
                        <input type="hidden" name="action" value="save" /><input type="hidden" name="id" value={props.editing?.id ?? ''} />
                        <label className="block space-y-1 text-sm"><span>Office name</span><input className="hr-input w-full" name="office_name" required maxLength={100} defaultValue={props.editing?.office_name ?? ''} /></label>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label className="space-y-1 text-sm"><span className="block">Latitude</span><input ref={latitudeRef} onInput={moveFromInputs} className="hr-input w-full" type="number" step="0.00000001" min="-90" max="90" name="latitude" required defaultValue={props.editing?.latitude ?? ''} /></label>
                            <label className="space-y-1 text-sm"><span className="block">Longitude</span><input ref={longitudeRef} onInput={moveFromInputs} className="hr-input w-full" type="number" step="0.00000001" min="-180" max="180" name="longitude" required defaultValue={props.editing?.longitude ?? ''} /></label>
                        </div>
                        <label className="block space-y-1 text-sm"><span>Allowed radius (meters)</span><input ref={radiusRef} onInput={moveFromInputs} className="hr-input w-full" type="number" min="1" name="allowed_radius" required defaultValue={props.editing?.allowed_radius ?? 100} /></label>
                        <div className="flex flex-wrap gap-2">
                            <button type="button" onClick={useCurrentLocation} className="ui-button ui-button-secondary">Use my current location</button>
                            <button className="ui-button ui-button-primary">{editingExisting ? 'Update location' : 'Save location'}</button>
                            <Link className="ui-button ui-button-secondary" href={page} preserveScroll>Cancel</Link>
                        </div>
                        <p className="text-sm text-muted-foreground" role="status">{locationStatus || 'Stand in the office and use your current location, or type the coordinates. Click the map to move the point.'}</p>
                    </form>
                    </section>}
                </div>

                <section className="hr-card space-y-4">
                    <div>
                        <h2 className="text-lg font-medium">Kiosk devices</h2>
                        <p className="text-sm text-muted-foreground">{props.thisKiosk ? `This browser is the kiosk ${props.thisKiosk.name}.` : 'This browser is not a kiosk.'} With no kiosk registered, clock-in works on any device. Once one is registered, only registered kiosks can clock people in.</p>
                    </div>
                    <form onSubmit={post} className="flex flex-wrap items-end gap-3">
                        <input type="hidden" name="action" value="register_kiosk" />
                        <label className="space-y-1 text-sm"><span className="block">Kiosk name</span><input className="hr-input" name="kiosk_name" required maxLength={100} placeholder="e.g. Lobby kiosk" /></label>
                        <label className="space-y-1 text-sm"><span className="block">Office</span><select className="hr-input" name="kiosk_office_id"><option value="">Any office</option>{props.locations.map((location) => <option key={location.id} value={location.id}>{location.office_name}</option>)}</select></label>
                        <button className="ui-button ui-button-secondary">Register this browser as a kiosk</button>
                    </form>
                    <div className="ui-table-scroll overflow-x-auto">
                        <table className="ui-table w-full text-left text-sm">
                            <thead><tr className="border-b"><th className="p-2">Kiosk</th><th className="p-2">Office</th><th className="p-2">Last used</th><th className="p-2">Status</th><th /></tr></thead>
                            <tbody>
                                {props.kiosks.map((kiosk) => <tr key={kiosk.device_id} className="border-b">
                                    <td className="p-2">{kiosk.name}{props.thisKiosk?.device_id === kiosk.device_id ? ' · This browser' : ''}</td>
                                    <td className="p-2">{kiosk.office_name || 'Any office'}</td><td className="p-2">{kiosk.last_used_at || 'Never'}</td>
                                    <td className="p-2">{kiosk.revoked_at ? 'Removed' : 'Active'}</td>
                                    <td className="p-2">{!kiosk.revoked_at && <form onSubmit={post} data-confirm={`Remove the kiosk ${kiosk.name}? It can no longer clock anyone in.`}>
                                        <input type="hidden" name="action" value="revoke_kiosk" /><input type="hidden" name="device_id" value={kiosk.device_id} />
                                        <RowAction kind="delete" label="Remove kiosk" type="submit" />
                                    </form>}</td>
                                </tr>)}
                                {props.kiosks.length === 0 && <tr><td className="p-4 text-center text-muted-foreground" colSpan={5}>No kiosks registered: clock-in works on any device.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </section>

                <section className="hr-card space-y-3">
                    <h2 className="text-lg font-medium">Office network</h2>
                    <form onSubmit={post} className="flex flex-wrap items-end gap-3">
                        <input type="hidden" name="action" value="save_office_ips" />
                        <label className="min-w-72 flex-1 space-y-1 text-sm"><span className="block">Allowed IP addresses or ranges</span><input className="hr-input w-full" name="office_ips" defaultValue={props.officeIps} placeholder="e.g. 203.0.113.10, 192.168.1.0/24" /></label>
                        <button className="ui-button ui-button-secondary">Save network</button>
                    </form>
                    <p className="text-sm text-muted-foreground">Your address now: {props.clientIp}. Leave empty to allow any network.</p>
                </section>
            </div>
        </>
    );
}

OfficeLocations.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
