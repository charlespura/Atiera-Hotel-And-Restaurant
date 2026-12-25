<?php

namespace App\Shared\Settings;

use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Illuminate\Support\Facades\DB as Query;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The session timeout (minutes without activity before sign-out; legacy app/System/session-timeout.php and
 * app/Shared/Settings/SessionTimeoutService.php). EnsureSessionIsValid applies it; this is the settings page's side.
 */
final class SessionTimeoutService
{
    public const DEFAULT_MINUTES = 15;

    public const MIN_MINUTES = 5;

    public const MAX_MINUTES = 60;

    public const STRICT_MAX_MINUTES = 15;

    private const KEY = 'session_idle_minutes';

    public function __construct(private AuditTrail $audit) {}

    /** False until the system_settings table is imported. */
    public function ready(): bool
    {
        return Schema::hasTable('system_settings');
    }

    public function allowed(int $minutes): bool
    {
        return $minutes >= self::MIN_MINUTES && $minutes <= self::MAX_MINUTES;
    }

    public function current(): int
    {
        try {
            $value = Db::val('SELECT setting_value FROM system_settings WHERE setting_key = ?', [self::KEY]);
        } catch (Throwable) {
            return self::DEFAULT_MINUTES;
        }

        return is_numeric($value) ? max(self::MIN_MINUTES, min(self::MAX_MINUTES, (int) $value)) : self::DEFAULT_MINUTES;
    }

    /** Saves the timeout and records a change in the audit trail; returns the minutes it was before. */
    public function save(int $minutes, string $userId): int
    {
        $before = $this->current();
        Query::table('system_settings')->updateOrInsert(['setting_key' => self::KEY], ['setting_value' => (string) $minutes, 'updated_by' => $userId]);
        if ($before !== $minutes) {
            $this->audit->log('settings.idle_timeout_changed', ['from' => $before, 'to' => $minutes], [
                'description' => 'Changed the session timeout from '.$before.' to '.$minutes.' minutes',
            ]);
        }

        return $before;
    }

    /**
     * Roles with security.2fa.required, which never get more than 15 minutes.
     *
     * @return list<mixed>
     */
    public function strictRoles(): array
    {
        try {
            return array_column(Db::all('SELECT DISTINCT r.name FROM roles r
                                           JOIN role_permissions rp ON rp.role_id = r.role_id
                                           JOIN permissions p ON p.permission_id = rp.permission_id AND p.name = ?
                                          ORDER BY r.name', ['security.2fa.required']), 'name');
        } catch (Throwable) {
            return [];
        }
    }
}
