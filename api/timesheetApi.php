<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header("Content-Type: application/json");

// --- DB Connections ---
include __DIR__ . '/../dbconnection/dbEmployee.php'; // hr3_employeedbhr3
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php'; // hr3_maindbhr3
$mainConn = $conn;

$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? $_GET['id'] : null;

// --- Helper function ---
function formatHours($decimalHours) {
    if ($decimalHours === null || $decimalHours === '') return '';
    $totalMinutes = round($decimalHours * 60);
    $hours = floor($totalMinutes / 60);
    $minutes = $totalMinutes % 60;
    $text = '';
    if ($hours > 0) $text .= $hours . ' hr' . ($hours > 1 ? 's ' : ' ');
    if ($minutes > 0) $text .= $minutes . ' min';
    if ($hours == 0 && $minutes == 0) $text = '0 min';
    return trim($text);
}

// --- GET: Fetch timesheet(s) ---
if ($method === 'GET') {
    $sql = "
    SELECT 
        t.timesheet_id,
        t.user_id,
        u.username,
        t.schedule_id,
        t.period_start,
        t.period_end,
        t.total_hours,
        t.break_hours,
        t.overtime_hours,
        t.undertime_hours,
        t.late_minutes,
        t.break_violation,
        t.status,
        t.remarks,
        t.created_at,
        t.updated_at,
        CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
        d.name AS department,
        p.title AS position
    FROM hr3_maindbhr3.timesheet t
    JOIN hr3_maindbhr3.users u ON t.user_id = u.user_id
    JOIN hr3_maindbhr3.employee_schedules s ON t.schedule_id = s.schedule_id
    JOIN hr3_employeedbhr3.employees e ON s.employee_id = e.employee_id
    LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
    LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
    " . ($id ? "WHERE t.timesheet_id = ?" : "") . "
    ORDER BY t.period_start DESC
    ";

    if ($id) {
        $stmt = $mainConn->prepare($sql);
        $stmt->bind_param('s', $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        if ($row) {
            $row['total_hours'] = formatHours($row['total_hours']);
            $row['break_hours'] = formatHours($row['break_hours']);
            $row['overtime_hours'] = formatHours($row['overtime_hours']);
            $row['undertime_hours'] = formatHours($row['undertime_hours']);
            echo json_encode($row);
        } else {
            echo json_encode(["message" => "Timesheet not found"]);
        }
    } else {
        $res = $mainConn->query($sql);
        $timesheets = [];
        while ($row = $res->fetch_assoc()) {
            $row['total_hours'] = formatHours($row['total_hours']);
            $row['break_hours'] = formatHours($row['break_hours']);
            $row['overtime_hours'] = formatHours($row['overtime_hours']);
            $row['undertime_hours'] = formatHours($row['undertime_hours']);
            $timesheets[] = $row;
        }
        echo json_encode($timesheets);
    }
    exit;
}

// --- POST: Create timesheet ---
elseif ($method === 'POST') {
    $input = json_decode(file_get_contents("php://input"), true);

    $required = ['user_id', 'schedule_id', 'period_start', 'period_end'];
    foreach ($required as $r) {
        if (!isset($input[$r])) {
            echo json_encode(["message" => "$r is required"]);
            exit;
        }
    }

    $stmt = $mainConn->prepare("
        INSERT INTO timesheet (
            timesheet_id, user_id, schedule_id, period_start, period_end,
            total_hours, break_hours, overtime_hours, undertime_hours,
            late_minutes, break_violation, status, remarks, created_at, updated_at
        ) VALUES (
            UUID(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW()
        )
    ");

    $stmt->bind_param(
        'ssssddddiiss',
        $input['user_id'],
        $input['schedule_id'],
        $input['period_start'],
        $input['period_end'],
        $input['total_hours'],
        $input['break_hours'],
        $input['overtime_hours'],
        $input['undertime_hours'],
        $input['late_minutes'],
        $input['break_violation'],
        $input['status'],
        $input['remarks']
    );

    echo $stmt->execute()
        ? json_encode(["message" => "Timesheet created successfully"])
        : json_encode(["message" => "Failed to create timesheet", "error" => $stmt->error]);
    exit;
}

// --- PUT: Update timesheet ---
elseif ($method === 'PUT') {
    if (!$id) { echo json_encode(["message" => "timesheet_id required"]); exit; }
    parse_str(file_get_contents("php://input"), $input);

    $stmt = $mainConn->prepare("
        UPDATE timesheet SET
            period_start = ?, period_end = ?, total_hours = ?, break_hours = ?,
            overtime_hours = ?, undertime_hours = ?, late_minutes = ?,
            break_violation = ?, status = ?, remarks = ?, updated_at = NOW()
        WHERE timesheet_id = ? LIMIT 1
    ");

    $stmt->bind_param(
        'ssddddiisss',
        $input['period_start'],
        $input['period_end'],
        $input['total_hours'],
        $input['break_hours'],
        $input['overtime_hours'],
        $input['undertime_hours'],
        $input['late_minutes'],
        $input['break_violation'],
        $input['status'],
        $input['remarks'],
        $id
    );

    echo $stmt->execute()
        ? json_encode(["message" => "Timesheet updated"])
        : json_encode(["message" => "Failed to update timesheet", "error" => $stmt->error]);
    exit;
}

// --- DELETE: Delete timesheet ---
elseif ($method === 'DELETE') {
    if (!$id) { echo json_encode(["message" => "timesheet_id required"]); exit; }
    $stmt = $mainConn->prepare("DELETE FROM timesheet WHERE timesheet_id = ? LIMIT 1");
    $stmt->bind_param('s', $id);
    echo $stmt->execute()
        ? json_encode(["message" => "Timesheet deleted"])
        : json_encode(["message" => "Failed to delete timesheet", "error" => $stmt->error]);
    exit;
}

// --- Unsupported Method ---
else {
    echo json_encode(["message" => "Method not allowed"]);
}
?>
