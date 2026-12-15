<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Shared\HelpController;
use App\Shared\Helpdesk\SignInHelpService;
use App\Support\Auth\AuthMail;
use App\Support\Auth\LoginSecurity;
use App\Support\Db;
use App\Support\Navigation\Shell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Staff sign-in page (/ and /index.php; legacy app/Http/Controllers/Auth/LoginController.php, docs/login-security.md).
 *
 *   1. Password. 5 wrong tries lock the account for 5 minutes; 30 failed sign-ins from one IP address block it for
 *      15 minutes. reCAPTCHA appears after 2 failures. The password is checked before anything about the account is
 *      said, and an unknown name takes as long as a wrong password.
 *   2. Second step (skipped in local mode): 2FA on → the authenticator code (or a recovery code); 2FA off → a 6-digit
 *      email code, only on a browser this account has not trusted yet.
 *   3. LoginSecurity::completeLogin(): new session ID, session list, trusted browser, "new sign-in" alert.
 * Remember me signs in from its cookie, on the trusted browser it was given to, without these steps.
 */
final class LoginController
{
    private array $errors = [];

    private array $stepErrors = [];

    private string $stepNotice = '';

    private bool $showCaptcha = false;

    public function __construct(private LoginSecurity $auth) {}

    public function show(Request $request): Response|RedirectResponse
    {
        if (Auth::check()) {
            return redirect(Shell::DASHBOARD);
        }
        $notice = '';
        try {
            if ($this->auth->ready() && $this->auth->cookie(LoginSecurity::REMEMBER_COOKIE) !== null) {
                $device = $this->auth->rememberedUser();
                if ($device) {
                    $account = Db::one('SELECT is_active, is_verified FROM users WHERE user_id = ?', [$device['user_id']]);
                    if ($account && $account['is_active'] && ($account['is_verified'] || LoginSecurity::local())) {
                        return redirect($this->auth->completeLogin((string) $device['user_id'], 'remember me'), 303);
                    }
                    $this->auth->forgetDevice((string) $device['device_id']);
                    $this->auth->clearCookie(LoginSecurity::REMEMBER_COOKIE);
                }
            }
        } catch (Throwable $error) {
            Log::warning('Remember me sign-in failed: '.$error->getMessage());
        }
        if (! $this->auth->pending()) {
            if ($request->has('timeout')) {
                $minutes = (int) $request->query('timeout');
                $notice = $minutes >= 5 && $minutes <= 60 ? "You were signed out after $minutes minutes without activity." : 'You were signed out after a period without activity.';
            } elseif ($request->has('signedout')) {
                $notice = 'This browser was signed out from your account settings or after a password change. Please sign in again.';
            } elseif ($request->has('secured')) {
                $notice = 'Your account was signed out everywhere. Please sign in and change your password.';
            } elseif ($request->query('link') === 'expired') {
                $notice = 'That sign-in link expired or was already used. Make a new code and try again.';
            }
        }
        if ($message = session('auth_message')) {
            $notice = (string) $message;
        }

        return $this->page('', $notice);
    }

    public function submit(Request $request): Response|RedirectResponse
    {
        if (! $this->auth->ready()) {
            $this->errors[] = 'Sign-in is being updated. An administrator must import database/migrations/20261207_login_security.sql.';

            return $this->page('');
        }
        $action = (string) $request->input('action', 'login');
        $posted = '';
        try {
            $done = match ($action) {
                'login' => $this->password($request, $posted),
                'verify_2fa' => $this->twoFactor($request),
                'verify_device' => $this->emailCode($request),
                'resend_code' => $this->resend(),
                default => null,
            };
            if ($action === 'cancel') {
                $this->auth->clearPending();
            }
            if (is_string($done)) {
                return redirect($done, 303);
            }
        } catch (Throwable $error) {
            Log::error('Sign-in failed: '.$error->getMessage().' in '.$error->getFile().':'.$error->getLine());
            $this->errors[] = 'Sign-in is not available right now. Please try again in a minute.';
        }

        return $this->page($posted);
    }

