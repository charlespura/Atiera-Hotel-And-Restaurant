<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/database/employee.php'; // hr3_employeedbhr3 connection

$term = isset($_GET['q']) ? trim($_GET['q']) : '';
$results = [];

if (!empty($term)) {
    $stmt = $conn->prepare("
        SELECT employee_id, CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE first_name LIKE CONCAT('%', ?, '%')
           OR last_name LIKE CONCAT('%', ?, '%')
        ORDER BY first_name ASC
        LIMIT 20
    ");
    $stmt->bind_param('ss', $term, $term);
    $stmt->execute();
    $res = $stmt->get_result();

    while ($row = $res->fetch_assoc()) {
        $results[] = $row;
    }
}

echo json_encode($results);
exit;
