<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

// ✅ Employee DB
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn; // employees table is here

// ✅ Main DB
include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn; // attendance, leave, claims

// GET user_id from mobile or session
$userId = $_GET['user_id'] ?? $_SESSION['user_id'] ?? null;
if (!$userId) {
    echo json_encode(['error' => 'Not logged in']);
    exit();
}

// ================== Employee Info ==================
$empQuery = $empConn->query("
    SELECT e.*, d.name AS department_name, p.title AS position_name, c.name AS contract_name
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN positions p ON e.position_id = p.position_id
    LEFT JOIN contract_types c ON e.contract_type_id = c.contract_type_id
    WHERE e.user_id = '$userId'
");

$employee = $empQuery->fetch_assoc();
if (!$employee) {
    echo json_encode(['error' => 'Employee not found']);
    exit();
}

$employeeId = $employee['employee_id']; // for leave & claims
$userId     = $employee['user_id'];     // for attendance

// ================== Attendance ==================
$totalAttendance = (int)$shiftConn->query("
    SELECT COUNT(*) AS c FROM attendance WHERE user_id = '$userId'
")->fetch_assoc()['c'];

$presentThisMonth = (int)$shiftConn->query("
    SELECT COUNT(*) AS c 
    FROM attendance 
    WHERE user_id = '$userId' 
      AND MONTH(clock_in) = MONTH(CURDATE()) 
      AND YEAR(clock_in) = YEAR(CURDATE())
")->fetch_assoc()['c'];

// ================== Claims ==================
$totalClaims = (int)$shiftConn->query("
    SELECT COUNT(*) AS c FROM claims WHERE employee_id = '$employeeId'
")->fetch_assoc()['c'];

// ================== Leave ==================
$totalLeave = (int)$shiftConn->query("
    SELECT COUNT(*) AS c FROM leave_requests WHERE employee_id = '$employeeId'
")->fetch_assoc()['c'];

// ================== Return JSON ==================
echo json_encode([
    'employee' => $employee,
    'attendance' => [
        'total' => $totalAttendance,
        'presentThisMonth' => $presentThisMonth
    ],
    'claims' => [
        'total' => $totalClaims
    ],
    'leave' => [
        'total' => $totalLeave
    ]
]);
?>