    /** Step 1. Returns where to go when signed in, else null. */
    private function password(Request $request, string &$posted): ?string
    {
        $auth = $this->auth;
        $posted = mb_substr(trim((string) $request->input('username', '')), 0, 254);
        $password = (string) $request->input('password', '');
        $ip = $auth->ip();
        $auth->clearPending();
        $local = LoginSecurity::local();

        if ($posted === '' || $password === '') {
            $this->errors[] = 'Enter your email or username and your password.';
        } elseif ($seconds = $auth->ipLocked($ip)) {
            $this->errors[] = 'Too many failed sign-ins from this network. Try again in '.LoginSecurity::minutes($seconds).'.';
            $auth->recordAttempt(null, $posted, 'LOCKED');
        } else {
            $user = $auth->findUser($posted);
            $userId = $user['user_id'] ?? null;
            if ($seconds = $auth->accountLocked($userId, $posted)) {
                $this->errors[] = 'Too many failed attempts. Try again in '.LoginSecurity::minutes($seconds).'.';
                $auth->recordAttempt($userId, $posted, 'LOCKED');
            } elseif (! $local && $auth->captchaNeeded($userId, $posted) && ! $auth->captchaOk($request->input('g-recaptcha-response', ''))) {
                $this->errors[] = 'Please tick "I\'m not a robot" and try again.';
                $this->showCaptcha = true;
            } elseif (! password_verify($password, (string) ($user['password_hash'] ?? LoginSecurity::DUMMY_HASH)) || ! $user) {
                $lock = $auth->recordAttempt($userId, $posted, 'FAILED');
                $this->errors[] = $lock === 'account' ? 'Too many failed attempts. Try again in '.LoginSecurity::minutes(LoginSecurity::ACCOUNT_MINUTES * 60).'.'
                    : ($lock === 'ip' ? 'Too many failed sign-ins from this network. Try again in '.LoginSecurity::minutes(LoginSecurity::IP_MINUTES * 60).'.'
                    : 'Invalid username or password.');
                if ($userId) {
                    Db::exec("INSERT INTO user_logins (user_id, login_time, ip_address, user_agent, login_status) VALUES (?, NOW(), ?, ?, 'FAILED')", [$userId, $ip, $auth->userAgent()]);
                    Db::exec('UPDATE users SET failed_login_attempts = failed_login_attempts + 1, last_failed_login = NOW() WHERE user_id = ?', [$userId]);
                }
            } elseif (! $user['is_active']) {
                $this->errors[] = 'This account is turned off. Please contact HR.';
            } elseif (! $user['is_verified'] && ! $local) {
                $token = bin2hex(random_bytes(32));
                Db::exec('UPDATE users SET verification_token = ?, verification_expires = NOW() + INTERVAL 24 HOUR WHERE user_id = ?', [hash('sha256', $token), $userId]);
                AuthMail::verifyEmail((string) $user['email'], (string) $user['username'], rtrim((string) config('app.url'), '/').'/shared/user/verify-email.php?token='.urlencode($token));
                Db::exec("INSERT INTO user_logins (user_id, login_time, ip_address, user_agent, login_status) VALUES (?, NOW(), ?, ?, 'NOT_VERIFIED')", [$userId, $ip, $auth->userAgent()]);
                $this->errors[] = 'Your email is not verified yet. We sent a new verification link to your email.';
            } elseif ($auth->oneTimePasswordExpired((string) $userId)) {
                $this->errors[] = 'Your one-time password has expired. Ask HR for a new one.';
            } elseif ((int) $user['role_count'] === 0) {
                $this->errors[] = 'Your account has no role yet. Please ask an administrator.';
            } elseif (empty($user['consent_accepted_at']) && ! $request->has('terms')) {
                $this->errors[] = 'Please agree to the Privacy Policy and Terms & Conditions to continue.';
            } else {
                $auth->recordAttempt($userId, $posted, 'SUCCESS');
                Db::exec('UPDATE users SET failed_login_attempts = 0, last_failed_login = NULL WHERE user_id = ?', [$userId]);

                return $this->afterPassword($user, $request->has('remember'), $request->has('terms'));
            }
        }
        if ($this->errors && ! $local) {
            $this->showCaptcha = $this->showCaptcha || $auth->captchaNeeded(null, $posted);
        }

        return null;
    }

