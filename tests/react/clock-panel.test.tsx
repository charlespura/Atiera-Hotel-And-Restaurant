import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vitest';
import {
    ClockPanel,
    clockSections,
    type ClockData,
} from '@/components/clock-panel';

// 5:51:33 PM on Thursday, December 17, 2026 in Manila.
const now = new Date('2026-12-17T17:51:33+08:00');

const base: ClockData = {
    now: now.getTime(),
    employee: true,
    shift: null,
    rest_day: false,
    attendance: null,
    holiday: null,
    cutoff: { date: '2026-12-31', pay_date: null },
};

test('shows the time without seconds and in plain words', () => {
    const html = renderToStaticMarkup(
        <ClockPanel now={now} info={base} drift="" />,
    );
    expect(html).toContain('5:51 PM');
    expect(html).not.toContain('5:51:33');
    expect(html).toContain('Thursday, December 17, 2026');
    expect(html).toContain('Philippine time (UTC+8)');
    expect(html).not.toContain('server clock');
});

test('groups the shift and the cut-off, each with an icon, and badges the countdown', () => {
    const html = renderToStaticMarkup(
        <ClockPanel now={now} info={base} drift="" />,
    );
    expect(html.match(/class="clock-panel-section"/g)).toHaveLength(2);
    expect(html.match(/class="clock-panel-icon"/g)).toHaveLength(2);
    expect(html).toContain('No shift today');
    expect(html).toContain('Dec 31');
    expect(html).toContain('hr-badge hr-badge-info">In 14 days</span>');
});

test('the badge turns amber close to the cut-off and red on the day', () => {
    const badge = (date: string) =>
        clockSections(now, { ...base, cutoff: { date, pay_date: null } }).find(
            (s) => s.key === 'cutoff',
        )?.badge;
    expect(badge('2026-12-20')).toEqual({ text: 'In 3 days', tone: 'warning' });
    expect(badge('2026-12-18')).toEqual({ text: 'Tomorrow', tone: 'warning' });
    expect(badge('2026-12-17')).toEqual({ text: 'Today', tone: 'danger' });
});

test('a shift with attendance and a pay day', () => {
    const sections = clockSections(now, {
        ...base,
        shift: {
            name: 'Day',
            start: '2026-12-17T08:00:00+08:00',
            end: '2026-12-17T17:00:00+08:00',
        },
        attendance: {
            clock_in: '2026-12-17T07:55:00+08:00',
            clock_out: null,
        },
        cutoff: { date: '2026-12-31', pay_date: '2027-01-05' },
    });
    expect(sections.map((s) => s.key)).toEqual([
        'shift',
        'attendance',
        'cutoff',
    ]);
    expect(sections[0].value).toBe('Day · 8:00 AM – 5:00 PM');
    expect(sections[0].detail).toBe('Ended 52 min ago');
    expect(sections[1].value).toBe('Clocked in 7:55 AM');
    expect(sections[2].detail).toBe('Pay day Jan 5');
});

test('loading, and a failed load', () => {
    expect(clockSections(now, null)[0].value).toBe('Loading…');
    const html = renderToStaticMarkup(
        <ClockPanel
            now={now}
            info={
                {
                    error: 'Today\u2019s details could not be loaded.',
                } as ClockData
            }
            drift=""
        />,
    );
    expect(html).toContain('could not be loaded.');
    expect(html).not.toContain('clock-panel-section');
});

test('Filipino countdowns preserve dates and user-defined shift names', async () => {
    const { setTranslationsForTest } = await import('@/lib/i18n');
    const words = (await import('../../lang/fil.json')).default;
    setTranslationsForTest('fil', words);
    try {
        const sections = clockSections(now, {
            ...base,
            shift: {
                name: 'Custom Kitchen Shift',
                start: '2026-12-17T18:00:00+08:00',
                end: '2026-12-18T02:00:00+08:00',
            },
        });
        expect(sections[0].value).toContain('Custom Kitchen Shift');
        expect(sections[0].detail).toContain('Magsisimula sa loob ng');
        expect(
            sections.find((section) => section.key === 'cutoff')?.badge?.text,
        ).toBe('Sa loob ng 14 araw');
    } finally {
        setTranslationsForTest('en', {});
    }
});
