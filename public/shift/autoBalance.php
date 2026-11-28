<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start(); 
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
$shiftConn = $conn;

// Get POST values
$department_id = $_POST['department_id'];
$position_id = $_POST['position_id'];
$start_date = $_POST['start_date'];
$duration_days = intval($_POST['duration_days']);

// Fetch employees
$empStmt = $empConn->prepare("SELECT employee_id, first_name, last_name FROM employees WHERE department_id=? AND position_id=? AND status=1");
$empStmt->bind_param("ss", $department_id, $position_id);
$empStmt->execute();
$employees = $empStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Fetch shifts
$shiftsResult = $shiftConn->query("SELECT * FROM shifts ORDER BY is_overnight ASC"); 
$shifts = [];
while($row = $shiftsResult->fetch_assoc()){
    $shifts[] = $row;
}

// Function to insert schedule
function insertSchedule($shiftConn, $employee_id, $shift_id, $work_date) {
    $stmt = $shiftConn->prepare("INSERT INTO employee_schedules (employee_id, shift_id, work_date, status, created_at, updated_at) VALUES (?, ?, ?, 'scheduled', NOW(), NOW())");
    $stmt->bind_param("sss", $employee_id, $shift_id, $work_date);
    if ($stmt->execute()) {
        hr3_schedule_changed($employee_id, $work_date); // one message per employee and week
    }
}

// Track previous shift to avoid consecutive overnight shifts
$previousShifts = [];

// Loop employees and days
for($i = 0; $i < $duration_days; $i++){
    $date = date('Y-m-d', strtotime("$start_date +$i days"));
    foreach($employees as $emp){
        $emp_id = $emp['employee_id'];

        $availableShifts = $shifts;
        if(isset($previousShifts[$emp_id]) && $previousShifts[$emp_id]['is_overnight']){
            $availableShifts = array_filter($shifts, fn($s) => $s['is_overnight'] == 0);
        }

        $shiftIndex = $i % count($availableShifts);
        $shiftToAssign = array_values($availableShifts)[$shiftIndex];

        insertSchedule($shiftConn, $emp_id, $shiftToAssign['shift_id'], $date);
        $previousShifts[$emp_id] = $shiftToAssign;
    }
}

// $message and feedback display removed
?>
