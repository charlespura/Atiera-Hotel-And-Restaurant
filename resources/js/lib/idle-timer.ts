/*
 * The timing behind the "Still there?" box (components/shell/idle-warning.tsx), kept apart so it can be tested.
 *
 * The server signs a person out after the session timeout without activity (EnsureSessionIsValid, minutes from
 * Settings → Session timeout). Its timer only moves when a request reaches it, so while someone types a long form the
 * browser has to tell it with a keepalive ping. A ping is sent once there was activity since the last one and the last
 * one is 4 minutes old (or half the timeout, if that is shorter). That keeps the server's deadline after the browser's,
 * so the box always gets its minute before the server ends the session.
 */

/** The box shows this long before the sign-out. */
export const WARN_MS = 60 * 1000;

/** At most one keepalive ping this often while someone is active. */
export const PING_MS = 4 * 60 * 1000;

/** The setting's limits (LoginSecurity::IDLE_MIN_MINUTES and IDLE_MAX_MINUTES), in seconds. */
const MIN_SECONDS = 5 * 60;
const MAX_SECONDS = 60 * 60;

export type IdlePhase =
    | { phase: 'active' }
    | { phase: 'warning'; seconds: number }
    | { phase: 'expired' };

/** The timeout in milliseconds from the server's idle_seconds, or the fallback when it is missing or out of range. */
export function idleLimitMs(seconds: unknown, fallbackMs: number): number {
    const value = Number(seconds);
    return Number.isFinite(value) &&
        value >= MIN_SECONDS &&
        value <= MAX_SECONDS
        ? value * 1000
        : fallbackMs;
}

/** Where someone stands after `idleMs` without activity, for a timeout of `limitMs`. */
export function idlePhase(idleMs: number, limitMs: number): IdlePhase {
    if (idleMs >= limitMs) {
        return { phase: 'expired' };
    }
    if (idleMs >= limitMs - WARN_MS) {
        return {
            phase: 'warning',
            seconds: Math.ceil((limitMs - idleMs) / 1000),
        };
    }
    return { phase: 'active' };
}

/** True when the server's timer should be moved: there was activity since the last ping, and that ping is old enough. */
export function pingDue(
    now: number,
    lastActivity: number,
    lastPing: number,
    limitMs: number,
): boolean {
    return (
        lastActivity > lastPing &&
        now - lastPing >= Math.min(PING_MS, limitMs / 2)
    );
}
