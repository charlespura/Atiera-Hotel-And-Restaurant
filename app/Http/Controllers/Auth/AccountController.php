<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Auth\AccountRecords;
use App\Support\Auth\AuthMail;
use App\Support\Auth\LoginSecurity;
use App\Support\RateLimit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Sign-out and the account pages around sign-in (legacy logout.php and public/shared/user/*.php): keepalive,
 * forgot / reset password, verify email, "This wasn't me", terms and privacy.
 */
final class AccountController
{
    public function __construct(private LoginSecurity $auth, private AuditTrail $audit, private AccountRecords $records) {}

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

            return AuthPage::render('sign-out', ['dashboard' => route('shared.dashboard', absolute: false)]);
        }
        if ($userId !== '') {
            $this->audit->log('auth.logout', [], ['module' => 'auth', 'description' => 'Signed out'.($timedOut ? ' (no activity for the session timeout)' : ''), 'target_user_id' => $userId]);
            try {
                $this->records->clearPresence($userId); // the Live Office stops showing their page
            } catch (Throwable) {
            }
        }
        try {
            if ($userId !== '') {
                $this->records->recordSignOut($userId);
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

        return redirect('/index.php'.($timedOut ? '?timeout='.$this->timeoutMinutes($request) : ''));
    }

    /** The minutes the "Still there?" box sent with timeout, so the sign-in page can name them; 1 (no number) otherwise. */
    private function timeoutMinutes(Request $request): int
    {
        $minutes = (int) $request->input('timeout');

        return $minutes >= LoginSecurity::IDLE_MIN_MINUTES && $minutes <= LoginSecurity::IDLE_MAX_MINUTES ? $minutes : 1;
    }

    /** "Stay signed in" and the activity ping: session.checks already reset the idle timer. */
    public function keepalive(Request $request): JsonResponse
    {
        $permissions = app(Access::class)->for(User::signedIn($request))['permissions'];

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
                $userId = $this->records->resetPasswordByEmail($email, password_hash($new, PASSWORD_BCRYPT));
                if ($userId !== null) {
                    $this->auth->afterPasswordChange($userId, false);
                    $this->records->clearFailedAttempts($userId);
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
                $user = $this->records->activeByEmail($email);
                $ok = true;
                if ($user) {
                    // Same answer whether or not the email has an account, so this form cannot find staff emails.
                    $token = bin2hex(random_bytes(32));
                    $this->records->startPasswordReset($email, hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600));
                    $ok = AuthMail::passwordReset($email, (string) $user['username'], rtrim((string) config('app.url'), '/').'/shared/user/forgot-password.php?token='.$token);
                }
                [$message, $type, $showRequest] = $ok ? ['✅ If that email has an account, we sent a reset link. Check your email.', 'success', false] : ['❌ Failed to send email.', 'error', true];
            }
        }

        return AuthPage::render('forgot-password', ['message' => $message, 'messageType' => $type, 'showResetForm' => $showReset,
            'showRequestForm' => $showRequest, 'resetToken' => $resetToken]);
    }

    private function resetEmail(string $token): ?string
    {
        $hash = hash('sha256', $token);
        $user = $this->records->byResetToken($hash);
        if (! $user) {
            return null;
        }
        if (strtotime((string) $user['verification_expires']) > time()) {
            return (string) $user['email'];
        }
        $this->records->clearResetToken($hash);

        return null;
    }

    /** Set or reset a password from a one-time password_resets link (new hires after HR1 Hire, invites). */
    public function reset(Request $request): Response
    {
        $token = (string) $request->query('token', '');
        $row = $token !== '' ? $this->records->setPasswordLink(hash('sha256', $token)) : null;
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
                // The link was emailed, so the address is proven; a one-time password from HR is replaced too.
                $this->records->setPasswordFromLink((string) $row['user_id'], password_hash($new, PASSWORD_BCRYPT));
                $this->auth->afterPasswordChange((string) $row['user_id'], false);
                $this->records->deleteSetPasswordLink(hash('sha256', $token));
                [$message, $done] = ['Your password has been saved. You can now sign in.', true];
            }
        }

        return AuthPage::render('reset-password', [
            'linkValid' => $valid, 'done' => $done, 'message' => $message, 'invite' => $request->has('invite'),
            'username' => $valid && ! $done && $request->has('invite') ? $row['username'] : null,
        ]);
    }

    /** The emailed link that verifies a new account. */
    public function verifyEmail(Request $request): RedirectResponse
    {
        $token = (string) $request->query('token', '');
        if ($token === '') {
            $message = '❌ No verification token provided.';
        } else {
            if ($this->records->verifyEmail(hash('sha256', $token))) {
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
            $alert = $this->records->loginAlert($alertId);
            if ($alert && ! hash_equals((string) $alert['token_hash'], hash('sha256', $key))) {
                $alert = null;
            }
        }
        $state = ! $alert ? 'invalid' : ($alert['used_at'] !== null ? 'used' : (! $alert['fresh'] ? 'expired' : 'ask'));
        if ($state === 'ask' && $request->isMethod('post') && $this->records->useLoginAlert($alertId)) {
            $userId = (string) $alert['user_id'];
            $ended = $this->auth->endSessions($userId, 'not_me');
            $this->records->revokeAllDevices($userId);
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

        return AuthPage::render('not-me', [
            'state' => $state,
            'details' => $state === 'ask' ? array_intersect_key($alert, array_flip(['label', 'ip_address', 'method', 'when_text'])) : null,
            'alertId' => $state === 'ask' ? $alertId : null, 'alertKey' => $state === 'ask' ? $key : null,
        ]);
    }

    public function terms(): Response
    {
        return AuthPage::render('terms');
    }

    public function privacy(): Response
    {
        return AuthPage::render('privacy-policy');
    }
}
