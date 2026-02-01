<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn;

// Accept user_id as GET parameter
$userId = $_GET['user_id'] ?? null;

if (!$userId) {
    echo json_encode(['error' => 'Not logged in']);
    exit();
}

// Fetch employee info using user_id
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

// Attendance
$totalAttendance = (int)$shiftConn->query("
    SELECT COUNT(*) AS c FROM attendance WHERE user_id = '{$employee['user_id']}'
")->fetch_assoc()['c'];

// Claims
$totalClaims = (int)$shiftConn->query("
    SELECT COUNT(*) AS c FROM claims WHERE employee_id = '{$employee['employee_id']}'
")->fetch_assoc()['c'];

// Leave
$totalLeave = (int)$shiftConn->query("
    SELECT COUNT(*) AS c FROM leave_requests WHERE employee_id = '{$employee['employee_id']}'
")->fetch_assoc()['c'];

// Optional: This month present
$presentThisMonth = (int)$shiftConn->query("
    SELECT COUNT(*) AS c 
    FROM attendance 
    WHERE user_id = '{$employee['user_id']}' 
    AND MONTH(clock_in) = MONTH(CURDATE()) 
    AND YEAR(clock_in) = YEAR(CURDATE())
")->fetch_assoc()['c'];

// Return JSON
echo json_encode([
    'employee' => $employee,
    'totalAttendance' => $totalAttendance,
    'presentThisMonth' => $presentThisMonth,
    'totalClaims' => $totalClaims,
    'totalLeave' => $totalLeave
]);
?>
