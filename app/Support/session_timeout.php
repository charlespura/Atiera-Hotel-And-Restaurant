<?php
/**
 * Sign-out after inactivity: how many minutes, set by the Super Admin on Settings → Session Timeout
 * (public/settings/sessionTimeout.php), stored in system_settings (database/migrations/20261219_session_timeout.sql).
 *
 *   hr3_idle_setting()   the Super Admin's value for everyone (5–60, 15 when not set or the table is missing)
 *   hr3_idle_minutes()   the value for the person signed in now: roles that control accounts, pay and company
 *                        money (HR3_AUTH_2FA_ROLES) never get more than 15 minutes, whatever the setting says
 *
 * Used by bootstrap/app.php (the server check), user/keepalive.php, the sidebar warning (assets/js/sidebar.js reads
 * data-idle-minutes), the session list on Sign-in & security, and the "signed out" notice on the login page.
 */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';
require_once HR3_ROOT . '/app/Support/login_security.php';

const HR3_IDLE_DEFAULT_MINUTES = 15;
const HR3_IDLE_MIN_MINUTES = 5;
const HR3_IDLE_MAX_MINUTES = 60;
const HR3_IDLE_STRICT_MAX_MINUTES = 15; // cap for HR3_AUTH_2FA_ROLES
const HR3_IDLE_SETTING_KEY = 'session_idle_minutes';

function hr3_idle_clamp(int $minutes): int
{
    return max(HR3_IDLE_MIN_MINUTES, min(HR3_IDLE_MAX_MINUTES, $minutes));
}

/** The Super Admin's setting, read once per request. */
function hr3_idle_setting(?mysqli $db = null, bool $fresh = false): int
{
    static $cached = null;
    if ($cached !== null && !$fresh) {
        return $cached;
    }
    $cached = HR3_IDLE_DEFAULT_MINUTES;
    try {
        if (!$db) {
            $db = ($GLOBALS['conn'] ?? null) instanceof mysqli ? $GLOBALS['conn'] : null;
        }
        if (!$db) {
            include HR3_ROOT . '/config/database/main.php'; // sets $conn in this function only
            $db = $conn ?? null;
        }
        if ($db instanceof mysqli) {
            $stmt = $db->prepare('SELECT setting_value FROM system_settings WHERE setting_key = ?');
            $key = HR3_IDLE_SETTING_KEY;
            $stmt->bind_param('s', $key);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            if ($row && is_numeric($row['setting_value'])) {
                $cached = hr3_idle_clamp((int) $row['setting_value']);
            }
        }
    } catch (Throwable $error) {
        // Table not imported yet: keep 15 minutes.
    }
    return $cached;
}

/** Does this person have a role that keeps the short limit? */
function hr3_idle_is_strict(?array $roles = null): bool
{
    $roles ??= $_SESSION['role_list'] ?? [$_SESSION['roles'] ?? 'Employee'];
    return (bool) array_intersect((array) $roles, HR3_AUTH_2FA_ROLES);
}

/** Minutes without activity before the person signed in now is signed out. */
function hr3_idle_minutes(?mysqli $db = null): int
{
    $minutes = hr3_idle_setting($db);
    return hr3_idle_is_strict() ? min($minutes, HR3_IDLE_STRICT_MAX_MINUTES) : $minutes;
}

/** Saves the setting; returns the value before the change. */
function hr3_idle_save(mysqli $db, int $minutes, string $userId): int
{
    $before = hr3_idle_setting($db, true);
    $minutes = hr3_idle_clamp($minutes);
    $value = (string) $minutes;
    $key = HR3_IDLE_SETTING_KEY;
    $stmt = $db->prepare('INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
                          ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)');
    $stmt->bind_param('sss', $key, $value, $userId);
    $stmt->execute();
    hr3_idle_setting($db, true);
    return $before;
}
