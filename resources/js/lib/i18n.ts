/*
 * English / Filipino text for the React pages.
 *
 * Every word on screen is written in English and passed through t(): t('Save'), t('Hello, :name', { name }).
 * The English text is the key. lang/fil.json holds the Filipino for each key, and Laravel's own __() reads the same
 * file, so a word is translated once for both PHP and React. When a key has no Filipino yet, the English shows.
 *
 * The language comes from <html lang> (set by Laravel from the person's saved choice, see app/Http/Middleware/
 * SetLocale.php). Switching language posts to /locale and reloads the page, so t() is a plain function: call it while
 * rendering, never at the top of a module (the words would be read before the Filipino is loaded).
 *
 * Placeholders and plurals work like Laravel's: ':name' (':Name' and ':NAME' change the case of the value), and
 * tc('{0} No requests|{1} :count request|[2,*] :count requests', count) or the short form 'one item|:count items'.
 *
 * A label kept in a constant outside a component is marked with tk('Approved') (it stays English) and translated
 * where it is drawn: t(label). The marker lets the missing-word test (tests/Feature/Translation) find the key.
 */

export type Locale = 'en' | 'fil';
export type Replacements = Record<string, string | number | null | undefined>;

export const LOCALES: { code: Locale; label: string; short: string }[] = [
    { code: 'en', label: 'English', short: 'EN' },
    { code: 'fil', label: 'Filipino', short: 'FIL' },
];

const files = import.meta.glob<{ default: Record<string, string> }>(
    '../../../lang/*.json',
);

let words: Record<string, string> = {};
let active: Locale = 'en';

/** The language of this page: what Laravel wrote in <html lang>, English when there is none (tests, server render). */
export function currentLocale(): Locale {
    if (typeof document === 'undefined') {
        return active;
    }
    return document.documentElement.lang.toLowerCase().startsWith('fil')
        ? 'fil'
        : 'en';
}

/** Loads the words for a language before the first render (resources/js/app.tsx). English needs no file. */
export async function loadTranslations(
    locale: Locale = currentLocale(),
): Promise<void> {
    active = locale;
    const load = files[`../../../lang/${locale}.json`];
    if (locale === 'en' || !load) {
        words = {};
        return;
    }
    try {
        words = (await load()).default;
    } catch {
        words = {}; // the English keys still read well
    }
}

/** For tests: use these words without loading a file. */
export function setTranslationsForTest(
    locale: Locale,
    dictionary: Record<string, string>,
): void {
    active = locale;
    words = dictionary;
}

function capitalise(value: string): string {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

/** Illuminate\Translation\Translator::makeReplacements(): longest names first, so ':names' is not cut by ':name'. */
function replace(line: string, replacements?: Replacements): string {
    if (!replacements) {
        return line;
    }
    const keys = Object.keys(replacements).sort((a, b) => b.length - a.length);
    let out = line;
    for (const key of keys) {
        const value = String(replacements[key] ?? '');
        out = out
            .split(':' + key.toUpperCase())
            .join(value.toUpperCase())
            .split(':' + capitalise(key))
            .join(capitalise(value))
            .split(':' + key)
            .join(value);
    }
    return out;
}

/** The text in the page's language. */
export function t(
    key: string,
    replacements?: Replacements,
    context?: string,
): string {
    const contextual = context ? words[`${context}.${key}`] : undefined;
    return replace(contextual ?? words[key] ?? key, replacements);
}

/** Illuminate\Translation\MessageSelector: '{0} none|{1} one|[2,*] many', or 'one|many'. */
function choose(line: string, count: number): string {
    const parts = line.split('|');
    for (const part of parts) {
        const match = part.match(/^\s*(\{[^}]*\}|\[[^\]]*\])\s*([\s\S]*)$/);
        if (!match) {
            continue;
        }
        const condition = match[1];
        const text = match[2];
        if (condition.startsWith('{')) {
            const values = condition.slice(1, -1).split(',').map(Number);
            if (values.includes(count)) {
                return text;
            }
            continue;
        }
        const [from, to] = condition.slice(1, -1).split(',');
        const low = from.trim() === '*' ? -Infinity : Number(from);
        const high =
            to === undefined || to.trim() === '*' ? Infinity : Number(to);
        if (count >= low && count <= high) {
            return text;
        }
    }
    const plain = parts.map((part) =>
        part.replace(/^\s*(\{[^}]*\}|\[[^\]]*\])\s*/, ''),
    );
    // Laravel's plural rule: English uses the singular for 1, Filipino for 0 and 1.
    const singular =
        active === 'fil' ? count === 0 || count === 1 : count === 1;
    return (singular ? plain[0] : (plain[1] ?? plain[0])) ?? line;
}

/** trans_choice(): the text for a count, with :count filled in. */
export function tc(
    key: string,
    count: number,
    replacements?: Replacements,
): string {
    return replace(choose(words[key] ?? key, count), {
        count,
        ...replacements,
    });
}

/** The BCP 47 tag for Intl formatters: dates, numbers and ₱ amounts follow the chosen language. */
export function intlLocale(): string {
    return currentLocale() === 'fil' ? 'fil-PH' : 'en-PH';
}

/**
 * Marks an English text for translation without translating it yet (for constants outside a component). Returns the
 * text unchanged; pass the value through t() where it is drawn.
 */
export function tk<T extends string>(text: T): T {
    return text;
}
