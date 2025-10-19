<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header("Content-Type: application/json");

// --- DB Connections ---
include __DIR__ . '/../dbconnection/dbEmployee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php'; // Leave DB
$shiftConn = $conn;

// --- GET: Fetch all leave requests ---
if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    // 1️⃣ Fetch all leave requests (main DB)
    $sql = "
        SELECT 
            lr.leave_request_id,
            lr.employee_id,
            lr.leave_type_id,
            lt.leave_name,
            lr.start_date,
            lr.end_date,
            lr.total_days,
            lr.status,
            lr.reason,
            lr.approved_by,
            lr.approved_date,
            lr.created_at
        FROM leave_requests lr
        LEFT JOIN leave_types lt ON lr.leave_type_id = lt.leave_type_id
        ORDER BY lr.created_at DESC
    ";

    $result = $shiftConn->query($sql);

    if (!$result) {
        http_response_code(500);
        echo json_encode(['error' => 'Database query failed', 'details' => $shiftConn->error]);
        exit;
    }

    $leaveRequests = [];
    $employeeIds = [];
    $approverIds = [];

    while ($row = $result->fetch_assoc()) {
        $leaveRequests[] = $row;
        if (!empty($row['employee_id'])) $employeeIds[] = "'" . $shiftConn->real_escape_string($row['employee_id']) . "'";
        if (!empty($row['approved_by'])) $approverIds[] = "'" . $shiftConn->real_escape_string($row['approved_by']) . "'";
    }

    // 2️⃣ Fetch employee names from employee DB
    $employeeNames = [];
    if (!empty($employeeIds)) {
        $empSql = "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS employee_name 
                   FROM employees 
                   WHERE employee_id IN (" . implode(",", array_unique($employeeIds)) . ")";
        $empRes = $empConn->query($empSql);
        while ($row = $empRes->fetch_assoc()) {
            $employeeNames[$row['employee_id']] = $row['employee_name'];
        }
    }

    // 3️⃣ Fetch approver names from employee DB
    $approverNames = [];
    if (!empty($approverIds)) {
        $appSql = "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS employee_name 
                   FROM employees 
                   WHERE employee_id IN (" . implode(",", array_unique($approverIds)) . ")";
        $appRes = $empConn->query($appSql);
        while ($row = $appRes->fetch_assoc()) {
            $approverNames[$row['employee_id']] = $row['employee_name'];
        }
    }

    // 4️⃣ Merge names into final result
    $finalData = [];
    foreach ($leaveRequests as $lr) {
        $finalData[] = [
            'leave_request_id' => $lr['leave_request_id'],
            'employee_id' => $lr['employee_id'],
            'employee_name' => $employeeNames[$lr['employee_id']] ?? null,
            'leave_type_id' => $lr['leave_type_id'],
            'leave_name' => $lr['leave_name'],
            'start_date' => $lr['start_date'],
            'end_date' => $lr['end_date'],
            'total_days' => floatval($lr['total_days']),
            'status' => $lr['status'],
            'reason' => $lr['reason'],
            'approved_by' => $lr['approved_by'],
            'approved_by_name' => $approverNames[$lr['approved_by']] ?? null,
            'approved_date' => $lr['approved_date'],
            'created_at' => $lr['created_at']
        ];
    }

    echo json_encode($finalData);
    exit;
}

// --- Method not allowed ---
http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
exit;