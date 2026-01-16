<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

// // 🔐 Get Authorization header (all cases)
// $authHeader = '';

// if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
//     $authHeader = $_SERVER['HTTP_AUTHORIZATION'];
// } elseif (function_exists('getallheaders')) {
//     $headers = getallheaders();
//     if (isset($headers['Authorization'])) {
//         $authHeader = $headers['Authorization'];
//     }
// }

// if (!$authHeader) {
//     http_response_code(401);
//     echo json_encode(["error" => "Authorization header missing"]);
//     exit;
// }

// $secretKey = trim(str_replace('Bearer', '', $authHeader));

// if ($secretKey !== '122313656056767') {
//     http_response_code(401);
//     echo json_encode(["error" => "Invalid secret key"]);
//     exit;
// }

// header("Content-Type: application/json");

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
    if ($decimalHours === null || $decimalHours === '') return '0 hrs 0 mins';
    $totalMinutes = round($decimalHours * 60);
    $hours = floor($totalMinutes / 60);
    $minutes = $totalMinutes % 60;
    return "{$hours} hrs {$minutes} mins";
}

// --- GET: Fetch timesheet(s) ---
if ($method === 'GET') {

    $conditions = ["t.status = 'Approved'"]; // ✅ Only approved timesheets
    $params = [];
    $types = "";

    // Filters
    if (isset($_GET['start']) && isset($_GET['end'])) {
        $conditions[] = "t.period_start BETWEEN ? AND ?";
        $params[] = $_GET['start'];
        $params[] = $_GET['end'];
        $types .= "ss";
    }

    if (isset($_GET['department']) && $_GET['department'] !== 'All') {
        $conditions[] = "d.name = ?";
        $params[] = $_GET['department'];
        $types .= "s";
    }

    if (isset($_GET['employee']) && $_GET['employee'] !== '') {
        $conditions[] = "CONCAT(e.first_name, ' ', e.last_name) LIKE ?";
        $params[] = "%" . $_GET['employee'] . "%";
        $types .= "s";
    }

    $whereClause = "";
    if ($id) {
        $whereClause = "WHERE t.timesheet_id = ?";
        $params[] = $id;
        $types .= "s";
    } elseif (!empty($conditions)) {
        $whereClause = "WHERE " . implode(" AND ", $conditions);
    }

    // ✅ Enhanced query with check-in/out + shift info
    $sql = "
    SELECT 
        t.timesheet_id,
        t.user_id,
        u.username,
        t.schedule_id,
        t.period_start,
        t.period_end,

        (
            SELECT MIN(a.clock_in)
            FROM hr3_maindbhr3.attendance a
            WHERE a.user_id = t.user_id 
              AND DATE(a.clock_in) BETWEEN t.period_start AND t.period_end
        ) AS check_in,

        (
            SELECT MAX(a.clock_out)
            FROM hr3_maindbhr3.attendance a
            WHERE a.user_id = t.user_id 
              AND DATE(a.clock_out) BETWEEN t.period_start AND t.period_end
        ) AS check_out,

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
        d.name AS department_name,
        p.title AS position_name,

        -- ✅ ADDED: Shift info
        sh.shift_code AS shift_code,
        sh.start_time AS shift_start,
        sh.end_time AS shift_end

    FROM hr3_maindbhr3.timesheet t
    JOIN hr3_maindbhr3.users u ON t.user_id = u.user_id
    LEFT JOIN hr3_maindbhr3.employee_schedules s ON t.schedule_id = s.schedule_id
    LEFT JOIN hr3_employeedbhr3.employees e ON s.employee_id = e.employee_id
    LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
    LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
    LEFT JOIN hr3_maindbhr3.shifts sh ON s.shift_id = sh.shift_id -- ✅ ADDED
    $whereClause
    ORDER BY t.period_start DESC
    ";

    $stmt = $mainConn->prepare($sql);

    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $res = $stmt->get_result();

    $data = [];

        while ($row = $res->fetch_assoc()) {

        // ✅ Compute total_hours if not stored
        if (($row['total_hours'] === null || $row['total_hours'] == 0) && $row['check_in'] && $row['check_out']) {
            $checkIn = strtotime($row['check_in']);
            $checkOut = strtotime($row['check_out']);
            $diffHrs = round(($checkOut - $checkIn) / 3600, 2);
            $row['total_hours'] = $diffHrs;
        }

        // ✅ ADDED: Auto-calculate late if shift_start exists
        if (($row['late_minutes'] == 0 || $row['late_minutes'] === null) && $row['check_in'] && $row['shift_start']) {
            $scheduledStart = strtotime($row['period_start'] . ' ' . $row['shift_start']);
            $actualStart = strtotime($row['check_in']);
            if ($actualStart > $scheduledStart) {
                $lateMins = round(($actualStart - $scheduledStart) / 60);
                $row['late_minutes'] = $lateMins;
            } else {
                $row['late_minutes'] = 0;
            }
        }

        // ✅ ADDED: Auto-calculate overtime if stayed beyond shift end
        if (($row['overtime_hours'] == 0 || $row['overtime_hours'] === null) 
            && $row['check_out'] && $row['shift_end']) {

            $scheduledEnd = strtotime($row['period_start'] . ' ' . $row['shift_end']);
            $actualOut = strtotime($row['check_out']);

            // Handle overnight shifts (e.g., 23:00 → 07:00 next day)
            if ($actualOut < $scheduledEnd && isset($row['is_overnight']) && $row['is_overnight'] == 1) {
                $scheduledEnd = strtotime('+1 day', $scheduledEnd);
            }

            if ($actualOut > $scheduledEnd) {
                $overtimeMins = round(($actualOut - $scheduledEnd) / 60);
                $row['overtime_hours'] = round($overtimeMins / 60, 2); // in hours
            } else {
                $row['overtime_hours'] = 0;
            }
        }

        // --- Readable formats
        $row['total_hours_text'] = formatHours($row['total_hours']);
        $row['break_hours_text'] = formatHours($row['break_hours']);
        $row['overtime_hours_text'] = formatHours($row['overtime_hours']);
        $row['undertime_hours_text'] = formatHours($row['undertime_hours']);

        // --- Derived values
        $row['late'] = ($row['late_minutes'] > 0) ? $row['late_minutes'] . ' mins late' : 'On Time';
        $row['absent'] = ($row['total_hours'] == 0 || !$row['check_in']) ? 'Absent' : 'Present';
        $row['overtime'] = ($row['overtime_hours'] > 0)
            ? formatHours($row['overtime_hours'])
            : '0 hrs 0 mins';
        $row['employee_label'] = trim(($row['department_name'] ? $row['department_name'] . ' • ' : '') . ($row['position_name'] ?? ''));

        // --- Format timestamps
        $row['check_in'] = $row['check_in'] ? date("Y-m-d H:i:s", strtotime($row['check_in'])) : null;
        $row['check_out'] = $row['check_out'] ? date("Y-m-d H:i:s", strtotime($row['check_out'])) : null;

        // ✅ ADDED: Include readable shift info in response
        $row['shift_info'] = $row['shift_code'] 
            ? "{$row['shift_code']} ({$row['shift_start']} - {$row['shift_end']})"
            : null;

        $data[] = $row;
    }


    echo json_encode($data);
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
