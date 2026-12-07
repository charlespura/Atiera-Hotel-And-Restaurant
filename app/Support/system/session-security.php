<?php

/**
 * Session cookie settings for every page, applied before any session starts (bootstrap/paths.php loads this file,
 * and almost every entry point loads paths.php first):
 *   strict mode   PHP refuses session IDs it did not create (a visitor cannot pick a victim's session ID)
 *   cookies only  the session ID never appears in a URL
 *   HttpOnly      scripts on the page cannot read the cookie
 *   SameSite=Lax  other websites' forms do not carry it
 *   Secure        on HTTPS, the cookie is never sent over plain HTTP
 *   kept 65 min   PHP may delete a session file older than session.gc_maxlifetime (PHP's default is 24 minutes),
 *                 which would sign people out before a 30–60 minute idle timeout (app/Support/system/session-timeout.php,
 *                 longest 60). The idle timeout decides; this only keeps the file until then, plus 5 minutes.
 * The login also gives the browser a new session ID (app_auth_complete_login() in login-security.php).
 * docker/php/hr3.ini sets the same values server-wide.
 */
function app_session_configure(): void
{
    static $done = false;
    if ($done || PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_NONE) {
        return;
    }
    $done = true;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if ((int) ini_get('session.gc_maxlifetime') < 3900) {
        ini_set('session.gc_maxlifetime', '3900'); // APP_IDLE_MAX_MINUTES (60) + 5, in seconds
    }
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    if ($https) {
        ini_set('session.cookie_secure', '1');
    }
}

app_session_configure();
