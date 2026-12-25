<?php

namespace App\Hr3\TimeAttendance;

use App\Support\Db;
use Carbon\CarbonImmutable;

/**
 * The runner of legacy public/hr3/time-attendance/cronjob-absence.php: which dates to scan (yesterday and today by
 * default, "all" from the first schedule, or given dates), the absence totals ("stats"), and the scan itself in
 * windows of at most 92 days (AbsenceService::detect() handles one window).
 */
final class AbsenceDetection
{
    public function __construct(private AbsenceService $absences) {}

    public static function validDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false;
    }

    /** @return array{0: string, 1: string} the dates to scan, start first */
    public function range(string $action, mixed $start, mixed $end, bool $browser): array
    {
        $from = date('Y-m-d', strtotime('-1 day'));
        $to = date('Y-m-d');
        if ($action === 'all') {
            $from = (string) (Db::val("SELECT MIN(work_date) FROM employee_schedules WHERE status = 'scheduled'") ?? $from);
        } elseif (self::validDate($start)) {
            $from = $start;
            $to = self::validDate($end) ? $end : $start;
        }
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        // A browser run covers at most 92 days (a quarter), so a typo cannot scan years.
        if ($browser && (strtotime($to) - strtotime($from)) / 86400 > 92) {
            $from = date('Y-m-d', (int) strtotime("$to -92 days"));
        }

        return [$from, $to];
    }

    /** @return array<string, mixed> */
    public function stats(string $from, string $to): array
    {
        $stats = Db::one("SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'Recorded' THEN 1 ELSE 0 END) AS unexcused,
                               SUM(CASE WHEN status = 'Excused' THEN 1 ELSE 0 END) AS excused, COALESCE(SUM(deducted_amount), 0) AS total_deductions
                          FROM absences WHERE absence_date BETWEEN ? AND ?", [$from, $to]) ?? [];
        foreach (['total', 'unexcused', 'excused'] as $count) {
            $stats[$count] = (int) ($stats[$count] ?? 0); // MariaDB returns SUM() as text
        }

        return $stats;
    }

    /** Absences written from $from to $to, scanned in windows of 92 days. */
    public function run(string $from, string $to): int
    {
        $detected = 0;
        $cursor = CarbonImmutable::parse($from);
        $last = CarbonImmutable::parse($to);
        while ($cursor->lte($last)) {
            $windowEnd = $cursor->addDays(91)->min($last);
            $detected += $this->absences->detect(null, $cursor->toDateString(), $windowEnd->toDateString())['count'];
            $cursor = $windowEnd->addDay();
        }

        return $detected;
    }
}
