<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// getPositions.php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_GET['department_id'])) {
    echo json_encode([]);
    exit;
}

include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

$department_id = $_GET['department_id'];

// Only return positions that have active employees in this department
$stmt = $empConn->prepare("
    SELECT DISTINCT p.position_id, p.title
    FROM positions p
    INNER JOIN employees e ON e.position_id = p.position_id
    WHERE e.department_id = ? AND e.status = 1
    ORDER BY p.title
");
$stmt->bind_param("s", $department_id);
$stmt->execute();
$result = $stmt->get_result();

$positions = [];
while ($row = $result->fetch_assoc()) {
    $positions[] = $row;
}
$stmt->close();

header('Content-Type: application/json');
echo json_encode($positions);
?>