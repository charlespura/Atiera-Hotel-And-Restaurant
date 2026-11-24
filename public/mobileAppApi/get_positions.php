<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
header('Content-Type: application/json');
error_reporting(E_ALL);

// Include mobile heartbeat file
require_once __DIR__ . '/../../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile Positions API', 'success', null, 'get_positions.php');

// --------------------
// Include databases
// --------------------
include __DIR__ . '/../../config/database/employee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';     // Shifts DB
$shiftConn = $conn;

// --------------------
// Get parameters from request
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;
$departmentId = $_GET['department_id'] ?? $_POST['department_id'] ?? null;

if (!$userId) {
    echo json_encode(['error' => 'User ID is required']);
    exit();
}

if (!$departmentId) {
    echo json_encode(['error' => 'Department ID is required']);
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
// Fetch positions for the department
// --------------------
// First, check if department exists
$deptCheckQuery = $empConn->query("
    SELECT department_id, name 
    FROM departments 
    WHERE department_id = '" . $empConn->real_escape_string($departmentId) . "'
");

if (!$deptCheckQuery) {
    echo json_encode(['error' => 'Department check failed: ' . $empConn->error]);
    exit();
}

if ($deptCheckQuery->num_rows === 0) {
    echo json_encode(['error' => 'Department not found']);
    exit();
}

// Get positions - modified query based on your database structure
$positionsQuery = $empConn->query("
    SELECT DISTINCT p.position_id, p.title
    FROM positions p
    INNER JOIN employees e ON e.position_id = p.position_id
    WHERE e.department_id = '" . $empConn->real_escape_string($departmentId) . "'
    ORDER BY p.title
");

if (!$positionsQuery) {
    // If the above query fails, try a simpler approach
    $positionsQuery = $empConn->query("
        SELECT position_id, title
        FROM positions 
        ORDER BY title
    ");
}

if (!$positionsQuery) {
    echo json_encode(['error' => 'Positions query failed: ' . $empConn->error]);
    exit();
}

$positions = [];
while ($row = $positionsQuery->fetch_assoc()) {
    $positions[] = [
        'position_id' => $row['position_id'],
        'title' => $row['title']
    ];
}

echo json_encode([
    'success' => true,
    'role' => $role,
    'department_id' => $departmentId,
    'positions' => $positions,
    'total' => count($positions)
]);
?>