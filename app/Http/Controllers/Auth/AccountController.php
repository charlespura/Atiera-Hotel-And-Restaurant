<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Auth\AuthMail;
use App\Support\Auth\LoginSecurity;
use App\Support\Db;
use App\Support\RateLimit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sign-out and the account pages around sign-in (legacy logout.php and public/shared/user/*.php): keepalive,
 * forgot / reset password, verify email, "This wasn't me", terms and privacy.
 */
final class AccountController
{
    public function __construct(private LoginSecurity $auth, private AuditTrail $audit) {}

    /**
     * Sign out. Ends this session in the session list, stops "Remember me" on this browser (an idle timeout, a POST
     * with timeout=1, keeps it) and keeps the browser trusted. A GET (an old link) only asks.
     */
    public function logout(Request $request): RedirectResponse|Response
    {
        $userId = (string) (Auth::id() ?? '');
        $timedOut = $request->filled('timeout');
        if (! $request->isMethod('post')) {
            if ($userId === '') {
                return redirect('/index.php'.($request->has('timeout') ? '?timeout=1' : ''));
            }

            return response()->view('auth.sign-out')->header('Cache-Control', 'no-store');
        }
        if ($userId !== '') {
            $this->audit->log('auth.logout', [], ['module' => 'auth', 'description' => 'Signed out'.($timedOut ? ' (no activity for the session timeout)' : ''), 'target_user_id' => $userId]);
            try {
                Db::exec('DELETE FROM user_presence WHERE user_id = ?', [$userId]); // the Live Office stops showing their page
            } catch (Throwable) {
            }
        }
        try {
            if ($userId !== '') {
                Db::exec("UPDATE user_logins SET logout_time = NOW() WHERE user_id = ? AND login_status = 'SUCCESS' AND logout_time IS NULL ORDER BY login_time DESC LIMIT 1", [$userId]);
            }
            if ($this->auth->ready()) {
                $this->auth->endSession($this->auth->sessionHash(), $timedOut ? 'timeout' : 'signed_out');
                [$deviceId] = LoginSecurity::splitCookie($this->auth->cookie(LoginSecurity::REMEMBER_COOKIE));
                if ($deviceId && ! $timedOut) {
                    $this->auth->forgetDevice($deviceId);
                }
            }
        } catch (Throwable $error) {
            Log::warning('Sign-out bookkeeping failed: '.$error->getMessage());
        }
        if (! $timedOut) {
            $this->auth->clearCookie(LoginSecurity::REMEMBER_COOKIE);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/index.php'.($timedOut ? '?timeout=1' : ''));
    }

    /** "Stay signed in" and the activity ping: session.checks already reset the idle timer. */
    public function keepalive(Request $request): JsonResponse
    {
        $permissions = app(Access::class)->for($request->user())['permissions'];

        return response()->json(['success' => true, 'idle_seconds' => $this->auth->idleMinutes($permissions) * 60])->header('Cache-Control', 'no-store');
    }

    /** "Forgot password": ask for a one-hour link by email, then set a new password from it. */
    public function forgot(Request $request): Response
    {
        $message = '';
        $type = '';
        $showReset = false;
        $showRequest = true;
        $resetToken = '';
        if ($request->isMethod('post') && $request->has('reset_password')) {
            $token = (string) ($request->input('oobCode') ?: session('reset_token', ''));
            $new = trim((string) $request->input('new_password', ''));
            $confirm = trim((string) $request->input('confirm_password', ''));
            [$showReset, $showRequest, $type] = [true, false, 'error'];
            if ($token === '') {
                [$message, $showReset, $showRequest] = ['❌ Reset token missing. Please request a new reset link.', false, true];
            } elseif ($new === '' || $confirm === '') {
                $message = '❌ Please fill in all fields.';
            } elseif ($new !== $confirm) {
                $message = '❌ Passwords do not match.';
            } elseif (strlen($new) < 8) {
                $message = '❌ Password must be at least 8 characters.';
            } elseif ($email = $this->resetEmail($token)) {
                Db::exec('UPDATE users SET password_hash = ?, verification_token = NULL, verification_expires = NULL WHERE email = ?', [password_hash($new, PASSWORD_BCRYPT), $email]);
                $userId = Db::val('SELECT user_id FROM users WHERE email = ?', [$email]);
                if ($userId !== null) {
                    $this->auth->afterPasswordChange((string) $userId, false);
                    Db::exec('UPDATE users SET failed_login_attempts = 0 WHERE user_id = ?', [(string) $userId]);
                }
                session()->forget(['reset_token', 'reset_email']);
                [$message, $type, $showReset, $showRequest] = ['✅ Password updated successfully! You can now log in.', 'success', false, false];
            } else {
                [$message, $showReset, $showRequest] = ['❌ Reset token expired or invalid.', false, true];
            }
            $resetToken = $showReset ? $token : '';
        } elseif (! $request->isMethod('post') && $request->filled('token')) {
            $token = trim((string) $request->query('token'));
            if ($email = $this->resetEmail($token)) {
                session()->put(['reset_token' => $token, 'reset_email' => $email]);
                [$showReset, $showRequest, $message, $type, $resetToken] = [true, false, '✅ Valid reset link. Please enter your new password.', 'success', $token];
            } else {
                [$message, $type] = ['❌ Invalid or expired reset link.', 'error'];
            }
        } elseif ($request->isMethod('post') && $request->has('send_reset')) {
            $email = trim((string) $request->input('email', ''));
            $type = 'error';
            if ($email === '') {
                $message = '❌ Please enter your email.';
            } elseif (RateLimit::hit('staff_forgot', 10, 3600, (string) $request->ip()) || RateLimit::hit('staff_forgot_email', 3, 3600, 'email:'.substr(hash('sha256', mb_strtolower($email)), 0, 32))) {
                $message = '❌ Too many reset requests. Please try again in an hour.';
            } else {
                $user = Db::one('SELECT user_id, username FROM users WHERE email = ? AND is_active = 1', [$email]);
                $ok = true;
                if ($user) {
                    // Same answer whether or not the email has an account, so this form cannot find staff emails.
                    $token = bin2hex(random_bytes(32));
                    Db::exec('UPDATE users SET verification_token = NULL, verification_expires = NULL WHERE email = ?', [$email]);
                    Db::exec('UPDATE users SET verification_token = ?, verification_expires = ? WHERE email = ?', [hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600), $email]);
                    $ok = AuthMail::passwordReset($email, (string) $user['username'], rtrim((string) config('app.url'), '/').'/shared/user/forgot-password.php?token='.$token);
                }
                [$message, $type, $showRequest] = $ok ? ['✅ If that email has an account, we sent a reset link. Check your email.', 'success', false] : ['❌ Failed to send email.', 'error', true];
            }
        }

        return response()->view('auth.forgot-password', ['message' => $message, 'messageType' => $type, 'showResetForm' => $showReset,
            'showRequestForm' => $showRequest, 'resetToken' => $resetToken, 'theme' => $request->cookie('theme') === 'dark' ? 'dark' : 'light']);
    }

    private function resetEmail(string $token): ?string
    {
        $hash = hash('sha256', $token);
        $user = Db::one('SELECT email, verification_expires FROM users WHERE verification_token = ?', [$hash]);
        if (! $user) {
            return null;
        }
        if (strtotime((string) $user['verification_expires']) > time()) {
            return (string) $user['email'];
        }
        Db::exec('UPDATE users SET verification_token = NULL, verification_expires = NULL WHERE verification_token = ?', [$hash]);

        return null;
    }

    /** Set or reset a password from a one-time password_resets link (new hires after HR1 Hire, invites). */
    public function reset(Request $request): Response
    {
        $token = (string) $request->query('token', '');
        $row = $token !== '' ? Db::one('SELECT r.user_id, r.expires_at, u.username, u.is_active FROM password_resets r JOIN users u ON u.user_id = r.user_id WHERE r.token = ?', [hash('sha256', $token)]) : null;
        $valid = $row && strtotime((string) $row['expires_at']) >= time() && (int) $row['is_active'];
        $message = '';
        $done = false;
        if ($valid && $request->isMethod('post')) {
            $new = (string) $request->input('new_password', '');
            $confirm = (string) $request->input('confirm_password', '');
            if ($new === '' || $confirm === '') {
                $message = 'All fields are required.';
            } elseif ($new !== $confirm) {
                $message = 'Passwords do not match.';
            } elseif (strlen($new) < 8) {
                $message = 'Password must be at least 8 characters long.';
            } else {
                Db::exec('UPDATE users SET password_hash = ? WHERE user_id = ?', [password_hash($new, PASSWORD_BCRYPT), $row['user_id']]);
                // The link was emailed, so the address is proven; a one-time password from HR is replaced too.
                Db::exec('UPDATE users SET is_verified = 1, must_change_password = 0, temp_password_expires = NULL WHERE user_id = ?', [$row['user_id']]);
                $this->auth->afterPasswordChange((string) $row['user_id'], false);
                Db::exec('DELETE FROM password_resets WHERE token = ?', [hash('sha256', $token)]);
                [$message, $done] = ['Your password has been saved. You can now sign in.', true];
            }
        }

        return response()->view('auth.reset-password', ['linkValid' => $valid, 'done' => $done, 'message' => $message, 'messageType' => $done ? 'success' : 'error',
            'row' => $row, 'invite' => $request->has('invite'), 'theme' => $request->cookie('theme') === 'dark' ? 'dark' : 'light',
            'inputClass' => 'ui-input w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200 text-black dark:text-white bg-white dark:bg-gray-900 placeholder:text-gray-500 dark:placeholder:text-gray-400']);
    }

    /** The emailed link that verifies a new account. */
    public function verifyEmail(Request $request): RedirectResponse
    {
        $token = (string) $request->query('token', '');
        if ($token === '') {
            $message = '❌ No verification token provided.';
        } else {
            $user = Db::one('SELECT user_id FROM users WHERE verification_token = ? AND verification_expires > NOW() AND is_verified = 0', [hash('sha256', $token)]);
            if ($user) {
                Db::exec('UPDATE users SET is_verified = 1, verification_token = NULL, verification_expires = NULL WHERE user_id = ?', [$user['user_id']]);
                $message = '✅ Your email has been successfully verified! You can now log in to your account.';
            } else {
                $message = '❌ Invalid or expired verification link. Please request a new verification email.';
            }
        }

        return redirect('/index.php')->with('auth_message', $message);
    }

    /**
     * "This wasn't me" from a new-sign-in email. Opening the link only shows a button (email scanners open links).
     * Pressing it (once, for 7 days): every session ends, every trusted browser and remember-me cookie stops working.
     */
    public function notMe(Request $request): Response
    {
        $alertId = (string) $request->input('alert', '');
        $key = (string) $request->input('key', '');
        $alert = null;
        if (preg_match('/^[a-f0-9]{32}$/', $alertId) && preg_match('/^[a-f0-9]{64}$/', $key) && $this->auth->ready()) {
            $alert = Db::one('SELECT a.*, a.expires_at > NOW() AS fresh, DATE_FORMAT(a.created_at, "%b %e, %Y %l:%i %p") AS when_text FROM login_alerts a WHERE a.alert_id = ?', [$alertId]);
            if ($alert && ! hash_equals((string) $alert['token_hash'], hash('sha256', $key))) {
                $alert = null;
            }
        }
        $state = ! $alert ? 'invalid' : ($alert['used_at'] !== null ? 'used' : (! $alert['fresh'] ? 'expired' : 'ask'));
        if ($state === 'ask' && $request->isMethod('post') && Db::exec('UPDATE login_alerts SET used_at = NOW() WHERE alert_id = ? AND used_at IS NULL', [$alertId]) === 1) {
            $userId = (string) $alert['user_id'];
            $ended = $this->auth->endSessions($userId, 'not_me');
            Db::exec('UPDATE user_devices SET revoked_at = NOW(), remember_hash = NULL, remember_prev_hash = NULL, remember_until = NULL WHERE user_id = ? AND revoked_at IS NULL', [$userId]);
            $this->audit->log('auth.not_me', [], ['module' => 'auth', 'status' => 'failed', 'target_user_id' => $userId,
                'description' => '"This wasn\'t me" for the sign-in on '.$alert['label'].' (IP '.$alert['ip_address'].'): '.$ended.' session(s) signed out and all trusted browsers removed',
                'actor' => ['user_id' => $userId, 'type' => 'user', 'name' => 'Account owner (email link)', 'role' => null]]);
            $this->auth->notify($userId, $alertId, 'Your account was signed out everywhere',
                'You reported a sign-in on '.$alert['label'].' that was not you. Every browser was signed out. Change your password now.');
            Auth::logout();
            $request->session()->invalidate();
            $this->auth->clearCookie(LoginSecurity::REMEMBER_COOKIE);
            $state = 'done';
        }

        return response()->view('auth.not-me', ['state' => $state, 'alert' => $alert, 'alertId' => $alertId, 'key' => $key])
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function terms(): Response
    {
        return response()->view('auth.terms');
    }

    public function privacy(): Response
    {
        return response()->view('auth.privacy-policy');
    }
}
