<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include mobile heartbeat file
require_once '../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile Timesheet API', 'success', null, 'mobile_timesheetApi.php');

include __DIR__ . '/../dbconnection/dbEmployee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php'; // Timesheet DB
$mainConn = $conn;

// --------------------
// Get parameters
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;
$year   = $_GET['year'] ?? $_POST['year'] ?? null;
$month  = $_GET['month'] ?? $_POST['month'] ?? null;
$employeeId = $_GET['employee_id'] ?? $_POST['employee_id'] ?? null; // For viewing specific employee (admin/manager)
$action = $_GET['action'] ?? $_POST['action'] ?? 'get_timesheets'; // Default action

if (!$userId) {
    echo json_encode(['status'=>'error', 'message'=>'User ID required']);
    exit();
}

// --------------------
// Get user role and info
// --------------------
$roleQuery = $mainConn->query("
    SELECT r.name AS role_name
    FROM user_roles ur
    LEFT JOIN roles r ON ur.role_id = r.role_id
    WHERE ur.user_id = '$userId'
    LIMIT 1
");

$roleData = $roleQuery->fetch_assoc();
$role = $roleData['role_name'] ?? 'Employee';

// Get employee info for the logged-in user
$empQuery = $empConn->query("
    SELECT employee_id, CONCAT(first_name,' ',last_name) AS fullname,
           department_id, position_id
    FROM employees
    WHERE user_id = '$userId'
");
$employee = $empQuery->fetch_assoc();

if (!$employee) {
    echo json_encode(['status'=>'error', 'message'=>'Employee not found']);
    exit();
}

$currentEmployeeId = $employee['employee_id'];
$currentDepartmentId = $employee['department_id'];

// --------------------
// ROUTE BASED ON ACTION
// --------------------
switch ($action) {
    case 'get_timesheets':
        getTimesheets();
        break;
        
    case 'approve_timesheet':
        approveTimesheet();
        break;
        
    case 'reject_timesheet':
        rejectTimesheet();
        break;
        
    case 'bulk_action':
        bulkTimesheetAction();
        break;
        
    case 'get_stats':
        getTimesheetStats();
        break;
        
    case 'get_departments':
        getDepartments();
        break;
        
    default:
        getTimesheets();
        break;
}

// --------------------
// FUNCTION: Get Timesheets with RBAC
// --------------------
function getTimesheets() {
    global $mainConn, $empConn, $userId, $year, $month, $employeeId;
    global $role, $currentEmployeeId, $currentDepartmentId;
    
    // Determine target employee based on role and parameters
    $targetUserId = $userId;
    $targetEmployeeId = $currentEmployeeId;
    
    // If admin/manager is viewing a specific employee
    if (in_array($role, ['Admin', 'Manager']) && !empty($employeeId) && $employeeId != $currentEmployeeId) {
        // Get user_id for the specified employee
        $empCheck = $empConn->query("
            SELECT user_id, employee_id, department_id 
            FROM employees 
            WHERE employee_id = '" . $empConn->real_escape_string($employeeId) . "'
        ");
        
        if ($empCheck && $empCheck->num_rows > 0) {
            $targetEmp = $empCheck->fetch_assoc();
            
            // Check manager permissions
            if ($role === 'Manager') {
                if ($targetEmp['department_id'] != $currentDepartmentId) {
                    echo json_encode([
                        'status' => 'error',
                        'message' => 'You can only view timesheets from your department'
                    ]);
                    exit();
                }
            }
            
            $targetUserId = $targetEmp['user_id'];
            $targetEmployeeId = $targetEmp['employee_id'];
        }
    }
    
    // Get employee info for the target
    $targetEmpQuery = $empConn->query("
        SELECT employee_id, CONCAT(first_name,' ',last_name) AS fullname,
               department_id, position_id
        FROM employees
        WHERE user_id = '$targetUserId'
    ");
    $targetEmployee = $targetEmpQuery->fetch_assoc();
    
    if (!$targetEmployee) {
        echo json_encode(['status'=>'error', 'message'=>'Target employee not found']);
        exit();
    }
    
    // Build date filter
    $dateFilter = '';
    if ($year && $month) {
        $monthStart = date('Y-m-01', strtotime("$year-$month-01"));
        $monthEnd   = date('Y-m-t', strtotime($monthStart));
        $dateFilter = " AND t.period_start BETWEEN '$monthStart' AND '$monthEnd'";
    }
    
    // Build SQL query
    $sql = "
    SELECT t.timesheet_id, t.period_start, t.period_end, t.total_hours, 
           t.overtime_hours, t.undertime_hours, t.break_hours, 
           t.status, t.remarks,
           s.shift_code, s.start_time AS shift_start, s.end_time AS shift_end,
           d.name AS department_name,
           p.title AS position_title
    FROM timesheet t
    LEFT JOIN employee_schedules es ON t.schedule_id = es.schedule_id
    LEFT JOIN shifts s ON es.shift_id = s.shift_id
    LEFT JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
    LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
    LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
    WHERE t.user_id = '$targetUserId' $dateFilter
    ORDER BY t.period_start DESC
    ";
    
    $result = $mainConn->query($sql);
    
    if (!$result) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Database query failed: ' . $mainConn->error
        ]);
        exit();
    }
    
    $timesheets = [];
    
    if ($result->num_rows > 0) {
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
                'timesheet_id'    => $row['timesheet_id'],
                'period_start'    => $row['period_start'],
                'period_end'      => $row['period_end'],
                'total_hours'     => formatHours(floatval($row['total_hours'])),
                'overtime_hours'  => formatHours(floatval($row['overtime_hours'])),
                'undertime_hours' => formatHours(floatval($row['undertime_hours'])),
                'break_hours'     => formatHours(floatval($row['break_hours'])),
                'status'          => $row['status'],
                'remarks'         => $row['remarks'],
                'shift_code'      => $row['shift_code'] ?? 'Off',
                'shift_time'      => ($row['shift_start'] && $row['shift_end']) ? 
                                     substr($row['shift_start'], 0, 5).'-'.substr($row['shift_end'], 0, 5) : '',
                'department'      => $row['department_name'] ?? 'N/A',
                'position'        => $row['position_title'] ?? 'N/A',
                'can_edit'        => in_array($role, ['Admin', 'Manager']) && !in_array($row['status'], ['Approved', 'Rejected'])
            ];
        }
        
        echo json_encode([
            'status'     => 'success',
            'role'       => $role,
            'employee'   => $targetEmployee,
            'timesheets' => $timesheets,
            'can_edit'   => in_array($role, ['Admin', 'Manager']),
            'message'    => 'Timesheet data retrieved successfully'
        ]);
    } else {
        echo json_encode([
            'status'     => 'success',
            'role'       => $role,
            'employee'   => $targetEmployee,
            'timesheets' => [],
            'can_edit'   => in_array($role, ['Admin', 'Manager']),
            'message'    => 'No timesheet records found'
        ]);
    }
}

