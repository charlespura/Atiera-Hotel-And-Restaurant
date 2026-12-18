<?php

namespace App\Hr3\TimeCheck;

use App\Hr3\TimeAttendance\ExceptionService;
use App\Hr3\Timesheet\TimeRules;
use App\Hr3\Timesheet\TimesheetSync;
use App\Support\Db;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Clock in / clock out after a face match (legacy app/Hr3/TimeCheck/face-attendance.php, docs/hr3-processes.md):
 *   clock in   on a scheduled shift (today's, or last night's overnight shift), from attendance_early_minutes before
 *              the start until the shift ends; later than attendance_grace_minutes is late, counted from the start.
 *   clock out  the same attendance row, also after the shift end (overtime) and until attendance_clock_out_hours
 *              after the end; then the timesheet is made and the day is checked for attendance exceptions.
 *   face match the similarity % is saved (clock_in_match / clock_out_match) so a weak match goes to HR.
 *   decide()   the rule itself, no database; record() looks up, decides and writes.
 */
final class FaceAttendance
{
    public const EARLY_MINUTES = 30;       // defaults; the live values are the payroll settings attendance_*

    public const GRACE_MINUTES = 5;

    public const CLOCK_OUT_HOURS = 6;

    public const REPEAT_SECONDS = 120;     // the same person again within 2 minutes is a double scan, not a clock-out

    public function __construct(
        private TimeRules $timeRules,
        private TimesheetSync $timesheets,
        private ExceptionService $exceptions,
    ) {}

    /** @return array{0: DateTimeImmutable, 1: DateTimeImmutable} fa_shift_window() */
    public static function window(string $workDate, string $start, string $end, bool $overnight, DateTimeZone $tz): array
    {
        $from = new DateTimeImmutable("$workDate $start", $tz);
        $to = new DateTimeImmutable("$workDate $end", $tz);
        if ($overnight || $to <= $from) {
            $to = $to->modify('+1 day');
        }

        return [$from, $to];
    }

    /**
     * fa_decide(): what to do for this person now.
     *   $open      their attendance with a clock-in and no clock-out from yesterday or today (with the shift), or null
     *   $schedule  the shift to clock in to, or null; $existing  the attendance already saved for $schedule, or null
     *
     * @param  array<string, mixed>|null  $open
     * @param  array<string, mixed>|null  $schedule
     * @param  array<string, mixed>|null  $existing
     * @param  array<string, int>  $rules
     * @return array<string, mixed>
     */
    public static function decide(?array $open, ?array $schedule, ?array $existing, DateTimeImmutable $now, string $name, array $rules = []): array
    {
        $rules += ['early' => self::EARLY_MINUTES, 'grace' => self::GRACE_MINUTES, 'clock_out_hours' => self::CLOCK_OUT_HOURS];
        $tz = $now->getTimezone();
        if ($open) {
            [, $openEnd] = self::window((string) $open['work_date'], (string) $open['start_time'], (string) $open['end_time'], (bool) $open['is_overnight'], $tz);
            $clockIn = new DateTimeImmutable((string) $open['clock_in'], $tz);
            if ($now->getTimestamp() - $clockIn->getTimestamp() < self::REPEAT_SECONDS) {
                return ['action' => 'refuse', 'type' => 'info', 'message' => "{$name} already clocked in at ".$clockIn->format('H:i').'.'];
            }
            if ($now <= $openEnd->modify('+'.(int) $rules['clock_out_hours'].' hours')) {
                return ['action' => 'clock_out', 'attendance' => $open];
            }
            // Too long after that shift: leave the missing clock-out for HR and carry on.
        }

        if (! $schedule) {
            return ['action' => 'refuse', 'type' => 'error', 'message' => "⚠️ {$name} has no schedule or shift assigned for today."];
        }
        [$start, $end] = self::window((string) $schedule['work_date'], (string) $schedule['start_time'], (string) $schedule['end_time'], (bool) $schedule['is_overnight'], $tz);

        if ($existing) {
            if (! empty($existing['clock_out'])) {
                return ['action' => 'refuse', 'type' => 'error', 'message' => "{$name} already clocked out for this shift."];
            }

            return ['action' => 'refuse', 'type' => 'error',
                'message' => "{$name}'s shift ended at ".$end->format('H:i').' without a clock-out. File an attendance correction (Time & Attendance → Corrections).'];
        }

        $opens = $start->modify('-'.(int) $rules['early'].' minutes');
        if ($now < $opens) {
            return ['action' => 'refuse', 'type' => 'error',
                'message' => '⏳ Too early to clock in. Clock-in opens at '.$opens->format('H:i').' (your shift starts at '.$start->format('H:i').').'];
        }
        if ($now >= $end) {
            return ['action' => 'refuse', 'type' => 'error',
                'message' => "{$name}'s shift ended at ".$end->format('H:i').'. Ask your manager or HR to enter the attendance, or file an attendance correction.'];
        }
        $late = $now->getTimestamp() > $start->getTimestamp() + (int) $rules['grace'] * 60
            ? (int) ceil(($now->getTimestamp() - $start->getTimestamp()) / 60) : 0;

        return ['action' => 'clock_in', 'schedule' => $schedule, 'late_minutes' => $late];
    }

