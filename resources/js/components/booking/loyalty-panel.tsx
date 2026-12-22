import { t as translate } from '@/lib/i18n';
import { loyaltyWord } from '@/lib/loyalty';
import { date, money, whole } from '@/lib/format';

/** App\Core1\Booking\GuestLoyalty::panel(). */
export type GuestLoyalty = {
    enabled: boolean;
    rules: {
        pesos: number;
        value: number;
        min: number;
        percent: number;
        months: number;
    };
    member: {
        member_no: string;
        active: boolean;
        level: string;
        points: number;
        worth: number;
        next_level: { level: string; pesos: number } | null;
        has_birthday: boolean;
        use_by: string | null;
        history: {
            id: number;
            kind: string;
            points: number;
            at: string;
            description: string | null;
        }[];
    } | null;
};

const months = Array.from({ length: 12 }, (_, index) => index + 1);
const days = Array.from({ length: 31 }, (_, index) => index + 1);
const monthName = (month: number) =>
    date(`2024-${String(month).padStart(2, '0')}-01`).split(' ')[0];

function Birthday({ required = false }: { required?: boolean }) {
    return (
        <div className="site-row">
            <label className="site-field">
                <span>
                    {required
                        ? translate('Birthday month')
                        : translate('Birthday month (optional)')}
                </span>
                <select name="birth_month" required={required} defaultValue="">
                    <option value="">—</option>
                    {months.map((month) => (
                        <option key={month} value={month}>
                            {monthName(month)}
                        </option>
                    ))}
                </select>
            </label>
            <label className="site-field">
                <span>{translate('Birthday day')}</span>
                <select name="birth_day" required={required} defaultValue="">
                    <option value="">—</option>
                    {days.map((day) => (
                        <option key={day} value={day}>
                            {day}
                        </option>
                    ))}
                </select>
            </label>
        </div>
    );
}

const Hidden = ({ csrf, action }: { csrf: string; action: string }) => (
    <>
        <input type="hidden" name="_token" value={csrf} />
        <input type="hidden" name="action" value={action} />
    </>
);

function Rules({ rules }: { rules: GuestLoyalty['rules'] }) {
    return (
        <ul className="site-muted site-small">
            <li>
                {translate(
                    'You earn 1 point for every :pesos you pay for your stay and at the restaurant, without the service charge.',
                    { pesos: money(rules.pesos) },
                )}
            </li>
            <li>
                {translate(
                    'Each point takes :value off a bill. Use :min points or more, for up to :percent% of the bill.',
                    {
                        value: money(rules.value),
                        min: whole(rules.min),
                        percent: rules.percent,
                    },
                )}
            </li>
            <li>
                {translate(
                    'To use points, tell our staff. We email you a code, so nobody else can use them.',
                )}
            </li>
            {rules.months > 0 && (
                <li>
                    {translate(
                        'Points stay yours while you keep earning or using them. They expire after :months months without either, and we email you first.',
                        { months: rules.months },
                    )}
                </li>
            )}
        </ul>
    );
}

/** The loyalty part of the guest's account page: join, or see the points, level and history. */
export default function LoyaltyPanel({
    csrf,
    loyalty,
}: {
    csrf: string;
    loyalty: GuestLoyalty;
}) {
    const { member, rules, enabled } = loyalty;
    if (!member) {
        return (
            <section id="loyalty" className="site-loyalty">
                <h2>{translate('ATIERA Loyalty')}</h2>
                <p className="site-muted">
                    {translate(
                        'Earn points when you stay and dine with us, and use them to pay less next time. Joining is free.',
                    )}
                </p>
                <Rules rules={rules} />
                <form method="post" className="site-form">
                    <Hidden csrf={csrf} action="loyalty-join" />
                    <Birthday />
                    <label className="site-check">
                        <input
                            type="checkbox"
                            name="consent"
                            value="1"
                            required
                        />{' '}
                        <span>
                            {translate(
                                'I agree that ATIERA keeps a record of my points and emails me about them.',
                            )}
                        </span>
                    </label>
                    <p className="site-actions">
                        <button
                            className="ui-button ui-button-primary site-btn"
                            type="submit"
                        >
                            {translate('Join for free')}
                        </button>
                    </p>
                </form>
            </section>
        );
    }
    return (
        <section id="loyalty" className="site-loyalty">
            <h2>{translate('ATIERA Loyalty')}</h2>
            <div className="site-ticket">
                <span>{translate('Your points')}</span>
                <strong>{whole(member.points)}</strong>
                <small>
                    {translate('Worth :amount off a bill', {
                        amount: money(member.worth),
                    })}
                </small>
                {member.use_by && (
                    <small>
                        {translate('Good until :date', {
                            date: date(member.use_by),
                        })}
                    </small>
                )}
                <small>
                    {member.member_no} · {loyaltyWord(member.level)}
                </small>
            </div>
            {member.next_level && enabled && (
                <p className="site-muted site-small">
                    {translate(
                        ':amount more within 12 months to reach :level, where you earn extra points.',
                        {
                            amount: money(member.next_level.pesos),
                            level: loyaltyWord(member.next_level.level),
                        },
                    )}
                </p>
            )}
            {(!enabled || !member.active) && (
                <p className="site-chip site-chip-warn">
                    {enabled
                        ? translate(
                              'Your membership is paused. Please ask the front desk.',
                          )
                        : translate(
                              'The loyalty program is paused. Your points are kept.',
                          )}
                </p>
            )}
            {!member.has_birthday && (
                <form method="post" className="site-form">
                    <Hidden csrf={csrf} action="loyalty-birthday" />
                    <Birthday required />
                    <p>
                        <button
                            className="ui-button ui-button-secondary site-btn"
                            type="submit"
                        >
                            {translate('Save')}
                        </button>
                    </p>
                </form>
            )}
            {member.history.length > 0 ? (
                <ul className="site-points">
                    {member.history.map((entry) => (
                        <li key={entry.id}>
                            <span>
                                <strong>{loyaltyWord(entry.kind)}</strong>
                                <small>
                                    {[date(entry.at), entry.description]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </small>
                            </span>
                            <b>
                                {entry.points > 0 ? '+' : '−'}
                                {whole(Math.abs(entry.points))}
                            </b>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="site-muted">
                    {translate(
                        'No points yet. Use this email when you book, and give it at the restaurant.',
                    )}
                </p>
            )}
            <Rules rules={rules} />
        </section>
    );
}
