<?php

namespace Atiera\Shared\Settings;

use mysqli;
use Throwable;

/**
 * The session timeout (minutes without activity before sign-out). The rules are in
 * app/Support/system/session-timeout.php; this keeps the settings page's reads and the audited save together.
 */
final class SessionTimeoutService
{
    public function __construct(private mysqli $db)
    {
        require_once APP_ROOT . '/app/Support/system/session-timeout.php';
    }

    /** False until the system_settings table is imported. */
    public function ready(): bool
    {
        try {
            $this->db->query('SELECT 1 FROM system_settings LIMIT 1');
        } catch (Throwable $error) {
            return false;
        }

        return true;
    }

    /** True if the minutes are in the allowed range. */
    public function allowed(int $minutes): bool
    {
        return $minutes >= APP_IDLE_MIN_MINUTES && $minutes <= APP_IDLE_MAX_MINUTES;
    }

    /** Saves the timeout and records a change in the audit trail; returns the minutes it was before. */
    public function save(int $minutes, string $userId): int
    {
        $before = app_idle_save($this->db, $minutes, $userId);
        if ($before !== $minutes) {
            hr_audit(
                'settings.idle_timeout_changed',
                ['from' => $before, 'to' => $minutes],
                null,
                ['description' => 'Changed the session timeout from ' . $before . ' to ' . $minutes . ' minutes']
            );
        }

        return $before;
    }

    public function current(): int
    {
        return app_idle_setting($this->db, true);
    }

    /** Roles with security.2fa.required, which never get more than 15 minutes. */
    public function strictRoles(): array
    {
        require_once APP_ROOT . '/app/Support/system/login-security.php';
        try {
            return app_auth_2fa_role_names($this->db);
        } catch (Throwable $error) {
            return [];
        }
    }
}
