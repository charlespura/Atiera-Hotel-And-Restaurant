<?php

/**
 * HR3 shift requests (/hr3/shift/req-shift.php), on top of the schedule rules in app/Hr3/time.php:
 *
 *   day_off      change of rest day: be off on request_date and work other_date instead (same week), on shift_id.
 *                To be absent without working another day, file leave instead.
 *   swap         swap shifts with a co-worker of the same department on request_date. The co-worker accepts
 *                first (peer_status), then the manager approves; the two schedules are exchanged.
 *   extra_shift  work shift_id on request_date (a rest day becomes rest-day work, paid with the premium).
 *   half day     retired: file half-day leave.
 *
 * Filing: an employee for themselves; an approver for someone in their department (approved at once, never their
 * own). Approving: schedule.manage for the employee's department or all, never your own, only Pending, and every
 * schedule change passes hr3_schedule_check() first (all or nothing). Requests are cancelled, never deleted.
 */
require_once dirname(__DIR__) . '/time.php';
require_once dirname(__DIR__) . '/notifications.php'; // requests and decisions notify the people involved

const HR3SR_MAX_DAYS_AHEAD = 60;

function hr3sr_status_id(string $name): ?string
{
    return hr_val('SELECT status_id FROM request_statuses WHERE status_name = ?', [$name]);
}

