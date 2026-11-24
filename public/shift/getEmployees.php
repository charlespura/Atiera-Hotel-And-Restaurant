<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// getEmployees.php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_GET['department_id']) || !isset($_GET['position_id'])) {
    echo json_encode([]);
    exit;
}

include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

$department_id = $_GET['department_id'];
$position_id = $_GET['position_id'];

$stmt = $empConn->prepare("
    SELECT employee_id, first_name, last_name 
    FROM employees 
    WHERE department_id = ? AND position_id = ? AND status = 1
    ORDER BY first_name
");
$stmt->bind_param("ss", $department_id, $position_id);
$stmt->execute();
$result = $stmt->get_result();

$employees = [];
while ($row = $result->fetch_assoc()) {
    $employees[] = $row;
}
$stmt->close();

header('Content-Type: application/json');
echo json_encode($employees);
?>