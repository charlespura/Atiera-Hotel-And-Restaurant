<?php
/**
 * HR3 attendance exceptions and corrections (docs/hr3-processes.md, "Attendance exceptions").
 * One inbox for attendance problems. Each one is compared with the schedule and goes to the person who acts first:
 *
 *   Type                 When                                                          First acts  Severity
 *   absent               a scheduled shift ended with no clock-in (unexcused absence)  HR          action
 *   missing_clock_out    clocked in, still no clock-out when clock-out has closed       employee    action
 *                        (shift end + attendance_clock_out_hours)
 *   early_out            left before the shift end with no approved official business   manager     info (under 30 min) / action
 *                        or half-day leave that day
 *   unapproved_overtime  stayed overtime_min_minutes or more after the shift and the     manager     action
 *                        approved + pending overtime requests do not cover it (only when
 *                        payroll pays approved overtime only)
 *   worked_on_leave      clocked in on a day of approved whole-day leave                manager     action
 *   weak_face_match      the face match at clock-in or clock-out is under               HR          serious
 *                        attendance_face_review_below %
 *   late_pattern         late attendance_late_pattern times or more in one cut-off      manager     action
 *   absence_pattern      attendance_absence_pattern or more unexcused absences next to  HR          serious
 *                        a rest day or holiday in one cut-off
 *
 * A single late arrival is not an exception: payroll already deducts it, and repeated lates become a pattern.
 * Status: Open → (the employee explains: Explained) → Resolved or Dismissed, with the resolution, who and when.
 * The check runs at clock-out, every night (tools/cron/attendance_exceptions.php), after an attendance correction
 * and when the Exceptions page opens. An open exception whose cause is gone closes itself ("fixed"); one a person
 * decided is never reopened. Dates in a closed cut-off or an approved payroll are final and not checked again.
 *
 * Attendance corrections: the employee files the right clock-in / clock-out (up to attendance_correction_days after
 * the day); the manager (attendance.correction.approve for the department, never their own) approves; the
 * attendance is changed, the timesheet goes back to Pending and the day is checked again.
 */
require_once __DIR__ . '/time.php';
require_once __DIR__ . '/notifications.php';

const HR3_EXCEPTION_DAY_TYPES = ['absent', 'missing_clock_out', 'early_out', 'unapproved_overtime', 'worked_on_leave', 'weak_face_match'];
const HR3_EXCEPTION_PATTERN_TYPES = ['late_pattern', 'absence_pattern'];

/** type => [label, Lucide icon]. */
function hr3_exception_types(): array
{
    return [
        'absent' => ['Absent', 'user-x'],
        'missing_clock_out' => ['Missing clock-out', 'log-out'],
        'early_out' => ['Left early', 'clock-3'],
        'unapproved_overtime' => ['Overtime not approved', 'timer'],
        'worked_on_leave' => ['Worked on leave', 'plane'],
        'weak_face_match' => ['Weak face match', 'scan-face'],
        'late_pattern' => ['Late pattern', 'alarm-clock'],
        'absence_pattern' => ['Absence pattern', 'calendar-x'],
    ];
}

function hr3_exception_label(string $type): string
{
    return hr3_exception_types()[$type][0] ?? ucfirst(str_replace('_', ' ', $type));
}

/**
 * What an approver can decide for each type: resolution => button label. "dismissed" (false alarm) for every type
 * but an absence, which is always decided (unexcused, excused or leave): otherwise payroll would still deduct it.
 */
function hr3_exception_resolutions(string $type): array
{
    $choices = match ($type) {
        'absent' => ['unexcused' => 'Unexcused (deduct)', 'excused' => 'Excused', 'covered_by_leave' => 'Cover with leave'],
        'missing_clock_out' => ['corrected' => 'Enter the clock-out', 'confirmed' => 'Keep with no clock-out'],
        'early_out' => ['confirmed' => 'Confirm (it is deducted)'],
        'unapproved_overtime' => ['overtime_approved' => 'Approve the overtime', 'not_paid' => 'Not paid'],
        'worked_on_leave' => ['confirmed' => 'Checked'],
        'weak_face_match' => ['confirmed' => 'It is them', 'not_them' => 'Not them: follow up'],
        'late_pattern', 'absence_pattern' => ['coached' => 'Talked with them', 'notice_to_explain' => 'Notice to Explain sent'],
        default => [],
    };
    return $type === 'absent' ? $choices : $choices + ['dismissed' => 'Dismiss (false alarm)'];
}

/** Words for a saved resolution. */
function hr3_exception_resolution_label(?string $resolution): string
{
    return [
        'fixed' => 'Fixed (the record was corrected)', 'corrected' => 'Attendance corrected', 'unexcused' => 'Unexcused',
        'excused' => 'Excused', 'covered_by_leave' => 'Covered by leave', 'overtime_approved' => 'Overtime approved',
        'not_paid' => 'Overtime not paid', 'confirmed' => 'Confirmed', 'coached' => 'Talked with the employee',
        'notice_to_explain' => 'Notice to Explain sent', 'not_them' => 'Not them: HR follows up', 'dismissed' => 'Dismissed',
    ][(string) $resolution] ?? (string) $resolution;
}

/** "45 min", "1 h", "2 h 10 min". */
function hr3_minutes_text(int $minutes): string
{
    $minutes = max(0, $minutes);
    if ($minutes < 60) {
        return $minutes . ' min';
    }
    $hours = intdiv($minutes, 60);
    $rest = $minutes % 60;
    return $hours . ' h' . ($rest ? ' ' . $rest . ' min' : '');
}

/** The live settings the rules use. */
function hr3_exception_settings(): array
{
    $rules = hr3_rules();
    return [
        'grace' => $rules['grace'],
        'ot_min' => $rules['ot_min'],
        'clock_out_hours' => $rules['clock_out_hours'],
        'face_below' => (float) hr_setting('attendance_face_review_below', 50),
        'ot_needs_approval' => hr_setting('overtime_requires_approval', 0) >= 1,
        'late_pattern' => (int) hr_setting('attendance_late_pattern', 3),
        'absence_pattern' => (int) hr_setting('attendance_absence_pattern', 2),
    ];
}

/* ======================================================================
 * Pure rules (no database): tests/hr3-workforce-flow.test.cjs
 * ==================================================================== */

