<?php
/**
 * Sign out (public/logout.php). Ends this session in the session list, stops "Remember me" on this browser
 * (signing out means "don't sign me in automatically here"; the idle timeout, a POST with timeout=1, keeps it),
 * and keeps the browser trusted so the next password sign-in does not need an email code.
 * app/Support/login_security.php has the rules.
 *
 * Only a POST with the form token signs out (app/Support/csrf_guard.php checks it before this file runs), so
 * another website cannot sign someone out with a link. The Sign out buttons post through assets/js/csrf.js
 * (data-hr-post); opening logout.php from a link shows a "Sign out?" button instead.
 */
require_once dirname(__DIR__, 4) . '/bootstrap/paths.php';
require_once HR3_ROOT . '/app/Support/audit.php';
require_once HR3_ROOT . '/app/Support/login_security.php';
require_once HR3_ROOT . '/app/Support/csrf_guard.php';
require_once HR3_ROOT . '/app/Support/form_token.php';
require_once HR3_ROOT . '/app/Support/presence.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$userId = (string) ($_SESSION['user_id'] ?? '');
$timedOut = !empty($_POST['timeout']);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    if ($userId === '') {
        // Already signed out (an old bookmark, or the idle timer of a tab whose session had ended).
        header('Location: ' . hr3_url('/index.php' . (isset($_GET['timeout']) ? '?timeout=1' : '')));
        exit;
    }
    header('Cache-Control: no-store');
    hr3_csrf_notice_page(
        'Sign out?',
        'You are still signed in. Choose Sign out to end this session on this browser.',
        '<form method="post" action="' . htmlspecialchars(hr3_url('/logout.php'), ENT_QUOTES, 'UTF-8') . '">' . hr3_form_token_field()
            . '<button type="submit" class="primary">Sign out</button></form>'
            . '<a href="' . htmlspecialchars(hr3_csrf_same_site_referer(), ENT_QUOTES, 'UTF-8') . '">Stay signed in</a>'
    );
    exit;
}

require_once HR3_ROOT . '/app/Support/db.php';
$conn = hr_db();

// Audit trail: written while the session still says who is signing out.
if ($userId !== '') {
    hr3_audit('auth.logout', [
        'module' => 'auth',
        'description' => 'Signed out' . ($timedOut ? ' (no activity for the session timeout)' : ''),
        'target_user_id' => $userId,
    ]);
    hr_presence_forget($userId); // the Live Office stops showing which page they had open
}

try {
    if ($userId !== '') {
        // The latest open sign-in of this person gets its sign-out time.
        hr3_auth_exec($conn, "UPDATE user_logins SET logout_time = NOW()
                               WHERE user_id = ? AND login_status = 'SUCCESS' AND logout_time IS NULL
                               ORDER BY login_time DESC LIMIT 1", [$userId]);
    }
    if (hr3_auth_ready($conn)) {
        hr3_auth_end_session($conn, hr3_auth_session_hash(), $timedOut ? 'timeout' : 'signed_out');
        [$deviceId] = hr3_auth_split_cookie($_COOKIE[HR3_AUTH_REMEMBER_COOKIE] ?? '');
        if ($deviceId && !$timedOut) {
            hr3_auth_forget_device($conn, $deviceId);
        }
    }
} catch (Throwable $error) {
    error_log('Sign-out bookkeeping failed: ' . $error->getMessage());
}
// Signing out on purpose turns "Remember me" off here; an idle timeout does not (that is what Remember me is for).
if (!$timedOut) {
    hr3_auth_clear_cookie(HR3_AUTH_REMEMBER_COOKIE);
}

$_SESSION = [];
session_destroy();
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000, 'path' => $params['path'], 'domain' => $params['domain'],
        'secure' => $params['secure'], 'httponly' => $params['httponly'], 'samesite' => $params['samesite'] ?: 'Lax',
    ]);
}

header('Location: ' . hr3_url('/index.php' . ($timedOut ? '?timeout=1' : '')));
exit;
