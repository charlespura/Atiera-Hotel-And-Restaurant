<?php

/**
 * HR3 Timesheets (/hr3/timesheet/timesheet.php through public/router.php, which signs the user in first). The list and decisions are in
 * app/Hr3/Timesheet/TimesheetService.php, the downloads in app/Hr3/Timesheet/TimesheetExportService.php; the page is
 * resources/views/hr3/timesheet/timesheet.php.
 * One timesheet per worked (or leave) day, made from attendance and approved leave by the shared HR3 rules
 * (hr3_timesheet_sync(), app/Support/hr3/time.php). Everyone sees their own; timesheet.approve
 * (department or all) reviews and approves or rejects Pending timesheets, one or many (hr3_timesheet_decide():
 * never your own, only Pending, never on a date whose payroll is approved).
 * Without dates the list shows the last 31 days. ?id= highlights one timesheet (by timesheet or schedule id).
 * ?export=pdf|excel|csv downloads the filtered list through the protected export (app/Support/system/export.php).
 */

use Atiera\Hr3\Timesheet\TimesheetExportService;
use Atiera\Hr3\Timesheet\TimesheetService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/fin/fin.php'; // erp_stat()
require_once APP_ROOT . '/config/heartbeat.php';
updateModuleHeartbeat('TimeSheet');

require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/app/Support/hr3/timesheet-export.php'; // generateTimesheetHTML(), generateTimesheetExcel()

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . app_url('/index.php'));
    exit;
}

$accessScope = hr_view_scope('timesheet.approve'); // 'all', 'department' or 'own'
$userName = $_SESSION['user_name'] ?? 'Guest';
$userId = $_SESSION['user_id'] ?? null;
$userDepartmentId = $_SESSION['department_id'] ?? null;
$canEdit = $accessScope !== 'own';

date_default_timezone_set('Asia/Manila');

require_once APP_ROOT . '/app/Support/hr3/notifications.php'; // HR3 notifications (no database triggers)

// Timesheets are made from attendance and approved leave by the shared HR3 rules (app/Support/hr3/time.php):
// late, undertime and overtime against the shift, and only Pending timesheets are ever recalculated.
require_once APP_ROOT . '/app/Support/hr3/time.php';
$timesheetsSince = (string) hr_val('SELECT NOW()'); // database time on the connection that makes the timesheets (hr_db())
try {
    hr3_timesheet_sync($accessScope === 'own' ? ['user_id' => (string) $userId] : []);
} catch (Throwable $error) {
    error_log('Timesheet sync failed: ' . $error->getMessage());
}
hr3_timesheets_waiting($timesheetsSince); // approvers hear about new timesheets, at most once a day per department

// Approve / reject one timesheet or the ticked ones: timesheet.approve for the employee's department, never your own,
// only Pending, never on a date whose payroll is approved (hr3_timesheet_decide()).
$timesheets = new TimesheetService();
if (hr_is_post()) {
    hr_csrf_check();
    $postAction = hr_in('decision');
    $postIds = array_values(array_filter((array) ($_POST['timesheet_ids'] ?? [hr_in('timesheet_id')]), 'is_string'));
    $note = mb_substr(hr_in('review_note'), 0, 255);
    if (!$canEdit) {
        hr_flash('danger', 'You do not approve timesheets.');
    } elseif (!in_array($postAction, ['Approved', 'Rejected'], true)) {
        hr_flash('danger', 'Choose approve or reject.');
    } elseif (!$postIds || $postIds === ['']) {
        hr_flash('danger', 'Tick at least one timesheet.');
    } else {
        [$type, $message] = $timesheets->decide($postIds, $postAction, $note);
        hr_flash($type, $message);
    }
    hr_redirect((string) ($_SERVER['REQUEST_URI'] ?? hr_self()));
}

// --- FILTERS ---
// Without dates the page shows the last 31 days, not every timesheet ever (the page grew to megabytes and slowed
// down every month). Pick older dates in the filter to see them.
if (empty($_GET['start_date']) && empty($_GET['end_date']) && empty($_GET['id'])) {
    $_GET['start_date'] = date('Y-m-d', strtotime('-31 days'));
    $_GET['end_date'] = date('Y-m-d');
}
$validDate = static fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
foreach (['start_date', 'end_date'] as $key) {
    if (!empty($_GET[$key]) && !$validDate($_GET[$key])) {
        unset($_GET[$key]);
    }
}
if (!empty($_GET['start_date']) && empty($_GET['end_date'])) {
    $_GET['end_date'] = date('Y-m-d');
}
$requestedId = (string) ($_GET['id'] ?? '');
$rows = $timesheets->rows($accessScope, (string) $userId, $userDepartmentId, [
    'employee_name' => $_GET['employee_name'] ?? null, 'department' => $_GET['department'] ?? null, 'position' => $_GET['position'] ?? null,
    'status' => $_GET['status'] ?? null, 'start_date' => $_GET['start_date'] ?? null, 'end_date' => $_GET['end_date'] ?? null, 'id' => $requestedId,
]);
$departments = $timesheets->departments();

// Downloads: the filtered list (app/Hr3/Timesheet/TimesheetExportService.php).
if (isset($_GET['export'])) {
    $activeFilters = [
        'employee' => $_GET['employee_name'] ?? '',
        'department' => $_GET['department'] ?? '',
        'position' => $_GET['position'] ?? '',
        'status' => $_GET['status'] ?? '',
        'from' => isset($_GET['start_date']) && !empty($_GET['start_date']) ? date('M d, Y', strtotime($_GET['start_date'])) : '',
        'to' => isset($_GET['end_date']) && !empty($_GET['end_date']) ? date('M d, Y', strtotime($_GET['end_date'])) : ''
    ];
    (new TimesheetExportService())->send((string) $_GET['export'], $rows, $activeFilters, $accessScope, $userName);
}

$userDeptId = (string) ($_SESSION['department_id'] ?? '');
$employeeName = (string) ($_GET['employee_name'] ?? '');
$selectedDept = (string) ($_GET['department'] ?? ($accessScope === 'department' ? $userDeptId : ''));
$selectedPos = (string) ($_GET['position'] ?? '');
$selectedStatus = (string) ($_GET['status'] ?? '');
$startDate = (string) ($_GET['start_date'] ?? '');
$endDate = (string) ($_GET['end_date'] ?? '');

// Admin sees every position; a manager only the positions in their department.
$positions = $timesheets->positions($accessScope, $userDeptId);
$departmentMap = [];
foreach ($departments as $dept) {
    if ($accessScope !== 'department' || (string) $dept['department_id'] === $userDeptId) {
        $departmentMap[(string) $dept['department_id']] = (string) $dept['name'];
    }
}
$positionMap = array_column($positions, 'title', 'position_id');

// Totals for the cards, from the filtered rows
$totalEntries = count($rows);
$totalHoursSum = array_sum(array_map(static fn ($r) => (float) $r['total_hours'], $rows));
$totalOvertime = array_sum(array_map(static fn ($r) => (float) $r['overtime_hours'], $rows));
$pendingCount = count(array_filter($rows, static fn ($r) => $r['status'] === 'Pending'));
$fmtHours = static function ($value): string {
    $value = (float) $value;
    $h = floor($value);
    $m = round(($value - $h) * 60);
    return $h . 'h ' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) . 'm';
};
$periodNote = $startDate && $endDate ? hr_date($startDate) . ' – ' . hr_date($endDate) : 'Selected timesheet';

require APP_ROOT . '/resources/views/hr3/timesheet/timesheet.php';
