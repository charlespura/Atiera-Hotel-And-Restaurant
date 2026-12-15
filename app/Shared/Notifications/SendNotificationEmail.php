<?php

namespace App\Shared\Notifications;

use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Emails one bell notification as soon as Notifier saves it (queued by EmailDelivery::queue()). The queue worker
 * (php artisan queue:work) runs it within seconds. Over the sending limits it waits and tries again; a failed send
 * is retried after 30 seconds, 2 minutes and 10 minutes. When it gives up, the every-minute notifications:email job
 * picks the notification up as before.
 *
 * With QUEUE_CONNECTION=sync it runs inside the request instead: errors are only logged there, so a mail problem
 * never stops the action that wrote the notification.
 */
final class SendNotificationEmail implements ShouldQueue
{
    use Queueable;

    /** Failed sends before the job gives up (waiting for the sending limit does not count). */
    public int $maxExceptions = 4;

    public function __construct(public int $notificationId, public string $recipientId) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(6);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(EmailDelivery $email, NotificationEmailLimiter $limiter): void
    {
        $inline = ($this->job?->getConnectionName() ?? config('queue.default')) === 'sync';
        $wait = $limiter->waitFor($this->recipientId);
        if ($wait > 0) {
            if ($inline) {
                // No worker to wait in: leave it to the every-minute job.
                $email->unqueue($this->notificationId);
            } else {
                $this->release($wait);
            }

            return;
        }

        try {
            $errors = $email->deliver($this->notificationId, ! $inline);
        } catch (Throwable $error) {
            if (! $inline) {
                throw $error;
            }
            Log::warning('Notification email failed; the action was saved.', ['notification_id' => $this->notificationId, 'exception' => $error]);
            $email->unqueue($this->notificationId);

            return;
        }

        if ($errors !== [] && ! $inline) {
            throw new RuntimeException('Notification email '.$this->notificationId.' not sent: '.implode('; ', $errors));
        }
    }

    /** Gave up: the every-minute job may try again. */
    public function failed(?Throwable $error): void
    {
        app(EmailDelivery::class)->unqueue($this->notificationId);
    }
}
