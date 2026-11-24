<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/navigation.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header("Content-Type: application/json");

// --- DB Connections ---
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn;

// -----------------------
// GET: Fetch all employees + leave balances
// GET: Fetch leave requests for a specific employee (employee_id parameter)
// -----------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    
    // If "employee_id" is provided, return their leave requests
    if (isset($_GET['employee_id'])) {
        $employeeId = intval($_GET['employee_id']);
        $requests = $shiftConn->query("
            SELECT lr.*, lt.leave_name, 
                   a.first_name AS approver_first, a.last_name AS approver_last
            FROM leave_requests lr
            JOIN leave_types lt ON lr.leave_type_id = lt.leave_type_id
            LEFT JOIN hr3_employeedbhr3.employees a ON lr.approved_by = a.employee_id
            WHERE lr.employee_id = '{$employeeId}'
            ORDER BY lr.created_at DESC
        ");

        $data = [];
        while ($r = $requests->fetch_assoc()) {
            $data[] = [
                'leave_request_id' => $r['leave_request_id'],
                'leave_name' => $r['leave_name'],
                'start_date' => $r['start_date'],
                'end_date' => $r['end_date'],
                'total_days' => floatval($r['total_days']),
                'status' => $r['status'],
                'approved_by' => $r['approver_first'] ? trim($r['approver_first'].' '.$r['approver_last']) : null,
                'attachment' => $r['attachment'] ? hr3_url('/').$r['attachment'] : null
            ];
        }

        echo json_encode(['status' => 'success', 'data' => $data]);
        exit;
    }

    // Otherwise return all employees + leave balances
    $employeesRes = $empConn->query("SELECT employee_id, first_name, last_name FROM employees ORDER BY first_name");
    $employees = [];
    while ($emp = $employeesRes->fetch_assoc()) {
        $employees[$emp['employee_id']] = [
            'employee_id' => $emp['employee_id'],
            'employee_name' => trim($emp['first_name'].' '.$emp['last_name']),
            'leave_balances' => []
        ];
    }

    $leaveRes = $shiftConn->query("
        SELECT elb.employee_id, lt.leave_name, elb.total_days, elb.used_days, 
               (elb.total_days - elb.used_days) AS remaining_days
        FROM employee_leave_balance elb
        JOIN leave_types lt ON elb.leave_type_id = lt.leave_type_id
        ORDER BY elb.employee_id, lt.leave_name
    ");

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

    echo json_encode(['status' => 'success', 'data' => array_values($employees)]);
    exit;
}

// -----------------------
// POST: Submit leave request
// -----------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $employeeId = intval($_POST['employee_id'] ?? 0);
    $leave_type_id = intval($_POST['leave_type_id'] ?? 0);
    $start_date = $_POST['start_date'] ?? null;
    $end_date = $_POST['end_date'] ?? null;
    $reason = trim($_POST['reason'] ?? '');

    if (!$employeeId || !$leave_type_id || !$start_date || !$end_date) {
        echo json_encode(['status'=>'error','message'=>'Missing required fields']);
        exit;
    }

    // Handle optional attachment
    $attachmentPath = null;
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/../uploads/leave_attachments/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $filename = basename($_FILES['attachment']['name']);
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        $newFileName = uniqid() . '.' . $ext;
        $targetFile = $uploadDir . $newFileName;

        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $targetFile)) {
            $attachmentPath = 'uploads/leave_attachments/' . $newFileName;
        } else {
            echo json_encode(['status'=>'error','message'=>'Failed to upload attachment']);
            exit;
        }
    }

    // Calculate total days
    $start_ts = strtotime($start_date);
    $end_ts = strtotime($end_date);
    $days = ($end_ts - $start_ts) / (60*60*24) + 1;

    // Check max days
    $stmt = $shiftConn->prepare("SELECT max_days_per_year FROM leave_types WHERE leave_type_id = ?");
    $stmt->bind_param("i", $leave_type_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $max_days = $result['max_days_per_year'] ?? 0;
    $stmt->close();

    if ($days > $max_days) {
        echo json_encode(['status'=>'error','message'=>"Requested leave ($days) exceeds max allowed ($max_days)"]);
        exit;
    }

    $stmt = $shiftConn->prepare("INSERT INTO leave_requests 
        (employee_id, leave_type_id, start_date, end_date, total_days, reason, status, attachment) 
        VALUES (?, ?, ?, ?, ?, ?, 'Pending', ?)");
    $stmt->bind_param("sississ", $employeeId, $leave_type_id, $start_date, $end_date, $days, $reason, $attachmentPath);

    if ($stmt->execute()) {
        echo json_encode(['status'=>'success','message'=>'Leave request submitted','leave_request_id'=>$stmt->insert_id]);
    } else {
        echo json_encode(['status'=>'error','message'=>$shiftConn->error]);
    }

    exit;
}

// -----------------------
// Other methods not allowed
// -----------------------
http_response_code(405);
echo json_encode(['status'=>'error','message'=>'Method not allowed']);
exit;