// --------------------
// FUNCTION: Approve Timesheet
// --------------------
function approveTimesheet() {
    global $mainConn, $empConn, $userId;
    global $role, $currentEmployeeId, $currentDepartmentId;
    
    if (!in_array($role, ['Admin', 'Manager'])) {
        echo json_encode(['status' => 'error', 'message' => 'Permission denied']);
        exit();
    }
    
    $timesheetId = $_POST['timesheet_id'] ?? $_GET['timesheet_id'] ?? null;
    
    if (!$timesheetId) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet ID required']);
        exit();
    }
    
    // Get timesheet info to check permissions
    $timesheetQuery = $mainConn->query("
        SELECT t.*, e.department_id, e.employee_id
        FROM timesheet t
        JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
        WHERE t.timesheet_id = '" . $mainConn->real_escape_string($timesheetId) . "'
    ");
    
    if (!$timesheetQuery || $timesheetQuery->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet not found']);
        exit();
    }
    
    $timesheet = $timesheetQuery->fetch_assoc();
    
    // Check manager permissions
    if ($role === 'Manager' && $timesheet['department_id'] != $currentDepartmentId) {
        echo json_encode(['status' => 'error', 'message' => 'You can only approve timesheets from your department']);
        exit();
    }
    
    // Check if already finalized
    if (in_array($timesheet['status'], ['Approved', 'Rejected'])) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet already finalized']);
        exit();
    }
    
    // Update timesheet
    $stmt = $mainConn->prepare("UPDATE timesheet SET status = 'Approved', approved_by = ?, approved_at = NOW() WHERE timesheet_id = ?");
    $stmt->bind_param('ss', $userId, $timesheetId);
    
    if ($stmt->execute()) {
        // Log the action
        logTimesheetAction($timesheetId, $timesheet['employee_id'], 'Approved', $userId);
        
        echo json_encode([
            'status' => 'success',
            'message' => 'Timesheet approved successfully',
            'new_status' => 'Approved'
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $stmt->error]);
    }
    
    $stmt->close();
}

