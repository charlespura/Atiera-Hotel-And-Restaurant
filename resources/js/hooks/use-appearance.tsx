import { useSyncExternalStore } from 'react';

/*
 * Light/dark the same way as main's public/assets/js/theme.js (HRTheme):
 * - localStorage.theme (and the `theme` cookie for the first paint) holds light, dark or system;
 *   nothing saved = follow the computer.
 * - <html> gets data-theme, .dark and .theme-light/.theme-dark, which theme.css and Tailwind's dark: read.
 * - other tabs follow (storage event), and `themeChanged` fires on window for the Blade chatbot and Live Office.
 */

export type ResolvedAppearance = 'light' | 'dark';
export type Appearance = ResolvedAppearance | 'system';

export type UseAppearanceReturn = {
    readonly appearance: Appearance;
    readonly resolvedAppearance: ResolvedAppearance;
    readonly updateAppearance: (mode: Appearance) => void;
};

const STORAGE_KEY = 'theme';
/** Keys used before (laravel-13's starter kit, older main pages); read once and copied to `theme`. */
const OLD_KEYS = ['appearance', 'app-shell-theme'];

const listeners = new Set<() => void>();
let currentAppearance: Appearance = 'system';
let currentResolved: ResolvedAppearance | null = null;

const isAppearance = (value: unknown): value is Appearance =>
    value === 'light' || value === 'dark' || value === 'system';

const prefersDark = (): boolean =>
    typeof window !== 'undefined' &&
    window.matchMedia('(prefers-color-scheme: dark)').matches;

const readStorage = (key: string): string | null => {
    try {
        return window.localStorage.getItem(key);
    } catch {
        return null;
    }
};

const writeStorage = (key: string, value: string): void => {
    try {
        window.localStorage.setItem(key, value);
    } catch {
        // The theme still works when browser storage is blocked.
    }
};

const setCookie = (name: string, value: string): void => {
    const secure = window.location.protocol === 'https:' ? ';Secure' : '';
    document.cookie = `${name}=${value};path=/;max-age=31536000;SameSite=Lax${secure}`;
};

const persist = (mode: Appearance): void => {
    writeStorage(STORAGE_KEY, mode);
    // Older main pages still read this key.
    writeStorage('app-shell-theme', mode);
    setCookie('theme', mode);
};

const getStoredAppearance = (): Appearance => {
    if (typeof window === 'undefined') {
        return 'system';
    }

    for (const key of [STORAGE_KEY, ...OLD_KEYS]) {
        const value = readStorage(key);

        if (isAppearance(value)) {
            return value;
        }
    }

    return 'system';
};

const isDarkMode = (appearance: Appearance): boolean =>
    appearance === 'dark' || (appearance === 'system' && prefersDark());

const applyTheme = (appearance: Appearance): void => {
    if (typeof document === 'undefined') {
        return;
    }

    const isDark = isDarkMode(appearance);
    const resolved: ResolvedAppearance = isDark ? 'dark' : 'light';

    for (const element of [document.documentElement, document.body]) {
        if (!element) {
            continue;
        }

        element.dataset.theme = resolved;
        element.classList.toggle('dark', isDark);
        element.classList.toggle('theme-dark', isDark);
        element.classList.toggle('theme-light', !isDark);
        element.style.colorScheme = resolved;
    }

    if (currentResolved !== null && currentResolved !== resolved) {
        window.dispatchEvent(
            new CustomEvent('themeChanged', {
                detail: { theme: resolved, source: 'react' },
            }),
        );
    }

    currentResolved = resolved;
};

const subscribe = (callback: () => void) => {
    listeners.add(callback);

    return () => listeners.delete(callback);
};

const notify = (): void => listeners.forEach((listener) => listener());

const setAppearance = (mode: Appearance, save: boolean): void => {
    currentAppearance = mode;

    if (save) {
        persist(mode);
    }

    applyTheme(mode);
    notify();
};

export function initializeTheme(): void {
    if (typeof window === 'undefined') {
        return;
    }

    currentAppearance = getStoredAppearance();

    // Copy an old choice over to `theme`, so nobody loses it.
    if (readStorage(STORAGE_KEY) !== currentAppearance) {
        persist(currentAppearance);
    }

    applyTheme(currentAppearance);

    window
        .matchMedia('(prefers-color-scheme: dark)')
        .addEventListener('change', () => applyTheme(currentAppearance));

    // Another tab changed the theme.
    window.addEventListener('storage', (event) => {
        if (event.key === STORAGE_KEY && isAppearance(event.newValue)) {
            setAppearance(event.newValue, false);
        }
    });
}

export function useAppearance(): UseAppearanceReturn {
    const appearance: Appearance = useSyncExternalStore(
        subscribe,
        () => currentAppearance,
        () => 'system',
    );

    const resolvedAppearance: ResolvedAppearance = isDarkMode(appearance)
        ? 'dark'
        : 'light';

    const updateAppearance = (mode: Appearance): void =>
        setAppearance(mode, true);

    return { appearance, resolvedAppearance, updateAppearance } as const;
}
