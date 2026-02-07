<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include mobile heartbeat file
require_once '../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile Shift API', 'success', null, 'mobile_shiftApi.php');

// --------------------
// Include databases
// --------------------
include __DIR__ . '/../dbconnection/dbEmployee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';     // Shifts DB
$shiftConn = $conn;

// --------------------
// Get user_id from request
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;

if (!$userId) {
    echo json_encode(['error' => 'User ID is required']);
    exit();
}

// --------------------
// Fetch employee info with role
// --------------------
$empQuery = $empConn->query("
    SELECT 
        e.*, 
        d.name AS department_name,
        d.department_id
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    WHERE e.user_id = '$userId'
");

$employee = $empQuery->fetch_assoc();

if (!$employee) {
    echo json_encode(['error' => 'Employee not found']);
    exit();
}

$employeeId = $employee['employee_id'];
$departmentId = $employee['department_id'] ?? null;

// --------------------
// Get user role from main DB
// --------------------
$roleQuery = $shiftConn->query("
    SELECT r.name AS role_name
    FROM user_roles ur
    LEFT JOIN roles r ON ur.role_id = r.role_id
    WHERE ur.user_id = '$userId'
    LIMIT 1
");

if (!$roleQuery) {
    echo json_encode(['error' => 'Role query failed: ' . $shiftConn->error]);
    exit();
}

$roleData = $roleQuery->fetch_assoc();
$role = $roleData['role_name'] ?? 'Employee';

// Add role to employee data
$employee['role_name'] = $role;

// --------------------
// Helper function for safe queries
// --------------------
function safeQuery($conn, $sql) {
    $result = $conn->query($sql);
    if (!$result) {
        error_log("Query failed: " . $conn->error . " SQL: " . $sql);
        return false;
    }
    return $result;
}

// --------------------
// Get date range parameters
// --------------------
$year  = $_GET['year']  ?? date('Y');
$month = $_GET['month'] ?? date('m');
$week_start = $_GET['week_start'] ?? null;

// If week_start provided, calculate week range
if ($week_start) {
    $week_start = date('Y-m-d', strtotime($week_start));
    $week_end = date('Y-m-d', strtotime("$week_start +6 days"));
    $dateFilter = "AND work_date BETWEEN '$week_start' AND '$week_end'";
    $dateType = 'week';
} else {
    // Default to current month
    $month_start = date('Y-m-01', strtotime("$year-$month-01"));
    $month_end   = date('Y-m-t', strtotime($month_start));
    $dateFilter = "AND work_date BETWEEN '$month_start' AND '$month_end'";
    $dateType = 'month';
}

// --------------------
// Fetch shifts master list
// --------------------
$shiftsArray = [];
$shiftsResult = safeQuery($shiftConn, "SELECT shift_id, shift_code, start_time, end_time FROM shifts ORDER BY start_time");
if ($shiftsResult) {
    while ($row = $shiftsResult->fetch_assoc()) {
        $shiftsArray[$row['shift_id']] = $row;
    }
}

// Initialize response array
$response = [
    'employee' => $employee,
    'role' => $role,
    'date_range' => [
        'type' => $dateType,
        'start' => $week_start ?? $month_start ?? null,
        'end' => $week_end ?? $month_end ?? null
    ]
];

// --------------------
// ROLE-BASED SHIFT DATA
// --------------------
if ($role === 'Admin') {
    // ADMIN - View all schedules across the organization
    
    // Get filter parameters for admin
    $filter_dept = $_GET['department'] ?? null;
    $filter_position = $_GET['position'] ?? null;
    
    // Build employee filter
    $empFilter = '';
    $empJoin = '';
    
    if ($filter_dept) {
        $empFilter .= " AND e.department_id = '" . $empConn->real_escape_string($filter_dept) . "'";
        $empJoin = "JOIN hr3_employeedbhr3.employees e ON es.employee_id = e.employee_id";
    }
    
    if ($filter_position) {
        $empFilter .= " AND e.position_id = '" . $empConn->real_escape_string($filter_position) . "'";
        $empJoin = $empJoin ?: "JOIN hr3_employeedbhr3.employees e ON es.employee_id = e.employee_id";
    }
    
    // Get all scheduled employees for the date range
    $scheduledEmployees = [];
    $schedulesQuery = safeQuery($shiftConn, "
        SELECT DISTINCT es.employee_id
        FROM employee_schedules es
        $empJoin
        WHERE 1=1 $dateFilter $empFilter
        ORDER BY es.work_date
    ");
    
    if ($schedulesQuery) {
        while ($row = $schedulesQuery->fetch_assoc()) {
            $scheduledEmployees[] = $row['employee_id'];
        }
    }
    
    // Get employee details for scheduled employees
    $employeeDetails = [];
    if (!empty($scheduledEmployees)) {
        $empIds = "'" . implode("','", array_map([$empConn, 'real_escape_string'], $scheduledEmployees)) . "'";
        $empDetailsQuery = safeQuery($empConn, "
            SELECT 
                e.employee_id,
                e.employee_code,
                CONCAT(e.first_name, ' ', e.last_name) AS fullname,
                d.name AS department_name,
                p.title AS position_name
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.department_id
            LEFT JOIN positions p ON e.position_id = p.position_id
            WHERE e.employee_id IN ($empIds)
            ORDER BY e.first_name, e.last_name
        ");
        
        if ($empDetailsQuery) {
            while ($row = $empDetailsQuery->fetch_assoc()) {
                $employeeDetails[$row['employee_id']] = $row;
            }
        }
    }
    
    // Get all schedules for the filtered employees
    $allSchedules = [];
    if (!empty($scheduledEmployees)) {
        $empIdsString = "'" . implode("','", array_map([$shiftConn, 'real_escape_string'], $scheduledEmployees)) . "'";
        $schedulesResult = safeQuery($shiftConn, "
            SELECT es.employee_id, es.work_date, es.shift_id, es.notes
            FROM employee_schedules es
            WHERE es.employee_id IN ($empIdsString) $dateFilter
            ORDER BY es.employee_id, es.work_date
        ");
        
        if ($schedulesResult) {
            while ($row = $schedulesResult->fetch_assoc()) {
                $allSchedules[$row['employee_id']][$row['work_date']] = [
                    'shift_id' => $row['shift_id'],
                    'notes' => $row['notes'] ?? ''
                ];
            }
        }
    }
    
    // Format the response
    $schedules = [];
    foreach ($employeeDetails as $empId => $empInfo) {
        $employeeSchedules = [];
        
        // Generate dates for the range
        if ($dateType === 'week') {
            $current = strtotime($week_start);
            $end = strtotime($week_end);
            while ($current <= $end) {
                $date = date('Y-m-d', $current);
                $schedule = $allSchedules[$empId][$date] ?? null;
                
                if ($schedule) {
                    $shiftId = $schedule['shift_id'];
                    $shiftCode = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                        strtoupper($shiftsArray[$shiftId]['shift_code']) : 'Off';
                    $shiftTime = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                        $shiftsArray[$shiftId]['start_time'] . ' - ' . $shiftsArray[$shiftId]['end_time'] : '';
                } else {
                    $shiftCode = 'Off';
                    $shiftTime = '';
                }
                
                $employeeSchedules[] = [
                    'work_date' => $date,
                    'shift_code' => $shiftCode,
                    'shift_time' => $shiftTime,
                    'note' => $schedule['notes'] ?? ''
                ];
                
                $current = strtotime('+1 day', $current);
            }
        } else {
            // For month view, return all schedules
            if (isset($allSchedules[$empId])) {
                foreach ($allSchedules[$empId] as $date => $schedule) {
                    $shiftId = $schedule['shift_id'];
                    $shiftCode = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                        strtoupper($shiftsArray[$shiftId]['shift_code']) : 'Off';
                    $shiftTime = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                        $shiftsArray[$shiftId]['start_time'] . ' - ' . $shiftsArray[$shiftId]['end_time'] : '';
                    
                    $employeeSchedules[] = [
                        'work_date' => $date,
                        'shift_code' => $shiftCode,
                        'shift_time' => $shiftTime,
                        'note' => $schedule['notes'] ?? ''
                    ];
                }
            }
        }
        
        $schedules[] = [
            'employee' => $empInfo,
            'schedules' => $employeeSchedules
        ];
    }
    
    $response['schedules'] = $schedules;
    $response['filter'] = [
        'department' => $filter_dept,
        'position' => $filter_position
    ];
    
} elseif ($role === 'Manager') {
    // MANAGER - View schedules for their department only
    
    if (!$departmentId) {
        $response['error'] = 'Manager is not assigned to a department';
        echo json_encode($response);
        exit();
    }
    
    // Get filter parameters for manager
    $filter_position = $_GET['position'] ?? null;
    
    // Get employees in manager's department
    $departmentEmployees = [];
    $empQueryStr = "
        SELECT 
            e.employee_id,
            e.employee_code,
            CONCAT(e.first_name, ' ', e.last_name) AS fullname,
            d.name AS department_name,
            p.title AS position_name
        FROM employees e
        LEFT JOIN departments d ON e.department_id = d.department_id
        LEFT JOIN positions p ON e.position_id = p.position_id
        WHERE e.department_id = '" . $empConn->real_escape_string($departmentId) . "'
    ";
    
    if ($filter_position) {
        $empQueryStr .= " AND e.position_id = '" . $empConn->real_escape_string($filter_position) . "'";
    }
    
    $empQueryStr .= " ORDER BY e.first_name, e.last_name";
    
    $empDetailsQuery = safeQuery($empConn, $empQueryStr);
    if ($empDetailsQuery) {
        while ($row = $empDetailsQuery->fetch_assoc()) {
            $departmentEmployees[$row['employee_id']] = $row;
        }
    }
    
    // Get all schedules for department employees
    $departmentSchedules = [];
    if (!empty($departmentEmployees)) {
        $empIds = array_keys($departmentEmployees);
        $empIdsString = "'" . implode("','", array_map([$shiftConn, 'real_escape_string'], $empIds)) . "'";
        
        $schedulesResult = safeQuery($shiftConn, "
            SELECT es.employee_id, es.work_date, es.shift_id, es.notes
            FROM employee_schedules es
            WHERE es.employee_id IN ($empIdsString) $dateFilter
            ORDER BY es.employee_id, es.work_date
        ");
        
        if ($schedulesResult) {
            while ($row = $schedulesResult->fetch_assoc()) {
                $departmentSchedules[$row['employee_id']][$row['work_date']] = [
                    'shift_id' => $row['shift_id'],
                    'notes' => $row['notes'] ?? ''
                ];
            }
        }
    }
    
    // Format the response
    $schedules = [];
    foreach ($departmentEmployees as $empId => $empInfo) {
        $employeeSchedules = [];
        
        // Generate dates for the range
        if ($dateType === 'week') {
            $current = strtotime($week_start);
            $end = strtotime($week_end);
            while ($current <= $end) {
                $date = date('Y-m-d', $current);
                $schedule = $departmentSchedules[$empId][$date] ?? null;
                
                if ($schedule) {
                    $shiftId = $schedule['shift_id'];
                    $shiftCode = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                        strtoupper($shiftsArray[$shiftId]['shift_code']) : 'Off';
                    $shiftTime = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                        $shiftsArray[$shiftId]['start_time'] . ' - ' . $shiftsArray[$shiftId]['end_time'] : '';
                } else {
                    $shiftCode = 'Off';
                    $shiftTime = '';
                }
                
                $employeeSchedules[] = [
                    'work_date' => $date,
                    'shift_code' => $shiftCode,
                    'shift_time' => $shiftTime,
                    'note' => $schedule['notes'] ?? ''
                ];
                
                $current = strtotime('+1 day', $current);
            }
        } else {
            // For month view, return all schedules
            if (isset($departmentSchedules[$empId])) {
                foreach ($departmentSchedules[$empId] as $date => $schedule) {
                    $shiftId = $schedule['shift_id'];
                    $shiftCode = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                        strtoupper($shiftsArray[$shiftId]['shift_code']) : 'Off';
                    $shiftTime = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                        $shiftsArray[$shiftId]['start_time'] . ' - ' . $shiftsArray[$shiftId]['end_time'] : '';
                    
                    $employeeSchedules[] = [
                        'work_date' => $date,
                        'shift_code' => $shiftCode,
                        'shift_time' => $shiftTime,
                        'note' => $schedule['notes'] ?? ''
                    ];
                }
            }
        }
        
        $schedules[] = [
            'employee' => $empInfo,
            'schedules' => $employeeSchedules
        ];
    }
    
    $response['schedules'] = $schedules;
    $response['department'] = [
        'id' => $departmentId,
        'name' => $employee['department_name']
    ];
    $response['filter'] = [
        'position' => $filter_position
    ];
    
} else {
    // EMPLOYEE - View only their own schedule
    
    $schedules = [];
    
    // Get employee's schedules
    $res = safeQuery($shiftConn, "
        SELECT employee_id, shift_id, work_date, notes 
        FROM employee_schedules 
        WHERE employee_id = '$employeeId' $dateFilter
        ORDER BY work_date ASC
    ");
    
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $shiftId = $row['shift_id'];
            $shiftCode = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                strtoupper($shiftsArray[$shiftId]['shift_code']) : 'Off';
            $shiftTime = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                $shiftsArray[$shiftId]['start_time'] . ' - ' . $shiftsArray[$shiftId]['end_time'] : '';
            
            $schedules[] = [
                'work_date'  => $row['work_date'],
                'shift_code' => $shiftCode,
                'shift_time' => $shiftTime,
                'note'       => $row['notes'] ?? ''
            ];
        }
    }
    
    // If no schedules, return a default "Off" schedule for today
    if (empty($schedules) && $dateType === 'month') {
        $today = date('Y-m-d');
        if (strtotime($today) >= strtotime($month_start) && strtotime($today) <= strtotime($month_end)) {
            $schedules[] = [
                'work_date'  => $today,
                'shift_code' => 'Off',
                'shift_time' => '',
                'note'       => 'No schedule assigned'
            ];
        }
    }
    
    $response['schedules'] = $schedules;
}

// --------------------
// Add shift master data for reference
// --------------------
$response['shift_master'] = [];
foreach ($shiftsArray as $shiftId => $shift) {
    $response['shift_master'][] = [
        'shift_id' => $shiftId,
        'shift_code' => strtoupper($shift['shift_code']),
        'start_time' => $shift['start_time'],
        'end_time' => $shift['end_time']
    ];
}

// --------------------
// Add summary stats for Admin/Manager
// --------------------
if ($role === 'Admin' || $role === 'Manager') {
    $totalEmployees = count($schedules ?? []);
    $totalScheduled = 0;
    $scheduledToday = 0;
    
    $today = date('Y-m-d');
    
    // Count scheduled employees
    if (isset($response['schedules'])) {
        foreach ($response['schedules'] as $employeeSchedule) {
            if (!empty($employeeSchedule['schedules'])) {
                $totalScheduled++;
                
                // Check if scheduled today
                foreach ($employeeSchedule['schedules'] as $schedule) {
                    if ($schedule['work_date'] === $today && $schedule['shift_code'] !== 'Off') {
                        $scheduledToday++;
                        break;
                    }
                }
            }
        }
    }
    
    $response['summary'] = [
        'total_employees' => $totalEmployees,
        'scheduled_employees' => $totalScheduled,
        'scheduled_today' => $scheduledToday,
        'unscheduled_today' => max(0, $totalEmployees - $scheduledToday)
    ];
}

// --------------------
// Return JSON
// --------------------
echo json_encode($response);