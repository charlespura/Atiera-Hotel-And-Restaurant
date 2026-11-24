<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once dirname(__DIR__) . '/../bootstrap/paths.php';
use Mpdf\Mpdf;

require_once __DIR__ . '/../../vendor/autoload.php';

/* ---------------- DB CONNECTIONS ---------------- */
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;

/* ---------------- HELPER FUNCTIONS ---------------- */
function formatHoursWorked($decimalHours) {
    if ($decimalHours === null || $decimalHours === '') return '-';
    $totalMinutes = round($decimalHours * 60);
    $hours = floor($totalMinutes / 60);
    $minutes = $totalMinutes % 60;
    $text = '';
    if ($hours > 0) $text .= $hours . 'h ';
    if ($minutes > 0) $text .= $minutes . 'm';
    if ($hours === 0 && $minutes === 0) $text = '0m';
    return $text;
}

/* ---------------- GET FILTER PARAMETERS ---------------- */
$employeeFilter = isset($_GET['employee']) ? trim($_GET['employee']) : '';
$startDate = isset($_GET['start']) ? $_GET['start'] : '';
$endDate = isset($_GET['end']) ? $_GET['end'] : '';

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
FROM hr3_maindbhr3.attendance a
JOIN hr3_maindbhr3.users u ON a.user_id = u.user_id
JOIN hr3_maindbhr3.employee_schedules s ON a.schedule_id = s.schedule_id
JOIN hr3_employeedbhr3.employees e ON s.employee_id = e.employee_id
LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
WHERE 1=1
";

$params = [];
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

$stmt = $mainConn->prepare($sql);
if ($params) {
    $types = str_repeat('s', count($params));
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

/* ---------------- FETCH PDF PASSWORD ---------------- */
$reportName = 'Time And attendance Report'; // unique report name
$stmtPwd = $mainConn->prepare("SELECT password, is_protected FROM report_passwords WHERE report_name = ? LIMIT 1");
$stmtPwd->bind_param("s", $reportName);
$stmtPwd->execute();
$pwdResult = $stmtPwd->get_result();
$reportPwdRow = $pwdResult->fetch_assoc();

$isProtected = $reportPwdRow['is_protected'] ?? 0;       // 1 = enabled
$reportPassword = trim($reportPwdRow['password'] ?? '');  // the actual password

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
    <th>Clock In</th>
    <th>Clock Out</th>
    <th>Break</th>
    <th>Violation</th>
    <th>Hours</th>
    <th>Remarks</th>
</tr>
</thead>
<tbody>
';

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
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
            <td>'.($row['break_violation'] ? 'Exceeded '.$row['break_over_minutes'].' min' : '-').'</td>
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
    'tempDir' => hr3_mpdf_temp_dir(),
    'margin_top' => 15,
    'margin_left' => 10,
    'margin_right' => 10,
    'orientation' => 'L'
]);

// Apply password dynamically if enabled
if ($isProtected && $reportPassword !== '') {
    $mpdf->SetProtection([], $reportPassword, $reportPassword);
}

$mpdf->WriteHTML($html);
$mpdf->Output('Employee_Attendance_Report.pdf', 'I');
exit;
?>