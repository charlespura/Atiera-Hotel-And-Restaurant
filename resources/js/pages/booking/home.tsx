import { t as translate } from '@/lib/i18n';
import { useMemo, useState, type ReactNode } from 'react';
import DatePair from '@/components/booking/date-pair';
import Gallery, { type Photo } from '@/components/booking/gallery';
import Icon from '@/components/booking/icons';
import MobileInput from '@/components/booking/mobile-input';
import GuestLayout, { type SiteProps } from '@/layouts/guest-layout';
import { usePage } from '@inertiajs/react';

type Quote = { rate_text: string; total_text: string; nights: number };
type Room = {
    type_id: string;
    name: string;
    description: string;
    amenities: string[];
    max_guests: number;
    photos: Photo[];
    state: 'browse' | 'open' | 'full' | 'too_small';
    free: number | null;
    base_text: string;
    quote: Quote | null;
};
type Outlet = {
    outlet_id: string;
    name: string;
    description: string;
    hours: string;
    takes_bookings: boolean;
    photo: string;
};
type Props = {
    csrf: string;
    view: 'home' | 'request' | 'status' | 'done' | 'table_done';
    title: string;
    customer: {
        first_name: string;
        last_name: string;
        email: string;
        phone: string;
    } | null;
    bookingDone: {
        no: string;
        room: string;
        email: string;
        total_text: string;
        arrival_text: string;
        departure_text: string;
    } | null;
    tableDone: {
        no: string;
        outlet: string;
        party: number;
        email: string;
        at_text: string;
    } | null;
    lookup:
        | null
        | false
        | {
              kind: 'room' | 'table';
              ref: string;
              name: string;
              when: string;
              off: boolean;
              status_text: string;
              note: string | null;
          };
    today: string;
    tomorrow: string;
    maxTableDate: string;
    arrival: string;
    departure: string;
    guests: number;
    arrivalText: string;
    departureText: string;
    arrivalShort: string;
    departureShort: string;
    arrivalDay: string;
    departureDay: string;
    nights: number;
    searched: boolean;
    validDates: boolean;
    editingDates: boolean;
    rooms: Room[];
    chosen: (Room & { total_text: string | null }) | null;
    hero: Photo[];
    eventPhotos: Photo[];
    region: string;
    tagline: [string, string | null];
    outlets: Outlet[];
    bookable: { outlet_id: string; name: string; slots: string[] }[];
    menu: { name: string; category: string; price_text: string }[];
    halls: { name: string; capacity: number | null }[];
    tableForm: Record<string, string | number>;
    mobileHint: string;
};

const BASE = '/booking/index.php';
const self = (query: Record<string, string | number> = {}) => {
    const q = new URLSearchParams(
        Object.entries(query).map(([k, v]) => [k, String(v)]),
    ).toString();
    return BASE + (q ? '?' + q : '');
};
const dial = (phone: string) => phone.replace(/[^0-9+]/g, '');
const slotLabel = (slot: string) => {
    const [h, m] = slot.split(':');
    const hour = Number(h);
    return `${hour % 12 || 12}:${m} ${hour < 12 ? 'AM' : 'PM'}`;
};
const accountLink = '/booking/account.php?tab=register';

export default function Home(props: Props) {
    const { site } = usePage<{ site: SiteProps }>().props;
    const { info } = site;
    const { view } = props;
    return (
        <GuestLayout title={props.title}>
            {view === 'done' && props.bookingDone ? (
                <Done {...props} d={props.bookingDone} />
            ) : view === 'table_done' && props.tableDone ? (
                <TableDone {...props} d={props.tableDone} />
            ) : view === 'status' ? (
                <Status {...props} />
            ) : view === 'request' && props.chosen ? (
                <RequestRoom {...props} chosen={props.chosen} />
            ) : (
                <Landing {...props} info={info as SiteProps['info'] & Extra} />
            )}
        </GuestLayout>
    );
}

type Extra = {
    intro: string;
    highlights: string[];
    events: string;
    max_party: number;
};

