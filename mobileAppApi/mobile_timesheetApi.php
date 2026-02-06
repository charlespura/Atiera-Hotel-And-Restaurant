<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);
// Include mobile heartbeat file
require_once '../config/mobile_heartbeat.php';

// Update heartbeat for this mobile API endpoint with PHP filename
updateMobileApiHeartbeat('Mobile Timesheet API', 'success', null, 'mobile_timesheetApi.php');

include __DIR__ . '/../dbconnection/dbEmployee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php'; // Timesheet DB
$mainConn = $conn;

// --------------------
// Get user_id from GET or POST
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;
$year   = $_GET['year'] ?? $_POST['year'] ?? null;
$month  = $_GET['month'] ?? $_POST['month'] ?? null;

if (!$userId) {
    echo json_encode(['status'=>'error', 'message'=>'User ID required']);
    exit();
}

// --------------------
// Fetch employee info
// --------------------
$empQuery = $empConn->query("
    SELECT employee_id, CONCAT(first_name,' ',last_name) AS fullname
    FROM employees
    WHERE user_id = '$userId'
");
$employee = $empQuery->fetch_assoc();

if (!$employee) {
    echo json_encode(['status'=>'error', 'message'=>'Employee not found']);
    exit();
}

$employeeId = $employee['employee_id'];

// --------------------
// Optional: filter by month/year
// --------------------
$dateFilter = '';
if ($year && $month) {
    $monthStart = date('Y-m-01', strtotime("$year-$month-01"));
    $monthEnd   = date('Y-m-t', strtotime($monthStart));
    $dateFilter = " AND t.period_start BETWEEN '$monthStart' AND '$monthEnd'";
}

// --------------------
// Fetch timesheets
// --------------------
$sql = "
SELECT t.period_start, t.period_end, t.total_hours, t.overtime_hours,
       t.undertime_hours, t.break_hours, t.status, t.remarks,
       s.shift_code, s.start_time AS shift_start, s.end_time AS shift_end
FROM timesheet t
LEFT JOIN employee_schedules es ON t.schedule_id = es.schedule_id
LEFT JOIN shifts s ON es.shift_id = s.shift_id
WHERE t.user_id = '$userId' $dateFilter
ORDER BY t.period_start ASC
";

$result = $mainConn->query($sql);

// Check if query was successful
if (!$result) {
    // Query failed - return error
    echo json_encode([
        'status' => 'error',
        'message' => 'Database query failed: ' . $mainConn->error
    ]);
    exit();
}

$timesheets = [];

// Check if there are any rows
if ($result->num_rows > 0) {
    // Function to convert decimal hours to "H hrs M mins"
    function formatHours($decimalHours) {
        if ($decimalHours == 0 || $decimalHours == null) {
            return "0";
        }
        $hours = floor($decimalHours);
        $minutes = round(($decimalHours - $hours) * 60);
        return ($hours > 0 ? $hours . ' hr' . ($hours > 1 ? 's ' : ' ') : '') . 
               ($minutes > 0 ? $minutes . ' min' : '');
    }

    while ($row = $result->fetch_assoc()) {
        $timesheets[] = [
            'period_start'    => $row['period_start'],
            'period_end'      => $row['period_end'],
            'total_hours'     => formatHours(floatval($row['total_hours'])),
            'overtime_hours'  => formatHours(floatval($row['overtime_hours'])),
            'undertime_hours' => formatHours(floatval($row['undertime_hours'])),
            'break_hours'     => formatHours(floatval($row['break_hours'])),
            'status'          => $row['status'],
            'remarks'         => $row['remarks'],
            'shift_code'      => $row['shift_code'] ?? 'Off',
            'shift_time'      => ($row['shift_start'] && $row['shift_end']) ? $row['shift_start'].'-'.$row['shift_end'] : ''
        ];
    }
    
    // Return success with timesheets
    echo json_encode([
        'status'     => 'success',
        'employee'   => $employee,
        'timesheets' => $timesheets,
        'message'    => 'Timesheet data retrieved successfully'
    ]);
} else {
    // No timesheet records found - return empty array but still success
    echo json_encode([
        'status'     => 'success',
        'employee'   => $employee,
        'timesheets' => [], // Empty array
        'message'    => 'No timesheet records found for this user'
    ]);
}

// Close connections (optional)
$mainConn->close();
$empConn->close();
?>