/**
 * The exceptions of one scheduled work day.
 * $day: work_date, start_time, end_time, is_overnight, shift_name, clock_in, clock_out (null = none),
 *       clock_in_match, clock_out_match (face match %, or null),
 *       absence: null or [status, absence_type, days, reviewed_at, payroll_period_id],
 *       leave: null or [half_day (null / AM / PM), leave_name] (approved leave that day),
 *       ob_hours: approved official business that day, ot_hours: approved + pending overtime requests that day.
 * $rules: grace, ot_min, clock_out_hours, face_below, ot_needs_approval (hr3_exception_settings()).
 * Returns [type => [severity, owner, summary, minutes]].
 */
function hr3_exception_rules(array $day, array $rules, int $now): array
{
    $out = [];
    [$from, $to] = hr3_window((string) $day['work_date'], (string) $day['start_time'], (string) $day['end_time'], !empty($day['is_overnight']));
    $shift = ($day['shift_name'] ?? 'Shift') . ' ' . date('g:i A', $from) . '–' . date('g:i A', $to);

    $absence = $day['absence'] ?? null;
    if ($absence && ($absence['status'] ?? '') === 'Recorded' && ($absence['absence_type'] ?? '') === 'Unexcused'
        && empty($absence['reviewed_at']) && empty($absence['payroll_period_id'])) {
        $half = (float) ($absence['days'] ?? 1) <= 0.5;
        $out['absent'] = ['action', 'hr', ($half ? 'Absent half a day' : 'Absent') . ': no clock-in for ' . $shift, null];
    }
    if (empty($day['clock_in'])) {
        return $out;
    }
    $in = strtotime((string) $day['clock_in']);
    $outAt = !empty($day['clock_out']) ? strtotime((string) $day['clock_out']) : null;
    $leave = $day['leave'] ?? null;

    if ($leave && empty($leave['half_day'])) {
        $out['worked_on_leave'] = ['action', 'manager', 'Clocked in at ' . date('g:i A', $in) . ' on a day of approved ' . ($leave['leave_name'] ?? 'leave'), null];
    }

    $matches = [];
    foreach (['clock-in' => $day['clock_in_match'] ?? null, 'clock-out' => $day['clock_out_match'] ?? null] as $when => $match) {
        if ($match !== null && $match !== '') {
            $matches[$when] = (float) $match;
        }
    }
    if ($matches && (float) $rules['face_below'] > 0 && min($matches) < (float) $rules['face_below']) {
        $when = array_search(min($matches), $matches, true);
        $out['weak_face_match'] = ['serious', 'hr', 'Face match ' . rtrim(rtrim(number_format(min($matches), 1), '0'), '.') . '% at ' . $when
            . ' (under ' . rtrim(rtrim(number_format((float) $rules['face_below'], 1), '0'), '.') . '%): check the photo', null];
    }

    if ($outAt === null) {
        if ($now > $to + (int) $rules['clock_out_hours'] * 3600) {
            $out['missing_clock_out'] = ['action', 'employee', 'Clocked in at ' . date('g:i A', $in) . ' for ' . $shift . ', no clock-out', null];
        }
        return $out;
    }

    $early = $outAt < $to ? (int) floor(($to - max($outAt, $from)) / 60) : 0;
    $excused = (float) ($day['ob_hours'] ?? 0) > 0 || ($leave && !empty($leave['half_day']));
    if ($early >= 1 && !$excused) {
        $out['early_out'] = [$early >= 30 ? 'action' : 'info', 'manager',
            'Left at ' . date('g:i A', $outAt) . ', ' . hr3_minutes_text($early) . ' before the end of ' . $shift, $early];
    }

    if (!empty($rules['ot_needs_approval']) && $outAt > $to + (int) $rules['ot_min'] * 60) {
        $overtime = (int) floor(($outAt - $to) / 60);
        $filed = (int) round((float) ($day['ot_hours'] ?? 0) * 60);
        if ($filed + 1 < $overtime) { // a minute of rounding is fine
            $out['unapproved_overtime'] = ['action', 'manager', 'Worked ' . hr3_minutes_text($overtime) . ' after ' . $shift
                . ($filed > 0 ? ' (' . hr3_minutes_text($filed) . ' filed)' : ' with no overtime request'), $overtime];
        }
    }
    return $out;
}

/**
 * Patterns in one cut-off. $days: work_date => ['late' => minutes, 'absent' => bool (unexcused), 'next_to_off' =>
 * bool (the day before or after is a rest day or a holiday)]. $label: "Dec 1–15".
 * Returns [type => [severity, owner, summary, minutes]].
 */
function hr3_exception_patterns(array $days, array $rules, string $label): array
{
    $out = [];
    $lates = array_filter($days, static fn (array $d): bool => (int) ($d['late'] ?? 0) > 0);
    if ((int) $rules['late_pattern'] > 0 && count($lates) >= (int) $rules['late_pattern']) {
        $minutes = (int) array_sum(array_column($lates, 'late'));
        $out['late_pattern'] = ['action', 'manager', 'Late ' . count($lates) . ' times in ' . $label . ' (' . hr3_minutes_text($minutes) . ' in all)', $minutes];
    }
    $bridging = array_filter($days, static fn (array $d): bool => !empty($d['absent']) && !empty($d['next_to_off']));
    if ((int) $rules['absence_pattern'] > 0 && count($bridging) >= (int) $rules['absence_pattern']) {
        ksort($bridging);
        $dates = implode(', ', array_map(static fn (string $d): string => date('M j', strtotime($d)), array_keys($bridging)));
        $out['absence_pattern'] = ['serious', 'hr', count($bridging) . ' unexcused absences next to a rest day or holiday in ' . $label . " ($dates)", null];
    }
    return $out;
}

/** "Dec 1–15" for a cut-off. */
function hr3_period_label(string $start, string $end): string
{
    return date('M j', strtotime($start)) . '–' . (substr($start, 0, 7) === substr($end, 0, 7) ? date('j', strtotime($end)) : date('M j', strtotime($end)));
}

/* ======================================================================
 * The check
 * ==================================================================== */

/**
 * Check the scheduled work days from $from to $to (optionally of one employee) and the cut-offs they fall in, and
 * save what changed: new exceptions are added and the people concerned told, open ones are updated, and open ones
 * whose cause is gone are closed as "fixed". Exceptions a person decided are never reopened. Dates in a closed
 * cut-off or approved payroll are skipped. Returns ['new' => n, 'updated' => n, 'fixed' => n].
 */
