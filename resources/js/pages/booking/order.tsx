import { t as translate } from '@/lib/i18n';
import { useState } from 'react';
import GuestLayout from '@/layouts/guest-layout';

type Line = {
    qty: number;
    name: string;
    notes: string | null;
    void: boolean;
    total_text: string;
    photo: string | null;
};
type Item = {
    id: string;
    name: string;
    description: string | null;
    price: number;
    price_text: string;
    photo: string | null;
};
type Props = {
    csrf: string;
    state: 'unavailable' | 'status' | 'verify' | 'menu';
    paused: boolean;
    qrKey: string;
    token: string;
    target: { label: string; kind: string; outlet_name: string } | null;
    hours: string;
    open: boolean;
    type: 'Room service' | 'Dine-in';
    scPercent: string | null;
    scRate: number;
    steps: string[];
    mine: {
        ref_no: string;
        status: string;
        sent_text: string;
        reject_reason: string | null;
    } | null;
    status: { step: number; label: string; lines: Line[] } | null;
    recent: { ref_no: string; tone: string; label: string; token: string }[];
    menu: { category: string; items: Item[] }[];
    maxQty: number;
};

const money = (value: number) =>
    new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
    }).format(value);
const order = (query: Record<string, string>) =>
    '/booking/order.php?' + new URLSearchParams(query).toString();

export default function Order(props: Props) {
    const { qrKey, state, target, status, mine } = props;
    const live =
        !!status && status.step >= 0 && status.step < 3 && state === 'status';
    return (
        <GuestLayout
            title={target ? 'Order · ' + target.label : translate("Order")}
            description={translate("Order food and drinks from your table or room at ATIERA Hotel & Restaurant.")}
            refresh={live ? 20 : undefined}
        >
            {state === 'unavailable' || !target ? (
                <section className="site-wrap site-panel site-narrow">
                    <p className="site-eyebrow">{translate("Order")}</p>
                    <h1>
                        {props.paused
                            ? translate("Ordering is paused")
                            : translate("This QR code is not valid")}
                    </h1>
                    <p className="site-muted">
                        {props.paused
                            ? translate("Ordering by QR code is turned off right now. Please call our staff or the front desk.")
                            : translate("The code may be old or damaged. Please ask our staff for help, or call the front desk.")}
                    </p>
                </section>
            ) : state === 'status' && mine && status ? (
                <section className="site-wrap site-panel site-narrow site-qr-status">
                    <p className="site-eyebrow">
                        {target.label}  {translate("·")} {target.outlet_name}
                    </p>
                    <h1>{status.label}</h1>
                    <div className="site-ticket">
                        <span>{translate("Your order")}</span>
                        <strong>{mine.ref_no}</strong>
                        <small>{translate("Sent")} {mine.sent_text}</small>
                    </div>
                    {status.step >= 0 ? (
                        <ol
                            className="site-qr-progress"
                            aria-label={translate("Order progress")}
                        >
                            {props.steps.map((name, i) => (
                                <li
                                    key={name}
                                    className={
                                        i < status.step
                                            ? 'is-done'
                                            : i === status.step
                                              ? 'is-now'
                                              : ''
                                    }
                                    aria-current={
                                        i === status.step ? 'step' : undefined
                                    }
                                >
                                    {name}
                                </li>
                            ))}
                        </ol>
                    ) : (
                        mine.reject_reason && (
                            <p className="site-qr-reason">
                                <strong>{translate("From the restaurant:")}</strong>{' '}
                                {mine.reject_reason}
                            </p>
                        )
                    )}
                    <ul className="site-qr-lines">
                        {status.lines.map((l, i) => (
                            <li key={i} className={l.void ? 'is-void' : ''}>
                                <span className="site-qr-line-dish">
                                    {l.photo && (
                                        <img
                                            src={l.photo}
                                            alt=""
                                            loading="lazy"
                                        />
                                    )}
                                    <span>
                                        <b>{l.qty}×</b> {l.name}
                                        {l.notes && (
                                            <>
                                                <br />
                                                <small className="site-muted">
                                                    {l.notes}
                                                </small>
                                            </>
                                        )}
                                        {l.void && (
                                            <>
                                                <br />
                                                <small className="site-muted">
                                                    {translate("Not available, removed by the restaurant")}</small>
                                            </>
                                        )}
                                    </span>
                                </span>
                                <span>{l.total_text}</span>
                            </li>
                        ))}
                    </ul>
                    <p className="site-muted site-small">
                        {props.type === 'Room service'
                            ? translate("Charged to your room bill; you settle it at check-out.")
                            : translate("Pay your server when you are done.")}{' '}
                        {translate("Prices include VAT")}{props.scPercent
                            ? translate("; a :value1% service charge for our staff is added to the bill", { value1: props.scPercent })
                            : ''}
                        . {live ? translate("This page updates by itself.") : ''}
                    </p>
                    <div className="site-actions">
                        <a
                            className="ui-button ui-button-primary site-btn"
                            href={order({ k: qrKey })}
                        >
                            {translate("Order more")}</a>
                        {mine.status === 'Pending' && (
                            <form method="post">
                                <input
                                    type="hidden"
                                    name="_token"
                                    value={props.csrf}
                                />
                                <input type="hidden" name="k" value={qrKey} />
                                <input
                                    type="hidden"
                                    name="o"
                                    value={props.token}
                                />
                                <button
                                    className="ui-button ui-button-secondary site-btn"
                                    name="action"
                                    value="cancel"
                                    type="submit"
                                >
                                    {translate("Cancel this order")}</button>
                            </form>
                        )}
                    </div>
                </section>
            ) : state === 'verify' ? (
                <section className="site-wrap site-panel site-narrow">
                    <p className="site-eyebrow">
                        {translate("In-room dining ·")} {target.label}
                    </p>
                    <h1>{translate("Order to your room")}</h1>
                    <p className="site-muted">
                        {translate("To keep your room bill safe, please enter the last name the room is booked under.")}</p>
                    <form method="post" className="site-form">
                        <input type="hidden" name="_token" value={props.csrf} />
                        <input type="hidden" name="k" value={qrKey} />
                        <input type="hidden" name="action" value="verify" />
                        <label className="site-field">
                            <span>{translate("Last name")}</span>
                            <input
                                name="last_name"
                                required
                                maxLength={80}
                                autoComplete="family-name"
                                autoFocus
                            />
                        </label>
                        <button
                            className="ui-button ui-button-primary site-btn site-btn-wide"
                            type="submit"
                        >
                            {translate("Continue to the menu")}</button>
                    </form>
                </section>
            ) : (
                <Menu {...props} target={target} />
            )}
        </GuestLayout>
    );
}

