<?php

namespace App\Shared\Notifications;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Sending limits for notification emails, shared by the queue job and the every-minute backup job: so many emails a
 * minute in all (config mail.notifications.per_minute) and so many a minute to one person (per_recipient_per_minute).
 * A limit of 0 or less turns that limit off.
 */
final class NotificationEmailLimiter
{
    private const ALL = 'notification-email:all';

    /** Seconds until an email to $recipientId may go out, or 0 when it may go now. */
    public function waitFor(string $recipientId): int
    {
        $wait = 0;
        foreach ($this->limits($recipientId) as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $wait = max($wait, RateLimiter::availableIn($key));
            }
        }

        return $wait;
    }

    /** Counts one email to $recipientId against both limits. */
    public function hit(string $recipientId): void
    {
        foreach (array_keys($this->limits($recipientId)) as $key) {
            RateLimiter::hit($key, 60);
        }
    }

    /** @return array<string, int> */
    private function limits(string $recipientId): array
    {
        $limits = [];
        $all = (int) config('mail.notifications.per_minute', 20);
        $one = (int) config('mail.notifications.per_recipient_per_minute', 5);
        if ($all > 0) {
            $limits[self::ALL] = $all;
        }
        if ($one > 0 && $recipientId !== '') {
            $limits['notification-email:to:'.$recipientId] = $one;
        }

        return $limits;
    }
}
