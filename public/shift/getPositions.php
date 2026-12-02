<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// getPositions.php
error_reporting(E_ALL);
session_start();

if (!isset($_GET['department_id'])) {
    echo json_encode([]);
    exit;
}

require_once __DIR__ . '/../../app/Support/db.php';

$department_id = (string) $_GET['department_id'];

// Only return positions that have active employees in this department
$positions = hr_all("
    SELECT DISTINCT p.position_id, p.title
    FROM positions p
    INNER JOIN employees e ON e.position_id = p.position_id
    WHERE e.department_id = ? AND e.status = 1
    ORDER BY p.title
", [$department_id]);

header('Content-Type: application/json');
echo json_encode($positions);
?>