    /** @return array<string, mixed>|null fa_schedule_for(): today's shift, or last night's overnight shift while it runs */
    public function scheduleFor(string $employeeId, DateTimeImmutable $now): ?array
    {
        $today = $now->format('Y-m-d');
        $rows = Db::all("SELECT es.schedule_id, es.work_date, s.shift_id, s.name AS shift_name, s.start_time, s.end_time, s.is_overnight
                           FROM employee_schedules es
                           JOIN shifts s ON s.shift_id = es.shift_id
                          WHERE es.employee_id = ? AND es.status = 'scheduled'
                            AND (es.work_date = ? OR (es.work_date = ? AND s.is_overnight = 1))
                          ORDER BY es.work_date DESC", [$employeeId, $today, $now->modify('-1 day')->format('Y-m-d')]);
        $todays = null;
        $overnight = null;
        foreach ($rows as $row) {
            if ((string) $row['work_date'] === $today) {
                $todays ??= $row;
            } else {
                $overnight ??= $row;
            }
        }
        if ($overnight) {
            [$start, $end] = self::window((string) $overnight['work_date'], (string) $overnight['start_time'], (string) $overnight['end_time'], true, $now->getTimezone());
            if ($now >= $start && $now <= $end) {
                return $overnight;
            }
        }

        return $todays ?? $overnight;
    }

    /** @return array<string, mixed>|null fa_open_attendance(): their newest clock-in without a clock-out, yesterday or today */
    public function openAttendance(string $userId, DateTimeImmutable $now): ?array
    {
        return Db::one('SELECT a.attendance_id, a.schedule_id, a.clock_in, es.work_date, s.name AS shift_name, s.start_time, s.end_time, s.is_overnight
                          FROM attendance a
                          JOIN employee_schedules es ON es.schedule_id = a.schedule_id
                          JOIN shifts s ON s.shift_id = es.shift_id
                         WHERE a.user_id = ? AND a.clock_in IS NOT NULL AND a.clock_out IS NULL AND es.work_date BETWEEN ? AND ?
                         ORDER BY a.clock_in DESC LIMIT 1', [$userId, $now->modify('-1 day')->format('Y-m-d'), $now->format('Y-m-d')]);
    }

    /** @return array<string, mixed>|null */
    public function attendanceFor(string $scheduleId, string $userId): ?array
    {
        return Db::one('SELECT attendance_id, clock_in, clock_out FROM attendance WHERE schedule_id = ? AND user_id = ? LIMIT 1', [$scheduleId, $userId]);
    }

    /** fa_hours_text(): "8h 05m". */
    public static function hoursText(float $hours): string
    {
        $whole = (int) floor($hours);
        $minutes = (int) round(($hours - $whole) * 60);
        if ($minutes === 60) {
            $whole++;
            $minutes = 0;
        }

        return sprintf('%dh %02dm', $whole, $minutes);
    }

    /**
     * fa_record(): clock this person in or out and save the camera photo privately. $person: user_id, employee_id, name.
     * $match: the face service's similarity %, or null.
     *
     * @param  array{user_id: string, employee_id: string, name: string}  $person
     * @return array<string, mixed> ok, type (success|warning|error|info), action, message, speech, ...
     */
    public function record(array $person, string $jpeg, DateTimeImmutable $now, ?float $match = null): array
    {
        $name = $person['name'];
        $schedule = $this->scheduleFor($person['employee_id'], $now);
        $rules = $this->timeRules->rules();
        $decision = self::decide(
            $this->openAttendance($person['user_id'], $now),
            $schedule,
            $schedule ? $this->attendanceFor((string) $schedule['schedule_id'], $person['user_id']) : null,
            $now,
            $name,
            ['early' => $rules['early'], 'grace' => $rules['grace'], 'clock_out_hours' => $rules['clock_out_hours']],
        );
        if ($decision['action'] === 'refuse') {
            return ['ok' => false, 'type' => $decision['type'], 'action' => 'refuse', 'message' => $decision['message'], 'speech' => $decision['message']];
        }

        try {
            $photo = Hr3Files::storePhoto($jpeg);
        } catch (Throwable $error) {
            return ['ok' => false, 'type' => 'error', 'action' => 'refuse', 'message' => $error->getMessage(), 'speech' => ''];
        }
        $photoFile = Hr3Files::abs($photo, 'attendance');
        $at = $now->format('Y-m-d H:i:s');

        try {
            if ($decision['action'] === 'clock_in') {
                $shift = $decision['schedule'];
                Db::exec('INSERT INTO attendance (attendance_id, schedule_id, user_id, employee_id, clock_in, clock_in_image, clock_in_match) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [(string) Str::uuid(), $shift['schedule_id'], $person['user_id'], $person['employee_id'], $at, $photo, $match]);
                $late = (int) ($decision['late_minutes'] ?? 0);

                return ['ok' => true, 'type' => $late ? 'warning' : 'success', 'action' => 'clock_in', 'schedule_id' => $shift['schedule_id'],
                    'time' => $now->format('H:i'), 'late_minutes' => $late,
                    'shift' => $shift['shift_name'].' '.substr((string) $shift['start_time'], 0, 5).'–'.substr((string) $shift['end_time'], 0, 5),
                    'message' => "{$name} Clocked In! Shift: {$shift['shift_name']} ({$shift['start_time']}-{$shift['end_time']})".($late ? " · {$late} min late" : ''),
                    'speech' => "Welcome {$name}, you have successfully clocked in."];
            }

            $open = $decision['attendance'];
            $clockIn = new DateTimeImmutable((string) $open['clock_in'], $now->getTimezone());
            $hours = max(0, $now->getTimestamp() - $clockIn->getTimestamp()) / 3600;
            $changed = Db::exec('UPDATE attendance SET clock_out = ?, clock_out_image = ?, hours_worked = ?, clock_out_match = ? WHERE attendance_id = ? AND clock_out IS NULL',
                [$at, $photo, $hours, $match, $open['attendance_id']]);
            if ($changed !== 1) {
                @unlink((string) $photoFile);

                return ['ok' => false, 'type' => 'info', 'action' => 'refuse', 'message' => "{$name} already clocked out for this shift.", 'speech' => ''];
            }
            try {
                $this->timesheets->sync(['schedule_id' => (string) $open['schedule_id']]); // the day's timesheet
            } catch (Throwable $error) {
                Log::error('Timesheet after clock-out failed: '.$error->getMessage()); // the timesheet page makes it later
            }
            try {
                $this->exceptions->scanEmployee((string) $open['work_date'], (string) $open['work_date'], $person['employee_id']); // left early, overtime, weak match
            } catch (Throwable $error) {
                Log::error('Attendance exception check after clock-out failed: '.$error->getMessage()); // the night job checks it
            }

            return ['ok' => true, 'type' => 'success', 'action' => 'clock_out', 'schedule_id' => $open['schedule_id'],
                'time' => $now->format('H:i'), 'hours' => self::hoursText($hours),
                'message' => "{$name} Clocked Out! Hours worked: ".self::hoursText($hours),
                'speech' => "Goodbye {$name}, you have successfully clocked out."];
        } catch (Throwable $error) {
            @unlink((string) $photoFile);
            Log::error('Python clock-in save failed: '.$error->getMessage());

            return ['ok' => false, 'type' => 'error', 'action' => 'refuse', 'message' => __('❌ The attendance could not be saved. Please try again.'), 'speech' => ''];
        }
    }
}
