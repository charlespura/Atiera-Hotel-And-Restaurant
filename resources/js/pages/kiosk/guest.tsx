import { currentLocale, t } from '@/lib/i18n';
import { switchLocale } from '@/lib/locale-switch';
import { Head } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { screenScope } from '@/lib/screen-scope';
import { words } from '@/components/kiosk/words';
import {
    deviceKey,
    kioskClient,
    type Data,
    type RequestKiosk,
    type Receipt,
    type Search,
    type Room,
    type Stay,
} from '@/components/kiosk/session';
import {
    Home,
    Rooms,
    Food,
    RoomForm,
    Done,
    type Screen,
} from '@/components/kiosk/screens';
import Assistant, { type Message } from '@/components/kiosk/assistant';

type Props = { api: string; logo: string; brand: string };
export default function Guest(props: Props) {
    const [generation, restart] = useState(0);
    return (
        <>
            <Head title={t('ATIÉRA · Self-service')} />
            <div
                className="k-app"
                id="kiosk"
                onContextMenu={(e) => e.preventDefault()}
            >
                <Session
                    key={generation}
                    {...props}
                    renew={() => restart((n) => n + 1)}
                />
            </div>
        </>
    );
}
function Session({ api, logo, brand, renew }: Props & { renew: () => void }) {
    const [data, setData] = useState<Data>();
    const [invalid, setInvalid] = useState(false);
    const language: keyof typeof words = currentLocale();
    const w = words[language];
    const [screen, setScreen] = useState<Screen>('home');
    const [receipt, finish] = useState<Receipt>();
    const [rooms, setRooms] = useState<Search>();
    const [draft, choose] = useState<Stay & Room>();
    const [assistant, show] = useState(false);
    const [messages, setMessages] = useState<Message[]>([]);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [toast, setToast] = useState('');
    useEffect(() => {
        if (!toast) return;
        const timer = window.setTimeout(() => setToast(''), 1400);
        return () => window.clearTimeout(timer);
    }, [toast]);
    const [remaining, count] = useState<number | null>(null);
    const client = useRef<RequestKiosk | null>(null);
    const last = useRef(0);
    const active =
        screen !== 'home' ||
        assistant ||
        messages.length > 0 ||
        !!data?.cart.count;
    useEffect(() => {
        const scope = screenScope();
        const key = deviceKey();
        if (!key) {
            setInvalid(true);
            return;
        }
        const request = kioskClient(api, key, scope.signal);
        client.current = request;
        async function load() {
            const reply = await request('state');
            if (scope.signal.aborted) return;
            if (reply.code === 'kiosk') {
                setInvalid(true);
                return;
            }
            if (
                !reply.ok ||
                !reply.hotel ||
                !reply.kiosk ||
                !reply.menu ||
                !reply.cart ||
                !reply.order_type
            ) {
                setError(reply.error || words.en.offline);
                scope.later(load, 15000);
                return;
            }
            setData({
                hotel: reply.hotel,
                kiosk: reply.kiosk,
                outlet: reply.outlet ?? null,
                menu: reply.menu,
                cart: reply.cart,
                order_type: reply.order_type,
            });
            if (reply.room_draft) choose(reply.room_draft);
            setError('');
        }
        void load();
        const touch = () => {
            last.current = Date.now();
        };
        touch();
        for (const event of ['pointerdown', 'keydown', 'input'])
            scope.listen(document, event, touch, true);
        return () => {
            scope.dispose();
            client.current = null;
        };
    }, [api]);
    async function restart() {
        if (!client.current) return;
        setBusy(true);
        window.speechSynthesis?.cancel();
        const reply = await client.current('reset', {});
        if (reply.code === 'kiosk') {
            setData(undefined);
            setInvalid(true);
            return;
        }
        renew();
    }
    useEffect(() => {
        if (invalid || !data || busy) return;
        const timer = window.setInterval(() => {
            const idle = Date.now() - last.current;
            if (remaining !== null) {
                if (remaining <= 1) void restart();
                else count(remaining - 1);
            } else if (receipt && idle > 45000) void restart();
            else if (active && idle > 75000) count(20);
            else if (!active && idle > 300000) renew();
        }, 1000);
        return () => window.clearInterval(timer);
    }, [remaining, receipt, busy, active, invalid, data, renew]);
    function go(next: Screen) {
        setError('');
        setScreen(next);
    }
    const send: RequestKiosk = async (action, fields) => {
        const request = client.current;
        if (!request) return { ok: false };
        setBusy(true);
        setError('');
        const result = await request(action, fields);
        if (client.current !== request) return { ok: false };
        setBusy(false);
        if (result.code === 'kiosk') setInvalid(true);
        if (result.cart)
            setData(
                (current) =>
                    current && {
                        ...current,
                        cart: result.cart ?? current.cart,
                        order_type: result.order_type ?? current.order_type,
                    },
            );
        if (!result.ok) {
            if (action !== 'ai') setError(result.error || w.offline);
            if (action === 'rooms') setRooms(undefined);
            return result;
        }
        if (result.order || result.request) {
            finish(result.order ?? result.request);
            show(false);
            last.current = Date.now();
        }
        if (result.rooms) setRooms(result.rooms);
        if (
            action === 'cart' &&
            fields &&
            !('note' in fields) &&
            Number(fields.qty) >
                (data?.cart.lines.find((l) => l.menu_item_id === fields.id)
                    ?.qty ?? 0)
        )
            setToast(w.added);
        if (result.events) {
            const ev = result.events;
            if (ev.rooms) setRooms(ev.rooms);
            if (result.room_draft) choose(result.room_draft);
            if (ev.screen === 'room_form' && result.room_draft) go('room_form');
            else if (ev.screen === 'rooms' || ev.screen === 'cart')
                go(ev.screen);
            else if (ev.cart && screen !== 'cart') go('menu');
        }
        return result;
    };
    if (invalid)
        return (
            <div className="k-done">
                <img src={logo} alt="" width={44} height={56} />
                <h2>{w.not_set}</h2>
                <p>{w.not_set_sub}</p>
            </div>
        );
    if (!data)
        return (
            <div className="k-loading">
                <img src={logo} alt="" width={44} height={56} />
                <p>{error || t('Starting…')}</p>
            </div>
        );
    const controls = { data, w, go, busy, send };
    const openAI =
        data.kiosk.enabled && data.kiosk.ai && !assistant
            ? () => show(true)
            : undefined;
    return (
        <>
            <header className="k-top">
                <button
                    className="k-brand"
                    disabled={busy}
                    onClick={() => (receipt ? restart() : go('home'))}
                >
                    <img src={logo} alt="" />
                    <span>
                        <b>ATIÉRA</b>
                        <small>{data.kiosk.name}</small>
                    </span>
                </button>
                {openAI && screen !== 'home' && !receipt && (
                    <button className="k-pill k-pill-ai" onClick={openAI}>
                        <span className="k-orb" />
                        {w.ask_ai}
                    </button>
                )}
                {active && (
                    <button
                        className="k-pill"
                        disabled={busy}
                        onClick={restart}
                    >
                        {w.start_over}
                    </button>
                )}
                <span className="k-lang" role="group" aria-label={t('Language')}>
                    {(['en', 'fil'] as const).map((lang) => (
                        <button
                            key={lang}
                            aria-pressed={language === lang}
                            onClick={() => { if (lang !== language) switchLocale(lang); }}
                        >
                            {lang.toUpperCase()}
                        </button>
                    ))}
                </span>
            </header>
            <div className="k-main">
                <div className="k-screen">
                    {error && (
                        <p className="k-error" role="alert">
                            {error}
                        </p>
                    )}
                    {!data.kiosk.enabled ? (
                        <div className="k-done">
                            <h2>{w.paused}</h2>
                            <p>{w.paused_sub}</p>
                        </div>
                    ) : receipt ? (
                        <Done receipt={receipt} w={w} restart={restart} />
                    ) : screen === 'home' ? (
                        <Home {...controls} openAI={openAI} />
                    ) : screen === 'room_form' && draft ? (
                        <RoomForm {...controls} draft={draft} />
                    ) : screen === 'rooms' ? (
                        <Rooms
                            key={JSON.stringify([
                                rooms?.arrival,
                                rooms?.departure,
                                rooms?.guests,
                            ])}
                            {...controls}
                            results={rooms}
                            choose={(r) => {
                                choose(r);
                                go('room_form');
                            }}
                        />
                    ) : (
                        <Food {...controls} screen={screen} />
                    )}
                </div>
                {assistant && (
                    <Assistant
                        {...controls}
                        messages={messages}
                        append={(m) => setMessages((old) => [...old, m])}
                        brand={brand || logo}
                        language={language}
                        close={() => show(false)}
                    />
                )}
            </div>
            {toast && (
                <div className="k-toast" role="status">
                    {toast}
                </div>
            )}
            {remaining !== null && (
                <div className="k-overlay" role="alertdialog" aria-modal="true">
                    <div className="k-dialog">
                        <h2>{w.still}</h2>
                        <p className="k-muted">{w.still_sub}</p>
                        <div className="k-count">{remaining}</div>
                        <button
                            className="ui-button ui-button-primary ui-button-touch ui-button-touch-large k-btn"
                            onClick={() => {
                                last.current = Date.now();
                                count(null);
                            }}
                        >
                            {w.still_yes}
                        </button>
                    </div>
                </div>
            )}
        </>
    );
}
