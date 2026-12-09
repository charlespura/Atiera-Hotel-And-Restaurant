<?php

/**
 * HR3 leave rules, used by the leave pages, the approvals inbox and ATIERAbot (docs/hr3-processes.md).
 *
 *   Days       work days only: a scheduled shift counts, a rest day does not; a date with no schedule yet counts
 *              unless it is a holiday or the default weekly rest day. Maternity and special leave for women count
 *              calendar days (leave_types.count_rule). Half-day leave = 0.5 on one date.
 *   Balances   one per employee, leave type and YEAR (the year of the start date). Pending requests reserve days.
 *              balance_rule: yearly = needs a balance; per_event = each request up to max_days_per_year (maternity
 *              105, paternity 7 for the first 4 births); none = no balance (leave without pay).
 *   Checks     valid dates, not more than leave_backdate_days back or a year ahead, no overlap with pending or
 *              approved leave, gender, months of service, attachment above attachment_after_days, and no planned
 *              leave on blackout dates (leave_blackouts; leave_types.ignores_blackout: sick, maternity... still can).
 *   Coverage   the approver sees when the department would be short that day: the staffing planner's need for
 *              Housekeeping, Front Office and F&B, else more than leave_max_off_percent of the department off.
 *   Decisions  leave.approve for the employee's department (or all), never your own; days re-checked when
 *              approved. Cancelling approved leave returns the days, removes the leave timesheets and makes the
 *              absences it covered unexcused again. Nothing changes on dates whose payroll is approved.
 *   Year end   "Start leave year" gives next year's credits; "Close leave year" carries unused days over (up to
 *              carry_over_max) and converts unused Service Incentive Leave to cash (paid in the next payroll).
 */
require_once dirname(__DIR__) . '/time.php';
require_once dirname(__DIR__) . '/notifications.php'; // requests and decisions notify the people involved
require_once dirname(__DIR__) . '/files.php'; // attachments are private files

function hr3_leave_type(int $leaveTypeId): ?array
{
    return hr_one('SELECT * FROM leave_types WHERE leave_type_id = ?', [$leaveTypeId]);
}

/** The dates from $start to $end that count for this leave type (see the header). */
function hr3_leave_counted_dates(string $employeeId, string $start, string $end, array $type): array
{
    $all = [];
    for ($d = strtotime($start); $d !== false && $d <= strtotime($end); $d = strtotime('+1 day', $d)) {
        $all[] = date('Y-m-d', $d);
    }
    if (($type['count_rule'] ?? 'work_days') === 'calendar_days' || !$all) {
        return $all;
    }
    $schedules = hr3_schedule_rows($employeeId, $start, $end);
    $restDay = hr3_rules()['rest_day'];
    $dates = [];
    foreach ($all as $date) {
        $kind = hr3_day_kind($schedules[$date] ?? null);
        if ($kind === 'work' || ($kind === 'none' && !hr3_holiday($date) && (int) date('N', strtotime($date)) !== $restDay)) {
            $dates[] = $date;
        }
    }
    return $dates;
}

