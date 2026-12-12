<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * app_rate_limited() (legacy app/System/rate-limit.php): attempt limits per IP address kept in the rate_limits table,
 * so a script that drops its cookie (a new session every time) is still counted. Many people can share one address
 * (hotel Wi-Fi, a kiosk), so callers give a higher number here than their per-session limit. A missing table or a
 * database error lets the request through and is logged: a broken counter must not lock everyone out.
 */
final class RateLimit
{
    /** True when $ip already made $max attempts in $seconds; otherwise this attempt is counted and false is returned. */
    public static function hit(string $bucket, int $max, int $seconds, string $ip): bool
    {
        $bucket = substr($bucket, 0, 64);
        $ip = substr($ip !== '' ? $ip : 'unknown', 0, 45);
        $seconds = max(1, $seconds);
        try {
            $count = (int) DB::table('rate_limits')->where('bucket', $bucket)->where('ip_address', $ip)
                ->where('hit_at', '>', now()->subSeconds($seconds))->count();
            if ($count >= $max) {
                return true;
            }
            DB::table('rate_limits')->insert(['bucket' => $bucket, 'ip_address' => $ip]);
            if (random_int(1, 200) === 1) {
                DB::table('rate_limits')->where('hit_at', '<', now()->subDay())->delete();
            }
        } catch (Throwable $error) {
            Log::error('Rate limit check failed ('.$bucket.'): '.$error->getMessage());
        }

        return false;
    }
}
