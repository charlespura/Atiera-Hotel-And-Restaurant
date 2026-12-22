import { t as translate, tk } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { StatusBadge } from '@/components/erp';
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
