<?php

namespace App\Console\Commands;

use App\Hr3\TimeAttendance\ExceptionService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class AttendanceExceptionsCommand extends Command
{
    protected $signature = 'hr3:attendance-exceptions {from?} {to?}';

    protected $description = 'Detect HR3 absences and reconcile attendance exceptions';

    public function handle(ExceptionService $exceptions): int
    {
        $today = now()->toDateString();
        $from = (string) ($this->argument('from') ?: now()->subDays(3)->toDateString());
        $to = (string) ($this->argument('to') ?: $today);
        if (! CarbonImmutable::canBeCreatedFromFormat($from, '!Y-m-d') || ! CarbonImmutable::canBeCreatedFromFormat($to, '!Y-m-d')) {
            $this->error('Dates must use YYYY-MM-DD.');

            return self::INVALID;
        }
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        $message = $exceptions->recheckScheduled($from, $to);
        DB::table('erp_settings')->updateOrInsert(
            ['setting_key' => 'attendance_exceptions_checked_at'],
            ['value' => now()->toDateTimeString(), 'description' => 'HR3: last full attendance exception check'],
        );
        $this->info($message);

        return self::SUCCESS;
    }
}
