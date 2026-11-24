<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header("Content-Type: application/json");

// === DB CONNECTIONS ===
include __DIR__ . '/../../config/database/employee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php'; // Main DB (leave)
$leaveConn = $conn;

// === REQUEST METHOD HANDLER ===
$method = $_SERVER['REQUEST_METHOD'];

// -------------------------------------------------------------
// ✅ 1. GET — Fetch Leave Requests OR Employee Leave Balances
// -------------------------------------------------------------
if ($method === 'GET') {

    // --- If viewing leave balances ---
    if (isset($_GET['employee_id']) && isset($_GET['view']) && $_GET['view'] === 'balance') {
        $employee_id = $leaveConn->real_escape_string($_GET['employee_id']);

        $sql = "
            SELECT 
                lt.leave_name,
                elb.leave_type_id,
                elb.total_days AS entitled_days,
                elb.used_days,
                (elb.total_days - elb.used_days) AS remaining_days
            FROM employee_leave_balance elb
            LEFT JOIN leave_types lt ON elb.leave_type_id = lt.leave_type_id
            WHERE elb.employee_id = '$employee_id'
        ";

        $res = $leaveConn->query($sql);
        if (!$res) {
            http_response_code(500);
            echo json_encode(['error' => 'Database query failed', 'details' => $leaveConn->error]);
            exit;
        }

        $balances = [];
        while ($row = $res->fetch_assoc()) {
            $balances[] = $row;
        }

        echo json_encode($balances);
        exit;
    }

    // --- Default: Fetch all leave requests ---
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
            lr.attachment,
            lr.approved_by,
            lr.approved_date,
            lr.created_at
        FROM leave_requests lr
        LEFT JOIN leave_types lt ON lr.leave_type_id = lt.leave_type_id
        ORDER BY lr.created_at DESC
    ";

    $result = $leaveConn->query($sql);
    if (!$result) {
        http_response_code(500);
        echo json_encode(['error' => 'Database query failed', 'details' => $leaveConn->error]);
        exit;
    }

    $leaveRequests = [];
    $employeeIds = [];
    $approverIds = [];

    while ($row = $result->fetch_assoc()) {
        $leaveRequests[] = $row;
        if (!empty($row['employee_id'])) $employeeIds[] = "'" . $leaveConn->real_escape_string($row['employee_id']) . "'";
        if (!empty($row['approved_by'])) $approverIds[] = "'" . $leaveConn->real_escape_string($row['approved_by']) . "'";
    }

    // Get employee names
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

    // Get approver names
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

    // Merge names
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
            'attachment' => $lr['attachment'],
            'approved_by' => $lr['approved_by'],
            'approved_by_name' => $approverNames[$lr['approved_by']] ?? null,
            'approved_date' => $lr['approved_date'],
            'created_at' => $lr['created_at']
        ];
    }

    echo json_encode($finalData);
    exit;
}

// -------------------------------------------------------------
// ✅ 2. POST — Submit a New Leave Request
// -------------------------------------------------------------
if ($method === 'POST') {
    $data = json_decode(file_get_contents("php://input"), true);

    if (!$data) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON payload']);
        exit;
    }

    $employee_id = $leaveConn->real_escape_string($data['employee_id']);
    $leave_type_id = intval($data['leave_type_id']);
    $start_date = $leaveConn->real_escape_string($data['start_date']);
    $end_date = $leaveConn->real_escape_string($data['end_date']);
    $reason = $leaveConn->real_escape_string($data['reason'] ?? '');
    $attachment = $leaveConn->real_escape_string($data['attachment'] ?? null);

    // Calculate total days
    $total_days = (strtotime($end_date) - strtotime($start_date)) / (60 * 60 * 24) + 1;

    // Check leave balance
    $balSql = "SELECT total_days, used_days FROM employee_leave_balance 
               WHERE employee_id = '$employee_id' AND leave_type_id = $leave_type_id";
    $balRes = $leaveConn->query($balSql);

    if (!$balRes || $balRes->num_rows === 0) {
        http_response_code(400);
        echo json_encode(['error' => 'No leave balance record found for this type']);
        exit;
    }

    $bal = $balRes->fetch_assoc();
    $remaining = $bal['total_days'] - $bal['used_days'];

    if ($total_days > $remaining) {
        http_response_code(400);
        echo json_encode(['error' => 'Insufficient leave balance']);
        exit;
    }

    // Insert request
    $insertSql = "
        INSERT INTO leave_requests 
        (employee_id, leave_type_id, start_date, end_date, total_days, status, reason, attachment, created_at)
        VALUES 
        ('$employee_id', $leave_type_id, '$start_date', '$end_date', $total_days, 'Pending', '$reason', '$attachment', NOW())
    ";

    if ($leaveConn->query($insertSql)) {
        echo json_encode(['message' => 'Leave request submitted successfully']);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to submit leave request', 'details' => $leaveConn->error]);
    }
    exit;
}

// -------------------------------------------------------------
// ❌ 3. Invalid Method
// -------------------------------------------------------------
http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
exit;
