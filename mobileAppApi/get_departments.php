<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include mobile heartbeat file
require_once '../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile Departments API', 'success', null, 'get_departments.php');

// --------------------
// Include databases
// --------------------
include __DIR__ . '/../dbconnection/dbEmployee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';     // Shifts DB
$shiftConn = $conn;

// --------------------
// Get user_id from request
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;

if (!$userId) {
    echo json_encode(['error' => 'User ID is required']);
    exit();
}

// --------------------
// Fetch employee info with role
// --------------------
$empQuery = $empConn->query("
    SELECT 
        e.*, 
        d.name AS department_name,
        d.department_id
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    WHERE e.user_id = '$userId'
");

if (!$empQuery) {
    echo json_encode(['error' => 'Employee query failed: ' . $empConn->error]);
    exit();
}

$employee = $empQuery->fetch_assoc();

if (!$employee) {
    echo json_encode(['error' => 'Employee not found']);
    exit();
}

$employeeId = $employee['employee_id'];
$departmentId = $employee['department_id'] ?? null;

// --------------------
// Get user role from main DB
// --------------------
$roleQuery = $shiftConn->query("
    SELECT r.name AS role_name
    FROM user_roles ur
    LEFT JOIN roles r ON ur.role_id = r.role_id
    WHERE ur.user_id = '$userId'
    LIMIT 1
");

if (!$roleQuery) {
    echo json_encode(['error' => 'Role query failed: ' . $shiftConn->error]);
    exit();
}

$roleData = $roleQuery->fetch_assoc();
$role = $roleData['role_name'] ?? 'Employee';

// --------------------
// Fetch departments based on role
// --------------------
if ($role === 'Admin') {
    // Admin can see all departments
    $deptQuery = $empConn->query("
        SELECT department_id, name 
        FROM departments 
        WHERE is_active = 1 OR is_active IS NULL
        ORDER BY name
    ");
} elseif ($role === 'Manager' && $departmentId) {
    // Manager can only see their own department
    $deptQuery = $empConn->query("
        SELECT department_id, name 
        FROM departments 
        WHERE department_id = '" . $empConn->real_escape_string($departmentId) . "'
        AND (is_active = 1 OR is_active IS NULL)
    ");
} else {
    // Employee or no role - show empty or their department only
    $deptQuery = $empConn->query("
        SELECT department_id, name 
        FROM departments 
        WHERE department_id = '" . $empConn->real_escape_string($departmentId) . "'
        AND (is_active = 1 OR is_active IS NULL)
    ");
}

if (!$deptQuery) {
    echo json_encode(['error' => 'Department query failed: ' . $empConn->error]);
    exit();
}

$departments = [];
while ($row = $deptQuery->fetch_assoc()) {
    $departments[] = [
        'department_id' => $row['department_id'],
        'name' => $row['name']
    ];
}

echo json_encode([
    'success' => true,
    'role' => $role,
    'departments' => $departments,
    'total' => count($departments)
]);
?>