function Done({
    d,
    customer,
}: Props & { d: NonNullable<Props['bookingDone']> }) {
    const { site } = usePage<{ site: SiteProps }>().props;
    return (
        <section className="site-wrap site-panel site-done">
            <span className="site-done-mark">
                <Icon name="flame" />
            </span>
            <p className="site-eyebrow">{translate("Request sent")}</p>
            <h1>Thank you. Your room is on hold for review.</h1>
            <div className="site-ticket">
                <span>{translate("Reference")}</span>
                <strong>{d.no}</strong>
                <small>
                    {d.room} · {d.arrival_text}  {translate("to")} {d.departure_text} ·{' '}
                    {d.total_text}
                </small>
            </div>
            <ol className="site-steps">
                <li>
                    <strong>We check your dates.</strong> The front desk
                    confirms your room, usually within the day.
                </li>
                <li>
                    <strong>You get an email</strong>  {translate("at")} {d.email} with the
                    deposit details ({site.info.deposit_nights} night(s)).
                    Nothing was charged today.
                </li>
                <li>
                    <strong>We welcome you</strong> from{' '}
                    {site.info.checkin_text} on your arrival day.
                </li>
            </ol>
            <p className="site-actions">
                <a
                    className="ui-button ui-button-secondary site-btn"
                    href={
                        customer ? '/booking/account.php' : self({ status: 1 })
                    }
                >
                    {translate("Check my booking")}</a>
                <a
                    className="ui-button ui-button-primary site-btn"
                    href={self() + '#dine'}
                >
                    Reserve a table too
                </a>
                {!customer && (
                    <a
                        className="ui-button ui-button-secondary site-btn"
                        href={accountLink}
                    >
                        {translate("Create account to track bookings")}</a>
                )}
            </p>
        </section>
    );
}

function TableDone({
    d,
    customer,
}: Props & { d: NonNullable<Props['tableDone']> }) {
    const { site } = usePage<{ site: SiteProps }>().props;
    return (
        <section className="site-wrap site-panel site-done">
            <span className="site-done-mark">
                <Icon name="flame" />
            </span>
            <p className="site-eyebrow">Table request sent</p>
            <h1>We'll save you a seat.</h1>
            <div className="site-ticket">
                <span>{translate("Reference")}</span>
                <strong>{d.no}</strong>
                <small>
                    {d.outlet} · {d.at_text} · {d.party}  {translate("guest(s)")}</small>
            </div>
            <ol className="site-steps">
                <li>
                    <strong>The restaurant checks the time</strong> and confirms
                    your table by email at {d.email}.
                </li>
                <li>
                    <strong>Plans changed?</strong> Call us at {site.info.phone}{' '}
                    and give your reference.
                </li>
            </ol>
            <p className="site-actions">
                <a
                    className="ui-button ui-button-secondary site-btn"
                    href={
                        customer ? '/booking/account.php' : self({ status: 1 })
                    }
                >
                    {translate("Check my booking")}</a>
                <a
                    className="ui-button ui-button-primary site-btn"
                    href={self() + '#stay'}
                >
                    See our rooms
                </a>
                {!customer && (
                    <a
                        className="ui-button ui-button-secondary site-btn"
                        href={accountLink}
                    >
                        {translate("Create account to track bookings")}</a>
                )}
            </p>
        </section>
    );
}

function Status({ csrf, lookup }: Props) {
    return (
        <section className="site-wrap site-panel site-narrow">
            <p className="site-eyebrow">{translate("My booking")}</p>
            <h1>Check a room or table request</h1>
            {lookup && (
                <div className="site-result">
                    <strong>{lookup.ref}</strong> · {lookup.name}
                    <br />
                    {lookup.when}
                    <span
                        className={
                            'site-chip ' +
                            (lookup.off ? 'site-chip-off' : 'site-chip-ok')
                        }
                    >
                        {lookup.status_text}
                    </span>
                    {lookup.note && (
                        <>
                            <br />
                            <small>{lookup.note}</small>
                        </>
                    )}
                </div>
            )}
            {lookup === false && (
                <div className="hr-alert hr-alert-warning">
                    We could not find a booking with that reference and email.
                </div>
            )}
            <form method="post" className="site-form">
                <input type="hidden" name="_token" value={csrf} />
                <input type="hidden" name="action" value="lookup" />
                <label className="site-field">
                    <span>{translate("Reference number")}</span>
                    <input
                        name="res_no"
                        required
                        maxLength={20}
                        placeholder="RES-2026-0001 or TBL-2026-0001"
                        autoComplete="off"
                    />
                </label>
                <label className="site-field">
                    <span>Email used for the booking</span>
                    <input
                        type="email"
                        name="email"
                        required
                        maxLength={128}
                        autoComplete="email"
                    />
                </label>
                <button
                    className="ui-button ui-button-primary site-btn"
                    type="submit"
                >
                    Check
                </button>
            </form>
        </section>
    );
}

