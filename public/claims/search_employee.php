<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
header('Content-Type: application/json');
session_start();
require_once __DIR__ . '/../../app/Support/page_access.php'; // RBAC page gate (endpoint without the bootstrap)
hr_enforce_page_access();
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Please sign in.']);
    exit;
}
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
