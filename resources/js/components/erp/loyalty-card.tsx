import { t as translate, tk } from '@/lib/i18n';
import { Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { Field, StatusBadge } from '@/components/erp';
import { Input } from '@/components/ui/input';
import { money, whole } from '@/lib/format';

/** App\Core1\Hotel\LoyaltyMembers::card(). */
export type LoyaltyMember = {
    member_id: string;
    member_no: string;
    guest_id: string;
    guest_name: string;
    status: string;
    level: string;
    balance: number;
    worth: number;
    masked_email: string;
};

const WORDS: Record<string, string> = {
    Member: tk('Member'),
    Silver: tk('Silver'),
    Gold: tk('Gold'),
    Earned: tk('Earned'),
    Used: tk('Used'),
    Returned: tk('Returned'),
    Bonus: tk('Bonus'),
    Adjusted: tk('Adjusted'),
    Expired: tk('Expired'),
    'Front desk': tk('Front desk'),
    Website: tk('Website'),
};
/** A level, a kind of points or where a member joined, in the page's language. */
export const loyaltyWord = (word: string) => translate(WORDS[word] ?? word);

/** A guest's membership in a few lines, on a stay, a restaurant bill and the guest profile. */
export function LoyaltyCard({
    member,
    link = false,
    children,
}: {
    member: LoyaltyMember;
    link?: boolean;
    children?: ReactNode;
}) {
    return (
        <div className="space-y-2">
            <p className="flex flex-wrap items-center gap-2 text-sm">
                <strong>
                    {link ? (
                        <Link
                            className="hr-link"
                            href={`/core1/hotel/loyalty?id=${encodeURIComponent(member.member_id)}`}
                        >
                            {member.guest_name}
                        </Link>
                    ) : (
                        member.guest_name
                    )}
                </strong>
                <span className="hr-muted">
                    {member.member_no}
                    {' · '}
                    {loyaltyWord(member.level)}
                </span>
                {member.status !== 'Active' && (
                    <StatusBadge status={member.status} />
                )}
            </p>
            <p className="text-sm">
                {translate(':points points, worth :amount', {
                    points: whole(member.balance),
                    amount: money(member.worth),
                })}
            </p>
            {children}
        </div>
    );
}

/** What App\Core1\Hotel\LoyaltyCodes says about a stay or bill: points that can be used now, and points on it. */
export type PointsUse = {
    min: number;
    max: number;
    points: number;
    amount: number;
};
export type PendingCode = { points: number; worth: number };

/**
 * Use points on an open stay or bill: choose how many, the member gets a code by email, and staff type the code the
 * guest reads out. `address` takes the code (POST) and gives the points back (DELETE); `address`-code sends it.
 */
export function UsePoints({
    address,
    use,
    pending,
}: {
    address: string;
    use: PointsUse;
    pending: PendingCode | null;
}) {
    const send = useForm({ points: String(pending?.points ?? use.max) });
    const apply = useForm({ code: '' });
    const canUse = use.max > 0;
    const sendCode = (event: FormEvent) => {
        event.preventDefault();
        send.post(`${address}-code`, { preserveScroll: true });
    };
    const applyCode = (event: FormEvent) => {
        event.preventDefault();
        apply.post(address, {
            preserveScroll: true,
            onFinish: () => apply.reset(),
        });
    };
    return (
        <div className="space-y-3">
            {use.points > 0 && (
                <p className="flex flex-wrap items-center gap-2 text-sm">
                    {translate(':points points used: :amount off the bill.', {
                        points: whole(use.points),
                        amount: money(use.amount),
                    })}
                    <button
                        type="button"
                        className="ui-button ui-button-secondary"
                        onClick={() =>
                            router.delete(address, { preserveScroll: true })
                        }
                    >
                        {translate('Take points off')}
                    </button>
                </p>
            )}
            {pending && (
                <form className="space-y-2" onSubmit={applyCode}>
                    <Field
                        label={translate(
                            'Code from the guest’s email for :points points',
                            { points: whole(pending.points) },
                        )}
                        error={apply.errors.code}
                    >
                        <Input
                            required
                            autoComplete="off"
                            inputMode="numeric"
                            pattern="\d{6}"
                            maxLength={6}
                            value={apply.data.code}
                            onChange={(event) =>
                                apply.setData('code', event.target.value)
                            }
                        />
                    </Field>
                    <button
                        type="submit"
                        className="ui-button ui-button-primary"
                        disabled={apply.processing}
                    >
                        {translate('Take :amount off', {
                            amount: money(pending.worth),
                        })}
                    </button>
                </form>
            )}
            {canUse && (
                <form className="space-y-2" onSubmit={sendCode}>
                    <Field
                        label={translate('Points to use (:min to :max)', {
                            min: whole(use.min),
                            max: whole(use.max),
                        })}
                        error={send.errors.points}
                    >
                        <Input
                            required
                            type="number"
                            step={1}
                            min={use.min}
                            max={use.max}
                            value={send.data.points}
                            onChange={(event) =>
                                send.setData('points', event.target.value)
                            }
                        />
                    </Field>
                    <button
                        type="submit"
                        className="ui-button ui-button-secondary"
                        disabled={send.processing}
                    >
                        {pending
                            ? translate('Send a new code')
                            : translate('Email a code to the guest')}
                    </button>
                </form>
            )}
        </div>
    );
}
