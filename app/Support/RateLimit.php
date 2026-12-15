<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * app_rate_limited() (legacy app/System/rate-limit.php): attempt limits per IP address, counted with Laravel's
 * RateLimiter in the cache, so a script that drops its cookie (a new session every time) is still counted. Many people
 * can share one address (hotel Wi-Fi, a kiosk), so callers give a higher number here than their per-session limit.
 * The window starts at the first attempt. A broken cache lets the request through and is logged: a broken counter must
 * not lock everyone out. The old rate_limits table is no longer used.
 */
final class RateLimit
{
    /** True when $ip already made $max attempts in $seconds; otherwise this attempt is counted and false is returned. */
    public static function hit(string $bucket, int $max, int $seconds, string $ip): bool
    {
        $bucket = substr($bucket, 0, 64);
        $ip = substr($ip !== '' ? $ip : 'unknown', 0, 45);
        $key = 'rate-limit:'.$bucket.'|'.$ip;
        try {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return true;
            }
            RateLimiter::hit($key, max(1, $seconds));
        } catch (Throwable $error) {
            Log::error('Rate limit check failed ('.$bucket.'): '.$error->getMessage());
        }

        return false;
    }
}
