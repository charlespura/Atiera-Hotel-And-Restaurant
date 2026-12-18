import { t } from '@/lib/i18n';
import { useState } from 'react';
import { Icon } from './icon';
import {
    addDays,
    peso,
    type Data,
    type RequestKiosk,
    type Search,
    type Stay,
    type Room,
    type Receipt,
} from './session';
import type { Words } from './words';

export type Screen = 'home' | 'type' | 'menu' | 'cart' | 'rooms' | 'room_form';
export type Controls = {
    data: Data;
    w: Words;
    busy: boolean;
    go: (page: Screen) => void;
    send: RequestKiosk;
};
const primary = 'ui-button ui-button-primary ui-button-touch k-btn';
const back = 'ui-button ui-button-secondary ui-button-touch k-back';
const large = primary + ' ui-button-touch-large k-btn-wide';
function quantity(n: number, change: (qty: number) => void, disabled = false) {
    return (
        <div className="k-qty">
            <button
                type="button"
                aria-label="−"
                disabled={disabled}
                onClick={() => change(n - 1)}
            >
                −
            </button>
            <output>{n}</output>
            <button
                type="button"
                aria-label="+"
                disabled={disabled}
                onClick={() => change(n + 1)}
            >
                +
            </button>
        </div>
    );
}
function niceDate(iso: string, w: Words) {
    return new Date(iso + 'T12:00:00').toLocaleDateString(w.locale, {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
    });
}
function time12(time: string) {
    const [hour, m] = time.split(':');
    return (
        (Number(hour) % 12 || 12) +
        ':' +
        m +
        (Number(hour) < 12 ? ' AM' : ' PM')
    );
}
export function Home({
    data: { kiosk: k, hotel: h, outlet },
    w,
    go,
    openAI,
}: Controls & { openAI?: () => void }) {
    return (
        <div className="k-home">
            <div className="k-home-hero">
                <p className="k-eyebrow">ATIÉRA Hotel &amp; Restaurant</p>
                <h1>
                    {w.welcome} <em className="k-gold">ATIÉRA</em>
                </h1>
                <p>{w.tagline}</p>
            </div>
            <div className="k-choices">
                {!!k.takes_food && (
                    <button className="k-choice" onClick={() => go('type')}>
                        <Icon name="food" />
                        <b>{w.order_food}</b>
                        <span>{w.order_food_sub}</span>
                    </button>
                )}
                {!!k.takes_rooms && (
                    <button className="k-choice" onClick={() => go('rooms')}>
                        <Icon name="bed" />
                        <b>{w.book_room}</b>
                        <span>{w.book_room_sub}</span>
                    </button>
                )}
                {openAI && (
                    <button className="k-choice k-choice-ai" onClick={openAI}>
                        <Icon name="spark" />
                        <b>{w.ask_ai}</b>
                        <span>{w.ask_ai_sub}</span>
                    </button>
                )}
            </div>
            <div className="k-home-foot">
                <span>
                    <Icon name="info" /> {w.pay_counter}
                </span>
                {outlet && (
                    <span>
                        {outlet.name} · {outlet.hours}
                    </span>
                )}
                {!!k.takes_rooms && (
                    <span>
                        {t('Check-in')} {time12(h.checkin)} {t('· Check-out')}{' '}
                        {time12(h.checkout)}
                    </span>
                )}
            </div>
        </div>
    );
}
function Types({
    data,
    w,
    busy,
    go,
    send,
    compact = false,
}: Controls & { compact?: boolean }) {
    return (
        <div className={compact ? 'k-chips' : 'k-pair'}>
            {(['Dine-in', 'Take-out'] as const).map((type) => {
                const dine = type === 'Dine-in';
                const title = dine ? w.dine_in : w.take_out;
                return (
                    <button
                        key={type}
                        className={compact ? 'k-chip' : 'k-choice'}
                        disabled={busy}
                        aria-pressed={
                            compact ? type === data.order_type : undefined
                        }
                        onClick={async () => {
                            const reply = await send('type', { type });
                            if (reply.ok && !compact) go('menu');
                        }}
                    >
                        {compact ? (
                            title
                        ) : (
                            <>
                                <Icon name={dine ? 'plate' : 'bag'} />
                                <b>{title}</b>
                                <span>
                                    {dine ? w.dine_in_sub : w.take_out_sub}
                                </span>
                            </>
                        )}
                    </button>
                );
            })}
        </div>
    );
}
export function Food({ screen, ...controls }: Controls & { screen: Screen }) {
    const { w, go, send, busy, data } = controls;
    const { menu, outlet, cart: c } = data;
    const [name, setName] = useState('');
    const [note, setNote] = useState('');
    const [category, select] = useState('');
    const cats = Array.from(new Set(menu.map((m) => m.category)));
    const cat = cats.includes(category) ? category : cats[0];
    if (screen === 'type')
        return (
            <div className="k-center">
                <h2>{w.how_eat}</h2>
                <Types {...controls} />
                <div>
                    <button className={back} onClick={() => go('home')}>
                        <Icon name="back" />
                        {w.back}
                    </button>
                </div>
            </div>
        );
    if (screen === 'menu')
        return (
            <>
                <div className="k-menu">
                    <nav className="k-cats" aria-label={t('Menu')}>
                        {cats.map((v) => (
                            <button
                                key={v}
                                className="k-cat"
                                aria-pressed={cat === v}
                                onClick={() => select(v)}
                            >
                                {v}
                            </button>
                        ))}
                    </nav>
                    <div className="k-scroll" key={cat}>
                        {!outlet?.open && (
                            <p className="k-error">
                                {outlet?.name} {w.closed} · {outlet?.hours}
                            </p>
                        )}
                        <div className="k-dishes">
                            <h2 className="k-group-title">{cat}</h2>
                            {menu
                                .filter((m) => m.category === cat)
                                .map((m) => {
                                    const q =
                                        c.lines.find(
                                            (l) => l.menu_item_id === m.id,
                                        )?.qty ?? 0;
                                    return (
                                        <div
                                            key={m.id}
                                            className={
                                                'k-dish' +
                                                (q ? ' is-picked' : '')
                                            }
                                        >
                                            {q > 0 && (
                                                <span className="k-badge">
                                                    {q}
                                                </span>
                                            )}
                                            {m.photo ? (
                                                <img
                                                    className="k-dish-photo"
                                                    src={m.photo}
                                                    alt=""
                                                    loading="lazy"
                                                />
                                            ) : (
                                                <span className="k-mono">
                                                    {m.name.charAt(0)}
                                                </span>
                                            )}
                                            <b>{m.name}</b>
                                            {m.description && (
                                                <small>{m.description}</small>
                                            )}
                                            <div className="k-dish-foot">
                                                <span className="k-price">
                                                    {peso(m.price)}
                                                </span>
                                                <button
                                                    className="k-add"
                                                    aria-label={'Add ' + m.name}
                                                    disabled={
                                                        !outlet?.open ||
                                                        busy ||
                                                        q >= 20
                                                    }
                                                    onClick={() =>
                                                        send('cart', {
                                                            id: m.id,
                                                            qty: q + 1,
                                                        })
                                                    }
                                                >
                                                    <Icon name="plus" />
                                                </button>
                                            </div>
                                        </div>
                                    );
                                })}
                        </div>
                    </div>
                </div>
                <div className="k-bar">
                    <div className="k-bar-sum">
                        <b>{peso(c.total)}</b>
                        <span>
                            {c.count} {w.items} ·{' '}
                            {data.order_type === 'Dine-in'
                                ? w.dine_in
                                : w.take_out}
                        </span>
                    </div>
                    <button className={back} onClick={() => go('type')}>
                        {w.back}
                    </button>
                    <button
                        className={primary}
                        onClick={() => go('cart')}
                        disabled={!c.count || busy}
                    >
                        {w.review}
                    </button>
                </div>
            </>
        );
    return (
        <div className="k-scroll">
            <button className={back} onClick={() => go('menu')}>
                <Icon name="back" />
                {w.add_more}
            </button>
            <div className="k-two">
                <div>
                    <h2>{w.your_order}</h2>
                    {!c.count && <p>{w.empty_cart}</p>}
                    <ul className="k-lines">
                        {c.lines.map((l) => {
                            const id = l.menu_item_id;
                            return (
                                <li key={id} className="k-line">
                                    <div>
                                        <b>{l.name}</b>
                                        <small>{peso(l.unit_price)}</small>
                                        <input
                                            maxLength={120}
                                            placeholder={w.note_ph}
                                            aria-label={w.note_ph}
                                            defaultValue={l.notes ?? ''}
                                            onBlur={(e) => {
                                                if (
                                                    e.target.value !==
                                                    (l.notes ?? '')
                                                )
                                                    void send('cart', {
                                                        id,
                                                        qty: l.qty,
                                                        note: e.target.value,
                                                    });
                                            }}
                                        />
                                    </div>
                                    {quantity(
                                        l.qty,
                                        (qty) =>
                                            send('cart', {
                                                id,
                                                qty: Math.min(20, qty),
                                            }),
                                        busy,
                                    )}
                                    <b>{peso(l.qty * l.unit_price)}</b>
                                </li>
                            );
                        })}
                    </ul>
                    <div className="k-totals">
                        <div>
                            <span>{w.subtotal}</span>
                            <span>{peso(c.subtotal)}</span>
                        </div>
                        {c.service_charge > 0 && (
                            <div>
                                <span>{w.service}</span>
                                <span>{peso(c.service_charge)}</span>
                            </div>
                        )}
                        <div className="k-grand">
                            <span>{w.total}</span>
                            <span>{peso(c.total)}</span>
                        </div>
                        <p className="k-muted k-small">{w.vat}</p>
                    </div>
                </div>
                <div>
                    <p className="k-eyebrow">{w.how_eat}</p>
                    <Types {...controls} compact />
                    {!outlet?.open && (
                        <p className="k-error">
                            {w.closed_long} {outlet?.hours}
                        </p>
                    )}
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            void send('order', {
                                name,
                                note,
                                website:
                                    (
                                        e.currentTarget.elements.namedItem(
                                            'website',
                                        ) as HTMLInputElement | null
                                    )?.value ?? '',
                            });
                        }}
                    >
                        <label className="k-field">
                            <span>
                                {w.your_name} <small>({w.name_hint})</small>
                            </span>
                            <input
                                className="k-input"
                                autoComplete="off"
                                placeholder={w.name_ph}
                                maxLength={60}
                                value={name}
                                onChange={(e) => setName(e.target.value)}
                            />
                        </label>
                        <label className="k-field">
                            <span>
                                {w.order_note} <small>({w.optional})</small>
                            </span>
                            <input
                                className="k-input"
                                autoComplete="off"
                                maxLength={200}
                                value={note}
                                onChange={(e) => setNote(e.target.value)}
                            />
                        </label>
                        <input
                            className="k-honey"
                            name="website"
                            tabIndex={-1}
                            autoComplete="off"
                            aria-hidden="true"
                        />
                        <p className="k-note">
                            <Icon name="info" />
                            {w.pay_note}
                        </p>
                        <button
                            type="submit"
                            className={large}
                            disabled={
                                !c.count ||
                                !outlet?.open ||
                                !name.trim() ||
                                busy
                            }
                        >
                            {busy
                                ? w.sending
                                : w.send_order + ' · ' + peso(c.total)}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    );
}
type RoomsProps = Controls & {
    results?: Search;
    choose: (room: Stay & Room) => void;
};
export function Rooms({
    w,
    go,
    send,
    busy,
    data,
    results,
    choose,
}: RoomsProps) {
    const today = data.hotel.today;
    const [stay, setStay] = useState<Stay>(
        results ?? { arrival: today, departure: addDays(today, 1), guests: 2 },
    );
    const { arrival, departure, guests } = stay;
    function search(dates: Stay) {
        setStay(dates);
        void send('rooms', {
            arrival: dates.arrival,
            departure: dates.departure,
            guests: dates.guests,
        });
    }
    return (
        <div className="k-scroll">
            <button className={back} onClick={() => go('home')}>
                <Icon name="back" />
                {w.back}
            </button>
            <h2>{w.stay_title}</h2>
            <div className="k-stay">
                <label className="k-field">
                    <span>{w.arrive}</span>
                    <input
                        className="k-input"
                        type="date"
                        min={today}
                        value={arrival}
                        onChange={(e) => {
                            const date = e.target.value;
                            setStay({
                                arrival: date,
                                departure:
                                    date && departure <= date
                                        ? addDays(date, 1)
                                        : departure,
                                guests,
                            });
                        }}
                    />
                </label>
                <label className="k-field">
                    <span>{w.leave}</span>
                    <input
                        className="k-input"
                        type="date"
                        min={addDays(arrival || today, 1)}
                        value={departure}
                        onChange={(e) =>
                            setStay({ ...stay, departure: e.target.value })
                        }
                    />
                </label>
                <div className="k-field">
                    <span>{w.guests}</span>
                    {quantity(
                        guests,
                        (n) =>
                            setStay({
                                ...stay,
                                guests: Math.max(1, Math.min(12, n)),
                            }),
                        busy,
                    )}
                </div>
                <button
                    className={primary}
                    disabled={busy || !arrival || departure <= arrival}
                    onClick={() => search(stay)}
                >
                    {w.find_rooms}
                </button>
                <div className="k-chips" style={{ gridColumn: '1/-1' }}>
                    {[w.tonight, w.tomorrow, w.two_nights].map((label, i) => (
                        <button
                            key={label}
                            className="k-chip"
                            disabled={busy}
                            onClick={() =>
                                search({
                                    arrival: addDays(today, i === 1 ? 1 : 0),
                                    departure: addDays(today, i === 0 ? 1 : 2),
                                    guests,
                                })
                            }
                        >
                            {label}
                        </button>
                    ))}
                </div>
            </div>
            {results &&
                results.arrival === arrival &&
                results.departure === departure &&
                results.guests === guests && (
                    <div className="k-rooms">
                        {results.rooms.map((r) => (
                            <div
                                key={r.type_id}
                                className={
                                    'k-room' +
                                    (r.state === 'open' ? '' : ' is-off')
                                }
                            >
                                {r.photo && (
                                    <img src={r.photo} alt="" loading="lazy" />
                                )}
                                <div className="k-room-body">
                                    <h3>{r.name}</h3>
                                    <span className="k-muted">
                                        {w.sleeps} {r.max_guests} {r.amenities}
                                    </span>
                                    {r.state === 'open' ? (
                                        <>
                                            <span className="k-stamp">
                                                {peso(r.total)} · {r.nights}{' '}
                                                {w.nights}
                                            </span>
                                            <span className="k-tag">
                                                {r.free} {w.free}
                                            </span>
                                            <button
                                                className={
                                                    primary + ' k-btn-wide'
                                                }
                                                disabled={busy}
                                                onClick={() =>
                                                    choose({
                                                        ...r,
                                                        arrival,
                                                        departure,
                                                        guests,
                                                    })
                                                }
                                            >
                                                {w.choose}
                                            </button>
                                        </>
                                    ) : (
                                        <span className="k-tag is-off">
                                            {r.state === 'full'
                                                ? w.full
                                                : w.too_small +
                                                  ' ' +
                                                  r.max_guests}
                                        </span>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
        </div>
    );
}
export function RoomForm({
    draft: d,
    w,
    go,
    send,
    busy,
}: Controls & { draft: Stay & Room }) {
    const [consent, agree] = useState(false);
    return (
        <div className="k-scroll">
            <button className={back} onClick={() => go('rooms')}>
                <Icon name="back" />
                {w.change_room}
            </button>
            <form
                className="k-two"
                autoComplete="off"
                onSubmit={(e) => {
                    e.preventDefault();
                    const fields = Object.fromEntries(
                        new FormData(e.currentTarget),
                    ) as Record<string, string>;
                    void send('room', {
                        ...fields,
                        type_id: d.type_id,
                        arrival: d.arrival,
                        departure: d.departure,
                        guests: d.guests,
                    });
                }}
            >
                <div>
                    <h2>{w.your_details}</h2>
                    <div className="k-grid2">
                        {(
                            [
                                ['first_name', w.first, 'text', 80],
                                ['last_name', w.last, 'text', 80],
                                ['phone', w.mobile, 'tel', 16],
                                [
                                    'email',
                                    w.email + ' (' + w.optional + ')',
                                    'email',
                                    120,
                                ],
                            ] as const
                        ).map(([name, label, type, max]) => (
                            <label key={name} className="k-field">
                                <span>{label}</span>
                                <input
                                    className="k-input"
                                    name={name}
                                    type={type}
                                    required={name !== 'email'}
                                    maxLength={max}
                                    placeholder={
                                        name === 'phone'
                                            ? '09171234567'
                                            : undefined
                                    }
                                />
                            </label>
                        ))}
                    </div>
                    <label className="k-field">
                        <span>
                            {w.requests} ({w.optional})
                        </span>
                        <textarea
                            className="k-input"
                            name="requests"
                            maxLength={400}
                        />
                    </label>
                    <input
                        className="k-honey"
                        name="website"
                        tabIndex={-1}
                        aria-hidden="true"
                    />
                    <label className="k-check">
                        <input
                            required
                            type="checkbox"
                            name="consent"
                            value="1"
                            checked={consent}
                            onChange={(e) => agree(e.target.checked)}
                        />
                        <span>{w.consent}</span>
                    </label>
                </div>
                <div className="k-room">
                    <div className="k-room-body">
                        <p className="k-eyebrow">{w.book_room}</p>
                        <h3>{d.name}</h3>
                        <span>
                            {niceDate(d.arrival, w)} →{' '}
                            {niceDate(d.departure, w)}
                        </span>
                        <span className="k-muted">
                            {d.nights} {w.nights} · {d.guests}{' '}
                            {w.guests.toLowerCase()}
                        </span>
                        <span className="k-stamp">
                            {peso(d.total)} {w.for_stay}
                        </span>
                        <p className="k-note">
                            <Icon name="info" />
                            {w.go_desk}
                        </p>
                        <button
                            type="submit"
                            className={large}
                            disabled={busy || !consent}
                        >
                            {busy ? w.sending : w.send_request}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    );
}
function Code({ url, label }: { url: string; label: string }) {
    const qr = (
        window as Window & {
            qrcode?: (
                n: number,
                level: string,
            ) => {
                addData: (value: string) => void;
                make: () => void;
                createDataURL: (cell: number, margin: number) => string;
            };
        }
    ).qrcode?.(0, 'M');
    if (!qr) return null;
    qr.addData(url);
    qr.make();
    return (
        <div className="k-qr">
            <img alt={label} src={qr.createDataURL(5, 4)} />
            <span>{label}</span>
        </div>
    );
}
export function Done({
    receipt: d,
    w,
    restart,
}: {
    receipt: Receipt;
    w: Words;
    restart: () => void;
}) {
    return (
        <div className="k-done">
            <div className="k-check-mark">
                <Icon name="check" />
            </div>
            {'ref_no' in d ? (
                <>
                    <h2>{w.order_sent}</h2>
                    <div className="k-ticket">
                        <span>{w.your_no}</span>
                        <strong>{d.ref_no}</strong>
                        <span>
                            {d.name} · {d.type}
                        </span>
                    </div>
                    <p>
                        {w.pay_at_counter} <b>{peso(d.total)}</b>
                    </p>
                    <Code url={d.status_url} label={w.scan_follow} />
                </>
            ) : (
                <>
                    <h2>{w.request_sent}</h2>
                    <div className="k-ticket">
                        <span>{w.your_ref}</span>
                        <strong>{d.res_no}</strong>
                        <span>
                            {d.room} · {niceDate(d.arrival, w)} →{' '}
                            {niceDate(d.departure, w)}
                        </span>
                    </div>
                    <p>
                        {peso(d.total)} · {d.nights} {w.nights}
                    </p>
                    <p className="k-muted">{w.go_desk}</p>
                </>
            )}
            <button className={primary} onClick={restart}>
                {w.new_order}
            </button>
        </div>
    );
}
