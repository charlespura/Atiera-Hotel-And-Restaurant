<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
header('Content-Type: application/json');
error_reporting(E_ALL);

// Include mobile heartbeat file
require_once __DIR__ . '/../../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile Timesheet API', 'success', null, 'mobile_timesheetApi.php');

include __DIR__ . '/../../config/database/employee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php'; // Timesheet DB
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
$mainConn = $conn;

// --------------------
// Get user_id from GET or POST
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;
$year   = $_GET['year'] ?? $_POST['year'] ?? null;
$month  = $_GET['month'] ?? $_POST['month'] ?? null;
$action = $_GET['action'] ?? $_POST['action'] ?? 'get_timesheets';

date_default_timezone_set('Asia/Manila'); // Change to your timezone
if (!$userId) {
    echo json_encode(['status'=>'error', 'message'=>'User ID required']);
    exit();
}

// --------------------
// Get user role from session/database
// --------------------
// First, get employee info to get employee_id and department_id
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

$employeeId = $employee['employee_id'];
$userDepartmentId = $employee['department_id'];

// Get user role
$roleQuery = $mainConn->query("
    SELECT r.name AS role_name
    FROM user_roles ur
    LEFT JOIN roles r ON ur.role_id = r.role_id
    WHERE ur.user_id = '$userId'
    LIMIT 1
");

$roleData = $roleQuery->fetch_assoc();
// Role from RBAC permissions for the timesheet module (hr3_role_for_user() in rbac.php),
// not the first role name found: Super Admin, HR3 Admin and other roles work too.
require_once __DIR__ . '/../../bootstrap/paths.php';
require_once __DIR__ . '/../../app/Support/rbac.php';
$role = hr3_role_for_user($mainConn, (string) $userId, 'timesheet');

// Check if user has multiple roles
if (strpos($role, ',') !== false) {
    $roleArray = explode(',', $role);
    $role = trim($roleArray[0]);
}

$canEdit = in_array($role, ['Admin','Manager']);

// --------------------
// Route based on action
// --------------------
switch ($action) {
    case 'get_timesheets':
        getTimesheets($employee);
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
        
    case 'get_filters':
        getFilterData();
        break;
        
    case 'get_departments':
        getDepartments();
        break;
        
    case 'get_positions':
        getPositions();
        break;
        
    case 'get_employees':
        getEmployees();
        break;
        
    case 'get_stats':
        getStats();
        break;
        
    default:
        getTimesheets($employee);
        break;
}

// --------------------
// FUNCTION: Get Timesheets with RBAC
// --------------------
function getTimesheets($employee) {
    global $mainConn, $empConn, $userId, $year, $month;
    global $role, $employeeId, $userDepartmentId, $canEdit;
    
    // Get filter parameters
    $filterStatus = $_GET['status'] ?? '';
    $filterDept = $_GET['department'] ?? '';
    $filterPos = $_GET['position'] ?? '';
    $filterEmployee = $_GET['employee'] ?? '';
    $filterStartDate = $_GET['start_date'] ?? '';
    $filterEndDate = $_GET['end_date'] ?? '';
    $filterEmployeeName = $_GET['employee_name'] ?? '';
    
    // Build filters based on role
    $filters = [];
    
    // Employees: only their own
    if ($role === 'Employee') {
        $filters[] = "t.user_id = '" . $mainConn->real_escape_string($userId) . "'";
    }
    // Managers: only employees in their department
    elseif ($role === 'Manager' && $userDepartmentId) {
        $filters[] = "e.department_id = '" . $mainConn->real_escape_string($userDepartmentId) . "'";
    }
    // Admin: no restriction
    
    // Apply filters
    if (!empty($filterStatus)) {
        $filters[] = "t.status = '" . $mainConn->real_escape_string($filterStatus) . "'";
    }
    
    if (!empty($filterDept)) {
        $filters[] = "e.department_id = '" . $mainConn->real_escape_string($filterDept) . "'";
    }
    
    if (!empty($filterPos)) {
        $filters[] = "e.position_id = '" . $mainConn->real_escape_string($filterPos) . "'";
    }
    
    if (!empty($filterEmployee)) {
        $filters[] = "e.employee_id = '" . $mainConn->real_escape_string($filterEmployee) . "'";
    }
    
    if (!empty($filterEmployeeName)) {
        $filters[] = "CONCAT(e.first_name,' ',e.last_name) LIKE '%" . $mainConn->real_escape_string($filterEmployeeName) . "%'";
    }
    
    if (!empty($filterStartDate) && !empty($filterEndDate)) {
        $filters[] = "t.period_start BETWEEN '" . $mainConn->real_escape_string($filterStartDate) . "' AND '" . $mainConn->real_escape_string($filterEndDate) . "'";
    }
    
    // Date filter for month/year
    if ($year && $month) {
        $monthStart = date('Y-m-01', strtotime("$year-$month-01"));
        $monthEnd   = date('Y-m-t', strtotime($monthStart));
        $filters[] = "t.period_start BETWEEN '$monthStart' AND '$monthEnd'";
    }
    
    $where = !empty($filters) ? "WHERE " . implode(" AND ", $filters) : "";
    
    // Fetch timesheets
    $sql = "
    SELECT 
        t.*, 
        CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
        e.employee_id,
        d.name AS department_name,
        e.department_id,
        p.title AS position_title,
        e.position_id,
        s.shift_code,
        s.start_time AS shift_start,
        s.end_time AS shift_end
    FROM timesheet t
    INNER JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
    LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
    LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
    LEFT JOIN employee_schedules es ON t.schedule_id = es.schedule_id
    LEFT JOIN shifts s ON es.shift_id = s.shift_id
    $where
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
    $totalWorkedHours = 0;
    $pendingCount = 0;
    $approvedCount = 0;
    $rejectedCount = 0;
    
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
            $totalHours = floatval($row['total_hours']);
            $totalWorkedHours += $totalHours;
            
            // Count by status
            if ($row['status'] === 'Pending') {
                $pendingCount++;
            } elseif ($row['status'] === 'Approved') {
                $approvedCount++;
            } elseif ($row['status'] === 'Rejected') {
                $rejectedCount++;
            }
            
            $timesheets[] = [
                'timesheet_id'    => $row['timesheet_id'],
                'period_start'    => $row['period_start'],
                'period_end'      => $row['period_end'],
                'total_hours'     => formatHours($totalHours),
                'raw_total_hours' => $row['total_hours'],
                'overtime_hours'  => formatHours(floatval($row['overtime_hours'])),
                'undertime_hours' => formatHours(floatval($row['undertime_hours'])),
                'break_hours'     => formatHours(floatval($row['break_hours'])),
                'status'          => $row['status'],
                'remarks'         => $row['remarks']?? 'No Remarks',
                'employee_name'   => $row['employee_name'],
                'employee_id'     => $row['employee_id'],
                'department_name' => $row['department_name'] ?? 'N/A',
                'department_id'   => $row['department_id'] ?? '',
                'position_title'  => $row['position_title'] ?? 'N/A',
                'position_id'     => $row['position_id'] ?? '',
                'shift_code'      => $row['shift_code'] ?? 'Off',
                'shift_time'      => ($row['shift_start'] && $row['shift_end']) ? 
                                     substr($row['shift_start'], 0, 5).'-'.substr($row['shift_end'], 0, 5) : '',
                'can_edit'        => $canEdit && !in_array($row['status'], ['Approved', 'Rejected'])
            ];
        }
    }
    
    // Format total hours for display
    $totalHrs = floor($totalWorkedHours);
    $totalMins = round(($totalWorkedHours - $totalHrs) * 60);
    
    echo json_encode([
        'status'           => 'success',
        'role'             => $role,
        'can_edit'         => $canEdit,
        'timesheets'       => $timesheets,
        'stats'            => [
            'total_hours'  => $totalHrs . ' hrs ' . $totalMins . ' mins',
            'total_minutes'=> $totalWorkedHours * 60,
            'total_count'  => count($timesheets),
            'pending_count'=> $pendingCount,
            'approved_count'=> $approvedCount,
            'rejected_count'=> $rejectedCount
        ],
        'employee'         => [
            'employee_id'  => $employeeId,
            'fullname'     => $employee['fullname'],
            'department_id'=> $userDepartmentId
        ]
    ]);
}

