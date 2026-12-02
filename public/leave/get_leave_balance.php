<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
include __DIR__ . '/../../config/database/connection.php';

if (!isset($_SESSION['employee_id']) || !isset($_GET['leave_type_id'])) {
    echo json_encode([]);
    exit;
}

$employeeId = $_SESSION['employee_id'];
$leaveTypeId = intval($_GET['leave_type_id']);

$stmt = $conn->prepare("
    SELECT lt.leave_name, lb.total_days, lb.used_days, (lb.total_days - lb.used_days) AS remaining_days
    FROM employee_leave_balance lb
    JOIN leave_types lt ON lb.leave_type_id = lt.leave_type_id
    WHERE lb.employee_id = ? AND lb.leave_type_id = ? AND lb.year = ?
");
$year = (int) ($_GET['year'] ?? date('Y'));
$stmt->bind_param("sii", $employeeId, $leaveTypeId, $year); // employee ids are text, not numbers
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$stmt->close();

echo json_encode($result);
$conn->close();