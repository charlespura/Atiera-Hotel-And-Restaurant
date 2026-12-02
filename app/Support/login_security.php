<?php
/**
 * Staff sign-in security (docs/login-security.md).
 *
 * Every way of signing in (password, remember me, passkey, Quick sign-in, QR) ends in hr3_auth_complete_login(), which
 * gives the browser a new session ID, records the session (Settings → Sign-in & security lists and ends them),
 * remembers the browser when it was verified, and sends a "new sign-in" alert for browsers this account has not trusted.
 *
 * Cookies (HttpOnly, SameSite=Lax, Secure on HTTPS):
 *   atiera_device = "<browser id>.<secret>"  trusted browser: no email code for 30 days. Several accounts can trust it.
 *   remember_me   = "<device id>.<secret>"   stay signed in for 30 days; the secret changes on every use, and an old
 *                                            secret coming back means the cookie was copied: that browser is removed.
 * Only SHA-256 hashes of the secrets are stored, so a copy of the database cannot sign anyone in.
 *
 * Every time is worked out by MySQL (NOW() + INTERVAL): PHP and MySQL can run in different time zones.
 */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';
require_once HR3_ROOT . '/app/Support/env.php';
require_once HR3_ROOT . '/app/Support/navigation.php';
require_once HR3_ROOT . '/app/Support/audit.php';

const HR3_AUTH_ACCOUNT_LIMIT = 5;      // wrong passwords or codes for one account …
const HR3_AUTH_ACCOUNT_MINUTES = 5;    // … within this many minutes lock that account for this long
const HR3_AUTH_IP_LIMIT = 30;          // failed sign-ins from one IP address (a whole hotel can share one) …
const HR3_AUTH_IP_MINUTES = 15;        // … within this many minutes block that address for this long
const HR3_AUTH_CAPTCHA_AFTER = 2;      // failures (this IP, or this name) in the last 15 minutes before reCAPTCHA shows
const HR3_AUTH_CODE_TRIES = 5;         // wrong email codes before that code is cancelled
const HR3_AUTH_DEVICE_DAYS = 30;       // a verified browser skips the email code this long
const HR3_AUTH_REMEMBER_DAYS = 30;
const HR3_AUTH_PENDING_SECONDS = 600;  // the second step must be finished within 10 minutes
// Idle sign-out minutes are set by the Super Admin: hr3_idle_minutes() in app/Support/session_timeout.php.
const HR3_AUTH_DEVICE_COOKIE = 'atiera_device';
const HR3_AUTH_REMEMBER_COOKIE = 'remember_me';
/** Compared against when the name matches no account, so a wrong name takes as long as a wrong password. */
const HR3_AUTH_DUMMY_HASH = '$2y$10$e0viWYtV69BD7Ct6WSdtC.Bo9d4VmTD9a/GdT.Q/fZAp4dsBsfRqm';

/** The permission that makes an authenticator app required (roles that control accounts, pay and company money). */
const HR3_AUTH_2FA_PERMISSION = 'security.2fa.required';

/* ======================================================================
 * Small helpers
 * ==================================================================== */

function hr3_auth_run(mysqli $db, string $sql, array $params = []): mysqli_stmt
{
    $stmt = $db->prepare($sql);
    if ($params) {
        $types = '';
        $values = [];
        foreach ($params as $value) {
            $types .= is_int($value) ? 'i' : 's';
            $values[] = $value;
        }
        $stmt->bind_param($types, ...$values);
    }
    $stmt->execute();
    return $stmt;
}

function hr3_auth_one(mysqli $db, string $sql, array $params = []): ?array
{
    $row = hr3_auth_run($db, $sql, $params)->get_result()->fetch_assoc();
    return $row ?: null;
}

function hr3_auth_all(mysqli $db, string $sql, array $params = []): array
{
    return hr3_auth_run($db, $sql, $params)->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** Number of rows changed. */
function hr3_auth_exec(mysqli $db, string $sql, array $params = []): int
{
    return hr3_auth_run($db, $sql, $params)->affected_rows;
}

function hr3_auth_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
}

function hr3_auth_user_agent(): string
{
    return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
}