function Honey() {
    return (
        <label className="site-honey" aria-hidden="true">
            <span>{translate("Website")}</span>
            <input name="website" tabIndex={-1} autoComplete="off" />
        </label>
    );
}

function RequestRoom(props: Props & { chosen: NonNullable<Props['chosen']> }) {
    const { chosen, customer, csrf, arrival, departure, guests, today } = props;
    const { site } = usePage<{ site: SiteProps }>().props;
    const q = chosen.quote;
    const ro = customer ? { readOnly: true } : {};
    const query = { arrival, departure, guests };
    const field = (label: string, input: ReactNode) => (
        <label className="site-field">
            <span>{label}</span>
            {input}
        </label>
    );
    return (
        <section className="site-wrap site-request">
            <p>
                <a className="site-back" href={self(query) + '#stay'}>
                    ← All rooms
                </a>
            </p>
            <div className="site-request-grid">
                <div>
                    <Gallery
                        photos={chosen.photos}
                        name={chosen.name}
                        wrapClass="site-gallery"
                        mainClass="site-gallery-main"
                        thumbsClass="site-gallery-thumbs"
                    />
                    <h1 className="site-request-title">{chosen.name}</h1>
                    <p className="site-lead">{chosen.description}</p>
                    <ul className="site-tags">
                        {chosen.amenities.map((a) => (
                            <li key={a}>{a}</li>
                        ))}
                        <li>
                            <Icon name="guests" /> Up to {chosen.max_guests}{' '}
                            {translate("guests")}</li>
                    </ul>
                </div>
                <aside className="site-panel site-request-form">
                    {props.editingDates || !props.validDates || !q ? (
                        <>
                            <h2>Choose your dates</h2>
                            <p className="site-muted">
                                {props.editingDates
                                    ? 'Update your arrival, departure or guest count, then check availability.'
                                    : !props.validDates
                                      ? 'Choose an arrival from today and a departure after it (up to 30 nights).'
                                      : guests > chosen.max_guests
                                        ? `This room sleeps up to ${chosen.max_guests} guests.`
                                        : 'This room is fully booked for those dates.'}
                            </p>
                            <form method="get" className="site-form">
                                <input
                                    type="hidden"
                                    name="type"
                                    value={chosen.type_id}
                                />
                                <div className="site-row">
                                    <DatePair
                                        arrival={arrival}
                                        departure={departure}
                                        arrivalMin={today}
                                        wrap={field}
                                    />
                                </div>
                                <label className="site-field">
                                    <span>{translate("Guests")}</span>
                                    <input
                                        type="number"
                                        name="guests"
                                        min={1}
                                        max={12}
                                        defaultValue={guests}
                                    />
                                </label>
                                <button
                                    className="ui-button ui-button-primary site-btn"
                                    type="submit"
                                >
                                    Check these dates
                                </button>
                            </form>
                        </>
                    ) : (
                        <>
                            <div className="site-summary">
                                <div>
                                    <span>Arrive</span>
                                    <strong>{props.arrivalShort}</strong>
                                    <small>
                                        {props.arrivalDay} · from{' '}
                                        {site.info.checkin_text}
                                    </small>
                                </div>
                                <div>
                                    <span>{translate("Leave")}</span>
                                    <strong>{props.departureShort}</strong>
                                    <small>
                                        {props.departureDay} · by{' '}
                                        {site.info.checkout_text}
                                    </small>
                                </div>
                                <div>
                                    <span>{translate("Total")}</span>
                                    <strong>{q.total_text}</strong>
                                    <small>
                                        {q.nights}  {translate("night(s) ·")} {guests}  {translate("guest(s)")}</small>
                                </div>
                            </div>
                            <p className="site-muted site-small">
                                VAT included. Nothing is charged now: we confirm
                                by email and ask for a deposit of{' '}
                                {site.info.deposit_nights}  {translate("night(s).")}{' '}
                                <a
                                    href={self({
                                        ...query,
                                        type: chosen.type_id,
                                        edit_dates: 1,
                                    })}
                                >
                                    Change dates
                                </a>
                            </p>
                            <form method="post" className="site-form">
                                <input
                                    type="hidden"
                                    name="_token"
                                    value={csrf}
                                />
                                <input
                                    type="hidden"
                                    name="action"
                                    value="request"
                                />
                                <input
                                    type="hidden"
                                    name="type_id"
                                    value={chosen.type_id}
                                />
                                <input
                                    type="hidden"
                                    name="arrival"
                                    value={arrival}
                                />
                                <input
                                    type="hidden"
                                    name="departure"
                                    value={departure}
                                />
                                <input
                                    type="hidden"
                                    name="guests"
                                    value={guests}
                                />
                                <div className="site-row">
                                    {field(
                                        'First name *',
                                        <input
                                            name="first_name"
                                            required
                                            maxLength={80}
                                            autoComplete="given-name"
                                            defaultValue={
                                                customer?.first_name ?? ''
                                            }
                                            {...ro}
                                        />,
                                    )}
                                    {field(
                                        'Last name *',
                                        <input
                                            name="last_name"
                                            required
                                            maxLength={80}
                                            autoComplete="family-name"
                                            defaultValue={
                                                customer?.last_name ?? ''
                                            }
                                            {...ro}
                                        />,
                                    )}
                                </div>
                                {field(
                                    'Email *',
                                    <input
                                        type="email"
                                        name="email"
                                        required
                                        maxLength={128}
                                        autoComplete="email"
                                        defaultValue={customer?.email ?? ''}
                                        {...ro}
                                    />,
                                )}
                                <label className="site-field">
                                    <span>Mobile number *</span>
                                    <MobileInput
                                        name="phone"
                                        required
                                        defaultValue={customer?.phone ?? ''}
                                    />
                                    <small className="site-muted">
                                        {props.mobileHint}
                                    </small>
                                </label>
                                {field(
                                    'Special requests',
                                    <textarea
                                        name="special_requests"
                                        rows={2}
                                        maxLength={500}
                                        placeholder="Arrival time, airport pickup, extra bed…"
                                    ></textarea>,
                                )}
                                <Honey />
                                <label className="site-check">
                                    <input
                                        type="checkbox"
                                        name="consent"
                                        value="1"
                                        required
                                    />{' '}
                                    <span>
                                        I agree that ATIERA uses my details to
                                        handle this booking (Data Privacy Act of
                                        2012).
                                    </span>
                                </label>
                                <button
                                    className="ui-button ui-button-primary site-btn site-btn-wide"
                                    type="submit"
                                >
                                    Send booking request
                                </button>
                                {!customer && (
                                    <p className="site-muted site-small">
                                        Want to see all your bookings in one
                                        place?{' '}
                                        <a href={accountLink}>
                                            Create an optional guest account
                                        </a>
                                        .
                                    </p>
                                )}
                            </form>
                        </>
                    )}
                </aside>
            </div>
        </section>
    );
}

