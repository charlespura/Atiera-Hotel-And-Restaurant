<?php

use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// "php artisan dev" runs the jobs below too, so a developer needs no second terminal.
DevCommands::artisan('schedule:work', 'scheduler');

// The server's cron runs "php artisan schedule:run" every minute (Windows: Task Scheduler); these replace tools/cron/*.php.
// Each job's last run shows on Settings > Monitoring & Maintenance (App\System\CronJobs).
Schedule::command('hr3:attendance-exceptions')->dailyAt('01:00')->withoutOverlapping();
Schedule::command('backup:run')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('hr1:retention')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('notifications:reminders')->dailyAt('07:00')->withoutOverlapping();
Schedule::command('lostfound:expire')->dailyAt('07:30')->withoutOverlapping();
Schedule::command('approvals:escalate')->dailyAt('08:00')->withoutOverlapping();
Schedule::command('loyalty:daily')->dailyAt('09:00')->withoutOverlapping(); // guests get these emails, so not at night
Schedule::command('notifications:discord')->everyMinute()->withoutOverlapping();
Schedule::command('notifications:email')->everyMinute()->withoutOverlapping();
Schedule::command('helpdesk:sla-check')->everyFiveMinutes()->withoutOverlapping();
