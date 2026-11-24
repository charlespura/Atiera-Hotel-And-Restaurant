

<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once dirname(__DIR__) . '/../bootstrap/paths.php';
use Mpdf\Mpdf;

require_once __DIR__ . '/../../vendor/autoload.php';
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;

/* --------- FILTERS --------- */
$where = [];
$params = [];
$types = "";

if (!empty($_POST['employee_id'])) {
    $where[] = "e.employee_id = ?";
    $params[] = $_POST['employee_id'];
    $types .= "s";
}

if (!empty($_POST['username'])) {
    $where[] = "u.username LIKE ?";
    $params[] = "%" . $_POST['username'] . "%";
    $types .= "s";
}

if (!empty($_POST['date_from'])) {
    $where[] = "s.work_date >= ?";
    $params[] = $_POST['date_from'];
    $types .= "s";
}

if (!empty($_POST['date_to'])) {
    $where[] = "s.work_date <= ?";
    $params[] = $_POST['date_to'];
    $types .= "s";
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
FROM hr3_maindbhr3.attendance a
JOIN hr3_maindbhr3.users u ON a.user_id = u.user_id
JOIN hr3_maindbhr3.employee_schedules s ON a.schedule_id = s.schedule_id
JOIN hr3_employeedbhr3.employees e ON s.employee_id = e.employee_id
LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
";

if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY e.employee_id, s.work_date DESC";

$stmt = $mainConn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

/* --------- PDF --------- */
$mpdf = new Mpdf([
    'tempDir' => hr3_mpdf_temp_dir(),
    'margin_top' => 15,
    'margin_bottom' => 15
]);
require_once HR3_ROOT . '/app/Support/export.php'; // one-time password, watermark, export register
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

while ($row = $result->fetch_assoc()) {
    $violation = $row['break_violation']
        ? "Exceeded {$row['break_over_minutes']} min"
        : "-";

    $html .= "
    <tr>
        <td>{$row['employee_name']}</td>
        <td>{$row['department_name']}</td>
        <td>{$row['work_date']}</td>
        <td>{$row['clock_in']}</td>
        <td>{$row['clock_out']}</td>
        <td>{$violation}</td>
        <td>{$row['hours_worked']}</td>
        <td>{$row['remarks']}</td>
    </tr>";
}

$html .= "</table>";

$mpdf->WriteHTML($html);
hr_export_finish_mpdf($mpdf, $hrExport, 'Attendance_Report.pdf', ['rows' => $result->num_rows]);
