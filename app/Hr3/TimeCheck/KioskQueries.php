<?php

namespace App\Hr3\TimeCheck;

use App\Support\Db;

/** What the face-attendance kiosk reads: the office locations and the account a face matched. */
final class KioskQueries
{
    /** @return array<int, array<string, mixed>> every office with its position and allowed radius */
    public function offices(): array
    {
        return Db::all('SELECT id, latitude, longitude, allowed_radius FROM office_locations');
    }

    public function username(string $userId): ?string
    {
        $name = Db::val('SELECT username FROM users WHERE user_id = ? LIMIT 1', [$userId]);

        return $name === null ? null : (string) $name;
    }

    /** @return array<string, mixed>|null the account and, when linked, the employee's names */
    public function person(string $userId): ?array
    {
        return Db::one('SELECT u.user_id, u.username, e.employee_id, e.first_name, e.last_name, e.preferred_name
                          FROM users u LEFT JOIN employees e ON e.user_id = u.user_id WHERE u.user_id = ? LIMIT 1', [$userId]);
    }
}
