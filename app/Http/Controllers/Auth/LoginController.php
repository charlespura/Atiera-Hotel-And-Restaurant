<?php

/**
 * Staff sign-in page (public/index.php). docs/login-security.md describes every rule.
 *
 *   1. Password. Locks: 5 wrong tries lock the account for 5 minutes; 30 failed sign-ins from one IP address block it
 *      for 15 minutes. reCAPTCHA appears after 2 failures. The password is checked before anything about the account
 *      is said, and an unknown name takes as long as a wrong password, so the page does not reveal which accounts exist.
 *   2. Second step (skipped in local mode, APP_ENV=local):
 *        2FA on  → the authenticator code (or a recovery code) on every password sign-in;
 *        2FA off → a 6-digit email code, only on a browser this account has not trusted yet.
 *      Wrong codes count toward the account lock, and an email code stops working after 5 wrong tries.
 *   3. app_auth_complete_login() (app/Support/system/login-security.php): new session ID, session list, trusted browser,
 *      "new sign-in" alert.
 * Remember me signs in from its cookie, on the trusted browser it was given to, without these steps.
 * Passkeys, Quick sign-in and QR sign-in have their own endpoints in public/shared/user/.
 */
require_once dirname(__DIR__, 4) . '/bootstrap/paths.php';
require_once APP_ROOT . '/app/Support/system/env.php';
require_once APP_ROOT . '/app/Support/system/form-token.php';
require_once APP_ROOT . '/app/Support/system/login-security.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Manila');
app_auth_security_headers();
header('Cache-Control: no-store');

$isLocal = app_is_local_env();
require_once APP_ROOT . '/app/Support/system/db.php';
$mainConn = $conn = hr_db();

$errors = [];          // shown on the sign-in form
$stepErrors = [];      // shown in the code window (email code or authenticator code)
$notice = '';
$stepNotice = '';
$showCaptcha = false;
$postedUsername = '';
$authReady = app_auth_ready($mainConn);

if (!$authReady) {
    $errors[] = 'Sign-in is being updated. An administrator must import database/migrations/20261207_login_security.sql.';
}

// Already signed in: straight to the dashboard (a session ended elsewhere is signed out there and comes back here).
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_SESSION['user_id']) && !empty($_SESSION['employee_id'])) {
    header('Location: ' . app_url('/hr3/timesheet/dashboard.php'), true, 302);
    exit;
}

$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['action'] ?? 'login') : '';
if ($action !== '' && !app_form_token_valid()) {
    $errors[] = 'This sign-in page was open for too long. Please try again.';
    $action = '';
}
if (!$authReady) {
    $action = '';
}

/** Second step for a correct password, or the finished sign-in. */
function app_login_after_password(mysqli $db, array $user, bool $remember, bool $acceptTerms, array &$stepErrors, string &$stepNotice): void
{
    if (app_is_local_env()) {
        // Local mode: no email or authenticator step; the browser is trusted so the device lists work.
        app_auth_complete_login($db, $user['user_id'], 'password', ['remember' => $remember, 'accept_terms' => $acceptTerms, 'trust_device' => true]);
    }
    if (!empty($user['two_factor_enabled'])) {
        app_auth_start_pending($user['user_id'], '2fa', $remember, $acceptTerms, $user['username']);
        return;
    }
    if (app_auth_current_device($db, $user['user_id'])) {
        app_auth_complete_login($db, $user['user_id'], 'password', ['remember' => $remember, 'accept_terms' => $acceptTerms]);
    }
    app_auth_start_pending($user['user_id'], 'email', $remember, $acceptTerms, $user['username']);
    $sent = app_auth_send_email_code($db, $user['user_id']);
    if (!$sent['sent']) {
        $stepErrors[] = 'The code could not be emailed. Try "Send a new code" in a minute.';
    } else {
        $stepNotice = 'We emailed a 6-digit code to your address.';
    }
}

