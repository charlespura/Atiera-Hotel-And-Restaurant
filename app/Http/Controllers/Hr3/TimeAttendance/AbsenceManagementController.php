<?php

/**
 * HR3 Absences (/hr3/time-attendance/absence-management.php through public/router.php, which signs the user in first). The rules are in
 * app/Hr3/TimeAttendance/AbsenceService.php; the page is resources/views/hr3/time-attendance/absence-management.php.
 * attendance.view; all departments, managers their own department: the absences found by the detection
 * (hr3_detect_absences(), also run hourly by cronjob-absence.php) and the ones HR records by hand.
 *   attendance.correction.approve (all): decide an absence (hr3_absence_decide(): unexcused, excused or covered by
 *     leave; deducted or final ones are kept) and record one by hand (only a scheduled shift with no clock-in).
 *   attendance.correction.approve (department or all): run the detection for a date range (at most 92 days).
 *   Fix: they worked after all; opens Corrections → File for an employee with the day filled in.
 * ?decide=ID opens the decision form, ?new=1 the manual absence form.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr3\TimeAttendance\AbsenceService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/fin/fin.php'; // erp_stat()
require_once APP_ROOT . '/app/Support/hr3/exceptions.php'; // hr3_absence_decide()
require_once APP_ROOT . '/app/Support/hr3/time.php'; // hr3_detect_absences(), hr3_locked()

$accessScope = hr_view_scope('attendance.view'); // 'all', 'department' or 'own'
$userDepartmentId = (string) ($_SESSION['department_id'] ?? '');
// Changing absences (decisions, manual absences) needs attendance.correction.approve for all departments.
$canManageAbsences = hr_scope('attendance.correction.approve') === 'all';
$canDetect = in_array(hr_scope('attendance.correction.approve'), ['department', 'all'], true);
$absenceService = new AbsenceService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = array_intersect_key($_GET, array_flip(AbsenceService::FILTERS));

    /* Decide an absence: one rule for this page and Attendance → Exceptions (hr3_absence_decide() in
       app/Support/hr3/exceptions.php): unexcused (deducted in the next payroll), excused (no deduction, with a reason)
       or covered by leave (a leave request is filed and approved, so the balance is used). Absences already deducted,
       or on dates whose cut-off or payroll is closed, are final. The amount is worked out by payroll. */
    if ($action === 'decide') {
        if (!$canManageAbsences) {
            hr_forbidden();
        }
        $result = hr3_absence_decide(hr_in('absence_id'), hr_in('decision'), hr_in('reason'), (int) hr_in('leave_type_id'));
        hr_flash($result['ok'] ? 'success' : 'danger', $result['message']);
        hr_redirect(hr_self($result['ok'] ? $back : $back + ['decide' => hr_in('absence_id')]));
    }

    /* Manual absence: only on a scheduled shift with no clock-in (the detection does the same every day). */
    if ($action === 'create') {
        if (!$canManageAbsences) {
            hr_forbidden();
        }
        $ok = false;
        try {
            $absenceService->record(hr_in('employee_id'), (string) hr_date_in('absence_date'), hr_in('reason') ?: 'Recorded by HR', $_SESSION['user_id'] ?? null);
            hr_flash('success', 'Absence recorded (unexcused until it is excused or covered by leave).');
            $ok = true;
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
        }
        hr_redirect(hr_self($ok ? $back : $back + ['new' => 1]));
    }

    /* Absence detection for a date range: the same rule and limits as cronjob-absence.php from the browser. */
    if ($action === 'detect') {
        if (!$canDetect) {
            hr_forbidden();
        }
        [$type, $message] = $absenceService->detect(hr_date_in('start_date'), hr_date_in('end_date'));
        hr_flash($type, $message);
        hr_redirect(hr_self($back));
    }
    hr_redirect(hr_self($back));
}

/* ---------------- Filters ---------------- */
$search = hr_get('employee_id');
$query = [];
foreach (AbsenceService::FILTERS as $key) {
    $query[$key] = hr_get($key);
}
$absences = $absenceService->list($query, $accessScope, $userDepartmentId);

/* Today at a glance */
$todayDate = date('Y-m-d');
$today = $absenceService->today($todayDate);
$employeeCount = $today['employees'];
$scheduledToday = $today['scheduled'];
$attendanceToday = $today['attendance'];
$hoursMinutes = $today['minutes'];

$deciding = null;
if ($canManageAbsences && hr_get('decide') !== '') {
    $deciding = $absenceService->forDecision($absences, hr_get('decide'));
}
$creating = $canManageAbsences && hr_get('new') !== '';
$employeeMap = $creating ? $absenceService->employeeOptions() : [];
$leaveTypes = $deciding ? $absenceService->leaveTypes() : [];
$filters = array_intersect_key($_GET, array_flip(AbsenceService::FILTERS));
$statuses = AbsenceService::STATUSES;
$types = AbsenceService::TYPES;
$typeTone = AbsenceService::TYPE_TONES;
$showAside = $deciding || $creating || $canDetect || $canManageAbsences;

require APP_ROOT . '/resources/views/hr3/time-attendance/absence-management.php';
