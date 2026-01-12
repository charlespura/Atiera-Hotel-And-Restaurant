<?php
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once __DIR__ . '/../vendor/autoload.php';
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;
include __DIR__ . '/../dbconnection/mainDb.php';
$mainConn = $conn;

/* ---------------- FILTERS ---------------- */
$where = [];
$params = [];
$types = "";

if (!empty($_POST['employee_id'])) {
    $where[] = "(e.employee_id LIKE ? OR CONCAT(e.first_name,' ',e.last_name) LIKE ?)";
    $params[] = "%".$_POST['employee_id']."%";
    $params[] = "%".$_POST['employee_id']."%";
    $types .= "ss";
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

/* ---------------- QUERY ---------------- */
$sql = "
SELECT 
    CONCAT(e.first_name,' ',e.last_name) AS employee_name,
    d.name AS department_name,
    p.title AS position_title,
    s.work_date,
    a.clock_in,
    a.clock_out,
    a.break_violation,
    a.break_over_minutes,
    a.hours_worked,
    a.remarks
FROM hr3_maindbhr3.attendance a
JOIN hr3_maindbhr3.employee_schedules s ON a.schedule_id = s.schedule_id
JOIN hr3_employeedbhr3.employees e ON s.employee_id = e.employee_id
LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
";

if ($where) $sql .= " WHERE " . implode(" AND ", $where);
$sql .= " ORDER BY e.employee_id, s.work_date DESC";

$stmt = $mainConn->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

/* ---------------- EXCEL ---------------- */
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle("Attendance Report");

// Header row
$headers = ["Employee","Department","Position","Date","Clock In","Clock Out","Violation","Hours","Remarks"];
$sheet->fromArray($headers, NULL, "A1");
$sheet->getStyle('A1:I1')->getFont()->setBold(true);
$sheet->freezePane('A2');

$rowNum = 2;
while ($row = $result->fetch_assoc()) {
    $violation = $row['break_violation'] ? "Exceeded {$row['break_over_minutes']} min" : "-";
    $employee_info = $row['employee_name'] . ' • ' . ($row['position_title'] ?? '-') . ' / ' . ($row['department_name'] ?? '-');

    $sheet->fromArray([
        $employee_info,
        $row['department_name'],
        $row['position_title'],
        $row['work_date'],
        $row['clock_in'],
        $row['clock_out'],
        $violation,
        $row['hours_worked'],
        $row['remarks']
    ], NULL, "A$rowNum");

    $rowNum++;
}

// Auto-width
foreach(range('A','I') as $col){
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
// Make sure tmp folder exists and is writable
$tmpFolder = __DIR__ . "/../tmp";
if (!is_dir($tmpFolder)) mkdir($tmpFolder, 0777, true);

$tempXlsx = $tmpFolder . "/Attendance_Report.xlsx";
$writer = new Xlsx($spreadsheet);
$writer->save($tempXlsx);

/* ---------------- CREATE PASSWORD-PROTECTED ZIP ---------------- */
if (!empty($password)) {
    $zip = new ZipArchive();
    $zipFile = $tmpFolder . "/Attendance_Report.zip";

    if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
        $zip->setPassword($password);
        $zip->addFile($tempXlsx, "Attendance_Report.xlsx");
        $zip->setEncryptionName("Attendance_Report.xlsx", ZipArchive::EM_AES_256, $password);
        $zip->close();

        // Send zip to browser
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="Attendance_Report.zip"');
        readfile($zipFile);
        unlink($tempXlsx);
        unlink($zipFile);
        exit;
    }
} else {
    // No password → just send XLSX
    header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
    header("Content-Disposition: attachment; filename=Attendance_Report.xlsx");
    readfile($tempXlsx);
    unlink($tempXlsx);
    exit;
}
