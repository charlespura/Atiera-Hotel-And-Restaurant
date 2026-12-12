<?php

namespace App\Shared\Notifications;

use App\Shared\Settings\NotificationPreferenceService;
use App\Support\Db;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Notification emails (legacy processEmailNotifications() and its helpers in public/shared/settings/email-notification.php),
 * sent every minute by php artisan notifications:email and by "Send now" on Email settings. A notification is emailed when
 * its alerts are on, it is from the last day, and it has no "sent" or "pending" row in email_log yet. The recipient is the
 * person it is addressed to, if they want email for everything and for the notification's department. Every attempt is
 * written to email_log (sent, failed, or pending with the reason nobody could be emailed).
 */
final class EmailDelivery
{
    public function __construct(private NotificationPreferenceService $preferences) {}

    /** @return array{processed: int, sent: int, failed: int, pending: int, errors: list<string>} */
    public function process(int $limit = 50): array
    {
        $results = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'pending' => 0, 'errors' => []];
        try {
            $notifications = Db::all("SELECT n.* FROM notifications n
                LEFT JOIN email_log el ON n.notification_id = el.notification_id AND el.status IN ('sent', 'pending')
                WHERE n.is_enabled = 1 AND n.created_at >= ? AND el.log_id IS NULL
                ORDER BY n.created_at ASC LIMIT ".max(1, $limit), [now()->subDay()->format('Y-m-d H:i:s')]);
            foreach ($notifications as $notification) {
                $results['processed']++;
                $recipients = $this->recipients($notification);
                if (! $recipients) {
                    $this->log((int) $notification['notification_id'], null, 'pending', 'No recipients found for this notification');
                    $results['pending']++;

                    continue;
                }
                foreach ($recipients as $recipient) {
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

    /** getNotificationRecipients(): the addressed person, with the legacy "pending" log rows when they cannot be emailed. */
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

    /** sendEmailNotification(): null when sent, else the error (both logged). */
    public function send(array $recipient, array $notification): ?string
    {
        if (empty($recipient['email'])) {
            $this->log((int) $notification['notification_id'], $recipient, 'pending', 'No email address provided');

            return 'No email address provided';
        }
        try {
            $content = $this->content($recipient, $notification);
            Mail::send([], [], static function ($message) use ($recipient, $content): void {
                $message->to($recipient['email'], $recipient['name'])->subject($content['subject'])->html($content['html'])->text($content['plain']);
            });
            $this->log((int) $notification['notification_id'], $recipient, 'sent');

            return null;
        } catch (Throwable $error) {
            $this->log((int) $notification['notification_id'], $recipient, 'failed', $error->getMessage());

            return $error->getMessage();
        }
    }

    /** prepareEmailContent(): subject, HTML and plain text, with one button that opens the notification for the viewer. */
    public function content(array $recipient, array $notification): array
    {
        $appName = (string) config('app.name', 'HR Management System');
        $base = rtrim((string) config('app.url'), '/');
        $openUrl = $base.'/include/open-notification.php?id='.(int) ($notification['notification_id'] ?? 0);
        $allUrl = $base.'/shared/settings/view-notification';
        $type = (string) ($notification['source_table'] ?? 'notification');
        $title = (string) ($notification['title'] ?? 'Notification');
        $message = (string) ($notification['message'] ?? 'You have a new notification.');
        $label = [
            'leave_requests' => 'View leave request', 'employee_shift_requests' => 'View shift request', 'employee_schedules' => 'View schedule',
            'claims' => 'View claim', 'timesheet' => 'View timesheet', 'overtime_requests' => 'View overtime request', 'ob_requests' => 'View official business request',
            'attendance_exceptions' => 'View attendance exception', 'attendance_corrections' => 'View attendance correction', 'diag_requests' => 'View check-up request',
        ][$type] ?? 'Open notification';
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $typeText = ucwords(str_replace('_', ' ', $type));
        $date = date('F j, Y g:i A', strtotime((string) $notification['created_at']));
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>'
            .'<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0;">'
            .'<div style="max-width: 600px; margin: 0 auto; padding: 20px;">'
            .'<div style="background-color: #4F46E5; color: white; padding: 20px; text-align: center; border-radius: 8px 8px 0 0;"><h2 style="margin:0;">'.$e($appName).'</h2></div>'
            .'<div style="padding: 30px 20px; background-color: #f9fafb;"><h3 style="margin-top:0;">Hello '.$e((string) $recipient['name']).',</h3>'
            .'<div style="background-color: white; padding: 20px; border-radius: 8px; margin: 20px 0; border: 1px solid #e5e7eb;">'
            .'<h4 style="color: #4F46E5; margin-top: 0; margin-bottom: 15px;">'.$e($title).'</h4><p>'.nl2br($e($message)).'</p>'
            .'<table style="width: 100%; border-collapse: collapse; margin: 15px 0;">'
            .'<tr><td style="padding: 10px; border-bottom: 1px solid #e5e7eb; font-weight: bold; width: 30%; background-color: #f3f4f6;">Type:</td><td style="padding: 10px; border-bottom: 1px solid #e5e7eb;">'.$e($typeText).'</td></tr>'
            .'<tr><td style="padding: 10px; border-bottom: 1px solid #e5e7eb; font-weight: bold; background-color: #f3f4f6;">Date:</td><td style="padding: 10px; border-bottom: 1px solid #e5e7eb;">'.$e($date).'</td></tr>'
            .'<tr><td style="padding: 10px; border-bottom: 1px solid #e5e7eb; font-weight: bold; background-color: #f3f4f6;">Role:</td><td style="padding: 10px; border-bottom: 1px solid #e5e7eb;">'.$e(ucfirst((string) $recipient['role'])).'</td></tr>'
            .'</table><p><a href="'.$e($openUrl).'" style="background-color: #4F46E5; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block;">'.$e($label).'</a></p></div>'
            .'<p style="margin-top: 30px;"><a href="'.$e($allUrl).'" style="color: #4F46E5;">View all notifications in dashboard</a></p></div>'
            .'<div style="text-align: center; padding: 20px; font-size: 12px; color: #666; background-color: #f3f4f6; border-radius: 0 0 8px 8px;">'
            .'<p style="margin:0;">This is an automated message from '.$e($appName).'. Please do not reply to this email.</p>'
            .'<p style="margin:10px 0 0 0;">&copy; '.date('Y').' '.$e($appName).'. All rights reserved.</p></div></div></body></html>';
        $plain = "Hello {$recipient['name']},\n\n$title\n\n$message\n\nDetails:\n- Type: $typeText\n- Date: $date\n- Role: {$recipient['role']}\n\n"
            ."View this notification: $openUrl\nAll notifications: $allUrl\n\n--\nThis is an automated message. Please do not reply.\n";

        return ['subject' => "[$appName] $title", 'html' => $html, 'plain' => $plain];
    }

    /** logEmailAttempt(). */
    public function log(int $notificationId, ?array $recipient, string $status, ?string $error = null): void
    {
        try {
            $status = in_array($status, ['sent', 'failed', 'pending'], true) ? $status : 'pending';
            Db::exec('INSERT INTO email_log (notification_id, recipient_email, recipient_id, recipient_role, subject, status, error_message, sent_at, created_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                $notificationId, $recipient['email'] ?? null, $recipient['user_id'] ?? null, $recipient['role'] ?? null, 'Notification', $status, $error,
                $status === 'sent' ? date('Y-m-d H:i:s') : null, date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $exception) {
            Log::error('Email log insert failed: '.$exception->getMessage());
        }
    }
}
