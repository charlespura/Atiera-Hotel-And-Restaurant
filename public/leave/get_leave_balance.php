<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require_once __DIR__ . '/../../app/Support/db.php';

if (!isset($_SESSION['employee_id']) || !isset($_GET['leave_type_id'])) {
    echo json_encode([]);
    exit;
}

$employeeId = (string) $_SESSION['employee_id']; // employee ids are text, not numbers
$leaveTypeId = intval($_GET['leave_type_id']);
$year = (int) ($_GET['year'] ?? date('Y'));

$result = hr_one("
    SELECT lt.leave_name, lb.total_days, lb.used_days, (lb.total_days - lb.used_days) AS remaining_days
    FROM employee_leave_balance lb
    JOIN leave_types lt ON lb.leave_type_id = lt.leave_type_id
    WHERE lb.employee_id = ? AND lb.leave_type_id = ? AND lb.year = ?
", [$employeeId, $leaveTypeId, $year]);

echo json_encode($result);
