<?php

/**
 * HR3 time rules: one place for the shift window, the hours of a worked day, timesheets, absences and schedules.
 * Every page and kiosk calls these, so a rule changes in one place (docs/hr3-processes.md).
 *
 *   Clock          accepted from attendance_early_minutes before the shift start until the shift end; clock-out
 *                  until attendance_clock_out_hours after the end (app/Hr3/TimeCheck/face-attendance.php fa_decide()).
 *   A worked day   paid time is the part inside the shift: arriving early is not overtime.
 *                  late       = minutes from the shift start, when the clock-in is past the grace minutes
 *                  undertime  = minutes left before the shift end (+ break time over the allowed break)
 *                  overtime   = time after the shift end, when it is at least overtime_min_minutes
 *                  break      = a meal break of 60 minutes or more is unpaid and taken off; a shorter one
 *                               (20 minutes in a non-stop hotel shift) is paid working time
 *                  Late and undertime are separate: staying longer never cancels being late.
 *   Timesheets     one per person and work date, made from attendance (and from approved leave on days with
 *                  no attendance). Only Pending ones are recalculated; Approved and Rejected ones are final,
 *                  and nothing changes on a date whose payroll is approved or released.
 *   Absences       a scheduled shift that has ended with no clock-in. Approved whole-day leave or official
 *                  business covers it; a holiday is recorded but excused; half-day leave leaves half a day.
 *   Schedules      a shift, a rest day ('rest_day') or nothing. A shift on a rest day, or a 7th work day in a
 *                  row, is rest-day work (premium in payroll). Approved leave, past days with attendance,
 *                  locked payroll and too little rest between shifts are refused.
 */
require_once dirname(__DIR__) . '/Support/system/hr.php';

/** Raise when the timesheet arithmetic changes: Pending timesheets made by an older version are recomputed. */
const HR3_TS_VERSION = 2;

/** The attendance settings (Payroll -> Contributions and settings), with their defaults. */
function hr3_rules(): array
{
    static $rules = null;
    return $rules ??= [
        'early' => (int) hr_setting('attendance_early_minutes', 30),
        'grace' => (int) hr_setting('attendance_grace_minutes', 5),
        'clock_out_hours' => (int) hr_setting('attendance_clock_out_hours', 6),
        'ot_min' => (int) hr_setting('overtime_min_minutes', 30),
        'min_rest' => (float) hr_setting('min_rest_hours', 8),
        'rest_day' => (int) hr_setting('default_rest_day', 7),
        'hours_per_day' => (float) hr_setting('hours_per_day', 8),
    ];
}

/* ======================================================================
 * Pure rules (no database): tests/hr3-processes.test.cjs
 * ==================================================================== */

/** [start, end] timestamps of a shift on a work date; the end moves to the next day for overnight shifts. */
function hr3_window(string $workDate, string $start, string $end, bool $overnight = false): array
{
    $from = strtotime("$workDate $start");
    $to = strtotime("$workDate $end");
    if ($overnight || $to <= $from) {
        $to += 86400;
    }
    return [$from, $to];
}

/** Minutes of a shift's break that are unpaid: a meal break of 60 minutes or more; shorter breaks are paid. */
function hr3_unpaid_break(int $breakMinutes): int
{
    return $breakMinutes >= 60 ? $breakMinutes : 0;
}

/** Paid hours of a full shift (span minus an unpaid meal break). */
function hr3_shift_hours(array $shift): float
{
    [$from, $to] = hr3_window('2000-01-03', (string) $shift['start_time'], (string) $shift['end_time'], !empty($shift['is_overnight']));
    return round(max(0, ($to - $from) / 60 - hr3_unpaid_break((int) ($shift['break_minutes'] ?? 0))) / 60, 2);
}

/**
 * One worked day. $shift: work_date, start_time, end_time, break_minutes, is_overnight.
 * $att: clock_in, clock_out (null = still in), break_in, break_out. $rules: grace, ot_min (minutes).
 * Returns hours (2 decimals) and late minutes; 'complete' is false while there is no clock-out.
 */
function hr3_day_result(array $shift, array $att, array $rules): array
{
    [$from, $to] = hr3_window((string) $shift['work_date'], (string) $shift['start_time'], (string) $shift['end_time'], !empty($shift['is_overnight']));
    $in = strtotime((string) $att['clock_in']);
    $out = !empty($att['clock_out']) ? strtotime((string) $att['clock_out']) : null;
    $length = (int) (($to - $from) / 60);

    $late = $in > $from + ((int) $rules['grace']) * 60 ? (int) ceil(($in - $from) / 60) : 0;
    $late = min($late, $length);
    $result = ['complete' => $out !== null, 'late_minutes' => $late, 'total_hours' => 0.0, 'regular_hours' => 0.0,
        'overtime_hours' => 0.0, 'undertime_hours' => 0.0, 'break_hours' => 0.0];
    if ($out === null || $out <= $in) {
        return $result;
    }

    $inside = max(0, min($out, $to) - max($in, $from)) / 60;            // minutes worked inside the shift
    $unpaid = hr3_unpaid_break((int) ($shift['break_minutes'] ?? 0));
    $breakTaken = $unpaid > 0 && $inside > 300 ? $unpaid : 0;           // the meal falls inside a stretch over 5 hours
    $overBreak = 0.0;
    if (!empty($att['break_in']) && !empty($att['break_out'])) {
        $taken = max(0, strtotime((string) $att['break_out']) - strtotime((string) $att['break_in'])) / 60;
        $overBreak = max(0, $taken - (int) ($shift['break_minutes'] ?? 0));
    }
    $leftEarly = $out < $to ? ($to - max($out, $from)) / 60 : 0;
    $overtime = $out > $to + ((int) $rules['ot_min']) * 60 ? ($out - $to) / 60 : 0;
    $regular = max(0, $inside - $breakTaken - $overBreak);

    $result['regular_hours'] = round($regular / 60, 2);
    $result['overtime_hours'] = round($overtime / 60, 2);
    $result['total_hours'] = round(($regular + $overtime) / 60, 2);
    $result['undertime_hours'] = round(($leftEarly + $overBreak) / 60, 2);
    $result['break_hours'] = round($breakTaken / 60, 2);
    return $result;
}

