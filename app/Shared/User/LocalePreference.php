<?php

namespace App\Shared\User;

use App\Support\Db;
use App\Support\Locale;

/** Saves a person's language (English or Filipino) on their account. */
final class LocalePreference
{
    /** False when this database has no users.locale column yet (20270110_user_locale.sql not applied). */
    public function save(string $userId, string $locale): bool
    {
        if (! Locale::isSupported($locale)) {
            return false;
        }
        try {
            Db::exec('UPDATE users SET locale = ? WHERE user_id = ?', [$locale, $userId]);
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    /** The saved locale for a recipient identified by account ID or employee ID. */
    public function forRecipient(string $id): string
    {
        try {
            $locale = Db::val('SELECT u.locale FROM users u LEFT JOIN employees e ON e.user_id = u.user_id WHERE u.user_id = ? OR e.employee_id = ? LIMIT 1', [$id, $id]);

            return Locale::isSupported($locale) ? $locale : Locale::DEFAULT;
        } catch (\Throwable) {
            // Older installs may not have the locale column yet.
            return Locale::DEFAULT;
        }
    }
}
