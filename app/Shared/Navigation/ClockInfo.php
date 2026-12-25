<?php

namespace App\Shared\Navigation;

use App\Hr3\TimeCheck\FaceAttendance;
use App\Support\Db;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The header clock's popover (legacy public/include/clock-info.php): the server time and the signed-in person's day:
 * their shift (the one the clock-in kiosk would use), attendance, rest day, today's holiday and the next payroll
 * cut-off. Times are ISO 8601 with +08:00, so any device can count down to them.
 */
final class ClockInfo
{
    public function __construct(private FaceAttendance $attendance) {}

    /** @return array<string, mixed> */
    public function for(string $userId, ?string $employeeId, ?DateTimeImmutable $now = null): array
    {
        $tz = new DateTimeZone('Asia/Manila');
        $now ??= new DateTimeImmutable('now', $tz);
        $today = $now->format('Y-m-d');
        $iso = static fn (?string $v): ?string => $v ? (new DateTimeImmutable($v, $tz))->format(DATE_ATOM) : null;
        $out = ['now' => (int) round(microtime(true) * 1000), 'employee' => (string) $employeeId !== '', 'shift' => null,
            'rest_day' => false, 'attendance' => null, 'holiday' => null, 'cutoff' => null];
        try {
            if ((string) $employeeId !== '') {
                $schedule = $this->attendance->scheduleFor((string) $employeeId, $now);
                if ($schedule) {
                    [$start, $end] = FaceAttendance::window((string) $schedule['work_date'], (string) $schedule['start_time'], (string) $schedule['end_time'], (bool) $schedule['is_overnight'], $tz);
                    $out['shift'] = ['name' => (string) $schedule['shift_name'], 'work_date' => (string) $schedule['work_date'], 'start' => $start->format(DATE_ATOM), 'end' => $end->format(DATE_ATOM)];
                    if ($row = $this->attendance->attendanceFor((string) $schedule['schedule_id'], $userId)) {
                        $out['attendance'] = ['clock_in' => $iso($row['clock_in']), 'clock_out' => $iso($row['clock_out'])];
                    }
                } else {
                    $out['rest_day'] = (bool) Db::val("SELECT 1 FROM employee_schedules WHERE employee_id = ? AND work_date = ? AND status = 'rest_day' LIMIT 1", [$employeeId, $today]);
                }
            }
            $holiday = Db::one("SELECT h.holiday_name, ht.type_name, ht.color_code FROM holidays h
                LEFT JOIN holiday_types ht ON ht.holiday_type_id = h.holiday_type_id
                WHERE h.status = 'Active' AND (h.holiday_date = ? OR (h.is_recurring_yearly = 1 AND h.month = ? AND h.day = ?))
                ORDER BY CASE WHEN h.holiday_date = ? THEN 0 ELSE 1 END LIMIT 1", [$today, (int) $now->format('n'), (int) $now->format('j'), $today]);
            if ($holiday) {
                $color = (string) ($holiday['color_code'] ?? '');
                $out['holiday'] = ['name' => (string) $holiday['holiday_name'], 'type' => (string) ($holiday['type_name'] ?? ''), 'color' => preg_match('/^#[0-9a-f]{6}$/i', $color) ? $color : null];
            }
            // Payroll is semi-monthly: cut-off on the 15th and on the last day of the month.
            $cutoff = (int) $now->format('j') <= 15 ? $now->format('Y-m-15') : $now->format('Y-m-t');
            $payDate = Db::val("SELECT pay_date FROM payroll_periods WHERE run_type = 'Regular' AND end_date = ? LIMIT 1", [$cutoff]);
            $out['cutoff'] = ['date' => $cutoff, 'pay_date' => $payDate ?: null];
        } catch (Throwable $error) {
            Log::warning('clockInfo failed: '.$error->getMessage());
            $out['error'] = 'Some details could not be loaded.';
        }

        return $out;
    }
}
