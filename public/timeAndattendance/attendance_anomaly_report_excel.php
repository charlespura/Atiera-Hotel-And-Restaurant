<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once dirname(__DIR__) . '/../bootstrap/paths.php';
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once __DIR__ . '/../../vendor/autoload.php';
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

/* ---------------- EXCEL ---------------- */
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle("Attendance Anomalies");

// Header row
$headers = ["Employee","Work Date","Anomalies","Explanation"];
$sheet->fromArray($headers, NULL, "A1");
$sheet->getStyle('A1:D1')->getFont()->setBold(true);
$sheet->freezePane('A2');

$rowNum = 2;
while ($row = $result->fetch_assoc()) {
    $anoms = implode(", ", json_decode($row['anomalies'], true) ?? []);
    $employee_info = $row['employee_name'] . ' • ' . ($row['position_title'] ?? '-') . ' / ' . ($row['department_name'] ?? '-') . ' (ID: '.$row['employee_id'].')';

    $sheet->fromArray([
        $employee_info,
        $row['work_date'],
        $anoms,
        $row['explanation']
    ], NULL, "A$rowNum");

    $rowNum++;
}

// Auto-width
foreach(range('A','D') as $col){
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

/* ---------------- EXPORT (one-time password, watermark, register) ---------------- */
require_once HR3_ROOT . '/app/Support/export.php';
$hrExport = hr_export_begin('attendance_report', 'xlsx', 'Attendance anomalies report');
hr_export_mark_spreadsheet($spreadsheet, $hrExport);

$tempXlsx = hr_export_temp_file();
(new Xlsx($spreadsheet))->save($tempXlsx);
hr_export_finish_file($hrExport, $tempXlsx, 'Attendance_Anomalies_Report.xlsx', ['rows' => $result->num_rows]);