// --------------------
// FUNCTION: Reject Timesheet
// --------------------
function rejectTimesheet() {
    global $mainConn, $empConn, $userId;
    global $role, $currentEmployeeId, $currentDepartmentId;
    
    if (!in_array($role, ['Admin', 'Manager'])) {
        echo json_encode(['status' => 'error', 'message' => 'Permission denied']);
        exit();
    }
    
    $timesheetId = $_POST['timesheet_id'] ?? $_GET['timesheet_id'] ?? null;
    
    if (!$timesheetId) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet ID required']);
        exit();
    }
    
    // Get timesheet info to check permissions
    $timesheetQuery = $mainConn->query("
        SELECT t.*, e.department_id, e.employee_id
        FROM timesheet t
        JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
        WHERE t.timesheet_id = '" . $mainConn->real_escape_string($timesheetId) . "'
    ");
    
    if (!$timesheetQuery || $timesheetQuery->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet not found']);
        exit();
    }
    
    $timesheet = $timesheetQuery->fetch_assoc();
    
    // Check manager permissions
    if ($role === 'Manager' && $timesheet['department_id'] != $currentDepartmentId) {
        echo json_encode(['status' => 'error', 'message' => 'You can only reject timesheets from your department']);
        exit();
    }
    
    // Check if already finalized
    if (in_array($timesheet['status'], ['Approved', 'Rejected'])) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet already finalized']);
        exit();
    }
    
    // Update timesheet
    $stmt = $mainConn->prepare("UPDATE timesheet SET status = 'Rejected', rejected_by = ?, rejected_at = NOW() WHERE timesheet_id = ?");
    $stmt->bind_param('ss', $userId, $timesheetId);
    
    if ($stmt->execute()) {
        // Log the action
        logTimesheetAction($timesheetId, $timesheet['employee_id'], 'Rejected', $userId);
        
        echo json_encode([
            'status' => 'success',
            'message' => 'Timesheet rejected successfully',
            'new_status' => 'Rejected'
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $stmt->error]);
    }
    
    $stmt->close();
}

// --------------------
// FUNCTION: Bulk Timesheet Action
// --------------------
function bulkTimesheetAction() {
    global $mainConn, $empConn, $userId;
    global $role, $currentEmployeeId, $currentDepartmentId;
    
    if (!in_array($role, ['Admin', 'Manager'])) {
        echo json_encode(['status' => 'error', 'message' => 'Permission denied']);
        exit();
    }
    
    $action = $_POST['action'] ?? $_GET['action'] ?? '';
    $timesheetIds = $_POST['timesheet_ids'] ?? $_GET['timesheet_ids'] ?? [];
    
    if (!in_array($action, ['Approved', 'Rejected'])) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
        exit();
    }
    
    if (empty($timesheetIds)) {
        echo json_encode(['status' => 'error', 'message' => 'No timesheets selected']);
        exit();
    }
    
    // Convert to array if it's a comma-separated string
    if (is_string($timesheetIds)) {
        $timesheetIds = explode(',', $timesheetIds);
    }
    
    // For managers, verify all timesheets are from their department
    if ($role === 'Manager') {
        $escapedIds = array_map(function($id) use ($mainConn) {
            return "'" . $mainConn->real_escape_string($id) . "'";
        }, $timesheetIds);
        $idsList = implode(',', $escapedIds);
        
        $checkQuery = $mainConn->query("
            SELECT COUNT(*) as invalid_count
            FROM timesheet t
            JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
            WHERE t.timesheet_id IN ($idsList)
            AND e.department_id != '" . $mainConn->real_escape_string($currentDepartmentId) . "'
        ");
        
        $checkResult = $checkQuery->fetch_assoc();
        if ($checkResult['invalid_count'] > 0) {
            echo json_encode(['status' => 'error', 'message' => 'Cannot process timesheets from other departments']);
            exit();
        }
    }
    
    // Update all timesheets
    $escapedIds = array_map(function($id) use ($mainConn) {
        return "'" . $mainConn->real_escape_string($id) . "'";
    }, $timesheetIds);
    $idsList = implode(',', $escapedIds);
    
    if ($action === 'Approved') {
        $updateSql = "UPDATE timesheet SET status = 'Approved', approved_by = '$userId', approved_at = NOW() WHERE timesheet_id IN ($idsList) AND status NOT IN ('Approved', 'Rejected')";
    } else {
        $updateSql = "UPDATE timesheet SET status = 'Rejected', rejected_by = '$userId', rejected_at = NOW() WHERE timesheet_id IN ($idsList) AND status NOT IN ('Approved', 'Rejected')";
    }
    
    if ($mainConn->query($updateSql)) {
        $affectedRows = $mainConn->affected_rows;
        
        // Log bulk action
        logBulkTimesheetAction($timesheetIds, $action, $userId);
        
        echo json_encode([
            'status' => 'success',
            'message' => "$affectedRows timesheet(s) $action successfully",
            'count' => $affectedRows
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $mainConn->error]);
    }
}

