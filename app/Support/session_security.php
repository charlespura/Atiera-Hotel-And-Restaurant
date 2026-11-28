<?php
/**
 * Session cookie settings for every page, applied before any session starts (bootstrap/paths.php loads this file,
 * and almost every entry point loads paths.php first):
 *   strict mode   PHP refuses session IDs it did not create (a visitor cannot pick a victim's session ID)
 *   cookies only  the session ID never appears in a URL
 *   HttpOnly      scripts on the page cannot read the cookie
 *   SameSite=Lax  other websites' forms do not carry it
 *   Secure        on HTTPS, the cookie is never sent over plain HTTP
 * The login also gives the browser a new session ID (hr3_auth_complete_login() in login_security.php).
 * docker/php/hr3.ini sets the same values server-wide.
 */
function hr3_session_configure(): void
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
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    if ($https) {
        ini_set('session.cookie_secure', '1');
    }
}

hr3_session_configure();
