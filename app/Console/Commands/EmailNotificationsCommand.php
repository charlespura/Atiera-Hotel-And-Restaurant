<?php

namespace App\Console\Commands;

use App\Shared\Notifications\EmailDelivery;
use Illuminate\Console\Command;

/** Notification emails (legacy tools/cron/email-notifications.php), every minute: up to 100 new notifications. */
final class EmailNotificationsCommand extends Command
{
    protected $signature = 'notifications:email {--limit=100}';

    protected $description = 'Email new notifications to the people who want email';

    public function handle(EmailDelivery $email): int
    {
        $r = $email->process(max(1, (int) $this->option('limit')));
        $this->line('['.date('Y-m-d H:i:s')."] Cron job completed - Processed: {$r['processed']}, Sent: {$r['sent']}, Failed: {$r['failed']}, Pending: {$r['pending']}");

        return self::SUCCESS;
    }
}
