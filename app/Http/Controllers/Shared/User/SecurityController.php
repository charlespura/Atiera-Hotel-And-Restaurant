<?php

/**
 * Sign-in & security (profile menu, Settings): everything about how this person signs in.
 *   Two-factor authentication  set up with an authenticator app (QR drawn in this browser: the secret never leaves
 *                              the site), new recovery codes, turn off (needs a current code; not allowed for the
 *                              roles with the security.2fa.required permission)
 *   Passkeys                   add (asks for the password again), rename, remove
 *   Where you're signed in     sessions within the idle timeout; sign out one, or all others
 *   Trusted browsers           browsers that skip the email code (and may remember you); remove one
 *   Recent sign-ins            the last 10 attempts on this account
 * People whose role requires 2FA are sent here after signing in and can open nothing else until it is on
 * (bootstrap/app.php). Rules: docs/login-security.md.
 * (/shared/user/security.php through public/router.php, which signs the user in first.) The sign-in rules are in app/Support/system/login-security.php
 * and app/Support/system/passkeys.php; the page is resources/views/shared/user/security.php.
 */
require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/system/login-security.php';
require_once APP_ROOT . '/app/Support/system/passkeys.php';
require_once APP_ROOT . '/app/Support/system/manager-approval.php';

require_once APP_ROOT . '/app/Support/system/db.php';
$db = hr_db(); // the shared connection (the sign-in helpers take a mysqli)
$me = (string) $_SESSION['user_id'];
$ready = app_auth_ready($db);
$requiredRoles = $ready ? app_auth_2fa_required_roles($db, $me) : [];
$isDemo = app_auth_is_demo_account((string) ($_SESSION['username'] ?? ''));
$thisSession = app_auth_session_hash();

/** The authenticator app code from the form (or a recovery code), checked and used up. */
function security_code_ok(mysqli $db, string $userId): bool
{
    return app_auth_check_second_factor($db, $userId, preg_replace('/\D/', '', hr_in('code')), hr_in('recovery_code')) !== null;
}