/** "Chrome on macOS", "Safari on iPhone", … from a User-Agent string. */
function hr3_auth_device_label(?string $userAgent = null): string
{
    $ua = $userAgent ?? (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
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
    return $browser . ' on ' . $system;
}

function hr3_auth_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function hr3_auth_set_cookie(string $name, string $value, int $expires): void
{
    if (!headers_sent()) {
        setcookie($name, $value, [
            'expires' => $expires, 'path' => '/', 'secure' => hr3_auth_https(), 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
    if ($expires > time()) {
        $_COOKIE[$name] = $value;
    } else {
        unset($_COOKIE[$name]);
    }
}

function hr3_auth_clear_cookie(string $name): void
{
    if (isset($_COOKIE[$name])) {
        hr3_auth_set_cookie($name, '', time() - 3600);
    }
}

/** "<32 hex>.<64 hex>" → [id, secret], or [null, null]. */
function hr3_auth_split_cookie($value): array
{
    if (!is_string($value) || !preg_match('/^([a-f0-9]{32})\.([a-f0-9]{64})$/', $value, $m)) {
        return [null, null];
    }
    return [$m[1], $m[2]];
}

/** "2 minutes", "1 minute". */
function hr3_auth_minutes(int $seconds): string
{
    $minutes = max(1, (int) ceil($seconds / 60));
    return $minutes . ' minute' . ($minutes === 1 ? '' : 's');
}

/**
 * Headers for pages with private data and for the sign-in page: no other website may show them in a frame
 * (clickjacking), browsers must not guess file types, and links do not leak full URLs to other sites.
 * SAMEORIGIN, not DENY: the system's own full-screen view frames its pages.
 */
function hr3_auth_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: frame-ancestors 'self'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    if (hr3_auth_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

/** True once the 20261207_login_security.sql migration has been imported (checked once per request). */
function hr3_auth_ready(mysqli $db): bool
{
    static $ready = [];
    $key = spl_object_id($db);
    if (!isset($ready[$key])) {
        try {
            $ready[$key] = (bool) $db->query("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'user_sessions'")->fetch_row();
        } catch (Throwable $error) {
            $ready[$key] = false;
        }
        if (!$ready[$key]) {
            error_log('Sign-in security tables are missing: import database/migrations/20261207_login_security.sql.');
        }
    }
    return $ready[$key];
}

/* ======================================================================
 * Failed attempts, locks and reCAPTCHA
 * ==================================================================== */

/** Seconds until the account lock ends, or 0. Locks by account (user ID) when the account exists, else by the name typed. */
function hr3_auth_account_locked(mysqli $db, ?string $userId, string $username): int
{
    [$column, $value] = $userId ? ['user_id', $userId] : ['username_attempted', mb_strtolower(mb_substr($username, 0, 64))];
    $row = hr3_auth_one($db, "SELECT TIMESTAMPDIFF(SECOND, NOW(), MAX(lock_expires_at)) AS seconds FROM login_attempts
                               WHERE $column = ? AND lock_scope = 'account' AND lock_expires_at > NOW()", [$value]);
    return max(0, (int) ($row['seconds'] ?? 0));
}

/** Seconds until this IP address may try again, or 0. */
function hr3_auth_ip_locked(mysqli $db, string $ip): int
{
    $row = hr3_auth_one($db, "SELECT TIMESTAMPDIFF(SECOND, NOW(), MAX(lock_expires_at)) AS seconds FROM login_attempts
                               WHERE ip_address = ? AND lock_scope = 'ip' AND lock_expires_at > NOW()", [$ip]);
    return max(0, (int) ($row['seconds'] ?? 0));
}

function hr3_auth_failures(mysqli $db, string $column, string $value, int $minutes): int
{
    if (!in_array($column, ['user_id', 'username_attempted', 'ip_address'], true) || $value === '') {
        return 0;
    }
    $row = hr3_auth_one($db, "SELECT COUNT(*) AS n FROM login_attempts WHERE $column = ? AND attempt_status = 'FAILED'
                               AND attempt_time > NOW() - INTERVAL $minutes MINUTE", [$value]);
    return (int) ($row['n'] ?? 0);
}

/**
 * Save one attempt (SUCCESS, FAILED or LOCKED). A failure that reaches a limit starts that lock.
 * Returns 'account' or 'ip' when this failure started a lock, else null.
 */
function hr3_auth_record_attempt(mysqli $db, ?string $userId, string $username, string $status): ?string
{
    $ip = hr3_auth_ip();
    $name = mb_strtolower(mb_substr($username, 0, 64));
    $scope = null;
    $minutes = null;
    if ($status === 'FAILED') {
        $accountFailures = $userId ? hr3_auth_failures($db, 'user_id', $userId, HR3_AUTH_ACCOUNT_MINUTES)
            : hr3_auth_failures($db, 'username_attempted', $name, HR3_AUTH_ACCOUNT_MINUTES);
        if ($accountFailures + 1 >= HR3_AUTH_ACCOUNT_LIMIT) {
            [$scope, $minutes] = ['account', HR3_AUTH_ACCOUNT_MINUTES];
        } elseif (hr3_auth_failures($db, 'ip_address', $ip, HR3_AUTH_IP_MINUTES) + 1 >= HR3_AUTH_IP_LIMIT) {
            [$scope, $minutes] = ['ip', HR3_AUTH_IP_MINUTES];
        }
    }
    if ($scope) {
        hr3_auth_run($db, "INSERT INTO login_attempts (user_id, username_attempted, ip_address, user_agent, attempt_time, attempt_status, lock_expires_at, lock_scope)
                           VALUES (?, ?, ?, ?, NOW(), ?, NOW() + INTERVAL $minutes MINUTE, ?)",
            [$userId, $name, $ip, hr3_auth_user_agent(), $status, $scope]);
    } else {
        hr3_auth_run($db, 'INSERT INTO login_attempts (user_id, username_attempted, ip_address, user_agent, attempt_time, attempt_status)
                           VALUES (?, ?, ?, ?, NOW(), ?)', [$userId, $name, $ip, hr3_auth_user_agent(), $status]);
    }
    if ($status !== 'SUCCESS') {
        hr3_audit($status === 'LOCKED' ? 'auth.login.locked' : 'auth.login.failed', [
            'module' => 'auth',
            'status' => 'failed',
            'description' => ($status === 'LOCKED' ? 'Sign-in blocked (locked) for "' : 'Failed sign-in for "') . $name . '"'
                . ($scope ? ' · ' . ($scope === 'ip' ? 'this IP address' : 'the account') . " locked for $minutes minutes" : ''),
            'target_user_id' => $userId,
            'details' => ['username' => $name, 'account_found' => $userId !== null, 'lock' => $scope],
            'actor' => ['user_id' => null, 'type' => 'guest', 'name' => $name !== '' ? $name : 'Unknown', 'role' => null],
        ]);
    }
    return $scope;
}

/** reCAPTCHA shows after a couple of failures from this IP address or for this name. */
function hr3_auth_captcha_needed(mysqli $db, ?string $userId = null, string $username = ''): bool
{
    $window = HR3_AUTH_IP_MINUTES;
    if (hr3_auth_failures($db, 'ip_address', hr3_auth_ip(), $window) >= HR3_AUTH_CAPTCHA_AFTER) {
        return true;
    }
    if ($userId && hr3_auth_failures($db, 'user_id', $userId, $window) >= HR3_AUTH_CAPTCHA_AFTER) {
        return true;
    }
    return $username !== '' && hr3_auth_failures($db, 'username_attempted', mb_strtolower(mb_substr($username, 0, 64)), $window) >= HR3_AUTH_CAPTCHA_AFTER;
}

/** Asks Google whether the reCAPTCHA answer is real. Fails closed: no answer from Google means no. */
function hr3_auth_captcha_ok($response): bool
{
    $secret = (string) hr3_env('RECAPTCHA_SECRET_KEY', '');
    if (!is_string($response) || $response === '' || $secret === '') {
        if ($secret === '') {
            error_log('RECAPTCHA_SECRET_KEY is missing from .env: sign-ins that need reCAPTCHA will fail.');
        }
        return false;
    }
    $ch = curl_init('https://www.google.com/recaptcha/api/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_POSTFIELDS => http_build_query(['secret' => $secret, 'response' => $response, 'remoteip' => hr3_auth_ip()]),
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $body = curl_exec($ch);
    if ($body === false) {
        error_log('reCAPTCHA check failed: ' . curl_error($ch));
    }
    curl_close($ch);
    $result = json_decode((string) $body, true);
    return !empty($result['success']);
}

/* ======================================================================
 * Accounts
 * ==================================================================== */

/** The account for a username or email, with what the sign-in page checks. */
function hr3_auth_find_user(mysqli $db, string $login): ?array
{
    return hr3_auth_one($db, 'SELECT u.user_id, u.username, u.email, u.password_hash, u.is_active, u.is_verified, u.consent_accepted_at,
                                     u.two_factor_enabled, (SELECT COUNT(*) FROM user_roles ur WHERE ur.user_id = u.user_id) AS role_count
                                FROM users u WHERE u.username = ? OR u.email = ? LIMIT 1', [$login, $login]);
}

/** Everything the session needs about a person: names, main role, employee record and department. */
function hr3_auth_load_user(mysqli $db, string $userId): ?array
{
    return hr3_auth_one($db, "SELECT u.user_id, u.username, u.email, u.is_active, u.two_factor_enabled,
                                     (SELECT r.name FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = u.user_id ORDER BY r.name LIMIT 1) AS role_name,
                                     e.employee_id, e.first_name, e.last_name, d.department_id, d.name AS department_name
                                FROM users u
                                LEFT JOIN employees e ON e.user_id = u.user_id
                                LEFT JOIN departments d ON d.department_id = e.department_id
                               WHERE u.user_id = ? LIMIT 1", [$userId]);
}

function hr3_auth_user_roles(mysqli $db, string $userId): array
{
    return array_column(hr3_auth_all($db, 'SELECT r.name FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = ?', [$userId]), 'name');
}

/**
 * Shared demo accounts from database/seeds (demo.admin, demo.finmanager, …): everyone who tries the system signs in
 * as them, so they are never forced into 2FA and cannot turn it on (the first visitor's phone would lock out the rest).
 */
function hr3_auth_is_demo_account(?string $username): bool
{
    return str_starts_with(strtolower(trim((string) $username)), 'demo.');
}

/**
 * The roles of this person that make 2FA required: those granted security.2fa.required (RBAC → Matrix).
 * Empty: not required, including for demo accounts. The names are only shown in the message.
 */
function hr3_auth_2fa_required_roles(mysqli $db, string $userId): array
{
    $user = hr3_auth_one($db, 'SELECT username FROM users WHERE user_id = ?', [$userId]);
    if (!$user || hr3_auth_is_demo_account($user['username'])) {
        return [];
    }
    return hr3_auth_2fa_role_names($db, $userId);
}

/** Names of the roles granted security.2fa.required: of one person, or all of them when $userId is null. */
function hr3_auth_2fa_role_names(mysqli $db, ?string $userId = null): array
{
    $sql = 'SELECT DISTINCT r.name FROM roles r
              JOIN role_permissions rp ON rp.role_id = r.role_id
              JOIN permissions p ON p.permission_id = rp.permission_id AND p.name = ?'
        . ($userId === null ? '' : ' JOIN user_roles ur ON ur.role_id = r.role_id AND ur.user_id = ?')
        . ' ORDER BY r.name';
    return array_column(hr3_auth_all($db, $sql, $userId === null ? [HR3_AUTH_2FA_PERMISSION] : [HR3_AUTH_2FA_PERMISSION, $userId]), 'name');
}

/* ======================================================================
 * Authenticator app codes (TOTP)
 * ==================================================================== */

/**
 * The 30-second step a 6-digit code belongs to, or null when it is wrong. Accepts the step before and after
 * (phone clocks drift). A step at or before $lastStep was already used: an overheard code never works twice.
 */
function hr3_auth_totp_step(string $secret, string $code, ?int $lastStep = null): ?int
{
    require_once HR3_ROOT . '/lib/google-authenticator/PHPGangsta/GoogleAuthenticator.php';
    $code = preg_replace('/\D/', '', $code);
    if ($secret === '' || strlen($code) !== 6) {
        return null;
    }
    $ga = new PHPGangsta_GoogleAuthenticator();
    $now = intdiv(time(), 30);
    for ($step = $now - 1; $step <= $now + 1; $step++) {
        if ($lastStep !== null && $step <= $lastStep) {
            continue;
        }
        if (hash_equals($ga->getCode($secret, $step), $code)) {
            return $step;
        }
    }
    return null;
}

/** Checks an authenticator code or a recovery code for this account and uses it up. Returns 'app', 'recovery' or null. */
function hr3_auth_check_second_factor(mysqli $db, string $userId, string $code, string $recoveryCode = ''): ?string
{
    $user = hr3_auth_one($db, 'SELECT two_factor_secret, two_factor_last_step FROM users WHERE user_id = ? AND two_factor_enabled = 1', [$userId]);
    if (!$user) {
        return null;
    }
    if ($code !== '') {
        $step = hr3_auth_totp_step((string) $user['two_factor_secret'], $code,
            $user['two_factor_last_step'] === null ? null : (int) $user['two_factor_last_step']);
        if ($step !== null) {
            hr3_auth_exec($db, 'UPDATE users SET two_factor_last_step = ? WHERE user_id = ?', [$step, $userId]);
            return 'app';
        }
        return null;
    }
    $recoveryCode = trim($recoveryCode);
    if ($recoveryCode === '') {
        return null;
    }
    foreach (hr3_auth_all($db, 'SELECT id, code_hash FROM user_recovery_codes WHERE user_id = ? AND used = 0', [$userId]) as $row) {
        if (password_verify($recoveryCode, $row['code_hash'])
            && hr3_auth_exec($db, 'UPDATE user_recovery_codes SET used = 1 WHERE id = ? AND used = 0', [$row['id']]) === 1) {
            return 'recovery';
        }
    }
    return null;
}

/** Ten new one-time recovery codes (the old ones stop working). Returns them in plain text, to show once. */
function hr3_auth_new_recovery_codes(mysqli $db, string $userId): array
{
    hr3_auth_exec($db, 'DELETE FROM user_recovery_codes WHERE user_id = ?', [$userId]);
    $codes = [];
    for ($i = 0; $i < 10; $i++) {
        $code = bin2hex(random_bytes(4)) . '-' . bin2hex(random_bytes(2));
        $id = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4));
        hr3_auth_run($db, 'INSERT INTO user_recovery_codes (id, user_id, code_hash) VALUES (?, ?, ?)', [$id, $userId, password_hash($code, PASSWORD_DEFAULT)]);
        $codes[] = $code;
    }
    return $codes;
}

/* ======================================================================
 * Email codes for a browser this account has not trusted yet
 * ==================================================================== */

/** Sends a new 6-digit code (the old one stops working). Local mode never gets here (it has no email step); 'dev_code' is for tests. */
function hr3_auth_send_email_code(mysqli $db, string $userId): array
{
    $user = hr3_auth_one($db, 'SELECT email FROM users WHERE user_id = ?', [$userId]);
    if (!$user) {
        return ['sent' => false, 'dev_code' => null];
    }
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    hr3_auth_exec($db, 'UPDATE users SET login_verification_code = ?, login_verification_expires_at = NOW() + INTERVAL 10 MINUTE,
                                         login_verification_attempts = 0 WHERE user_id = ?', [password_hash($code, PASSWORD_DEFAULT), $userId]);
    if (hr3_is_local_env()) {
        return ['sent' => true, 'dev_code' => $code];
    }
    require_once HR3_ROOT . '/app/Services/Mail/device-verification.php';
    return ['sent' => (bool) sendDeviceVerificationCode($user['email'], $code, hr3_auth_device_label(), 10), 'dev_code' => null];
}

/** 'ok', 'wrong' (tries left in $left), 'expired' or 'too_many' (the code is cancelled). */
function hr3_auth_check_email_code(mysqli $db, string $userId, string $code, ?int &$left = null): string
{
    $row = hr3_auth_one($db, 'SELECT login_verification_code AS hash, login_verification_attempts AS tries,
                                     login_verification_expires_at > NOW() AS fresh FROM users WHERE user_id = ?', [$userId]);
    if (!$row || empty($row['hash'])) {
        return 'expired';
    }
    if (!$row['fresh']) {
        hr3_auth_exec($db, 'UPDATE users SET login_verification_code = NULL, login_verification_expires_at = NULL WHERE user_id = ?', [$userId]);
        return 'expired';
    }
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) === 6 && password_verify($code, $row['hash'])) {
        hr3_auth_exec($db, 'UPDATE users SET login_verification_code = NULL, login_verification_expires_at = NULL, login_verification_attempts = 0 WHERE user_id = ?', [$userId]);
        return 'ok';
    }
    $tries = (int) $row['tries'] + 1;
    if ($tries >= HR3_AUTH_CODE_TRIES) {
        hr3_auth_exec($db, 'UPDATE users SET login_verification_code = NULL, login_verification_expires_at = NULL, login_verification_attempts = 0 WHERE user_id = ?', [$userId]);
        return 'too_many';
    }
    hr3_auth_exec($db, 'UPDATE users SET login_verification_attempts = ? WHERE user_id = ?', [$tries, $userId]);
    $left = HR3_AUTH_CODE_TRIES - $tries;
    return 'wrong';
}

/* ======================================================================
 * The second step of a password sign-in, kept in the session until it is done
 * ==================================================================== */

/** ['user_id', 'username', 'step' => '2fa'|'email', 'remember', 'accept_terms', 'sent_at', 'started'] or null when none or too old. */
function hr3_auth_pending(): ?array
{
    $pending = $_SESSION['auth_pending'] ?? null;
    if (!is_array($pending) || (int) ($pending['started'] ?? 0) < time() - HR3_AUTH_PENDING_SECONDS) {
        unset($_SESSION['auth_pending']);
        return null;
    }
    return $pending;
}

function hr3_auth_start_pending(string $userId, string $step, bool $remember, bool $acceptTerms, string $username = ''): void
{
    $_SESSION['auth_pending'] = ['user_id' => $userId, 'username' => $username, 'step' => $step, 'remember' => $remember,
        'accept_terms' => $acceptTerms, 'sent_at' => time(), 'started' => time()];
}

function hr3_auth_clear_pending(): void
{
    unset($_SESSION['auth_pending']);
}

/* ======================================================================
 * Trusted browsers and Remember me
 * ==================================================================== */

/** This browser's trusted row for this account, or null. */
function hr3_auth_current_device(mysqli $db, string $userId): ?array
{
    [$browserId, $secret] = hr3_auth_split_cookie($_COOKIE[HR3_AUTH_DEVICE_COOKIE] ?? '');
    if (!$browserId) {
        return null;
    }
    $hash = hash('sha256', $secret);
    foreach (hr3_auth_all($db, 'SELECT * FROM user_devices WHERE browser_id = ? AND user_id = ? AND revoked_at IS NULL AND trusted_until > NOW()', [$browserId, $userId]) as $row) {
        if (hash_equals($row['token_hash'], $hash)) {
            return $row;
        }
    }
    return null;
}

/** Trust this browser for this account for 30 days (or 30 more days). Returns the row. */
function hr3_auth_trust_device(mysqli $db, string $userId): array
{
    [$browserId, $secret] = hr3_auth_split_cookie($_COOKIE[HR3_AUTH_DEVICE_COOKIE] ?? '');
    if (!$browserId) {
        $browserId = bin2hex(random_bytes(16));
        $secret = bin2hex(random_bytes(32));
    }
    $days = HR3_AUTH_DEVICE_DAYS;
    $row = hr3_auth_current_device($db, $userId);
    if ($row) {
        hr3_auth_exec($db, "UPDATE user_devices SET trusted_until = NOW() + INTERVAL $days DAY, last_used_at = NOW(), ip_address = ?, user_agent = ?, label = ?
                             WHERE device_id = ?", [hr3_auth_ip(), hr3_auth_user_agent(), hr3_auth_device_label(), $row['device_id']]);
        $deviceId = $row['device_id'];
    } else {
        $deviceId = bin2hex(random_bytes(16));
        hr3_auth_run($db, "INSERT INTO user_devices (device_id, browser_id, user_id, token_hash, label, ip_address, user_agent, trusted_until, last_used_at)
                           VALUES (?, ?, ?, ?, ?, ?, ?, NOW() + INTERVAL $days DAY, NOW())",
            [$deviceId, $browserId, $userId, hash('sha256', $secret), hr3_auth_device_label(), hr3_auth_ip(), hr3_auth_user_agent()]);
    }
    hr3_auth_set_cookie(HR3_AUTH_DEVICE_COOKIE, $browserId . '.' . $secret, time() + $days * 86400);
    return hr3_auth_one($db, 'SELECT * FROM user_devices WHERE device_id = ?', [$deviceId]);
}

/** Give this trusted browser a new remember-me secret and cookie. */
function hr3_auth_issue_remember(mysqli $db, array $device, ?string $previousHash = null): void
{
    $secret = bin2hex(random_bytes(32));
    $days = HR3_AUTH_REMEMBER_DAYS;
    hr3_auth_exec($db, "UPDATE user_devices SET remember_hash = ?, remember_prev_hash = ?, remember_rotated_at = NOW(),
                               remember_until = COALESCE(IF(? IS NULL, NULL, remember_until), NOW() + INTERVAL $days DAY)
                         WHERE device_id = ?", [hash('sha256', $secret), $previousHash, $previousHash, $device['device_id']]);
    $until = hr3_auth_one($db, 'SELECT UNIX_TIMESTAMP(remember_until) AS t FROM user_devices WHERE device_id = ?', [$device['device_id']]);
    hr3_auth_set_cookie(HR3_AUTH_REMEMBER_COOKIE, $device['device_id'] . '.' . $secret, (int) ($until['t'] ?? (time() + $days * 86400)));
}

/** Stop remember-me on one browser row (sign-out, removed browser). */
function hr3_auth_forget_device(mysqli $db, string $deviceId): void
{
    hr3_auth_exec($db, 'UPDATE user_devices SET remember_hash = NULL, remember_prev_hash = NULL, remember_until = NULL WHERE device_id = ?', [$deviceId]);
}

/**
 * The account a valid remember-me cookie signs in, or null. The cookie works only on the browser it was given to
 * (its atiera_device cookie must match too). An old secret coming back after it changed means someone copied the
 * cookie: that browser is removed and its sessions end.
 */
function hr3_auth_remembered_user(mysqli $db): ?array
{
    [$deviceId, $secret] = hr3_auth_split_cookie($_COOKIE[HR3_AUTH_REMEMBER_COOKIE] ?? '');
    if (!$deviceId) {
        hr3_auth_clear_cookie(HR3_AUTH_REMEMBER_COOKIE);
        return null;
    }
    $device = hr3_auth_one($db, 'SELECT *, remember_rotated_at > NOW() - INTERVAL 60 SECOND AS just_rotated FROM user_devices
                                  WHERE device_id = ? AND revoked_at IS NULL AND trusted_until > NOW() AND remember_until > NOW()', [$deviceId]);
    $current = $device ? hr3_auth_current_device($db, $device['user_id']) : null;
    if (!$device || !$current || $current['device_id'] !== $device['device_id'] || empty($device['remember_hash'])) {
        hr3_auth_clear_cookie(HR3_AUTH_REMEMBER_COOKIE);
        return null;
    }
    $hash = hash('sha256', $secret);
    if (hash_equals($device['remember_hash'], $hash)) {
        hr3_auth_issue_remember($db, $device, $device['remember_hash']);
        return $device;
    }
    if (!empty($device['remember_prev_hash']) && $device['just_rotated'] && hash_equals($device['remember_prev_hash'], $hash)) {
        return $device; // a second tab sent the cookie before the first tab's new one arrived
    }
    // A secret that was already replaced: a copy of this browser's cookies is being used somewhere.
    hr3_auth_exec($db, 'UPDATE user_devices SET revoked_at = NOW(), remember_hash = NULL, remember_prev_hash = NULL, remember_until = NULL WHERE device_id = ?', [$deviceId]);
    hr3_auth_end_sessions($db, $device['user_id'], 'cookie_reused', null, $deviceId);
    hr3_auth_clear_cookie(HR3_AUTH_REMEMBER_COOKIE);
    hr3_audit('auth.remember_reused', [
        'module' => 'auth', 'status' => 'failed', 'target_user_id' => $device['user_id'],
        'description' => 'An old "Remember me" cookie was used again: ' . $device['label'] . ' was removed from trusted browsers and signed out',
        'actor' => ['user_id' => null, 'type' => 'guest', 'name' => 'Unknown', 'role' => null],
    ]);
    hr3_auth_notify($db, $device['user_id'], 'remember-' . $deviceId, 'A copied sign-in cookie was blocked',
        'Someone used an old "Remember me" cookie for your account (' . $device['label'] . '). That browser was signed out. If this keeps happening, change your password.');
    return null;
}

/* ======================================================================
 * Sessions
 * ==================================================================== */

function hr3_auth_session_hash(?string $sessionId = null): string
{
    return hash('sha256', $sessionId ?? session_id());
}

function hr3_auth_register_session(mysqli $db, string $userId, ?string $deviceId, string $method): void
{
    hr3_auth_run($db, 'INSERT INTO user_sessions (session_hash, user_id, device_id, method, label, ip_address, user_agent)
                       VALUES (?, ?, ?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), device_id = VALUES(device_id), method = VALUES(method),
                                               last_seen_at = NOW(), ended_at = NULL, end_reason = NULL',
        [hr3_auth_session_hash(), $userId, $deviceId, substr($method, 0, 40), hr3_auth_device_label(), hr3_auth_ip(), hr3_auth_user_agent()]);
    $_SESSION['auth_seen_at'] = time();
}

/** End one session by its hash. */
function hr3_auth_end_session(mysqli $db, string $sessionHash, string $reason): void
{
    hr3_auth_exec($db, 'UPDATE user_sessions SET ended_at = NOW(), end_reason = ? WHERE session_hash = ? AND ended_at IS NULL', [$reason, $sessionHash]);
}

/** End a person's sessions (all, all but one, or one browser's). The browser is signed out on its next page. */
function hr3_auth_end_sessions(mysqli $db, string $userId, string $reason, ?string $exceptHash = null, ?string $deviceId = null): int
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
    return hr3_auth_exec($db, $sql, $params);
}

/**
 * Called by bootstrap/app.php on every signed-in page. Returns 'ok', 'ended' (signed out from another browser,
 * or by "Wasn't me") or '2fa' (this person must set up 2FA first).
 */
function hr3_auth_check_session(mysqli $db, string $userId): string
{
    if (!hr3_auth_ready($db)) {
        return 'ok';
    }
    $row = hr3_auth_one($db, 'SELECT user_id, ended_at FROM user_sessions WHERE session_hash = ?', [hr3_auth_session_hash()]);
    if (!$row) {
        // Signed in before this upgrade: list it from now on.
        hr3_auth_register_session($db, $userId, null, (string) ($_SESSION['auth_method'] ?? 'password'));
    } elseif ($row['ended_at'] !== null || $row['user_id'] !== $userId) {
        return 'ended';
    } elseif ((int) ($_SESSION['auth_seen_at'] ?? 0) < time() - 60) {
        hr3_auth_exec($db, 'UPDATE user_sessions SET last_seen_at = NOW(), ip_address = ? WHERE session_hash = ?', [hr3_auth_ip(), hr3_auth_session_hash()]);
        $_SESSION['auth_seen_at'] = time();
    }
    return !empty($_SESSION['must_setup_2fa']) ? '2fa' : 'ok';
}

/**
 * For endpoints without bootstrap/app.php (AJAX and form handlers that call hr_enforce_page_access()): a session that
 * was signed out elsewhere is emptied here, so the endpoint's own "not signed in" check refuses it. Pages that load
 * bootstrap/app.php are checked there (HR3_SESSION_CHECKED) and skip this second lookup. Returns false when ended.
 */
function hr3_auth_session_still_valid(): bool
{
    static $valid = null;
    if ($valid !== null || defined('HR3_SESSION_CHECKED')) {
        return $valid ?? true;
    }
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['user_id'])) {
        return true;
    }
    try {
        require_once HR3_ROOT . '/app/Support/db.php';
        $config = hr_db_config(); // its own connection, closed below, so a failure here never touches hr_db()
        $db = new mysqli($config['host'], $config['user'], $config['pass'], $config['db']);
        $db->query("SET time_zone = '+08:00'");
        $ended = hr3_auth_ready($db) && hr3_auth_one($db, 'SELECT 1 AS x FROM user_sessions WHERE session_hash = ? AND (ended_at IS NOT NULL OR user_id <> ?)',
            [hr3_auth_session_hash(), (string) $_SESSION['user_id']]) !== null;
        $db->close();
    } catch (Throwable $error) {
        error_log('Session check failed: ' . $error->getMessage());
        return $valid = true;
    }
    if ($ended) {
        $_SESSION = [];
    }
    return $valid = !$ended;
}

/** After a password change or reset: other sessions end and remember-me stops everywhere (this browser keeps its session). */
function hr3_auth_after_password_change(mysqli $db, string $userId, bool $keepThisSession): void
{
    if (!hr3_auth_ready($db)) {
        return;
    }
    hr3_auth_end_sessions($db, $userId, 'password_changed', $keepThisSession ? hr3_auth_session_hash() : null);
    hr3_auth_exec($db, 'UPDATE user_devices SET remember_hash = NULL, remember_prev_hash = NULL, remember_until = NULL WHERE user_id = ?', [$userId]);
    if ($keepThisSession) {
        hr3_auth_clear_cookie(HR3_AUTH_REMEMBER_COOKIE);
    }
}

/* ======================================================================
 * Finishing a sign-in
 * ==================================================================== */

/**
 * Sign this browser in as $userId and leave the page. Every sign-in method calls this after its own checks.
 * $method: what proved who it is ("password", "authenticator app", "email code", "passkey", "remember me", "QR code", …).
 * Options: remember, accept_terms, trust_device (the method proved this browser belongs to the person), json (answer
 * {"redirect": …} instead of a Location header, for fetch()).
 */
function hr3_auth_complete_login(mysqli $db, string $userId, string $method, array $options = []): void
{
    $user = hr3_auth_load_user($db, $userId);
    if (!$user || !$user['is_active']) {
        throw new RuntimeException('This account cannot sign in.');
    }
    $ready = hr3_auth_ready($db);
    $knownDevice = $ready ? hr3_auth_current_device($db, $userId) : null;

    // A new session ID: an ID someone planted in this browser before sign-in (session fixation) is now worthless.
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION = [];
    session_regenerate_id(true);

    $_SESSION['user_id'] = $user['user_id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['employee_id'] = $user['employee_id'];
    $_SESSION['user_name'] = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: $user['username'];
    $_SESSION['department_id'] = $user['department_id'] ?? '';
    $_SESSION['department_name'] = $user['department_name'] ?? '';
    $_SESSION['last_activity'] = time();
    $_SESSION['auth_method'] = $method;
    $_SESSION['auth_at'] = time();

    $device = $knownDevice;
    if ($ready) {
        if (!empty($options['trust_device']) || !empty($options['remember'])) {
            $device = hr3_auth_trust_device($db, $userId);
        } elseif ($device) {
            hr3_auth_exec($db, 'UPDATE user_devices SET last_used_at = NOW() WHERE device_id = ?', [$device['device_id']]);
        }
        if (!empty($options['remember']) && $device) {
            hr3_auth_issue_remember($db, $device);
        }
        hr3_auth_register_session($db, $userId, $device['device_id'] ?? null, $method);
    }

    if (!empty($options['accept_terms'])) {
        hr3_auth_exec($db, 'UPDATE users SET last_login = NOW(), consent_accepted_at = COALESCE(consent_accepted_at, NOW()) WHERE user_id = ?', [$userId]);
    } else {
        hr3_auth_exec($db, 'UPDATE users SET last_login = NOW() WHERE user_id = ?', [$userId]);
    }
    hr3_auth_run($db, "INSERT INTO user_logins (user_id, login_time, ip_address, user_agent, login_status) VALUES (?, NOW(), ?, ?, 'SUCCESS')",
        [$userId, hr3_auth_ip(), hr3_auth_user_agent()]);

    if ($ready && !$knownDevice && $method !== 'remember me') {
        hr3_auth_new_sign_in_alert($db, $user, $method);
    }

    $requiredRoles = hr3_is_local_env() || !empty($user['two_factor_enabled']) ? [] : hr3_auth_2fa_required_roles($db, $userId);
    if ($requiredRoles) {
        $_SESSION['must_setup_2fa'] = $requiredRoles;
    }

    hr3_audit('auth.login', [
        'module' => 'auth',
        'description' => 'Signed in with ' . $method . (!empty($options['remember']) ? ' (remember me on)' : '') . ' · ' . hr3_auth_device_label(),
        'target_user_id' => $userId,
        'details' => ['username' => $user['username'], 'via' => $method, 'remember_me' => !empty($options['remember']),
            'new_browser' => !$knownDevice, 'browser' => hr3_auth_device_label()],
    ]);
    if ($ready && random_int(1, 50) === 1) {
        hr3_auth_cleanup($db);
    }

    $target = $requiredRoles ? hr3_url('/user/security.php?setup=2fa') : hr3_url('/timesheet/dashboard.php');
    if (!empty($options['json'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'redirect' => $target]);
        exit;
    }
    header('Location: ' . $target, true, 303);
    exit;
}

/** Old rows that nobody needs any more. */
function hr3_auth_cleanup(mysqli $db): void
{
    try {
        $db->query('DELETE FROM user_sessions WHERE COALESCE(ended_at, last_seen_at) < NOW() - INTERVAL 90 DAY');
        $db->query('DELETE FROM user_devices WHERE COALESCE(revoked_at, trusted_until) < NOW() - INTERVAL 90 DAY');
        $db->query('DELETE FROM login_alerts WHERE expires_at < NOW() - INTERVAL 30 DAY');
        $db->query('DELETE FROM login_attempts WHERE attempt_time < NOW() - INTERVAL 180 DAY');
        $db->query('DELETE FROM quick_login_codes WHERE expires_at < NOW() - INTERVAL 1 DAY');
        $db->query('DELETE FROM qr_login_tokens WHERE expires_at < NOW() - INTERVAL 1 DAY');
    } catch (Throwable $error) {
        error_log('Sign-in cleanup failed: ' . $error->getMessage());
    }
}

/* ======================================================================
 * Alerts
 * ==================================================================== */

/** A bell notification about this person's own account (bell only: the email is sent separately). */
function hr3_auth_notify(mysqli $db, string $userId, string $sourceId, string $title, string $message): void
{
    try {
        require_once HR3_ROOT . '/app/Support/notification_writer.php';
        app_notification_write($db, 'employee', $userId, null, 'account_security', $sourceId, $title, $message, false);
    } catch (Throwable $error) {
        error_log('Security notification failed: ' . $error->getMessage());
    }
}

/** "New sign-in to your account": bell, plus an email with a one-time "Wasn't me" link (not in local mode). */
function hr3_auth_new_sign_in_alert(mysqli $db, array $user, string $method): void
{
    try {
        $alertId = bin2hex(random_bytes(16));
        $secret = bin2hex(random_bytes(32));
        $label = hr3_auth_device_label();
        $ip = hr3_auth_ip();
        hr3_auth_run($db, 'INSERT INTO login_alerts (alert_id, user_id, token_hash, session_hash, method, label, ip_address, expires_at)
                           VALUES (?, ?, ?, ?, ?, ?, ?, NOW() + INTERVAL 7 DAY)',
            [$alertId, $user['user_id'], hash('sha256', $secret), hr3_auth_session_hash(), substr($method, 0, 40), $label, $ip]);
        $when = (string) (hr3_auth_one($db, "SELECT DATE_FORMAT(NOW(), '%b %e, %Y %l:%i %p') AS t")['t'] ?? '');
        hr3_auth_notify($db, $user['user_id'], $alertId, 'New sign-in: ' . $label,
            "$label · IP $ip · with $method · $when. If this wasn't you, open Sign-in & security, sign it out and change your password.");
        if (hr3_is_local_env() || empty($user['email'])) {
            return;
        }
        $link = hr3_app_origin() . hr3_url('/user/not_me.php?alert=' . $alertId . '&key=' . $secret);
        $e = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        require_once HR3_ROOT . '/app/Support/hr.php';
        hr_send_mail($user['email'], 'New sign-in to your ATIERA account',
            '<p>Hello ' . $e($user['first_name'] ?: $user['username']) . ',</p>'
            . '<p>Your ATIERA account was just signed in on a browser it has not used before.</p>'
            . '<table style="border-collapse:collapse;margin:12px 0">'
            . '<tr><td style="padding:4px 12px 4px 0;color:#68758b">Browser</td><td>' . $e($label) . '</td></tr>'
            . '<tr><td style="padding:4px 12px 4px 0;color:#68758b">IP address</td><td>' . $e($ip) . '</td></tr>'
            . '<tr><td style="padding:4px 12px 4px 0;color:#68758b">Signed in with</td><td>' . $e($method) . '</td></tr>'
            . '<tr><td style="padding:4px 12px 4px 0;color:#68758b">Time</td><td>' . $e($when) . '</td></tr></table>'
            . '<p>If this was you, you can ignore this email.</p>'
            . '<p><a href="' . $e($link) . '" style="display:inline-block;padding:10px 18px;background:#b42318;color:#fff;border-radius:8px;text-decoration:none">This wasn\'t me</a></p>'
            . '<p style="color:#68758b;font-size:13px">The button signs your account out everywhere. Then change your password. It works once, for 7 days.</p>');
    } catch (Throwable $error) {
        error_log('New sign-in alert failed: ' . $error->getMessage());
    }
}

/* ======================================================================
 * Lists for Settings → Sign-in & security
 * ==================================================================== */

/** Sessions active within the idle timeout (older ones have timed out and are closed here). The signed-in person's own list. */
function hr3_auth_active_sessions(mysqli $db, string $userId): array
{
    require_once HR3_ROOT . '/app/Support/session_timeout.php';
    $minutes = hr3_idle_minutes($db);
    $idle = $minutes + 1;
    hr3_auth_exec($db, "UPDATE user_sessions SET ended_at = last_seen_at + INTERVAL $minutes MINUTE, end_reason = 'timeout'
                         WHERE user_id = ? AND ended_at IS NULL AND last_seen_at < NOW() - INTERVAL $idle MINUTE", [$userId]);
    return hr3_auth_all($db, 'SELECT session_hash, device_id, method, label, ip_address, created_at, last_seen_at
                                FROM user_sessions WHERE user_id = ? AND ended_at IS NULL ORDER BY last_seen_at DESC', [$userId]);
}

function hr3_auth_trusted_devices(mysqli $db, string $userId): array
{
    return hr3_auth_all($db, 'SELECT device_id, browser_id, label, ip_address, created_at, last_used_at, trusted_until,
                                     remember_until > NOW() AS remembered
                                FROM user_devices WHERE user_id = ? AND revoked_at IS NULL AND trusted_until > NOW()
                               ORDER BY COALESCE(last_used_at, created_at) DESC', [$userId]);
}

/** Remove one trusted browser: no remember-me, the email code again next time, and its sessions end. */
function hr3_auth_remove_device(mysqli $db, string $userId, string $deviceId): bool
{
    $changed = hr3_auth_exec($db, 'UPDATE user_devices SET revoked_at = NOW(), remember_hash = NULL, remember_prev_hash = NULL, remember_until = NULL
                                    WHERE device_id = ? AND user_id = ? AND revoked_at IS NULL', [$deviceId, $userId]);
    if ($changed) {
        hr3_auth_end_sessions($db, $userId, 'device_removed', null, $deviceId);
    }
    return $changed > 0;
}
