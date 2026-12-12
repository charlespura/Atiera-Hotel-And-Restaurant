<?php

namespace App\Console\Commands;

use App\Hr3\TimeAttendance\ExceptionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Nightly attendance check (legacy tools/cron/attendance-exceptions.php): absences, timesheets and exceptions of the last 3 days. */
final class AttendanceExceptionsCommand extends TrackedCommand
{
    protected $signature = 'hr3:attendance-exceptions {from?} {to?} {--by=cron}';

    protected $description = 'Detect HR3 absences and reconcile attendance exceptions';

    protected string $jobKey = 'attendance_exceptions';

    public function __construct(private ExceptionService $exceptions)
    {
        parent::__construct();
    }

    protected function work(): void
    {
        $today = now()->toDateString();
        $from = (string) ($this->argument('from') ?: now()->subDays(3)->toDateString());
        $to = (string) ($this->argument('to') ?: $today);
        if (! CarbonImmutable::canBeCreatedFromFormat($from, '!Y-m-d') || ! CarbonImmutable::canBeCreatedFromFormat($to, '!Y-m-d')) {
            $this->stop('Dates must use YYYY-MM-DD.');
        }
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        $message = $this->exceptions->recheckScheduled($from, $to);
        DB::table('erp_settings')->updateOrInsert(
            ['setting_key' => 'attendance_exceptions_checked_at'],
            ['value' => now()->toDateTimeString(), 'description' => 'HR3: last full attendance exception check'],
        );
        $this->say($message);
    }
}
