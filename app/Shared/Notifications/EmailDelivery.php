<?php

namespace App\Shared\Notifications;

use App\Mail\NotificationMail;
use App\Shared\Settings\NotificationPreferenceService;
use App\Shared\User\LocalePreference;
use App\Support\Db;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Traits\Localizable;
use Throwable;

/**
 * Notification emails. Real time: when Notifier saves a notification with alerts on, queue() writes a "Queued for
 * sending" row to email_log and queues SendNotificationEmail, which the queue worker sends within seconds (deliver()).
 * Backup: php artisan notifications:email (every minute) and "Send now" on Email settings send what is left: alerts on,
 * from the last day, and no "sent" or "pending" row in email_log yet. A "Queued" row older than 15 minutes counts as
 * left, so nothing is lost when the worker is not running.
 *
 * The recipient is the person it is addressed to: their employee personal email, else their account email, if they
 * want email for everything and for the notification's department. Every attempt is written to email_log (sent,
 * failed, or pending with the reason nobody could be emailed), and both paths share the sending limits
 * (NotificationEmailLimiter).
 */
final class EmailDelivery
{
    use Localizable;

    public const QUEUED = 'Queued for sending';

    /** Minutes after which a queued email that was never sent goes to the every-minute job. */
    private const STALE_MINUTES = 15;

    public function __construct(private NotificationPreferenceService $preferences, private NotificationEmailLimiter $limiter) {}

    /**
     * Queues the email of a notification Notifier just saved. It goes out once the surrounding transaction commits,
     * after the delay set for its type (mail.notifications.delays). Errors never interrupt the caller.
     */
    public function queue(int $notificationId, string $recipientId, string $source): void
    {
        if ($notificationId <= 0 || ! config('mail.notifications.realtime', true)) {
            return;
        }
        try {
            $this->markQueued($notificationId);
            LaravelDB::afterCommit(function () use ($notificationId, $recipientId, $source): void {
                try {
                    $job = new SendNotificationEmail($notificationId, $recipientId);
                    $delay = (int) (config('mail.notifications.delays', [])[strtolower($source)] ?? 0);
                    if ($delay > 0) {
                        $job->delay($delay);
                    }
                    app(Dispatcher::class)->dispatch($job);
                } catch (Throwable $error) {
                    Log::warning('Notification email not queued; the every-minute job will send it.', ['notification_id' => $notificationId, 'exception' => $error]);
                    $this->unqueue($notificationId);
                }
            });
        } catch (Throwable $error) {
            Log::warning('Notification email not queued; the every-minute job will send it.', ['notification_id' => $notificationId, 'exception' => $error]);
        }
    }

    /**
     * Sends a queued notification email now (SendNotificationEmail). People who already got it are skipped, so the job
     * and the every-minute job never email anyone twice. $retrying: keep it marked as queued after a failure, because
     * the job will try again.
     *
     * @return list<string> errors of the sends that failed
     */
    public function deliver(int $notificationId, bool $retrying = false): array
    {
        $notification = Db::one('SELECT * FROM notifications WHERE notification_id = ?', [$notificationId]);
        $this->unqueue($notificationId);
        if (! $notification || ! (int) ($notification['is_enabled'] ?? 0)) {
            return [];
        }
        $recipients = $this->recipients($notification);
        if (! $recipients) {
            $this->log($notificationId, null, 'pending', 'No recipients found for this notification');

            return [];
        }
        $sent = array_map(static fn (array $row): string => strtolower((string) $row['recipient_email']),
            Db::all("SELECT recipient_email FROM email_log WHERE notification_id = ? AND status = 'sent'", [$notificationId]));
        $errors = [];
        foreach ($recipients as $recipient) {
            if (in_array(strtolower((string) $recipient['email']), $sent, true)) {
                continue;
            }
            $this->limiter->hit((string) ($notification['recipient_id'] ?? ''));
            $error = $this->send($recipient, $notification);
            if ($error !== null) {
                $errors[] = $error;
            }
        }
        if ($errors && $retrying) {
            $this->markQueued($notificationId);
        }

        return $errors;
    }

    /** Removes the "Queued for sending" row: the email was sent, given up, or left to the every-minute job. */
    public function unqueue(int $notificationId): void
    {
        try {
            Db::exec("DELETE FROM email_log WHERE notification_id = ? AND status = 'pending' AND error_message = ?", [$notificationId, self::QUEUED]);
        } catch (Throwable $exception) {
            Log::notice('Queued email marker not removed: '.$exception->getMessage());
        }
    }

