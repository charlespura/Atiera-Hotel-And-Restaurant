<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Handle preflight CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header("Content-Type: application/json");

// --- Include DB connection ---
include __DIR__ . '/../dbconnection/mainDb.php';
$mainConn = $conn;

// --- GET: Fetch timesheets with optional filters ---
if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    $user_id      = $_GET['user_id'] ?? '';
    $schedule_id  = $_GET['schedule_id'] ?? '';
    $status       = $_GET['status'] ?? '';
    $from_date    = $_GET['from_date'] ?? '';
    $to_date      = $_GET['to_date'] ?? '';

    $sql = "SELECT * FROM `timesheet` WHERE 1=1";
    $params = [];
    $types = '';

    if ($user_id !== '') {
        $sql .= " AND `user_id` = ?";
        $params[] = $user_id;
        $types .= 's';
    }
    if ($schedule_id !== '') {
        $sql .= " AND `schedule_id` = ?";
        $params[] = $schedule_id;
        $types .= 's';
    }
    if ($status !== '') {
        $sql .= " AND `status` = ?";
        $params[] = $status;
        $types .= 's';
    }
    if ($from_date !== '') {
        $sql .= " AND `period_start` >= ?";
        $params[] = $from_date;
        $types .= 's';
    }
    if ($to_date !== '') {
        $sql .= " AND `period_end` <= ?";
        $params[] = $to_date;
        $types .= 's';
    }

    $sql .= " ORDER BY `period_start` DESC";

    $stmt = $mainConn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $timesheets = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    echo json_encode($timesheets);
    exit;
}

// --- POST: Create a new timesheet ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $input = json_decode(file_get_contents('php://input'), true);

    $requiredFields = ['user_id', 'schedule_id', 'period_start', 'period_end'];
    foreach ($requiredFields as $field) {
        if (empty($input[$field])) {
            http_response_code(400);
            echo json_encode(['error' => "$field is required"]);
            exit;
        }
    }

    $timesheet_id = uniqid('ts_');
    $user_id      = $input['user_id'];
    $schedule_id  = $input['schedule_id'];
    $period_start = $input['period_start'];
    $period_end   = $input['period_end'];
    $total_hours  = $input['total_hours'] ?? 0;
    $break_hours  = $input['break_hours'] ?? 0;
    $overtime_hours = $input['overtime_hours'] ?? 0;
    $undertime_hours = $input['undertime_hours'] ?? 0;
    $late_minutes = $input['late_minutes'] ?? 0;
    $break_violation = $input['break_violation'] ?? 0;
    $status = $input['status'] ?? 'Pending';
    $remarks = $input['remarks'] ?? null;
    $sync_status = $input['sync_status'] ?? null;

    $stmt = $mainConn->prepare("
        INSERT INTO `timesheet` (
            timesheet_id, user_id, schedule_id, period_start, period_end,
            total_hours, break_hours, overtime_hours, undertime_hours, late_minutes,
            break_violation, status, remarks, sync_status, created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
    ");
    $stmt->bind_param(
        "ssssddddddisss",
        $timesheet_id, $user_id, $schedule_id, $period_start, $period_end,
        $total_hours, $break_hours, $overtime_hours, $undertime_hours, $late_minutes,
        $break_violation, $status, $remarks, $sync_status
    );

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Timesheet created', 'timesheet_id' => $timesheet_id]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => $stmt->error]);
    }

    $stmt->close();
    exit;
}

// --- PUT: Update a timesheet ---
if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    parse_str(file_get_contents("php://input"), $_PUT);

    if (empty($_PUT['timesheet_id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'timesheet_id is required']);
        exit;
    }

    $timesheet_id = $_PUT['timesheet_id'];
    $updateFields = [];
    $params = [];
    $types = '';

    foreach ($_PUT as $key => $value) {
        if ($key !== 'timesheet_id') {
            $updateFields[] = "`$key` = ?";
            $params[] = $value;
            $types .= is_int($value) || is_float($value) ? 'd' : 's';
        }
    }

    if (empty($updateFields)) {
        http_response_code(400);
        echo json_encode(['error' => 'No fields to update']);
        exit;
    }

    $sql = "UPDATE `timesheet` SET " . implode(',', $updateFields) . ", updated_at = NOW() WHERE timesheet_id = ?";
    $params[] = $timesheet_id;
    $types .= 's';

    $stmt = $mainConn->prepare($sql);
    $stmt->bind_param($types, ...$params);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Timesheet updated']);
    } else {
        http_response_code(500);
        echo json_encode(['error' => $stmt->error]);
    }

    $stmt->close();
    exit;
}

// --- DELETE: Delete a timesheet ---
if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    $timesheet_id = $_GET['timesheet_id'] ?? null;

    if (!$timesheet_id) {
        http_response_code(400);
        echo json_encode(['error' => 'timesheet_id is required']);
        exit;
    }

    $stmt = $mainConn->prepare("DELETE FROM `timesheet` WHERE timesheet_id = ?");
    $stmt->bind_param("s", $timesheet_id);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Timesheet deleted']);
    } else {
        http_response_code(500);
        echo json_encode(['error' => $stmt->error]);
    }

    $stmt->close();
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