function Landing(props: Props & { info: SiteProps['info'] & Extra }) {
    const {
        info,
        hero,
        tagline,
        rooms,
        searched,
        validDates,
        guests,
        arrival,
        departure,
    } = props;
    const query = { arrival, departure, guests };
    return (
        <>
            <section className="site-hero">
                <div className="site-wrap site-hero-grid">
                    <div className="site-hero-copy">
                        <p className="site-eyebrow">
                            <Icon name="flame" /> Hotel &amp; Restaurant
                            {props.region ? ` · ${props.region}` : ''}
                        </p>
                        <h1>
                            {tagline[0]}
                            {tagline[1] && (
                                <>
                                    ,<br />
                                    <em>{tagline[1]}</em>
                                </>
                            )}
                        </h1>
                        {info.intro !== '' && (
                            <p className="site-lead">{info.intro}</p>
                        )}
                        <PlanForm {...props} />
                    </div>
                    <div className="site-hero-art" aria-hidden="true">
                        <figure className="site-arch">
                            <img
                                src={hero[0].url}
                                alt=""
                                fetchPriority="high"
                            />
                        </figure>
                        <figure>
                            <img src={hero[1].url} alt="" />
                        </figure>
                        <figure>
                            <img src={hero[2].url} alt="" loading="lazy" />
                        </figure>
                        <p className="site-hero-badge">
                            <Icon name="key" />  {translate("Check-in")} {info.checkin_text}  {translate("· Check-out")} {info.checkout_text}
                        </p>
                    </div>
                </div>
                {info.highlights.length > 0 && (
                    <ul className="site-wrap site-marks">
                        {info.highlights.map((h) => (
                            <li key={h}>
                                <Icon name="flame" />
                                {h}
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section className="site-section" id="stay">
                <div className="site-wrap">
                    <div className="site-sec-head">
                        <div>
                            <p className="site-eyebrow">{translate("Stay")}</p>
                            <h2>{translate("Rooms")}</h2>
                        </div>
                        {searched && validDates ? (
                            <p className="site-search-note">
                                {props.arrivalText} → {props.departureText} ·{' '}
                                {props.nights}  {translate("night(s) ·")} {guests}  {translate("guest(s)")}{' '}
                                <a href="#plan">{translate("Change")}</a>
                            </p>
                        ) : searched ? (
                            <p className="site-search-note site-warn">
                                Choose an arrival from today and a departure
                                after it (up to 30 nights).{' '}
                                <a href="#plan">Change dates</a>
                            </p>
                        ) : (
                            <p className="site-search-note">
                                Prices are per night, VAT included.{' '}
                                <a href="#plan">Add your dates</a> to see what's
                                free.
                            </p>
                        )}
                    </div>
                    <div className="site-rooms">
                        {rooms.map((r) => (
                            <RoomCard key={r.type_id} r={r} query={query} />
                        ))}
                        {rooms.length === 0 && (
                            <p className="site-empty">
                                Rooms will be listed here soon. Please call us
                                to book.
                            </p>
                        )}
                    </div>
                </div>
            </section>

            <Dine {...props} />

            <section className="site-section" id="events">
                <div className="site-wrap site-events">
                    <div className="site-events-art" aria-hidden="true">
                        <figure className="site-arch">
                            <img
                                src={props.eventPhotos[0].url}
                                alt=""
                                loading="lazy"
                            />
                        </figure>
                        {props.eventPhotos[1] && (
                            <figure className="site-events-round">
                                <img
                                    src={props.eventPhotos[1].url}
                                    alt=""
                                    loading="lazy"
                                />
                            </figure>
                        )}
                    </div>
                    <div>
                        <p className="site-eyebrow">{translate("Events")}</p>
                        <h2>
                            Celebrate <em>here</em>
                        </h2>
                        <p className="site-lead">{info.events}</p>
                        {props.halls.length > 0 && (
                            <ul className="site-halls">
                                {props.halls.map((h) => (
                                    <li key={h.name}>
                                        <span>{h.name}</span>
                                        <i aria-hidden="true"></i>
                                        <strong>
                                            {h.capacity
                                                ? `up to ${h.capacity} guests`
                                                : ''}
                                        </strong>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <p className="site-actions">
                            {info.email !== '' && (
                                <a
                                    className="ui-button ui-button-primary site-btn"
                                    href={`mailto:${info.email}?subject=${encodeURIComponent('Event inquiry')}`}
                                >
                                    Ask about an event
                                </a>
                            )}
                            {info.phone !== '' && (
                                <a
                                    className="ui-button ui-button-secondary site-btn"
                                    href={`tel:${dial(info.phone)}`}
                                >
                                    Call {info.phone}
                                </a>
                            )}
                        </p>
                    </div>
                </div>
            </section>

            <section className="site-section site-band" id="visit">
                <div className="site-wrap">
                    <div className="site-sec-head">
                        <div>
                            <p className="site-eyebrow">{translate("Visit")}</p>
                            <h2>Find us</h2>
                        </div>
                    </div>
                    <div className="site-visit">
                        <div className="site-panel">
                            <Icon name="pin" />
                            <h3>{translate("Address")}</h3>
                            <p>{info.address}</p>
                            {info.address !== '' && (
                                <a
                                    href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(info.address)}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    Open in Maps →
                                </a>
                            )}
                        </div>
                        <div className="site-panel">
                            <Icon name="phone" />
                            <h3>Talk to us</h3>
                            <p>
                                {info.phone}
                                <br />
                                {info.email}
                            </p>
                            <a href={self({ status: 1 })}>Check my booking →</a>
                        </div>
                        <div className="site-panel">
                            <Icon name="key" />
                            <h3>Your stay</h3>
                            <p>
                                Check-in from {info.checkin_text}, check-out by{' '}
                                {info.checkout_text}. A deposit of{' '}
                                {info.deposit_nights} night(s) confirms your
                                room.
                            </p>
                            <a href="#plan">Plan your stay →</a>
                        </div>
                    </div>
                </div>
            </section>
        </>
    );
}

function PlanForm({ arrival, departure, guests, today, tomorrow }: Props) {
    const wrap = (label: string, input: ReactNode) => (
        <>
            {label === 'Arrival' ? "I'm arriving on " : ' and leaving on '}
            <label>
                <span className="sr-only">{label} date</span>
                {input}
            </label>
        </>
    );
    const [g, setG] = useState(guests);
    return (
        <form method="get" action="#stay" className="site-plan" id="plan">
            <p className="site-plan-label">
                <span>Plan your stay</span>
                <span>{translate("Prices include VAT")}</span>
            </p>
            <p className="site-plan-sentence">
                <DatePair
                    arrival={arrival}
                    departure={departure}
                    arrivalMin={today}
                    departureMin={tomorrow}
                    wrap={wrap}
                />
                , with{' '}
                <label>
                    <span className="sr-only">{translate("Guests")}</span>
                    <select
                        name="guests"
                        value={g}
                        onChange={(e) => setG(Number(e.target.value))}
                    >
                        {[1, 2, 3, 4, 5, 6].map((n) => (
                            <option key={n} value={n}>
                                {n}
                            </option>
                        ))}
                    </select>
                </label>{' '}
                {g === 1 ? 'guest' : translate("guests")}.
            </p>
            <button
                className="ui-button ui-button-primary site-btn"
                type="submit"
            >
                See rooms and prices <span aria-hidden="true">→</span>
            </button>
            <p className="site-plan-foot">
                Nothing is charged online · We confirm by email ·{' '}
                <a href="#dine">Booking a table instead?</a>
            </p>
        </form>
    );
}

function RoomCard({
    r,
    query,
}: {
    r: Room;
    query: Record<string, string | number>;
}) {
    const q = r.quote;
    return (
        <article
            className={
                'site-room ' +
                (r.state === 'full' || r.state === 'too_small'
                    ? 'is-unavailable'
                    : '')
            }
        >
            <Gallery
                photos={r.photos}
                name={r.name}
                limit={4}
                wrapClass="site-room-media"
                thumbsClass="site-room-thumbs"
            />
            <div className="site-room-body">
                <div>
                    <h3>{r.name}</h3>
                    <p>{r.description}</p>
                    <ul className="site-tags">
                        {r.amenities.slice(0, 4).map((a) => (
                            <li key={a}>{a}</li>
                        ))}
                        <li>
                            <Icon name="guests" /> {r.max_guests}
                        </li>
                    </ul>
                </div>
                <div className="site-stamp">
                    <small>{q ? 'about' : 'from'}</small>
                    <strong>{q ? q.rate_text : r.base_text}</strong>
                    <small>a night</small>
                </div>
                <div className="site-room-foot">
                    {r.state === 'open' && q ? (
                        <>
                            <p>
                                <span
                                    className={
                                        'site-chip ' +
                                        ((r.free ?? 0) <= 2
                                            ? 'site-chip-warn'
                                            : 'site-chip-ok')
                                    }
                                >
                                    {(r.free ?? 0) <= 2
                                        ? `Only ${r.free} left`
                                        : translate("Available")}
                                </span>{' '}
                                <strong>{q.total_text}</strong> for {q.nights}{' '}
                                night(s)
                            </p>
                            <a
                                className="ui-button ui-button-primary site-btn"
                                href={self({ ...query, type: r.type_id })}
                            >
                                Request this room
                            </a>
                        </>
                    ) : r.state === 'full' ? (
                        <>
                            <p>
                                <span className="site-chip site-chip-off">
                                    Fully booked on these dates
                                </span>
                            </p>
                            <a
                                className="ui-button ui-button-secondary site-btn"
                                href="#plan"
                            >
                                Try other dates
                            </a>
                        </>
                    ) : r.state === 'too_small' ? (
                        <p>
                            <span className="site-chip site-chip-off">
                                Sleeps up to {r.max_guests}
                            </span>
                        </p>
                    ) : (
                        <>
                            <p className="site-muted">
                                Add your dates to see the total for your stay.
                            </p>
                            <a
                                className="ui-button ui-button-secondary site-btn"
                                href={self({ type: r.type_id, ...query })}
                            >
                                Check dates
                            </a>
                        </>
                    )}
                </div>
            </div>
        </article>
    );
}

function Dine(props: Props & { info: SiteProps['info'] & Extra }) {
    const {
        info,
        outlets,
        menu,
        bookable,
        customer,
        csrf,
        tableForm,
        today,
        maxTableDate,
    } = props;
    const initial = String(tableForm.outlet_id ?? bookable[0]?.outlet_id ?? '');
    const [outletId, setOutletId] = useState(
        bookable.some((o) => o.outlet_id === initial)
            ? initial
            : (bookable[0]?.outlet_id ?? ''),
    );
    const [date, setDate] = useState(
        String(tableForm.table_date ?? props.tomorrow),
    );
    const [time, setTime] = useState(String(tableForm.table_time ?? '19:00'));
    const slots = useMemo(() => {
        const all = bookable.find((o) => o.outlet_id === outletId)?.slots ?? [];
        const now = new Date();
        const todayText = [
            now.getFullYear(),
            String(now.getMonth() + 1).padStart(2, '0'),
            String(now.getDate()).padStart(2, '0'),
        ].join('-');
        const earliest = new Date(now.getTime() + 60 * 60 * 1000);
        // Today's past times are hidden.
        return all.filter(
            (slot) =>
                date !== todayText ||
                new Date(`${date}T${slot}:00`) >= earliest,
        );
    }, [bookable, outletId, date]);
    const chosenTime = slots.includes(time) ? time : (slots[0] ?? '');
    const party = Number(tableForm.party_size ?? 2);
    const ro = customer ? { readOnly: true } : {};
    return (
        <section className="site-section site-band" id="dine">
            <div className="site-wrap">
                <div className="site-sec-head">
                    <div>
                        <p className="site-eyebrow">Dine</p>
                        <h2>Restaurants</h2>
                    </div>
                    <p className="site-search-note">
                        Hotel guests can charge meals to their room.
                    </p>
                </div>
                <div className="site-dine-grid">
                    <div className="site-outlets">
                        {outlets.map((o) => (
                            <article className="site-outlet" key={o.outlet_id}>
                                <figure className="site-arch">
                                    <img
                                        src={o.photo}
                                        alt={o.name}
                                        loading="lazy"
                                    />
                                </figure>
                                <div>
                                    <h3>{o.name}</h3>
                                    {o.hours !== '' && (
                                        <p className="site-meta">
                                            <Icon name="clock" /> {o.hours}
                                        </p>
                                    )}
                                    <p>{o.description}</p>
                                    <span
                                        className={
                                            'site-chip ' +
                                            (o.takes_bookings
                                                ? 'site-chip-ok'
                                                : '')
                                        }
                                    >
                                        {o.takes_bookings
                                            ? 'Table requests online'
                                            : 'For hotel guests'}
                                    </span>
                                </div>
                            </article>
                        ))}
                        {menu.length > 0 && (
                            <div className="site-menu">
                                <h3>From the kitchen</h3>
                                <ul>
                                    {menu.map((m) => (
                                        <li key={m.name}>
                                            <span>
                                                {m.name}
                                                <small>{m.category}</small>
                                            </span>
                                            <i aria-hidden="true"></i>
                                            <strong>{m.price_text}</strong>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </div>
                    <aside className="site-panel site-reserve">
                        <h3>Reserve a table</h3>
                        {bookable.length === 0 ? (
                            <p className="site-muted">
                                Online table requests are closed right now.
                                Please call us at {info.phone}.
                            </p>
                        ) : (
                            <form method="post" className="site-form">
                                <input
                                    type="hidden"
                                    name="_token"
                                    value={csrf}
                                />
                                <input
                                    type="hidden"
                                    name="action"
                                    value="table"
                                />
                                <label className="site-field">
                                    <span>{translate("Restaurant")}</span>
                                    <select
                                        name="outlet_id"
                                        required
                                        value={outletId}
                                        onChange={(e) =>
                                            setOutletId(e.target.value)
                                        }
                                    >
                                        {bookable.map((o) => (
                                            <option
                                                key={o.outlet_id}
                                                value={o.outlet_id}
                                            >
                                                {o.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <div className="site-row">
                                    <label className="site-field">
                                        <span>{translate("Date")}</span>
                                        <input
                                            type="date"
                                            name="table_date"
                                            required
                                            min={today}
                                            max={maxTableDate}
                                            value={date}
                                            onChange={(e) =>
                                                setDate(e.target.value)
                                            }
                                        />
                                    </label>
                                    <label className="site-field">
                                        <span>{translate("Time")}</span>
                                        <select
                                            name="table_time"
                                            required
                                            value={chosenTime}
                                            onChange={(e) =>
                                                setTime(e.target.value)
                                            }
                                        >
                                            {slots.length === 0 ? (
                                                <option value="">
                                                    No times left that day
                                                </option>
                                            ) : (
                                                slots.map((slot) => (
                                                    <option
                                                        key={slot}
                                                        value={slot}
                                                    >
                                                        {slotLabel(slot)}
                                                    </option>
                                                ))
                                            )}
                                        </select>
                                    </label>
                                </div>
                                <label className="site-field">
                                    <span>{translate("Guests")}</span>
                                    <select
                                        name="party_size"
                                        defaultValue={party}
                                    >
                                        {Array.from(
                                            { length: info.max_party },
                                            (_, i) => i + 1,
                                        ).map((n) => (
                                            <option key={n} value={n}>
                                                {n}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="site-field">
                                    <span>Name *</span>
                                    <input
                                        name="guest_name"
                                        required
                                        maxLength={120}
                                        autoComplete="name"
                                        defaultValue={String(
                                            tableForm.guest_name ??
                                                (customer
                                                    ? `${customer.first_name} ${customer.last_name}`
                                                    : ''),
                                        )}
                                    />
                                </label>
                                <div className="site-row">
                                    <label className="site-field">
                                        <span>Email *</span>
                                        <input
                                            type="email"
                                            name="email"
                                            required
                                            maxLength={128}
                                            autoComplete="email"
                                            defaultValue={
                                                customer?.email ??
                                                String(tableForm.email ?? '')
                                            }
                                            {...ro}
                                        />
                                    </label>
                                    <label className="site-field">
                                        <span>Mobile *</span>
                                        <MobileInput
                                            name="phone"
                                            required
                                            defaultValue={String(
                                                tableForm.phone ??
                                                    customer?.phone ??
                                                    '',
                                            )}
                                        />
                                        <small className="site-muted">
                                            {props.mobileHint}
                                        </small>
                                    </label>
                                </div>
                                <label className="site-field">
                                    <span>Occasion or requests</span>
                                    <input
                                        name="notes"
                                        maxLength={255}
                                        placeholder="Birthday, high chair, window seat…"
                                        defaultValue={String(
                                            tableForm.notes ?? '',
                                        )}
                                    />
                                </label>
                                <Honey />
                                <label className="site-check">
                                    <input
                                        type="checkbox"
                                        name="consent"
                                        value="1"
                                        required
                                    />{' '}
                                    <span>
                                        I agree that ATIERA uses my details to
                                        handle this request.
                                    </span>
                                </label>
                                <button
                                    className="ui-button ui-button-primary site-btn site-btn-wide"
                                    type="submit"
                                >
                                    Request a table
                                </button>
                                {!customer && (
                                    <p className="site-muted site-small">
                                        You can{' '}
                                        <a href={accountLink}>
                                            create an optional guest account
                                        </a>{' '}
                                        to see all your bookings in one place.
                                    </p>
                                )}
                                <p className="site-muted site-small">
                                    The restaurant confirms by email. Groups
                                    over {info.max_party}: see events below.
                                </p>
                            </form>
                        )}
                    </aside>
                </div>
            </div>
        </section>
    );
}