    private function markQueued(int $notificationId): void
    {
        $this->log($notificationId, null, 'pending', self::QUEUED);
    }

    /**
     * The backup job: emails what the queue did not. held: notifications over the sending limits, left for the next run.
     *
     * @return array{processed: int, sent: int, failed: int, pending: int, held: int, errors: list<string>}
     */
    public function process(int $limit = 50): array
    {
        $results = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'pending' => 0, 'held' => 0, 'errors' => []];
        try {
            $notifications = Db::all("SELECT n.* FROM notifications n
                LEFT JOIN email_log el ON n.notification_id = el.notification_id
                    AND (el.status = 'sent' OR (el.status = 'pending' AND (el.error_message IS NULL OR el.error_message <> ? OR el.created_at >= ?)))
                WHERE n.is_enabled = 1 AND n.created_at >= ? AND el.log_id IS NULL
                ORDER BY n.created_at ASC LIMIT ".max(1, $limit), [self::QUEUED, now()->subMinutes(self::STALE_MINUTES)->format('Y-m-d H:i:s'), now()->subDay()->format('Y-m-d H:i:s')]);
            foreach ($notifications as $notification) {
                if ($this->limiter->waitFor((string) ($notification['recipient_id'] ?? '')) > 0) {
                    $results['held']++;

                    continue;
                }
                $results['processed']++;
                $this->unqueue((int) $notification['notification_id']);
                $recipients = $this->recipients($notification);
                if (! $recipients) {
                    $this->log((int) $notification['notification_id'], null, 'pending', 'No recipients found for this notification');
                    $results['pending']++;

                    continue;
                }
                foreach ($recipients as $recipient) {
                    $this->limiter->hit((string) ($notification['recipient_id'] ?? ''));
                    $error = $this->send($recipient, $notification);
                    if ($error === null) {
                        $results['sent']++;
                    } else {
                        $results['failed']++;
                        $results['errors'][] = $error;
                    }
                }
                usleep(100000); // do not overwhelm the mail server
            }
        } catch (Throwable $error) {
            $results['errors'][] = 'Process error: '.$error->getMessage();
            Log::error('Email notification process error: '.$error->getMessage());
        }
        $results['errors'] = array_values(array_unique($results['errors']));

        return $results;
    }

    /** Whether the person wants email for everything and for the notification's department. */
    private function wantsEmail(string $userId, string $source): bool
    {
        $prefs = $this->preferences->preferences($userId);
        $department = NotificationRoutes::meta($source)['department'];

        return $prefs['email'] && ($prefs['departments'][$department]['email'] ?? true);
    }

    /**
     * getNotificationRecipients(): the addressed person, with the legacy "pending" log rows when they cannot be emailed.
     *
     * @param array<string, mixed> $notification
     * @return list<array<string, mixed>>
     */
    public function recipients(array $notification): array
    {
        $id = (int) $notification['notification_id'];
        $recipientId = trim((string) ($notification['recipient_id'] ?? ''));
        if (($notification['recipient_role'] ?? '') !== 'employee') {
            return [];
        }
        if ($recipientId === '') {
            $this->log($id, null, 'pending', 'No recipient ID provided for employee notification');

            return [];
        }
        $recipients = [];
        $employees = Db::all('SELECT employee_id, personal_email, first_name, last_name, user_id FROM employees WHERE employee_id = ? OR user_id = ?', [$recipientId, $recipientId]);
        foreach ($employees as $row) {
            $employeeId = (string) $row['employee_id'];
            $name = trim($row['first_name'].' '.$row['last_name']);
            $prefUserId = (string) (($row['user_id'] ?: $employeeId) ?: $recipientId);
            $email = (string) ($row['personal_email'] ?? '');
            if ($email === '' && ! empty($row['user_id'])) {
                $email = (string) (Db::val('SELECT email FROM users WHERE user_id = ?', [$row['user_id']]) ?? '');
            }
            if (! $this->wantsEmail($prefUserId, (string) $notification['source_table'])) {
                $this->log($id, ['user_id' => $employeeId, 'email' => $email !== '' ? $email : null, 'role' => 'employee'], 'pending', 'Email is off for this person (Notification Preferences)');
            } elseif ($email === '') {
                $this->log($id, ['user_id' => $employeeId, 'email' => null, 'role' => 'employee'], 'pending', 'Employee found but no email address. Please update employee record.');
            } elseif (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->log($id, ['user_id' => $employeeId, 'email' => null, 'role' => 'employee'], 'pending', 'Employee has invalid email format: '.$email);
            } else {
                $recipients[] = ['user_id' => $employeeId, 'email' => $email, 'name' => $name, 'role' => 'employee'];
            }
        }
        if (! $employees) {
            $user = Db::one('SELECT user_id, email, username FROM users WHERE user_id = ?', [$recipientId]);
            if (! $user) {
                $this->log($id, ['user_id' => $recipientId, 'email' => null, 'role' => 'employee'], 'pending', 'No employee or user found with ID: '.$recipientId);
            } elseif ($this->wantsEmail($recipientId, (string) $notification['source_table']) && ! empty($user['email'])) {
                $recipients[] = ['user_id' => $user['user_id'], 'email' => $user['email'], 'name' => $user['username'], 'role' => 'employee'];
            } else {
                $this->log($id, ['user_id' => $recipientId, 'email' => null, 'role' => 'employee'], 'pending', 'User found but email disabled or no email address');
            }
        }

        return $recipients;
    }

