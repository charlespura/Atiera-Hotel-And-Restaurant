<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Models\User;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\FieldCrypto;
use App\Shared\Navigation\Shell;
use App\Support\Notifications\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;
use Throwable;

/**
 * Staff sign-in security (legacy app/System/login-security.php, docs/login-security.md).
 *
 * Every way of signing in (password, remember me, passkey, Quick sign-in, QR) ends in completeLogin(), which gives the
 * browser a new session ID, records the session (Sign-in & security lists and ends them), remembers the browser when
 * it was verified, and sends a "new sign-in" alert for browsers this account has not trusted.
 *
 * Cookies (HttpOnly, SameSite=Lax, Secure on HTTPS, not encrypted by Laravel so the legacy values keep working):
 *   atiera_device = "<browser id>.<secret>"  trusted browser: no email code for 30 days. Several accounts can trust it.
 *   remember_me   = "<device id>.<secret>"   stay signed in for 30 days; the secret changes on every use, and an old
 *                                            secret coming back means the cookie was copied: that browser is removed.
 * Only SHA-256 hashes of the secrets are stored. Every time is worked out by MySQL (NOW() + INTERVAL).
 */
final class LoginSecurity
{
    public const ACCOUNT_LIMIT = 5;

    public const ACCOUNT_MINUTES = 5;

    public const IP_LIMIT = 30;

    public const IP_MINUTES = 15;

    public const CAPTCHA_AFTER = 2;

    public const CODE_TRIES = 5;

    public const DEVICE_DAYS = 30;

    public const REMEMBER_DAYS = 30;

    public const PENDING_SECONDS = 600;

    public const DEVICE_COOKIE = 'atiera_device';

    public const REMEMBER_COOKIE = 'remember_me';

    /** Compared against when the name matches no account, so a wrong name takes as long as a wrong password. */
    public const DUMMY_HASH = '$2y$10$e0viWYtV69BD7Ct6WSdtC.Bo9d4VmTD9a/GdT.Q/fZAp4dsBsfRqm';

    public const TWO_FACTOR_PERMISSION = 'security.2fa.required';

    public const IDLE_DEFAULT_MINUTES = 15;

    public const IDLE_MIN_MINUTES = 5;

    public const IDLE_MAX_MINUTES = 60;

    public const IDLE_STRICT_MAX_MINUTES = 15;

    /** @var array<string, string|null> Cookies set during this request, so later reads see them (legacy wrote $_COOKIE). */
    private array $cookies = [];

    private ?bool $ready = null;

    public function __construct(private AuditTrail $audit, private Notifier $notifier, private FieldCrypto $crypto) {}

    /* ---------- small helpers ---------- */

    private function request(): Request
    {
        return request();
    }

    public static function local(): bool
    {
        return app()->environment('local');
    }

    public function ip(): string
    {
        return substr((string) ($this->request()->ip() ?? 'unknown'), 0, 45);
    }

    public function userAgent(): string
    {
        return substr((string) $this->request()->userAgent(), 0, 255);
    }

    /** "Chrome on macOS", "Safari on iPhone", … from a User-Agent string. */
    public function deviceLabel(?string $userAgent = null): string
    {
        $ua = $userAgent ?? (string) $this->request()->userAgent();
        $browser = match (true) {
            str_contains($ua, 'Edg/') || str_contains($ua, 'EdgA/') || str_contains($ua, 'EdgiOS/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser/') => 'Samsung Internet',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS/') => 'Firefox',
            str_contains($ua, 'CriOS/') || str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Browser',
        };
        $system = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'an unknown system',
        };