/** Balance of one type and year with the days reserved by other pending requests, or null. */
function hr3_leave_balance(string $employeeId, int $leaveTypeId, int $year, ?int $excludeRequestId = null): ?array
{
    $row = hr_one('SELECT * FROM employee_leave_balance WHERE employee_id = ? AND leave_type_id = ? AND year = ?', [$employeeId, $leaveTypeId, $year]);
    if (!$row) {
        return null;
    }
    $row['pending'] = (float) hr_val("SELECT COALESCE(SUM(total_days), 0) FROM leave_requests WHERE employee_id = ? AND leave_type_id = ? AND status = 'Pending'
                                        AND COALESCE(balance_year, YEAR(start_date)) = ? AND leave_request_id <> ?", [$employeeId, $leaveTypeId, $year, $excludeRequestId ?? 0]);
    $row['remaining'] = round((float) $row['total_days'] - (float) $row['used_days'], 2);
    $row['available'] = round($row['remaining'] - $row['pending'], 2);
    return $row;
}

/** Leave types an employee can file now: gender matches; yearly types only with days available this year. */
function hr3_leave_types_for(string $employeeId, ?int $year = null): array
{
    $person = hr3_person($employeeId);
    $year = $year ?? (int) date('Y');
    $out = [];
    foreach (hr_all('SELECT * FROM leave_types ORDER BY leave_name') as $type) {
        if ($type['gender'] !== 'Both' && strcasecmp((string) $type['gender'], (string) ($person['gender'] ?? '')) !== 0) {
            continue;
        }
        if ($type['balance_rule'] === 'yearly') {
            $balance = hr3_leave_balance($employeeId, (int) $type['leave_type_id'], $year);
            if (!$balance || $balance['available'] <= 0) {
                continue;
            }
            $type['available'] = $balance['available'];
        }
        $out[] = $type;
    }
    return $out;
}

/**
 * Check a leave request. $in: employee_id, leave_type_id, start_date, end_date, half_day (AM/PM or null),
 * has_attachment (bool), exclude_id (the request itself, when re-checking at approval), at_approval (the
 * back-date limit is for filing only; the balance is checked against what is left, not against other pending requests).
 * Returns ['errors', 'warnings', 'days', 'dates', 'year', 'type', 'employee'].
 */
function hr3_leave_validate(array $in): array
{
    $out = ['errors' => [], 'warnings' => [], 'days' => 0.0, 'dates' => [], 'year' => null, 'type' => null, 'employee' => null];
    $employee = hr3_person((string) ($in['employee_id'] ?? ''));
    $type = hr3_leave_type((int) ($in['leave_type_id'] ?? 0));
    $start = (string) ($in['start_date'] ?? '');
    $half = in_array($in['half_day'] ?? null, ['AM', 'PM'], true) ? $in['half_day'] : null;
    $end = $half ? $start : (string) ($in['end_date'] ?? '');
    $exclude = (int) ($in['exclude_id'] ?? 0);
    $out['employee'] = $employee;
    $out['type'] = $type;
    if (!$employee) {
        $out['errors'][] = 'Choose an employee.';
    }
    if (!$type) {
        $out['errors'][] = 'Choose a leave type.';
    }
    $valid = static fn (string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false && date('Y-m-d', strtotime($d)) === $d;
    if (!$valid($start) || !$valid($end)) {
        $out['errors'][] = 'Enter valid start and end dates.';
    } elseif ($end < $start) {
        $out['errors'][] = 'The end date cannot be before the start date.';
    }
    if ($out['errors']) {
        return $out;
    }
    $today = date('Y-m-d');
    $back = (int) hr_setting('leave_backdate_days', 30);
    $atApproval = !empty($in['at_approval']);
    if (!$atApproval && $start < date('Y-m-d', strtotime("-$back days"))) {
        $out['errors'][] = "Leave can be filed at most $back days after it started. Ask HR.";
    }
    if ($end > date('Y-m-d', strtotime('+1 year'))) {
        $out['errors'][] = 'Leave cannot end more than a year from today.';
    }
    if ($type['balance_rule'] === 'yearly' && substr($start, 0, 4) !== substr($end, 0, 4)) {
        $out['errors'][] = 'This leave crosses into a new year: file the days of each year as a separate request.';
    }
    if ($type['gender'] !== 'Both' && strcasecmp((string) $type['gender'], (string) $employee['gender']) !== 0) {
        $out['errors'][] = $type['leave_name'] . ' is only for ' . strtolower((string) $type['gender']) . ' employees.';
    }
    $months = (int) $type['min_service_months'];
    if ($months > 0 && (empty($employee['hire_date']) || strtotime($employee['hire_date'] . " +$months months") > strtotime($start))) {
        $out['errors'][] = $type['leave_name'] . " needs at least $months months of service.";
    }
    $first = hr3_first_locked([$start, $end]);
    if ($first) {
        $out['errors'][] = 'The payroll for ' . hr_date($first) . ' is already approved.';
    }

    $dates = hr3_leave_counted_dates((string) $employee['employee_id'], $start, $end, $type);
    $days = $half ? ($dates ? 0.5 : 0.0) : (float) count($dates);
    $out['dates'] = $half ? array_slice($dates, 0, 1) : $dates;
    $out['days'] = $days;
    $out['year'] = (int) substr($start, 0, 4);
    if ($days <= 0) {
        $out['errors'][] = 'There are no work days in these dates (rest days and holidays do not count).';
        return $out;
    }

    // Blackout dates: planned leave is refused when filed (a warning when approving a request filed before them).
    if (empty($type['ignores_blackout'])) {
        foreach (hr3_leave_blackouts((string) ($employee['department_id'] ?? ''), min($out['dates']), max($out['dates'])) as $blackout) {
            $hit = array_filter($out['dates'], static fn (string $d): bool => $d >= $blackout['start_date'] && $d <= $blackout['end_date']);
            if ($hit) {
                $message = $blackout['name'] . ' (' . hr3n_dates_text($blackout['start_date'], $blackout['end_date']) . ') is a blackout period: '
                    . $type['leave_name'] . ' cannot be taken then. Sick, maternity, paternity and bereavement leave still can.';
                if ($atApproval) {
                    $out['warnings'][] = $message;
                } else {
                    $out['errors'][] = $message;
                }
                break;
            }
        }
    }

    // Overlap with pending or approved leave (an AM and a PM half day on the same date are fine).
    foreach (hr_all(
        "SELECT leave_request_id, start_date, end_date, half_day, status FROM leave_requests
                      WHERE employee_id = ? AND status IN ('Pending', 'Approved') AND start_date <= ? AND end_date >= ? AND leave_request_id <> ?",
        [$employee['employee_id'], $end, $start, $exclude]
    ) as $other) {
        if ($half && $other['half_day'] && $other['half_day'] !== $half && $other['start_date'] === $start) {
            continue;
        }
        $out['errors'][] = 'This overlaps ' . strtolower($other['status']) . ' leave on ' . hr3n_dates_text($other['start_date'], $other['end_date']) . '.';
        break;
    }

    $max = (float) $type['max_days_per_year'];
    if ($type['balance_rule'] === 'yearly') {
        $balance = hr3_leave_balance((string) $employee['employee_id'], (int) $type['leave_type_id'], $out['year'], $exclude);
        if (!$balance) {
            $out['errors'][] = 'There is no ' . $out['year'] . ' ' . $type['leave_name'] . ' balance yet. HR gives it in Leave → Leave Balance.';
        } elseif ($days > ($atApproval ? $balance['remaining'] : $balance['available'])) {
            $out['errors'][] = sprintf(
                '%s day(s) requested, but only %s day(s) are available (%s left, %s waiting for approval).',
                hr3_num($days),
                hr3_num(max(0, $balance['available'])),
                hr3_num($balance['remaining']),
                hr3_num($balance['pending'])
            );
        }
    } elseif ($type['balance_rule'] === 'per_event') {
        if ($max > 0 && $days > $max) {
            $out['errors'][] = $type['leave_name'] . ' is up to ' . hr3_num($max) . ' day(s) each time.';
        }
        if ($type['max_events'] !== null) {
            $used = (int) hr_val(
                "SELECT COUNT(*) FROM leave_requests WHERE employee_id = ? AND leave_type_id = ? AND status = 'Approved' AND leave_request_id <> ?",
                [$employee['employee_id'], $type['leave_type_id'], $exclude]
            );
            if ($used >= (int) $type['max_events']) {
                $out['errors'][] = $type['leave_name'] . ' can be used ' . (int) $type['max_events'] . ' times; it was already used ' . $used . ' times.';
            }
        }
    } elseif ($max > 0 && $days > $max) {
        $out['errors'][] = $type['leave_name'] . ' is up to ' . hr3_num($max) . ' day(s) each time.';
    }

    if ($type['attachment_after_days'] !== null && $days > (float) $type['attachment_after_days'] && empty($in['has_attachment'])) {
        $out['errors'][] = (float) $type['attachment_after_days'] > 0
            ? 'More than ' . hr3_num((float) $type['attachment_after_days']) . ' day(s) of ' . $type['leave_name'] . ' needs an attachment (for example a medical certificate).'
            : $type['leave_name'] . ' needs an attachment (for example a medical certificate or birth certificate).';
    }
    $notice = (int) $type['notice_days'];
    if ($notice > 0 && $start >= $today && (strtotime($start) - strtotime($today)) / 86400 < $notice) {
        $out['warnings'][] = $type['leave_name'] . " should be filed at least $notice days ahead.";
    }
    return $out;
}

/** Blackout periods from $start to $end for a department (and the company-wide ones). Empty before the table exists. */
function hr3_leave_blackouts(?string $departmentId, string $start, string $end): array
{
    try {
        return hr_all("SELECT * FROM leave_blackouts WHERE start_date <= ? AND end_date >= ? AND (department_id IS NULL OR department_id = '' OR department_id = ?)
                        ORDER BY start_date", [$end, $start, (string) $departmentId]);
    } catch (Throwable $error) {
        return [];
    }
}

/**
 * What the approver of a pending leave should know (at most 3 lines): a blackout period, and days when the
 * department would be short. For the staffing planner's areas (Housekeeping, Front Office, F&B) it compares the
 * people scheduled and not on leave with the planner's need; for other departments it warns when more than
 * leave_max_off_percent of the department would be on leave.
 * $leave: employee_id, leave_type_id, start_date, end_date, half_day, counted_dates.
 */
function hr3_leave_coverage(array $leave): array
{
    try {
        $employee = hr3_person((string) $leave['employee_id']);
        $department = (string) ($employee['department_id'] ?? '');
        if ($department === '' || !empty($leave['half_day'])) {
            return [];
        }
        $dates = array_slice(hr3_leave_dates_of($leave), 0, 31);
        if (!$dates) {
            return [];
        }
        $warnings = [];
        $type = hr3_leave_type((int) ($leave['leave_type_id'] ?? 0));
        if ($type && empty($type['ignores_blackout'])) {
            foreach (hr3_leave_blackouts($department, min($dates), max($dates)) as $blackout) {
                $warnings[] = 'Blackout period: ' . $blackout['name'] . ' (' . hr3n_dates_text($blackout['start_date'], $blackout['end_date']) . ').';
                break;
            }
        }
        $headcount = (int) hr_val('SELECT COUNT(*) FROM employees WHERE department_id = ? AND status IN (1, 2)', [$department]);
        $off = [];
        foreach (hr_all(
            "SELECT lr.employee_id, lr.start_date, lr.end_date, lr.half_day, lr.counted_dates FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id
                          WHERE e.department_id = ? AND lr.status = 'Approved' AND lr.half_day IS NULL AND lr.employee_id <> ? AND lr.start_date <= ? AND lr.end_date >= ?",
            [$department, $leave['employee_id'], max($dates), min($dates)]
        ) as $other) {
            foreach (hr3_leave_dates_of($other) as $date) {
                $off[$date][$other['employee_id']] = true;
            }
        }
        require_once dirname(__DIR__) . '/Staffing/workforce.php';
        $area = null;
        foreach (wf_staffing_areas() as $key => $definition) {
            if (erp_setting($definition[1]) === $department) {
                $area = $key;
            }
        }
        $future = array_values(array_filter($dates, static fn (string $d): bool => $d >= date('Y-m-d')));
        $plan = $area && $future ? wf_staffing((int) ((strtotime(max($future)) - strtotime(min($future))) / 86400) + 1, min($future)) : [];
        $name = (string) (hr_val('SELECT name FROM departments WHERE department_id = ?', [$department]) ?? 'the department');
        $short = [];
        foreach ($dates as $date) {
            if ($area && isset($plan[$date])) {
                $need = (int) $plan[$date]['areas'][$area]['need'];
                $scheduledIds = array_column(hr_all("SELECT es.employee_id FROM employee_schedules es JOIN employees e ON e.employee_id = es.employee_id
                                                      WHERE es.work_date = ? AND es.shift_id IS NOT NULL AND e.department_id = ?", [$date, $department]), 'employee_id');
                $working = count(array_filter($scheduledIds, static fn (string $id): bool => !isset($off[$date][$id]) && $id !== (string) $leave['employee_id']));
                if ($need > 0 && $working < $need) {
                    $short[] = date('D M j', strtotime($date)) . ": $working working, the planner needs $need";
                }
            } elseif ($headcount > 1) {
                $wouldBeOff = count($off[$date] ?? []) + 1;
                $percent = (int) round($wouldBeOff / $headcount * 100);
                if ($percent > (float) hr_setting('leave_max_off_percent', 30)) {
                    $short[] = date('D M j', strtotime($date)) . ": $wouldBeOff of $headcount off ($percent%)";
                }
            }
        }
        if ($short) {
            $warnings[] = $name . ' would be short on ' . implode('; ', array_slice($short, 0, 3)) . (count($short) > 3 ? ' and ' . (count($short) - 3) . ' more day(s)' : '') . '.';
        }
        return array_slice($warnings, 0, 3);
    } catch (Throwable $error) {
        error_log('Leave coverage check failed: ' . $error->getMessage());
        return [];
    }
}

function hr3_num(float $value): string
{
    return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
}

function hr3n_dates_text(string $start, string $end): string
{
    return $start === $end ? hr_date($start) : hr_date($start) . ' – ' . hr_date($end);
}

/**
 * File a leave request. With $approveNow, an approver filing for someone in their scope approves it at once
 * (never their own leave). $attachment: saved path or null.
 * Returns ['ok', 'id', 'status', 'errors', 'warnings', 'days'].
 */
function hr3_leave_file(array $in, ?string $attachment, bool $approveNow = false): array
{
    $check = hr3_leave_validate($in + ['has_attachment' => $attachment !== null]);
    $result = ['ok' => false, 'id' => null, 'status' => null, 'errors' => $check['errors'], 'warnings' => $check['warnings'], 'days' => $check['days']];
    if ($check['errors']) {
        return $result;
    }
    $half = in_array($in['half_day'] ?? null, ['AM', 'PM'], true) ? $in['half_day'] : null;
    $start = (string) $in['start_date'];
    $end = $half ? $start : (string) $in['end_date'];
    hr_exec(
        "INSERT INTO leave_requests (employee_id, leave_type_id, start_date, end_date, half_day, total_days, balance_year, counted_dates, status, reason, attachment, filed_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending', ?, ?, ?)",
        [$check['employee']['employee_id'], $check['type']['leave_type_id'], $start, $end, $half, $check['days'], $check['year'],
         json_encode($check['dates']), trim((string) ($in['reason'] ?? '')), $attachment, $_SESSION['user_id'] ?? null]
    );
    $id = (int) hr_db()->insert_id;
    $result['ok'] = true;
    $result['id'] = $id;
    $result['status'] = 'Pending';
    hr_audit('leave.request.file', ['description' => 'Filed ' . $check['type']['leave_name'] . ' for ' . $check['employee']['name'] . ' (' . hr3n_dates_text($start, $end) . ', ' . hr3_num($check['days']) . ' day(s))',
        'details' => ['leave_request_id' => $id, 'employee_id' => $check['employee']['employee_id'], 'days' => $check['days']]]);
    if ($approveNow && hr3_can_decide('leave.approve', $check['employee'])) {
        $decision = hr3_leave_decide($id, 'Approved', 'Filed and approved by the approver');
        $result['status'] = $decision['ok'] ? 'Approved' : 'Pending';
        if (!$decision['ok']) {
            $result['warnings'][] = $decision['message'];
        }
    } else {
        hr3_notify_leave_requested_later($id);
    }
    return $result;
}

function hr3_notify_leave_requested_later(int $id): void
{
    if (function_exists('hr3_leave_requested')) {
        hr3_leave_requested($id);
    }
}

/**
 * Approve or reject a Pending request. Returns ['ok' => bool, 'message' => string].
 * Approving re-counts the dates (the schedule may have changed) and re-checks the balance inside a transaction.
 */
function hr3_leave_decide(int $id, string $action, string $note = ''): array
{
    if (!in_array($action, ['Approved', 'Rejected'], true)) {
        return ['ok' => false, 'message' => 'Choose approve or reject.'];
    }
    $leave = hr_one('SELECT * FROM leave_requests WHERE leave_request_id = ?', [$id]);
    $employee = $leave ? hr3_person((string) $leave['employee_id']) : null;
    if (!$leave || !$employee) {
        return ['ok' => false, 'message' => 'Leave request not found.'];
    }
    if (!hr3_can_decide('leave.approve', $employee)) {
        return ['ok' => false, 'message' => (string) $employee['employee_id'] === (string) ($_SESSION['employee_id'] ?? '')
            ? 'You cannot decide your own leave. It goes to your approver.' : 'Only the approver of this employee\'s department can decide this leave.'];
    }
    if ($leave['status'] !== 'Pending') {
        return ['ok' => false, 'message' => 'This leave request was already ' . strtolower($leave['status']) . '. Nothing was changed.'];
    }
    $note = trim($note);
    if ($action === 'Rejected' && $note === '') {
        $note = 'Not approved';
    }
    try {
        $message = hr_tx(function () use ($id, $action, $note, $leave) {
            $row = hr_one('SELECT * FROM leave_requests WHERE leave_request_id = ? FOR UPDATE', [$id]);
            if (!$row || $row['status'] !== 'Pending') {
                throw new RuntimeException('This leave request was already decided.');
            }
            $days = (float) $row['total_days'];
            $dates = $row['counted_dates'];
            if ($action === 'Approved') {
                $check = hr3_leave_validate(['employee_id' => $row['employee_id'], 'leave_type_id' => $row['leave_type_id'], 'start_date' => $row['start_date'],
                    'end_date' => $row['end_date'], 'half_day' => $row['half_day'], 'has_attachment' => !empty($row['attachment']), 'exclude_id' => $id,
                    'at_approval' => true]);
                if ($check['errors']) {
                    throw new RuntimeException($check['errors'][0]);
                }
                $days = $check['days'];
                $dates = json_encode($check['dates']);
                if ($check['type']['balance_rule'] === 'yearly') {
                    $balance = hr_one(
                        'SELECT id, total_days, used_days FROM employee_leave_balance WHERE employee_id = ? AND leave_type_id = ? AND year = ? FOR UPDATE',
                        [$row['employee_id'], $row['leave_type_id'], $check['year']]
                    );
                    if (!$balance || (float) $balance['total_days'] - (float) $balance['used_days'] < $days) {
                        throw new RuntimeException('Not enough leave balance left. Nothing was approved.');
                    }
                    hr_exec('UPDATE employee_leave_balance SET used_days = used_days + ? WHERE id = ?', [$days, $balance['id']]);
                }
            }
            hr_exec("UPDATE leave_requests SET status = ?, total_days = ?, counted_dates = ?, approved_by = ?, approved_date = NOW(), review_note = ?
                      WHERE leave_request_id = ? AND status = 'Pending'", [$action, $days, $dates, $_SESSION['employee_id'] ?? null, $note ?: null, $id]);
            return "Leave request $action.";
        });
    } catch (Throwable $error) {
        return ['ok' => false, 'message' => $error->getMessage()];
    }
    if ($action === 'Approved') {
        hr3_absences_cover($id);
        hr3_leave_timesheet_sync(['user_id' => (string) ($employee['user_id'] ?? '')]);
    }
    if (function_exists('hr3_leave_decided')) {
        hr3_leave_decided($id);
    }
    hr_audit('leave.request.' . ($action === 'Approved' ? 'approve' : 'reject'), [
        'description' => $action . ' leave of ' . $employee['name'] . ' (' . hr3n_dates_text($leave['start_date'], $leave['end_date']) . ')',
        'details' => ['leave_request_id' => $id, 'employee_id' => $leave['employee_id'], 'note' => $note],
        'before' => ['status' => 'Pending'], 'after' => ['status' => $action],
    ]);
    return ['ok' => true, 'message' => $message];
}

/**
 * Cancel a request. Pending: the employee or an approver. Approved: an approver, or the employee before it starts.
 * Approved days go back to the balance. Returns ['ok', 'message'].
 */
function hr3_leave_cancel(int $id, string $reason): array
{
    $leave = hr_one('SELECT lr.*, lt.balance_rule FROM leave_requests lr JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id WHERE lr.leave_request_id = ?', [$id]);
    $employee = $leave ? hr3_person((string) $leave['employee_id']) : null;
    if (!$leave || !$employee) {
        return ['ok' => false, 'message' => 'Leave request not found.'];
    }
    $mine = (string) $leave['employee_id'] === (string) ($_SESSION['employee_id'] ?? '');
    $approver = hr3_can_decide('leave.approve', $employee);
    $reason = trim($reason);
    if (!in_array($leave['status'], ['Pending', 'Approved'], true)) {
        return ['ok' => false, 'message' => 'This leave is already ' . strtolower($leave['status']) . '.'];
    }
    if (!$approver && !($mine && ($leave['status'] === 'Pending' || $leave['start_date'] > date('Y-m-d')))) {
        return ['ok' => false, 'message' => $mine ? 'Approved leave that has started can only be cancelled by your approver.' : 'You cannot cancel this leave.'];
    }
    if ($leave['status'] === 'Approved' && $reason === '') {
        return ['ok' => false, 'message' => 'Give a reason for cancelling approved leave.'];
    }
    $locked = hr3_first_locked(hr3_leave_dates_of($leave));
    if ($leave['status'] === 'Approved' && $locked) {
        return ['ok' => false, 'message' => 'The payroll for ' . hr_date($locked) . ' is approved: this leave can no longer be cancelled.'];
    }
    try {
        hr_tx(function () use ($id, $leave, $reason) {
            if (hr_exec("UPDATE leave_requests SET status = 'Cancelled', cancelled_by = ?, cancelled_at = NOW(), cancel_reason = ?
                          WHERE leave_request_id = ? AND status = ?", [$_SESSION['employee_id'] ?? null, $reason ?: null, $id, $leave['status']]) !== 1) {
                throw new RuntimeException('This leave was changed by someone else. Refresh and try again.');
            }
            if ($leave['status'] === 'Approved' && $leave['balance_rule'] === 'yearly') {
                hr_exec(
                    'UPDATE employee_leave_balance SET used_days = GREATEST(0, used_days - ?) WHERE employee_id = ? AND leave_type_id = ? AND year = ?',
                    [(float) $leave['total_days'], $leave['employee_id'], $leave['leave_type_id'], (int) ($leave['balance_year'] ?: substr($leave['start_date'], 0, 4))]
                );
            }
        });
    } catch (Throwable $error) {
        return ['ok' => false, 'message' => $error->getMessage()];
    }
    if ($leave['status'] === 'Approved') {
        hr3_absences_uncover($id);
        hr3_leave_timesheet_sync(['user_id' => (string) ($employee['user_id'] ?? '')]);
    }
    if (!$mine && function_exists('hr3_leave_decided')) {
        hr3_leave_decided($id);
    }
    hr_audit('leave.request.cancel', ['description' => 'Cancelled ' . strtolower($leave['status']) . ' leave of ' . $employee['name'] . ' (' . hr3n_dates_text($leave['start_date'], $leave['end_date']) . ')',
        'details' => ['leave_request_id' => $id, 'reason' => $reason, 'days_returned' => $leave['status'] === 'Approved' ? (float) $leave['total_days'] : 0],
        'before' => ['status' => $leave['status']], 'after' => ['status' => 'Cancelled']]);
    return ['ok' => true, 'message' => 'Leave cancelled' . ($leave['status'] === 'Approved' ? ' and ' . hr3_num((float) $leave['total_days']) . ' day(s) returned to the balance.' : '.')];
}

/* ======================================================================
 * Leave year
 * ==================================================================== */

/** Months of service on a date. */
function hr3_service_months(?string $hireDate, string $onDate): int
{
    if (!$hireDate) {
        return 0;
    }
    $a = new DateTimeImmutable($hireDate);
    $b = new DateTimeImmutable($onDate);
    if ($b < $a) {
        return 0;
    }
    $diff = $a->diff($b);
    return $diff->y * 12 + $diff->m;
}

/**
 * Give every active employee next year's yearly credits (max_days_per_year of each yearly type that fits their
 * gender and service on Jan 1). Rows that already exist are left alone. Returns the number of rows made.
 */
function hr3_leave_year_start(int $year): int
{
    $made = 0;
    $types = hr_all("SELECT * FROM leave_types WHERE balance_rule = 'yearly' AND max_days_per_year > 0");
    foreach (hr_all('SELECT employee_id, gender, hire_date FROM employees WHERE status IN (1, 2) AND (end_date IS NULL OR end_date >= ?)', ["$year-01-01"]) as $e) {
        foreach ($types as $type) {
            if ($type['gender'] !== 'Both' && strcasecmp((string) $type['gender'], (string) $e['gender']) !== 0) {
                continue;
            }
            $credit = hr3_service_months($e['hire_date'], "$year-01-01") >= (int) $type['min_service_months'] ? (float) $type['max_days_per_year'] : 0.0;
            $made += hr_exec(
                'INSERT IGNORE INTO employee_leave_balance (employee_id, leave_type_id, year, total_days, used_days) VALUES (?, ?, ?, ?, 0)',
                [$e['employee_id'], $type['leave_type_id'], $year, $credit]
            );
        }
    }
    hr_audit('leave.year.start', ['description' => "Started leave year $year ($made balance(s))", 'details' => ['year' => $year, 'rows' => $made]]);
    return $made;
}

/**
 * Close a leave year (from January 1 of the next year): unused days of convertible types (SIL) are converted to
 * cash (paid in the next regular payroll); other unused days carry over up to carry_over_max. Balances of the
 * closed year can no longer change. Returns ['closed', 'carried', 'converted'].
 */
function hr3_leave_year_close(int $year): array
{
    if (date('Y-m-d') < ($year + 1) . '-01-01') {
        throw new RuntimeException("Leave year $year can be closed from January 1, " . ($year + 1) . '.');
    }
    hr3_leave_year_start($year + 1);
    return hr_tx(function () use ($year) {
        $out = ['closed' => 0, 'carried' => 0.0, 'converted' => 0.0];
        foreach (hr_all("SELECT b.*, t.convertible, t.carry_over_max FROM employee_leave_balance b JOIN leave_types t ON t.leave_type_id = b.leave_type_id
                          WHERE b.year = ? AND b.closed_at IS NULL AND t.balance_rule = 'yearly' FOR UPDATE", [$year]) as $b) {
            $unused = max(0, round((float) $b['total_days'] - (float) $b['used_days'], 2));
            $convert = (int) $b['convertible'] ? $unused : 0.0;
            $carry = (int) $b['convertible'] ? 0.0 : min($unused, (float) $b['carry_over_max']);
            hr_exec('UPDATE employee_leave_balance SET converted_days = ?, closed_at = NOW() WHERE id = ?', [$convert, $b['id']]);
            if ($carry > 0) {
                hr_exec(
                    'UPDATE employee_leave_balance SET total_days = total_days + ?, carried_over = carried_over + ? WHERE employee_id = ? AND leave_type_id = ? AND year = ?',
                    [$carry, $carry, $b['employee_id'], $b['leave_type_id'], $year + 1]
                );
            }
            $out['closed']++;
            $out['carried'] += $carry;
            $out['converted'] += $convert;
        }
        hr_audit('leave.year.close', ['description' => "Closed leave year $year: {$out['carried']} day(s) carried over, {$out['converted']} day(s) converted to cash",
            'details' => ['year' => $year] + $out]);
        return $out;
    });
}
