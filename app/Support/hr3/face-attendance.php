<?php

/**
 * Clock in / clock out after a face match, for the Python clock-in page (public/hr3/time-check/verify-python.php).
 *
 * The rule for the clock-in kiosk (docs/hr3-processes.md); the old Face++ kiosk was retired:
 *   clock in   on a scheduled shift (today's, or last night's overnight shift), from attendance_early_minutes
 *              (30) before the start until the shift ends. Paid time still starts at the shift start; a clock-in
 *              later than attendance_grace_minutes (5) is late, counted from the start (app/Support/hr3/time.php).
 *   clock out  updates the same attendance row, also after the shift end (overtime) and the next morning for an
 *              overnight shift, until attendance_clock_out_hours (6) after the end. Then the timesheet is made and
 *              the day is checked for attendance exceptions (app/Support/hr3/exceptions.php).
 *   face match the similarity % of each clock-in and clock-out is saved (attendance.clock_in_match / clock_out_match),
 *              so a weak match goes to HR as an exception.
 *   too late   a missed clock-out or a shift that ended without a clock-in is fixed with an attendance correction.
 *
 *   fa_decide(...)  the rule itself, no database (tests/face-python.test.cjs)
 *   fa_record(...)  look up, decide and write
 */

const FA_EARLY_MINUTES = 30;       // defaults; the live values are the payroll settings attendance_*
const FA_GRACE_MINUTES = 5;
const FA_CLOCK_OUT_HOURS = 6;      // an open clock-in can be closed until 6 hours after its shift ends
const FA_REPEAT_SECONDS = 120;     // the same person again within 2 minutes is a double scan, not a clock-out

/** [start, end] of a shift as DateTimeImmutable, end on the next day for overnight shifts. */
function fa_shift_window(string $workDate, string $start, string $end, bool $overnight, DateTimeZone $tz): array
{
    $from = new DateTimeImmutable("$workDate $start", $tz);
    $to = new DateTimeImmutable("$workDate $end", $tz);
    if ($overnight || $to <= $from) {
        $to = $to->modify('+1 day');
    }
    return [$from, $to];
}

/**
 * What to do for this person now. Inputs are plain rows, so it can be tested without a database:
 *   $open      their attendance row with a clock-in and no clock-out from yesterday or today (with the shift's
 *              work_date, start_time, end_time, is_overnight, shift_name), or null
 *   $schedule  the shift to clock in to (fa_schedule_for()), or null
 *   $existing  the attendance row already saved for $schedule, or null
 * Returns ['action' => 'clock_in'|'clock_out'|'refuse', 'message' => ..., ...].
 */
function fa_decide(?array $open, ?array $schedule, ?array $existing, DateTimeImmutable $now, string $name, array $rules = []): array
{
    $rules += ['early' => FA_EARLY_MINUTES, 'grace' => FA_GRACE_MINUTES, 'clock_out_hours' => FA_CLOCK_OUT_HOURS];
    $tz = $now->getTimezone();
    if ($open) {
        [, $openEnd] = fa_shift_window($open['work_date'], $open['start_time'], $open['end_time'], (bool) $open['is_overnight'], $tz);
        $clockIn = new DateTimeImmutable($open['clock_in'], $tz);
        if ($now->getTimestamp() - $clockIn->getTimestamp() < FA_REPEAT_SECONDS) {
            return ['action' => 'refuse', 'type' => 'info',
                'message' => "{$name} already clocked in at " . $clockIn->format('H:i') . '.'];
        }
        if ($now <= $openEnd->modify('+' . (int) $rules['clock_out_hours'] . ' hours')) {
            return ['action' => 'clock_out', 'attendance' => $open];
        }
        // Too long after that shift: leave the missing clock-out for HR (Attendance Anomaly) and carry on.
    }

    if (!$schedule) {
        return ['action' => 'refuse', 'type' => 'error', 'message' => "⚠️ {$name} has no schedule or shift assigned for today."];
    }
    [$start, $end] = fa_shift_window($schedule['work_date'], $schedule['start_time'], $schedule['end_time'], (bool) $schedule['is_overnight'], $tz);

    if ($existing) {
        if (!empty($existing['clock_out'])) {
            return ['action' => 'refuse', 'type' => 'error', 'message' => "{$name} already clocked out for this shift."];
        }
        return ['action' => 'refuse', 'type' => 'error',
            'message' => "{$name}'s shift ended at " . $end->format('H:i') . ' without a clock-out. File an attendance correction (Time & Attendance → Corrections).'];
    }

    $opens = $start->modify('-' . (int) $rules['early'] . ' minutes');
    if ($now < $opens) {
        return ['action' => 'refuse', 'type' => 'error',
            'message' => '⏳ Too early to clock in. Clock-in opens at ' . $opens->format('H:i') . ' (your shift starts at ' . $start->format('H:i') . ').'];
    }
    if ($now >= $end) {
        return ['action' => 'refuse', 'type' => 'error',
            'message' => "{$name}'s shift ended at " . $end->format('H:i') . '. Ask your manager or HR to enter the attendance, or file an attendance correction.'];
    }
    $late = $now->getTimestamp() > $start->getTimestamp() + (int) $rules['grace'] * 60
        ? (int) ceil(($now->getTimestamp() - $start->getTimestamp()) / 60) : 0;
    return ['action' => 'clock_in', 'schedule' => $schedule, 'late_minutes' => $late];
}