        return $browser.' on '.$system;
    }

    public function cookie(string $name): ?string
    {
        if (array_key_exists($name, $this->cookies)) {
            return $this->cookies[$name];
        }
        $value = $this->request()->cookies->get($name);

        return is_string($value) ? $value : null;
    }

    public function setCookie(string $name, string $value, int $expires): void
    {
        $minutes = (int) ceil(($expires - time()) / 60);
        Cookie::queue(Cookie::make($name, $value, $minutes, '/', null, $this->request()->isSecure(), true, false, 'lax'));
        $this->cookies[$name] = $expires > time() ? $value : null;
    }

    public function clearCookie(string $name): void
    {
        if ($this->cookie($name) !== null) {
            Cookie::queue(Cookie::forget($name));
            $this->cookies[$name] = null;
        }
    }

    /**
     * "<32 hex>.<64 hex>" → [id, secret], or [null, null].
     *
     * @return array{string|null, string|null}
     */
    public static function splitCookie(mixed $value): array
    {
        if (! is_string($value) || ! preg_match('/^([a-f0-9]{32})\.([a-f0-9]{64})$/', $value, $m)) {
            return [null, null];
        }

        return [$m[1], $m[2]];
    }

    /** "2 minutes", "1 minute". */
    public static function minutes(int $seconds): string
    {
        $minutes = max(1, (int) ceil($seconds / 60));

        return $minutes.' minute'.($minutes === 1 ? '' : 's');
    }

    /** True once the login security tables exist (checked once per request). */
    public function ready(): bool
    {
        if ($this->ready === null) {
            try {
                $this->ready = (bool) Db::val("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'user_sessions'");
            } catch (Throwable) {
                $this->ready = false;
            }
        }

        return $this->ready;
    }

    /**
     * The Super Admin's idle timeout in minutes (5–60; at most 15 for accounts that must use 2FA).
     *
     * @param array<mixed> $permissions
     */
    public function idleMinutes(array $permissions = []): int
    {
        $minutes = self::IDLE_DEFAULT_MINUTES;
        try {
            $value = Db::val('SELECT setting_value FROM system_settings WHERE setting_key = ?', ['session_idle_minutes']);
            if (is_numeric($value)) {
                $minutes = max(self::IDLE_MIN_MINUTES, min(self::IDLE_MAX_MINUTES, (int) $value));
            }
        } catch (Throwable $exception) {
            Log::notice('Could not load the idle timeout setting; using the default.', ['exception' => $exception]);
        }

        return isset($permissions[self::TWO_FACTOR_PERMISSION]) ? min($minutes, self::IDLE_STRICT_MAX_MINUTES) : $minutes;
    }

    /* ---------- failed attempts, locks and reCAPTCHA ---------- */

    /** Seconds until the account lock ends, or 0. By account when it exists, else by the name typed. */
    public function accountLocked(?string $userId, string $username): int
    {
        [$column, $value] = $userId ? ['user_id', $userId] : ['username_attempted', mb_strtolower(mb_substr($username, 0, 64))];
        $seconds = Db::val("SELECT TIMESTAMPDIFF(SECOND, NOW(), MAX(lock_expires_at)) AS seconds FROM login_attempts
                             WHERE $column = ? AND lock_scope = 'account' AND lock_expires_at > NOW()", [$value]);

        return max(0, (int) $seconds);
    }

    public function ipLocked(string $ip): int
    {
        $seconds = Db::val("SELECT TIMESTAMPDIFF(SECOND, NOW(), MAX(lock_expires_at)) AS seconds FROM login_attempts
                             WHERE ip_address = ? AND lock_scope = 'ip' AND lock_expires_at > NOW()", [$ip]);

        return max(0, (int) $seconds);
    }

    public function failures(string $column, string $value, int $minutes): int
    {
        if (! in_array($column, ['user_id', 'username_attempted', 'ip_address'], true) || $value === '') {
            return 0;
        }

        return (int) Db::val("SELECT COUNT(*) AS n FROM login_attempts WHERE $column = ? AND attempt_status = 'FAILED'
                               AND attempt_time > NOW() - INTERVAL $minutes MINUTE", [$value]);
    }

    /** Save one attempt (SUCCESS, FAILED or LOCKED). Returns 'account' or 'ip' when this failure started a lock. */
    public function recordAttempt(?string $userId, string $username, string $status): ?string
    {
        $ip = $this->ip();
        $name = mb_strtolower(mb_substr($username, 0, 64));
        $scope = null;
        $minutes = null;
        if ($status === 'FAILED') {
            $accountFailures = $userId ? $this->failures('user_id', $userId, self::ACCOUNT_MINUTES) : $this->failures('username_attempted', $name, self::ACCOUNT_MINUTES);
            if ($accountFailures + 1 >= self::ACCOUNT_LIMIT) {
                [$scope, $minutes] = ['account', self::ACCOUNT_MINUTES];
            } elseif ($this->failures('ip_address', $ip, self::IP_MINUTES) + 1 >= self::IP_LIMIT) {
                [$scope, $minutes] = ['ip', self::IP_MINUTES];
            }
        }
        if ($scope) {
            Db::exec("INSERT INTO login_attempts (user_id, username_attempted, ip_address, user_agent, attempt_time, attempt_status, lock_expires_at, lock_scope)
                      VALUES (?, ?, ?, ?, NOW(), ?, NOW() + INTERVAL $minutes MINUTE, ?)", [$userId, $name, $ip, $this->userAgent(), $status, $scope]);
        } else {
            Db::exec('INSERT INTO login_attempts (user_id, username_attempted, ip_address, user_agent, attempt_time, attempt_status)
                      VALUES (?, ?, ?, ?, NOW(), ?)', [$userId, $name, $ip, $this->userAgent(), $status]);
        }
        if ($status !== 'SUCCESS') {
            $this->audit->log($status === 'LOCKED' ? 'auth.login.locked' : 'auth.login.failed', ['username' => $name, 'account_found' => $userId !== null, 'lock' => $scope], [
                'module' => 'auth',
                'status' => 'failed',
                'description' => ($status === 'LOCKED' ? 'Sign-in blocked (locked) for "' : 'Failed sign-in for "').$name.'"'
                    .($scope ? ' · '.($scope === 'ip' ? 'this IP address' : 'the account')." locked for $minutes minutes" : ''),
                'target_user_id' => $userId,
                'actor' => ['user_id' => null, 'type' => 'guest', 'name' => $name !== '' ? $name : 'Unknown', 'role' => null],
            ]);
        }

        return $scope;
    }

    /** reCAPTCHA shows after a couple of failures from this IP address or for this name. */
    public function captchaNeeded(?string $userId = null, string $username = ''): bool
    {
        $window = self::IP_MINUTES;
        if ($this->failures('ip_address', $this->ip(), $window) >= self::CAPTCHA_AFTER) {
            return true;
        }
        if ($userId && $this->failures('user_id', $userId, $window) >= self::CAPTCHA_AFTER) {
            return true;
        }

        return $username !== '' && $this->failures('username_attempted', mb_strtolower(mb_substr($username, 0, 64)), $window) >= self::CAPTCHA_AFTER;
    }

    /** Asks Google whether the reCAPTCHA answer is real. Fails closed. */
    public function captchaOk(mixed $response): bool
    {
        $secret = (string) config('services.recaptcha.secret_key');
        if (! is_string($response) || $response === '' || $secret === '') {
            if ($secret === '') {
                Log::error('RECAPTCHA_SECRET_KEY is missing from .env: sign-ins that need reCAPTCHA will fail.');
            }

            return false;
        }
        try {
            $result = Http::asForm()->timeout(10)->post('https://www.google.com/recaptcha/api/siteverify', ['secret' => $secret, 'response' => $response, 'remoteip' => $this->ip()])->json();
        } catch (Throwable $error) {
            Log::warning('reCAPTCHA check failed: '.$error->getMessage());

            return false;
        }

        return ! empty($result['success']);
    }

    /* ---------- accounts ---------- */

    /** @return array<string, mixed>|null */
    public function findUser(string $login): ?array
    {
        return Db::one('SELECT u.user_id, u.username, u.email, u.password_hash, u.is_active, u.is_verified, u.consent_accepted_at,
                               u.two_factor_enabled, (SELECT COUNT(*) FROM user_roles ur WHERE ur.user_id = u.user_id) AS role_count
                          FROM users u WHERE u.username = ? OR u.email = ? LIMIT 1', [$login, $login]);
    }

    public function mustChangePassword(string $userId): bool
    {
        try {
            return (bool) Db::val('SELECT must_change_password FROM users WHERE user_id = ?', [$userId]);
        } catch (Throwable) {
            return false;
        }
    }

    public function oneTimePasswordExpired(string $userId): bool
    {
        try {
            $row = Db::one('SELECT must_change_password, temp_password_expires FROM users WHERE user_id = ?', [$userId]);
        } catch (Throwable) {
            return false;
        }

        return $row && (int) $row['must_change_password'] && $row['temp_password_expires'] !== null && strtotime((string) $row['temp_password_expires']) < time();
    }

    /** @return array<string, mixed>|null */
    public function loadUser(string $userId): ?array
    {
        return Db::one('SELECT u.user_id, u.username, u.email, u.is_active, u.two_factor_enabled,
                               (SELECT r.name FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = u.user_id ORDER BY r.name LIMIT 1) AS role_name,
                               e.employee_id, e.first_name, e.last_name, d.department_id, d.name AS department_name
                          FROM users u
                          LEFT JOIN employees e ON e.user_id = u.user_id
                          LEFT JOIN departments d ON d.department_id = e.department_id
                         WHERE u.user_id = ? LIMIT 1', [$userId]);
    }

    /** Shared demo accounts (demo.*) are never forced into 2FA and cannot turn it on. */
    public static function isDemoAccount(?string $username): bool
    {
        return str_starts_with(strtolower(trim((string) $username)), 'demo.');
    }

    /**
     * The roles of this person that make 2FA required (empty: not required, including for demo accounts).
     *
     * @return list<mixed>
     */
    public function twoFactorRequiredRoles(string $userId): array
    {
        $username = Db::val('SELECT username FROM users WHERE user_id = ?', [$userId]);
        if ($username === null || self::isDemoAccount((string) $username)) {
            return [];
        }

        return $this->twoFactorRoleNames($userId);
    }

    /** @return list<mixed> */
    public function twoFactorRoleNames(?string $userId = null): array
    {
        $sql = 'SELECT DISTINCT r.name FROM roles r
                  JOIN role_permissions rp ON rp.role_id = r.role_id
                  JOIN permissions p ON p.permission_id = rp.permission_id AND p.name = ?'
            .($userId === null ? '' : ' JOIN user_roles ur ON ur.role_id = r.role_id AND ur.user_id = ?')
            .' ORDER BY r.name';

        return array_column(Db::all($sql, $userId === null ? [self::TWO_FACTOR_PERMISSION] : [self::TWO_FACTOR_PERMISSION, $userId]), 'name');
    }

    /* ---------- authenticator app codes (TOTP) ---------- */

    /** The 30-second step a 6-digit code belongs to, or null. Accepts ±1 step; a step at or before $lastStep was used. */
    public function totpStep(string $secret, string $code, ?int $lastStep = null): ?int
    {
        $code = (string) preg_replace('/\D/', '', $code);
        if ($secret === '' || strlen($code) !== 6) {
            return null;
        }
        $totp = new Google2FA;
        $now = intdiv(time(), 30);
        for ($step = $now - 1; $step <= $now + 1; $step++) {
            if ($lastStep !== null && $step <= $lastStep) {
                continue;
            }
            try {
                if (hash_equals($totp->oathTotp($secret, $step), $code)) {
                    return $step;
                }
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    /** A new authenticator secret (32 base32 characters, as the legacy library made). */
    public static function newSecret(): string
    {
        return (new Google2FA)->generateSecretKey(32);
    }

    /** The secret encrypted with HR_DATA_KEY; stored as before when the key is unusable (logged). */
    public function secretStore(string $secret): string
    {
        try {
            return (string) $this->crypto->encrypt($secret);
        } catch (Throwable $error) {
            Log::error('2FA secret saved unencrypted: '.$error->getMessage());

            return $secret;
        }
    }

    public function secretRead(?string $stored): string
    {
        try {
            return (string) $this->crypto->decrypt($stored);
        } catch (Throwable $error) {
            Log::error('2FA secret could not be decrypted: '.$error->getMessage());

            return '';
        }
    }

    /** Checks an authenticator code or a recovery code and uses it up. Returns 'app', 'recovery' or null. */
    public function checkSecondFactor(string $userId, string $code, string $recoveryCode = ''): ?string
    {
        $user = Db::one('SELECT two_factor_secret, two_factor_last_step FROM users WHERE user_id = ? AND two_factor_enabled = 1', [$userId]);
        if (! $user) {
            return null;
        }
        if ($code !== '') {
            $step = $this->totpStep($this->secretRead($user['two_factor_secret']), $code, $user['two_factor_last_step'] === null ? null : (int) $user['two_factor_last_step']);
            if ($step !== null) {
                Db::exec('UPDATE users SET two_factor_last_step = ? WHERE user_id = ?', [$step, $userId]);

                return 'app';
            }

            return null;
        }
        $recoveryCode = trim($recoveryCode);
        if ($recoveryCode === '') {
            return null;
        }
        foreach (Db::all('SELECT id, code_hash FROM user_recovery_codes WHERE user_id = ? AND used = 0', [$userId]) as $row) {
            if (password_verify($recoveryCode, (string) $row['code_hash'])
                && Db::exec('UPDATE user_recovery_codes SET used = 1 WHERE id = ? AND used = 0', [$row['id']]) === 1) {
                return 'recovery';
            }
        }

        return null;
    }

    /**
     * Ten new one-time recovery codes (the old ones stop working), in plain text to show once.
     *
     * @return list<string>
     */
    public function newRecoveryCodes(string $userId): array
    {
        Db::exec('DELETE FROM user_recovery_codes WHERE user_id = ?', [$userId]);
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $code = bin2hex(random_bytes(4)).'-'.bin2hex(random_bytes(2));
            $id = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4));
            Db::exec('INSERT INTO user_recovery_codes (id, user_id, code_hash) VALUES (?, ?, ?)', [$id, $userId, password_hash($code, PASSWORD_DEFAULT)]);
            $codes[] = $code;
        }

        return $codes;
    }

    /* ---------- email codes for a browser this account has not trusted yet ---------- */

    /**
     * Sends a new 6-digit code (the old one stops working). 'dev_code' is returned in local mode for tests.
     *
     * @return array<string, bool|string|null>
     */
    public function sendEmailCode(string $userId): array
    {
        $email = Db::val('SELECT email FROM users WHERE user_id = ?', [$userId]);
        if ($email === null) {
            return ['sent' => false, 'dev_code' => null];
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Db::exec('UPDATE users SET login_verification_code = ?, login_verification_expires_at = NOW() + INTERVAL 10 MINUTE,
                         login_verification_attempts = 0 WHERE user_id = ?', [password_hash($code, PASSWORD_DEFAULT), $userId]);
        if (self::local()) {
            return ['sent' => true, 'dev_code' => $code];
        }

        return ['sent' => AuthMail::deviceCode((string) $email, $code, $this->deviceLabel(), 10), 'dev_code' => null];
    }

    /** 'ok', 'wrong' (tries left in $left), 'expired' or 'too_many' (the code is cancelled). */
    public function checkEmailCode(string $userId, string $code, ?int &$left = null): string
    {
        $row = Db::one('SELECT login_verification_code AS hash, login_verification_attempts AS tries,
                               login_verification_expires_at > NOW() AS fresh FROM users WHERE user_id = ?', [$userId]);
        if (! $row || empty($row['hash'])) {
            return 'expired';
        }
        if (! $row['fresh']) {
            Db::exec('UPDATE users SET login_verification_code = NULL, login_verification_expires_at = NULL WHERE user_id = ?', [$userId]);

            return 'expired';
        }
        $code = (string) preg_replace('/\D/', '', $code);
        if (strlen($code) === 6 && password_verify($code, (string) $row['hash'])) {
            Db::exec('UPDATE users SET login_verification_code = NULL, login_verification_expires_at = NULL, login_verification_attempts = 0 WHERE user_id = ?', [$userId]);

            return 'ok';
        }
        $tries = (int) $row['tries'] + 1;
        if ($tries >= self::CODE_TRIES) {
            Db::exec('UPDATE users SET login_verification_code = NULL, login_verification_expires_at = NULL, login_verification_attempts = 0 WHERE user_id = ?', [$userId]);

            return 'too_many';
        }
        Db::exec('UPDATE users SET login_verification_attempts = ? WHERE user_id = ?', [$tries, $userId]);
        $left = self::CODE_TRIES - $tries;

        return 'wrong';
    }

    /* ---------- the second step of a password sign-in, kept in the session ---------- */

    /** @return array<mixed>|null */
    public function pending(): ?array
    {
        $pending = $this->request()->session()->get('auth_pending');
        if (! is_array($pending) || (int) ($pending['started'] ?? 0) < time() - self::PENDING_SECONDS) {
            $this->request()->session()->forget('auth_pending');

            return null;
        }

        return $pending;
    }

    public function startPending(string $userId, string $step, bool $remember, bool $acceptTerms, string $username = ''): void
    {
        $this->request()->session()->put('auth_pending', ['user_id' => $userId, 'username' => $username, 'step' => $step, 'remember' => $remember,
            'accept_terms' => $acceptTerms, 'sent_at' => time(), 'started' => time()]);
    }

    public function clearPending(): void
    {
        $this->request()->session()->forget('auth_pending');
    }

    /* ---------- trusted browsers and Remember me ---------- */

    /** @return array<string, mixed>|null */
    public function currentDevice(string $userId): ?array
    {
        [$browserId, $secret] = self::splitCookie($this->cookie(self::DEVICE_COOKIE));
        if (! $browserId) {
            return null;
        }
        $hash = hash('sha256', $secret);
        foreach (Db::all('SELECT * FROM user_devices WHERE browser_id = ? AND user_id = ? AND revoked_at IS NULL AND trusted_until > NOW()', [$browserId, $userId]) as $row) {
            if (hash_equals((string) $row['token_hash'], $hash)) {
                return $row;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function trustDevice(string $userId): array
    {
        [$browserId, $secret] = self::splitCookie($this->cookie(self::DEVICE_COOKIE));
        if (! $browserId) {
            $browserId = bin2hex(random_bytes(16));
            $secret = bin2hex(random_bytes(32));
        }
        $days = self::DEVICE_DAYS;
        $row = $this->currentDevice($userId);
        if ($row) {
            Db::exec("UPDATE user_devices SET trusted_until = NOW() + INTERVAL $days DAY, last_used_at = NOW(), ip_address = ?, user_agent = ?, label = ?
                      WHERE device_id = ?", [$this->ip(), $this->userAgent(), $this->deviceLabel(), $row['device_id']]);
            $deviceId = $row['device_id'];
        } else {
            $deviceId = bin2hex(random_bytes(16));
            Db::exec("INSERT INTO user_devices (device_id, browser_id, user_id, token_hash, label, ip_address, user_agent, trusted_until, last_used_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, NOW() + INTERVAL $days DAY, NOW())",
                [$deviceId, $browserId, $userId, hash('sha256', $secret), $this->deviceLabel(), $this->ip(), $this->userAgent()]);
        }
        $this->setCookie(self::DEVICE_COOKIE, $browserId.'.'.$secret, time() + $days * 86400);

        return Db::one('SELECT * FROM user_devices WHERE device_id = ?', [$deviceId]);
    }

    /** @param array<string, mixed> $device */
    public function issueRemember(array $device, ?string $previousHash = null): void
    {
        $secret = bin2hex(random_bytes(32));
        $days = self::REMEMBER_DAYS;
        Db::exec("UPDATE user_devices SET remember_hash = ?, remember_prev_hash = ?, remember_rotated_at = NOW(),
                         remember_until = COALESCE(IF(? IS NULL, NULL, remember_until), NOW() + INTERVAL $days DAY)
                   WHERE device_id = ?", [hash('sha256', $secret), $previousHash, $previousHash, $device['device_id']]);
        $until = Db::val('SELECT UNIX_TIMESTAMP(remember_until) AS t FROM user_devices WHERE device_id = ?', [$device['device_id']]);
        $this->setCookie(self::REMEMBER_COOKIE, $device['device_id'].'.'.$secret, (int) ($until ?? (time() + $days * 86400)));
    }

    public function forgetDevice(string $deviceId): void
    {
        Db::exec('UPDATE user_devices SET remember_hash = NULL, remember_prev_hash = NULL, remember_until = NULL WHERE device_id = ?', [$deviceId]);
    }

    /**
     * The account a valid remember-me cookie signs in, or null. It works only on the browser it was given to. An old
     * secret coming back after it changed means someone copied the cookie: that browser is removed and signed out.
     *
     * @return array<string, mixed>|null
     */
    public function rememberedUser(): ?array
    {
        [$deviceId, $secret] = self::splitCookie($this->cookie(self::REMEMBER_COOKIE));
        if (! $deviceId) {
            $this->clearCookie(self::REMEMBER_COOKIE);

            return null;
        }
        $device = Db::one('SELECT *, remember_rotated_at > NOW() - INTERVAL 60 SECOND AS just_rotated FROM user_devices
                            WHERE device_id = ? AND revoked_at IS NULL AND trusted_until > NOW() AND remember_until > NOW()', [$deviceId]);
        $current = $device ? $this->currentDevice((string) $device['user_id']) : null;
        if (! $device || ! $current || $current['device_id'] !== $device['device_id'] || empty($device['remember_hash'])) {
            $this->clearCookie(self::REMEMBER_COOKIE);

            return null;
        }
        $hash = hash('sha256', $secret);
        if (hash_equals((string) $device['remember_hash'], $hash)) {
            $this->issueRemember($device, (string) $device['remember_hash']);

            return $device;
        }
        if (! empty($device['remember_prev_hash']) && $device['just_rotated'] && hash_equals((string) $device['remember_prev_hash'], $hash)) {
            return $device; // a second tab sent the cookie before the first tab's new one arrived
        }
        Db::exec('UPDATE user_devices SET revoked_at = NOW(), remember_hash = NULL, remember_prev_hash = NULL, remember_until = NULL WHERE device_id = ?', [$deviceId]);
        $this->endSessions((string) $device['user_id'], 'cookie_reused', null, $deviceId);
        $this->clearCookie(self::REMEMBER_COOKIE);
        $this->audit->log('auth.remember_reused', [], [
            'module' => 'auth', 'status' => 'failed', 'target_user_id' => $device['user_id'],
            'description' => 'An old "Remember me" cookie was used again: '.$device['label'].' was removed from trusted browsers and signed out',
            'actor' => ['user_id' => null, 'type' => 'guest', 'name' => 'Unknown', 'role' => null],
        ]);
        $this->notify((string) $device['user_id'], 'remember-'.$deviceId, 'A copied sign-in cookie was blocked',
            'Someone used an old "Remember me" cookie for your account ('.$device['label'].'). That browser was signed out. If this keeps happening, change your password.');

        return null;
    }

    /* ---------- sessions ---------- */

    public function sessionHash(?string $sessionId = null): string
    {
        return hash('sha256', $sessionId ?? $this->request()->session()->getId());
    }

    public function registerSession(string $userId, ?string $deviceId, string $method): void
    {
        Db::exec('INSERT INTO user_sessions (session_hash, user_id, device_id, method, label, ip_address, user_agent)
                  VALUES (?, ?, ?, ?, ?, ?, ?)
                  ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), device_id = VALUES(device_id), method = VALUES(method),
                                          last_seen_at = NOW(), ended_at = NULL, end_reason = NULL',
            [$this->sessionHash(), $userId, $deviceId, substr($method, 0, 40), $this->deviceLabel(), $this->ip(), $this->userAgent()]);
        $this->request()->session()->put('auth_seen_at', time());
    }

    public function endSession(string $sessionHash, string $reason): void
    {
        Db::exec('UPDATE user_sessions SET ended_at = NOW(), end_reason = ? WHERE session_hash = ? AND ended_at IS NULL', [$reason, $sessionHash]);
    }

    /** End a person's sessions (all, all but one, or one browser's). The browser is signed out on its next page. */
    public function endSessions(string $userId, string $reason, ?string $exceptHash = null, ?string $deviceId = null): int
    {
        $sql = 'UPDATE user_sessions SET ended_at = NOW(), end_reason = ? WHERE user_id = ? AND ended_at IS NULL';
        $params = [$reason, $userId];
        if ($exceptHash !== null) {
            $sql .= ' AND session_hash <> ?';
            $params[] = $exceptHash;
        }
        if ($deviceId !== null) {
            $sql .= ' AND device_id = ?';
            $params[] = $deviceId;
        }

        return Db::exec($sql, $params);
    }

    /** On every signed-in page: 'ok', 'ended' (signed out elsewhere or by "Wasn't me"), 'password' or '2fa'. */
    public function checkSession(string $userId): string
    {
        $session = $this->request()->session();
        if ($this->ready()) {
            try {
                $row = Db::one('SELECT user_id, ended_at FROM user_sessions WHERE session_hash = ?', [$this->sessionHash()]);
                if (! $row) {
                    $this->registerSession($userId, null, (string) $session->get('auth_method', 'password'));
                } elseif ($row['ended_at'] !== null || (string) $row['user_id'] !== $userId) {
                    return 'ended';
                } elseif ((int) $session->get('auth_seen_at', 0) < time() - 60) {
                    Db::exec('UPDATE user_sessions SET last_seen_at = NOW(), ip_address = ? WHERE session_hash = ?', [$this->ip(), $this->sessionHash()]);
                    $session->put('auth_seen_at', time());
                }
            } catch (Throwable $exception) {
                Log::warning('Session security check failed; keeping the session.', ['exception' => $exception]);
            }
        }
        if ($session->get('must_change_password')) {
            return 'password';
        }

        return $session->get('must_setup_2fa') ? '2fa' : 'ok';
    }

    /** After a password change or reset: other sessions end and remember-me stops everywhere. */
    public function afterPasswordChange(string $userId, bool $keepThisSession): void
    {
        if (! $this->ready()) {
            return;
        }
        $this->endSessions($userId, 'password_changed', $keepThisSession ? $this->sessionHash() : null);
        Db::exec('UPDATE user_devices SET remember_hash = NULL, remember_prev_hash = NULL, remember_until = NULL WHERE user_id = ?', [$userId]);
        if ($keepThisSession) {
            $this->clearCookie(self::REMEMBER_COOKIE);
        }
    }

    /* ---------- finishing a sign-in ---------- */

    /**
     * Sign this browser in as $userId; returns where to go next. Every sign-in method calls this after its own checks.
     * $method: "password", "authenticator app", "email code", "passkey", "remember me", "QR code", …
     * Options: remember, accept_terms, trust_device (the method proved this browser belongs to the person).
     *
     * @param array<string, mixed> $options
     */
    public function completeLogin(string $userId, string $method, array $options = []): string
    {
        $user = $this->loadUser($userId);
        $model = User::query()->find($userId);
        if (! $user || ! $user['is_active'] || ! $model) {
            throw new RuntimeException('This account cannot sign in.');
        }
        $ready = $this->ready();
        $knownDevice = $ready ? $this->currentDevice($userId) : null;

        // A new session ID: an ID someone planted in this browser before sign-in (session fixation) is now worthless.
        $session = $this->request()->session();
        $session->invalidate();
        Auth::login($model);
        $session->regenerateToken();
        $session->put([
            'employee_id' => $user['employee_id'],
            'username' => $user['username'],
            'user_name' => trim(($user['first_name'] ?? '').' '.($user['last_name'] ?? '')) ?: $user['username'],
            'department_id' => $user['department_id'] ?? '',
            'last_activity' => time(),
            'auth_method' => $method,
            'auth_at' => time(),
        ]);

        $device = $knownDevice;
        if ($ready) {
            if (! empty($options['trust_device']) || ! empty($options['remember'])) {
                $device = $this->trustDevice($userId);
            } elseif ($device) {
                Db::exec('UPDATE user_devices SET last_used_at = NOW() WHERE device_id = ?', [$device['device_id']]);
            }
            if (! empty($options['remember']) && $device) {
                $this->issueRemember($device);
            }
            $this->registerSession($userId, $device['device_id'] ?? null, $method);
        }

        Db::exec(! empty($options['accept_terms'])
            ? 'UPDATE users SET last_login = NOW(), consent_accepted_at = COALESCE(consent_accepted_at, NOW()) WHERE user_id = ?'
            : 'UPDATE users SET last_login = NOW() WHERE user_id = ?', [$userId]);
        Db::exec("INSERT INTO user_logins (user_id, login_time, ip_address, user_agent, login_status) VALUES (?, NOW(), ?, ?, 'SUCCESS')", [$userId, $this->ip(), $this->userAgent()]);

        if ($ready && ! $knownDevice && $method !== 'remember me') {
            $this->newSignInAlert($user, $method);
        }

        $requiredRoles = self::local() || ! empty($user['two_factor_enabled']) ? [] : $this->twoFactorRequiredRoles($userId);
        if ($requiredRoles) {
            $session->put('must_setup_2fa', $requiredRoles);
        }
        $mustChangePassword = $this->mustChangePassword($userId);
        if ($mustChangePassword) {
            $session->put('must_change_password', true);
        }

        $this->audit->log('auth.login', ['username' => $user['username'], 'via' => $method, 'remember_me' => ! empty($options['remember']),
            'new_browser' => ! $knownDevice, 'browser' => $this->deviceLabel()], [
                'module' => 'auth',
                'description' => 'Signed in with '.$method.(! empty($options['remember']) ? ' (remember me on)' : '').' · '.$this->deviceLabel(),
                'target_user_id' => $userId,
            ]);
        if ($ready && random_int(1, 50) === 1) {
            $this->cleanup();
        }

        return $mustChangePassword ? '/shared/user/change-password?first=1'
            : ($requiredRoles ? '/shared/user/security?setup=2fa' : Shell::DASHBOARD);
    }

    /** Old rows that nobody needs any more. */
    public function cleanup(): void
    {
        try {
            Db::exec('DELETE FROM user_sessions WHERE COALESCE(ended_at, last_seen_at) < NOW() - INTERVAL 90 DAY');
            Db::exec('DELETE FROM user_devices WHERE COALESCE(revoked_at, trusted_until) < NOW() - INTERVAL 90 DAY');
            Db::exec('DELETE FROM login_alerts WHERE expires_at < NOW() - INTERVAL 30 DAY');
            Db::exec('DELETE FROM login_attempts WHERE attempt_time < NOW() - INTERVAL 180 DAY');
            Db::exec('DELETE FROM quick_login_codes WHERE expires_at < NOW() - INTERVAL 1 DAY');
            Db::exec('DELETE FROM qr_login_tokens WHERE expires_at < NOW() - INTERVAL 1 DAY');
        } catch (Throwable $error) {
            Log::warning('Sign-in cleanup failed: '.$error->getMessage());
        }
    }

    /* ---------- alerts ---------- */

    /** A bell notification about this person's own account (bell only: the email is sent separately). */
    public function notify(string $userId, string $sourceId, string $title, string $message): void
    {
        $this->notifier->user('employee', $userId, null, 'account_security', $sourceId, $title, $message, false);
    }

    /**
     * "New sign-in to your account": bell, plus an email with a one-time "Wasn't me" link (not in local mode).
     *
     * @param array<string, mixed> $user
     */
    public function newSignInAlert(array $user, string $method): void
    {
        try {
            $alertId = bin2hex(random_bytes(16));
            $secret = bin2hex(random_bytes(32));
            $label = $this->deviceLabel();
            $ip = $this->ip();
            Db::exec('INSERT INTO login_alerts (alert_id, user_id, token_hash, session_hash, method, label, ip_address, expires_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, NOW() + INTERVAL 7 DAY)',
                [$alertId, $user['user_id'], hash('sha256', $secret), $this->sessionHash(), substr($method, 0, 40), $label, $ip]);
            $when = (string) Db::val("SELECT DATE_FORMAT(NOW(), '%b %e, %Y %l:%i %p') AS t");
            $this->notify((string) $user['user_id'], $alertId, 'New sign-in: '.$label,
                "$label · IP $ip · with $method · $when. If this wasn't you, open Sign-in & security, sign it out and change your password.");
            if (self::local() || empty($user['email'])) {
                return;
            }
            $link = rtrim((string) config('app.url'), '/').'/shared/user/not-me.php?alert='.$alertId.'&key='.$secret;
            AuthMail::newSignIn((string) $user['email'], (string) ($user['first_name'] ?: $user['username']), $label, $ip, $method, $when, $link);
        } catch (Throwable $error) {
            Log::warning('New sign-in alert failed: '.$error->getMessage());
        }
    }

    /* ---------- lists for Sign-in & security ---------- */

    /**
     * Sessions active within the idle timeout (older ones have timed out and are closed here).
     *
     * @param array<mixed> $permissions
     * @return list<array<string, mixed>>
     */
    public function activeSessions(string $userId, array $permissions = []): array
    {
        $minutes = $this->idleMinutes($permissions);
        $idle = $minutes + 1;
        Db::exec("UPDATE user_sessions SET ended_at = last_seen_at + INTERVAL $minutes MINUTE, end_reason = 'timeout'
                   WHERE user_id = ? AND ended_at IS NULL AND last_seen_at < NOW() - INTERVAL $idle MINUTE", [$userId]);

        return Db::all('SELECT session_hash, device_id, method, label, ip_address, created_at, last_seen_at
                          FROM user_sessions WHERE user_id = ? AND ended_at IS NULL ORDER BY last_seen_at DESC', [$userId]);
    }

    /** @return list<array<string, mixed>> */
    public function trustedDevices(string $userId): array
    {
        return Db::all('SELECT device_id, browser_id, label, ip_address, created_at, last_used_at, trusted_until,
                               remember_until > NOW() AS remembered
                          FROM user_devices WHERE user_id = ? AND revoked_at IS NULL AND trusted_until > NOW()
                         ORDER BY COALESCE(last_used_at, created_at) DESC', [$userId]);
    }

    /** Remove one trusted browser: no remember-me, the email code again next time, and its sessions end. */
    public function removeDevice(string $userId, string $deviceId): bool
    {
        $changed = Db::exec('UPDATE user_devices SET revoked_at = NOW(), remember_hash = NULL, remember_prev_hash = NULL, remember_until = NULL
                              WHERE device_id = ? AND user_id = ? AND revoked_at IS NULL', [$deviceId, $userId]);
        if ($changed) {
            $this->endSessions($userId, 'device_removed', null, $deviceId);
        }

        return $changed > 0;
    }

    /** Send one HTML email now (the sign-in code); false when it could not be sent. */
    public static function mail(string $to, string $subject, string $html): bool
    {
        try {
            Mail::html($html, static fn ($message) => $message->to($to)->subject($subject));

            return true;
        } catch (Throwable $error) {
            Log::warning('Sign-in email failed: '.$error->getMessage());

            return false;
        }
    }
}