// --------------------
// FUNCTION: Get Timesheet Statistics
// --------------------
function getTimesheetStats() {
    global $mainConn, $empConn, $userId, $year, $month;
    global $role, $currentEmployeeId, $currentDepartmentId;
    
    $today = date('Y-m-d');
    $monthStart = $year && $month ? date('Y-m-01', strtotime("$year-$month-01")) : date('Y-m-01');
    $monthEnd = $year && $month ? date('Y-m-t', strtotime($monthStart)) : date('Y-m-t');
    
    $stats = [];
    
    // Build department filter for managers
    $deptFilter = '';
    if ($role === 'Manager') {
        $deptFilter = " AND e.department_id = '" . $empConn->real_escape_string($currentDepartmentId) . "'";
    }
    
    if ($role === 'Employee') {
        // Employee only sees their own stats
        $sql = "
            SELECT 
                COUNT(CASE WHEN status = 'Approved' THEN 1 END) as approved,
                COUNT(CASE WHEN status = 'Pending' THEN 1 END) as pending,
                COUNT(CASE WHEN status = 'Rejected' THEN 1 END) as rejected,
                COALESCE(SUM(total_hours), 0) as total_hours,
                COALESCE(SUM(overtime_hours), 0) as total_overtime,
                COALESCE(SUM(undertime_hours), 0) as total_undertime
            FROM timesheet
            WHERE user_id = '$userId'
            AND period_start BETWEEN '$monthStart' AND '$monthEnd'
        ";
        
        $result = $mainConn->query($sql);
        $stats = $result->fetch_assoc();
        $stats['role'] = 'employee';
        $stats['view_type'] = 'personal';
        
    } else {
        // Admin/Manager sees department/company stats
        $sql = "
            SELECT 
                COUNT(CASE WHEN t.status = 'Approved' THEN 1 END) as approved,
                COUNT(CASE WHEN t.status = 'Pending' THEN 1 END) as pending,
                COUNT(CASE WHEN t.status = 'Rejected' THEN 1 END) as rejected,
                COUNT(DISTINCT e.employee_id) as total_employees,
                COALESCE(SUM(t.total_hours), 0) as total_hours,
                COALESCE(SUM(t.overtime_hours), 0) as total_overtime,
                COALESCE(SUM(t.undertime_hours), 0) as total_undertime
            FROM timesheet t
            JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
            WHERE t.period_start BETWEEN '$monthStart' AND '$monthEnd'
            $deptFilter
        ";
        
        $result = $mainConn->query($sql);
        $stats = $result->fetch_assoc();
        $stats['role'] = $role;
        $stats['view_type'] = $role === 'Manager' ? 'departmental' : 'company';
        
        // Additional stats for Admin/Manager
        if (in_array($role, ['Admin', 'Manager'])) {
            // Employees with pending timesheets
            $pendingSql = "
                SELECT COUNT(DISTINCT e.employee_id) as employees_with_pending
                FROM timesheet t
                JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
                WHERE t.status = 'Pending'
                AND t.period_start BETWEEN '$monthStart' AND '$monthEnd'
                $deptFilter
            ";
            $pendingResult = $mainConn->query($pendingSql);
            $pendingData = $pendingResult->fetch_assoc();
            $stats['employees_with_pending'] = $pendingData['employees_with_pending'] ?? 0;
            
            // Top overtime employees
            $overtimeSql = "
                SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) as name,
                       SUM(t.overtime_hours) as total_overtime
                FROM timesheet t
                JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
                WHERE t.period_start BETWEEN '$monthStart' AND '$monthEnd'
                $deptFilter
                GROUP BY e.employee_id, e.first_name, e.last_name
                ORDER BY total_overtime DESC
                LIMIT 5
            ";
            $overtimeResult = $mainConn->query($overtimeSql);
            $stats['top_overtime'] = [];
            while ($row = $overtimeResult->fetch_assoc()) {
                $stats['top_overtime'][] = $row;
            }
        }
    }
    
    // Format hours
    $stats['total_hours_formatted'] = formatHoursForStats($stats['total_hours'] ?? 0);
    $stats['total_overtime_formatted'] = formatHoursForStats($stats['total_overtime'] ?? 0);
    $stats['total_undertime_formatted'] = formatHoursForStats($stats['total_undertime'] ?? 0);
    
    echo json_encode([
        'status' => 'success',
        'stats' => $stats,
        'period' => [
            'start' => $monthStart,
            'end' => $monthEnd
        ]
    ]);
}

