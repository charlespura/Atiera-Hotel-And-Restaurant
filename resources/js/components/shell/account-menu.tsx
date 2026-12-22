import { router, usePage } from '@inertiajs/react';
import {
    Bell,
    ChevronDown,
    CircleHelp,
    Languages,
    Lock,
    LogIn,
    LogOut,
    Monitor,
    ScanFace,
    Settings,
    ShieldCheck,
    User,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useAppearance } from '@/hooks/use-appearance';
import type { Appearance } from '@/hooks/use-appearance';
import { currentLocale, LOCALES, t, tk } from '@/lib/i18n';
import { switchLocale } from '@/lib/locale-switch';
import { useDismiss } from './page-title';
import type { ShellData } from './types';

// Labels stay in English here (marked with tk) and go through t() when the menu renders.
const ITEMS: [string, string, string, LucideIcon][] = [
    [
        '/shared/user/profile',
        tk('My Profile'),
        tk('View and edit profile'),
        User,
    ],
    ['/shared/help', tk('Help'), tk('Step-by-step guides'), CircleHelp],
    [
        '/shared/user/change-password',
        tk('Change Password'),
        tk('Update your password'),
        Lock,
    ],
    [
        '/shared/user/security',
        tk('Sign-in & security'),
        tk('2FA, passkeys, devices'),
        ShieldCheck,
    ],
    [
        '/shared/user/privacy',
        tk('Data privacy'),
        tk('Privacy notice and face recognition'),
        ScanFace,
    ],
    [
        '/shared/user/quick-signin',
        tk('Approve a sign-in'),
        tk('Code or QR from another screen'),
        LogIn,
    ],
    [
        '/shared/settings/notification-preferences',
        tk('Notification Pref.'),
        tk('Manage notifications'),
        Bell,
    ],
    [
        '/shared/user/setting',
        tk('Settings'),
        tk('Account preferences'),
        Settings,
    ],
];

const THEMES: [Appearance, string][] = [
    ['light', tk('Light mode')],
    ['dark', tk('Dark mode')],
    ['system', tk('System')],
];

