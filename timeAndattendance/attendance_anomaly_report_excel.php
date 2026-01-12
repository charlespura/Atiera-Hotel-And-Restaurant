<?php
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once __DIR__ . '/../vendor/autoload.php';

include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';
$mainConn = $conn;

/* Filters */
$where = [];
$params = [];
$types = "";

if (!empty($_POST['employee_id'])) {
    $where[] = "e.employee_id = ?";
    $params[] = $_POST['employee_id'];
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

$sql = "
SELECT 
    CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
    d.name AS department_name,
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
";

if ($where) $sql .= " WHERE " . implode(" AND ", $where);
$sql .= " ORDER BY e.employee_id, s.work_date DESC";

$stmt = $mainConn->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

/* Excel */
$spreadsheet = new Spreadsheet(); // Keep this variable
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle("Attendance Report");

// Header row
$sheet->fromArray([
    ["Employee","Department","Date","Clock In","Clock Out","Violation","Hours","Remarks"]
], NULL, "A1");

$rowNum = 2;

// Data rows
while ($row = $result->fetch_assoc()) {
    $violation = $row['break_violation'] ? "Exceeded {$row['break_over_minutes']} min" : "-";

    $sheet->fromArray([
        $row['employee_name'],
        $row['department_name'],
        $row['work_date'],
        $row['clock_in'],
        $row['clock_out'],
        $violation,
        $row['hours_worked'],
        $row['remarks']
    ], NULL, "A$rowNum");

    $rowNum++;
}

// Auto-width for columns
foreach(range('A','H') as $col){
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

/* Download */
$writer = new Xlsx($spreadsheet); // <-- pass Spreadsheet, not Worksheet
header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
header("Content-Disposition: attachment; filename=Attendance_Report.xlsx");
$writer->save("php://output");
exit;