try {
    /* ---------- 1. Password ---------- */
    if ($action === 'login') {
        $postedUsername = mb_substr(trim((string) ($_POST['username'] ?? '')), 0, 254);
        $password = (string) ($_POST['password'] ?? '');
        $ip = app_auth_ip();
        app_auth_clear_pending();

        if ($postedUsername === '' || $password === '') {
            $errors[] = 'Enter your email or username and your password.';
        } elseif ($seconds = app_auth_ip_locked($mainConn, $ip)) {
            $errors[] = 'Too many failed sign-ins from this network. Try again in ' . app_auth_minutes($seconds) . '.';
            app_auth_record_attempt($mainConn, null, $postedUsername, 'LOCKED');
        } else {
            $user = app_auth_find_user($mainConn, $postedUsername);
            $userId = $user['user_id'] ?? null;
            if ($seconds = app_auth_account_locked($mainConn, $userId, $postedUsername)) {
                $errors[] = 'Too many failed attempts. Try again in ' . app_auth_minutes($seconds) . '.';
                app_auth_record_attempt($mainConn, $userId, $postedUsername, 'LOCKED');
            } elseif (!$isLocal && app_auth_captcha_needed($mainConn, $userId, $postedUsername) && !app_auth_captcha_ok($_POST['g-recaptcha-response'] ?? '')) {
                $errors[] = 'Please tick "I\'m not a robot" and try again.';
                $showCaptcha = true;
            } elseif (!password_verify($password, $user['password_hash'] ?? APP_AUTH_DUMMY_HASH) || !$user) {
                $lock = app_auth_record_attempt($mainConn, $userId, $postedUsername, 'FAILED');
                $errors[] = $lock === 'account' ? 'Too many failed attempts. Try again in ' . app_auth_minutes(APP_AUTH_ACCOUNT_MINUTES * 60) . '.'
                    : ($lock === 'ip' ? 'Too many failed sign-ins from this network. Try again in ' . app_auth_minutes(APP_AUTH_IP_MINUTES * 60) . '.'
                    : 'Invalid username or password.');
                if ($userId) {
                    app_auth_run(
                        $mainConn,
                        "INSERT INTO user_logins (user_id, login_time, ip_address, user_agent, login_status) VALUES (?, NOW(), ?, ?, 'FAILED')",
                        [$userId, $ip, app_auth_user_agent()]
                    );
                    app_auth_exec($mainConn, 'UPDATE users SET failed_login_attempts = failed_login_attempts + 1, last_failed_login = NOW() WHERE user_id = ?', [$userId]);
                }
            } elseif (!$user['is_active']) {
                // Only someone who knows the password learns this.
                $errors[] = 'This account is turned off. Please contact HR.';
            } elseif (!$user['is_verified'] && !$isLocal) {
                require_once APP_ROOT . '/app/Services/Mail/account-verification.php';
                $token = bin2hex(random_bytes(32));
                app_auth_exec($mainConn, 'UPDATE users SET verification_token = ?, verification_expires = NOW() + INTERVAL 24 HOUR WHERE user_id = ?', [hash('sha256', $token), $userId]); // only the hash is kept
                // The address comes from BASE_URL in .env, never from the request's Host header (app_app_origin()).
                $verification_link = app_app_origin() . app_url('/shared/user/verify-email.php?token=' . urlencode($token));
                sendVerificationEmail($user['email'], $user['username'], $verification_link);
                app_auth_run(
                    $mainConn,
                    "INSERT INTO user_logins (user_id, login_time, ip_address, user_agent, login_status) VALUES (?, NOW(), ?, ?, 'NOT_VERIFIED')",
                    [$userId, $ip, app_auth_user_agent()]
                );
                $errors[] = 'Your email is not verified yet. We sent a new verification link to your email.';
            } elseif (app_auth_one_time_password_expired($mainConn, (string) $userId)) {
                $errors[] = 'Your one-time password has expired. Ask HR for a new one.';
            } elseif ((int) $user['role_count'] === 0) {
                $errors[] = 'Your account has no role yet. Please ask an administrator.';
            } elseif (empty($user['consent_accepted_at']) && !isset($_POST['terms'])) {
                $errors[] = 'Please agree to the Privacy Policy and Terms & Conditions to continue.';
            } else {
                app_auth_record_attempt($mainConn, $userId, $postedUsername, 'SUCCESS');
                app_auth_exec($mainConn, 'UPDATE users SET failed_login_attempts = 0, last_failed_login = NULL WHERE user_id = ?', [$userId]);
                app_login_after_password($mainConn, $user, isset($_POST['remember']), isset($_POST['terms']), $stepErrors, $stepNotice);
            }
        }
        if ($errors && !$isLocal) {
            $showCaptcha = $showCaptcha || app_auth_captcha_needed($mainConn, null, $postedUsername);
        }
    }

    /* ---------- 2a. Authenticator code or recovery code ---------- */
    if ($action === 'verify_2fa') {
        $pending = app_auth_pending();
        if (!$pending || $pending['step'] !== '2fa') {
            $errors[] = 'Your sign-in expired. Please sign in again.';
        } elseif ($seconds = app_auth_account_locked($mainConn, $pending['user_id'], '')) {
            app_auth_clear_pending();
            $errors[] = 'Too many wrong codes. Try again in ' . app_auth_minutes($seconds) . '.';
        } else {
            $used = app_auth_check_second_factor($mainConn, $pending['user_id'], trim((string) ($_POST['2fa_code'] ?? '')), (string) ($_POST['recovery_code'] ?? ''));
            if ($used) {
                app_auth_complete_login(
                    $mainConn,
                    $pending['user_id'],
                    $used === 'app' ? 'authenticator app' : 'recovery code',
                    ['remember' => $pending['remember'], 'accept_terms' => $pending['accept_terms'], 'trust_device' => true]
                );
            }
            $lock = app_auth_record_attempt($mainConn, $pending['user_id'], $pending['username'], 'FAILED');
            if ($lock) {
                app_auth_clear_pending();
                $errors[] = 'Too many wrong codes. Try again in ' . app_auth_minutes(APP_AUTH_ACCOUNT_MINUTES * 60) . '.';
            } else {
                $stepErrors[] = 'That code did not work. Check the newest code in your app and try again.';
            }
        }
    }

    /* ---------- 2b. Email code ---------- */
    if ($action === 'verify_device') {
        $pending = app_auth_pending();
        if (!$pending || $pending['step'] !== 'email') {
            $errors[] = 'Your sign-in expired. Please sign in again.';
        } elseif ($seconds = app_auth_account_locked($mainConn, $pending['user_id'], '')) {
            app_auth_clear_pending();
            $errors[] = 'Too many wrong codes. Try again in ' . app_auth_minutes($seconds) . '.';
        } else {
            $left = 0;
            $result = app_auth_check_email_code($mainConn, $pending['user_id'], (string) ($_POST['verification_code'] ?? ''), $left);
            if ($result === 'ok') {
                app_auth_complete_login(
                    $mainConn,
                    $pending['user_id'],
                    'email code',
                    ['remember' => $pending['remember'], 'accept_terms' => $pending['accept_terms'], 'trust_device' => true]
                );
            }
            if ($result === 'wrong') {
                $lock = app_auth_record_attempt($mainConn, $pending['user_id'], $pending['username'], 'FAILED');
                if ($lock) {
                    app_auth_clear_pending();
                    $errors[] = 'Too many wrong codes. Try again in ' . app_auth_minutes(APP_AUTH_ACCOUNT_MINUTES * 60) . '.';
                } else {
                    $stepErrors[] = 'That code is not right. ' . $left . ' ' . ($left === 1 ? 'try' : 'tries') . ' left.';
                }
            } elseif ($result === 'too_many') {
                app_auth_record_attempt($mainConn, $pending['user_id'], $pending['username'], 'FAILED');
                app_auth_clear_pending();
                $errors[] = 'Too many wrong codes. Please sign in again to get a new code.';
            } elseif ($result === 'expired') {
                $stepErrors[] = 'This code expired. Tap "Send a new code".';
            }
        }
    }

    /* ---------- Send a new email code (once a minute) ---------- */
    if ($action === 'resend_code') {
        $pending = app_auth_pending();
        if (!$pending || $pending['step'] !== 'email') {
            $errors[] = 'Your sign-in expired. Please sign in again.';
        } elseif ((int) $pending['sent_at'] > time() - 60) {
            $stepErrors[] = 'Please wait ' . (60 - (time() - (int) $pending['sent_at'])) . ' seconds before asking for another code.';
        } else {
            $sent = app_auth_send_email_code($mainConn, $pending['user_id']);
            $_SESSION['auth_pending']['sent_at'] = time();
            $_SESSION['auth_pending']['started'] = time();
            if ($sent['sent']) {
                $stepNotice = 'We emailed you a new code. The old one no longer works.';
            } else {
                $stepErrors[] = 'The code could not be emailed. Please try again later.';
            }
        }
    }

    if ($action === 'cancel') {
        app_auth_clear_pending();
    }

    /* ---------- Remember me ---------- */
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $authReady && empty($_SESSION['user_id']) && isset($_COOKIE[APP_AUTH_REMEMBER_COOKIE])) {
        $device = app_auth_remembered_user($mainConn);
        if ($device) {
            $account = app_auth_one($mainConn, 'SELECT is_active, is_verified FROM users WHERE user_id = ?', [$device['user_id']]);
            if ($account && $account['is_active'] && ($account['is_verified'] || $isLocal)) {
                app_auth_complete_login($mainConn, $device['user_id'], 'remember me');
            }
            app_auth_forget_device($mainConn, $device['device_id']);
            app_auth_clear_cookie(APP_AUTH_REMEMBER_COOKIE);
        }
    }
} catch (Throwable $error) {
    error_log('Sign-in failed: ' . $error->getMessage() . ' in ' . $error->getFile() . ':' . $error->getLine());
    $errors[] = 'Sign-in is not available right now. Please try again in a minute.';
}