    /**
     * sendEmailNotification(): null when sent, else the error (both logged).
     *
     * @param array<string, mixed> $notification
     * @param array<string, mixed> $recipient
     */
    public function send(array $recipient, array $notification): ?string
    {
        $locale = app(LocalePreference::class)->forRecipient((string) ($recipient['user_id'] ?? ''));

        return $this->withLocale($locale, fn (): ?string => $this->sendLocalized($recipient, $notification));
    }

    /** @param array<string, mixed> $recipient
     * @param  array<string, mixed>  $notification
     */
    private function sendLocalized(array $recipient, array $notification): ?string
    {
        if (empty($recipient['email'])) {
            $this->log((int) $notification['notification_id'], $recipient, 'pending', 'No email address provided');

            return 'No email address provided';
        }
        try {
            $mail = (new NotificationMail($recipient, $notification))->locale(app()->getLocale());
            Mail::to($recipient['email'], (string) ($recipient['name'] ?? ''))->send($mail);
            $this->log((int) $notification['notification_id'], $recipient, 'sent', null, $mail->envelope()->subject);

            return null;
        } catch (Throwable $error) {
            $this->log((int) $notification['notification_id'], $recipient, 'failed', $error->getMessage());

            return $error->getMessage();
        }
    }

    /**
     * Subject, HTML and plain text of a notification email (preview on Email settings and the tests).
     *
     * @param array<mixed> $notification
     * @param array<mixed> $recipient
     * @return array<string, string>
     */
    public function content(array $recipient, array $notification): array
    {
        $locale = app(LocalePreference::class)->forRecipient((string) ($recipient['user_id'] ?? ''));

        return $this->withLocale($locale, fn (): array => $this->localizedContent($recipient, $notification));
    }

    /** @param array<string, mixed> $recipient
     * @param  array<string, mixed>  $notification
     * @return array{subject: string, html: string, plain: string}
     */
    private function localizedContent(array $recipient, array $notification): array
    {
        $mail = (new NotificationMail($recipient, $notification))->locale(app()->getLocale());
        $details = $mail->details();

        return [
            'subject' => NotificationMail::subjectFor($notification),
            'html' => view('mail.notification', $details)->render(),
            'plain' => view('mail.notification-text', $details)->render(),
        ];
    }

    /**
     * logEmailAttempt().
     *
     * @param array<string, mixed>|null $recipient
     */
    public function log(int $notificationId, ?array $recipient, string $status, ?string $error = null, ?string $subject = null): void
    {
        try {
            $status = in_array($status, ['sent', 'failed', 'pending'], true) ? $status : 'pending';
            Db::exec('INSERT INTO email_log (notification_id, recipient_email, recipient_id, recipient_role, subject, status, error_message, sent_at, created_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                $notificationId, $recipient['email'] ?? null, $recipient['user_id'] ?? null, $recipient['role'] ?? null, mb_substr($subject ?? 'Notification', 0, 255), $status, $error,
                $status === 'sent' ? date('Y-m-d H:i:s') : null, date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $exception) {
            Log::error('Email log insert failed: '.$exception->getMessage());
        }
    }
}
