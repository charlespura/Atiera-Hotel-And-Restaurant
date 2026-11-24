<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
header('Content-Type: application/json');
// --- Include heartbeat ---
require_once __DIR__ . '/../../config/heartbeatApi.php';

// --- Update heartbeat ---
updateApiHeartbeat('core2ApiShift.php');

// Database connections
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn; // employee DB

include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn; // shift DB

function respondError($message) {
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}

// Step 1: Get Core2 department_id (any variant)
$deptName = 'Core2'; // user input can be "Core2", "Core 2", "CORE2", etc.
$deptQuery = "
    SELECT department_id, name 
    FROM hr3_employeedbhr3.departments 
    WHERE REPLACE(LOWER(name), ' ', '') = REPLACE(LOWER(?), ' ', '')
";

if ($stmt = $empConn->prepare($deptQuery)) {
    $stmt->bind_param('s', $deptName);
    $stmt->execute();
    $stmt->bind_result($Core2DeptId, $deptRealName);
    if (!$stmt->fetch()) {
        respondError('Department not found');
    }
    $stmt->close();
} else {
    respondError($empConn->error);
}

// Step 2: Get all schedules for Core2 employees including their position title
$scheduleQuery = "
    SELECT es.schedule_id,
           es.employee_id,
           CONCAT_WS(' ', e.first_name, e.middle_name, e.last_name) AS employee_name,
           es.shift_id,
           s.name AS shift_name,
           s.start_time,
           s.end_time,
           s.break_minutes,
           es.work_date,
           es.status,
           es.notes,
           es.created_at,
           es.updated_at,
           p.title AS position_title
    FROM hr3_maindbhr3.employee_schedules AS es
    LEFT JOIN hr3_employeedbhr3.employees AS e
        ON es.employee_id = e.employee_id
    LEFT JOIN hr3_employeedbhr3.positions AS p
        ON e.position_id = p.position_id
    LEFT JOIN hr3_maindbhr3.shifts AS s
        ON es.shift_id = s.shift_id
    WHERE e.department_id = ?
    ORDER BY es.work_date ASC, p.title ASC
";

// Execute using shift DB
if ($stmt = $shiftConn->prepare($scheduleQuery)) {
    $stmt->bind_param('s', $Core2DeptId);
    $stmt->execute();
    $result = $stmt->get_result();
    $schedules = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    respondError($shiftConn->error);
}

// Step 3: Output JSON
echo json_encode([
    'status' => 'success',
    'department' => $deptRealName,  // dynamically show actual DB department name
    'count' => count($schedules),
    'data' => $schedules
]);