// --------------------
// FUNCTION: Get Departments (for dropdown)
// --------------------
function getDepartments() {
    global $empConn, $role, $currentDepartmentId;
    
    $deptQuery = "SELECT department_id, name FROM departments";
    
    if ($role === 'Manager') {
        $deptQuery .= " WHERE department_id = '" . $empConn->real_escape_string($currentDepartmentId) . "'";
    }
    
    $deptQuery .= " ORDER BY name";
    $deptResult = $empConn->query($deptQuery);
    
    $departments = [];
    while ($row = $deptResult->fetch_assoc()) {
        $departments[] = $row;
    }
    
    echo json_encode([
        'status' => 'success',
        'departments' => $departments
    ]);
}

// --------------------
// HELPER: Format hours for stats
// --------------------
function formatHoursForStats($decimalHours) {
    if ($decimalHours == 0) {
        return "0 hrs";
    }
    $hours = floor($decimalHours);
    $minutes = round(($decimalHours - $hours) * 60);
    return $hours . " hrs " . $minutes . " mins";
}

// --------------------
// HELPER: Log Timesheet Action
// --------------------
function logTimesheetAction($timesheetId, $employeeId, $action, $userId) {
    global $mainConn;
    
    $stmt = $mainConn->prepare("
        INSERT INTO timesheet_action_logs 
        (timesheet_id, employee_id, action, performed_by, performed_at)
        VALUES (?, ?, ?, ?, NOW())
    ");
    
    if ($stmt) {
        $stmt->bind_param("ssss", $timesheetId, $employeeId, $action, $userId);
        $stmt->execute();
        $stmt->close();
    }
}

// --------------------
// HELPER: Log Bulk Timesheet Action
// --------------------
function logBulkTimesheetAction($timesheetIds, $action, $userId) {
    global $mainConn;
    
    // Log each action individually or create a summary log
    $timesheetIdsStr = is_array($timesheetIds) ? implode(',', $timesheetIds) : $timesheetIds;
    
    $stmt = $mainConn->prepare("
        INSERT INTO bulk_timesheet_logs 
        (timesheet_ids, action, performed_by, count, performed_at)
        VALUES (?, ?, ?, ?, NOW())
    ");
    
    if ($stmt) {
        $count = is_array($timesheetIds) ? count($timesheetIds) : 1;
        $stmt->bind_param("sssi", $timesheetIdsStr, $action, $userId, $count);
        $stmt->execute();
        $stmt->close();
    }
}

// Close connections
$mainConn->close();
$empConn->close();
?>