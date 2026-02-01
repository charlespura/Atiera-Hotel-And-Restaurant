<?php
header('Content-Type: application/json');
session_start();

if (!isset($_SESSION['employee_id'])) {
    echo json_encode(['error' => 'Not logged in']);
    exit();
}

$employeeId = $_SESSION['employee_id'];

// Connect to DB
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn;

// Fetch employee info
$empQuery = $empConn->query("
    SELECT e.*, d.name AS department_name, p.title AS position_name, c.name AS contract_name
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN positions p ON e.position_id = p.position_id
    LEFT JOIN contract_types c ON e.contract_type_id = c.contract_type_id
    WHERE e.employee_id = '$employeeId'
");

$employee = $empQuery->fetch_assoc();

// Attendance
$totalAttendance = (int)$shiftConn->query("
    SELECT COUNT(*) AS c FROM attendance WHERE user_id = '{$employee['user_id']}'
")->fetch_assoc()['c'];

// Claims
$totalClaims = (int)$shiftConn->query("
    SELECT COUNT(*) AS c FROM claims WHERE employee_id = '$employeeId'
")->fetch_assoc()['c'];

// Leave
$totalLeave = (int)$shiftConn->query("
    SELECT COUNT(*) AS c FROM leave_requests WHERE employee_id = '$employeeId'
")->fetch_assoc()['c'];

// Return JSON
echo json_encode([
    'employee' => $employee,
    'totalAttendance' => $totalAttendance,
    'totalClaims' => $totalClaims,
    'totalLeave' => $totalLeave
]);