if (hr_is_post() && $ready) {
    hr_csrf_check();
    $action = hr_in('action');
    $user = app_auth_one($db, 'SELECT two_factor_enabled, two_factor_secret FROM users WHERE user_id = ?', [$me]);
    try {
        switch ($action) {
            case '2fa_start':
                if ($isDemo) {
                    hr_flash('info', 'Demo accounts are shared by everyone who tries the system, so two-factor authentication stays off for them.');
                    break;
                }
                if (!$user['two_factor_enabled']) {
                    require_once APP_ROOT . '/lib/google-authenticator/PHPGangsta/GoogleAuthenticator.php';
                    $secret = (new PHPGangsta_GoogleAuthenticator())->createSecret(32);
                    app_auth_exec($db, 'UPDATE users SET two_factor_secret = ?, two_factor_enabled = 0, two_factor_last_step = NULL WHERE user_id = ?', [app_auth_secret_store($secret), $me]);
                }
                break;
            case '2fa_cancel':
                if (!$user['two_factor_enabled']) {
                    app_auth_exec($db, 'UPDATE users SET two_factor_secret = NULL WHERE user_id = ?', [$me]);
                }
                break;
            case '2fa_confirm':
                $step = !$user['two_factor_enabled'] && $user['two_factor_secret'] ? app_auth_totp_step(app_auth_secret_read($user['two_factor_secret']), hr_in('code')) : null;
                if ($step === null) {
                    hr_flash('danger', 'That code did not match. Make sure you scanned the code on this page and use the newest 6 digits.');
                    break;
                }
                app_auth_exec($db, 'UPDATE users SET two_factor_enabled = 1, two_factor_last_step = ? WHERE user_id = ?', [$step, $me]);
                $_SESSION['security_recovery_codes'] = app_auth_new_recovery_codes($db, $me);
                unset($_SESSION['must_setup_2fa']);
                app_audit('auth.2fa.enabled', ['module' => 'auth', 'target_user_id' => $me, 'description' => 'Turned on two-factor authentication']);
                app_auth_notify(
                    $db,
                    $me,
                    '2fa-on-' . bin2hex(random_bytes(4)),
                    'Two-factor authentication is on',
                    'Your account now asks for a code from your authenticator app when you sign in with your password.'
                );
                hr_flash('success', 'Two-factor authentication is on. Save your recovery codes below now: they are shown only once.');
                break;
            case '2fa_recovery':
                if (!$user['two_factor_enabled'] || !security_code_ok($db, $me)) {
                    hr_flash('danger', 'Enter a current code from your authenticator app to make new recovery codes.');
                    break;
                }
                $_SESSION['security_recovery_codes'] = app_auth_new_recovery_codes($db, $me);
                app_audit('auth.2fa.recovery_codes', ['module' => 'auth', 'target_user_id' => $me, 'description' => 'Made new 2FA recovery codes (the old ones stopped working)']);
                hr_flash('success', 'New recovery codes are below. The old ones no longer work.');
                break;
            case '2fa_disable':
                hr_step_up_require('turn off two-factor authentication');
                if ($requiredRoles) {
                    hr_flash('danger', 'Your role (' . implode(', ', $requiredRoles) . ') must use two-factor authentication, so it cannot be turned off.');
                    break;
                }
                if (!$user['two_factor_enabled'] || !security_code_ok($db, $me)) {
                    hr_flash('danger', 'Enter a current code from your authenticator app (or a recovery code) to turn 2FA off.');
                    break;
                }
                app_auth_exec($db, 'UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL, two_factor_last_step = NULL WHERE user_id = ?', [$me]);
                app_auth_exec($db, 'DELETE FROM user_recovery_codes WHERE user_id = ?', [$me]);
                app_audit('auth.2fa.disabled', ['module' => 'auth', 'target_user_id' => $me, 'description' => 'Turned off two-factor authentication']);
                app_auth_notify(
                    $db,
                    $me,
                    '2fa-off-' . bin2hex(random_bytes(4)),
                    'Two-factor authentication was turned off',
                    'Your account no longer asks for an authenticator code. If you did not do this, change your password and turn it back on.'
                );
                hr_flash('success', 'Two-factor authentication is off.');
                break;
            case 'passkey_rename':
                $name = mb_substr(trim(preg_replace('/\s+/', ' ', hr_in('name'))), 0, 80);
                if ($name !== '' && app_auth_exec($db, 'UPDATE user_passkeys SET name = ? WHERE passkey_id = ? AND user_id = ?', [$name, hr_in('passkey_id'), $me])) {
                    hr_flash('success', 'Passkey renamed.');
                }
                break;
            case 'passkey_delete':
                hr_step_up_require('remove a passkey');
                $passkey = app_auth_one($db, 'SELECT name FROM user_passkeys WHERE passkey_id = ? AND user_id = ?', [hr_in('passkey_id'), $me]);
                if ($passkey && app_auth_exec($db, 'DELETE FROM user_passkeys WHERE passkey_id = ? AND user_id = ?', [hr_in('passkey_id'), $me])) {
                    app_audit('auth.passkey.removed', ['module' => 'auth', 'target_user_id' => $me, 'description' => 'Removed the passkey "' . $passkey['name'] . '"']);
                    hr_flash('success', 'Passkey "' . $passkey['name'] . '" removed. Also remove it from that device\'s password manager.');
                }
                break;
            case 'session_end':
                $hash = hr_in('session');
                if ($hash !== $thisSession && app_auth_exec($db, "UPDATE user_sessions SET ended_at = NOW(), end_reason = 'signed_out_remotely'
                                                                  WHERE session_hash = ? AND user_id = ? AND ended_at IS NULL", [$hash, $me])) {
                    app_audit('auth.session.ended', ['module' => 'auth', 'target_user_id' => $me, 'description' => 'Signed out another session']);
                    hr_flash('success', 'That session is signed out. It goes back to the sign-in page on its next click.');
                }
                break;
            case 'sessions_end_others':
                hr_step_up_require('sign out other sessions');
                $count = app_auth_end_sessions($db, $me, 'signed_out_remotely', $thisSession);
                app_audit('auth.session.ended', ['module' => 'auth', 'target_user_id' => $me, 'description' => "Signed out all other sessions ($count)"]);
                hr_flash('success', $count ? "Signed out $count other session" . ($count === 1 ? '' : 's') . '.' : 'There were no other sessions.');
                break;
            case 'device_remove':
                hr_step_up_require('remove a trusted browser');
                $device = app_auth_one($db, 'SELECT label FROM user_devices WHERE device_id = ? AND user_id = ?', [hr_in('device'), $me]);
                if ($device && app_auth_remove_device($db, $me, hr_in('device'))) {
                    app_audit('auth.device.removed', ['module' => 'auth', 'target_user_id' => $me, 'description' => 'Removed trusted browser: ' . $device['label']]);
                    hr_flash('success', $device['label'] . ' is no longer trusted. It needs an email code next time and was signed out.');
                }
                break;
            case 'manager_pin_set':
                hr_step_up_require('set a manager override PIN');
                if (!hr_can('pos.supervise') && !hr_can('frontdesk.supervise')) {
                    throw new RuntimeException('Only a restaurant or hotel manager can set a manager override PIN.');
                }
                hr_manager_pin_set($me, hr_in('manager_pin'));
                hr_flash('success', 'Your manager override PIN is saved.');
                break;
        }
    } catch (Throwable $error) {
        error_log('Sign-in & security action failed: ' . $error->getMessage());
        hr_flash('danger', 'Something went wrong. Please try again.');
    }
    hr_redirect(hr_self());
}

$user = app_auth_one($db, 'SELECT username, email, two_factor_enabled, two_factor_secret FROM users WHERE user_id = ?', [$me]) ?? [];
$managerPinSet = (bool) app_auth_one($db, 'SELECT manager_pin_hash IS NOT NULL AS has_pin FROM users WHERE user_id = ?', [$me])['has_pin'];
if (!empty($user['two_factor_secret'])) {
    $user['two_factor_secret'] = app_auth_secret_read($user['two_factor_secret']); // shown during setup only
}
$twoFactorOn = !empty($user['two_factor_enabled']);
$settingUp = !$twoFactorOn && !empty($user['two_factor_secret']) && !$isDemo;
$recoveryLeft = $twoFactorOn ? (int) (app_auth_one($db, 'SELECT COUNT(*) AS n FROM user_recovery_codes WHERE user_id = ? AND used = 0', [$me])['n'] ?? 0) : 0;
$newCodes = $_SESSION['security_recovery_codes'] ?? null;
unset($_SESSION['security_recovery_codes']);
$otpauth = $settingUp ? 'otpauth://totp/' . rawurlencode('ATIERA:' . ($user['email'] ?: $user['username'])) . '?secret=' . $user['two_factor_secret'] . '&issuer=ATIERA&digits=6&period=30' : '';

$passkeys = $ready ? app_passkey_list($db, $me) : [];
$sessions = $ready ? app_auth_active_sessions($db, $me) : [];
$devices = $ready ? app_auth_trusted_devices($db, $me) : [];
$currentDevice = $ready ? app_auth_current_device($db, $me) : null;
$recent = app_auth_all($db, 'SELECT login_time, ip_address, user_agent, login_status FROM user_logins WHERE user_id = ? ORDER BY login_time DESC LIMIT 10', [$me]);
$forced = !empty($_SESSION['must_setup_2fa']);

require APP_ROOT . '/resources/views/shared/user/security.php';
