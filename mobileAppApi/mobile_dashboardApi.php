<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include mobile heartbeat file
require_once '../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile Dashboard API', 'success', null, 'mobile_dashboardApi.php');

// --------------------
// Include databases
// --------------------
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn; // hr3_employeedbhr3

include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn; // hr3_maindbhr3

// --------------------
// Get user_id from request
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;

if (!$userId) {
    echo json_encode(['error' => 'Not logged in']);
    exit();
}

// --------------------
// Fetch employee info with role (using main DB for roles)
// --------------------
$empQuery = $empConn->query("
    SELECT 
        e.*, 
        d.name AS department_name, 
        p.title AS position_name, 
        c.name AS contract_name
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN positions p ON e.position_id = p.position_id
    LEFT JOIN contract_types c ON e.contract_type_id = c.contract_type_id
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

$roleData = $roleQuery->fetch_assoc();
$role = $roleData['role_name'] ?? 'Employee';

// Add role to employee data
$employee['role_name'] = $role;

// Initialize response array
$response = [
    'employee' => $employee,
    'role' => $role,
    'dashboard' => []
];

// --------------------
// ROLE-BASED DASHBOARD DATA
// --------------------
if ($role === 'Admin') {
    // ADMIN DASHBOARD - Organization-wide data
    
    // Total Employees (from employee DB)
    $totalEmployees = $empConn->query("SELECT COUNT(*) AS c FROM employees")->fetch_assoc()['c'];
    $activeEmployees = $empConn->query("SELECT COUNT(*) AS c FROM employees WHERE status = 1")->fetch_assoc()['c'];
    
    // Total Claims (from main DB)
    $totalClaims = $shiftConn->query("SELECT COUNT(*) AS c FROM claims")->fetch_assoc()['c'];
    $pendingClaims = $shiftConn->query("SELECT COUNT(*) AS c FROM claims WHERE status IN ('Initiated','Submitted')")->fetch_assoc()['c'];
    $totalClaimsAmount = $shiftConn->query("SELECT IFNULL(SUM(total_amount),0) AS total FROM claims")->fetch_assoc()['total'];
    
    // Total Leave (from main DB)
    $totalLeave = $shiftConn->query("SELECT COUNT(*) AS c FROM leave_requests")->fetch_assoc()['c'];
    $pendingLeave = $shiftConn->query("SELECT COUNT(*) AS c FROM leave_requests WHERE status = 'Pending'")->fetch_assoc()['c'];
    
    // Attendance (from main DB)
    $totalAttendance = $shiftConn->query("SELECT COUNT(*) AS c FROM attendance")->fetch_assoc()['c'];
    $attendanceToday = $shiftConn->query("
        SELECT COUNT(DISTINCT user_id) AS c 
        FROM attendance 
        WHERE DATE(clock_in) = CURDATE()
    ")->fetch_assoc()['c'];
    $totalAnomalies = $shiftConn->query("SELECT COUNT(*) AS c FROM attendance_anomalies")->fetch_assoc()['c'];
    
    // Salary (from employee DB)
    $totalSalary = $empConn->query("SELECT IFNULL(SUM(salary_amount),0) AS s FROM employees")->fetch_assoc()['s'];
    
    $response['dashboard'] = [
        'summary' => [
            'total_employees' => (int)$totalEmployees,
            'active_employees' => (int)$activeEmployees,
            'total_claims' => (int)$totalClaims,
            'pending_claims' => (int)$pendingClaims,
            'total_leave' => (int)$totalLeave,
            'pending_leave' => (int)$pendingLeave,
            'attendance_today' => (int)$attendanceToday,
            'total_anomalies' => (int)$totalAnomalies,
            'total_salary' => (float)$totalSalary,
            'total_claims_amount' => (float)$totalClaimsAmount
        ]
    ];
    
} elseif ($role === 'Manager') {
    // MANAGER DASHBOARD - Department data
    
    if (!$departmentId) {
        $response['dashboard']['error'] = 'Manager is not assigned to a department';
    } else {
        // Get department employees count (employee DB)
        $deptEmployees = $empConn->query("
            SELECT COUNT(*) AS c FROM employees 
            WHERE department_id = '$departmentId'
        ")->fetch_assoc()['c'];
        
        $deptActiveEmployees = $empConn->query("
            SELECT COUNT(*) AS c FROM employees 
            WHERE department_id = '$departmentId' AND status = 1
        ")->fetch_assoc()['c'];
        
        // Department Claims (main DB with employee DB join)
        $deptClaims = $shiftConn->query("
            SELECT COUNT(*) AS c
            FROM claims c
            INNER JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
            WHERE e.department_id = '$departmentId'
        ")->fetch_assoc()['c'];
        
        $deptPendingClaims = $shiftConn->query("
            SELECT COUNT(*) AS c
            FROM claims c
            INNER JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
            WHERE e.department_id = '$departmentId' AND c.status IN ('Initiated','Submitted')
        ")->fetch_assoc()['c'];
        
        // Department Leave (main DB with employee DB join)
        $deptLeave = $shiftConn->query("
            SELECT COUNT(*) AS c
            FROM leave_requests lr
            INNER JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
            WHERE e.department_id = '$departmentId'
        ")->fetch_assoc()['c'];
        
        $deptPendingLeave = $shiftConn->query("
            SELECT COUNT(*) AS c
            FROM leave_requests lr
            INNER JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
            WHERE e.department_id = '$departmentId' AND lr.status = 'Pending'
        ")->fetch_assoc()['c'];
        
        // Department Attendance Today
        $deptAttendanceToday = $shiftConn->query("
            SELECT COUNT(DISTINCT a.user_id) AS c
            FROM attendance a
            INNER JOIN hr3_employeedbhr3.employees e ON e.employee_id = a.user_id
            WHERE e.department_id = '$departmentId' AND DATE(a.clock_in) = CURDATE()
        ")->fetch_assoc()['c'];
        
        // Pending approvals for manager
        $pendingApprovals = (int)$deptPendingClaims + (int)$deptPendingLeave;
        
        // Get team members list (employee DB)
        $teamMembers = [];
        $teamRes = $empConn->query("
            SELECT employee_code, first_name, last_name, position_name, status
            FROM employees e
            LEFT JOIN positions p ON e.position_id = p.position_id
            WHERE department_id = '$departmentId' AND employee_id != '$employeeId'
            LIMIT 10
        ");
        while ($member = $teamRes->fetch_assoc()) {
            $teamMembers[] = $member;
        }
        
        $response['dashboard'] = [
            'summary' => [
                'department_employees' => (int)$deptEmployees,
                'department_active_employees' => (int)$deptActiveEmployees,
                'department_claims' => (int)$deptClaims,
                'department_pending_claims' => (int)$deptPendingClaims,
                'department_leave' => (int)$deptLeave,
                'department_pending_leave' => (int)$deptPendingLeave,
                'department_attendance_today' => (int)$deptAttendanceToday,
                'pending_approvals' => $pendingApprovals
            ],
            'team_members' => $teamMembers,
            'department_id' => $departmentId
        ];
    }
    
} else {
    // EMPLOYEE DASHBOARD - Personal data
    
    // Personal Attendance
    $attendanceData = $shiftConn->query("
        SELECT 
            COUNT(*) AS total, 
            SUM(MONTH(clock_in) = MONTH(CURDATE()) AND YEAR(clock_in) = YEAR(CURDATE())) AS presentThisMonth
        FROM attendance
        WHERE user_id = '$userId'
    ")->fetch_assoc();
    
    $totalAttendance = (int)$attendanceData['total'];
    $presentThisMonth = (int)$attendanceData['presentThisMonth'];
    $absentDays = date('t') - $presentThisMonth;
    
    // Personal Claims
    $totalClaims = $shiftConn->query("
        SELECT COUNT(*) AS c FROM claims WHERE employee_id = '$employeeId'
    ")->fetch_assoc()['c'];
    
    $pendingClaims = $shiftConn->query("
        SELECT COUNT(*) AS c FROM claims 
        WHERE employee_id = '$employeeId' AND status IN ('Initiated','Submitted')
    ")->fetch_assoc()['c'];
    
    $approvedClaims = $shiftConn->query("
        SELECT COUNT(*) AS c FROM claims 
        WHERE employee_id = '$employeeId' AND status = 'Approved'
    ")->fetch_assoc()['c'];
    
    $totalClaimAmount = $shiftConn->query("
        SELECT IFNULL(SUM(total_amount),0) AS total 
        FROM claims WHERE employee_id = '$employeeId'
    ")->fetch_assoc()['total'];
    
    // Personal Leave
    $totalLeave = $shiftConn->query("
        SELECT COUNT(*) AS c FROM leave_requests WHERE employee_id = '$employeeId'
    ")->fetch_assoc()['c'];
    
    $pendingLeave = $shiftConn->query("
        SELECT COUNT(*) AS c FROM leave_requests 
        WHERE employee_id = '$employeeId' AND status = 'Pending'
    ")->fetch_assoc()['c'];
    
    $approvedLeave = $shiftConn->query("
        SELECT COUNT(*) AS c FROM leave_requests 
        WHERE employee_id = '$employeeId' AND status = 'Approved'
    ")->fetch_assoc()['c'];
    
    // Today's attendance status
    $todayAttendance = $shiftConn->query("
        SELECT clock_in, clock_out 
        FROM attendance 
        WHERE user_id = '$userId' AND DATE(clock_in) = CURDATE()
        LIMIT 1
    ")->fetch_assoc();
    
    // Recent activities (last 5 records)
    $recentClaims = [];
    $res = $shiftConn->query("
        SELECT claim_id, claim_type, status, total_amount, DATE(created_at) as date
        FROM claims 
        WHERE employee_id = '$employeeId' 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    while ($row = $res->fetch_assoc()) {
        $recentClaims[] = $row;
    }
    
    $recentLeave = [];
    $res = $shiftConn->query("
        SELECT leave_id, leave_type, status, start_date, end_date
        FROM leave_requests 
        WHERE employee_id = '$employeeId' 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    while ($row = $res->fetch_assoc()) {
        $recentLeave[] = $row;
    }
    
    $response['dashboard'] = [
        'summary' => [
            'total_attendance' => $totalAttendance,
            'present_this_month' => $presentThisMonth,
            'absent_days' => $absentDays,
            'total_claims' => (int)$totalClaims,
            'pending_claims' => (int)$pendingClaims,
            'approved_claims' => (int)$approvedClaims,
            'total_claim_amount' => (float)$totalClaimAmount,
            'total_leave' => (int)$totalLeave,
            'pending_leave' => (int)$pendingLeave,
            'approved_leave' => (int)$approvedLeave
        ],
        'today_attendance' => $todayAttendance ?: ['status' => 'not_checked_in'],
        'recent_activities' => [
            'claims' => $recentClaims,
            'leave_requests' => $recentLeave
        ]
    ];
}

// --------------------
// COMMON DATA FOR ALL ROLES
// --------------------
// Today's date
$response['today'] = date('Y-m-d');
$response['timestamp'] = date('Y-m-d H:i:s');

// Quick stats for all roles
$response['quick_stats'] = [
    'attendance_today' => $shiftConn->query("
        SELECT COUNT(DISTINCT user_id) AS c 
        FROM attendance 
        WHERE DATE(clock_in) = CURDATE()
    ")->fetch_assoc()['c'],
    'pending_leave_company' => $shiftConn->query("
        SELECT COUNT(*) AS c 
        FROM leave_requests 
        WHERE status = 'Pending'
    ")->fetch_assoc()['c']
];

// --------------------
// Return JSON
// --------------------
echo json_encode($response);