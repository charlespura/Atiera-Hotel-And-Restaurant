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
}
