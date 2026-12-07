<?php

/**
 * HR3 Attendance log (/hr3/time-attendance/time.php through public/router.php, which signs the user in first; attendance.view). The rules
 * are in app/Hr3/TimeAttendance/AttendanceLogService.php; the page is resources/views/hr3/time-attendance/time.php.
 *   Department or all scope: attendance insights and predictions (cached 10 minutes), live presence by department,
 *     today's figures and the attendance records of a date range (server-side table, default the last 31 days).
 *     Clock times are fixed in Corrections (corrections.php, hr3_correction_file()), not here.
 *   Own scope: my insights, today's status, my attendance and the break in / break out buttons.
 */

use Atiera\Hr3\TimeAttendance\AttendanceLogService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/fin/fin.php'; // erp_stat()
require_once APP_ROOT . '/config/heartbeat.php';
updateModuleHeartbeat('Time & Attendance');

// Clock-in / clock-out photos are private files (app/Support/hr3/files.php), shown through include/hr3-file.php.
require_once APP_ROOT . '/app/Support/hr3/files.php';
require_once APP_ROOT . '/app/Support/hr3/time.php';
require_once APP_ROOT . '/app/Support/hr3/attendance-insights.php'; // insights, predictions, presence, formatHoursWorked()

date_default_timezone_set('Asia/Manila');

$accessScope = hr_view_scope('attendance.view'); // 'all', 'department' or 'own'
$employeeId = (string) ($_SESSION['employee_id'] ?? '');
$canEnter = hr_scope('attendance.correction.approve') === 'all'; // HR fixes times in Corrections → File for an employee
$listFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['from'] ?? '')) ? $_GET['from'] : date('Y-m-d', strtotime('-31 days'));
$listTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['to'] ?? '')) ? $_GET['to'] : date('Y-m-d');
$attendanceLog = new AttendanceLogService();

if (hr_is_post()) {
    hr_csrf_check();

    // Break in / break out on my open attendance, inside the shift hours, when the shift allows a break.
    if ($accessScope === 'own' && in_array(hr_in('action'), ['break_in', 'break_out'], true)) {
        $result = $attendanceLog->takeBreak($employeeId, hr_in('action'));
        if ($result) {
            hr_flash($result[0], $result[1]);
        }
        hr_redirect(hr_self());
    }
    hr_redirect(hr_self());
}

/* Rows for the attendance records table: server-side DataTables (app/Support/system/datatables.php), one page at a time
   within the chosen dates. Same scope as the table: everyone, or the manager's own department. */
require_once APP_ROOT . '/app/Support/system/datatables.php';
$attendanceFilter = (string) ($_GET['filter'] ?? 'all');
if (!in_array($attendanceFilter, AttendanceLogService::FILTERS, true)) {
    $attendanceFilter = 'all';
}
if (hr_dt_requested()) {
    $dtScope = hr_view_scope('attendance.view');
    if ($dtScope === 'own') {
        http_response_code(403);
        hr_dt_send(['error' => 'You can only see your own attendance.']);
    }
    hr_dt_send($attendanceLog->table($listFrom, $listTo, $attendanceFilter, $dtScope, $employeeId));
}

$tone = static fn (string $type): string => ['warning' => 'hr-badge-warning', 'success' => 'hr-badge-success', 'danger' => 'hr-badge-danger'][$type] ?? 'hr-badge-info';
$riskTone = static fn ($confidence): string => (int) $confidence > 70 ? 'hr-badge-danger' : ((int) $confidence > 50 ? 'hr-badge-warning' : 'hr-badge-success');

if ($accessScope !== 'own') {
    // Managers see their department.
    $userDeptId = $accessScope === 'department' && $employeeId !== '' ? $attendanceLog->departmentOf($employeeId) : null;
    $heatmap_data = getRealTimeHeatmap();
    $insights = attendance_insights_cached('insights', [null, $userDeptId], fn () => getAIAttendanceInsights(null, $userDeptId));
    $predictions = attendance_insights_cached('predictions', [], fn () => getAIPredictions());

    $inDept = $accessScope === 'department' && !empty($userDeptId);
    $today = date('Y-m-d');
    $figures = $attendanceLog->today($inDept ? (string) $userDeptId : null);
    $empCount = $figures['employees'];
    $totalSched = $figures['scheduled'];
    $totalAtt = $figures['attendance'];
    $totalHours = $figures['hours'];
} else {
    if ($employeeId === '') {
        header('Location: ' . app_url('/index.php'));
        exit;
    }
    $personalInsights = attendance_insights_cached('insights', [$employeeId], fn () => getAIAttendanceInsights($employeeId));
    $personalPredictions = attendance_insights_cached('predictions', [$employeeId], fn () => getAIPredictions($employeeId));
    $myAttendance = $attendanceLog->mine($employeeId);
    $latest = $attendanceLog->latest($employeeId);
    // Hours worked so far on the latest attendance, less the break.
    $worked = AttendanceLogService::workedSeconds($latest);
}

require APP_ROOT . '/resources/views/hr3/time-attendance/time.php';
