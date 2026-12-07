<?php

/**
 * HR3 Timesheet report (/hr3/timesheet/timesheet-report.php through public/router.php, which signs the user in first). timesheet.view,
 * department scope: one employee's timesheets for a date range, with the totals. Managers pick from their department,
 * HR from everyone. ?download_pdf=1 downloads the protected PDF (app/Support/system/export.php). The data and the PDF are in
 * app/Hr3/Timesheet/TimesheetReportService.php; the page is resources/views/hr3/timesheet/timesheet-report.php.
 */

use Atiera\Hr3\Timesheet\TimesheetReportService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/fin/fin.php'; // erp_stat()
require_once APP_ROOT . '/vendor/autoload.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . app_url('/index.php'));
    exit;
}

$report = new TimesheetReportService();
$userId = $_SESSION['user_id'] ?? null;
$accessScope = hr_view_scope('timesheet.approve'); // 'all', 'department' or 'own'
$userDeptId = $accessScope === 'department' ? $report->departmentOfUser((string) $userId) : null;

date_default_timezone_set('Asia/Manila');

// The employees this person reports on.
$employeeList = $report->employees($accessScope, $userDeptId);

$selectedUserId = (string) ($_GET['employee_id'] ?? '');
$startDate = (string) ($_GET['start_date'] ?? '');
$endDate = (string) ($_GET['end_date'] ?? '');
$rows = $report->rows($accessScope, $userDeptId, (string) $userId, $selectedUserId, $startDate, $endDate);
$totalHours = array_sum(array_map(static fn ($r) => (float) $r['total_hours'], $rows));

if (isset($_GET['download_pdf']) && $selectedUserId) {
    $employeeName = '';
    foreach ($employeeList as $emp) {
        if ($emp['user_id'] == $selectedUserId) {
            $employeeName = $emp['full_name'];
            break;
        }
    }
    $report->sendPdf($rows, $employeeName, $startDate, $endDate, $totalHours);
}

$selectedName = '';
foreach ($employeeList as $emp) {
    if ($emp['user_id'] === $selectedUserId) {
        $selectedName = $emp['full_name'];
        break;
    }
}
if ($selectedName === '' && $rows) {
    $selectedName = (string) ($rows[0]['employee_name'] ?? '');
}
$sumOt = array_sum(array_map(static fn ($r) => (float) ($r['overtime_hours'] ?? 0), $rows));
$sumUt = array_sum(array_map(static fn ($r) => (float) ($r['undertime_hours'] ?? 0), $rows));
$approvedCount = count(array_filter($rows, static fn ($r) => $r['status'] === 'Approved'));
$fmtHours = static function ($value): string {
    $value = (float) $value;
    $h = floor($value);
    $m = round(($value - $h) * 60);
    return $h . 'h ' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) . 'm';
};
$employeeMap = [];
foreach ($employeeList as $emp) {
    if (!empty($emp['user_id'])) { // no login account, so no timesheets
        $employeeMap[(string) $emp['user_id']] = (string) $emp['full_name'];
    }
}
$rangeNote = $startDate || $endDate ? ($startDate ? hr_date($startDate) : 'Start') . ' – ' . ($endDate ? hr_date($endDate) : 'today') : 'All dates';

require APP_ROOT . '/resources/views/hr3/timesheet/timesheet-report.php';
