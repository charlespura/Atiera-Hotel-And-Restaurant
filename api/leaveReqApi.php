<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header("Content-Type: application/json");

// --- DB Connections ---
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';
$leaveConn = $conn;

// --- HANDLE REQUESTS ---
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    // Fetch all employees
    $employeesRes = $empConn->query("SELECT employee_id, first_name, last_name FROM employees ORDER BY first_name");
    $employees = [];
    while ($emp = $employeesRes->fetch_assoc()) {
        $employees[$emp['employee_id']] = [
            'employee_id' => $emp['employee_id'],
            'employee_name' => trim($emp['first_name'] . ' ' . $emp['last_name']),
            'leave_balances' => []
        ];
    }

    // Fetch leave balances
    $leaveRes = $leaveConn->query(
        "SELECT elb.employee_id, lt.leave_name, elb.total_days, elb.used_days, 
                (elb.total_days - elb.used_days) AS remaining_days
         FROM employee_leave_balance elb
         JOIN leave_types lt ON elb.leave_type_id = lt.leave_type_id
         ORDER BY elb.employee_id, lt.leave_name"
    );

    while ($row = $leaveRes->fetch_assoc()) {
        $empId = $row['employee_id'];
        if (isset($employees[$empId])) {
            $employees[$empId]['leave_balances'][] = [
                'leave_name' => $row['leave_name'],
                'total_days' => floatval($row['total_days']),
                'used_days' => floatval($row['used_days']),
                'remaining_days' => floatval($row['remaining_days'])
            ];
        }
    }

    echo json_encode(['status' => 'success', 'employees' => array_values($employees)]);
    exit;
}

if ($method === 'POST') {
    // Create new leave request
    $input = json_decode(file_get_contents('php://input'), true);
    $employee_id    = $input['employee_id'] ?? null;
    $leave_type_id  = $input['leave_type_id'] ?? null;
    $start_date     = $input['start_date'] ?? null;
    $end_date       = $input['end_date'] ?? null;
    $total_days     = $input['total_days'] ?? null;
    $reason         = $input['reason'] ?? null;

    if (!$employee_id || !$leave_type_id || !$start_date || !$end_date || !$total_days) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Missing required fields']);
        exit();
    }

    $stmt = $leaveConn->prepare("
        INSERT INTO leave_requests
        (employee_id, leave_type_id, start_date, end_date, total_days, status, reason, created_at)
        VALUES (?, ?, ?, ?, ?, 'Pending', ?, NOW())
    ");
    $stmt->bind_param("sissds", $employee_id, $leave_type_id, $start_date, $end_date, $total_days, $reason);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Leave request submitted']);
    } else {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Failed to submit leave request']);
    }
    $stmt->close();
    exit;
}

http_response_code(405);
echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