/** The live attendance settings (hr3_rules()), in fa_decide() terms. */
function fa_rules(): array
{
    $rules = hr3_rules();
    return ['early' => $rules['early'], 'grace' => $rules['grace'], 'clock_out_hours' => $rules['clock_out_hours']];
}

/** Today's shift, or last night's overnight shift when now is inside it (the one running now wins). */
function fa_schedule_for(mysqli $db, string $employeeId, DateTimeImmutable $now): ?array
{
    $sql = "SELECT es.schedule_id, es.work_date, s.shift_id, s.name AS shift_name, s.start_time, s.end_time, s.is_overnight
              FROM employee_schedules es
              JOIN shifts s ON s.shift_id = es.shift_id
             WHERE es.employee_id = ? AND es.status = 'scheduled'
               AND (es.work_date = ? OR (es.work_date = ? AND s.is_overnight = 1))
             ORDER BY es.work_date DESC";
    $stmt = $db->prepare($sql);
    $today = $now->format('Y-m-d');
    $yesterday = $now->modify('-1 day')->format('Y-m-d');
    $stmt->bind_param('sss', $employeeId, $today, $yesterday);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $todays = null;
    $overnight = null;
    foreach ($rows as $row) {
        if ($row['work_date'] === $today) {
            $todays = $todays ?? $row;
        } else {
            $overnight = $overnight ?? $row;
        }
    }
    if ($overnight) {
        [$start, $end] = fa_shift_window($overnight['work_date'], $overnight['start_time'], $overnight['end_time'], true, $now->getTimezone());
        if ($now >= $start && $now <= $end) {
            return $overnight;
        }
    }
    return $todays ?? $overnight;
}