function hr3sr_row(string $requestId): ?array
{
    return hr_one("SELECT r.*, rt.type_name, rt.behavior_key, rs.status_name FROM employee_shift_requests r
                    LEFT JOIN request_types rt ON rt.type_id = r.request_type_id
                     LEFT JOIN request_statuses rs ON rs.status_id = r.status_id
                    WHERE r.request_id = ?", [$requestId]);
}

function hr3sr_type(string $name, ?string $behaviorKey = null): string
{
    return $behaviorKey !== null && $behaviorKey !== ''
        ? $behaviorKey
        : str_replace(' ', '_', strtolower(trim($name)));
}

/**
 * The schedule changes a request makes, as [employee_id, date, shift id | 'rest' | null], or an error string.
 */
function hr3sr_changes(array $r)
{
    $type = hr3sr_type((string) ($r['type_name'] ?? ''), isset($r['behavior_key']) ? (string) $r['behavior_key'] : null);
    $date = (string) $r['request_date'];
    switch ($type) {
        case 'extra_shift':
            if (empty($r['shift_id'])) {
                return 'Choose the shift for the extra day.';
            }
            return [[$r['employee_id'], $date, $r['shift_id']]];
        case 'day_off':
            if (empty($r['other_date']) || empty($r['shift_id'])) {
                return 'A change of rest day needs the day you will work instead and its shift. To be absent, file leave.';
            }
            if (date('oW', strtotime($date)) !== date('oW', strtotime($r['other_date']))) {
                return 'The day off and the day worked instead must be in the same week (Monday to Sunday).';
            }
            return [[$r['employee_id'], $date, 'rest'], [$r['employee_id'], (string) $r['other_date'], $r['shift_id']]];
        case 'swap':
            if (empty($r['swap_employee_id'])) {
                return 'Choose the co-worker to swap with.';
            }
            $mine = hr3_schedule_rows((string) $r['employee_id'], $date, $date)[$date] ?? null;
            $theirs = hr3_schedule_rows((string) $r['swap_employee_id'], $date, $date)[$date] ?? null;
            if (hr3_day_kind($mine) !== 'work') {
                return 'You have no shift on ' . hr_date($date) . ' to swap.';
            }
            $value = static fn (?array $row) => hr3_day_kind($row) === 'work' ? $row['shift_id'] : (hr3_day_kind($row) === 'rest' ? 'rest' : null);
            if ($value($theirs) === $mine['shift_id']) {
                return 'You both have the same shift on ' . hr_date($date) . '.';
            }
            return [[$r['employee_id'], $date, $value($theirs)], [$r['swap_employee_id'], $date, $mine['shift_id']]];
        case 'half_day':
            return 'Half day is filed as half-day leave (Leave → Request leave).';
    }
    return 'Unknown request type.';
}

/** Errors (and warnings) of applying the changes, without saving anything. */
function hr3sr_preview(array $changes): array
{
    $errors = [];
    $warnings = [];
    foreach ($changes as [$employeeId, $date, $shift]) {
        $check = hr3_schedule_check((string) $employeeId, (string) $date, $shift);
        foreach ($check['errors'] as $e) {
            $errors[] = $e;
        }
        foreach ($check['warnings'] as $w) {
            $warnings[] = $w;
        }
    }
    return [$errors, $warnings];
}

/** Apply the changes (after a clean preview). */
function hr3sr_apply(array $changes): array
{
    $warnings = [];
    foreach ($changes as [$employeeId, $date, $shift]) {
        // A swap exchanges two people on one day: the 8-hour rest check against each other's old shift is meaningless.
        $saved = hr3_schedule_save((string) $employeeId, (string) $date, $shift, true);
        $warnings = array_merge($warnings, $saved['warnings']);
        if (function_exists('hr3_schedule_changed')) {
            hr3_schedule_changed((string) $employeeId, (string) $date);
        }
    }
    return $warnings;
}

/**
 * File a request. $in: employee_id, request_type (type_name), request_date, other_date, shift_id, swap_employee_id, notes.
 * Returns ['ok', 'message', 'request_id', 'status'].
 */
function hr3sr_file(array $in): array
{
    $me = (string) ($_SESSION['employee_id'] ?? '');
    $employee = hr3_person((string) ($in['employee_id'] ?? $me));
    if (!$employee) {
        return ['ok' => false, 'message' => 'Choose an employee.'];
    }
    $own = (string) $employee['employee_id'] === $me;
    if (!$own && !hr3_can_decide('schedule.manage', $employee)) {
        return ['ok' => false, 'message' => 'You can file shift requests only for yourself or for employees in your department.'];
    }
    $typeRow = hr_one('SELECT type_id, type_name, behavior_key, is_active FROM request_types WHERE type_name = ?', [(string) ($in['request_type'] ?? '')]);
    if (!$typeRow || !(int) $typeRow['is_active']) {
        return ['ok' => false, 'message' => hr3sr_type((string) ($in['request_type'] ?? ''), $typeRow['behavior_key'] ?? null) === 'half_day' ? 'Half day is filed as half-day leave.' : 'Choose a request type.'];
    }
    $date = (string) ($in['request_date'] ?? '');
    $other = (string) ($in['other_date'] ?? '');
    $valid = static fn (string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
    if (!$valid($date) || ($other !== '' && !$valid($other))) {
        return ['ok' => false, 'message' => 'Enter valid dates.'];
    }
    $today = date('Y-m-d');
    foreach (array_filter([$date, $other]) as $d) {
        if ($d < $today) {
            return ['ok' => false, 'message' => 'Shift requests are for today or later. Past days are corrected by HR.'];
        }
        if ($d > date('Y-m-d', strtotime('+' . HR3SR_MAX_DAYS_AHEAD . ' days'))) {
            return ['ok' => false, 'message' => 'Shift requests can be filed up to ' . HR3SR_MAX_DAYS_AHEAD . ' days ahead.'];
        }
    }
    $type = hr3sr_type($typeRow['type_name'], $typeRow['behavior_key'] ?? null);
    $swap = $type === 'swap' ? hr3_person((string) ($in['swap_employee_id'] ?? '')) : null;
    if ($type === 'swap' && (!$swap || (string) $swap['employee_id'] === (string) $employee['employee_id'] || (string) $swap['department_id'] !== (string) $employee['department_id'])) {
        return ['ok' => false, 'message' => 'Swap with a co-worker of the same department.'];
    }
    if (hr_val("SELECT 1 FROM employee_shift_requests r JOIN request_statuses s ON s.status_id = r.status_id
                 WHERE r.employee_id = ? AND r.request_date = ? AND s.status_name = 'pending' LIMIT 1", [$employee['employee_id'], $date])) {
        return ['ok' => false, 'message' => 'There is already a pending shift request for ' . hr_date($date) . '.'];
    }
    $row = ['employee_id' => $employee['employee_id'], 'type_name' => $typeRow['type_name'], 'request_date' => $date, 'other_date' => $other ?: null,
        'shift_id' => ($in['shift_id'] ?? '') !== '' ? (string) $in['shift_id'] : null, 'swap_employee_id' => $swap['employee_id'] ?? null];
    $changes = hr3sr_changes($row);
    if (is_string($changes)) {
        return ['ok' => false, 'message' => $changes];
    }
    [$errors, $warnings] = hr3sr_preview($changes);
    if ($errors) {
        return ['ok' => false, 'message' => implode(' ', array_unique($errors))];
    }

    $id = bin2hex(random_bytes(16));
    hr_exec(
        "INSERT INTO employee_shift_requests (request_id, employee_id, shift_id, swap_employee_id, peer_status, request_date, other_date, request_type_id, status_id, notes, filed_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [$id, $employee['employee_id'], $row['shift_id'], $row['swap_employee_id'], $type === 'swap' ? 'Pending' : null, $date, $row['other_date'],
         $typeRow['type_id'], hr3sr_status_id('pending'), trim((string) ($in['notes'] ?? '')), $_SESSION['user_id'] ?? null]
    );
    hr_audit('shift.request.file', ['description' => 'Filed a ' . str_replace('_', ' ', $type) . ' request for ' . $employee['name'] . ' on ' . $date, 'details' => ['request_id' => $id] + $row]);

    if ($type === 'swap') {
        hr3_notify_employee(
            (string) $swap['employee_id'],
            'employee_shift_requests',
            $id,
            'Shift swap request',
            $employee['name'] . ' asks to swap shifts with you on ' . hr_date($date) . '. Accept or decline it in Shift → Request Shift.',
            ['action' => true]
        );
        return ['ok' => true, 'message' => 'Swap request sent. ' . $swap['name'] . ' accepts it first, then your manager approves it.', 'request_id' => $id, 'status' => 'pending'];
    }
    if (!$own) {
        $decision = hr3sr_decide($id, true, 'Filed by the approver');
        return ['ok' => $decision['ok'], 'message' => $decision['ok'] ? 'Request filed and approved. ' . implode(' ', $decision['warnings'] ?? []) : $decision['message'],
            'request_id' => $id, 'status' => $decision['ok'] ? 'approved' : 'pending'];
    }
    if (function_exists('hr3_notify_shift_request_submitted')) {
        hr3_notify_shift_request_submitted($id);
    }
    return ['ok' => true, 'message' => 'Shift request sent to your manager.' . ($warnings ? ' Note: ' . implode(' ', array_unique($warnings)) : ''), 'request_id' => $id, 'status' => 'pending'];
}

/** The co-worker accepts or declines a swap. */
function hr3sr_peer(string $requestId, bool $accept): array
{
    $r = hr3sr_row($requestId);
    if (!$r || hr3sr_type((string) $r['type_name'], $r['behavior_key'] ?? null) !== 'swap' || (string) $r['swap_employee_id'] !== (string) ($_SESSION['employee_id'] ?? '')) {
        return ['ok' => false, 'message' => 'Swap request not found.'];
    }
    if ($r['status_name'] !== 'pending' || $r['peer_status'] !== 'Pending') {
        return ['ok' => false, 'message' => 'This swap was already answered.'];
    }
    hr_exec(
        "UPDATE employee_shift_requests SET peer_status = ?, peer_at = NOW()" . ($accept ? '' : ', status_id = ?') . " WHERE request_id = ? AND peer_status = 'Pending'",
        $accept ? ['Accepted', $requestId] : ['Declined', hr3sr_status_id('rejected'), $requestId]
    );
    $peer = hr3_person((string) $r['swap_employee_id']);
    hr3_notify_employee(
        (string) $r['employee_id'],
        'employee_shift_requests',
        $requestId,
        $accept ? 'Swap accepted' : 'Swap declined',
        ($peer['name'] ?? 'Your co-worker') . ($accept ? ' accepted' : ' declined') . ' the shift swap on ' . hr_date((string) $r['request_date']) . '.' . ($accept ? ' It now waits for your manager.' : '')
    );
    if ($accept && function_exists('hr3_notify_shift_request_submitted')) {
        hr3_notify_shift_request_submitted($requestId);
    }
    return ['ok' => true, 'message' => $accept ? 'Swap accepted. It now waits for the manager.' : 'Swap declined.'];
}

/** Approve (apply to the schedule) or reject a Pending request. */
function hr3sr_decide(string $requestId, bool $approve, string $note = ''): array
{
    $r = hr3sr_row($requestId);
    $employee = $r ? hr3_person((string) $r['employee_id']) : null;
    if (!$r || !$employee) {
        return ['ok' => false, 'message' => 'Request not found.'];
    }
    if (!hr3_can_decide('schedule.manage', $employee)) {
        return ['ok' => false, 'message' => (string) $employee['employee_id'] === (string) ($_SESSION['employee_id'] ?? '')
            ? 'You cannot approve your own shift request.' : 'Only the manager of this employee\'s department can decide this request.'];
    }
    if ($r['status_name'] !== 'pending') {
        return ['ok' => false, 'message' => 'This request was already ' . $r['status_name'] . '.'];
    }
    $warnings = [];
    if ($approve) {
        if (hr3sr_type((string) $r['type_name'], $r['behavior_key'] ?? null) === 'swap' && $r['peer_status'] !== 'Accepted') {
            return ['ok' => false, 'message' => 'The co-worker has not accepted the swap yet.'];
        }
        $changes = hr3sr_changes($r);
        if (is_string($changes)) {
            return ['ok' => false, 'message' => $changes];
        }
        [$errors] = hr3sr_preview($changes);
        if ($errors) {
            return ['ok' => false, 'message' => 'Cannot apply it: ' . implode(' ', array_unique($errors))];
        }
    }
    if (hr_exec("UPDATE employee_shift_requests SET status_id = ?, approver_id = ?, approved_at = NOW(), review_note = ?
                  WHERE request_id = ? AND status_id = ?", [hr3sr_status_id($approve ? 'approved' : 'rejected'), $_SESSION['employee_id'] ?? null,
                  trim($note) ?: null, $requestId, $r['status_id']]) !== 1) {
        return ['ok' => false, 'message' => 'This request was changed by someone else.'];
    }
    if ($approve) {
        $warnings = hr3sr_apply($changes);
    }
    if (function_exists('hr3_notify_shift_request_decided')) {
        hr3_notify_shift_request_decided($requestId, $approve);
    }
    hr_audit('shift.request.' . ($approve ? 'approve' : 'reject'), ['description' => ($approve ? 'Approved' : 'Rejected') . ' ' . str_replace('_', ' ', hr3sr_type((string) $r['type_name'], $r['behavior_key'] ?? null))
        . ' request of ' . $employee['name'] . ' for ' . $r['request_date'], 'details' => ['request_id' => $requestId, 'note' => $note, 'warnings' => $warnings],
        'before' => ['status' => 'pending'], 'after' => ['status' => $approve ? 'approved' : 'rejected']]);
    return ['ok' => true, 'message' => 'Request ' . ($approve ? 'approved and applied to the schedule.' : 'rejected.'), 'warnings' => $warnings];
}

/** Cancel a Pending request: the employee, or an approver in scope. Nothing is deleted. */
function hr3sr_cancel(string $requestId): array
{
    $r = hr3sr_row($requestId);
    $employee = $r ? hr3_person((string) $r['employee_id']) : null;
    if (!$r || !$employee) {
        return ['ok' => false, 'message' => 'Request not found.'];
    }
    $own = (string) $r['employee_id'] === (string) ($_SESSION['employee_id'] ?? '');
    if (!$own && !hr3_can_decide('schedule.manage', $employee)) {
        return ['ok' => false, 'message' => 'You cannot cancel this request.'];
    }
    if ($r['status_name'] !== 'pending') {
        return ['ok' => false, 'message' => 'Only pending requests can be cancelled (approved ones changed the schedule: change the schedule instead).'];
    }
    hr_exec('UPDATE employee_shift_requests SET status_id = ? WHERE request_id = ? AND status_id = ?', [hr3sr_status_id('cancelled'), $requestId, $r['status_id']]);
    hr_audit('shift.request.cancel', ['description' => 'Cancelled shift request for ' . $r['request_date'], 'details' => ['request_id' => $requestId]]);
    return ['ok' => true, 'message' => 'Request cancelled.'];
}
