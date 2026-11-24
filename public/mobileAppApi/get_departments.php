<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
header('Content-Type: application/json');
error_reporting(E_ALL);

// Include mobile heartbeat file
require_once __DIR__ . '/../../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile Departments API', 'success', null, 'get_departments.php');

// --------------------
// Include databases
// --------------------
include __DIR__ . '/../../config/database/employee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';     // Shifts DB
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
// Role from RBAC permissions for the employee module (hr3_role_for_user() in rbac.php),
// not the first role name found: Super Admin, HR3 Admin and other roles work too.
require_once __DIR__ . '/../../bootstrap/paths.php';
require_once __DIR__ . '/../../app/Support/rbac.php';
$role = hr3_role_for_user($shiftConn, (string) $userId, 'employee');

// --------------------
// Fetch departments based on role
// --------------------
if ($role === 'Admin') {
    // Admin can see all departments
    $deptQuery = $empConn->query("
        SELECT department_id, name 
        FROM departments 
        ORDER BY name
    ");
} elseif ($role === 'Manager' && $departmentId) {
    // Manager can only see their own department
    $deptQuery = $empConn->query("
        SELECT department_id, name 
        FROM departments 
        WHERE department_id = '" . $empConn->real_escape_string($departmentId) . "'
    ");
} else {
    // Employee or no role - show empty or their department only
    $deptQuery = $empConn->query("
        SELECT department_id, name 
        FROM departments 
        WHERE department_id = '" . $empConn->real_escape_string($departmentId) . "'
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