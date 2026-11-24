<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['employee_id'])) {
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

$employee_id = $_GET['employee_id'] ?? $_SESSION['employee_id'];
$month = $_GET['month'] ?? date('m');
$year = $_GET['year'] ?? date('Y');

include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn;

// Get month start and end
$month_start = date('Y-m-01', strtotime("$year-$month-01"));
$month_end = date('Y-m-t', strtotime($month_start));

// Get employee info
$employeeRes = $empConn->query("SELECT CONCAT(first_name,' ',last_name) AS fullname FROM employees WHERE employee_id = '{$employee_id}'");
$employee = $employeeRes->fetch_assoc();

// Get shifts
$shiftsArray = [];
$shiftsResult = $shiftConn->query("SELECT shift_id, shift_code, start_time, end_time FROM shifts");
while ($row = $shiftsResult->fetch_assoc()) {
    $shiftsArray[$row['shift_id']] = $row;
}

// Get schedules
$schedules = [];
$res = $shiftConn->query("SELECT employee_id, shift_id, work_date, notes FROM employee_schedules WHERE employee_id='{$employee_id}' AND work_date BETWEEN '$month_start' AND '$month_end'");
while ($row = $res->fetch_assoc()) {
    $schedules[$row['work_date']] = $row;
}

// Get leaves
$leaves = [];
$resLeaves = $shiftConn->query("SELECT start_date, end_date FROM leave_requests WHERE employee_id='{$employee_id}' AND status='Approved' AND ((start_date BETWEEN '$month_start' AND '$month_end') OR (end_date BETWEEN '$month_start' AND '$month_end') OR ('$month_start' BETWEEN start_date AND end_date))");
while ($row = $resLeaves->fetch_assoc()) {
    $start = strtotime($row['start_date']);
    $end = strtotime($row['end_date']);
    while ($start <= $end) {
        $leaves[date('Y-m-d', $start)] = true;
        $start = strtotime('+1 day', $start);
    }
}

// Get holidays
$holidays = [];
$holidaysRes = $shiftConn->query("
    SELECT h.*, ht.type_name, ht.is_paid
    FROM holidays h
    JOIN holiday_types ht ON h.holiday_type_id = ht.holiday_type_id
    WHERE h.holiday_date BETWEEN '$month_start' AND '$month_end'
    AND h.status = 'Active'
");
while ($row = $holidaysRes->fetch_assoc()) {
    $holidays[$row['holiday_date']] = $row;
}

// Build events array
$events = [];
$period = new DatePeriod(new DateTime($month_start), new DateInterval('P1D'), (new DateTime($month_end))->modify('+1 day'));

foreach ($period as $dt) {
    $date = $dt->format('Y-m-d');
    $event = [
        'date' => $date,
        'title' => '',
        'description' => '',
        'start_time' => null,
        'end_time' => null,
        'location' => 'Atiera Hotel'
    ];
    
    if (isset($leaves[$date])) {
        $event['title'] = 'On Leave';
        $event['description'] = 'Approved leave';
    } elseif (isset($holidays[$date])) {
        $event['title'] = $holidays[$date]['holiday_name'];
        $event['description'] = $holidays[$date]['type_name'] . ' - ' . ($holidays[$date]['is_paid'] ? 'Paid' : 'Unpaid') . ' Holiday';
        if (!empty($holidays[$date]['description'])) {
            $event['description'] .= "\n" . $holidays[$date]['description'];
        }
    } elseif (isset($schedules[$date])) {
        $shift = $shiftsArray[$schedules[$date]['shift_id']];
        $event['title'] = 'Shift: ' . $shift['shift_code'];
        $event['start_time'] = $shift['start_time'];
        $event['end_time'] = $shift['end_time'];
        $event['description'] = 'Work shift at Atiera Hotel';
        if (!empty($schedules[$date]['notes'])) {
            $event['description'] .= "\nNotes: " . $schedules[$date]['notes'];
        }
    } else {
        $event['title'] = 'Day Off';
        $event['description'] = 'Rest day';
    }
    
    $events[] = $event;
}

echo json_encode(['events' => $events, 'employee_name' => $employee['fullname']]);