// --------------------
// FUNCTION: Approve Timesheet
// --------------------
function approveTimesheet() {
    global $mainConn, $empConn, $userId;
    global $role, $employeeId, $userDepartmentId, $canEdit;
    
    if (!$canEdit) {
        echo json_encode(['status' => 'error', 'message' => 'Permission denied']);
        exit();
    }
    
    $timesheetId = $_POST['timesheet_id'] ?? $_GET['timesheet_id'] ?? null;
    $remarks = $_POST['remarks'] ?? $_GET['remarks'] ?? ''; // Get remarks if provided
    
    if (!$timesheetId) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet ID required']);
        exit();
    }
    
    // Check if timesheet exists and user has permission
    $checkSql = "
        SELECT t.*, e.department_id, e.employee_id
        FROM timesheet t
        JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
        WHERE t.timesheet_id = '" . $mainConn->real_escape_string($timesheetId) . "'
    ";
    
    $checkResult = $mainConn->query($checkSql);
    if (!$checkResult || $checkResult->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet not found']);
        exit();
    }
    
    $timesheet = $checkResult->fetch_assoc();
    
    // Check if already finalized
    if (in_array($timesheet['status'], ['Approved', 'Rejected'])) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet already finalized']);
        exit();
    }
    
    // Manager permission check
    if ($role === 'Manager') {
        if ($timesheet['department_id'] != $userDepartmentId) {
            echo json_encode(['status' => 'error', 'message' => 'You can only approve timesheets from your department']);
            exit();
        }
    }
    
    // Get approver's name
    $approverQuery = $empConn->query("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE user_id = '$userId'
        LIMIT 1
    ");
    $approver = $approverQuery->fetch_assoc();
    $approverName = $approver['fullname'] ?? 'Unknown User';
    
    // Prepare remarks: Combine existing remarks with approver info
    $currentRemarks = $timesheet['remarks'] ?? '';
    $approvalNote = "Approved by $approverName on " . date('Y-m-d H:i:s');
    
    if (!empty($remarks)) {
        $newRemarks = $remarks . " | " . $approvalNote;
    } else if (!empty($currentRemarks)) {
        $newRemarks = $currentRemarks . " | " . $approvalNote;
    } else {
        $newRemarks = $approvalNote;
    }
    
    // Update status, remarks and updated_at
    $stmt = $mainConn->prepare("UPDATE timesheet SET status = ?, remarks = ?, updated_at = NOW() WHERE timesheet_id = ?");
    
    if (!$stmt) {
        echo json_encode(['status' => 'error', 'message' => 'Database prepare error: ' . $mainConn->error]);
        exit();
    }
    
    $newStatus = 'Approved';
    $changing = hr3_timesheets_changing([$timesheetId], $newStatus);
    $stmt->bind_param('sss', $newStatus, $newRemarks, $timesheetId);
    
    if ($stmt->execute()) {
        hr3_timesheets_decided($changing, $userId); // tell the employee
        echo json_encode([
            'status' => 'success',
            'message' => 'Timesheet approved successfully',
            'new_status' => 'Approved',
            'remarks' => $newRemarks
        ]);
    } else {
        $errorMsg = $stmt->error ? $stmt->error : 'Unknown database error';
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $errorMsg]);
    }
    
    $stmt->close();
}

