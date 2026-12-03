<?php
/**
 * "This wasn't me" from a new-sign-in email (app_auth_new_sign_in_alert() in app/Support/login_security.php).
 * Opening the link only shows a button: email scanners open links by themselves, and that must not sign anyone out.
 * Pressing it (works once, for 7 days): every session of the account ends, every trusted browser and remember-me
 * cookie stops working, and the person is sent to reset their password.
 */
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/form_token.php';
require_once __DIR__ . '/../../app/Support/login_security.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
app_auth_security_headers();
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
require_once APP_ROOT . '/app/Support/db.php';
$conn = hr_db(); // the shared connection (the sign-in helpers take a mysqli)

$alertId = (string) ($_POST['alert'] ?? $_GET['alert'] ?? '');
$key = (string) ($_POST['key'] ?? $_GET['key'] ?? '');
$alert = null;
if (preg_match('/^[a-f0-9]{32}$/', $alertId) && preg_match('/^[a-f0-9]{64}$/', $key) && app_auth_ready($conn)) {
    $alert = app_auth_one($conn, 'SELECT a.*, a.expires_at > NOW() AS fresh, DATE_FORMAT(a.created_at, "%b %e, %Y %l:%i %p") AS when_text
                                    FROM login_alerts a WHERE a.alert_id = ?', [$alertId]);
    if ($alert && !hash_equals($alert['token_hash'], hash('sha256', $key))) {
        $alert = null;
    }
}
$state = !$alert ? 'invalid' : ($alert['used_at'] !== null ? 'used' : (!$alert['fresh'] ? 'expired' : 'ask'));

if ($state === 'ask' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && app_form_token_valid()
    && app_auth_exec($conn, 'UPDATE login_alerts SET used_at = NOW() WHERE alert_id = ? AND used_at IS NULL', [$alertId]) === 1) {
    $userId = $alert['user_id'];
    $ended = app_auth_end_sessions($conn, $userId, 'not_me');
    app_auth_exec($conn, 'UPDATE user_devices SET revoked_at = NOW(), remember_hash = NULL, remember_prev_hash = NULL, remember_until = NULL
                           WHERE user_id = ? AND revoked_at IS NULL', [$userId]);
    app_audit('auth.not_me', [
        'module' => 'auth', 'status' => 'failed', 'target_user_id' => $userId,
        'description' => '"This wasn\'t me" for the sign-in on ' . $alert['label'] . ' (IP ' . $alert['ip_address'] . '): '
            . $ended . ' session(s) signed out and all trusted browsers removed',
        'actor' => ['user_id' => $userId, 'type' => 'user', 'name' => 'Account owner (email link)', 'role' => null],
    ]);
    app_auth_notify($conn, $userId, $alertId, 'Your account was signed out everywhere',
        'You reported a sign-in on ' . $alert['label'] . ' that was not you. Every browser was signed out. Change your password now.');
    $_SESSION = [];
    app_auth_clear_cookie(APP_AUTH_REMEMBER_COOKIE);
    $state = 'done';
}
$e = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Secure your account | ATIERA</title>
<link rel="icon" href="<?= $e(app_url('/picture/logo2.png')) ?>">
<?php include APP_ROOT . '/resources/views/partials/assets.php'; ?>
<style>
  body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 16px; background: var(--app-bg, #f4f6fa); color: var(--text, #17243b); font-family: system-ui, sans-serif; }
  .card { max-width: 480px; width: 100%; background: var(--surface, #fff); color: var(--text, #17243b); border: 1px solid var(--border, #dce3ed); border-radius: 16px; padding: 28px; box-shadow: 0 12px 40px rgba(10, 20, 40, .08); }
  h1 { margin: 0 0 12px; font-size: 22px; }
  p, dd { line-height: 1.6; }
  dl { display: grid; grid-template-columns: auto 1fr; gap: 6px 14px; margin: 16px 0; }
  dt { color: var(--muted, #5c6c82); }
  dd { margin: 0; }
  .button { display: inline-block; border: 0; border-radius: 10px; padding: 12px 18px; font-weight: 600; font-size: 15px; cursor: pointer; text-decoration: none; }
  .danger { background: #b42318; color: #fff; }
  .primary { background: #244b85; color: #fff; }
  .muted { color: var(--muted, #5c6c82); font-size: 14px; }
</style>
</head>
<body>
<main class="card">
<?php if ($state === 'ask'): ?>
  <h1>Was this sign-in you?</h1>
  <dl>
    <dt>Browser</dt><dd><?= $e($alert['label']) ?></dd>
    <dt>IP address</dt><dd><?= $e($alert['ip_address']) ?></dd>
    <dt>Signed in with</dt><dd><?= $e($alert['method']) ?></dd>
    <dt>Time</dt><dd><?= $e($alert['when_text']) ?></dd>
  </dl>
  <p>If it was not you, press the button. Every browser signed in to your account is signed out, trusted browsers are removed, and then you reset your password.</p>
  <form method="post">
    <?= app_form_token_field() ?>
    <input type="hidden" name="alert" value="<?= $e($alertId) ?>">
    <input type="hidden" name="key" value="<?= $e($key) ?>">
    <button class="button danger" type="submit">It wasn't me: sign out everywhere</button>
  </form>
  <p class="muted">If it was you, just close this page.</p>
<?php elseif ($state === 'done'): ?>
  <h1>Your account is signed out everywhere</h1>
  <p>Whoever signed in can no longer use your account in that browser. Because they knew your password, <strong>change it now</strong>.</p>
  <p><a class="button primary" href="<?= $e(app_url('/user/forgotPassword.php')) ?>">Reset my password</a></p>
  <p class="muted">Then sign in again. Consider turning on two-factor authentication or adding a passkey in Sign-in &amp; security.</p>
<?php elseif ($state === 'used'): ?>
  <h1>Already done</h1>
  <p>This link was already used: your account was signed out everywhere. If you have not yet, reset your password.</p>
  <p><a class="button primary" href="<?= $e(app_url('/user/forgotPassword.php')) ?>">Reset my password</a></p>
<?php else: ?>
  <h1>This link no longer works</h1>
  <p>Links in sign-in emails work once, for 7 days. If you think someone else is using your account, reset your password now and then sign out other sessions in Sign-in &amp; security.</p>
  <p><a class="button primary" href="<?= $e(app_url('/user/forgotPassword.php')) ?>">Reset my password</a></p>
<?php endif; ?>
</main>
</body>
</html>
