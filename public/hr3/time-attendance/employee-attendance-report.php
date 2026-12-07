<?php

/**
 * HR3 Employee attendance report (PDF). attendance.view: each person sees the attendance in their scope (own,
 * department or all). Export protection applies (app/Support/system/export.php).
 */
require_once __DIR__ . '/../../../bootstrap/app.php'; // sign-in, form token, permissions, audit trail and page access
require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('attendance.view');
require_once APP_ROOT . '/vendor/autoload.php';

use Mpdf\Mpdf;

/* ---------------- HELPER FUNCTIONS ---------------- */
function formatHoursWorked($decimalHours)
{
    if ($decimalHours === null || $decimalHours === '') {
        return '-';
    }
    $totalMinutes = round($decimalHours * 60);
    $hours = floor($totalMinutes / 60);
    $minutes = $totalMinutes % 60;
    $text = '';
    if ($hours > 0) {
        $text .= $hours . 'h ';
    }
    if ($minutes > 0) {
        $text .= $minutes . 'm';
    }
    if ($hours === 0 && $minutes === 0) {
        $text = '0m';
    }
    return $text;
}

/* ---------------- GET FILTER PARAMETERS ---------------- */
$employeeFilter = mb_substr(trim((string) ($_GET['employee'] ?? '')), 0, 100);
$startDate = trim((string) ($_GET['start'] ?? ''));
$endDate = trim((string) ($_GET['end'] ?? ''));
// Real dates only (YYYY-MM-DD), the start not after the end, at most a year: a bad link says so instead of an empty PDF.
$isDate = static function (string $value): bool {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
};
$reportError = null;
if (($startDate !== '' && !$isDate($startDate)) || ($endDate !== '' && !$isDate($endDate))) {
    $reportError = 'Choose valid From and To dates on the Attendance log, then export again.';
} elseif ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    $reportError = 'The From date is after the To date. Fix the dates on the Attendance log, then export again.';
} elseif ($startDate !== '' && $endDate !== '' && (new DateTimeImmutable($startDate))->diff(new DateTimeImmutable($endDate))->days > 366) {
    $reportError = 'Export at most one year at a time.';
}
if ($reportError !== null) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit($reportError);
}

/* ---------------- QUERY ATTENDANCE ---------------- */
$sql = "
SELECT 
    e.employee_id,
    CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
    d.name AS department_name,
    p.title AS position,
    u.username,
    s.work_date,
    a.clock_in,
    a.clock_out,
    a.break_in,
    a.break_out,
    a.break_violation,
    a.break_over_minutes,
    a.hours_worked,
    a.remarks
FROM attendance a
JOIN users u ON a.user_id = u.user_id
JOIN employee_schedules s ON a.schedule_id = s.schedule_id
JOIN employees e ON s.employee_id = e.employee_id
LEFT JOIN departments d ON e.department_id = d.department_id
LEFT JOIN positions p ON e.position_id = p.position_id
WHERE 1=1
";

[$scopeSql, $params] = hr_scope_filter('attendance.view', 'e');
$sql .= ' AND ' . $scopeSql;
if ($employeeFilter !== '') {
    $sql .= " AND CONCAT(e.first_name, ' ', e.last_name) LIKE ?";
    $params[] = '%' . $employeeFilter . '%';
}
if ($startDate !== '') {
    $sql .= " AND s.work_date >= ?";
    $params[] = $startDate;
}
if ($endDate !== '') {
    $sql .= " AND s.work_date <= ?";
    $params[] = $endDate;
}

$sql .= " ORDER BY e.employee_id ASC, s.work_date DESC";

$rows = hr_all($sql, $params);

/* ---------------- BUILD HTML ---------------- */
date_default_timezone_set('Asia/Manila');

$html = '
<style>
body { font-family: DejaVu Sans, sans-serif; font-size: 10px; }
h2 { text-align: center; margin-bottom: 8px; }
table { width: 100%; border-collapse: collapse; }
th, td { border: 1px solid #999; padding: 6px; vertical-align: top; }
th { background: #f0f0f0; font-size: 9px; }
.small { font-size: 9px; color: #555; }
.violation { background-color: #fde2e2; }
</style>

<h2>Employee Attendance Report</h2>
<p>Generated on: '.date("Y-m-d H:i").'</p>

<table>
<thead>
<tr>
    <th>Employee</th>
    <th>Username</th>
    <th>Date</th>
    <th>Clock in</th>
    <th>Clock out</th>
    <th>Break</th>
    <th>Violation</th>
    <th>Hours</th>
    <th>Remarks</th>
</tr>
</thead>
<tbody>
';

if (count($rows) > 0) {
    foreach ($rows as $row) {
        $employeeInfo = '<strong>'.htmlspecialchars($row['employee_name']).'</strong><br>
                         <span class="small">'.htmlspecialchars($row['position']).' • '.htmlspecialchars($row['department_name']).'<br>
                         ID: '.htmlspecialchars($row['employee_id']).'</span>';

        $html .= '<tr class="'.($row['break_violation'] ? 'violation' : '').'">
            <td>'.$employeeInfo.'</td>
            <td>'.htmlspecialchars($row['username']).'</td>
            <td>'.htmlspecialchars($row['work_date']).'</td>
            <td>'.htmlspecialchars($row['clock_in'] ?? '-').'</td>
            <td>'.htmlspecialchars($row['clock_out'] ?? '-').'</td>
            <td>In: '.htmlspecialchars($row['break_in'] ?? '-').'<br>Out: '.htmlspecialchars($row['break_out'] ?? '-').'</td>
            <td>'.($row['break_violation'] ? 'Exceeded '.(int) $row['break_over_minutes'].' min' : '-').'</td>
            <td>'.formatHoursWorked($row['hours_worked']).'</td>
            <td>'.htmlspecialchars($row['remarks'] ?? '-').'</td>
        </tr>';
    }
} else {
    $html .= '<tr><td colspan="9" style="text-align:center;">No attendance records found</td></tr>';
}

$html .= '</tbody></table>';

/* ---------------- GENERATE PDF ---------------- */
$mpdf = new Mpdf([
    'tempDir' => app_mpdf_temp_dir(),
    'margin_top' => 15,
    'margin_left' => 10,
    'margin_right' => 10,
    'orientation' => 'L'
]);
require_once APP_ROOT . '/app/Support/system/export.php'; // one-time password, watermark, export register
$hrExport = hr_export_begin('attendance_report', 'pdf', 'Employee attendance report');
hr_export_protect_mpdf($mpdf, $hrExport);

$mpdf->WriteHTML($html);
hr_export_finish_mpdf($mpdf, $hrExport, 'Employee_Attendance_Report.pdf', ['rows' => count($rows)]);