/** main's account button and menu (resources/views/layouts/header.php #profileContainer). */
export function AccountMenu({ account }: { account: ShellData['account'] }) {
    const name = usePage().props.auth.user?.name ?? t('Guest');
    const [open, setOpen] = useState(false);
    const [confirmOut, setConfirmOut] = useState(false);
    const closeConfirm = useCallback(() => setConfirmOut(false), []);
    const close = useCallback(() => setOpen(false), []);
    const box = useRef<HTMLDivElement>(null);
    useDismiss(box, open, close);
    // The frame stays mounted between pages, so a visit closes the menu.
    useEffect(() => router.on('navigate', close), [close]);
    const photo = (className: string) => (
        <img
            src={account.photo}
            alt={t('Profile picture')}
            className={className}
            onError={(event) => {
                event.currentTarget.src = '/picture/placeholder.jpg';
            }}
        />
    );

    return (
        <div className="relative" id="profileContainer" ref={box}>
            <button
                id="userDropdownToggle"
                type="button"
                aria-label={t('Account menu')}
                aria-controls="userDropdown"
                aria-expanded={open}
                className="account-profile-button group flex items-center gap-1 focus:outline-none sm:gap-3"
                onClick={() => setOpen((value) => !value)}
            >
                <div className="relative">
                    {photo(
                        'h-8 w-8 rounded-lg border-2 border-[var(--border)] object-cover shadow-sm sm:h-10 sm:w-10 sm:rounded-xl',
                    )}
                    <span className="absolute right-0 bottom-0 h-2 w-2 rounded-full border-2 border-[var(--surface)] bg-green-500 sm:h-3 sm:w-3" />
                </div>
                <div className="hidden flex-col items-start md:flex">
                    <span className="text-sm font-semibold text-[var(--text)]">
                        {name}
                    </span>
                    <div className="flex items-center gap-2 text-xs">
                        <span className="rounded-full bg-[var(--accent-soft)] px-2 py-0.5 font-medium whitespace-nowrap text-[var(--accent)]">
                            {account.role}
                        </span>
                        <span className="text-[var(--muted)]">•</span>
                        <span className="text-[var(--muted)]">
                            {account.department}
                        </span>
                    </div>
                </div>
                <ChevronDown
                    aria-hidden="true"
                    className="hidden h-4 w-4 text-[var(--muted)] md:block"
                />
            </button>

            <div
                id="userDropdown"
                className="account-menu absolute top-full right-0 z-50 mt-2 w-56 sm:w-64"
                hidden={!open}
            >
                <div className="rounded-lg border border-[var(--border)] bg-white py-1 shadow-2xl sm:rounded-xl sm:py-2">
                    <div className="border-b border-gray-100 px-3 py-2 sm:px-4 sm:py-3 md:hidden">
                        <div className="flex items-center gap-2 sm:gap-3">
                            {photo(
                                'h-8 w-8 rounded-lg border-2 border-[var(--border)] object-cover sm:h-10 sm:w-10',
                            )}
                            <div className="min-w-0">
                                <div className="truncate text-sm font-medium text-[var(--text)] sm:text-base">
                                    {name}
                                </div>
                                <div className="truncate text-[10px] text-gray-500 sm:text-xs">
                                    {account.role} • {account.department}
                                </div>
                            </div>
                        </div>
                    </div>
                    <div className="py-1">
                        {ITEMS.map(([href, label, note, Icon]) => (
                            <a
                                key={href}
                                href={href}
                                className="group flex items-center gap-2 px-3 py-2 text-xs text-[var(--text)] transition-colors sm:gap-3 sm:px-4 sm:py-2.5 sm:text-sm"
                            >
                                <MenuIcon Icon={Icon} />
                                <div className="min-w-0">
                                    <span className="font-medium">
                                        {t(label)}
                                    </span>
                                    <p className="hidden truncate text-[10px] text-gray-400 sm:block sm:text-xs">
                                        {t(note)}
                                    </p>
                                </div>
                            </a>
                        ))}
                        <ThemeSetting />
                        <LanguageSetting />
                    </div>
                    <div className="my-1 border-t border-gray-100" />
                    <button
                        type="button"
                        onClick={() => {
                            close();
                            setConfirmOut(true);
                        }}
                        className="group flex w-full items-center gap-2 px-3 py-2 text-left text-xs text-[var(--danger-text)] transition-colors sm:gap-3 sm:px-4 sm:py-2.5 sm:text-sm"
                    >
                        <div className="flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-lg bg-[var(--danger-bg)] sm:h-8 sm:w-8">
                            <LogOut
                                aria-hidden="true"
                                className="h-3 w-3 sm:h-4 sm:w-4"
                            />
                        </div>
                        <div className="min-w-0">
                            <span className="font-medium">{t('Sign out')}</span>
                            <p className="hidden truncate text-[10px] opacity-80 sm:block sm:text-xs">
                                {t('Sign out of your account')}
                            </p>
                        </div>
                    </button>
                </div>
            </div>
            {confirmOut && <SignOutDialog onClose={closeConfirm} />}
        </div>
    );
}

/** "Sign out?" as a window on the current page. Sign out is a real POST with the form token, so the browser follows the redirect to the sign-in page. */
function SignOutDialog({ onClose }: { onClose: () => void }) {
    const stay = useRef<HTMLButtonElement>(null);
    const [busy, setBusy] = useState(false);
    const token =
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? '';

    useEffect(() => {
        document.documentElement.classList.add('ui-modal-open');
        stay.current?.focus();
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };
        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('keydown', onKey);
            document.documentElement.classList.remove('ui-modal-open');
        };
    }, [onClose]);

    return createPortal(
        <div
            className="ui-modal ui-modal-form"
            role="dialog"
            aria-modal="true"
            aria-labelledby="sign-out-title"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget) {
                    onClose();
                }
            }}
        >
            <form
                className="ui-modal-panel"
                method="post"
                action="/logout.php"
                onSubmit={() => setBusy(true)}
            >
                <input type="hidden" name="_token" value={token} />
                <h2 id="sign-out-title">{t('Sign out?')}</h2>
                <p>
                    {t(
                        'This ends your session on this browser. Anything you have not saved on this page will be lost.',
                    )}
                </p>
                <div className="ui-modal-footer">
                    <button
                        ref={stay}
                        type="button"
                        className="ui-button ui-button-secondary"
                        onClick={onClose}
                    >
                        {t('Cancel')}
                    </button>
                    <button
                        type="submit"
                        className="ui-button ui-button-primary"
                        disabled={busy}
                    >
                        {t('Sign out')}
                    </button>
                </div>
            </form>
        </div>,
        document.body,
    );
}

