import { currentLocale, t as translate } from '@/lib/i18n';
import { SidebarIcon } from '@/components/shell/sidebar-icon';

/*
 * The body of the header clock's popover: the time, today's date, then one section each for
 * the shift, attendance, a holiday and the payroll cut-off (include/clock-info.php). Each
 * section has a sidebar icon; the cut-off countdown is a badge. Styles: .clock-panel in
 * public/assets/css/app.css.
 */

export const ZONE = 'Asia/Manila';

export type ClockData = {
    now: number;
    employee: boolean;
    shift: { name: string; start: string; end: string } | null;
    rest_day: boolean;
    attendance: { clock_in: string | null; clock_out: string | null } | null;
    holiday: { name: string; type: string; color: string | null } | null;
    cutoff: { date: string; pay_date: string | null } | null;
    error?: string;
};

export type BadgeTone = 'danger' | 'warning' | 'info';

export type ClockSection = {
    key: string;
    icon: string;
    label: string;
    value: string;
    detail?: string;
    badge?: { text: string; tone: BadgeTone };
};

export const fmt = (date: Date, options: Intl.DateTimeFormatOptions) =>
    new Intl.DateTimeFormat(currentLocale() === 'fil' ? 'fil-PH' : 'en-US', { timeZone: ZONE, ...options }).format(
        date,
    );

export const timeText = (date: Date) =>
    fmt(date, { hour: 'numeric', minute: '2-digit', hour12: true });

export function duration(ms: number): string {
    const minutes = Math.max(1, Math.round(Math.abs(ms) / 60000));
    if (minutes < 60) return `${minutes} min`;
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;
    return rest ? `${hours} h ${rest} min` : `${hours} h`;
}

const day = (ymd: string) => new Date(`${ymd}T00:00:00+08:00`);

function cutoffSection(
    now: Date,
    cutoff: NonNullable<ClockData['cutoff']>,
): ClockSection {
    const today = new Intl.DateTimeFormat('en-US', { timeZone: ZONE,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(now).replace(/(\d+)\/(\d+)\/(\d+)/, '$3-$1-$2');
    const days = Math.round(
        (day(cutoff.date).getTime() - day(today).getTime()) / 86400000,
    );
    const short = (ymd: string) =>
        fmt(day(ymd), { month: 'short', day: 'numeric' });
    return {
        key: 'cutoff',
        icon: 'wallet',
        label: translate("Payroll cut-off"),
        value: short(cutoff.date),
        detail: cutoff.pay_date
            ? translate('Pay day :date', { date: short(cutoff.pay_date) })
            : undefined,
        badge:
            days <= 0
                ? { text: translate("Today"), tone: 'danger' }
                : days === 1
                  ? { text: translate("Tomorrow"), tone: 'warning' }
                  : {
                        text: translate('In :count days', { count: days }),
                        tone: days <= 3 ? 'warning' : 'info',
                    },
    };
}

/** Today's details as popover sections, in the order they are shown. */
export function clockSections(
    now: Date,
    info: ClockData | null,
): ClockSection[] {
    if (info === null)
        return [
            {
                key: 'today',
                icon: 'calendar',
                label: translate("Today"),
                value: translate("Loading…"),
            },
        ];
    const sections: ClockSection[] = [];
    const t = now.getTime();
    if (info.employee && info.shift) {
        const start = new Date(info.shift.start);
        const end = new Date(info.shift.end);
        sections.push({
            key: 'shift',
            icon: 'clock',
            label: translate("Your shift"),
            value: `${info.shift.name} · ${timeText(start)} – ${timeText(end)}`,
            detail:
                t < start.getTime()
                    ? translate('Starts in :duration', { duration: duration(start.getTime() - t) })
                    : t < end.getTime()
                      ? translate('Ends in :duration', { duration: duration(end.getTime() - t) })
                      : translate('Ended :duration ago', { duration: duration(t - end.getTime()) }),
        });
        const att = info.attendance;
        sections.push({
            key: 'attendance',
            icon: 'calendar-check',
            label: translate("Attendance"),
            value: att?.clock_out
                ? translate('Clocked out :time', { time: timeText(new Date(att.clock_out)) })
                : att?.clock_in
                  ? translate('Clocked in :time', { time: timeText(new Date(att.clock_in)) })
                  : translate("Not clocked in"),
            detail: att?.clock_out
                ? att.clock_in
                    ? translate('In at :time', { time: timeText(new Date(att.clock_in)) })
                    : undefined
                : !att?.clock_in && t >= start.getTime()
                  ? translate("Your shift has started")
                  : undefined,
        });
    } else if (info.employee) {
        sections.push({
            key: 'shift',
            icon: 'clock',
            label: translate("Your shift"),
            value: info.rest_day ? translate("Rest day") : translate("No shift today"),
        });
    }
    if (info.holiday)
        sections.push({
            key: 'holiday',
            icon: 'party',
            label: translate("Holiday"),
            value: info.holiday.name,
            detail: info.holiday.type,
        });
    if (info.cutoff) sections.push(cutoffSection(now, info.cutoff));
    if (sections.length === 0 && !info.error)
        sections.push({
            key: 'today',
            icon: 'calendar',
            label: translate("Today"),
            value: translate("Nothing scheduled"),
        });
    return sections;
}

export function ClockPanel({
    now,
    info,
    drift,
}: {
    now: Date;
    info: ClockData | null;
    drift: string;
}) {
    const sections = clockSections(now, info);
    return (
        <>
            <div className="clock-panel-head">
                <p className="clock-panel-time">{timeText(now)}</p>
                <p className="clock-panel-date">
                    {fmt(now, {
                        weekday: 'long',
                        day: 'numeric',
                        month: 'long',
                        year: 'numeric',
                    })}
                </p>
                <p className="clock-panel-zone">{translate("Philippine time (UTC+8)")}</p>
            </div>
            {drift && <p className="clock-panel-drift">{drift}</p>}
            {info?.error && <p className="clock-panel-drift">{info.error}</p>}
            {sections.length > 0 && (
                <ul className="clock-panel-sections" aria-live="polite">
                    {sections.map((section) => (
                        <li key={section.key} className="clock-panel-section">
                            <span className="clock-panel-icon" aria-hidden>
                                <SidebarIcon name={section.icon} />
                            </span>
                            <div className="clock-panel-body">
                                <p className="clock-panel-label">
                                    {section.label}
                                </p>
                                <p className="clock-panel-value">
                                    {section.value}
                                </p>
                                {section.detail && (
                                    <p className="clock-panel-detail">
                                        {section.detail}
                                    </p>
                                )}
                            </div>
                            {section.badge && (
                                <span
                                    className={`clock-panel-badge hr-badge hr-badge-${section.badge.tone}`}
                                >
                                    {section.badge.text}
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}
