<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// DB Connections
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn; // Employee DB
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn; // Leave DB

$response = [];

$sql = "
SELECT 
    lr.leave_request_id,
    lr.employee_id,
    e.first_name,
    e.middle_name,
    e.last_name,
    d.name AS department_name,
    p.title AS position_title,
    lt.leave_name,
    lt.is_paid,
    lr.start_date,
    lr.end_date,
    lr.total_days,
    lr.status,
    lr.reason
FROM hr3_maindbhr3.leave_requests lr
JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
JOIN hr3_maindbhr3.leave_types lt ON lr.leave_type_id = lt.leave_type_id
ORDER BY lr.start_date DESC
";

$result = $empConn->query($sql); // Use the employee DB connection for the join

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        // Always use full legal name
        $fullName = trim($row['first_name'] . ' ' . $row['middle_name'] . ' ' . $row['last_name']);

        $response[] = [
            'leave_request_id' => $row['leave_request_id'],
            'employee_id'      => $row['employee_id'],
            'employee_name'    => $fullName,
            'department'       => $row['department_name'] ?? '-',
            'position'         => $row['position_title'] ?? '-',
            'leave_type'       => $row['leave_name'],
            'is_paid'          => (bool)$row['is_paid'], // true = paid, false = unpaid
            'start_date'       => $row['start_date'],
            'end_date'         => $row['end_date'],
            'total_days'       => (string) (0 + $row['total_days']), // "1" for whole days, "0.5" for half days (as before for whole days)
            'status'           => $row['status'],
            'reason'           => $row['reason']
        ];
    }
}

// Output JSON for API
header('Content-Type: application/json');
echo json_encode($response, JSON_PRETTY_PRINT);
?>
