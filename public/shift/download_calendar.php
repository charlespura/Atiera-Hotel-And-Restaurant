<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_SESSION['employee_id'])) {
    header('Location: ../index.php');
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

// Generate ICS file
$ics_content = "BEGIN:VCALENDAR\r\n";
$ics_content .= "VERSION:2.0\r\n";
$ics_content .= "PRODID:-//Atiera Hotel//Schedule Calendar//EN\r\n";
$ics_content .= "CALSCALE:GREGORIAN\r\n";
$ics_content .= "METHOD:PUBLISH\r\n";
$ics_content .= "X-WR-CALNAME:{$employee['fullname']}'s Schedule\r\n";
$ics_content .= "X-WR-TIMEZONE:Asia/Manila\r\n";

$period = new DatePeriod(new DateTime($month_start), new DateInterval('P1D'), (new DateTime($month_end))->modify('+1 day'));

foreach ($period as $dt) {
    $date = $dt->format('Y-m-d');
    $uid = uniqid() . '@atierahotel.com';
    
    if (isset($leaves[$date])) {
        // Leave event
        $ics_content .= "BEGIN:VEVENT\r\n";
        $ics_content .= "UID:{$uid}\r\n";
        $ics_content .= "DTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\n";
        $ics_content .= "DTSTART;VALUE=DATE:" . date('Ymd', strtotime($date)) . "\r\n";
        $ics_content .= "DTEND;VALUE=DATE:" . date('Ymd', strtotime($date . ' +1 day')) . "\r\n";
        $ics_content .= "SUMMARY:On Leave\r\n";
        $ics_content .= "DESCRIPTION:Approved leave\r\n";
        $ics_content .= "LOCATION:Atiera Hotel\r\n";
        $ics_content .= "STATUS:CONFIRMED\r\n";
        $ics_content .= "SEQUENCE:0\r\n";
        $ics_content .= "END:VEVENT\r\n";
    } elseif (isset($holidays[$date])) {
        // Holiday event
        $ics_content .= "BEGIN:VEVENT\r\n";
        $ics_content .= "UID:{$uid}\r\n";
        $ics_content .= "DTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\n";
        $ics_content .= "DTSTART;VALUE=DATE:" . date('Ymd', strtotime($date)) . "\r\n";
        $ics_content .= "DTEND;VALUE=DATE:" . date('Ymd', strtotime($date . ' +1 day')) . "\r\n";
        $ics_content .= "SUMMARY:" . $holidays[$date]['holiday_name'] . "\r\n";
        $desc = $holidays[$date]['type_name'] . ' - ' . ($holidays[$date]['is_paid'] ? 'Paid' : 'Unpaid') . ' Holiday';
        if (!empty($holidays[$date]['description'])) {
            $desc .= '\n' . $holidays[$date]['description'];
        }
        $ics_content .= "DESCRIPTION:" . $desc . "\r\n";
        $ics_content .= "LOCATION:Atiera Hotel\r\n";
        $ics_content .= "STATUS:CONFIRMED\r\n";
        $ics_content .= "SEQUENCE:0\r\n";
        $ics_content .= "END:VEVENT\r\n";
    } elseif (isset($schedules[$date])) {
        // Shift event
        $shift = $shiftsArray[$schedules[$date]['shift_id']];
        $start_time = date('Ymd\THis', strtotime($date . ' ' . $shift['start_time']));
        $end_time = date('Ymd\THis', strtotime($date . ' ' . $shift['end_time']));
        
        $ics_content .= "BEGIN:VEVENT\r\n";
        $ics_content .= "UID:{$uid}\r\n";
        $ics_content .= "DTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\n";
        $ics_content .= "DTSTART;TZID=Asia/Manila:" . $start_time . "\r\n";
        $ics_content .= "DTEND;TZID=Asia/Manila:" . $end_time . "\r\n";
        $ics_content .= "SUMMARY:Shift " . $shift['shift_code'] . "\r\n";
        $desc = 'Work shift at Atiera Hotel';
        if (!empty($schedules[$date]['notes'])) {
            $desc .= '\nNotes: ' . $schedules[$date]['notes'];
        }
        $ics_content .= "DESCRIPTION:" . $desc . "\r\n";
        $ics_content .= "LOCATION:Atiera Hotel\r\n";
        $ics_content .= "STATUS:CONFIRMED\r\n";
        $ics_content .= "SEQUENCE:0\r\n";
        $ics_content .= "END:VEVENT\r\n";
    } else {
        // Day off event
        $ics_content .= "BEGIN:VEVENT\r\n";
        $ics_content .= "UID:{$uid}\r\n";
        $ics_content .= "DTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\n";
        $ics_content .= "DTSTART;VALUE=DATE:" . date('Ymd', strtotime($date)) . "\r\n";
        $ics_content .= "DTEND;VALUE=DATE:" . date('Ymd', strtotime($date . ' +1 day')) . "\r\n";
        $ics_content .= "SUMMARY:Day Off\r\n";
        $ics_content .= "DESCRIPTION:Rest day\r\n";
        $ics_content .= "LOCATION:Atiera Hotel\r\n";
        $ics_content .= "STATUS:CONFIRMED\r\n";
        $ics_content .= "SEQUENCE:0\r\n";
        $ics_content .= "END:VEVENT\r\n";
    }
}

$ics_content .= "END:VCALENDAR\r\n";

// Set headers for download
header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="schedule_' . $year . '_' . $month . '.ics"');
header('Content-Length: ' . strlen($ics_content));

echo $ics_content;