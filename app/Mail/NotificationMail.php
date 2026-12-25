<?php

namespace App\Mail;

use App\Shared\Notifications\NotificationRoutes;
use App\Support\Format;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Throwable;

/**
 * The email for one bell notification: who it is for, what happened, and one button that opens it in Atiera. The
 * button goes through the notification's open address, which marks it read and lands the person on the page their
 * role may open (NotificationRoutes::link()).
 */
final class NotificationMail extends Mailable
{
    /**
     * Button text for common types.
     *
     * @return array<string, string>
     */
    private static function labels(): array
    {
        return [
            'leave_requests' => __('View leave request'), 'employee_shift_requests' => __('View shift request'), 'employee_schedules' => __('View schedule'),
            'claims' => __('View claim'), 'timesheet' => __('View timesheet'), 'overtime_requests' => __('View overtime request'),
            'ob_requests' => __('View official business request'), 'attendance_exceptions' => __('View attendance exception'),
            'attendance_corrections' => __('View attendance correction'), 'diag_requests' => __('View check-up request'),
            'separations' => __('View separation'), 'compensation_adjustments' => __('View salary adjustment'), 'fin_vouchers' => __('View voucher'),
            'lost_items' => __('View found item'), 'lost_inquiries' => __('View lost item report'),
            'suppliers' => __('View supplier'), 'applicant_documents' => __('View applicant document'),
            'interviews' => __('View interview'), 'rest_orders' => __('View restaurant order'),
        ];
    }

    /**
     * @param  array{name?: string, role?: string}  $recipient
     * @param  array<string, mixed>  $notification
     */
    public function __construct(public array $recipient, public array $notification) {}

    /**
     * "Action needed: Ana Cruz filed a leave request" for work waiting on the person, else the notification title.
     *
     * @param array<string, mixed> $notification
     */
    public static function subjectFor(array $notification): string
    {
        $title = trim((string) ($notification['title'] ?? '')) ?: 'Notification';
        if (empty($notification['needs_action']) || stripos($title, 'action needed') === 0) {
            return $title;
        }
        $message = trim((string) ($notification['message'] ?? ''));
        $short = $message !== '' && mb_strlen($message) <= 90 && ! str_contains($message, "\n") && substr_count(rtrim($message, '.'), '. ') === 0;

        return __('Action needed: :message', ['message' => $short ? rtrim($message, '.') : $title]);
    }

    public static function openUrl(int $notificationId): string
    {
        return self::appLink('shared.notifications.open', ['id' => $notificationId], '/include/open-notification.php?id='.$notificationId);
    }

    /**
     * An email link always starts at APP_URL, never at the host or folder of the request that queued the email
     * (such as http://localhost/.../public when the email was sent from a local page).
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function appLink(string $route, array $parameters, string $fallbackPath): string
    {
        try {
            // route(..., false) keeps the folder of the current root (e.g. /Atiera/public), so cut the whole root off
            $absolute = route($route, $parameters);
            $root = rtrim(url('/'), '/');
            $path = str_starts_with($absolute, $root) ? substr($absolute, strlen($root)) : (string) parse_url($absolute, PHP_URL_PATH).(($query = parse_url($absolute, PHP_URL_QUERY)) ? '?'.$query : '');
        } catch (Throwable) {
            $path = $fallbackPath;
        }

        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::subjectFor($this->notification));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.notification', text: 'mail.notification-text', with: $this->details());
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $source = strtolower((string) ($this->notification['source_table'] ?? ''));
        $createdAt = strtotime((string) ($this->notification['created_at'] ?? '')) ?: time();
        $all = self::appLink('shared.settings.view-notification', [], '/shared/settings/view-notification');

        return [
            'appName' => (string) config('app.name', 'ATIERA Hotel & Restaurant'),
            'name' => trim((string) ($this->recipient['name'] ?? '')) ?: __('there'),
            'title' => trim((string) ($this->notification['title'] ?? '')) ?: 'Notification',
            'body' => (string) ($this->notification['message'] ?? __('You have a new notification.')),
            'module' => NotificationRoutes::meta($source)['module'],
            'date' => Format::date(date('Y-m-d H:i:s', $createdAt), 'F j, Y g:i A'),
            'needsAction' => ! empty($this->notification['needs_action']),
            'openUrl' => self::openUrl((int) ($this->notification['notification_id'] ?? 0)),
            'allUrl' => $all,
            'label' => self::labels()[$source] ?? __('Open in Atiera'),
        ];
    }
}
