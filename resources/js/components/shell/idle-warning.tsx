import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { Ref } from 'react';
import { idleLimitMs, idlePhase, pingDue } from '@/lib/idle-timer';
import { t } from '@/lib/i18n';

/*
 * "Still there?": one minute before the session timeout (Settings → Session timeout, 15 minutes by default), a box
 * offers "Stay signed in" so nobody loses a half-filled form to a sudden sign-out. With no answer, the browser signs
 * out (a POST to /logout.php with timeout, which keeps "Remember me", like the server's own timeout).
 *
 * Activity is a key, click, touch or scroll in any ATIERA tab (tabs share it through localStorage), and every Inertia
 * visit, since each one also reaches the server's timer. That last part keeps pages that refresh themselves (the
 * kitchen display, System health) open, as the server already does. While someone types without loading a page, a
 * keepalive ping (POST shared/user/keepalive.php) moves the server's timer; see lib/idle-timer.ts. The old app did
 * the same in assets/js/sidebar.js; the box uses its .hr-idle-warning style (public/assets/css/components.css).
 */

const ACTIVITY_KEY = 'atiera:lastActivity';
const PING_KEY = 'atiera:lastPing';
const KEEPALIVE_URL = '/shared/user/keepalive.php';
const EVENTS = [
    'pointerdown',
    'pointermove',
    'keydown',
    'scroll',
    'touchstart',
];

function shared(key: string): number {
    try {
        return Number(window.localStorage.getItem(key) ?? 0) || 0;
    } catch {
        return 0; // private mode: this tab only
    }
}

function share(key: string, value: number): void {
    try {
        window.localStorage.setItem(key, String(value));
    } catch {
        // private mode: this tab only
    }
}

function xsrf(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
}

/** The form token from <meta name="csrf-token">; none while the page is rendered on the server. */
function csrfToken(): string {
    if (typeof document === 'undefined') {
        return '';
    }
    return (
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? ''
    );
}

export function IdleWarning({ idleSeconds }: { idleSeconds: number }) {
    const [seconds, setSeconds] = useState<number | null>(null);
    const limit = useRef(idleLimitMs(idleSeconds, 15 * 60 * 1000));
    const lastLocal = useRef(Date.now());
    const lastPing = useRef(Date.now());
    const signingOut = useRef(false);
    const timeoutForm = useRef<HTMLFormElement>(null);
    const stayButton = useRef<HTMLButtonElement>(null);

    // A changed setting reaches open pages on their next visit.
    useEffect(() => {
        limit.current = idleLimitMs(idleSeconds, limit.current);
    }, [idleSeconds]);

    useEffect(() => {
        const lastActivity = () =>
            Math.max(lastLocal.current, shared(ACTIVITY_KEY));
        const lastPingAt = () => Math.max(lastPing.current, shared(PING_KEY));
        const serverReset = () => {
            const now = Date.now();
            lastPing.current = now;
            share(PING_KEY, now);
            lastLocal.current = now;
            share(ACTIVITY_KEY, now);
        };
        const ping = async () => {
            lastPing.current = Date.now();
            share(PING_KEY, lastPing.current);
            try {
                const response = await fetch(KEEPALIVE_URL, {
                    method: 'POST',
                    credentials: 'same-origin',
                    redirect: 'manual',
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/json',
                        'X-XSRF-TOKEN': xsrf(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                // The session already ended (signed out elsewhere, or the server's timer ran out): show sign-in.
                if (
                    response.type === 'opaqueredirect' ||
                    [401, 403, 419].includes(response.status)
                ) {
                    window.location.reload();
                    return;
                }
                if (response.ok) {
                    const body = (await response.json()) as {
                        idle_seconds?: number;
                    };
                    limit.current = idleLimitMs(
                        body.idle_seconds,
                        limit.current,
                    );
                }
            } catch {
                // Offline: the next activity tries again.
            }
        };
        const markActive = (force: boolean) => {
            const now = Date.now();
            if (!force && now - lastLocal.current < 1000) {
                return;
            }
            lastLocal.current = now;
            share(ACTIVITY_KEY, now);
            setSeconds(null);
            if (force || pingDue(now, now, lastPingAt(), limit.current)) {
                void ping();
            }
        };
        const onActivity = () => markActive(false);
        const onStay = () => markActive(true);

        // Loading this page reset the server's timer.
        serverReset();
        EVENTS.forEach((name) =>
            document.addEventListener(name, onActivity, { passive: true }),
        );
        window.addEventListener('atiera:idle-stay', onStay);
        // A page refreshing itself is not activity, for the server either (EnsureSessionIsValid).
        const stopSuccess = router.on('finish', ({ detail: { visit } }) => {
            if (visit.completed && !visit.headers['X-Background-Refresh']) {
                serverReset();
            }
        });

        const timer = window.setInterval(() => {
            const now = Date.now();
            const last = lastActivity();
            const state = idlePhase(now - last, limit.current);
            if (state.phase === 'expired') {
                if (!signingOut.current) {
                    signingOut.current = true;
                    // If the sign-out did not leave this page (offline), try again.
                    window.setTimeout(() => {
                        signingOut.current = false;
                    }, 10000);
                    timeoutForm.current?.submit();
                }
                return;
            }
            setSeconds(state.phase === 'warning' ? state.seconds : null);
            if (pingDue(now, last, lastPingAt(), limit.current)) {
                void ping();
            }
        }, 1000);

        return () => {
            EVENTS.forEach((name) =>
                document.removeEventListener(name, onActivity),
            );
            window.removeEventListener('atiera:idle-stay', onStay);
            stopSuccess();
            window.clearInterval(timer);
        };
    }, []);

    const showing = seconds !== null;
    useEffect(() => {
        if (showing) {
            stayButton.current?.focus({ preventScroll: true });
        }
    }, [showing]);

    const token = csrfToken();
    const minutes = Math.round(limit.current / 60000);

    return (
        <>
            <form ref={timeoutForm} method="post" action="/logout.php" hidden>
                <input type="hidden" name="_token" value={token} />
                <input type="hidden" name="timeout" value={minutes} />
            </form>
            {showing && (
                <IdleWarningBox
                    seconds={seconds}
                    token={token}
                    stayRef={stayButton}
                    onStay={() =>
                        window.dispatchEvent(new Event('atiera:idle-stay'))
                    }
                />
            )}
        </>
    );
}

/** The box itself: "Still there?", the countdown, "Stay signed in" and "Sign out now". */
export function IdleWarningBox({
    seconds,
    token,
    onStay,
    stayRef,
}: {
    seconds: number;
    token: string;
    onStay: () => void;
    stayRef?: Ref<HTMLButtonElement>;
}) {
    return (
        <div
            className="hr-idle-warning"
            role="alertdialog"
            aria-labelledby="hr-idle-title"
            aria-describedby="hr-idle-text"
        >
            <p>
                <strong id="hr-idle-title">{t('Still there?')}</strong>{' '}
                <span id="hr-idle-text">
                    {t(
                        'For your security you will be signed out in :seconds seconds.',
                        { seconds },
                    )}
                </span>
            </p>
            <div>
                <button
                    ref={stayRef}
                    type="button"
                    className="ui-button ui-button-primary"
                    onClick={onStay}
                >
                    {t('Stay signed in')}
                </button>
                <form method="post" action="/logout.php">
                    <input type="hidden" name="_token" value={token} />
                    <button
                        type="submit"
                        className="ui-button ui-button-secondary"
                    >
                        {t('Sign out now')}
                    </button>
                </form>
            </div>
        </div>
    );
}