/* ---------- What the page shows ---------- */
$pending = app_auth_pending();
$loginStep = $pending['step'] ?? null;
$codeSecondsLeft = 0;
if ($loginStep === 'email') {
    $row = app_auth_one($mainConn, 'SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), login_verification_expires_at)) AS s FROM users WHERE user_id = ?', [$pending['user_id']]);
    $codeSecondsLeft = (int) ($row['s'] ?? 0);
}
if ($action === '' && empty($errors) && !$loginStep) {
    if (isset($_GET['timeout'])) {
        // bootstrap/app.php sends the minutes (?timeout=20); the sidebar's sign-out sends ?timeout=1.
        $idleShown = (int) $_GET['timeout'];
        $notice = $idleShown >= 5 && $idleShown <= 60
            ? 'You were signed out after ' . $idleShown . ' minutes without activity.'
            : 'You were signed out after a period without activity.';
    } elseif (isset($_GET['signedout'])) {
        $notice = 'This browser was signed out from your account settings or after a password change. Please sign in again.';
    } elseif (isset($_GET['secured'])) {
        $notice = 'Your account was signed out everywhere. Please sign in and change your password.';
    } elseif (($_GET['link'] ?? '') === 'expired') {
        $notice = 'That sign-in link expired or was already used. Make a new code and try again.';
    }
}
if (!$isLocal && !$showCaptcha && $authReady) {
    try {
        $showCaptcha = app_auth_captcha_needed($mainConn);
    } catch (Throwable $error) {
        error_log('reCAPTCHA check failed: ' . $error->getMessage());
    }
}

require APP_ROOT . '/resources/views/auth/login.php';
