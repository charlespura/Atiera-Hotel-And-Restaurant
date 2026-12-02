<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/page_access.php'; // RBAC page gate (endpoint without the bootstrap)
hr_enforce_page_access();
error_reporting(E_ALL);
?>
<?php
include __DIR__ . '/../../config/database/connection.php';
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
header('Content-Type: application/json');



// Start session if needed
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(["status"=>"error","message"=>"Please sign in to assign shifts."]);
    exit;
}


// Get POST data
$employee_id = $_POST['employee_id'] ?? '';
$work_date   = $_POST['work_date'] ?? '';
$shift_id    = $_POST['shift_id'] ?? null;

if (!$employee_id || !$work_date) {
    echo json_encode(["status"=>"error","message"=>"Missing data"]);
    exit;
}

// A department-scoped manager may only change schedules for employees in their department.
if (($_SESSION['permissions']['schedule.manage'] ?? null) === 'department') {
    $mainConn = $conn;
    include __DIR__ . '/../../config/database/connection.php';
    $employeeConn = $conn;
    $employeeDepartment = null;
    $employeeStmt = $employeeConn->prepare('SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1');
    if ($employeeStmt) {
        $employeeStmt->bind_param('s', $employee_id);
        $employeeStmt->execute();
        $employeeDepartment = $employeeStmt->get_result()->fetch_assoc()['department_id'] ?? null;
        $employeeStmt->close();
    }
    $conn = $mainConn;
    if ($employeeDepartment === null || (string) $employeeDepartment !== (string) ($_SESSION['department_id'] ?? '')) {
        http_response_code(403);
        echo json_encode(["status"=>"error","message"=>"You can only assign shifts to employees in your department."]);
        exit;
    }
}

// Normalize shift_id: a shift id, 'rest' (rest day) or null (nothing scheduled)
if ($shift_id === "" || strtolower((string)$shift_id) === "null") {
    $shift_id = null;
}

// The HR3 schedule rules (app/Support/hr3_time.php): no shift on approved leave, none on a day with a clock-in or an
// approved payroll, at least min_rest_hours between shifts, past days only by HR; a shift on a rest day or a 7th day
// in a row is rest-day work (premium in payroll).
require_once __DIR__ . '/../../app/Support/hr3_time.php';
if (!in_array(hr_scope('schedule.manage'), ['department', 'all'], true)) {
    http_response_code(403);
    echo json_encode(["status"=>"error","message"=>"You do not manage schedules."]);
    exit;
}
$saved = hr3_schedule_save((string) $employee_id, (string) $work_date, $shift_id === null ? null : (string) $shift_id);
if (!$saved['saved']) {
    http_response_code(422);
    echo json_encode(["status"=>"error","message"=>implode(' ', $saved['errors'])]);
    exit;
}
hr3_schedule_changed($employee_id, $work_date); // one message per employee and week, sent at the end
hr3_audit('shift.schedule.save', ['description' => 'Schedule of ' . $work_date . ': ' . ($shift_id === null ? 'removed' : ($shift_id === 'rest' ? 'rest day' : 'shift')),
    'details' => ['employee_id' => $employee_id, 'work_date' => $work_date, 'shift_id' => $shift_id, 'rest_day_work' => $saved['rest_day_work'], 'warnings' => $saved['warnings']]]);



// The employee hears about the change through the schedule notification above: the bell, email and Discord
// (tools/cron/discord_notifications.php sends notifications to linked Discord accounts), once per week of changes.
echo json_encode(["status"=>"success","message"=>"Schedule saved","rest_day_work"=>$saved['rest_day_work'],"warnings"=>$saved['warnings']]);
