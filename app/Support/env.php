<?php
/**
 * Settings from .env, for code that must not keep secrets in source files.
 *
 *   hr3_env('PROD_MAIN_DB_PASS')      // value, or the default when missing/empty
 *   hr3_is_local_env()                // true only when .env says APP_ENV=local
 *
 * Real environment variables (Apache SetEnv, Docker, hosting panel) win over the file.
 * The environment is never guessed from the request (Host header, server name), because
 * the visitor controls those. A missing or unknown APP_ENV means production.
 */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';

function hr3_env(string $key, ?string $default = null): ?string
{
    static $file = null;

    $value = $_ENV[$key] ?? getenv($key);
    if ($value !== false && $value !== null && $value !== '') {
        return (string) $value;
    }

    if ($file === null) {
        $file = [];
        $path = HR3_ROOT . '/.env';
        $content = is_file($path) && is_readable($path) ? (string) file_get_contents($path) : '';
        if ($content !== '' && !hr3_env_needs_dotenv($content)) {
            // Every request reads .env (error settings below), so a plain KEY=value file is read without
            // loading Composer and Dotenv (about 40 files). Dotenv is only loaded for syntax this reader lacks.
            $file = hr3_env_parse_simple($content);
        } elseif ($content !== '') {
            if (!class_exists('Dotenv\\Dotenv') && is_file(HR3_ROOT . '/vendor/autoload.php')) {
                require_once HR3_ROOT . '/vendor/autoload.php';
            }
            try {
                $file = class_exists('Dotenv\\Dotenv') ? Dotenv\Dotenv::parse($content) : hr3_env_parse_simple($content);
            } catch (Throwable $error) {
                error_log('hr3_env: .env could not be parsed by Dotenv, using the simple reader: ' . $error->getMessage());
                $file = hr3_env_parse_simple($content);
            }
        }
    }

    $value = $file[$key] ?? null;
    return ($value === null || $value === '') ? $default : (string) $value;
}

/**
 * True when .env uses syntax hr3_env_parse_simple() might not read the way Dotenv does:
 * "export KEY=…", ${VAR} references, backslashes, "#" or quotes inside a value, "$" inside quotes,
 * or a quoted value that does not close on its own line (multi-line or followed by a comment).
 * tests/env.test.cjs compares both readers on random values to keep this list complete.
 */
function hr3_env_needs_dotenv(string $content): bool
{
    foreach (preg_split('/\R/', $content) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if (strpos($line, '=') === false || preg_match('/^export\s/', $line)) {
            return true; // part of a multi-line value, or an exported variable
        }
        $value = trim(explode('=', $line, 2)[1]);
        if (strpos($value, '${') !== false || strpos($value, '\\') !== false) {
            return true;
        }
        $quote = $value[0] ?? '';
        if ($quote === '"' || $quote === "'") {
            if (strlen($value) < 2 || substr($value, -1) !== $quote || strpbrk(substr($value, 1, -1), "\"'#\$") !== false) {
                return true; // multi-line, followed by a comment, or quotes, "#" or "$" inside
            }
        } elseif (strpbrk($value, "#\"'") !== false) {
            return true; // Dotenv ends an unquoted value at "#", even without a space before it
        }
    }
    return false;
}

/** KEY=value lines; "#" comments; optional surrounding quotes. */
function hr3_env_parse_simple(string $content): array
{
    $values = [];
    foreach (preg_split('/\R/', $content) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $values[trim($name)] = preg_replace('/^(["\'])(.*)\1$/', '$2', trim($value));
    }
    return $values;
}

function hr3_is_local_env(): bool
{
    return strtolower((string) hr3_env('APP_ENV', 'production')) === 'local';
}

/** Used for emailed links when production has no BASE_URL in .env. */
const HR3_DEFAULT_BASE_URL = 'https://hr3.atierahotelandrestaurant.com';

/**
 * Scheme and host (no path) for links sent by email: password resets, email verification, offers.
 * Never taken from the request in production: the Host header is chosen by whoever sends the request,
 * so trusting it would let an attacker make a real reset email point to their own site
 * ("password reset poisoning", docs/security-audit.md H5). Add the path with hr3_url(),
 * e.g. hr3_app_origin() . hr3_url('/user/…').
 *   BASE_URL in .env              -> that address (scheme and host only; the folder comes from hr3_url())
 *   local (APP_ENV=local)         -> the request host, so links work on localhost
 *   production without BASE_URL   -> HR3_DEFAULT_BASE_URL
 */
function hr3_app_origin(): string
{
    $configured = trim((string) hr3_env('BASE_URL', ''));
    if ($configured !== '') {
        $parts = parse_url($configured);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (in_array($scheme, ['http', 'https'], true) && !empty($parts['host']) && preg_match('/^[A-Za-z0-9.\-]+$/', $parts['host'])) {
            return $scheme . '://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        }
        error_log('BASE_URL in .env is not a valid http(s) address; emailed links use the fallback.');
    }
    if (hr3_is_local_env()) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
        return $scheme . '://' . ($host !== '' ? $host : 'localhost');
    }
    return HR3_DEFAULT_BASE_URL;
}

/** True only when .env says APP_DEBUG=true. Missing or anything else means false. */
function hr3_is_debug(): bool
{
    return filter_var(hr3_env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN);
}

/**
 * The one place that decides whether PHP errors appear on the page. Pages must not call
 * ini_set('display_errors', ...) themselves.
 *   APP_DEBUG=true  -> errors on the page and in the log (your laptop only)
 *   anything else   -> errors in the log only; visitors never see paths, SQL or table names
 * The log is storage/logs/php-errors.log, or PHP's own error_log when that folder is not writable.
 * Command-line scripts (tools/, cron) keep PHP's normal output so errors still print in the terminal.
 */
function hr3_apply_error_settings(): void
{
    static $applied = false;
    if ($applied) {
        return;
    }
    $applied = true;

    error_reporting(E_ALL);
    ini_set('log_errors', '1');

    $logDir = HR3_ROOT . '/storage/logs';
    if (is_dir($logDir) && is_writable($logDir)) {
        ini_set('error_log', $logDir . '/php-errors.log');
    }

    if (PHP_SAPI !== 'cli') {
        $show = hr3_is_debug() ? '1' : '0';
        ini_set('display_errors', $show);
        ini_set('display_startup_errors', $show);
    }
}

hr3_apply_error_settings();