function MenuIcon({ Icon }: { Icon: LucideIcon }) {
    return (
        <div className="flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-lg bg-[var(--surface-muted)] group-hover:bg-[var(--accent-soft)] sm:h-8 sm:w-8">
            <Icon
                aria-hidden="true"
                className="h-3 w-3 text-[var(--muted)] group-hover:text-[var(--accent)] sm:h-4 sm:w-4"
            />
        </div>
    );
}

/** main's Appearance row: Light, Dark or System (hooks/use-appearance.tsx stores it like main's HRTheme). */
function ThemeSetting() {
    const { appearance, updateAppearance } = useAppearance();
    const [open, setOpen] = useState(false);
    const close = useCallback(() => setOpen(false), []);
    const picker = useRef<HTMLDivElement>(null);
    useDismiss(picker, open, close);
    const current = t(
        THEMES.find(([value]) => value === appearance)?.[1] ?? 'System',
    );

    return (
        <div className="account-theme-setting group flex items-center gap-2 px-3 py-2 text-xs text-[var(--text)] sm:px-4 sm:py-2.5 sm:text-sm">
            <MenuIcon Icon={Monitor} />
            <span className="flex-shrink-0 font-medium whitespace-nowrap">
                {t('Appearance')}
            </span>
            <div className="account-theme-picker ml-auto" ref={picker}>
                <button
                    type="button"
                    className="account-theme-trigger"
                    aria-haspopup="listbox"
                    aria-controls="accountThemeOptions"
                    aria-expanded={open}
                    aria-label={t('Color theme: :theme', { theme: current })}
                    onClick={() => setOpen((value) => !value)}
                >
                    <span>{current}</span>
                    <ChevronDown aria-hidden="true" />
                </button>
                <div
                    className="account-theme-options"
                    id="accountThemeOptions"
                    role="listbox"
                    aria-label={t('Color theme')}
                    hidden={!open}
                >
                    {THEMES.map(([value, label]) => (
                        <button
                            key={value}
                            type="button"
                            className="account-theme-option"
                            role="option"
                            aria-selected={appearance === value}
                            onClick={() => {
                                updateAppearance(value);
                                close();
                            }}
                        >
                            <span>{t(label)}</span>
                            <span
                                className="account-theme-check"
                                aria-hidden="true"
                            >
                                ✓
                            </span>
                        </button>
                    ))}
                </div>
            </div>
        </div>
    );
}

/** Language row: English or Filipino. Saved on the account (POST /locale), then the page loads again in it. */
function LanguageSetting() {
    const locale = currentLocale();
    const [open, setOpen] = useState(false);
    const close = useCallback(() => setOpen(false), []);
    const picker = useRef<HTMLDivElement>(null);
    useDismiss(picker, open, close);
    const current =
        LOCALES.find((option) => option.code === locale)?.label ?? 'English';

    return (
        <div className="account-theme-setting group flex items-center gap-2 px-3 py-2 text-xs text-[var(--text)] sm:px-4 sm:py-2.5 sm:text-sm">
            <MenuIcon Icon={Languages} />
            <span className="flex-shrink-0 font-medium whitespace-nowrap">
                {t('Language')}
            </span>
            <div className="account-theme-picker ml-auto" ref={picker}>
                <button
                    type="button"
                    className="account-theme-trigger"
                    aria-haspopup="listbox"
                    aria-controls="accountLanguageOptions"
                    aria-expanded={open}
                    aria-label={t('Language: :language', { language: current })}
                    onClick={() => setOpen((value) => !value)}
                >
                    <span>{current}</span>
                    <ChevronDown aria-hidden="true" />
                </button>
                <div
                    className="account-theme-options"
                    id="accountLanguageOptions"
                    role="listbox"
                    aria-label={t('Language')}
                    hidden={!open}
                >
                    {LOCALES.map((option) => (
                        <button
                            key={option.code}
                            type="button"
                            lang={option.code}
                            className="account-theme-option"
                            role="option"
                            aria-selected={locale === option.code}
                            onClick={() => {
                                close();
                                if (locale !== option.code) {
                                    switchLocale(option.code);
                                }
                            }}
                        >
                            <span>{option.label}</span>
                            <span
                                className="account-theme-check"
                                aria-hidden="true"
                            >
                                ✓
                            </span>
                        </button>
                    ))}
                </div>
            </div>
        </div>
    );
}
