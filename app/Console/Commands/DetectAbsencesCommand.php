<?php

namespace App\Console\Commands;

use App\Hr3\TimeAttendance\AbsenceDetection;
use Illuminate\Console\Command;
use Throwable;

/**
 * php artisan hr3:detect-absences                         yesterday and today
 * php artisan hr3:detect-absences all                     from the first schedule
 * php artisan hr3:detect-absences 2026-11-01 2026-11-15   those dates
 * php artisan hr3:detect-absences stats [start] [end]     the absence totals only
 * (legacy: php public/hr3/time-attendance/cronjob-absence.php with the same arguments)
 */
final class DetectAbsencesCommand extends Command
{
    protected $signature = 'hr3:detect-absences {action?} {start?} {end?}';

    protected $description = 'Record HR3 absences for scheduled shifts that ended with no clock-in';

    public function handle(AbsenceDetection $detection): int
    {
        $action = (string) ($this->argument('action') ?? 'range');
        [$start, $end] = $action === 'stats'
            ? [$this->argument('start'), $this->argument('end')]
            : [$this->argument('action'), $this->argument('start')];
        [$from, $to] = $detection->range($action, $start, $end, false);
        try {
            $reply = $action === 'stats'
                ? ['success' => true, 'stats' => $detection->stats($from, $to), 'start_date' => $from, 'end_date' => $to]
                : ['success' => true, 'detected' => $detection->run($from, $to), 'start_date' => $from, 'end_date' => $to,
                    'message' => "Absence detection completed for $from to $to"];
        } catch (Throwable $error) {
            report($error);
            $this->line((string) json_encode(['success' => false, 'error' => 'Absence detection failed. See the server log.'], JSON_PRETTY_PRINT));

            return self::FAILURE;
        }
        $this->line((string) json_encode($reply, JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }
}
