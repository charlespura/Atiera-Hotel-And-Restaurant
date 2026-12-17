<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The two languages the app speaks: English (en) and Filipino (fil).
 *
 * A signed-in person's choice is saved on their account (users.locale, database/migrations/20270110_user_locale.sql).
 * A guest's choice (sign-in, careers, booking and kiosk pages) is kept in the session and in a year-long cookie, so the
 * sign-in page still speaks it after signing out. App\Http\Middleware\SetLocale applies it on every request; the words
 * are in lang/fil.json (shared by __() and the React pages' t()) and lang/fil/*.php.
 */
final class Locale
{
    public const SUPPORTED = ['en', 'fil'];

    public const DEFAULT = 'en';

    public const COOKIE = 'locale';

    /** @phpstan-assert-if-true 'en'|'fil' $locale */
    public static function isSupported(mixed $locale): bool
    {
        return is_string($locale) && in_array($locale, self::SUPPORTED, true);
    }

    /** The language for this request: the account's choice, then this browser's, then English. */
    public static function forRequest(Request $request): string
    {
        $user = $request->user();
        $saved = $user?->getAttribute('locale');
        if (self::isSupported($saved)) {
            return $saved;
        }
        $session = $request->hasSession() ? $request->session()->get(self::COOKIE) : null;
        if (self::isSupported($session)) {
            return $session;
        }
        $cookie = $request->cookie(self::COOKIE);

        return self::isSupported($cookie) ? $cookie : self::DEFAULT;
    }

    /** BCP 47 tag for Intl and number formatting on the server (PDFs, emails). */
    public static function intl(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'fil' ? 'fil-PH' : 'en-PH';
    }
}
