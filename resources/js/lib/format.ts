// Number and date formats the legacy pages used (hr_money, hr_date, log_qty, number_format).
export type Amount = number | string | null | undefined;

const currency = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
const quantity = new Intl.NumberFormat('en-US', { maximumFractionDigits: 3 });
const integer = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });
const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

export const money = (amount: Amount) => currency.format(Number(amount ?? 0));
export const qty = (amount: Amount) => quantity.format(Number(amount ?? 0));
export const whole = (amount: Amount) => integer.format(Number(amount ?? 0));

/** hr_date(): "Mar 5, 2026", or "—" when empty. Reads the date part as written, with no time zone shift. */
export function date(value: string | null | undefined): string {
    const match = value?.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!match || match[1] === '0000') {
        return '—';
    }
    return months[Number(match[2]) - 1] + ' ' + Number(match[3]) + ', ' + match[1];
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
