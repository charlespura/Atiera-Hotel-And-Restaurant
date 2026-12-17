import { Languages } from 'lucide-react';
import { currentLocale, LOCALES, t } from '@/lib/i18n';
import { switchLocale } from '@/lib/locale-switch';

/**
 * A small English / Filipino switch for the pages people see before signing in (sign-in, careers, booking, kiosk).
 * Signed-in staff use the Language row in the account menu (components/shell/account-menu.tsx).
 */
export function LanguageToggle({ className = '' }: { className?: string }) {
    const locale = currentLocale();

    return (
        <div
            className={`language-toggle ${className}`}
            role="group"
            aria-label={t('Language')}
        >
            <Languages aria-hidden="true" className="language-toggle-icon" />
            {LOCALES.map((option) => (
                <button
                    key={option.code}
                    type="button"
                    lang={option.code}
                    className="language-toggle-option"
                    aria-pressed={locale === option.code}
                    title={option.label}
                    onClick={() => {
                        if (locale !== option.code) {
                            switchLocale(option.code);
                        }
                    }}
                >
                    {option.short}
                </button>
            ))}
        </div>
    );
}
