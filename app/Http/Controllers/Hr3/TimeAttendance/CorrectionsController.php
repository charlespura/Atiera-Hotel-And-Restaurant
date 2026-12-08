<?php

/**
 * HR3 Attendance corrections (/hr3/time-attendance/corrections.php through public/router.php, which signs the user in first). The lists
 * are in app/Hr3/TimeAttendance/CorrectionService.php; the page is resources/views/hr3/time-attendance/corrections.php.
 * Every change to a recorded clock time goes through here, with the rules in
 * app/Hr3/TimeAttendance/exceptions.php (hr3_correction_file / _approve / _reject).
 *   File a correction     the employee picks one of their scheduled days in the open cut-off (up to
 *                         attendance_correction_days back), the right times and a reason; it waits (Pending) for the
 *                         approver and shows in My Approvals.
 *   Waiting               approvers (attendance.correction.approve, department or all; never their own) approve, or
 *                         reject with a note.
 *   File for an employee  HR (attendance.correction.approve, all) enters a correction for someone else (never
 *                         themselves): approved at once,
 *                         the employee is told. It replaces the old manual form of the Attendance log.
 *   History               every correction in the approver's scope, with the times before and after.
 * The day picker fills from correction-days.php. Exceptions and Absences link here with ?for=1&employee=&date=&exception=.
 */

use Atiera\Hr3\TimeAttendance\CorrectionService;

require_once APP_ROOT . '/app/Hr3/TimeAttendance/exceptions.php';
hr_require_any('attendance.correction.request', 'attendance.correction.approve');

$me = hr_me();
$canFile = hr_can('attendance.correction.request') && !empty($me['employee_id']);
$canApprove = in_array(hr_scope('attendance.correction.approve'), ['department', 'all'], true);
$canEnterForOthers = hr_scope('attendance.correction.approve') === 'all'; // HR: File for an employee
$days = (int) hr_setting('attendance_correction_days', 7);
$corrections = new CorrectionService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = [];
    if ($action === 'file') {
        $forOther = hr_in('employee_id') !== '';
        if ($forOther ? !$canEnterForOthers : !$canFile) {
            hr_forbidden();
        }
        $done = hr3_correction_file(['employee_id' => hr_in('employee_id'), 'work_date' => hr_in('work_date'), 'clock_in' => hr_in('clock_in'),
            'clock_out' => hr_in('clock_out'), 'reason_type' => hr_in('reason_type'), 'reason' => hr_in('reason'), 'exception_id' => hr_in('exception_id')]);
        if (!$done['ok']) { // back to the same form
            $back = array_filter(['for' => $forOther ? '1' : '', 'employee' => hr_in('employee_id'), 'date' => hr_in('work_date'), 'exception' => hr_in('exception_id')]);
        }
    } elseif ($action === 'cancel') {
        $done = hr3_correction_cancel(hr_in('correction_id'));
    } elseif ($action === 'approve') {
        $done = hr3_correction_approve(hr_in('correction_id'));
    } elseif ($action === 'reject') {
        $done = hr3_correction_reject(hr_in('correction_id'), hr_in('review_note'));
    } else {
        $done = ['ok' => false, 'message' => 'Choose an action.'];
    }
    hr_flash($done['ok'] ? 'success' : 'danger', $done['message']);
    hr_redirect(hr_self($back));
}

// ---- The form: your own, or (approvers) for an employee ----
$mode = $canEnterForOthers && (hr_get('for') === '1' || !$canFile) ? 'for' : ($canFile ? 'mine' : null);
$employees = [];
$formEmployee = '';
if ($mode === 'for') {
    $employees = $corrections->employeesFor((string) ($me['employee_id'] ?? ''));
    $formEmployee = isset($employees[hr_get('employee')]) ? hr_get('employee') : '';
}
$formDays = match (true) {
    $mode === 'mine' => hr3_correction_days((string) $me['employee_id'], false),
    $mode === 'for' && $formEmployee !== '' => hr3_correction_days($formEmployee, true),
    default => [],
};
$formDate = hr_date_in('date');
$chosen = CorrectionService::chosenDay($formDays, $formDate);
$formException = hr_get('exception');

// ---- Lists ----
$mine = $canFile ? $corrections->mine($me['employee_id']) : [];
$queue = [];
$history = [];
$historyFilters = ['q' => mb_substr(hr_get('q'), 0, 60), 'from' => hr_date_in('from') ?? date('Y-m-d', strtotime('-60 days')), 'to' => hr_date_in('to') ?? date('Y-m-d'),
    'status' => in_array(hr_get('status'), CorrectionService::STATUSES, true) ? hr_get('status') : '',
    'source' => in_array(hr_get('source'), CorrectionService::SOURCES, true) ? hr_get('source') : ''];
if ($canApprove) {
    $queue = $corrections->queue((string) ($me['employee_id'] ?? ''), (string) ($me['user_id'] ?? ''));
    $history = $corrections->history($historyFilters);
}
$when = static fn (?string $value): string => $value ? date('M j, g:i A', strtotime($value)) : '—';
$time = static fn (?string $value): string => $value ? date('g:i A', strtotime($value)) : '—';
$reasonText = static fn (array $c): string => ($c['reason_type'] ? hr3_correction_reason_label($c['reason_type']) . ($c['reason'] !== hr3_correction_reason_label($c['reason_type']) ? ': ' . $c['reason'] : '') : $c['reason']);
$dayOptions = static function (array $list, ?array $chosen): string {
    $html = '';
    foreach ($list as $day) {
        $html .= '<option value="' . hr_e($day['date']) . '"' . ($chosen && $chosen['date'] === $day['date'] ? ' selected' : '') . ($day['pending'] ? ' disabled' : '')
            . ' data-in="' . hr_e($day['in']) . '" data-out="' . hr_e($day['out']) . '" data-shift="' . hr_e($day['shift']) . '"'
            . ' data-recorded="' . hr_e($day['recorded']) . '">'
            . hr_e($day['label'] . ($day['pending'] ? ' (correction pending)' : '')) . '</option>';
    }
    return $html;
};

require APP_ROOT . '/resources/views/hr3/time-attendance/corrections.php';
