<?php

/**
 * Attempt limits per IP address, kept in the database (table rate_limits, migration 20261230_rate_limits.sql).
 *
 * The public forms used to count attempts only in the visitor's session. A script that sends no cookie gets a new
 * session every time, so those limits never applied to it. This count is per address: it holds whatever the script does.
 *
 *   app_rate_limited('customer_login', 32, 600)   true when this address already made 32 attempts in 10 minutes;
 *                                                 otherwise the attempt is counted and false is returned.
 *
 * Many guests can share one address (hotel Wi-Fi), so callers give a higher number here than their per-session limit.
 * When the table is missing (migration not imported yet) or the database fails, the request is let through and the
 * problem is logged: a broken counter must not lock everyone out.
 */
require_once dirname(__DIR__) . '/system/db.php';

function app_rate_client_ip(): string
{
    // REMOTE_ADDR only: forwarded headers are sent by the client and could name any address.
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
}

function app_rate_limited(string $bucket, int $max, int $seconds, ?string $ip = null): bool
{
    if (PHP_SAPI === 'cli' && $ip === null) {
        return false; // tools and cron jobs are not visitors
    }
    $ip ??= app_rate_client_ip();
    $bucket = substr($bucket, 0, 64);
    $seconds = max(1, $seconds);
    try {
        $count = (int) hr_val(
            'SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND ip_address = ? AND hit_at > NOW() - INTERVAL ' . $seconds . ' SECOND',
            [$bucket, $ip]
        );
        if ($count >= $max) {
            return true;
        }
        hr_exec('INSERT INTO rate_limits (bucket, ip_address) VALUES (?, ?)', [$bucket, $ip]);
        if (random_int(1, 200) === 1) {
            hr_exec('DELETE FROM rate_limits WHERE hit_at < NOW() - INTERVAL 1 DAY');
        }
    } catch (Throwable $error) {
        error_log('Rate limit check failed (' . $bucket . '): ' . $error->getMessage());
    }
    return false;
}
