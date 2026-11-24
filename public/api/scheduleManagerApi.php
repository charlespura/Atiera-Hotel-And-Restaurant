
<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");
// --- Include heartbeat ---
require_once __DIR__ . '/../../config/heartbeatApi.php';

// --- Update heartbeat ---
updateApiHeartbeat('scheduleManagerApi.php');




// --- DB Connections ---
include __DIR__ . '/../../config/database/employee.php'; // employee info
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php'; // shifts and schedules
$shiftConn = $conn;

// --- Load shifts helper ---
function getShifts($conn) {
    $shifts = [];
    $res = $conn->query("SELECT shift_id, shift_code, name AS shift_name, start_time, end_time FROM shifts ORDER BY start_time");
    while ($row = $res->fetch_assoc()) {
        $shifts[$row['shift_id']] = $row;
    }
    return $shifts;
}

// --- GET: Fetch only HR1 department & HR1 Manager schedules ---
$shiftsArray = getShifts($shiftConn);

// 1. Get all HR1 Manager employees
$empRes = $empConn->query("
    SELECT employee_id, first_name, last_name 
    FROM employees e
    JOIN departments d ON e.department_id = d.department_id
    JOIN positions p ON e.position_id = p.position_id
    WHERE d.code = 'Hr1' AND p.title = 'HR1 Manager'
");

$employeeIds = [];
$employeeNames = [];
while ($row = $empRes->fetch_assoc()) {
    $employeeIds[] = $row['employee_id'];
    $employeeNames[$row['employee_id']] = $row['first_name'] . ' ' . $row['last_name'];
}

if (empty($employeeIds)) {
    echo json_encode([]);
    exit;
}

// 2. Fetch schedules for those employees from main DB
$idsStr = "'" . implode("','", $employeeIds) . "'";
$res = $shiftConn->query("
    SELECT * FROM employee_schedules
    WHERE employee_id IN ($idsStr)
    ORDER BY work_date ASC
");

$schedules = [];
while ($row = $res->fetch_assoc()) {
    $row['employee_name'] = $employeeNames[$row['employee_id']] ?? '';
    $row['shift_details'] = $shiftsArray[$row['shift_id']] ?? null;
    $schedules[] = $row;
}

echo json_encode($schedules);
exit;
?>
