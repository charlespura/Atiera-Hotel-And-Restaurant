<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header("Content-Type: application/json");

// --- DB Connections ---
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn;

// --- GET: Fetch all leave requests ---
if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    // SQL: Fetch leave requests + employee names + leave type names
    $sql = "
        SELECT 
            lr.leave_request_id,
            lr.employee_id,
            CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
            lr.leave_type_id,
            lt.leave_name,
            lr.start_date,
            lr.end_date,
            lr.total_days,
            lr.status,
            lr.reason,
            lr.approved_by,
            CONCAT(ae.first_name, ' ', ae.last_name) AS approved_by_name,
            lr.approved_date,
            lr.created_at
        FROM leave_requests lr
        LEFT JOIN employees e ON lr.employee_id = e.employee_id
        LEFT JOIN leave_types lt ON lr.leave_type_id = lt.leave_type_id
        LEFT JOIN employees ae ON lr.approved_by = ae.employee_id
        ORDER BY lr.created_at DESC
    ";

    $result = $shiftConn->query($sql);

    if (!$result) {
        http_response_code(500);
        echo json_encode(['error' => 'Database query failed', 'details' => $shiftConn->error]);
        exit;
    }

    $leaveRequests = [];
    while ($row = $result->fetch_assoc()) {
        $leaveRequests[] = [
            'leave_request_id' => $row['leave_request_id'],
            'employee_id' => $row['employee_id'],
            'employee_name' => $row['employee_name'],
            'leave_type_id' => $row['leave_type_id'],
            'leave_name' => $row['leave_name'],
            'start_date' => $row['start_date'],
            'end_date' => $row['end_date'],
            'total_days' => floatval($row['total_days']),
            'status' => $row['status'],
            'reason' => $row['reason'],
            'approved_by' => $row['approved_by'],
            'approved_by_name' => $row['approved_by_name'],
            'approved_date' => $row['approved_date'],
            'created_at' => $row['created_at']
        ];
    }

    echo json_encode($leaveRequests);
    exit;
}

// --- Method not allowed ---
http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