function hr3_exceptions_scan(string $from, string $to, ?string $employeeId = null, ?int $now = null): array
{
    $now = $now ?? time();
    $result = ['new' => 0, 'updated' => 0, 'fixed' => 0];
    $to = min($to, date('Y-m-d', $now));
    if ($to < $from) {
        return $result;
    }
    $rules = hr3_exception_settings();
    [$loadFrom] = hr3_half_month($from);
    $loadTo = min(hr3_half_month($to)[1], date('Y-m-d', $now));
    $byEmployee = $employeeId !== null ? ' AND es.employee_id = ?' : '';
    $args = static fn (array $params): array => $employeeId !== null ? [...$params, $employeeId] : $params;

    $rows = hr_all("SELECT es.schedule_id, es.employee_id, es.work_date, s.name AS shift_name, s.start_time, s.end_time, s.break_minutes, s.is_overnight,
                           a.clock_in, a.clock_out, a.clock_in_match, a.clock_out_match
                      FROM employee_schedules es
                      JOIN shifts s ON s.shift_id = es.shift_id
                      JOIN employees e ON e.employee_id = es.employee_id
                      LEFT JOIN attendance a ON a.schedule_id = es.schedule_id AND a.clock_in IS NOT NULL
                     WHERE es.work_date BETWEEN ? AND ? AND es.status = 'scheduled'
                       AND (e.hire_date IS NULL OR e.hire_date <= es.work_date) AND (e.end_date IS NULL OR e.end_date >= es.work_date)$byEmployee
                     ORDER BY es.employee_id, es.work_date", $args([$loadFrom, $loadTo]));

    // What else the rules need, read once for the whole range.
    $absences = [];
    foreach (hr_all('SELECT es.schedule_id, ab.absence_id, ab.employee_id, ab.absence_date, ab.absence_type, ab.status, ab.days, ab.reviewed_at, ab.payroll_period_id
                       FROM absences ab JOIN employee_schedules es ON es.schedule_id = ab.schedule_id
                      WHERE ab.absence_date BETWEEN ? AND ?' . $byEmployee, $args([$loadFrom, $loadTo])) as $row) {
        $absences[$row['schedule_id']] = $row;
    }
    $leaves = [];
    foreach (hr_all("SELECT lr.leave_request_id, lr.employee_id, lr.start_date, lr.end_date, lr.half_day, lr.counted_dates, lt.leave_name
                       FROM leave_requests lr JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                      WHERE lr.status = 'Approved' AND lr.end_date >= ? AND lr.start_date <= ?" . str_replace('es.employee_id', 'lr.employee_id', $byEmployee),
                 $args([$loadFrom, $loadTo])) as $leave) {
        foreach (hr3_leave_dates_of($leave) as $date) {
            $key = $leave['employee_id'] . '|' . $date;
            if (!isset($leaves[$key]) || ($leaves[$key]['half_day'] && !$leave['half_day'])) {
                $leaves[$key] = $leave; // whole-day leave wins over a half day
            }
        }
    }
    $sums = static function (string $sql) use ($args, $loadFrom, $loadTo, $byEmployee): array {
        $out = [];
        try {
            foreach (hr_all($sql . str_replace('es.employee_id', 'employee_id', $byEmployee) . ' GROUP BY employee_id, work_date', $args([$loadFrom, $loadTo])) as $row) {
                $out[$row['employee_id'] . '|' . $row['work_date']] = (float) $row['hours'];
            }
        } catch (Throwable $error) {
            // official business or overtime not installed
        }
        return $out;
    };
    $ob = $sums("SELECT employee_id, work_date, SUM(hours) AS hours FROM ob_requests WHERE status = 'Approved' AND work_date BETWEEN ? AND ?");
    $ot = $sums("SELECT employee_id, work_date, SUM(hours) AS hours FROM overtime_requests WHERE status IN ('Approved', 'Pending') AND work_date BETWEEN ? AND ?");
    $kinds = [];
    foreach (hr_all('SELECT es.employee_id, es.work_date, es.status, es.shift_id FROM employee_schedules es WHERE es.work_date BETWEEN ? AND ?' . $byEmployee,
                 $args([date('Y-m-d', strtotime("$loadFrom -1 day")), date('Y-m-d', strtotime(hr3_half_month($to)[1] . ' +1 day'))])) as $row) {
        $kinds[$row['employee_id'] . '|' . $row['work_date']] = hr3_day_kind($row);
    }
    $offDay = static fn (string $employee, string $date): bool => ($kinds["$employee|$date"] ?? 'none') === 'rest' || hr3_holiday($date) !== null;

    // Findings: day rules for $from..$to, patterns for each cut-off in the range.
    $found = [];
    $periods = [];
    foreach ($rows as $row) {
        $key = $row['employee_id'] . '|' . $row['work_date'];
        $absence = $absences[$row['schedule_id']] ?? null;
        $leave = $leaves[$key] ?? null;
        [$periodStart, $periodEnd] = hr3_half_month($row['work_date']);
        if (!hr3_locked($periodStart)) {
            $late = !empty($row['clock_in']) ? hr3_day_result($row, $row, $rules)['late_minutes'] : 0;
            $previous = date('Y-m-d', strtotime($row['work_date'] . ' -1 day'));
            $next = date('Y-m-d', strtotime($row['work_date'] . ' +1 day'));
            $periods[$row['employee_id'] . '|' . $periodStart]['days'][$row['work_date']] = [
                'late' => $late,
                'absent' => $absence && $absence['absence_type'] === 'Unexcused' && $absence['status'] === 'Recorded',
                'next_to_off' => $offDay($row['employee_id'], $previous) || $offDay($row['employee_id'], $next),
            ];
            $periods[$row['employee_id'] . '|' . $periodStart]['end'] = $periodEnd;
        }
        if ($row['work_date'] < $from || $row['work_date'] > $to || hr3_locked($row['work_date'])) {
            continue;
        }
        $day = $row + ['absence' => $absence, 'leave' => $leave, 'ob_hours' => $ob[$key] ?? 0, 'ot_hours' => $ot[$key] ?? 0];
        foreach (hr3_exception_rules($day, $rules, $now) as $type => [$severity, $owner, $summary, $minutes]) {
            $found["$key|$type"] = [$row['employee_id'], $row['work_date'], $type, $severity, $owner, $summary, $minutes, $row['schedule_id']];
        }
    }
    foreach ($periods as $periodKey => $period) {
        [$employee, $periodStart] = explode('|', $periodKey);
        foreach (hr3_exception_patterns($period['days'], $rules, hr3_period_label($periodStart, $period['end'])) as $type => [$severity, $owner, $summary, $minutes]) {
            $found["$employee|$periodStart|$type"] = [$employee, $periodStart, $type, $severity, $owner, $summary, $minutes, null];
        }
    }

    // Save: add, update, reopen what the system closed, and close what is gone.
    $existing = [];
    foreach (hr_all('SELECT * FROM attendance_exceptions WHERE work_date BETWEEN ? AND ?' . str_replace('es.employee_id', 'employee_id', $byEmployee),
                 $args([$loadFrom, $to])) as $row) {
        $existing[$row['employee_id'] . '|' . $row['work_date'] . '|' . $row['type']] = $row;
    }
    $newIds = [];
    $tell = [];
    // Only fresh news is sent: days from the last 3 days and patterns of the current cut-off. Older exceptions (the
    // first check after installing, or a re-check of past weeks) go into the inbox quietly.
    $fresh = static fn (string $date, string $type): bool => in_array($type, HR3_EXCEPTION_PATTERN_TYPES, true)
        ? $date === hr3_half_month(date('Y-m-d', $now))[0] : $date >= date('Y-m-d', $now - 3 * 86400);
    foreach ($found as $key => [$employee, $date, $type, $severity, $owner, $summary, $minutes, $scheduleId]) {
        $old = $existing[$key] ?? null;
        if (!$old) {
            $id = hr_uuid();
            if (hr_exec('INSERT IGNORE INTO attendance_exceptions (exception_id, employee_id, work_date, type, severity, owner, summary, minutes, schedule_id)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$id, $employee, $date, $type, $severity, $owner, $summary, $minutes, $scheduleId]) === 1) {
                $newIds[] = $id;
                if ($fresh($date, $type)) {
                    $tell[] = $id;
                }
            }
        } elseif (in_array($old['status'], ['Open', 'Explained'], true)) {
            if ($old['summary'] !== $summary || $old['severity'] !== $severity || (string) $old['minutes'] !== (string) $minutes) {
                hr_exec('UPDATE attendance_exceptions SET severity = ?, summary = ?, minutes = ? WHERE exception_id = ?', [$severity, $summary, $minutes, $old['exception_id']]);
                $result['updated']++;
            }
        } elseif ($old['resolution'] === 'fixed') {
            hr_exec("UPDATE attendance_exceptions SET status = 'Open', resolution = NULL, resolution_note = NULL, resolved_by = NULL, resolved_at = NULL,
                            severity = ?, owner = ?, summary = ?, minutes = ? WHERE exception_id = ?", [$severity, $owner, $summary, $minutes, $old['exception_id']]);
            $newIds[] = $old['exception_id']; // the problem came back
            if ($fresh($old['work_date'], $old['type'])) {
                $tell[] = $old['exception_id'];
            }
        }
    }
    foreach ($existing as $key => $old) {
        if (isset($found[$key]) || !in_array($old['status'], ['Open', 'Explained'], true)) {
            continue;
        }
        $checked = in_array($old['type'], HR3_EXCEPTION_PATTERN_TYPES, true)
            ? isset($periods[$old['employee_id'] . '|' . $old['work_date']])
            : $old['work_date'] >= $from && $old['work_date'] <= $to && !hr3_locked($old['work_date']);
        if ($checked) {
            $result['fixed'] += hr_exec("UPDATE attendance_exceptions SET status = 'Resolved', resolution = 'fixed', resolution_note = 'The record no longer shows the problem.',
                                                resolved_by = NULL, resolved_at = NOW() WHERE exception_id = ? AND status IN ('Open', 'Explained')", [$old['exception_id']]);
        }
    }
    $result['new'] = count($newIds);
    if ($tell) {
        hr3_attendance_exceptions_found($tell);
    }
    return $result;
}

/**
 * Check the current and the previous cut-off when the last full check is older than $minutes (the Exceptions page
 * and the dashboards call this, so the inbox is current without waiting for the night job).
 */
function hr3_exceptions_refresh(int $minutes = 10): ?array
{
    $last = (string) (hr_val("SELECT value FROM erp_settings WHERE setting_key = 'attendance_exceptions_checked_at'") ?? '');
    if ($last !== '' && strtotime($last) > time() - $minutes * 60) {
        return null;
    }
    hr_exec("INSERT INTO erp_settings (setting_key, value, description) VALUES ('attendance_exceptions_checked_at', ?, 'HR3: last full attendance exception check')
             ON DUPLICATE KEY UPDATE value = VALUES(value)", [date('Y-m-d H:i:s')]);
    [$start] = hr3_half_month(date('Y-m-d', strtotime(hr3_half_month(date('Y-m-d'))[0] . ' -1 day')));
    return hr3_exceptions_scan($start, date('Y-m-d'));
}

/* ======================================================================
 * Decisions
 * ==================================================================== */

/** The exception with the employee's department, user and name, or null. */
function hr3_exception_get(string $exceptionId): ?array
{
    return hr_one("SELECT x.*, e.department_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name
                     FROM attendance_exceptions x JOIN employees e ON e.employee_id = x.employee_id WHERE x.exception_id = ?", [$exceptionId]);
}

/**
 * May the signed-in person decide this exception? attendance.correction.approve for the employee's department or
 * everyone, never their own; HR items (owner hr) need company-wide scope.
 */
function hr3_exception_can_decide(array $exception): bool
{
    if (!hr3_can_decide('attendance.correction.approve', $exception)) {
        return false;
    }
    return $exception['owner'] !== 'hr' || hr_scope('attendance.correction.approve') === 'all';
}

/**
 * Decide an open exception. $resolution: a key of hr3_exception_resolutions(type). $input: note; clock_out
 * ('Y-m-d H:i' or 'Y-m-d\TH:i', for "corrected"); leave_type_id (for "covered_by_leave").
 * Returns ['ok' => bool, 'message' => string].
 */
function hr3_exception_resolve(string $exceptionId, string $resolution, array $input = []): array
{
    $x = hr3_exception_get($exceptionId);
    if (!$x) {
        return ['ok' => false, 'message' => 'Exception not found.'];
    }
    if (!in_array($x['status'], ['Open', 'Explained'], true)) {
        return ['ok' => false, 'message' => 'This exception was already ' . strtolower($x['status']) . '.'];
    }
    if (!hr3_exception_can_decide($x)) {
        return ['ok' => false, 'message' => (string) $x['employee_id'] === (string) ($_SESSION['employee_id'] ?? '')
            ? 'Your own attendance goes to your manager.' : ($x['owner'] === 'hr' ? 'HR decides this one.' : 'Only the attendance approver of this employee\'s department can decide this.')];
    }
    if (hr3_locked($x['work_date'])) {
        return ['ok' => false, 'message' => 'The cut-off or payroll for ' . hr_date($x['work_date']) . ' is closed: it is final.'];
    }
    $choices = hr3_exception_resolutions($x['type']);
    if (!isset($choices[$resolution])) {
        return ['ok' => false, 'message' => 'Choose what to do with this exception.'];
    }
    $note = mb_substr(trim((string) ($input['note'] ?? '')), 0, 500);
    if (in_array($resolution, ['excused', 'dismissed', 'not_them'], true) && $note === '') {
        return ['ok' => false, 'message' => 'Add a short note: why it is ' . strtolower(hr3_exception_resolution_label($resolution)) . '.'];
    }
    $me = (string) ($_SESSION['user_id'] ?? '');

    if ($x['type'] === 'absent') {
        $absence = hr_one('SELECT absence_id FROM absences WHERE schedule_id = ? LIMIT 1', [(string) $x['schedule_id']]);
        if (!$absence) {
            return ['ok' => false, 'message' => 'The absence is no longer recorded.'];
        }
        if ($resolution !== 'dismissed') {
            $decided = hr3_absence_decide($absence['absence_id'], ['unexcused' => 'unexcused', 'excused' => 'excused', 'covered_by_leave' => 'leave'][$resolution],
                $note, (int) ($input['leave_type_id'] ?? 0));
            if (!$decided['ok']) {
                return $decided;
            }
            if (empty($decided['final'])) {
                return $decided; // the leave waits for approval; the exception closes itself once it covers the absence
            }
        }
    } elseif ($resolution === 'corrected') {
        $out = hr3_datetime_in((string) ($input['clock_out'] ?? ''));
        if ($out === null) {
            return ['ok' => false, 'message' => 'Enter the date and time of the clock-out.'];
        }
        $set = hr3_attendance_set($x['employee_id'], $x['work_date'], null, $out, 'Clock-out entered by the approver' . ($note !== '' ? ": $note" : ''));
        if (!$set['ok']) {
            return ['ok' => false, 'message' => $set['error']];
        }
    } elseif ($resolution === 'overtime_approved') {
        $made = hr3_exception_overtime($x, $note);
        if (!$made['ok']) {
            return $made;
        }
    }

    hr_exec("UPDATE attendance_exceptions SET status = ?, resolution = ?, resolution_note = ?, resolved_by = ?, resolved_at = NOW() WHERE exception_id = ?",
        [$resolution === 'dismissed' ? 'Dismissed' : 'Resolved', $resolution, $note !== '' ? $note : null, $me ?: null, $x['exception_id']]);
    hr_audit('attendance.exception.' . $resolution, ['exception_id' => $x['exception_id'], 'employee_id' => $x['employee_id'], 'type' => $x['type'], 'note' => $note], $x['user_id'],
        ['description' => hr3_exception_label($x['type']) . ' of ' . $x['name'] . ' on ' . $x['work_date'] . ': ' . hr3_exception_resolution_label($resolution)]);
    hr3_notify_employee($x['employee_id'], 'attendance_exceptions', $x['exception_id'], hr3_exception_label($x['type']) . ' closed',
        'Your ' . strtolower(hr3_exception_label($x['type'])) . ' on ' . hr3n_day($x['work_date']) . ' was closed: ' . strtolower(hr3_exception_resolution_label($resolution)) . '.'
            . hr3n_note('Note', $note), ['actor' => $me, 'alerts' => in_array($resolution, ['unexcused', 'not_paid', 'notice_to_explain'], true)]);
    $when = in_array($x['type'], HR3_EXCEPTION_PATTERN_TYPES, true) ? ' in the cut-off from ' . hr_date($x['work_date'], 'M j') : ' on ' . hr_date($x['work_date']);
    return ['ok' => true, 'message' => $x['name'] . ': ' . strtolower(hr3_exception_label($x['type'])) . $when . ' — ' . strtolower(hr3_exception_resolution_label($resolution)) . '.'];
}

/** The employee explains their own open exception; it goes to the approver. */
function hr3_exception_explain(string $exceptionId, string $note): array
{
    $x = hr3_exception_get($exceptionId);
    $note = mb_substr(trim($note), 0, 500);
    if (!$x || (string) $x['employee_id'] !== (string) ($_SESSION['employee_id'] ?? '')) {
        return ['ok' => false, 'message' => 'You can explain only your own attendance.'];
    }
    if ($x['status'] !== 'Open') {
        return ['ok' => false, 'message' => 'This exception is already ' . strtolower($x['status']) . '.'];
    }
    if ($note === '') {
        return ['ok' => false, 'message' => 'Write what happened.'];
    }
    hr_exec("UPDATE attendance_exceptions SET status = 'Explained', employee_note = ?, explained_at = NOW() WHERE exception_id = ? AND status = 'Open'", [$note, $x['exception_id']]);
    $title = 'Attendance explained: ' . strtolower(hr3_exception_label($x['type']));
    $message = $x['name'] . ' explained the ' . strtolower(hr3_exception_label($x['type'])) . ' on ' . hr3n_day($x['work_date']) . '.' . hr3n_note('Note', $note);
    if ($x['owner'] === 'hr') {
        hr_notify_permission('attendance.correction.approve', $x['department_id'], 'attendance_exceptions', $x['exception_id'], $title, $message, ['scope' => 'all']);
    } else {
        hr3_notify_approvers('attendance.correction.approve', $x['department_id'], 'attendance_exceptions', $x['exception_id'], $title, $message, ['actor' => hr3_actor()]);
    }
    return ['ok' => true, 'message' => 'Thank you. Your explanation was sent to your approver.'];
}

/** Approve the overtime of an "overtime not approved" exception: an approved request from the shift end to the clock-out. */
function hr3_exception_overtime(array $x, string $note): array
{
    if (!hr3_can_decide('overtime.approve', $x)) {
        return ['ok' => false, 'message' => 'You do not approve overtime for this employee.'];
    }
    if (hr_val("SELECT 1 FROM overtime_requests WHERE employee_id = ? AND work_date = ? AND status = 'Pending' LIMIT 1", [$x['employee_id'], $x['work_date']])) {
        return ['ok' => false, 'message' => 'There is a pending overtime request for that day: decide it in Overtime & OB first.'];
    }
    $day = hr_one('SELECT a.clock_out, s.start_time, s.end_time, s.is_overnight FROM attendance a JOIN employee_schedules es ON es.schedule_id = a.schedule_id
                     JOIN shifts s ON s.shift_id = es.shift_id WHERE a.schedule_id = ? AND a.clock_out IS NOT NULL LIMIT 1', [(string) $x['schedule_id']]);
    if (!$day) {
        return ['ok' => false, 'message' => 'There is no clock-out for that day.'];
    }
    [, $end] = hr3_window($x['work_date'], $day['start_time'], $day['end_time'], (bool) $day['is_overnight']);
    $approved = (float) hr_val("SELECT COALESCE(SUM(hours), 0) FROM overtime_requests WHERE employee_id = ? AND work_date = ? AND status = 'Approved'", [$x['employee_id'], $x['work_date']]);
    $start = $end + (int) round($approved * 3600);
    $finish = strtotime((string) $day['clock_out']);
    $hours = round(($finish - $start) / 3600, 2);
    if ($hours < 0.25) {
        return ['ok' => false, 'message' => 'The overtime is already approved.'];
    }
    $id = hr_uuid();
    hr_exec("INSERT INTO overtime_requests (request_id, employee_id, work_date, start_at, end_at, hours, reason, filed_late, status, requested_by, reviewed_by, reviewed_at, review_note)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, 'Approved', ?, ?, NOW(), 'Approved from Attendance exceptions')",
        [$id, $x['employee_id'], $x['work_date'], date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $finish), $hours,
         $note !== '' ? $note : 'Overtime approved after the attendance check', $_SESSION['user_id'] ?? '', $_SESSION['user_id'] ?? null]);
    hr_audit('hr3.overtime.approve', ['request_id' => $id, 'employee_id' => $x['employee_id'], 'work_date' => $x['work_date'], 'hours' => $hours], $x['user_id']);
    return ['ok' => true, 'message' => 'Overtime approved.'];
}

/* ======================================================================
 * Absences (Absence Management and the Exceptions inbox)
 * ==================================================================== */

/**
 * Decide an absence: unexcused (deducted in the next payroll: one day's pay, half for a half day), excused (no
 * deduction, with a reason) or leave (a leave request is filed and approved, so the balance is used). HR only
 * (attendance.correction.approve for everyone), never their own. The payroll works out the amount.
 * Returns ['ok', 'message', 'final' => false while a filed leave waits for approval].
 */
function hr3_absence_decide(string $absenceId, string $decision, string $reason = '', int $leaveTypeId = 0): array
{
    $absence = hr_one('SELECT a.*, e.department_id, e.user_id FROM absences a JOIN employees e ON e.employee_id = a.employee_id WHERE a.absence_id = ?', [$absenceId]);
    $reason = trim($reason);
    if (!$absence) {
        return ['ok' => false, 'message' => 'Absence not found.'];
    }
    if (hr_scope('attendance.correction.approve') !== 'all' || (string) $absence['employee_id'] === (string) ($_SESSION['employee_id'] ?? '')) {
        return ['ok' => false, 'message' => 'Absences are decided by HR, never by the employee.'];
    }
    if ($absence['payroll_period_id'] || hr3_locked($absence['absence_date'])) {
        return ['ok' => false, 'message' => 'This absence is in a closed cut-off or an approved payroll and can no longer change.'];
    }
    $by = $_SESSION['user_id'] ?? null;
    if ($decision === 'unexcused') {
        hr_exec("UPDATE absences SET status = 'Recorded', absence_type = 'Unexcused', reason = COALESCE(NULLIF(?, ''), reason), reviewed_by = ?, reviewed_at = NOW() WHERE absence_id = ?",
            [$reason, $by, $absenceId]);
        $out = ['ok' => true, 'message' => 'Marked unexcused: it is deducted in the next payroll.', 'final' => true];
    } elseif ($decision === 'excused') {
        if ($reason === '') {
            return ['ok' => false, 'message' => 'Give the reason the absence is excused.'];
        }
        hr_exec("UPDATE absences SET status = 'Excused', absence_type = 'Excused', reason = ?, reviewed_by = ?, reviewed_at = NOW() WHERE absence_id = ?", [$reason, $by, $absenceId]);
        $out = ['ok' => true, 'message' => 'Excused: no deduction.', 'final' => true];
    } elseif ($decision === 'leave') {
        require_once __DIR__ . '/leave.php';
        $filed = hr3_leave_file(['employee_id' => $absence['employee_id'], 'leave_type_id' => $leaveTypeId, 'start_date' => $absence['absence_date'],
            'end_date' => $absence['absence_date'], 'half_day' => (float) $absence['days'] === 0.5 ? 'AM' : null,
            'reason' => $reason !== '' ? $reason : 'Filed for an absence'], null, true);
        if (!$filed['ok']) {
            return ['ok' => false, 'message' => implode(' ', $filed['errors'])];
        }
        $out = $filed['status'] === 'Approved'
            ? ['ok' => true, 'message' => 'Covered by leave (' . hr3_num((float) $filed['days']) . ' day from the balance).', 'final' => true]
            : ['ok' => true, 'message' => 'Leave filed; it covers the absence once the employee\'s approver approves it.', 'final' => false];
    } else {
        return ['ok' => false, 'message' => 'Choose what to do with the absence.'];
    }
    if (!empty($out['final'])) {
        // Its exception in the inbox is closed with the same decision, whichever page it was made on.
        hr_exec("UPDATE attendance_exceptions SET status = 'Resolved', resolution = ?, resolution_note = ?, resolved_by = ?, resolved_at = NOW()
                  WHERE type = 'absent' AND schedule_id = ? AND status IN ('Open', 'Explained')",
            [['unexcused' => 'unexcused', 'excused' => 'excused', 'leave' => 'covered_by_leave'][$decision], $reason !== '' ? mb_substr($reason, 0, 500) : null, $by, $absence['schedule_id']]);
    }
    if ($decision !== 'leave') {
        hr_audit('attendance.absence.' . $decision, ['absence_id' => $absenceId, 'employee_id' => $absence['employee_id'], 'reason' => $reason], $absence['user_id'],
            ['description' => ucfirst($decision) . ' absence on ' . $absence['absence_date']]);
    }
    return $out;
}

/* ======================================================================
 * Attendance corrections
 * ==================================================================== */

/** 'Y-m-d H:i:s' from a datetime-local value ('2026-12-01T17:05') or 'Y-m-d H:i', or null. */
function hr3_datetime_in(string $value): ?string
{
    $value = str_replace('T', ' ', trim($value));
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $value) || strtotime($value) === false) {
        return null;
    }
    return date('Y-m-d H:i:s', strtotime($value));
}

/**
 * File a correction of the signed-in employee's own attendance. $in: work_date, clock_in, clock_out (datetime-local
 * values; empty = keep the recorded time), reason, exception_id. Returns ['ok', 'message', 'id'].
 */
function hr3_correction_file(array $in): array
{
    $me = hr3_person((string) ($_SESSION['employee_id'] ?? ''));
    if (!$me) {
        return ['ok' => false, 'message' => 'Your account is not linked to an employee record. Please contact HR.'];
    }
    $date = (string) ($in['work_date'] ?? '');
    $reason = mb_substr(trim((string) ($in['reason'] ?? '')), 0, 500);
    $days = (int) hr_setting('attendance_correction_days', 7);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
        return ['ok' => false, 'message' => 'Choose the work day.'];
    }
    if ($date > date('Y-m-d')) {
        return ['ok' => false, 'message' => 'A correction is for a day that has started.'];
    }
    if ($date < date('Y-m-d', strtotime("-$days days"))) {
        return ['ok' => false, 'message' => "Corrections can be filed up to $days days after the work day. Talk to your manager."];
    }
    $schedule = hr3_schedule_rows($me['employee_id'], $date, $date)[$date] ?? null;
    if (hr3_day_kind($schedule) !== 'work') {
        return ['ok' => false, 'message' => 'You had no scheduled shift on ' . hr_date($date) . '.'];
    }
    if (hr3_locked($date)) {
        return ['ok' => false, 'message' => 'The cut-off for ' . hr_date($date) . ' is closed. Talk to HR.'];
    }
    if (hr_val("SELECT 1 FROM attendance_corrections WHERE employee_id = ? AND work_date = ? AND status = 'Pending' LIMIT 1", [$me['employee_id'], $date])) {
        return ['ok' => false, 'message' => 'You already have a pending correction for ' . hr_date($date) . '.'];
    }
    if ($reason === '') {
        return ['ok' => false, 'message' => 'Tell your approver what happened (for example: the kiosk was down at 3 PM).'];
    }
    $current = hr_one('SELECT clock_in, clock_out FROM attendance WHERE schedule_id = ? LIMIT 1', [$schedule['schedule_id']]);
    $clockIn = trim((string) ($in['clock_in'] ?? '')) !== '' ? hr3_datetime_in((string) $in['clock_in']) : null;
    $clockOut = trim((string) ($in['clock_out'] ?? '')) !== '' ? hr3_datetime_in((string) $in['clock_out']) : null;
    if ((trim((string) ($in['clock_in'] ?? '')) !== '' && !$clockIn) || (trim((string) ($in['clock_out'] ?? '')) !== '' && !$clockOut)) {
        return ['ok' => false, 'message' => 'Enter valid dates and times.'];
    }
    if (!$clockIn && !$clockOut) {
        return ['ok' => false, 'message' => 'Enter the clock-in, the clock-out, or both.'];
    }
    if (!$clockIn && empty($current['clock_in'])) {
        return ['ok' => false, 'message' => 'There is no clock-in that day: enter the time you started too.'];
    }
    $check = hr3_attendance_check($schedule, $clockIn ?? $current['clock_in'], $clockOut ?? ($current['clock_out'] ?? null));
    if ($check) {
        return ['ok' => false, 'message' => $check];
    }
    if (($clockIn ?? $current['clock_in']) === ($current['clock_in'] ?? null) && ($clockOut ?? $current['clock_out'] ?? null) === ($current['clock_out'] ?? null)) {
        return ['ok' => false, 'message' => 'These are already the recorded times.'];
    }
    $exceptionId = (string) ($in['exception_id'] ?? '');
    if ($exceptionId !== '' && !hr_val('SELECT 1 FROM attendance_exceptions WHERE exception_id = ? AND employee_id = ?', [$exceptionId, $me['employee_id']])) {
        $exceptionId = '';
    }
    $id = hr_uuid();
    hr_exec('INSERT INTO attendance_corrections (correction_id, employee_id, schedule_id, work_date, clock_in, clock_out, old_clock_in, old_clock_out, reason, exception_id, requested_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$id, $me['employee_id'], $schedule['schedule_id'], $date, $clockIn, $clockOut, $current['clock_in'] ?? null, $current['clock_out'] ?? null, $reason,
         $exceptionId ?: null, $_SESSION['user_id'] ?? '']);
    if ($exceptionId !== '') {
        hr_exec("UPDATE attendance_exceptions SET status = 'Explained', employee_note = ?, explained_at = NOW() WHERE exception_id = ? AND status = 'Open'",
            ['Correction filed: ' . $reason, $exceptionId]);
    }
    hr_audit('attendance.correction.file', ['correction_id' => $id, 'clock_in' => $clockIn, 'clock_out' => $clockOut], null, ['description' => 'Filed an attendance correction for ' . $date]);
    hr3_notify_approvers('attendance.correction.approve', $me['department_id'], 'attendance_corrections', $id, 'Attendance correction to approve',
        $me['name'] . ' asks to correct their attendance on ' . hr3n_day($date) . ': ' . hr3_correction_text($clockIn, $clockOut) . '.' . hr3n_note('Reason', $reason),
        ['actor' => hr3_actor()]);
    return ['ok' => true, 'message' => 'Correction sent to your approver. Your timesheet changes once it is approved.', 'id' => $id];
}

/** "clock-in 7:02 AM, clock-out 3:10 PM" */
function hr3_correction_text(?string $clockIn, ?string $clockOut): string
{
    $parts = [];
    if ($clockIn) {
        $parts[] = 'clock-in ' . date('M j g:i A', strtotime($clockIn));
    }
    if ($clockOut) {
        $parts[] = 'clock-out ' . date('M j g:i A', strtotime($clockOut));
    }
    return implode(', ', $parts);
}

/** Why these clock times cannot be right for the shift, or null. */
function hr3_attendance_check(array $schedule, string $clockIn, ?string $clockOut): ?string
{
    [$from, $to] = hr3_window((string) $schedule['work_date'], (string) $schedule['start_time'], (string) $schedule['end_time'], !empty($schedule['is_overnight']));
    $in = strtotime($clockIn);
    if (abs($in - $from) > 12 * 3600) {
        return 'The clock-in is more than 12 hours from the shift start (' . date('M j g:i A', $from) . '). Check the date.';
    }
    if ($clockOut !== null) {
        $out = strtotime($clockOut);
        if ($out <= $in) {
            return 'The clock-out must be after the clock-in.';
        }
        if ($out - $in > 20 * 3600) {
            return 'More than 20 hours between clock-in and clock-out. Check the dates.';
        }
        if ($out > time() + 300) {
            return 'The clock-out cannot be in the future.';
        }
    }
    return null;
}

/** Approve or reject a pending correction. Returns ['ok', 'message']. */
function hr3_correction_decide(string $correctionId, string $action, string $note = ''): array
{
    $c = hr_one("SELECT c.*, e.department_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name
                   FROM attendance_corrections c JOIN employees e ON e.employee_id = c.employee_id WHERE c.correction_id = ?", [$correctionId]);
    $note = mb_substr(trim($note), 0, 500);
    if (!$c || $c['status'] !== 'Pending') {
        return ['ok' => false, 'message' => 'This correction is no longer pending.'];
    }
    if ((string) ($c['requested_by'] ?? '') === (string) ($_SESSION['user_id'] ?? '')) {
        return ['ok' => false, 'message' => 'You submitted this correction; another approver must decide it.'];
    }
    if (!hr3_can_decide('attendance.correction.approve', $c)) {
        return ['ok' => false, 'message' => (string) $c['employee_id'] === (string) ($_SESSION['employee_id'] ?? '')
            ? 'Your own correction goes to your approver.' : 'Only the attendance approver of this employee\'s department can decide this.'];
    }
    if ($action === 'Rejected' && $note === '') {
        return ['ok' => false, 'message' => 'Add a short note so the employee knows why.'];
    }
    if (!in_array($action, ['Approved', 'Rejected'], true)) {
        return ['ok' => false, 'message' => 'Choose approve or reject.'];
    }
    if ($action === 'Approved') {
        $current = hr_one('SELECT clock_in, clock_out FROM attendance WHERE schedule_id = ? LIMIT 1', [$c['schedule_id']]);
        if (($current['clock_in'] ?? null) !== ($c['old_clock_in'] ?? null) || ($current['clock_out'] ?? null) !== ($c['old_clock_out'] ?? null)) {
            return ['ok' => false, 'message' => 'Attendance changed after this correction was filed. Reject it and ask for a new correction.'];
        }
        $set = hr3_attendance_set($c['employee_id'], $c['work_date'], $c['clock_in'], $c['clock_out'], 'Correction approved: ' . $c['reason']);
        if (!$set['ok']) {
            return ['ok' => false, 'message' => $set['error']];
        }
        // What the correction fixed is closed as "corrected", by the approver.
        hr_exec("UPDATE attendance_exceptions SET resolution = 'corrected', resolution_note = 'Attendance correction approved', resolved_by = ?
                  WHERE employee_id = ? AND work_date = ? AND status = 'Resolved' AND resolution = 'fixed' AND resolved_at >= NOW() - INTERVAL 5 MINUTE",
            [$_SESSION['user_id'] ?? null, $c['employee_id'], $c['work_date']]);
    } elseif ($c['exception_id']) {
        hr_exec("UPDATE attendance_exceptions SET status = 'Open' WHERE exception_id = ? AND status = 'Explained'", [$c['exception_id']]);
    }
    hr_exec("UPDATE attendance_corrections SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE correction_id = ? AND status = 'Pending'",
        [$action, $_SESSION['user_id'] ?? null, $note ?: null, $correctionId]);
    hr_audit('attendance.correction.' . ($action === 'Approved' ? 'approve' : 'reject'), ['correction_id' => $correctionId, 'clock_in' => $c['clock_in'], 'clock_out' => $c['clock_out'], 'note' => $note],
        $c['user_id'], ['description' => $action . ' attendance correction of ' . $c['name'] . ' for ' . $c['work_date']]);
    hr3_notify_employee($c['employee_id'], 'attendance_corrections', $correctionId, 'Attendance correction ' . strtolower($action),
        'Your correction for ' . hr3n_day($c['work_date']) . ' (' . hr3_correction_text($c['clock_in'], $c['clock_out']) . ') was ' . strtolower($action)
            . ($action === 'Approved' ? '. Your timesheet was recalculated.' : '.') . hr3n_note('Note', $note), ['actor' => hr3_actor()]);
    return ['ok' => true, 'message' => $c['name'] . "'s correction " . strtolower($action) . '.'];
}

/** Cancel your own pending correction. */
function hr3_correction_cancel(string $correctionId): array
{
    $c = hr_one('SELECT * FROM attendance_corrections WHERE correction_id = ? AND employee_id = ?', [$correctionId, (string) ($_SESSION['employee_id'] ?? '')]);
    if (!$c || $c['status'] !== 'Pending') {
        return ['ok' => false, 'message' => 'Only your own pending corrections can be cancelled.'];
    }
    hr_exec("UPDATE attendance_corrections SET status = 'Cancelled' WHERE correction_id = ? AND status = 'Pending'", [$correctionId]);
    if ($c['exception_id']) {
        hr_exec("UPDATE attendance_exceptions SET status = 'Open' WHERE exception_id = ? AND status = 'Explained'", [$c['exception_id']]);
    }
    return ['ok' => true, 'message' => 'Correction cancelled.'];
}
