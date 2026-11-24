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

/* ---------------- PASSWORD FROM DB ---------------- */
$reportName = "Time And attendance Report"; 
$password = '';
$stmtPass = $conn->prepare("SELECT password, is_protected FROM report_passwords WHERE report_name = ? LIMIT 1");
$stmtPass->bind_param("s", $reportName);
$stmtPass->execute();
$resultPass = $stmtPass->get_result();
if ($rowPass = $resultPass->fetch_assoc()) {
    if ($rowPass['is_protected']) {
        $password = $rowPass['password'];
    }
}
$stmtPass->close();

/* ---------------- SAVE TEMP XLSX ---------------- */
$tmpFolder = hr3_storage_path('reports');
if (!is_dir($tmpFolder)) mkdir($tmpFolder, 0777, true);

$tempXlsx = $tmpFolder . "/Attendance_Anomalies_Report.xlsx";
$writer = new Xlsx($spreadsheet);
$writer->save($tempXlsx);

/* ---------------- CREATE PASSWORD-PROTECTED ZIP ---------------- */
if (!empty($password)) {
    $zip = new ZipArchive();
    $zipFile = $tmpFolder . "/Attendance_Anomalies_Report.zip";

    if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
        $zip->setPassword($password);
        $zip->addFile($tempXlsx, "Attendance_Anomalies_Report.xlsx");
        $zip->setEncryptionName("Attendance_Anomalies_Report.xlsx", ZipArchive::EM_AES_256, $password);
        $zip->close();

        // Send zip to browser
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="Attendance_Anomalies_Report.zip"');
        readfile($zipFile);
        unlink($tempXlsx);
        unlink($zipFile);
        exit;
    }
} else {
    // No password → just download XLSX
    header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
    header("Content-Disposition: attachment; filename=Attendance_Anomalies_Report.xlsx");
    readfile($tempXlsx);
    unlink($tempXlsx);
    exit;
}
