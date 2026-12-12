<?php

namespace App\Console\Commands;

use App\Hr1\Onboarding\OnboardingReminders;
use App\Shared\Notifications\NotificationCleanup;
use App\Shared\Settings\ChatbotReviewService;

/**
 * Reminders and clean-up (legacy tools/cron/notification-reminders.php): onboarding reminders; then old notifications,
 * their log rows and ATIERAbot answers shared for review past 90 days are deleted. --date=YYYY-MM-DD sends the reminders
 * as on that day and skips the clean-up (for testing).
 */
final class NotificationRemindersCommand extends TrackedCommand
{
    protected $signature = 'notifications:reminders {--date= : Send the reminders as on this day (testing; no clean-up)} {--by=cron}';

    protected $description = 'Send onboarding reminders and delete old notifications';

    protected string $jobKey = 'notification_reminders';

    public function __construct(private OnboardingReminders $reminders, private NotificationCleanup $cleanup, private ChatbotReviewService $reviews)
    {
        parent::__construct();
    }

    protected function work(): void
    {
        $date = $this->option('date');
        $today = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null;
        $stamp = static fn (): string => '['.date('Y-m-d H:i:s').'] ';
        $this->say($stamp().'Onboarding reminders sent to '.$this->reminders->send($today).' people.');
        if ($today !== null) {
            $this->say($stamp().'Cleanup skipped (--date is for testing reminders).');

            return;
        }
        $cleaned = $this->cleanup->run();
        $this->say($stamp()."Cleanup: {$cleaned['read']} read and {$cleaned['unread']} unread old notifications deleted, {$cleaned['logs']} log rows.");
        if ($this->reviews->ready()) {
            $this->say($stamp().'Cleanup: '.$this->reviews->purge().' ATIERAbot answers shared for review were past 90 days and deleted.');
        }
    }
}
