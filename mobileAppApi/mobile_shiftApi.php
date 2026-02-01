<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

// --------------------
// Include databases
// --------------------
include __DIR__ . '/../dbconnection/dbEmployee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';     // Shifts DB
$shiftConn = $conn;

// --------------------
// Get user_id and optional month/year from request
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;
$year   = $_GET['year'] ?? date('Y');
$month  = $_GET['month'] ?? date('m');

if (!$userId) {
    echo json_encode(['error' => 'User ID is required']);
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
    echo json_encode(['error' => 'Employee not found']);
    exit();
}

$employeeId = $employee['employee_id'];

// --------------------
// Define month range
// --------------------
$monthStart = date('Y-m-01', strtotime("$year-$month-01"));
$monthEnd   = date('Y-m-t', strtotime($monthStart));

// --------------------
// Fetch shifts
// --------------------
$shiftsArray = [];
$shiftsResult = $shiftConn->query("SELECT shift_id, shift_code, start_time, end_time FROM shifts");
while ($row = $shiftsResult->fetch_assoc()) {
    $shiftsArray[$row['shift_id']] = $row;
}

// --------------------
// Fetch employee schedules
// --------------------
$schedules = [];
$res = $shiftConn->query("
    SELECT employee_id, shift_id, work_date, notes 
    FROM employee_schedules 
    WHERE employee_id = '$employeeId'
      AND work_date BETWEEN '$monthStart' AND '$monthEnd'
");

while ($row = $res->fetch_assoc()) {
    $shiftId = $row['shift_id'];
    $shiftCode = $shiftId && isset($shiftsArray[$shiftId]) ? strtoupper($shiftsArray[$shiftId]['shift_code']) : 'Off';
    $shiftTime = $shiftId && isset($shiftsArray[$shiftId]) ? $shiftsArray[$shiftId]['start_time'].' - '.$shiftsArray[$shiftId]['end_time'] : '';
    
    $schedules[] = [
        'work_date'  => $row['work_date'],
        'shift_code' => $shiftCode,
        'shift_time' => $shiftTime,
        'note'       => $row['notes'] ?? ''
    ];
}

// --------------------
// Return JSON
// --------------------
echo json_encode([
    'employee' => $employee,
    'shifts'   => $schedules
]);