/** Their newest clock-in without a clock-out, on yesterday's or today's shift. */
function fa_open_attendance(mysqli $db, string $userId, DateTimeImmutable $now): ?array
{
    $sql = "SELECT a.attendance_id, a.schedule_id, a.clock_in, es.work_date, s.name AS shift_name,
                   s.start_time, s.end_time, s.is_overnight
              FROM attendance a
              JOIN employee_schedules es ON es.schedule_id = a.schedule_id
              JOIN shifts s ON s.shift_id = es.shift_id
             WHERE a.user_id = ? AND a.clock_in IS NOT NULL AND a.clock_out IS NULL
               AND es.work_date BETWEEN ? AND ?
             ORDER BY a.clock_in DESC
             LIMIT 1";
    $stmt = $db->prepare($sql);
    $from = $now->modify('-1 day')->format('Y-m-d');
    $to = $now->format('Y-m-d');
    $stmt->bind_param('sss', $userId, $from, $to);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function fa_attendance_for(mysqli $db, string $scheduleId, string $userId): ?array
{
    $stmt = $db->prepare('SELECT attendance_id, clock_in, clock_out FROM attendance WHERE schedule_id = ? AND user_id = ? LIMIT 1');
    $stmt->bind_param('ss', $scheduleId, $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/** "8h 05m" from hours. */
function fa_hours_text(float $hours): string
{
    $whole = (int) floor($hours);
    $minutes = (int) round(($hours - $whole) * 60);
    if ($minutes === 60) {
        $whole++;
        $minutes = 0;
    }
    return sprintf('%dh %02dm', $whole, $minutes);
}

/** Whether attendance has the face match columns (20261218_hr3_workforce_flow.sql), checked once per request. */
function fa_has_match_columns(mysqli $db): bool
{
    static $has = null;
    if ($has === null) {
        try {
            $result = $db->query("SHOW COLUMNS FROM attendance LIKE 'clock_in_match'");
            $has = $result && $result->num_rows > 0;
        } catch (Throwable $error) {
            $has = false;
        }
    }
    return $has;
}

/**
 * Clock this person in or out and save the camera photo (privately).
 * $person: user_id, employee_id, name. $photoDir: no longer used (kept for callers). $match: the face service's
 * similarity % (saved for the weak-match exception), or null.
 * Returns ['ok' => bool, 'type' => 'success'|'error'|'info', 'action' => ..., 'message' => ..., 'speech' => ...].
 */
function fa_record(mysqli $db, array $person, string $jpeg, DateTimeImmutable $now, string $photoDir, ?float $match = null): array
{
    require_once dirname(__DIR__) . '/hr3/time.php';
    $name = $person['name'];
    $decision = fa_decide(
        fa_open_attendance($db, $person['user_id'], $now),
        $schedule = fa_schedule_for($db, $person['employee_id'], $now),
        $schedule ? fa_attendance_for($db, $schedule['schedule_id'], $person['user_id']) : null,
        $now,
        $name,
        fa_rules()
    );
    if ($decision['action'] === 'refuse') {
        return ['ok' => false, 'type' => $decision['type'], 'action' => 'refuse', 'message' => $decision['message'], 'speech' => $decision['message']];
    }

    // The camera photo is private (storage/private/hr/attendance, app/Support/hr3/files.php): it opens only through
    // include/hr3-file.php for the employee and attendance viewers. $photoDir is no longer used.
    require_once dirname(__DIR__) . '/hr3/files.php';
    try {
        $photo = hr3_store_photo($jpeg);
    } catch (Throwable $error) {
        return ['ok' => false, 'type' => 'error', 'action' => 'refuse', 'message' => $error->getMessage(), 'speech' => ''];
    }
    $photoFile = hr3_file_abs($photo, 'attendance');
    $at = $now->format('Y-m-d H:i:s');

    try {
        if ($decision['action'] === 'clock_in') {
            $shift = $decision['schedule'];
            if (fa_has_match_columns($db)) {
                $stmt = $db->prepare('INSERT INTO attendance (attendance_id, schedule_id, user_id, employee_id, clock_in, clock_in_image, clock_in_match) VALUES (UUID(), ?, ?, ?, ?, ?, ?)');
                $stmt->bind_param('sssssd', $shift['schedule_id'], $person['user_id'], $person['employee_id'], $at, $photo, $match);
            } else {
                $stmt = $db->prepare('INSERT INTO attendance (attendance_id, schedule_id, user_id, employee_id, clock_in, clock_in_image) VALUES (UUID(), ?, ?, ?, ?, ?)');
                $stmt->bind_param('sssss', $shift['schedule_id'], $person['user_id'], $person['employee_id'], $at, $photo);
            }
            $stmt->execute();
            $stmt->close();
            $late = (int) ($decision['late_minutes'] ?? 0);
            return ['ok' => true, 'type' => $late ? 'warning' : 'success', 'action' => 'clock_in', 'schedule_id' => $shift['schedule_id'],
                'time' => $now->format('H:i'), 'late_minutes' => $late,
                'shift' => $shift['shift_name'] . ' ' . substr((string) $shift['start_time'], 0, 5) . '–' . substr((string) $shift['end_time'], 0, 5),
                'message' => "{$name} Clocked In! Shift: {$shift['shift_name']} ({$shift['start_time']}-{$shift['end_time']})" . ($late ? " · {$late} min late" : ''),
                'speech' => "Welcome {$name}, you have successfully clocked in."];
        }

        $open = $decision['attendance'];
        $clockIn = new DateTimeImmutable($open['clock_in'], $now->getTimezone());
        $hours = max(0, $now->getTimestamp() - $clockIn->getTimestamp()) / 3600;
        if (fa_has_match_columns($db)) {
            $stmt = $db->prepare('UPDATE attendance SET clock_out = ?, clock_out_image = ?, hours_worked = ?, clock_out_match = ? WHERE attendance_id = ? AND clock_out IS NULL LIMIT 1');
            $stmt->bind_param('ssdds', $at, $photo, $hours, $match, $open['attendance_id']);
        } else {
            $stmt = $db->prepare('UPDATE attendance SET clock_out = ?, clock_out_image = ?, hours_worked = ? WHERE attendance_id = ? AND clock_out IS NULL LIMIT 1');
            $stmt->bind_param('ssds', $at, $photo, $hours, $open['attendance_id']);
        }
        $stmt->execute();
        $changed = $stmt->affected_rows;
        $stmt->close();
        if ($changed !== 1) {
            @unlink((string) $photoFile);
            return ['ok' => false, 'type' => 'info', 'action' => 'refuse', 'message' => "{$name} already clocked out for this shift.", 'speech' => ''];
        }
        try {
            hr3_timesheet_sync(['schedule_id' => (string) $open['schedule_id']]); // the day's timesheet, with late / undertime / overtime
        } catch (Throwable $error) {
            error_log('Timesheet after clock-out failed: ' . $error->getMessage()); // the timesheet page makes it later
        }
        try {
            require_once dirname(__DIR__) . '/hr3/exceptions.php';
            hr3_exceptions_scan((string) $open['work_date'], (string) $open['work_date'], (string) $person['employee_id']); // left early, overtime, weak match
        } catch (Throwable $error) {
            error_log('Attendance exception check after clock-out failed: ' . $error->getMessage()); // the night job checks it
        }
        return ['ok' => true, 'type' => 'success', 'action' => 'clock_out', 'schedule_id' => $open['schedule_id'],
            'time' => $now->format('H:i'),
            'hours' => fa_hours_text($hours),
            'message' => "{$name} Clocked Out! Hours worked: " . fa_hours_text($hours),
            'speech' => "Goodbye {$name}, you have successfully clocked out."];
    } catch (Throwable $error) {
        @unlink((string) $photoFile);
        error_log('Python clock-in save failed: ' . $error->getMessage());
        return ['ok' => false, 'type' => 'error', 'action' => 'refuse', 'message' => '❌ The attendance could not be saved. Please try again.', 'speech' => ''];
    }
}
