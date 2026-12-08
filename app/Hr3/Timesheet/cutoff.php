<?php

/**
 * HR3 timesheet cut-off (docs/hr3-processes.md, "Cut-off and hand-off to payroll"). The 15-day periods are
 * 1–15 and 16 to the end of the month, the same as payroll.
 *
 *   Checklist   what must be decided before payroll can trust the period: open attendance exceptions (not "info"),
 *               pending attendance corrections, leave, overtime, official business and shift requests, and
 *               timesheets not yet approved. Staff with no schedule at all are listed as a warning.
 *               Managers see their department's list so they can clear it; HR sees everyone.
 *   Close       HR (timesheet.approve for everyone) closes the period once it has ended. Open items need an
 *               override reason; pending timesheets are then not paid. A closed period is final for HR3:
 *               attendance, schedules, leave, absences and requests on its dates no longer change (hr3_locked()),
 *               and payroll is told it can compute.
 *   Reopen      HR can reopen it with a reason until the payroll for those dates is approved.
 */
require_once dirname(__DIR__) . '/time.php';
require_once dirname(__DIR__) . '/TimeAttendance/exceptions.php';

/** The period of $date and the $count periods before it: [[start, end], ...], newest first. */
function hr3_cutoff_periods(int $count = 6, ?string $date = null): array
{
    $periods = [];
    $date = $date ?? date('Y-m-d');
    for ($i = 0; $i < $count; $i++) {
        $period = hr3_half_month($date);
        $periods[] = $period;
        $date = date('Y-m-d', strtotime($period[0] . ' -1 day'));
    }
    return $periods;
}

