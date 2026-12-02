<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/Support/db.php';

$term = isset($_GET['q']) ? trim($_GET['q']) : '';
$results = [];

if (!empty($term)) {
    $results = hr_all("
        SELECT employee_id, CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE first_name LIKE CONCAT('%', ?, '%')
           OR last_name LIKE CONCAT('%', ?, '%')
        ORDER BY first_name ASC
        LIMIT 20
    ", [$term, $term]);
}

echo json_encode($results);
exit;
