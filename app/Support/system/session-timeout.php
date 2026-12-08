<?php

/**
 * Sign-out after inactivity: how many minutes, set by the Super Admin on Settings → Session Timeout
 * (/shared/settings/session-timeout.php), stored in system_settings (database/migrations/20261219_session_timeout.sql).
 *
 *   app_idle_setting()   the Super Admin's value for everyone (5–60, 15 when not set or the table is missing)
 *   app_idle_minutes()   the value for the person signed in now: roles that control accounts, pay and company
 *                        money (permission security.2fa.required) never get more than 15 minutes, whatever the setting says
 *
 *   app_idle_expired()        has the person signed in now been inactive longer than that?
 *   app_idle_end_session()    ends a timed-out session (audit entry first)
 *   app_idle_check_endpoint() the same check for endpoints without bootstrap/app.php (app/Support/system/audit-request.php)
 *
 * Used by bootstrap/app.php (the server check), shared/user/keepalive.php, the sidebar warning (assets/js/sidebar.js reads
 * data-idle-minutes and keepalive's idle_seconds), the chatbot, the 404 page, every endpoint that loads
 * audit-request.php, the session list on Sign-in & security, and the "signed out" notice on the login page.
 * PHP must keep session files longer than the longest limit: app/Support/system/session-security.php sets gc_maxlifetime.
 */
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';

const APP_IDLE_DEFAULT_MINUTES = 15;
const APP_IDLE_MIN_MINUTES = 5;
const APP_IDLE_MAX_MINUTES = 60;
const APP_IDLE_STRICT_MAX_MINUTES = 15; // cap for people with security.2fa.required
const APP_IDLE_SETTING_KEY = 'session_idle_minutes';

function app_idle_clamp(int $minutes): int
{
    return max(APP_IDLE_MIN_MINUTES, min(APP_IDLE_MAX_MINUTES, $minutes));
}

/** The Super Admin's setting, read once per request. */
function app_idle_setting(?mysqli $db = null, bool $fresh = false): int
{
    static $cached = null;
    if ($cached !== null && !$fresh) {
        return $cached;
    }
    $cached = APP_IDLE_DEFAULT_MINUTES;
    try {
        if (!$db) {
            $db = ($GLOBALS['conn'] ?? null) instanceof mysqli ? $GLOBALS['conn'] : null;
        }
        if (!$db) {
            require_once APP_ROOT . '/app/Support/system/db.php';
            $db = hr_db_try(); // the default timeout applies while the database is down
        }
        if ($db instanceof mysqli) {
            $stmt = $db->prepare('SELECT setting_value FROM system_settings WHERE setting_key = ?');
            $key = APP_IDLE_SETTING_KEY;
            $stmt->bind_param('s', $key);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            if ($row && is_numeric($row['setting_value'])) {
                $cached = app_idle_clamp((int) $row['setting_value']);
            }
        }
    } catch (Throwable $error) {
        // Table not imported yet: keep 15 minutes.
    }
    return $cached;
}

/**
 * Does this person keep the short limit (permission security.2fa.required)? Read from the permissions this session
 * loaded on its last page: this check runs before the current page reloads them.
 */
function app_idle_is_strict(?array $permissions = null): bool
{
    $permissions ??= $_SESSION['permissions'] ?? [];
    return isset($permissions['security.2fa.required']);
}

/** Minutes without activity before the person signed in now is signed out. */
function app_idle_minutes(?mysqli $db = null): int
{
    $minutes = app_idle_setting($db);
    return app_idle_is_strict() ? min($minutes, APP_IDLE_STRICT_MAX_MINUTES) : $minutes;
}

/** Saves the setting; returns the value before the change. */
function app_idle_save(mysqli $db, int $minutes, string $userId): int
{
    $before = app_idle_setting($db, true);
    $minutes = app_idle_clamp($minutes);
    $value = (string) $minutes;
    $key = APP_IDLE_SETTING_KEY;
    $stmt = $db->prepare('INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
                          ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)');
    $stmt->bind_param('sss', $key, $value, $userId);
    $stmt->execute();
    app_idle_setting($db, true);
    return $before;
}

/**
 * Has the person signed in now gone longer than their limit without activity? Under the 5-minute minimum the answer
 * is always no and over the 60-minute maximum always yes, so the setting (a database read) is only looked up between.
 */
function app_idle_expired(?mysqli $db = null): bool
{
    if (empty($_SESSION['user_id']) || !isset($_SESSION['last_activity'])) {
        return false;
    }
    $idle = time() - (int) $_SESSION['last_activity'];
    if ($idle > APP_IDLE_MAX_MINUTES * 60) {
        return true; // past the longest possible limit: no need to read the setting
    }
    return $idle > APP_IDLE_MIN_MINUTES * 60 && $idle > app_idle_minutes($db) * 60;
}

/**
 * Ends a timed-out session with the same bookkeeping as signing out (LogoutController.php), done first while the
 * session still says who it was: the audit entry, the sign-out time in user_logins, the row in the session list
 * (reason "timeout"), and the Live Office stops showing the person. "Remember me" is kept, as for any timeout.
 * Works on an open session and on one read with read_and_close. Returns the limit in minutes (the login page notice).
 */
function app_idle_end_session(?mysqli $db = null): int
{
    $minutes = app_idle_minutes($db);
    $userId = (string) ($_SESSION['user_id'] ?? '');
    try {
        require_once APP_ROOT . '/app/Support/system/audit.php';
        require_once APP_ROOT . '/app/Support/system/login-security.php';
        require_once APP_ROOT . '/app/Shared/Executive/presence.php';
        app_audit('auth.session_timeout', [
            'module' => 'auth',
            'description' => 'Signed out automatically after ' . $minutes . ' minutes without activity',
            'target_user_id' => $userId !== '' ? $userId : null,
        ]);
        $db = $db ?? app_audit_db();
        if ($db instanceof mysqli && $userId !== '') {
            app_auth_exec($db, "UPDATE user_logins SET logout_time = NOW()
                                 WHERE user_id = ? AND login_status = 'SUCCESS' AND logout_time IS NULL
                                 ORDER BY login_time DESC LIMIT 1", [$userId]);
            if (app_auth_ready($db)) {
                app_auth_end_session($db, app_auth_session_hash(), 'timeout');
            }
            hr_presence_forget($userId, $db);
        }
    } catch (Throwable $error) {
        error_log('Session timeout bookkeeping failed: ' . $error->getMessage());
    }
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        @session_start();
    }
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    return $minutes;
}

/**
 * For endpoints without bootstrap/app.php (AJAX, exports, form handlers; app/Support/system/audit-request.php calls this):
 * a timed-out session is ended here, so the endpoint's own "not signed in" check refuses it. The request does not
 * count as activity (the notification bell polls on its own); only pages and shared/user/keepalive.php reset the timer.
 */
function app_idle_check_endpoint(): void
{
    static $done = false;
    if ($done || PHP_SAPI === 'cli') {
        return;
    }
    $done = true;
    if (session_status() === PHP_SESSION_NONE) {
        // Read and close at once, like the form token check, so the endpoint's own session_start() still works.
        $cookie = $_COOKIE[session_name()] ?? '';
        if (!is_string($cookie) || $cookie === '' || headers_sent() || !@session_start(['read_and_close' => true])) {
            return;
        }
    }
    if (app_idle_expired()) {
        app_idle_end_session();
    }
}
