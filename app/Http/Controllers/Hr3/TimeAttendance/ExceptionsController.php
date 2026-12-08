<?php

/**
 * HR3 Attendance exceptions (/hr3/time-attendance/exceptions.php through public/router.php, which signs the user in first). The list and
 * the check are in app/Hr3/TimeAttendance/ExceptionService.php, the rules in app/Hr3/TimeAttendance/exceptions.php; the page
 * is resources/views/hr3/time-attendance/exceptions.php. One inbox for attendance problems, compared with the schedule:
 *   Employees   see their own, file a correction / overtime / official business from it, or explain it.
 *   Managers    decide their department's items (attendance.correction.approve, department), never their own.
 *   HR          decides absences, weak face matches and absence patterns (attendance.correction.approve, all).
 * The list is checked again when the page opens (at most every 10 minutes) and by tools/cron/attendance-exceptions.php.
 */

use Atiera\Hr3\TimeAttendance\ExceptionService;

require_once APP_ROOT . '/app/Hr3/TimeAttendance/exceptions.php';
hr_require('attendance.view');

$me = hr_me();
$viewScope = hr_scope('attendance.view');
$canDecide = in_array(hr_scope('attendance.correction.approve'), ['department', 'all'], true);
$canEnterForOthers = hr_scope('attendance.correction.approve') === 'all'; // Fix: HR enters the right times
$types = hr3_exception_types();
$filters = [
    'status' => in_array(hr_get('status'), ['open', 'closed', 'all'], true) ? hr_get('status') : 'open',
    'type' => isset($types[hr_get('type')]) ? hr_get('type') : '',
    'from' => hr_date_in('from') ?? hr3_half_month(date('Y-m-d', strtotime(hr3_half_month(date('Y-m-d'))[0] . ' -1 day')))[0],
    'to' => hr_date_in('to') ?? date('Y-m-d'),
    'department' => $viewScope === 'all' ? hr_get('department') : '',
    'q' => mb_substr(hr_get('q'), 0, 60),
];
$exceptions = new ExceptionService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'recheck') {
        if (!$canDecide) {
            hr_forbidden('Only attendance approvers run the check.');
        }
        hr_flash('success', $exceptions->recheck(hr_date_in('from'), hr_date_in('to')));
    } elseif ($action === 'explain') {
        $done = hr3_exception_explain(hr_in('exception_id'), hr_in('note'));
        hr_flash($done['ok'] ? 'success' : 'danger', $done['message']);
    } elseif ($action === 'resolve') {
        $done = hr3_exception_resolve(
            hr_in('exception_id'),
            hr_in('resolution'),
            ['note' => hr_in('note'), 'leave_type_id' => (int) hr_in('leave_type_id')]
        );
        hr_flash($done['ok'] ? 'success' : 'danger', $done['message']);
    }
    hr_redirect(hr_self(array_filter($filters + ['status' => 'open'])));
}

try {
    hr3_exceptions_refresh(10);
} catch (Throwable $error) {
    error_log('Attendance exception refresh failed: ' . $error->getMessage());
}

$rows = $exceptions->rows($filters);
$open = array_filter($rows, static fn (array $r): bool => in_array($r['status'], ['Open', 'Explained'], true));
$mine = array_filter($open, static fn (array $r): bool => hr3_exception_can_decide($r));
$myOwn = array_filter($open, static fn (array $r): bool => (string) $r['employee_id'] === (string) $me['employee_id'] && $r['owner'] === 'employee');
$serious = array_filter($open, static fn (array $r): bool => $r['severity'] === 'serious');
$departments = $viewScope === 'all' ? $exceptions->departments() : [];
$leaveTypes = $canDecide ? $exceptions->leaveTypes() : [];

$statusBadge = static fn (string $status): string => '<span class="hr-badge hr-badge-'
    . (ExceptionService::STATUS_TONES[$status] ?? 'neutral') . '">' . hr_e($status) . '</span>';
$severityBadge = static fn (string $severity): string => '<span class="hr-badge hr-badge-'
    . (ExceptionService::SEVERITY_TONES[$severity] ?? 'neutral') . '">' . hr_e(ExceptionService::SEVERITY_LABELS[$severity] ?? $severity) . '</span>';
$ownerText = static fn (string $owner): string => ExceptionService::OWNER_LABELS[$owner] ?? $owner;

require APP_ROOT . '/resources/views/hr3/time-attendance/exceptions.php';
