import { renderToStaticMarkup } from 'react-dom/server';
import { afterEach, expect, test, vi } from 'vitest';
import { IdleWarningBox } from '@/components/shell/idle-warning';
import { setTranslationsForTest } from '@/lib/i18n';
import { idleLimitMs, idlePhase, pingDue, PING_MS } from '@/lib/idle-timer';
import fil from '../../lang/fil.json';

vi.mock('@inertiajs/react', () => ({ router: { on: vi.fn() } }));

const minute = 60 * 1000;
const fifteen = 15 * minute;

afterEach(() => setTranslationsForTest('en', {}));

test('the box shows one minute before the timeout and counts down', () => {
    expect(idlePhase(13 * minute, fifteen)).toEqual({ phase: 'active' });
    expect(idlePhase(14 * minute, fifteen)).toEqual({
        phase: 'warning',
        seconds: 60,
    });
    expect(idlePhase(14 * minute + 59_500, fifteen)).toEqual({
        phase: 'warning',
        seconds: 1,
    });
    expect(idlePhase(fifteen, fifteen)).toEqual({ phase: 'expired' });
});

test('the timeout follows the setting, within 5 to 60 minutes', () => {
    expect(idleLimitMs(25 * 60, fifteen)).toBe(25 * minute);
    expect(idleLimitMs('600', fifteen)).toBe(10 * minute);
    expect(idleLimitMs(60, fifteen)).toBe(fifteen);
    expect(idleLimitMs(undefined, fifteen)).toBe(fifteen);
    expect(idleLimitMs(2 * 60 * 60, fifteen)).toBe(fifteen);
});

test('a ping is sent only after activity, at most every 4 minutes', () => {
    const lastPing = 1_000_000;
    // No activity since the last ping: nothing to tell the server.
    expect(pingDue(lastPing + 10 * minute, lastPing, lastPing, fifteen)).toBe(
        false,
    );
    // Activity, but the last ping is recent.
    expect(
        pingDue(lastPing + minute, lastPing + minute, lastPing, fifteen),
    ).toBe(false);
    // Activity and a ping 4 minutes old.
    expect(
        pingDue(lastPing + PING_MS, lastPing + minute, lastPing, fifteen),
    ).toBe(true);
    // A 5-minute timeout pings every 2.5 minutes, so the server never runs out first.
    expect(
        pingDue(
            lastPing + 2.5 * minute,
            lastPing + minute,
            lastPing,
            5 * minute,
        ),
    ).toBe(true);
});

test('the box offers Stay signed in and Sign out now', () => {
    const html = renderToStaticMarkup(
        <IdleWarningBox seconds={42} token="abc" onStay={() => {}} />,
    );
    expect(html).toContain('class="hr-idle-warning" role="alertdialog"');
    expect(html).toContain('Still there?');
    expect(html).toContain('signed out in 42 seconds');
    expect(html).toContain('Stay signed in');
    expect(html).toContain('action="/logout.php"');
    expect(html).toContain('name="_token" value="abc"');
    expect(html).toContain('Sign out now');
});

test('the box reads in Filipino', () => {
    setTranslationsForTest('fil', fil as Record<string, string>);
    const html = renderToStaticMarkup(
        <IdleWarningBox seconds={42} token="abc" onStay={() => {}} />,
    );
    expect(html).toContain('Nandiyan ka pa ba?');
    expect(html).toContain('masa-sign out ka sa loob ng 42 segundo');
    expect(html).toContain('Manatiling naka-sign in');
    expect(html).toContain('Mag-sign out na ngayon');
});
