import { router } from '@inertiajs/react';
import { Field } from '@/components/erp';
import { Input } from '@/components/ui/input';
import { date } from '@/lib/format';
import { formText } from '@/lib/form-post';
import { t as translate } from '@/lib/i18n';
import { loyaltyWord } from '@/lib/loyalty';
import { base } from './types';

const months = Array.from({ length: 12 }, (_, index) => index + 1);
const days = Array.from({ length: 31 }, (_, index) => index + 1);
const monthName = (month: number) =>
    date(`2024-${String(month).padStart(2, '0')}-01`).split(' ')[0];
export const birthdayText = (month: number | null, day: number | null) =>
    month && day ? `${monthName(month)} ${day}` : '—';

export function LevelBadge({ level }: { level: string }) {
    const tone =
        level === 'Gold' ? 'warning' : level === 'Silver' ? 'info' : 'neutral';
    return (
        <span className={`hr-badge hr-badge-${tone}`}>
            {loyaltyWord(level)}
        </span>
    );
}

export function BirthdayFields({
    month,
    day,
    onMonth,
    onDay,
}: {
    month: string;
    day: string;
    onMonth: (value: string) => void;
    onDay: (value: string) => void;
}) {
    return (
        <div className="grid grid-cols-2 gap-3">
            <Field label={translate('Birthday month (optional)')}>
                <select
                    className="hr-input"
                    value={month}
                    onChange={(event) => onMonth(event.target.value)}
                >
                    <option value="">—</option>
                    {months.map((value) => (
                        <option key={value} value={value}>
                            {monthName(value)}
                        </option>
                    ))}
                </select>
            </Field>
            <Field label={translate('Birthday day')}>
                <select
                    className="hr-input"
                    value={day}
                    onChange={(event) => onDay(event.target.value)}
                >
                    <option value="">—</option>
                    {days.map((value) => (
                        <option key={value} value={value}>
                            {value}
                        </option>
                    ))}
                </select>
            </Field>
        </div>
    );
}

export function SearchForm({
    search,
    tab,
    label,
    placeholder,
}: {
    search: string;
    tab: string;
    label: string;
    placeholder: string;
}) {
    return (
        <form
            className="flex max-w-lg gap-2"
            onSubmit={(event) => {
                event.preventDefault();
                const q = formText(new FormData(event.currentTarget), 'q');
                router.get(base, q ? { tab, q } : { tab });
            }}
        >
            <Input
                key={search}
                type="search"
                name="q"
                aria-label={label}
                placeholder={placeholder}
                defaultValue={search}
                maxLength={80}
            />
            <button type="submit" className="ui-button ui-button-primary">
                {translate('Search')}
            </button>
        </form>
    );
}