    /** The second step for a correct password, or the finished sign-in. */
    private function afterPassword(array $user, bool $remember, bool $acceptTerms): ?string
    {
        $auth = $this->auth;
        $options = ['remember' => $remember, 'accept_terms' => $acceptTerms];
        if (LoginSecurity::local()) {
            // Local mode: no email or authenticator step; the browser is trusted so the device lists work.
            return $auth->completeLogin((string) $user['user_id'], 'password', $options + ['trust_device' => true]);
        }
        if (! empty($user['two_factor_enabled'])) {
            $auth->startPending((string) $user['user_id'], '2fa', $remember, $acceptTerms, (string) $user['username']);

            return null;
        }
        if ($auth->currentDevice((string) $user['user_id'])) {
            return $auth->completeLogin((string) $user['user_id'], 'password', $options);
        }
        $auth->startPending((string) $user['user_id'], 'email', $remember, $acceptTerms, (string) $user['username']);
        $sent = $auth->sendEmailCode((string) $user['user_id']);
        if (! $sent['sent']) {
            $this->stepErrors[] = 'The code could not be emailed. Try "Send a new code" in a minute.';
        } else {
            $this->stepNotice = 'We emailed a 6-digit code to your address.';
        }

        return null;
    }

    /** Step 2a: authenticator code or recovery code. */
    private function twoFactor(Request $request): ?string
    {
        $auth = $this->auth;
        $pending = $auth->pending();
        if (! $pending || $pending['step'] !== '2fa') {
            $this->errors[] = 'Your sign-in expired. Please sign in again.';
        } elseif ($seconds = $auth->accountLocked($pending['user_id'], '')) {
            $auth->clearPending();
            $this->errors[] = 'Too many wrong codes. Try again in '.LoginSecurity::minutes($seconds).'.';
        } else {
            $used = $auth->checkSecondFactor($pending['user_id'], trim((string) $request->input('2fa_code', '')), (string) $request->input('recovery_code', ''));
            if ($used) {
                return $auth->completeLogin($pending['user_id'], $used === 'app' ? 'authenticator app' : 'recovery code',
                    ['remember' => $pending['remember'], 'accept_terms' => $pending['accept_terms'], 'trust_device' => true]);
            }
            if ($auth->recordAttempt($pending['user_id'], $pending['username'], 'FAILED')) {
                $auth->clearPending();
                $this->errors[] = 'Too many wrong codes. Try again in '.LoginSecurity::minutes(LoginSecurity::ACCOUNT_MINUTES * 60).'.';
            } else {
                $this->stepErrors[] = 'That code did not work. Check the newest code in your app and try again.';
            }
        }

        return null;
    }

    /** Step 2b: the email code. */
    private function emailCode(Request $request): ?string
    {
        $auth = $this->auth;
        $pending = $auth->pending();
        if (! $pending || $pending['step'] !== 'email') {
            $this->errors[] = 'Your sign-in expired. Please sign in again.';
        } elseif ($seconds = $auth->accountLocked($pending['user_id'], '')) {
            $auth->clearPending();
            $this->errors[] = 'Too many wrong codes. Try again in '.LoginSecurity::minutes($seconds).'.';
        } else {
            $left = 0;
            $result = $auth->checkEmailCode($pending['user_id'], (string) $request->input('verification_code', ''), $left);
            if ($result === 'ok') {
                return $auth->completeLogin($pending['user_id'], 'email code', ['remember' => $pending['remember'], 'accept_terms' => $pending['accept_terms'], 'trust_device' => true]);
            }
            if ($result === 'wrong') {
                if ($auth->recordAttempt($pending['user_id'], $pending['username'], 'FAILED')) {
                    $auth->clearPending();
                    $this->errors[] = 'Too many wrong codes. Try again in '.LoginSecurity::minutes(LoginSecurity::ACCOUNT_MINUTES * 60).'.';
                } else {
                    $this->stepErrors[] = 'That code is not right. '.$left.' '.($left === 1 ? 'try' : 'tries').' left.';
                }
            } elseif ($result === 'too_many') {
                $auth->recordAttempt($pending['user_id'], $pending['username'], 'FAILED');
                $auth->clearPending();
                $this->errors[] = 'Too many wrong codes. Please sign in again to get a new code.';
            } else {
                $this->stepErrors[] = 'This code expired. Tap "Send a new code".';
            }
        }

        return null;
    }

