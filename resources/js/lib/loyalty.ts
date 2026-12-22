import { t as translate, tk } from '@/lib/i18n';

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
