import { useEffect, useRef, useState } from 'react';
import { Icon } from './icon';
import type { Controls } from './screens';
export type Message = { who: 'me' | 'bot' | 'err'; text: string };
export function Messages({ messages }: { messages: Message[] }) {
    return messages.map((m, i) => (
        <div className={'k-msg k-msg-' + m.who} key={i}>
            {m.text}
        </div>
    ));
}
export default function Assistant({
    brand,
    language,
    w,
    data,
    send,
    busy,
    close,
    messages,
    append,
}: Controls & {
    brand: string;
    language: string;
    close: () => void;
    messages: Message[];
    append: (msg: Message) => void;
}) {
    const [input, setInput] = useState('');
    const [speaking, setSpeaking] = useState(false);
    const [listening, setListening] = useState(false);
    const [pending, setPending] = useState(false);
    const rec = useRef<SpeechRecognition | null>(null);
    const log = useRef<HTMLDivElement>(null);
    const retry = useRef(0);
    const Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
    const lang = language === 'fil' ? 'fil-PH' : 'en-PH';
    useEffect(() => {
        if (log.current) log.current.scrollTop = log.current.scrollHeight;
    }, [messages, pending]);
    useEffect(
        () => () => {
            if (rec.current) {
                rec.current.onresult = null;
                rec.current.abort();
                rec.current = null;
            }
            window.speechSynthesis?.cancel();
        },
        [],
    );
    async function ask(raw: string) {
        const text = raw.trim();
        if (!text || busy || pending) return;
        if (retry.current > Date.now()) {
            append({ who: 'err', text: w.offline });
            return;
        }
        setPending(true);
        setInput('');
        append({ who: 'me', text });
        const result = await send('ai', { message: text });
        setPending(false);
        if (!result.ok || !result.reply) {
            retry.current = Date.now() + (result.retry_after ?? 0) * 1000;
            append({ who: 'err', text: result.error || w.offline });
            return;
        }
        append({ who: 'bot', text: result.reply });
        if (speaking && log.current && window.speechSynthesis) {
            speechSynthesis.cancel();
            const u = new SpeechSynthesisUtterance(result.reply);
            u.lang = lang;
            u.rate = 1.02;
            speechSynthesis.speak(u);
        }
    }
    function listen() {
        if (rec.current) {
            rec.current.stop();
            return;
        }
        const voice = new Speech();
        rec.current = voice;
        voice.lang = lang;
        voice.interimResults = true;
        voice.onresult = (e) => {
            const said = Array.from(e.results, (r) => r[0].transcript).join(
                ' ',
            );
            setInput(said);
            if (e.results[e.results.length - 1].isFinal) {
                voice.stop();
                void ask(said);
            }
        };
        const stop = () => {
            setListening(false);
            rec.current = null;
        };
        voice.onend = stop;
        voice.onerror = stop;
        try {
            voice.start();
            setListening(true);
        } catch {
            stop();
        }
    }
    const chips = [
        ...(data.kiosk.takes_food ? [w.chip1, w.chip2, w.chip4] : []),
        ...(data.kiosk.takes_rooms ? [w.chip3] : []),
    ];
    return (
        <aside className="k-ai" aria-label={w.ai_title}>
            <div className="k-ai-head">
                <img
                    className={'k-ai-logo' + (pending ? ' is-busy' : '')}
                    src={brand}
                    alt="ATIÉRA"
                />
                <span>
                    <b>{w.ai_title}</b>
                    <small>{w.ai_sub}</small>
                </span>
                {'speechSynthesis' in window && (
                    <button
                        className={'k-round' + (speaking ? ' is-gold' : '')}
                        aria-pressed={speaking}
                        aria-label={w.ai_voice}
                        onClick={() => {
                            if (speaking) speechSynthesis.cancel();
                            setSpeaking(!speaking);
                        }}
                    >
                        <Icon name="speaker" />
                    </button>
                )}
                <button
                    className="k-round"
                    aria-label={w.close}
                    onClick={close}
                >
                    <Icon name="x" />
                </button>
            </div>
            <div className="k-msgs" role="log" aria-live="polite" ref={log}>
                <div className="k-msg k-msg-bot">{w.ai_hello}</div>
                <Messages messages={messages} />
                {pending && (
                    <div className="k-msg k-msg-bot">
                        <span className="k-typing">
                            <i />
                            <i />
                            <i />
                        </span>
                    </div>
                )}
            </div>
            <div className="k-ai-chips">
                {chips.map((c) => (
                    <button
                        key={c}
                        disabled={busy}
                        className="k-chip"
                        onClick={() => ask(c)}
                    >
                        {c}
                    </button>
                ))}
            </div>
            <form
                className="k-ai-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    void ask(input);
                }}
            >
                {typeof Speech === 'function' && (
                    <button
                        className={'k-round' + (listening ? ' is-live' : '')}
                        type="button"
                        aria-label={w.ai_listen}
                        onClick={listen}
                    >
                        <Icon name="mic" />
                    </button>
                )}
                <input
                    className="k-input"
                    name="message"
                    maxLength={500}
                    autoFocus
                    autoComplete="off"
                    placeholder={w.ai_ph}
                    aria-label={w.ai_ph}
                    value={input}
                    onChange={(e) => setInput(e.target.value)}
                />
                <button
                    className="k-round is-gold"
                    disabled={busy}
                    type="submit"
                    aria-label={w.ai_send}
                >
                    <Icon name="send" />
                </button>
            </form>
        </aside>
    );
}