    /** A new email code, once a minute. */
    private function resend(): ?string
    {
        $pending = $this->auth->pending();
        if (! $pending || $pending['step'] !== 'email') {
            $this->errors[] = 'Your sign-in expired. Please sign in again.';
        } elseif ((int) $pending['sent_at'] > time() - 60) {
            $this->stepErrors[] = 'Please wait '.(60 - (time() - (int) $pending['sent_at'])).' seconds before asking for another code.';
        } else {
            $sent = $this->auth->sendEmailCode($pending['user_id']);
            session()->put('auth_pending.sent_at', time());
            session()->put('auth_pending.started', time());
            $sent['sent'] ? $this->stepNotice = 'We emailed you a new code. The old one no longer works.' : $this->stepErrors[] = 'The code could not be emailed. Please try again later.';
        }

        return null;
    }

    private function page(string $posted, string $notice = ''): Response
    {
        $pending = $this->auth->pending();
        $step = $pending['step'] ?? null;
        $seconds = 0;
        try {
            if ($step === 'email') {
                $seconds = (int) Db::val('SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), login_verification_expires_at)) AS s FROM users WHERE user_id = ?', [$pending['user_id']]);
            }
            if (! LoginSecurity::local() && ! $this->showCaptcha && $this->auth->ready()) {
                $this->showCaptcha = $this->auth->captchaNeeded();
            }
        } catch (Throwable $error) {
            Log::warning('Sign-in page check failed: '.$error->getMessage());
        }

        return AuthPage::render('login', [
            'deviceDays' => LoginSecurity::DEVICE_DAYS, 'totpSeconds' => 30 - time() % 30,
            'captchaKey' => $this->showCaptcha ? config('services.recaptcha.site_key') : null,
            'loginErrors' => $this->errors, 'stepErrors' => $this->stepErrors, 'notice' => $this->errors ? '' : $notice, 'stepNotice' => $this->stepNotice,
            'postedUsername' => $posted, 'loginStep' => $step, 'codeSecondsLeft' => $seconds,
            'support' => $this->support(), 'issues' => SignInHelpService::ISSUES, 'demos' => $this->demos(),
        ]);
    }

    /**
     * The IT helpdesk contact for the sign-in help drawer. A sample address left in .env (example.com, a .test domain, ...)
     * would send people nowhere, so it is not shown.
     *
     * @return array{email: string|null, phone: string, hours: string}
     */
    private function support(): array
    {
        $support = config('atiera.sign_in_support');
        $email = filter_var(trim((string) $support['email']), FILTER_VALIDATE_EMAIL);
        if ($email && preg_match('/@(?:[^@]+\.)?(?:example\.(?:com|net|org)|[^@.]+\.(?:example|test|invalid|localhost))$/i', $email)) {
            $email = false;
        }

        return ['email' => $email ?: null, 'phone' => trim((string) $support['phone']), 'hours' => trim((string) $support['hours'])];
    }

    /**
     * The walkthrough videos for the sign-in page, story first.
     *
     * @return list<array<string, mixed>>
     */
    private function demos(): array
    {
        return array_values(array_map(
            static fn (array $demo): array => $demo + ['download' => $demo['key'] === 'story' ? 'Atiera-HR3-Story.mp4' : 'Atiera-HR3-Demonstration.mp4'],
            HelpController::demos(),
        ));
    }
}
