<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);
// Include mobile heartbeat file
require_once '../config/mobile_heartbeat.php';

// Update heartbeat for this mobile API endpoint with PHP filename
updateMobileApiHeartbeat('Mobile Dashboard API', 'success', null, 'mobile_dashboardApi.php');

// --------------------
// Include databases
// --------------------

// Employee DB (employees table)
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;

// Main DB (attendance, leave, claims)
include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn;

// --------------------
// Get user_id from request
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;

if (!$userId) {
    echo json_encode(['error' => 'Not logged in']);
    exit();
}

// --------------------
// Fetch employee info
// --------------------
$empQuery = $empConn->query("
    SELECT 
        e.*, 
        d.name AS department_name, 
        p.title AS position_name, 
        c.name AS contract_name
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
//
// --------------------
// IDs for other tables
// --------------------
$employeeId = $employee['employee_id'];

// --------------------
// Attendance
// --------------------
$attendanceData = $shiftConn->query("
    SELECT 
        COUNT(*) AS total, 
        SUM(MONTH(clock_in) = MONTH(CURDATE()) AND YEAR(clock_in) = YEAR(CURDATE())) AS presentThisMonth
    FROM attendance
    WHERE user_id = '$userId'
")->fetch_assoc();

$totalAttendance = (int)$attendanceData['total'];
$presentThisMonth = (int)$attendanceData['presentThisMonth'];

// --------------------
// Claims
// --------------------
$totalClaims = (int)$shiftConn->query("
    SELECT COUNT(*) AS c FROM claims WHERE employee_id = '$employeeId'
")->fetch_assoc()['c'];

// --------------------
// Leave
// --------------------
$totalLeave = (int)$shiftConn->query("
    SELECT COUNT(*) AS c FROM leave_requests WHERE employee_id = '$employeeId'
")->fetch_assoc()['c'];

// --------------------
// Return JSON
// --------------------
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