// --------------------
// FUNCTION: Reject Timesheet
// --------------------
function rejectTimesheet() {
    global $mainConn, $empConn, $userId;
    global $role, $employeeId, $userDepartmentId, $canEdit;
    
    if (!$canEdit) {
        echo json_encode(['status' => 'error', 'message' => 'Permission denied']);
        exit();
    }
    
    $timesheetId = $_POST['timesheet_id'] ?? $_GET['timesheet_id'] ?? null;
    $remarks = $_POST['remarks'] ?? $_GET['remarks'] ?? ''; // Get rejection reason if provided
    
    if (!$timesheetId) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet ID required']);
        exit();
    }
    
    // Check if timesheet exists and user has permission
    $checkSql = "
        SELECT t.*, e.department_id, e.employee_id
        FROM timesheet t
        JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
        WHERE t.timesheet_id = '" . $mainConn->real_escape_string($timesheetId) . "'
    ";
    
    $checkResult = $mainConn->query($checkSql);
    if (!$checkResult || $checkResult->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet not found']);
        exit();
    }
    
    $timesheet = $checkResult->fetch_assoc();
    
    // Check if already finalized
    if (in_array($timesheet['status'], ['Approved', 'Rejected'])) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet already finalized']);
        exit();
    }
    
    // Manager permission check
    if ($role === 'Manager') {
        if ($timesheet['department_id'] != $userDepartmentId) {
            echo json_encode(['status' => 'error', 'message' => 'You can only reject timesheets from your department']);
            exit();
        }
    }
    
    // Get rejecter's name
    $rejecterQuery = $empConn->query("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE user_id = '$userId'
        LIMIT 1
    ");
    $rejecter = $rejecterQuery->fetch_assoc();
    $rejecterName = $rejecter['fullname'] ?? 'Unknown User';
    
    // Prepare remarks: Combine existing remarks with rejecter info
    $currentRemarks = $timesheet['remarks'] ?? '';
    $rejectionNote = "Rejected by $rejecterName on " . date('Y-m-d H:i:s');
    
    if (!empty($remarks)) {
        $newRemarks = $remarks . " | " . $rejectionNote;
    } else if (!empty($currentRemarks)) {
        $newRemarks = $currentRemarks . " | " . $rejectionNote;
    } else {
        $newRemarks = $rejectionNote;
    }
    
    // Update status, remarks and updated_at
    $stmt = $mainConn->prepare("UPDATE timesheet SET status = ?, remarks = ?, updated_at = NOW() WHERE timesheet_id = ?");
    
    if (!$stmt) {
        echo json_encode(['status' => 'error', 'message' => 'Database prepare error: ' . $mainConn->error]);
        exit();
    }
    
    $newStatus = 'Rejected';
    $changing = hr3_timesheets_changing([$timesheetId], $newStatus);
    $stmt->bind_param('sss', $newStatus, $newRemarks, $timesheetId);
    
    if ($stmt->execute()) {
        hr3_timesheets_decided($changing, $userId, $remarks); // tell the employee, with the reason
        echo json_encode([
            'status' => 'success',
            'message' => 'Timesheet rejected successfully',
            'new_status' => 'Rejected',
            'remarks' => $newRemarks
        ]);
    } else {
        $errorMsg = $stmt->error ? $stmt->error : 'Unknown database error';
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $errorMsg]);
    }
    
    $stmt->close();
}
// --------------------
// FUNCTION: Bulk Timesheet Action
// --------------------
function bulkTimesheetAction() {
    global $mainConn, $empConn, $userId;
    global $role, $employeeId, $userDepartmentId, $canEdit;
    
    if (!$canEdit) {
        echo json_encode(['status' => 'error', 'message' => 'Permission denied']);
        exit();
    }
    
    $bulkAction = $_POST['bulk_action'] ?? $_GET['bulk_action'] ?? '';
    $timesheetIds = $_POST['timesheet_ids'] ?? $_GET['timesheet_ids'] ?? [];
    $remarks = $_POST['remarks'] ?? $_GET['remarks'] ?? '';
    
    if (!in_array($bulkAction, ['Approved', 'Rejected'])) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
        exit();
    }
    
    if (empty($timesheetIds)) {
        echo json_encode(['status' => 'error', 'message' => 'No timesheets selected']);
        exit();
    }
    
    // Get user who is performing the action
    $userQuery = $empConn->query("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE user_id = '$userId'
        LIMIT 1
    ");
    $user = $userQuery->fetch_assoc();
    $userName = $user['fullname'] ?? 'Unknown User';
    $actionNote = $bulkAction . " by $userName on " . date('Y-m-d H:i:s');
    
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
            AND e.department_id != '" . $mainConn->real_escape_string($userDepartmentId) . "'
        ");
        
        $checkResult = $checkQuery->fetch_assoc();
        if ($checkResult['invalid_count'] > 0) {
            echo json_encode(['status' => 'error', 'message' => 'Cannot process timesheets from other departments']);
            exit();
        }
    }
    
    // Update all timesheets with the user who performed the action
    $escapedIds = array_map(function($id) use ($mainConn) {
        return "'" . $mainConn->real_escape_string($id) . "'";
    }, $timesheetIds);
    $idsList = implode(',', $escapedIds);
    
    // If remarks provided, include them
    if (!empty($remarks)) {
        $newRemarks = "CONCAT(COALESCE(remarks, ''), ' | ', '" . $mainConn->real_escape_string($remarks . " | " . $actionNote) . "')";
    } else {
        $newRemarks = "CONCAT(COALESCE(remarks, ''), ' | ', '" . $mainConn->real_escape_string($actionNote) . "')";
    }
    
    $changing = hr3_timesheets_changing($timesheetIds, $bulkAction, true); // the update changes only pending ones
    $updateSql = "UPDATE timesheet SET status = '$bulkAction', remarks = $newRemarks, updated_at = NOW() WHERE timesheet_id IN ($idsList) AND status NOT IN ('Approved', 'Rejected')";
    
    if ($mainConn->query($updateSql)) {
        hr3_timesheets_decided($changing, $userId, $bulkAction === 'Rejected' ? $remarks : null); // one message per employee
        $affectedRows = $mainConn->affected_rows;
        
        echo json_encode([
            'status' => 'success',
            'message' => "$affectedRows timesheet(s) $bulkAction successfully",
            'count' => $affectedRows,
            'action_by' => $userName
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $mainConn->error]);
    }
}
// --------------------
// FUNCTION: Get Filter Data
// --------------------
function getFilterData() {
    global $mainConn, $empConn, $userId;
    global $role, $userDepartmentId;
    
    $response = [
        'status' => 'success',
        'role' => $role,
        'filters' => []
    ];
    
    // Get departments
    $deptQuery = "SELECT department_id, name FROM hr3_employeedbhr3.departments";
    
    if ($role == 'Manager' && $userDepartmentId) {
        $deptQuery .= " WHERE department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
    }
    
    $deptQuery .= " ORDER BY name";
    $deptResult = $empConn->query($deptQuery);
    
    $departments = [];
    while ($row = $deptResult->fetch_assoc()) {
        $departments[] = $row;
    }
    $response['filters']['departments'] = $departments;
    
    // Get positions
    if ($role === 'Admin') {
        $posSql = "SELECT position_id, title FROM hr3_employeedbhr3.positions";
    } else if ($role === 'Manager' && $userDepartmentId) {
        $posSql = "
            SELECT DISTINCT p.position_id, p.title
            FROM hr3_employeedbhr3.positions p
            JOIN hr3_employeedbhr3.employees e ON e.position_id = p.position_id
            WHERE e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'
        ";
    } else {
        $posSql = "SELECT position_id, title FROM hr3_employeedbhr3.positions LIMIT 0";
    }
    
    $posResult = $empConn->query($posSql);
    $positions = [];
    while ($row = $posResult->fetch_assoc()) {
        $positions[] = $row;
    }
    $response['filters']['positions'] = $positions;
    
    // Status options
    $response['filters']['statuses'] = [
        ['value' => '', 'label' => 'All'],
        ['value' => 'Pending', 'label' => 'Pending'],
        ['value' => 'Approved', 'label' => 'Approved'],
        ['value' => 'Rejected', 'label' => 'Rejected']
    ];
    
    echo json_encode($response);
}

