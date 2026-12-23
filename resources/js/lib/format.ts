// Number and date formats the legacy pages used (hr_money, hr_date, log_qty, number_format), in the chosen language:
// en-PH or fil-PH (resources/js/lib/i18n.ts). The layout stays the same in both ("Mar 5, 2026" in English, with
// Filipino month names: "Ene 5, 2026"), so tables line up whichever language a person picks.
import { intlLocale } from '@/lib/i18n';

export type Amount = number | string | null | undefined;

const cache = new Map<string, Intl.NumberFormat>();
function numbers(kind: 'currency' | 'quantity' | 'integer'): Intl.NumberFormat {
    const locale = intlLocale();
    const key = locale + kind;
    let format = cache.get(key);
    if (!format) {
        format = new Intl.NumberFormat(
            locale,
            kind === 'currency'
                ? { style: 'currency', currency: 'PHP' }
                : { maximumFractionDigits: kind === 'quantity' ? 3 : 0 },
        );
        cache.set(key, format);
    }
    return format;
}

const monthNames = new Map<string, string[]>();
function months(): string[] {
    const locale = intlLocale();
    let names = monthNames.get(locale);
    if (!names) {
        const format = new Intl.DateTimeFormat(locale, {
            month: 'short',
            timeZone: 'UTC',
        });
        names = Array.from({ length: 12 }, (_, month) =>
            format.format(Date.UTC(2026, month, 15)).replace('.', ''),
        );
        monthNames.set(locale, names);
    }
    return names;
}

/** Nothing owed is "₱0.00", never "-₱0.00". */
export const money = (amount: Amount) =>
    numbers('currency')
        .format(Number(amount ?? 0))
        .replace(/^-(?=[^1-9]*$)/, '');
export const qty = (amount: Amount) =>
    numbers('quantity').format(Number(amount ?? 0));
export const whole = (amount: Amount) =>
    numbers('integer').format(Number(amount ?? 0));

/** hr_date(): "Mar 5, 2026", or "—" when empty. Reads the date part as written, with no time zone shift. */
export function date(value: string | null | undefined): string {
    const match = value?.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!match || match[1] === '0000') {
        return '—';
    }
    return months()[Number(match[2]) - 1] + ' ' + Number(match[3]) + ', ' + match[1];
}

/** "December 2026" for "2026-12". */
export const monthYear = (month: string) =>
    new Intl.DateTimeFormat(intlLocale(), {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(Date.parse(`${month}-01T00:00:00Z`));

/** A stay or period: "Dec 23 → Dec 25, 2026", with both years only when they differ. */
export function dateRange(from: string, to: string): string {
    const start = date(from);
    return `${from.slice(0, 4) === to.slice(0, 4) ? start.split(',')[0] : start} → ${date(to)}`;
}

/** hr_date($value, 'M j, Y g:i A') */
export function dateTime(value: string | null | undefined): string {
    const match = value?.match(/^(\d{4}-\d{2}-\d{2})[ T](\d{2}):(\d{2})/);
    if (!match) {
        return date(value);
    }
    const hour = Number(match[2]);
    return date(match[1]) + ' ' + ((hour % 12) || 12) + ':' + match[3] + ' ' + (hour < 12 ? 'AM' : 'PM');
}

export const today = () => {
    const now = new Date();
    return now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
};
