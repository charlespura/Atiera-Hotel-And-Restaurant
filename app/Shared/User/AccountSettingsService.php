<?php

namespace Atiera\Shared\User;

/** The personal settings page: two-factor status and the employee's linked Discord account. */
final class AccountSettingsService
{
    public function twoFactorEnabled(string $userId): int
    {
        return (int) (hr_val('SELECT two_factor_enabled FROM users WHERE user_id = ?', [$userId]) ?? 0);
    }

    /** The linked Discord account (discord_id, username), or null. */
    public function discordAccount(string $employeeId): ?array
    {
        return hr_one('SELECT discord_id, username FROM employee_discord WHERE employee_id=?', [$employeeId]);
    }

    public function disconnectDiscord(string $employeeId): void
    {
        hr_exec('DELETE FROM employee_discord WHERE employee_id=?', [$employeeId]);
    }
}
