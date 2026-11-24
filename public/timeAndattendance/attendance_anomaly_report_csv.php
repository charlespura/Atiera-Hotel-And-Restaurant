<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once dirname(__DIR__) . '/../bootstrap/paths.php';
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;

/* ---------------- FILTERS ---------------- */
$where = [];
$params = [];
$types = "";

if (!empty($_POST['employee_id'])) {
    $where[] = "(a.employee_id LIKE ? OR CONCAT(e.first_name,' ',e.last_name) LIKE ?)";
    $params[] = "%".$_POST['employee_id']."%";
    $params[] = "%".$_POST['employee_id']."%";
    $types .= "ss";
}
if (!empty($_POST['date_from'])) {
    $where[] = "a.work_date >= ?";
    $params[] = $_POST['date_from'];
    $types .= "s";
}
if (!empty($_POST['date_to'])) {
    $where[] = "a.work_date <= ?";
    $params[] = $_POST['date_to'];
    $types .= "s";
}

/* ---------------- QUERY ---------------- */
$sql = "
SELECT 
    a.*,
    CONCAT(e.first_name,' ',e.last_name) AS employee_name,
    d.name AS department_name,
    p.title AS position_title
FROM attendance_anomalies a
LEFT JOIN hr3_employeedbhr3.employees e ON a.employee_id = e.employee_id
LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
";

if ($where) $sql .= " WHERE " . implode(" AND ", $where);
$sql .= " ORDER BY a.work_date DESC";

$stmt = $mainConn->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

/* ---------------- EXPORT (one-time password, watermark, register) ---------------- */
require_once HR3_ROOT . '/app/Support/export.php';
$hrExport = hr_export_begin('attendance_report', 'csv', 'Attendance anomalies report');

$tempCsv = hr_export_temp_file();
$output = fopen($tempCsv, 'w');
fwrite($output, "\xEF\xBB\xBF");
fputcsv($output, ['Attendance anomalies report · Confidential · ' . $hrExport['id'] . ' · exported by ' . $hrExport['by'] . ' on ' . $hrExport['at']]);

// Header row
fputcsv($output, ["Employee","Work Date","Anomalies","Explanation"]);

while ($row = $result->fetch_assoc()) {
    $anoms = implode(", ", json_decode($row['anomalies'], true) ?? []);
    $employee_info = $row['employee_name'] . ' • ' . ($row['position_title'] ?? '-') . ' / ' . ($row['department_name'] ?? '-') . ' (ID: '.$row['employee_id'].')';

    fputcsv($output, array_map('hr_export_safe_cell', [
        $employee_info,
        (string) $row['work_date'],
        $anoms,
        (string) $row['explanation']
    ]));
}

fclose($output);
hr_export_finish_file($hrExport, $tempCsv, 'Attendance_Anomalies_Report.csv', ['rows' => $result->num_rows]);