function Menu(props: Props & { target: NonNullable<Props['target']> }) {
    const { target, type, scRate, scPercent, maxQty } = props;
    const [qty, setQty] = useState<Record<string, number>>({});
    const items = props.menu.flatMap((c) => c.items);
    const count = items.reduce((n, i) => n + (qty[i.id] ?? 0), 0);
    const sum =
        Math.round(
            items.reduce((n, i) => n + (qty[i.id] ?? 0) * i.price, 0) * 100,
        ) / 100;
    const total = sum + Math.round(sum * scRate * 100) / 100;
    const set = (id: string, value: number) =>
        setQty({
            ...qty,
            [id]: Math.max(
                0,
                Math.min(maxQty, Number.isFinite(value) ? value : 0),
            ),
        });
    const [sending, setSending] = useState(false);

    return (
        <section className="site-wrap site-qr">
            <div className="site-qr-head">
                <p className="site-eyebrow">
                    {type === 'Room service'
                        ? translate("In-room dining")
                        : translate("Order from your table")}{' '}
                    {translate("·")} {target.label}
                </p>
                <h1>{target.outlet_name}</h1>
                <p className="site-muted">
                    {props.hours}
                    {!props.open && (
                        <>
                            {' '}
                            {translate("·")} <strong>{translate("closed right now")}</strong>
                        </>
                    )}
                </p>
            </div>
            {props.recent.length > 0 && (
                <div className="site-qr-mine">
                    <span className="site-muted site-small">{translate("Your orders:")}</span>{' '}
                    {props.recent.map((r) => (
                        <a
                            key={r.token}
                            className={`site-chip site-chip-${r.tone}`}
                            href={order({ k: props.qrKey, o: r.token })}
                        >
                            {r.ref_no}  {translate("·")} {r.label}
                        </a>
                    ))}
                </div>
            )}
            {!props.open ? (
                <p className="site-empty">
                    {translate("We are not taking orders here right now. Please come back during opening hours or ask our staff.")}</p>
            ) : props.menu.length === 0 ? (
                <p className="site-empty">
                    {translate("The menu is not available right now. Please ask our staff.")}</p>
            ) : (
                <form
                    method="post"
                    className="site-qr-form"
                    onSubmit={() => setSending(true)}
                >
                    <input type="hidden" name="_token" value={props.csrf} />
                    <input type="hidden" name="k" value={props.qrKey} />
                    <input type="hidden" name="action" value="order" />
                    <label className="site-honey" aria-hidden="true">
                        {translate("Leave empty")}{' '}
                        <input
                            name="website"
                            tabIndex={-1}
                            autoComplete="off"
                        />
                    </label>
                    <nav className="site-qr-cats" aria-label={translate("Menu sections")}>
                        {props.menu.map((c, i) => (
                            <a key={c.category} href={`#cat-${i}`}>
                                {c.category}
                            </a>
                        ))}
                    </nav>
                    {props.menu.map((c, ci) => (
                        <div key={c.category}>
                            <h2 className="site-qr-cat" id={`cat-${ci}`}>
                                {c.category}
                            </h2>
                            <ul className="site-qr-items">
                                {c.items.map((item) => {
                                    const n = qty[item.id] ?? 0;
                                    return (
                                        <li
                                            key={item.id}
                                            className={
                                                'site-qr-item' +
                                                (item.photo
                                                    ? ' has-photo'
                                                    : '') +
                                                (n > 0 ? ' is-picked' : '')
                                            }
                                        >
                                            {item.photo && (
                                                <img
                                                    className="site-qr-photo"
                                                    src={item.photo}
                                                    alt={item.name}
                                                    loading="lazy"
                                                />
                                            )}
                                            <div className="site-qr-item-text">
                                                <strong>{item.name}</strong>
                                                {item.description && (
                                                    <small className="site-muted">
                                                        {item.description}
                                                    </small>
                                                )}
                                                <span className="site-qr-price">
                                                    {item.price_text}
                                                </span>
                                                <details className="site-qr-note">
                                                    <summary>
                                                        {translate("Add a note")}</summary>
                                                    <input
                                                        name={`notes[${item.id}]`}
                                                        maxLength={255}
                                                        placeholder={translate("No onions, less ice…")}
                                                        aria-label={translate("Note for :value1", { value1: item.name })}
                                                    />
                                                </details>
                                            </div>
                                            <div className="site-qty">
                                                <button
                                                    type="button"
                                                    aria-label={translate("One less :value1", { value1: item.name })}
                                                    onClick={() =>
                                                        set(item.id, n - 1)
                                                    }
                                                >
                                                    −
                                                </button>
                                                <input
                                                    type="number"
                                                    name={`qty[${item.id}]`}
                                                    value={n}
                                                    min={0}
                                                    max={maxQty}
                                                    inputMode="numeric"
                                                    aria-label={translate("How many :value1", { value1: item.name })}
                                                    onChange={(e) =>
                                                        set(
                                                            item.id,
                                                            parseInt(
                                                                e.target.value,
                                                                10,
                                                            ),
                                                        )
                                                    }
                                                />
                                                <button
                                                    type="button"
                                                    aria-label={translate("One more :value1", { value1: item.name })}
                                                    onClick={() =>
                                                        set(item.id, n + 1)
                                                    }
                                                >
                                                    +
                                                </button>
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        </div>
                    ))}
                    <div className="site-panel site-qr-details">
                        {type === 'Dine-in' && (
                            <label className="site-field">
                                <span>{translate("Your name (optional)")}</span>
                                <input
                                    name="guest_name"
                                    maxLength={120}
                                    autoComplete="given-name"
                                />
                            </label>
                        )}
                        <label className="site-field">
                            <span>{translate("Anything else? (optional)")}</span>
                            <input
                                name="note"
                                maxLength={255}
                                placeholder={
                                    type === 'Room service'
                                        ? translate("Extra cutlery, deliver after 8 PM…")
                                        : translate("Bring the drinks first…")
                                }
                            />
                        </label>
                        <p className="site-muted site-small">
                            {translate("Prices include VAT")}{scPercent
                                ? translate(", and a :value1% service charge for our staff is added", { value1: scPercent })
                                : ''}
                            .{' '}
                            {type === 'Room service'
                                ? translate("Your order is charged to your room bill.")
                                : translate("You pay your server at the end.")}{' '}
                            {translate("Our staff confirms your order before the kitchen starts.")}</p>
                    </div>
                    <div className="site-qr-bar">
                        <span>
                            <b>{count}</b>  {translate("item(s) ·")} <b>{money(total)}</b>
                        </span>
                        <button
                            className="ui-button ui-button-primary site-btn"
                            type="submit"
                            disabled={count === 0 || sending}
                        >
                            {translate("Send order")}</button>
                    </div>
                </form>
            )}
        </section>
    );
}