/** 15-day pay periods: 1-15 and 16 to the last day of the month. */
function hr3_half_month(string $date): array
{
    $ts = strtotime($date);
    $first = date('Y-m-01', $ts);
    return (int) date('j', $ts) <= 15
        ? [$first, date('Y-m-15', $ts)]
        : [date('Y-m-16', $ts), date('Y-m-t', $ts)];
}

/** Hours of rest between the end of one shift window and the start of the next (negative = they overlap). */
function hr3_rest_hours(array $earlier, array $later): float
{
    return round(($later[0] - $earlier[1]) / 3600, 2);
}

/* ======================================================================
 * Calendar: payroll lock, holidays, schedules
 * ==================================================================== */

/**
 * True when the date's HR3 records are final: HR closed its timesheet cut-off (app/Hr3/Timesheet/cutoff.php), or an
 * approved or released regular payroll covers it.
 */
function hr3_locked(string $date): bool
{
    static $cache = [];
    if (isset($GLOBALS['hr3_lock_cache_reset'])) {
        $cache = []; // a cut-off was closed or reopened in this request
        unset($GLOBALS['hr3_lock_cache_reset']);
    }
    return $cache[$date] ??= (bool) hr_val("SELECT 1 FROM payroll_periods WHERE ? BETWEEN start_date AND end_date AND run_type = 'Regular'
                                              AND status IN ('Approved', 'Released') LIMIT 1", [$date])
        || hr3_cutoff_closed_on($date);
}

/** True when a closed timesheet cut-off covers the date (false before the cut-off table is installed). */
function hr3_cutoff_closed_on(string $date): bool
{
    try {
        return (bool) hr_val("SELECT 1 FROM timesheet_cutoffs WHERE ? BETWEEN period_start AND period_end AND status = 'Closed' LIMIT 1", [$date]);
    } catch (Throwable $error) {
        return false;
    }
}

/** The first locked date from a list, or null. */
function hr3_first_locked(array $dates): ?string
{
    foreach ($dates as $date) {
        if (hr3_locked($date)) {
            return $date;
        }
    }
    return null;
}

/** The active holiday on a date with a pay rule (regular / special), or null. */
function hr3_holiday(string $date): ?array
{
    static $byYear = [];
    $year = substr($date, 0, 4);
    if (!isset($byYear[$year])) {
        $byYear[$year] = [];
        foreach (hr_all("SELECT h.holiday_date, h.holiday_name, t.type_name, t.pay_rule FROM holidays h JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
                          WHERE h.status = 'Active' AND YEAR(h.holiday_date) = ?", [(int) $year]) as $row) {
            $current = $byYear[$year][$row['holiday_date']] ?? null;
            if ($current === null || ($current['pay_rule'] !== 'regular' && $row['pay_rule'] === 'regular')) {
                $byYear[$year][$row['holiday_date']] = $row; // a regular holiday wins over a special one on the same day
            }
        }
    }
    $row = $byYear[$year][$date] ?? null;
    return $row && in_array($row['pay_rule'], ['regular', 'special'], true) ? $row : null;
}

/** One employee's schedule rows by date (with the shift), from $from to $to. */
function hr3_schedule_rows(string $employeeId, string $from, string $to): array
{
    $rows = [];
    foreach (hr_all("SELECT es.schedule_id, es.work_date, es.status, es.shift_id, es.rest_day_work, s.shift_code, s.name AS shift_name,
                            s.start_time, s.end_time, s.break_minutes, s.is_overnight
                       FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id
                      WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?", [$employeeId, $from, $to]) as $row) {
        $rows[$row['work_date']] = $row;
    }
    return $rows;
}

/** 'work' (a shift), 'rest' (a rest day) or 'none' (nothing scheduled yet) for a schedule row. */
function hr3_day_kind(?array $row): string
{
    if ($row && $row['status'] === 'scheduled' && !empty($row['shift_id'])) {
        return 'work';
    }
    return $row && $row['status'] === 'rest_day' ? 'rest' : 'none';
}

/* ======================================================================
 * Approvers
 * ==================================================================== */

/**
 * May the signed-in person decide this employee's request with $permission? Department or company-wide scope
 * that covers the employee, and never their own request.
 */
function hr3_can_decide(string $permission, ?array $employee): bool
{
    $scope = hr_scope($permission);
    if (!$employee || !in_array($scope, ['department', 'all'], true)) {
        return false;
    }
    $me = (string) ($_SESSION['employee_id'] ?? '');
    if ($me !== '' && (string) ($employee['employee_id'] ?? '') === $me) {
        return false;
    }
    if (!empty($_SESSION['user_id']) && !empty($employee['user_id']) && (string) $employee['user_id'] === (string) $_SESSION['user_id']) {
        return false;
    }
    return $scope === 'all' || ((string) ($employee['department_id'] ?? '') !== '' && (string) $employee['department_id'] === (string) ($_SESSION['department_id'] ?? ''));
}

/** Employee row (employee_id, department_id, user_id, name, hire_date, gender) by employee id or user id. */
function hr3_person(?string $employeeId = null, ?string $userId = null): ?array
{
    if (($employeeId ?? '') === '' && ($userId ?? '') === '') {
        return null;
    }
    return hr_one(
        "SELECT employee_id, department_id, user_id, CONCAT(first_name, ' ', last_name) AS name, hire_date, gender, salary_amount
                     FROM employees WHERE " . (($employeeId ?? '') !== '' ? 'employee_id = ?' : 'user_id = ?') . ' LIMIT 1',
        [($employeeId ?? '') !== '' ? $employeeId : $userId]
    );
}

/* ======================================================================
 * Timesheets
 * ==================================================================== */

/**
 * Make or refresh Pending timesheets from attendance and approved leave. Approved / Rejected ones and dates in an
 * approved payroll are never touched. $filter: user_id, schedule_id, from, to (work dates).
 * Returns ['attendance' => rows written, 'leave' => leave rows written, 'removed' => leave rows removed].
 */
function hr3_timesheet_sync(array $filter = []): array
{
    $rules = hr3_rules();
    $where = ['a.clock_in IS NOT NULL'];
    $params = [];
    foreach (['user_id' => 'a.user_id = ?', 'schedule_id' => 'a.schedule_id = ?'] as $key => $condition) {
        if (!empty($filter[$key])) {
            $where[] = $condition;
            $params[] = $filter[$key];
        }
    }
    if (!empty($filter['from'])) {
        $where[] = 'es.work_date >= ?';
        $params[] = $filter['from'];
    }
    if (!empty($filter['to'])) {
        $where[] = 'es.work_date <= ?';
        $params[] = $filter['to'];
    }
    $rows = hr_all(
        "SELECT a.user_id, a.schedule_id, a.clock_in, a.clock_out, a.break_in, a.break_out,
                           es.employee_id, es.work_date, es.rest_day_work, s.start_time, s.end_time, s.break_minutes, s.is_overnight,
                           t.timesheet_id, t.status AS ts_status, t.remarks AS ts_remarks
                      FROM attendance a
                      JOIN employee_schedules es ON es.schedule_id = a.schedule_id
                      JOIN shifts s ON s.shift_id = es.shift_id
                      LEFT JOIN timesheet t ON t.user_id = a.user_id AND t.period_start = es.work_date
                     WHERE " . implode(' AND ', $where) . "
                       AND (t.timesheet_id IS NULL
                            OR (t.status = 'Pending' AND t.leave_request_id IS NULL
                                AND (t.calc_version < ? OR t.updated_at < a.updated_at OR t.updated_at < es.updated_at OR t.updated_at < s.updated_at)))",
        [...$params, HR3_TS_VERSION]
    );

    $written = 0;
    foreach ($rows as $row) {
        if (hr3_locked($row['work_date'])) {
            continue;
        }
        $day = hr3_day_result($row, $row, $rules);
        $remarks = $day['complete'] ? null : 'Missing clock-out';
        if ($row['ts_remarks'] && !in_array($row['ts_remarks'], ['Missing clock-out'], true) && $day['complete']) {
            $remarks = $row['ts_remarks']; // keep a reviewer's or half-day-leave note
        }
        hr_exec(
            "INSERT INTO timesheet (timesheet_id, user_id, employee_id, schedule_id, period_start, period_end, total_hours, break_hours, overtime_hours,
                                        undertime_hours, late_minutes, rest_day_work, calc_version, status, remarks)
                 VALUES (UUID(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', ?)
                 ON DUPLICATE KEY UPDATE
                   employee_id = COALESCE(employee_id, VALUES(employee_id)),
                   schedule_id = IF(status = 'Pending', VALUES(schedule_id), schedule_id),
                   total_hours = IF(status = 'Pending', VALUES(total_hours), total_hours),
                   break_hours = IF(status = 'Pending', VALUES(break_hours), break_hours),
                   overtime_hours = IF(status = 'Pending', VALUES(overtime_hours), overtime_hours),
                   undertime_hours = IF(status = 'Pending', VALUES(undertime_hours), undertime_hours),
                   late_minutes = IF(status = 'Pending', VALUES(late_minutes), late_minutes),
                   rest_day_work = IF(status = 'Pending', VALUES(rest_day_work), rest_day_work),
                   calc_version = IF(status = 'Pending', VALUES(calc_version), calc_version),
                   remarks = IF(status = 'Pending', VALUES(remarks), remarks),
                   updated_at = IF(status = 'Pending', NOW(), updated_at)",
            [$row['user_id'], $row['employee_id'], $row['schedule_id'], $row['work_date'], $row['work_date'], $day['total_hours'], $day['break_hours'],
             $day['overtime_hours'], $day['undertime_hours'], $day['late_minutes'], (int) $row['rest_day_work'], HR3_TS_VERSION, $remarks]
        );
        $written++;
    }
    $leave = hr3_leave_timesheet_sync($filter);
    try {
        $leave['absences_covered'] = hr3_absences_cover_all();
        $leave['absences_covered'] += hr3_absences_cover_ob();
    } catch (Throwable $error) {
        error_log('Absence cover failed: ' . $error->getMessage());
    }
    return ['attendance' => $written] + $leave;
}

/**
 * Leave days on the timesheet: an Approved row per counted leave date with no attendance (paid leave: the shift's
 * paid hours or hours_per_day; unpaid: 0). A half-day leave on a worked day only adds a note. Rows of leave that
 * is no longer approved are removed (unless the payroll is locked).
 */
function hr3_leave_timesheet_sync(array $filter = []): array
{
    $hoursPerDay = hr3_rules()['hours_per_day'];
    $params = [];
    $where = "lr.status = 'Approved' AND e.user_id IS NOT NULL AND e.user_id <> ''";
    if (!empty($filter['user_id'])) {
        $where .= ' AND e.user_id = ?';
        $params[] = $filter['user_id'];
    }
    if (!empty($filter['from'])) {
        $where .= ' AND lr.end_date >= ?';
        $params[] = $filter['from'];
    }
    $leaves = hr_all("SELECT lr.leave_request_id, lr.employee_id, lr.start_date, lr.end_date, lr.half_day, lr.counted_dates, e.user_id,
                             lt.leave_name, lt.is_paid
                        FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                       WHERE $where", $params);
    $wanted = [];
    $written = 0;
    foreach ($leaves as $leave) {
        $dates = hr3_leave_dates_of($leave);
        $schedules = $dates ? hr3_schedule_rows((string) $leave['employee_id'], min($dates), max($dates)) : [];
        foreach ($dates as $date) {
            $wanted[$leave['user_id'] . '|' . $date] = true;
            if (hr3_locked($date)) {
                continue;
            }
            $existing = hr_one('SELECT timesheet_id, leave_request_id, status, remarks FROM timesheet WHERE user_id = ? AND period_start = ?', [$leave['user_id'], $date]);
            $label = $leave['leave_name'] . ($leave['half_day'] ? ' (' . $leave['half_day'] . ' half day)' : '') . ((int) $leave['is_paid'] ? ' (Paid)' : ' (Unpaid)');
            if ($existing && $existing['leave_request_id'] === null) {
                // Worked that day: attendance wins. A half-day leave only adds a note while the timesheet is pending.
                if ($leave['half_day'] && $existing['status'] === 'Pending' && strpos((string) $existing['remarks'], $label) === false) {
                    hr_exec('UPDATE timesheet SET remarks = ? WHERE timesheet_id = ?', [trim(($existing['remarks'] ? $existing['remarks'] . ' · ' : '') . $label), $existing['timesheet_id']]);
                }
                continue;
            }
            $shift = $schedules[$date] ?? null;
            $full = $shift && hr3_day_kind($shift) === 'work' ? hr3_shift_hours($shift) : $hoursPerDay;
            $hours = (int) $leave['is_paid'] ? ($leave['half_day'] ? $full / 2 : $full) : 0.0;
            if ($existing) {
                if ((int) $existing['leave_request_id'] !== (int) $leave['leave_request_id'] || $existing['remarks'] !== $label) {
                    hr_exec(
                        "UPDATE timesheet SET leave_request_id = ?, total_hours = ?, remarks = ?, status = 'Approved' WHERE timesheet_id = ?",
                        [$leave['leave_request_id'], $hours, $label, $existing['timesheet_id']]
                    );
                    $written++;
                }
                continue;
            }
            hr_exec(
                "INSERT INTO timesheet (timesheet_id, user_id, employee_id, schedule_id, leave_request_id, period_start, period_end, total_hours, break_hours,
                                            overtime_hours, undertime_hours, late_minutes, calc_version, status, remarks)
                     VALUES (UUID(), ?, ?, ?, ?, ?, ?, ?, 0, 0, 0, 0, ?, 'Approved', ?)",
                [$leave['user_id'], $leave['employee_id'], $shift['schedule_id'] ?? null, $leave['leave_request_id'], $date, $date, $hours, HR3_TS_VERSION, $label]
            );
            $written++;
        }
    }
    // Leave rows whose leave was cancelled, rejected or no longer counts that date.
    $removed = 0;
    $userFilter = !empty($filter['user_id']) ? ' AND t.user_id = ?' : '';
    foreach (hr_all(
        "SELECT t.timesheet_id, t.user_id, t.period_start FROM timesheet t WHERE t.leave_request_id IS NOT NULL$userFilter",
        !empty($filter['user_id']) ? [$filter['user_id']] : []
    ) as $row) {
        if (!isset($wanted[$row['user_id'] . '|' . $row['period_start']]) && !hr3_locked($row['period_start'])) {
            $removed += hr_exec('DELETE FROM timesheet WHERE timesheet_id = ?', [$row['timesheet_id']]);
        }
    }
    return ['leave' => $written, 'removed' => $removed];
}

/** The dates a leave request counts (saved at filing; older requests: every date from start to end). */
function hr3_leave_dates_of(array $leave): array
{
    $saved = json_decode((string) ($leave['counted_dates'] ?? ''), true);
    if (is_array($saved)) {
        return array_values(array_filter($saved, 'is_string'));
    }
    $dates = [];
    for ($d = strtotime((string) $leave['start_date']); $d <= strtotime((string) $leave['end_date']); $d += 86400) {
        $dates[] = date('Y-m-d', $d);
    }
    return $dates;
}

/**
 * Approve or reject Pending timesheets. Only who holds timesheet.approve for the employee's department (or all),
 * never their own, never on a date with an approved payroll. Returns ['changed' => ids, 'skipped' => [id => reason]].
 */
function hr3_timesheet_decide(array $ids, string $action, string $note = ''): array
{
    $out = ['changed' => [], 'skipped' => []];
    if (!in_array($action, ['Approved', 'Rejected'], true)) {
        return $out;
    }
    $note = trim($note);
    foreach (array_unique(array_filter(array_map('strval', $ids))) as $id) {
        $row = hr_one("SELECT t.timesheet_id, t.period_start, t.status, t.remarks, e.employee_id, e.department_id
                         FROM timesheet t JOIN employees e ON e.user_id = t.user_id WHERE t.timesheet_id = ?", [$id]);
        if (!$row) {
            $out['skipped'][$id] = 'not found';
        } elseif (!hr3_can_decide('timesheet.approve', $row)) {
            $out['skipped'][$id] = (string) $row['employee_id'] === (string) ($_SESSION['employee_id'] ?? '') ? 'your own timesheet' : 'outside your department';
        } elseif ($row['status'] !== 'Pending') {
            $out['skipped'][$id] = 'already ' . strtolower($row['status']);
        } elseif (hr3_locked($row['period_start'])) {
            $out['skipped'][$id] = 'the payroll for that date is approved';
        } else {
            $remarks = $note !== '' ? trim(($row['remarks'] ? $row['remarks'] . ' · ' : '') . $action . ': ' . $note) : $row['remarks'];
            if (hr_exec(
                "UPDATE timesheet SET status = ?, reviewed_by = ?, reviewed_at = NOW(), remarks = ? WHERE timesheet_id = ? AND status = 'Pending'",
                [$action, $_SESSION['user_id'] ?? null, $remarks, $id]
            ) === 1) {
                $out['changed'][] = $id;
            }
        }
    }
    return $out;
}

/** Attendance was corrected: its timesheet goes back to Pending so it is recalculated (not when payroll is locked). */
function hr3_timesheet_reopen(string $userId, string $workDate): bool
{
    if (hr3_locked($workDate)) {
        return false;
    }
    $changed = hr_exec("UPDATE timesheet SET status = 'Pending', reviewed_by = NULL, reviewed_at = NULL, calc_version = 0
                         WHERE user_id = ? AND period_start = ? AND leave_request_id IS NULL", [$userId, $workDate]) > 0;
    hr3_timesheet_sync(['user_id' => $userId, 'from' => $workDate, 'to' => $workDate]);
    return $changed;
}

/**
 * Set the clock-in and/or clock-out of an employee's scheduled work day: an approved attendance correction, an
 * approver entering a missing clock-out, or HR's manual entry. $clockIn / $clockOut: 'Y-m-d H:i:s', or null to keep
 * what is recorded. The timesheet goes back to Pending and is recalculated, an absence not yet deducted goes away
 * (they worked), and the day's attendance exceptions are checked again (app/Hr3/TimeAttendance/exceptions.php).
 * Returns ['ok' => bool, 'error' => ?string, 'before' => [clock_in, clock_out], 'after' => [clock_in, clock_out]].
 */
function hr3_attendance_set(string $employeeId, string $workDate, ?string $clockIn, ?string $clockOut, string $remarks): array
{
    $fail = static fn (string $error): array => ['ok' => false, 'error' => $error, 'before' => null, 'after' => null];
    $person = hr3_person($employeeId);
    if (!$person || empty($person['user_id'])) {
        return $fail('This employee has no linked account, so attendance cannot be entered.');
    }
    $schedule = hr3_schedule_rows($employeeId, $workDate, $workDate)[$workDate] ?? null;
    if (hr3_day_kind($schedule) !== 'work') {
        return $fail('There is no scheduled shift on ' . hr_date($workDate) . '.');
    }
    if (hr3_locked($workDate)) {
        return $fail('The cut-off or payroll for ' . hr_date($workDate) . ' is closed: its attendance is final.');
    }
    $existing = hr_one('SELECT attendance_id, clock_in, clock_out FROM attendance WHERE schedule_id = ? LIMIT 1', [$schedule['schedule_id']]);
    $in = $clockIn ?? ($existing['clock_in'] ?? null);
    $out = $clockOut ?? ($existing['clock_out'] ?? null);
    if (!$in) {
        return $fail('Enter the clock-in time.');
    }
    require_once __DIR__ . '/TimeAttendance/exceptions.php';
    $problem = hr3_attendance_check($schedule, $in, $out);
    if ($problem) {
        return $fail($problem);
    }
    $hours = $out ? round(max(0, strtotime($out) - strtotime($in)) / 3600, 2) : null;
    if ($existing) {
        hr_exec(
            'UPDATE attendance SET clock_in = ?, clock_out = ?, hours_worked = ?, remarks = ? WHERE attendance_id = ?',
            [$in, $out, $hours, mb_substr($remarks, 0, 1000), $existing['attendance_id']]
        );
    } else {
        hr_exec(
            'INSERT INTO attendance (attendance_id, schedule_id, user_id, employee_id, clock_in, clock_out, hours_worked, remarks) VALUES (UUID(), ?, ?, ?, ?, ?, ?, ?)',
            [$schedule['schedule_id'], $person['user_id'], $employeeId, $in, $out, $hours, mb_substr($remarks, 0, 1000)]
        );
    }
    hr_exec('DELETE FROM absences WHERE schedule_id = ? AND payroll_period_id IS NULL', [$schedule['schedule_id']]); // they worked that day
    hr3_timesheet_reopen((string) $person['user_id'], $workDate);
    try {
        hr3_exceptions_scan($workDate, $workDate, $employeeId);
    } catch (Throwable $error) {
        error_log('Attendance exception check after a correction failed: ' . $error->getMessage());
    }
    return ['ok' => true, 'error' => null, 'before' => ['clock_in' => $existing['clock_in'] ?? null, 'clock_out' => $existing['clock_out'] ?? null],
        'after' => ['clock_in' => $in, 'clock_out' => $out]];
}

/* ======================================================================
 * Absences
 * ==================================================================== */

/** Approved leave on a date: ['leave_request_id', 'half_day', 'leave_name'] or null (whole-day leave wins). */
function hr3_leave_on(string $employeeId, string $date): ?array
{
    $found = null;
    foreach (hr_all("SELECT lr.leave_request_id, lr.half_day, lr.start_date, lr.end_date, lr.counted_dates, lt.leave_name
                       FROM leave_requests lr JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                      WHERE lr.employee_id = ? AND lr.status = 'Approved' AND ? BETWEEN lr.start_date AND lr.end_date", [$employeeId, $date]) as $leave) {
        if (in_array($date, hr3_leave_dates_of($leave), true) || $leave['counted_dates'] === null) {
            if ($found === null || ($found['half_day'] && !$leave['half_day'])) {
                $found = $leave;
            }
        }
    }
    return $found;
}

/**
 * Record absences: scheduled shifts that have ENDED with no clock-in (so a night shift is never absent at noon).
 * Returns the number of absences written.
 */
function hr3_detect_absences(string $from, string $to, ?int $now = null): int
{
    $now = $now ?? time();
    $to = min($to, date('Y-m-d', $now));
    $rows = hr_all("SELECT es.schedule_id, es.employee_id, es.work_date, s.start_time, s.end_time, s.is_overnight
                      FROM employee_schedules es
                      JOIN shifts s ON s.shift_id = es.shift_id
                      JOIN employees e ON e.employee_id = es.employee_id
                     WHERE es.work_date BETWEEN ? AND ? AND es.status = 'scheduled'
                       AND (e.hire_date IS NULL OR e.hire_date <= es.work_date) AND (e.end_date IS NULL OR e.end_date >= es.work_date)
                       AND NOT EXISTS (SELECT 1 FROM attendance a WHERE a.schedule_id = es.schedule_id AND a.clock_in IS NOT NULL)
                       AND NOT EXISTS (SELECT 1 FROM absences ab WHERE ab.schedule_id = es.schedule_id)", [$from, $to]);
    $written = 0;
    foreach ($rows as $row) {
        [, $end] = hr3_window($row['work_date'], $row['start_time'], $row['end_time'], (bool) $row['is_overnight']);
        if ($now <= $end) {
            continue; // the shift is not over: they can still clock in
        }
        $date = $row['work_date'];
        if (hr3_locked($date)) {
            continue; // the cut-off or payroll is closed: its records are final
        }
        try {
            $ob = (bool) hr_val("SELECT 1 FROM ob_requests WHERE employee_id = ? AND work_date = ? AND status = 'Approved' AND whole_day = 1 LIMIT 1", [$row['employee_id'], $date]);
        } catch (Throwable $error) {
            $ob = false; // official business not installed
        }
        if ($ob) {
            continue; // worked outside the office
        }
        $leave = hr3_leave_on($row['employee_id'], $date);
        $holiday = hr3_holiday($date);
        if ($leave && !$leave['half_day']) {
            [$type, $status, $days, $reason, $leaveId] = ['Approved Leave', 'Excused', 1.0, 'Covered by approved ' . $leave['leave_name'], $leave['leave_request_id']];
        } elseif ($holiday) {
            [$type, $status, $days, $reason, $leaveId] = ['Excused', 'Excused', 1.0, 'Holiday: ' . $holiday['holiday_name'] . ' (no deduction)', null];
        } elseif ($leave) {
            [$type, $status, $days, $reason, $leaveId] = ['Unexcused', 'Recorded', 0.5, 'Half-day leave (' . $leave['half_day'] . ') only: the other half has no clock-in', $leave['leave_request_id']];
        } else {
            [$type, $status, $days, $reason, $leaveId] = ['Unexcused', 'Recorded', 1.0, 'No clock-in record found', null];
        }
        $written += hr_exec('INSERT INTO absences (schedule_id, employee_id, absence_date, absence_type, days, leave_request_id, reason, auto_detected, status)
                             VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)', [$row['schedule_id'], $row['employee_id'], $date, $type, $days, $leaveId, $reason, $status]);
    }
    hr3_absences_cover_all(); // leave approved after the absence was recorded (sick leave filed on return)
    hr3_absences_cover_ob(); // official business approved after the absence was recorded (filed on return)
    return $written;
}

/** A leave was approved: absences already recorded on its dates become excused (sick leave filed after returning). */
function hr3_absences_cover(int $leaveRequestId): int
{
    $leave = hr_one("SELECT lr.*, lt.leave_name FROM leave_requests lr JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id WHERE lr.leave_request_id = ?", [$leaveRequestId]);
    if (!$leave || $leave['status'] !== 'Approved') {
        return 0;
    }
    $changed = 0;
    foreach (hr3_leave_dates_of($leave) as $date) {
        if (hr3_locked($date)) {
            continue;
        }
        $changed += $leave['half_day']
            ? hr_exec("UPDATE absences SET days = 0.5, leave_request_id = ?, reason = CONCAT('Half-day leave (', ?, ') only: the other half has no clock-in')
                        WHERE employee_id = ? AND absence_date = ? AND status = 'Recorded' AND days > 0.5", [$leaveRequestId, $leave['half_day'], $leave['employee_id'], $date])
            : hr_exec("UPDATE absences SET absence_type = 'Approved Leave', status = 'Excused', days = 1, leave_request_id = ?, reason = ?
                        WHERE employee_id = ? AND absence_date = ? AND status = 'Recorded'", [$leaveRequestId, 'Covered by approved ' . $leave['leave_name'], $leave['employee_id'], $date]);
    }
    return $changed;
}

/**
 * Every approved leave that has unexcused absences on its dates covers them (whichever way the leave was approved:
 * the Leave page, the approvals inbox or ATIERAbot). Cheap: only leave with a matching Recorded absence is read.
 */
function hr3_absences_cover_all(): int
{
    $changed = 0;
    foreach (hr_all("SELECT DISTINCT lr.leave_request_id FROM leave_requests lr
                       JOIN absences ab ON ab.employee_id = lr.employee_id AND ab.absence_date BETWEEN lr.start_date AND lr.end_date
                      WHERE lr.status = 'Approved' AND ab.status = 'Recorded' AND ab.payroll_period_id IS NULL
                        AND (ab.leave_request_id IS NULL OR (lr.half_day IS NULL AND ab.days > 0))") as $row) {
        $changed += hr3_absences_cover((int) $row['leave_request_id']);
    }
    return $changed;
}

/**
 * Official business approved after the absence was recorded (filed on return, or approved after the shift ended):
 * the unexcused absences on its date become excused, or smaller. Whole-day OB excuses the day; part-day OB takes
 * off half a day for each half working day (hours_per_day / 2) it covers. Absences already in a payroll, decided
 * by HR, or on a closed cut-off are final and stay. $requestId: one request; null: every approved OB with a
 * matching absence (cheap: only OB with a Recorded absence on its date is read). Returns absences changed.
 */
function hr3_absences_cover_ob(?string $requestId = null): int
{
    $halfDay = max(0.5, hr3_rules()['hours_per_day'] / 2);
    try {
        $rows = hr_all("SELECT ab.absence_id, ab.absence_date, ab.days, ab.leave_request_id,
                               MAX(o.whole_day) AS whole_day, SUM(o.hours) AS hours, MIN(o.destination) AS destination
                          FROM absences ab
                          JOIN ob_requests o ON o.employee_id = ab.employee_id AND o.work_date = ab.absence_date AND o.status = 'Approved'
                         WHERE ab.status = 'Recorded' AND ab.absence_type = 'Unexcused' AND ab.reviewed_at IS NULL AND ab.payroll_period_id IS NULL
                           AND ab.days > 0" . ($requestId !== null ? ' AND ab.employee_id = (SELECT employee_id FROM ob_requests WHERE request_id = ?)
                           AND ab.absence_date = (SELECT work_date FROM ob_requests WHERE request_id = ?)' : '') . '
                         GROUP BY ab.absence_id, ab.absence_date, ab.days, ab.leave_request_id', $requestId !== null ? [$requestId, $requestId] : []);
    } catch (Throwable $error) {
        return 0; // official business not installed
    }
    $changed = 0;
    foreach ($rows as $row) {
        if (hr3_locked($row['absence_date'])) {
            continue;
        }
        $covered = (int) $row['whole_day'] === 1 ? 99.0 : floor(round((float) $row['hours'] / $halfDay, 2)) * 0.5;
        // From the day as detected (half a day when a half-day leave covers the rest), so covering again changes nothing.
        $left = max(0.0, ($row['leave_request_id'] !== null ? 0.5 : 1.0) - $covered);
        if ($left <= 0) {
            $changed += hr_exec(
                "UPDATE absences SET absence_type = 'Official Business', status = 'Excused', reason = ?
                                  WHERE absence_id = ? AND status = 'Recorded'",
                [mb_substr('Covered by approved official business: ' . $row['destination'], 0, 500), $row['absence_id']]
            );
        } elseif ($left < (float) $row['days']) {
            $changed += hr_exec(
                "UPDATE absences SET days = ?, reason = ? WHERE absence_id = ? AND status = 'Recorded'",
                [$left, 'Half a day not covered by the approved official business (' . rtrim(rtrim(number_format((float) $row['hours'], 2), '0'), '.') . ' h)', $row['absence_id']]
            );
        }
    }
    if ($changed > 0) {
        try {
            // The "Absent" exceptions of those days close (or shrink) at the next check; close the excused ones now.
            hr_exec("UPDATE attendance_exceptions x JOIN absences ab ON ab.schedule_id = x.schedule_id
                        SET x.status = 'Resolved', x.resolution = 'excused', x.resolution_note = 'Covered by approved official business', x.resolved_at = NOW()
                      WHERE x.type = 'absent' AND x.status IN ('Open', 'Explained') AND ab.status = 'Excused' AND ab.absence_type = 'Official Business'");
        } catch (Throwable $error) {
            error_log('OB exception close failed: ' . $error->getMessage());
        }
    }
    return $changed;
}

/** A leave was cancelled: the absences it covered are unexcused again. */
function hr3_absences_uncover(int $leaveRequestId): int
{
    return hr_exec("UPDATE absences SET absence_type = 'Unexcused', status = 'Recorded', days = 1, leave_request_id = NULL,
                           reason = 'No clock-in record found (the covering leave was cancelled)'
                     WHERE leave_request_id = ? AND payroll_period_id IS NULL", [$leaveRequestId]);
}

/* ======================================================================
 * Schedules
 * ==================================================================== */

/**
 * Check one schedule change. $shiftId: a shift id, 'rest' (rest day) or null (remove).
 * Returns ['errors' => [...], 'warnings' => [...], 'rest_day_work' => 0|1].
 */
function hr3_schedule_check(string $employeeId, string $date, ?string $shiftId): array
{
    $out = ['errors' => [], 'warnings' => [], 'rest_day_work' => 0];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
        $out['errors'][] = 'The date is not valid.';
        return $out;
    }
    if (hr3_locked($date)) {
        $out['errors'][] = 'The payroll for ' . hr_date($date) . ' is approved: the schedule is final.';
        return $out;
    }
    if ($date < date('Y-m-d') && PHP_SAPI !== 'cli' && hr_scope('schedule.manage') !== 'all') {
        $out['errors'][] = 'Past schedules can only be changed by HR (it would change attendance and absences).';
        return $out;
    }
    $current = hr3_schedule_rows($employeeId, $date, $date)[$date] ?? null;
    if ($current && hr_val('SELECT 1 FROM attendance WHERE schedule_id = ? AND clock_in IS NOT NULL LIMIT 1', [$current['schedule_id']])) {
        $out['errors'][] = 'There is already a clock-in on ' . hr_date($date) . '. Correct the attendance instead of changing the schedule.';
        return $out;
    }
    if ($shiftId === null || $shiftId === 'rest') {
        return $out;
    }
    $shift = hr_one('SELECT shift_id, shift_code, name, start_time, end_time, break_minutes, is_overnight FROM shifts WHERE shift_id = ?', [$shiftId]);
    if (!$shift) {
        $out['errors'][] = 'Choose a shift.';
        return $out;
    }
    $leave = hr3_leave_on($employeeId, $date);
    if ($leave && !$leave['half_day']) {
        $out['errors'][] = 'Approved ' . $leave['leave_name'] . ' on ' . hr_date($date) . '. Cancel the leave first.';
        return $out;
    }
    if ($leave) {
        $out['warnings'][] = 'Half-day leave (' . $leave['half_day'] . ') on ' . hr_date($date) . '.';
    }
    // Rest between this shift and the shifts the day before and after.
    $window = hr3_window($date, $shift['start_time'], $shift['end_time'], (bool) $shift['is_overnight']);
    $around = hr3_schedule_rows($employeeId, date('Y-m-d', strtotime("$date -6 days")), date('Y-m-d', strtotime("$date +6 days")));
    $minRest = hr3_rules()['min_rest'];
    foreach ([-1, 1] as $step) {
        $other = $around[date('Y-m-d', strtotime("$date $step day"))] ?? null;
        if (hr3_day_kind($other) !== 'work') {
            continue;
        }
        $otherWindow = hr3_window($other['work_date'], $other['start_time'], $other['end_time'], (bool) $other['is_overnight']);
        $rest = $step < 0 ? hr3_rest_hours($otherWindow, $window) : hr3_rest_hours($window, $otherWindow);
        if ($rest < $minRest) {
            $out['errors'][] = sprintf(
                'Only %s h of rest between this shift and the %s on %s (at least %s h).',
                rtrim(rtrim(number_format(max(0, $rest), 1), '0'), '.'),
                $other['shift_name'],
                hr_date($other['work_date']),
                rtrim(rtrim(number_format($minRest, 1), '0'), '.')
            );
        }
    }
    if ($out['errors']) {
        return $out;
    }
    // Rest-day work: the day is a rest day, or it would be the 7th work day in a row (Labor Code art. 91).
    if ($current && $current['status'] === 'rest_day') {
        $out['rest_day_work'] = 1;
        $out['warnings'][] = hr_date($date) . ' is a rest day: this is rest-day work (+30% in payroll).';
    } else {
        $run = 0;
        for ($i = 1; $i <= 6 && hr3_day_kind($around[date('Y-m-d', strtotime("$date -$i day"))] ?? null) === 'work'; $i++) {
            $run++;
        }
        if ($run >= 6) {
            $out['rest_day_work'] = 1;
            $out['warnings'][] = 'This is the 7th work day in a row: give a rest day. It is paid as rest-day work.';
        }
    }
    return $out;
}

/**
 * Save one schedule day after hr3_schedule_check(). $shiftId: a shift id, 'rest' or null (remove).
 * Returns the check result plus 'saved' => bool. Notes on the day are kept.
 */
function hr3_schedule_save(string $employeeId, string $date, ?string $shiftId, bool $force = false): array
{
    $check = hr3_schedule_check($employeeId, $date, $shiftId);
    $check['saved'] = false;
    if ($check['errors'] && !$force) {
        return $check;
    }
    $actor = $_SESSION['user_id'] ?? null;
    if ($shiftId === null) {
        // Keep a row that only holds a note.
        hr_exec("UPDATE employee_schedules SET shift_id = NULL, status = 'unassigned', rest_day_work = 0, assigned_by = ?
                  WHERE employee_id = ? AND work_date = ? AND notes IS NOT NULL AND notes <> ''", [$actor, $employeeId, $date]);
        hr_exec("DELETE FROM employee_schedules WHERE employee_id = ? AND work_date = ? AND (notes IS NULL OR notes = '')", [$employeeId, $date]);
    } elseif ($shiftId === 'rest') {
        hr_exec(
            "INSERT INTO employee_schedules (employee_id, work_date, shift_id, status, rest_day_work, assigned_by) VALUES (?, ?, NULL, 'rest_day', 0, ?)
                 ON DUPLICATE KEY UPDATE shift_id = NULL, status = 'rest_day', rest_day_work = 0, assigned_by = VALUES(assigned_by), updated_at = NOW()",
            [$employeeId, $date, $actor]
        );
    } else {
        hr_exec(
            "INSERT INTO employee_schedules (employee_id, work_date, shift_id, status, rest_day_work, assigned_by) VALUES (?, ?, ?, 'scheduled', ?, ?)
                 ON DUPLICATE KEY UPDATE shift_id = VALUES(shift_id), status = 'scheduled', rest_day_work = VALUES(rest_day_work),
                                         assigned_by = VALUES(assigned_by), updated_at = NOW()",
            [$employeeId, $date, $shiftId, $check['rest_day_work'], $actor]
        );
    }
    // A pending absence on a day that is no longer a work day goes away.
    if ($shiftId === null || $shiftId === 'rest') {
        hr_exec("DELETE FROM absences WHERE employee_id = ? AND absence_date = ? AND payroll_period_id IS NULL", [$employeeId, $date]);
    }
    $check['saved'] = true;
    return $check;
}
