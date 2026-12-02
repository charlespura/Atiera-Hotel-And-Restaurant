<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// getEmployees.php
error_reporting(E_ALL);
session_start();

if (!isset($_GET['department_id']) || !isset($_GET['position_id'])) {
    echo json_encode([]);
    exit;
}

require_once __DIR__ . '/../../app/Support/db.php';

$department_id = (string) $_GET['department_id'];
$position_id = (string) $_GET['position_id'];

$employees = hr_all("
    SELECT employee_id, first_name, last_name 
    FROM employees 
    WHERE department_id = ? AND position_id = ? AND status = 1
    ORDER BY first_name
", [$department_id, $position_id]);

header('Content-Type: application/json');
echo json_encode($employees);
?>