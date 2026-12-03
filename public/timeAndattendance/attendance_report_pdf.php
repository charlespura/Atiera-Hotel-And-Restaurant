<?php
/**
 * HR3 Attendance report (PDF), filtered by employee, username and dates. attendance.view: each person sees the
 * attendance in their scope (own, department or all). Export protection applies (app/Support/export.php).
 */
require_once __DIR__ . '/../../bootstrap/app.php'; // sign-in, form token, permissions, audit trail and page access
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('attendance.view');
require_once APP_ROOT . '/vendor/autoload.php';

use Mpdf\Mpdf;

/* --------- FILTERS --------- */
[$scopeSql, $params] = hr_scope_filter('attendance.view', 'e');
$where = [$scopeSql];

if (!empty($_POST['employee_id'])) {
    $where[] = "e.employee_id = ?";
    $params[] = $_POST['employee_id'];
}

if (!empty($_POST['username'])) {
    $where[] = "u.username LIKE ?";
    $params[] = "%" . $_POST['username'] . "%";
}

if (!empty($_POST['date_from'])) {
    $where[] = "s.work_date >= ?";
    $params[] = $_POST['date_from'];
}

if (!empty($_POST['date_to'])) {
    $where[] = "s.work_date <= ?";
    $params[] = $_POST['date_to'];
}

/* --------- QUERY --------- */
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
";

if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY e.employee_id, s.work_date DESC";

$rows = hr_all($sql, $params);

/* --------- PDF --------- */
$mpdf = new Mpdf([
    'tempDir' => app_mpdf_temp_dir(),
    'margin_top' => 15,
    'margin_bottom' => 15
]);
require_once APP_ROOT . '/app/Support/export.php'; // one-time password, watermark, export register
$hrExport = hr_export_begin('attendance_report', 'pdf', 'Attendance report');
hr_export_protect_mpdf($mpdf, $hrExport);

$html = "
<h2 style='text-align:center;'>Attendance Report</h2>
<p>Generated on: ".date('Y-m-d H:i')."</p>

<table border='1' width='100%' cellpadding='6'>
<tr style='background:#f0f0f0'>
<th>Employee</th>
<th>Department</th>
<th>Date</th>
<th>Clock In</th>
<th>Clock Out</th>
<th>Violation</th>
<th>Hours</th>
<th>Remarks</th>
</tr>
";

foreach ($rows as $row) {
    $e = static fn ($value): string => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    $violation = $row['break_violation'] ? 'Exceeded ' . (int) $row['break_over_minutes'] . ' min' : '-';
    $html .= '<tr><td>' . $e($row['employee_name']) . '</td><td>' . $e($row['department_name']) . '</td><td>' . $e($row['work_date'])
        . '</td><td>' . $e($row['clock_in']) . '</td><td>' . $e($row['clock_out']) . '</td><td>' . $e($violation)
        . '</td><td>' . $e($row['hours_worked']) . '</td><td>' . $e($row['remarks']) . '</td></tr>';
}

$html .= "</table>";

$mpdf->WriteHTML($html);
hr_export_finish_mpdf($mpdf, $hrExport, 'Attendance_Report.pdf', ['rows' => count($rows)]);