// --------------------
// FUNCTION: Get Departments
// --------------------
function getDepartments() {
    global $empConn, $role, $userDepartmentId;
    
    $deptQuery = "SELECT department_id, name FROM hr3_employeedbhr3.departments";
    
    if ($role === 'Manager' && $userDepartmentId) {
        $deptQuery .= " WHERE department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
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
// FUNCTION: Get Positions
// --------------------
function getPositions() {
    global $empConn, $role, $userDepartmentId;
    
    $deptId = $_GET['department_id'] ?? $_POST['department_id'] ?? '';
    
    if ($role === 'Admin') {
        if (!empty($deptId)) {
            $posSql = "
                SELECT DISTINCT p.position_id, p.title
                FROM hr3_employeedbhr3.positions p
                JOIN hr3_employeedbhr3.employees e ON e.position_id = p.position_id
                WHERE e.department_id = '" . $empConn->real_escape_string($deptId) . "'
            ";
        } else {
            $posSql = "SELECT position_id, title FROM hr3_employeedbhr3.positions";
        }
    } else if ($role === 'Manager' && $userDepartmentId) {
        $posSql = "
            SELECT DISTINCT p.position_id, p.title
            FROM hr3_employeedbhr3.positions p
            JOIN hr3_employeedbhr3.employees e ON e.position_id = p.position_id
            WHERE e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'
        ";
    } else {
        $posSql = "SELECT position_id, title FROM hr3_employeedbhr3.positions LIMIT 0";
    }
    
    $posResult = $empConn->query($posSql);
    $positions = [];
    while ($row = $posResult->fetch_assoc()) {
        $positions[] = $row;
    }
    
    echo json_encode([
        'status' => 'success',
        'positions' => $positions
    ]);
}

// --------------------
// FUNCTION: Get Employees
// --------------------
function getEmployees() {
    global $empConn, $role, $userDepartmentId;
    
    $deptId = $_GET['department_id'] ?? $_POST['department_id'] ?? '';
    $positionId = $_GET['position_id'] ?? $_POST['position_id'] ?? '';
    
    // Build query
    $empQuery = "
        SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name
        FROM employees
        WHERE 1=1
    ";
    
    // Add department filter
    if (!empty($deptId)) {
        $empQuery .= " AND department_id = '" . $empConn->real_escape_string($deptId) . "'";
    } else if ($role === 'Manager' && $userDepartmentId) {
        $empQuery .= " AND department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
    }
    
    // Add position filter
    if (!empty($positionId)) {
        $empQuery .= " AND position_id = '" . $empConn->real_escape_string($positionId) . "'";
    }
    
    $empQuery .= " ORDER BY first_name, last_name";
    
    $empResult = $empConn->query($empQuery);
    $employees = [];
    while ($row = $empResult->fetch_assoc()) {
        $employees[] = $row;
    }
    
    echo json_encode([
        'status' => 'success',
        'employees' => $employees
    ]);
}

// --------------------
// FUNCTION: Get Stats
// --------------------
function getStats() {
    global $mainConn, $empConn, $userId;
    global $role, $userDepartmentId;
    
    // Get filter parameters
    $filterDept = $_GET['department'] ?? '';
    $filterPos = $_GET['position'] ?? '';
    $filterStartDate = $_GET['start_date'] ?? '';
    $filterEndDate = $_GET['end_date'] ?? '';
    
    // Build filters
    $filters = [];
    
    if ($role === 'Employee') {
        $filters[] = "t.user_id = '" . $mainConn->real_escape_string($userId) . "'";
    } elseif ($role === 'Manager' && $userDepartmentId) {
        $filters[] = "e.department_id = '" . $mainConn->real_escape_string($userDepartmentId) . "'";
    }
    
    if (!empty($filterDept)) {
        $filters[] = "e.department_id = '" . $mainConn->real_escape_string($filterDept) . "'";
    }
    
    if (!empty($filterPos)) {
        $filters[] = "e.position_id = '" . $mainConn->real_escape_string($filterPos) . "'";
    }
    
    if (!empty($filterStartDate) && !empty($filterEndDate)) {
        $filters[] = "t.period_start BETWEEN '" . $mainConn->real_escape_string($filterStartDate) . "' AND '" . $mainConn->real_escape_string($filterEndDate) . "'";
    }
    
    $where = !empty($filters) ? "WHERE " . implode(" AND ", $filters) : "";
    
    // Get stats
    $sql = "
    SELECT 
        COUNT(*) as total_count,
        COUNT(CASE WHEN t.status = 'Pending' THEN 1 END) as pending_count,
        COUNT(CASE WHEN t.status = 'Approved' THEN 1 END) as approved_count,
        COUNT(CASE WHEN t.status = 'Rejected' THEN 1 END) as rejected_count,
        SUM(t.total_hours) as total_hours_sum,
        SUM(t.overtime_hours) as overtime_sum,
        COUNT(DISTINCT e.employee_id) as unique_employees
    FROM timesheet t
    INNER JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
    $where
    ";
    
    $result = $mainConn->query($sql);
    $stats = $result->fetch_assoc();
    
    echo json_encode([
        'status' => 'success',
        'stats' => $stats
    ]);
}

// Close connections
$mainConn->close();
$empConn->close();
?>