function hr3_cutoff_get(string $start, string $end): ?array
{
    return hr_one('SELECT c.*, u.username AS closed_by_name, r.username AS reopened_by_name FROM timesheet_cutoffs c
                     LEFT JOIN users u ON u.user_id = c.closed_by LEFT JOIN users r ON r.user_id = c.reopened_by
                    WHERE c.period_start = ? AND c.period_end = ?', [$start, $end]);
}

/**
 * The checklist of a period, for one department or everyone ($departmentId null).
 * Returns [key => ['label', 'count', 'blocking' => bool, 'link', 'hint']].
 */
function hr3_cutoff_checklist(string $start, string $end, ?string $departmentId = null): array
{
    $dept = $departmentId !== null ? ' AND e.department_id = ?' : '';
    $args = static fn (array $params): array => $departmentId !== null ? [...$params, $departmentId] : $params;
    $count = static function (string $sql, array $params) use ($dept, $args): int {
        try {
            return (int) hr_val($sql . $dept, $args($params));
        } catch (Throwable $error) {
            return 0; // module not installed on this database
        }
    };
    $items = [
        'exceptions' => ['Attendance exceptions to decide', $count("SELECT COUNT(*) FROM attendance_exceptions x JOIN employees e ON e.employee_id = x.employee_id
                          WHERE x.work_date BETWEEN ? AND ? AND x.status IN ('Open', 'Explained') AND x.severity <> 'info'", [$start, $end]), true,
            '/hr3/time-attendance/exceptions.php', 'Missing clock-outs, absences, overtime not approved…'],
        'corrections' => ['Attendance corrections waiting', $count("SELECT COUNT(*) FROM attendance_corrections c JOIN employees e ON e.employee_id = c.employee_id
                          WHERE c.work_date BETWEEN ? AND ? AND c.status = 'Pending'", [$start, $end]), true, '/hr3/time-attendance/corrections.php', ''],
        'leave' => ['Leave requests waiting', $count("SELECT COUNT(*) FROM leave_requests l JOIN employees e ON e.employee_id = l.employee_id
                          WHERE l.status = 'Pending' AND l.start_date <= ? AND l.end_date >= ?", [$end, $start]), true, '/hr3/leave/assign-leave.php', ''],
        'overtime' => ['Overtime requests waiting', $count("SELECT COUNT(*) FROM overtime_requests o JOIN employees e ON e.employee_id = o.employee_id
                          WHERE o.status = 'Pending' AND o.work_date BETWEEN ? AND ?", [$start, $end]), true, '/hr3/overtime/requests.php', ''],
        'ob' => ['Official business waiting', $count("SELECT COUNT(*) FROM ob_requests o JOIN employees e ON e.employee_id = o.employee_id
                          WHERE o.status = 'Pending' AND o.work_date BETWEEN ? AND ?", [$start, $end]), true, '/hr3/overtime/official-business.php', ''],
        'shift_requests' => ['Shift requests waiting', $count("SELECT COUNT(*) FROM employee_shift_requests r JOIN employees e ON e.employee_id = r.employee_id
                          JOIN request_statuses s ON s.status_id = r.status_id WHERE s.status_name = 'pending' AND r.request_date BETWEEN ? AND ?", [$start, $end]), true,
            '/hr3/shift/req-shift.php', ''],
        'timesheets' => ['Timesheets not approved', $count("SELECT COUNT(*) FROM timesheet t JOIN employees e ON e.user_id = t.user_id
                          WHERE t.status = 'Pending' AND t.period_start BETWEEN ? AND ?", [$start, $end]), true, '/hr3/timesheet/timesheet15day.php',
            'Pending timesheets are not paid.'],
        'no_schedule' => ['Active staff with no schedule in the period', $count(
            "SELECT COUNT(*) FROM employees e WHERE e.status IN (1, 2)
                          AND (e.hire_date IS NULL OR e.hire_date <= ?) AND NOT EXISTS (SELECT 1 FROM employee_schedules es WHERE es.employee_id = e.employee_id AND es.work_date BETWEEN ? AND ?)",
            [$end, $start, $end]
        ), false, '/hr3/shift/no-shift.php', 'Payroll pays them the monthly salary and asks the approver to confirm.'],
        'info' => ['Small items (left a few minutes early)', $count("SELECT COUNT(*) FROM attendance_exceptions x JOIN employees e ON e.employee_id = x.employee_id
                          WHERE x.work_date BETWEEN ? AND ? AND x.status IN ('Open', 'Explained') AND x.severity = 'info'", [$start, $end]), false,
            '/hr3/time-attendance/exceptions.php', 'For information: they do not stop the cut-off.'],
    ];
    $out = [];
    foreach ($items as $key => [$label, $n, $blocking, $link, $hint]) {
        $out[$key] = ['label' => $label, 'count' => $n, 'blocking' => $blocking, 'link' => $link, 'hint' => $hint];
    }
    return $out;
}

/** Items that stop the cut-off. */
function hr3_cutoff_blocking(array $checklist): int
{
    return array_sum(array_map(static fn (array $item): int => $item['blocking'] ? $item['count'] : 0, $checklist));
}

/** Bring the period up to date: absences, timesheets and attendance exceptions. */
function hr3_cutoff_refresh(string $start, string $end): void
{
    $to = min($end, date('Y-m-d'));
    if ($to < $start) {
        return;
    }
    hr3_detect_absences($start, $to);
    hr3_timesheet_sync(['from' => $start, 'to' => $to]);
    hr3_exceptions_scan($start, $to);
}

/** Close a period (HR). $override: the reason when items are still open. Returns ['ok', 'message']. */
function hr3_cutoff_close(string $start, string $end, string $override = ''): array
{
    if (hr_scope('timesheet.approve') !== 'all') {
        return ['ok' => false, 'message' => 'Only HR closes the cut-off.'];
    }
    if (hr3_half_month($start) !== [$start, $end]) {
        return ['ok' => false, 'message' => 'Choose a cut-off period.'];
    }
    if ($end >= date('Y-m-d')) {
        return ['ok' => false, 'message' => 'The period is not over yet. It can be closed from ' . hr_date(date('Y-m-d', strtotime("$end +1 day"))) . '.'];
    }
    $existing = hr3_cutoff_get($start, $end);
    if ($existing && $existing['status'] === 'Closed') {
        return ['ok' => false, 'message' => 'This cut-off is already closed.'];
    }
    hr3_cutoff_refresh($start, $end);
    $checklist = hr3_cutoff_checklist($start, $end);
    $blocking = hr3_cutoff_blocking($checklist);
    $override = mb_substr(trim($override), 0, 500);
    if ($blocking > 0 && $override === '') {
        return ['ok' => false, 'message' => "$blocking item(s) are still open. Decide them, or give the reason to close anyway."];
    }
    $snapshot = json_encode(array_map(static fn (array $item): int => $item['count'], $checklist));
    $by = $_SESSION['user_id'] ?? null;
    if ($existing) {
        hr_exec(
            "UPDATE timesheet_cutoffs SET status = 'Closed', closed_by = ?, closed_at = NOW(), override_reason = ?, checklist = ? WHERE cutoff_id = ?",
            [$by, $override ?: null, $snapshot, $existing['cutoff_id']]
        );
        $id = $existing['cutoff_id'];
    } else {
        $id = hr_uuid();
        hr_exec(
            "INSERT INTO timesheet_cutoffs (cutoff_id, period_start, period_end, status, closed_by, closed_at, override_reason, checklist) VALUES (?, ?, ?, 'Closed', ?, NOW(), ?, ?)",
            [$id, $start, $end, $by, $override ?: null, $snapshot]
        );
    }
    $GLOBALS['hr3_lock_cache_reset'] = true;
    $label = hr3_period_label($start, $end);
    hr_audit(
        'timesheet.cutoff.close',
        ['period_start' => $start, 'period_end' => $end, 'open_items' => $blocking, 'override' => $override],
        null,
        ['description' => "Closed the HR3 cut-off $label" . ($override !== '' ? " with $blocking open item(s)" : '')]
    );
    hr_notify_permission(
        'payroll.run',
        null,
        'timesheet_cutoffs',
        $id,
        "HR3 cut-off $label closed",
        "HR closed the attendance cut-off for $label. Payroll can be computed from the approved timesheets."
            . ($blocking > 0 ? " Closed with $blocking open item(s): " . $override : ''),
        ['action' => false]
    );
    return ['ok' => true, 'message' => "Cut-off $label closed. Its HR3 records are now final and payroll was told."];
}

/** Reopen a closed period (HR), until its payroll is approved. Returns ['ok', 'message']. */
function hr3_cutoff_reopen(string $start, string $end, string $reason): array
{
    $existing = hr3_cutoff_get($start, $end);
    $reason = mb_substr(trim($reason), 0, 500);
    if (hr_scope('timesheet.approve') !== 'all') {
        return ['ok' => false, 'message' => 'Only HR reopens the cut-off.'];
    }
    if (!$existing || $existing['status'] !== 'Closed') {
        return ['ok' => false, 'message' => 'This cut-off is not closed.'];
    }
    if ($reason === '') {
        return ['ok' => false, 'message' => 'Give the reason for reopening.'];
    }
    if (hr_val("SELECT 1 FROM payroll_periods WHERE run_type = 'Regular' AND status IN ('Approved', 'Released') AND start_date <= ? AND end_date >= ? LIMIT 1", [$end, $start])) {
        return ['ok' => false, 'message' => 'The payroll for these dates is already approved. Correct it with an adjustment in the next payroll.'];
    }
    hr_exec(
        "UPDATE timesheet_cutoffs SET status = 'Reopened', reopened_by = ?, reopened_at = NOW(), reopen_reason = ? WHERE cutoff_id = ?",
        [$_SESSION['user_id'] ?? null, $reason, $existing['cutoff_id']]
    );
    $GLOBALS['hr3_lock_cache_reset'] = true;
    $label = hr3_period_label($start, $end);
    hr_audit('timesheet.cutoff.reopen', ['period_start' => $start, 'period_end' => $end, 'reason' => $reason], null, ['description' => "Reopened the HR3 cut-off $label"]);
    hr_notify_permission(
        'payroll.run',
        null,
        'timesheet_cutoffs',
        $existing['cutoff_id'],
        "HR3 cut-off $label reopened",
        "HR reopened the attendance cut-off for $label: $reason. Wait until it is closed again before computing payroll.",
        ['action' => false]
    );
    return ['ok' => true, 'message' => "Cut-off $label reopened. HR3 records of those dates can change again."];
}

/** One line for payroll about the cut-offs covering a payroll period: [tone, text]. */
function hr3_cutoff_payroll_status(string $start, string $end): array
{
    $closed = [];
    $open = [];
    if ($end < $start) {
        return ['warning', 'The payroll date range is invalid.'];
    }
    $cursor = new DateTimeImmutable($start, new DateTimeZone('Asia/Manila'));
    $last = new DateTimeImmutable($end, new DateTimeZone('Asia/Manila'));
    while ($cursor <= $last) {
        [$s, $e] = hr3_half_month($cursor->format('Y-m-d'));
        $row = hr3_cutoff_get($s, $e);
        if ($row && $row['status'] === 'Closed') {
            $closed[] = hr3_period_label($s, $e) . ' (closed ' . hr_date((string) $row['closed_at'], 'M j') . ($row['override_reason'] ? ', with open items' : '') . ')';
        } else {
            $open[] = hr3_period_label($s, $e);
        }
        $cursor = new DateTimeImmutable($e, new DateTimeZone('Asia/Manila'));
        $cursor = $cursor->modify('+1 day');
    }
    if (!$open) {
        return ['success', 'HR3 cut-off closed for ' . implode(' and ', $closed) . ': attendance, leave and overtime are final.'];
    }
    return ['warning', 'HR3 has not closed the cut-off for ' . implode(' and ', $open) . ' yet: attendance, leave and overtime may still change. Compute again after HR closes it.'];
}
