<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// employeesApi.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); // Allow all domains for testing
header('Access-Control-Allow-Methods: GET');

// Include employee DB connection
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

// Fetch all active employees
$sql = "
    SELECT e.employee_id, e.first_name, e.middle_name, e.last_name, e.preferred_name,
           d.name AS department_name, p.title AS position
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN positions p ON e.position_id = p.position_id
    WHERE e.status = 1
    ORDER BY e.first_name, e.last_name
";

$result = $empConn->query($sql);

$employees = [];
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $employees[] = [
            'employee_id' => $row['employee_id'],
            'full_name' => $row['preferred_name'] ?: ($row['first_name'] . ' ' . $row['last_name']),
            'department' => $row['department_name'],
            'position' => $row['position']
        ];
    }
}

echo json_encode($employees, JSON_PRETTY_PRINT);
