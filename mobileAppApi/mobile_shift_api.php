<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);
// --------------------
// Helper Functions
// --------------------

// Load environment variables function
function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (!$line || strpos($line, '#') === 0) continue;

        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $value = trim($value);
            $value = preg_replace('/^["\'](.*)["\']$/', '$1', $value);
            putenv(trim($name) . "=" . $value);
            $_ENV[trim($name)] = $value;
        }
    }
}

// Rest of your helper functions...
// Include mobile heartbeat file
require_once '../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile Shift & Schedule API', 'success', null, 'mobile_shift_api.php');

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
    echo json_encode(['status' => 'error', 'message' => 'User ID is required']);
    exit();
}

// --------------------
// Helper Functions
// --------------------
function safeQuery($conn, $sql) {
    $result = $conn->query($sql);
    if (!$result) {
        error_log("Query failed: " . $conn->error . " SQL: " . $sql);
        return null;
    }
    return $result;
}

function safeQueryFetch($conn, $sql) {
    $result = safeQuery($conn, $sql);
    if ($result && $result->num_rows > 0) {
        return $result->fetch_assoc();
    }
    return null;
}

// --------------------
// Route Handling
// --------------------
$action = $_GET['action'] ?? $_POST['action'] ?? 'dashboard';

switch ($action) {
    case 'dashboard':
        getDashboardData($userId, $empConn, $shiftConn);
        break;
    case 'schedule':
        getScheduleData($userId, $empConn, $shiftConn);
        break;
    case 'filter_data':
        getFilterData($empConn, $shiftConn);
        break;
    case 'save_schedule':
        saveSchedule($shiftConn);
        break;
    case 'save_note':
        saveNote($shiftConn);
        break;
    case 'schedule_list':
        getScheduleList($userId, $shiftConn);
        break;
    case 'shift_details':
        getShiftDetails($shiftConn);
        break;
    case 'discord_status':
        getDiscordStatus($userId, $shiftConn);
        break;
    default:
        echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
        break;
}

// --------------------
// API Functions
// --------------------

function getDashboardData($userId, $empConn, $shiftConn) {
    // Fetch employee info
    $employeeQuery = $empConn->query("
        SELECT 
            e.*, 
            d.name AS department_name, 
            p.title AS position_name,
            e.department_id
        FROM employees e
        LEFT JOIN departments d ON e.department_id = d.department_id
        LEFT JOIN positions p ON e.position_id = p.position_id
        WHERE e.user_id = '$userId'
    ");
    
    if (!$employeeQuery || $employeeQuery->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Employee not found']);
        return;
    }
    
    $employee = $employeeQuery->fetch_assoc();
    $employeeId = $employee['employee_id'];
    $departmentId = $employee['department_id'];
    
    // Get user role
    $roleQuery = $shiftConn->query("
        SELECT r.name AS role_name
        FROM user_roles ur
        LEFT JOIN roles r ON ur.role_id = r.role_id
        WHERE ur.user_id = '$userId'
        LIMIT 1
    ");
    
    $roleData = $roleQuery->fetch_assoc();
    $role = $roleData['role_name'] ?? 'Employee';
    
    $today = date("Y-m-d");
    $week_start = date('Y-m-d', strtotime('monday this week'));
    $week_end = date('Y-m-d', strtotime("$week_start +6 days"));
    
    $response = [
        'employee' => [
            'employee_id' => $employee['employee_id'],
            'full_name' => $employee['first_name'] . ' ' . $employee['last_name'],
            'employee_code' => $employee['employee_code'],
            'department_id' => $employee['department_id'],
            'department_name' => $employee['department_name'],
            'position_name' => $employee['position_name'],
            'role' => $role
        ],
        'dashboard' => []
    ];
    
    if ($role === 'Admin' || $role === 'Manager') {
        // Department filter for managers
        $deptFilter = ($role === 'Manager' && $departmentId) 
            ? " AND e.department_id = '" . $empConn->real_escape_string($departmentId) . "' "
            : "";
        
        // Total employees
        $empCountQuery = $empConn->query("
            SELECT COUNT(*) AS total 
            FROM employees e
            " . ($role === 'Manager' && $departmentId ? "WHERE e.department_id = '" . $empConn->real_escape_string($departmentId) . "'" : "")
        );
        $empCount = $empCountQuery->fetch_assoc()['total'] ?? 0;
        
        // Employees scheduled today
        $schedRes = $shiftConn->prepare("
            SELECT COUNT(DISTINCT es.employee_id) AS total_sched
            FROM employee_schedules es
            JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
            WHERE es.work_date = ? $deptFilter
        ");
        $schedRes->bind_param("s", $today);
        $schedRes->execute();
        $schedData = $schedRes->get_result()->fetch_assoc();
        $totalSchedToday = $schedData['total_sched'] ?? 0;
        
        // Employees with no shift today
        $noShiftToday = max(0, $empCount - $totalSchedToday);
        
        // Weekly stats
        $weekRes = $shiftConn->query("
            SELECT DISTINCT es.employee_id
            FROM employee_schedules es
            JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
            WHERE es.work_date BETWEEN '$week_start' AND '$week_end' $deptFilter
        ");
        
        $scheduledEmployeesWeek = [];
        while ($row = $weekRes->fetch_assoc()) {
            $scheduledEmployeesWeek[] = $row['employee_id'];
        }
        
        $withShiftThisWeek = count($scheduledEmployeesWeek);
        $noShiftThisWeek = max(0, $empCount - $withShiftThisWeek);
        
        $response['dashboard'] = [
            'summary' => [
                'total_employees' => (int)$empCount,
                'scheduled_today' => (int)$totalSchedToday,
                'no_shift_today' => (int)$noShiftToday,
                'with_shift_this_week' => (int)$withShiftThisWeek,
                'no_shift_this_week' => (int)$noShiftThisWeek
            ],
            'today' => $today,
            'week_start' => $week_start,
            'week_end' => $week_end
        ];
        
    } else {
        // Employee view - personal schedule stats
        $currentMonth = date('Y-m');
        $month_start = date('Y-m-01');
        $month_end = date('Y-m-t');
        
        // Get scheduled days this month
        $monthScheduleRes = $shiftConn->prepare("
            SELECT COUNT(DISTINCT work_date) as scheduled_days
            FROM employee_schedules 
            WHERE employee_id = ? 
            AND work_date BETWEEN ? AND ?
        ");
        $monthScheduleRes->bind_param("sss", $employeeId, $month_start, $month_end);
        $monthScheduleRes->execute();
        $monthScheduleData = $monthScheduleRes->get_result()->fetch_assoc();
        $scheduledDays = $monthScheduleData['scheduled_days'] ?? 0;
        
        // Today's schedule
        $todayScheduleRes = $shiftConn->prepare("
            SELECT es.*, s.shift_code, s.start_time, s.end_time, s.name as shift_name
            FROM employee_schedules es
            LEFT JOIN shifts s ON es.shift_id = s.shift_id
            WHERE es.employee_id = ? AND es.work_date = ?
        ");
        $todayScheduleRes->bind_param("ss", $employeeId, $today);
        $todayScheduleRes->execute();
        $todaySchedule = $todayScheduleRes->get_result()->fetch_assoc();
        
        // Next shift
        $nextShiftRes = $shiftConn->prepare("
            SELECT es.*, s.shift_code, s.start_time, s.end_time, s.name as shift_name
            FROM employee_schedules es
            LEFT JOIN shifts s ON es.shift_id = s.shift_id
            WHERE es.employee_id = ? AND es.work_date > ?
            ORDER BY es.work_date ASC
            LIMIT 1
        ");
        $nextShiftRes->bind_param("ss", $employeeId, $today);
        $nextShiftRes->execute();
        $nextShift = $nextShiftRes->get_result()->fetch_assoc();
        
        $response['dashboard'] = [
            'summary' => [
                'scheduled_days_this_month' => (int)$scheduledDays,
                'today_has_schedule' => !empty($todaySchedule),
                'next_shift_scheduled' => !empty($nextShift)
            ],
            'today_schedule' => $todaySchedule,
            'next_shift' => $nextShift,
            'current_month' => $currentMonth
        ];
    }
    
    echo json_encode(['status' => 'success', 'data' => $response]);
}

function getScheduleData($userId, $empConn, $shiftConn) {
    $employeeId = $_GET['employee_id'] ?? null;
    $workDate = $_GET['work_date'] ?? date('Y-m-d');
    $viewType = $_GET['view_type'] ?? 'daily'; // daily, weekly, monthly
    
    if (!$employeeId) {
        // Get employee ID from user_id
        $empQuery = $empConn->prepare("SELECT employee_id FROM employees WHERE user_id = ?");
        $empQuery->bind_param("s", $userId);
        $empQuery->execute();
        $empResult = $empQuery->get_result();
        
        if ($empResult->num_rows === 0) {
            echo json_encode(['status' => 'error', 'message' => 'Employee not found']);
            return;
        }
        
        $employeeData = $empResult->fetch_assoc();
        $employeeId = $employeeData['employee_id'];
    }
    
    $response = [
        'employee_id' => $employeeId,
        'view_type' => $viewType,
        'schedules' => []
    ];
    
    if ($viewType === 'daily') {
        $scheduleRes = $shiftConn->prepare("
            SELECT es.*, s.shift_code, s.name as shift_name, 
                   s.start_time, s.end_time,
                   es.notes
            FROM employee_schedules es
            LEFT JOIN shifts s ON es.shift_id = s.shift_id
            WHERE es.employee_id = ? AND es.work_date = ?
        ");
        $scheduleRes->bind_param("ss", $employeeId, $workDate);
        $scheduleRes->execute();
        $schedule = $scheduleRes->get_result()->fetch_assoc();
        
        $response['schedules'] = $schedule ? [$schedule] : [];
        $response['work_date'] = $workDate;
        
    } elseif ($viewType === 'weekly') {
        $week_start = $_GET['week_start'] ?? date('Y-m-d', strtotime('monday this week'));
        $week_end = date('Y-m-d', strtotime("$week_start +6 days"));
        
        $scheduleRes = $shiftConn->prepare("
            SELECT es.*, s.shift_code, s.name as shift_name, 
                   s.start_time, s.end_time,
                   es.notes
            FROM employee_schedules es
            LEFT JOIN shifts s ON es.shift_id = s.shift_id
            WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?
            ORDER BY es.work_date ASC
        ");
        $scheduleRes->bind_param("sss", $employeeId, $week_start, $week_end);
        $scheduleRes->execute();
        $schedules = $scheduleRes->get_result();
        
        while ($row = $schedules->fetch_assoc()) {
            $response['schedules'][] = $row;
        }
        
        $response['week_start'] = $week_start;
        $response['week_end'] = $week_end;
        
        // Generate week days array
        $week_days = [];
        for ($i = 0; $i < 7; $i++) {
            $week_days[] = date('Y-m-d', strtotime("$week_start +$i days"));
        }
        $response['week_days'] = $week_days;
        
    } elseif ($viewType === 'monthly') {
        $month = $_GET['month'] ?? date('Y-m');
        $month_start = date('Y-m-01', strtotime($month));
        $month_end = date('Y-m-t', strtotime($month));
        
        $scheduleRes = $shiftConn->prepare("
            SELECT es.*, s.shift_code, s.name as shift_name, 
                   s.start_time, s.end_time,
                   es.notes
            FROM employee_schedules es
            LEFT JOIN shifts s ON es.shift_id = s.shift_id
            WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?
            ORDER BY es.work_date ASC
        ");
        $scheduleRes->bind_param("sss", $employeeId, $month_start, $month_end);
        $scheduleRes->execute();
        $schedules = $scheduleRes->get_result();
        
        while ($row = $schedules->fetch_assoc()) {
            $response['schedules'][] = $row;
        }
        
        $response['month'] = $month;
        $response['month_start'] = $month_start;
        $response['month_end'] = $month_end;
    }
    
    echo json_encode(['status' => 'success', 'data' => $response]);
}

function getFilterData($empConn, $shiftConn) {
    $departmentId = $_GET['department'] ?? '';
    $roleId = $_GET['role'] ?? '';
    $weekStart = $_GET['week_start'] ?? date('Y-m-d', strtotime('monday this week'));
    
    $response = [
        'roles' => [],
        'shifts' => [],
        'departments' => [],
        'week_days' => []
    ];
    
    // Get departments
    $deptRes = $empConn->query("SELECT department_id, name FROM departments ORDER BY name");
    while ($row = $deptRes->fetch_assoc()) {
        $response['departments'][] = $row;
    }
    
    // Get roles based on department
    if ($departmentId) {
        $rolesRes = $empConn->query("
            SELECT DISTINCT p.position_id, p.title
            FROM positions p
            INNER JOIN employees e ON e.position_id = p.position_id
            WHERE e.department_id = '" . $empConn->real_escape_string($departmentId) . "'
            ORDER BY p.title
        ");
        
        while ($row = $rolesRes->fetch_assoc()) {
            $response['roles'][] = $row;
        }
    }
    
    // Get shifts - REMOVED 'color' column
    $shiftsRes = $shiftConn->query("SELECT shift_id, shift_code, name, start_time, end_time FROM shifts ORDER BY start_time");
    while ($row = $shiftsRes->fetch_assoc()) {
        $response['shifts'][] = $row;
    }
    
    // Generate week days
    $week_days = [];
    for ($i = 0; $i < 7; $i++) {
        $week_days[] = [
            'date' => date('Y-m-d', strtotime("$weekStart +$i days")),
            'day_name' => date('D', strtotime("$weekStart +$i days")),
            'day_number' => date('d', strtotime("$weekStart +$i days"))
        ];
    }
    $response['week_days'] = $week_days;
    
    echo json_encode(['status' => 'success', 'data' => $response]);
}

function saveSchedule($shiftConn) {
    $employeeId = $_POST['employee_id'] ?? '';
    $workDate = $_POST['work_date'] ?? '';
    $shiftId = $_POST['shift_id'] ?? null;
    
    if (!$employeeId || !$workDate) {
        echo json_encode(['status' => 'error', 'message' => 'Missing required data']);
        return;
    }
    
    // Load environment variables
    loadEnv(__DIR__ . '/../../.env');
    $bot_token = getenv('DISCORD_BOT_TOKEN');
    
    // Function to send Discord DM
    function sendDiscordDM($bot_token, $discord_id, $message) {
        if (!$bot_token || !$discord_id) return false;
        
        // Create DM channel
        $url = "https://discord.com/api/v10/users/@me/channels";
        $data = ['recipient_id' => $discord_id];
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bot $bot_token",
            "Content-Type: application/json"
        ]);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $res = curl_exec($ch);
        curl_close($ch);

        $res_data = json_decode($res, true);
        $channel_id = $res_data['id'] ?? null;

        if ($channel_id) {
            // Send message
            $url = "https://discord.com/api/v10/channels/$channel_id/messages";
            $data = ['content' => $message];
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                "Authorization: Bot $bot_token",
                "Content-Type: application/json"
            ]);
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            curl_exec($ch);
            curl_close($ch);
            return true;
        }
        return false;
    }

    // Function to load environment variables
    function loadEnv($path) {
        if (!file_exists($path)) return;
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if (!$line || strpos($line, '#') === 0) continue;

            if (strpos($line, '=') !== false) {
                list($name, $value) = explode('=', $line, 2);
                $value = trim($value);
                $value = preg_replace('/^["\'](.*)["\']$/', '$1', $value);
                putenv(trim($name) . "=" . $value);
                $_ENV[trim($name)] = $value;
            }
        }
    }

    // Normalize shift_id
    if ($shiftId === "" || strtolower((string)$shiftId) === "null") {
        $shiftId = null;
    }
    
    // Check if shift exists (only if shiftId is not null)
    if ($shiftId) {
        $checkShift = $shiftConn->prepare("SELECT shift_id FROM shifts WHERE shift_id = ?");
        $checkShift->bind_param("s", $shiftId);
        $checkShift->execute();
        $checkResult = $checkShift->get_result();
        
        if ($checkResult->num_rows === 0) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid shift ID']);
            return;
        }
    }
    
    // Insert or update schedule
    if ($shiftId === null) {
        // Delete schedule
        $stmt = $shiftConn->prepare("DELETE FROM employee_schedules WHERE employee_id = ? AND work_date = ?");
        $stmt->bind_param("ss", $employeeId, $workDate);
        $message = "Schedule removed";
        
        if ($stmt->execute()) {
            // Send Discord notification for removed shift
            if ($bot_token) {
                $discord_stmt = $shiftConn->prepare("SELECT discord_id FROM employee_discord WHERE employee_id = ?");
                $discord_stmt->bind_param("s", $employeeId);
                $discord_stmt->execute();
                $discord_data = $discord_stmt->get_result()->fetch_assoc();
                $discord_stmt->close();

                $discord_id = $discord_data['discord_id'] ?? null;
                if ($discord_id) {
                    $discordMessage = "⚠️ Your shift on $workDate has been **removed**.";
                    sendDiscordDM($bot_token, $discord_id, $discordMessage);
                }
            }
            
            echo json_encode(['status' => 'success', 'message' => $message]);
        } else {
            echo json_encode(['status' => 'error', 'message' => $stmt->error]);
        }
        
    } else {
        // Upsert schedule
        $status = 'scheduled';
        $stmt = $shiftConn->prepare("
            INSERT INTO employee_schedules 
                (employee_id, work_date, shift_id, status, created_at, updated_at)
            VALUES (?, ?, ?, ?, NOW(), NOW())
            ON DUPLICATE KEY UPDATE 
                shift_id = VALUES(shift_id),
                status = VALUES(status),
                updated_at = NOW()
        ");
        $stmt->bind_param("ssss", $employeeId, $workDate, $shiftId, $status);
        
        if ($stmt->execute()) {
            // Send Discord notification for added/updated shift
            if ($bot_token) {
                // Fetch shift details
                $shift_stmt = $shiftConn->prepare("
                    SELECT shift_code, name AS shift_name, start_time, end_time
                    FROM shifts
                    WHERE shift_id = ?
                ");
                $shift_stmt->bind_param("s", $shiftId);
                $shift_stmt->execute();
                $shift_data = $shift_stmt->get_result()->fetch_assoc();
                $shift_stmt->close();

                // Get employee Discord ID
                $discord_stmt = $shiftConn->prepare("SELECT discord_id FROM employee_discord WHERE employee_id = ?");
                $discord_stmt->bind_param("s", $employeeId);
                $discord_stmt->execute();
                $discord_data = $discord_stmt->get_result()->fetch_assoc();
                $discord_stmt->close();

                $discord_id = $discord_data['discord_id'] ?? null;
                
                if ($discord_id) {
                    // Build message
                    if ($shift_data) {
                        $discordMessage = "✅ Your shift for $workDate has been **updated**:\n";
                        $discordMessage .= "⏰ Shift: {$shift_data['shift_code']} - {$shift_data['shift_name']}\n";
                        $discordMessage .= "🕒 Time: {$shift_data['start_time']} - {$shift_data['end_time']}";
                    } else {
                        $discordMessage = "⚠️ Your shift on $workDate has been updated, but shift details are unavailable.";
                    }
                    
                    sendDiscordDM($bot_token, $discord_id, $discordMessage);
                }
            }
            
            echo json_encode(['status' => 'success', 'message' => 'Schedule saved']);
        } else {
            echo json_encode(['status' => 'error', 'message' => $stmt->error]);
        }
    }
    
    if (isset($stmt)) {
        $stmt->close();
    }
}

function saveNote($shiftConn) {
    $employeeId = $_POST['employee_id'] ?? '';
    $workDate = $_POST['work_date'] ?? '';
    $notes = $_POST['notes'] ?? '';
    
    if (!$employeeId || !$workDate) {
        echo json_encode(['status' => 'error', 'message' => 'Missing required data']);
        return;
    }
    
    // Check if schedule exists
    $checkStmt = $shiftConn->prepare("SELECT * FROM employee_schedules WHERE employee_id = ? AND work_date = ?");
    $checkStmt->bind_param("ss", $employeeId, $workDate);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows === 0) {
        // Create new schedule with note only
        $status = 'scheduled';
        $stmt = $shiftConn->prepare("
            INSERT INTO employee_schedules 
                (employee_id, work_date, notes, status, created_at, updated_at)
            VALUES (?, ?, ?, ?, NOW(), NOW())
        ");
        $stmt->bind_param("ssss", $employeeId, $workDate, $notes, $status);
    } else {
        // Update existing schedule
        $stmt = $shiftConn->prepare("
            UPDATE employee_schedules 
            SET notes = ?, updated_at = NOW()
            WHERE employee_id = ? AND work_date = ?
        ");
        $stmt->bind_param("sss", $notes, $employeeId, $workDate);
    }
    
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Note saved']);
    } else {
        echo json_encode(['status' => 'error', 'message' => $stmt->error]);
    }
}

function getScheduleList($userId, $shiftConn) {
    $employeeId = $_GET['employee_id'] ?? null;
    $departmentId = $_GET['department'] ?? '';
    $roleId = $_GET['role'] ?? '';
    $weekStart = $_GET['week_start'] ?? date('Y-m-d', strtotime('monday this week'));
    
    if (!$employeeId && !$departmentId) {
        echo json_encode(['status' => 'error', 'message' => 'Either employee_id or department is required']);
        return;
    }
    
    $response = [
        'employees' => [],
        'schedules' => [],
        'notes' => [],
        'leaves' => [],
        'week_days' => []
    ];
    
    // Generate week days
    $weekEnd = date('Y-m-d', strtotime("$weekStart +6 days"));
    $weekDays = [];
    for ($i = 0; $i < 7; $i++) {
        $date = date('Y-m-d', strtotime("$weekStart +$i days"));
        $weekDays[] = $date;
    }
    $response['week_days'] = $weekDays;
    
    // If specific employee
    if ($employeeId) {
        // Get employee schedule for the week
        $scheduleRes = $shiftConn->prepare("
            SELECT es.*, s.shift_code, s.name as shift_name, 
                   s.start_time, s.end_time
            FROM employee_schedules es
            LEFT JOIN shifts s ON es.shift_id = s.shift_id
            WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?
            ORDER BY es.work_date ASC
        ");
        $scheduleRes->bind_param("sss", $employeeId, $weekStart, $weekEnd);
        $scheduleRes->execute();
        $schedules = $scheduleRes->get_result();
        
        while ($row = $schedules->fetch_assoc()) {
            $response['schedules'][$row['work_date']] = $row;
        }
        
    } elseif ($departmentId && $roleId) {
        // Get all employees in department/role
        // Note: This requires cross-database join or separate query
        
        // Get employee IDs first from employee DB
        $empConn = $GLOBALS['empConn'];
        $employeesRes = $empConn->query("
            SELECT employee_id, employee_code, 
                   CONCAT(first_name, ' ', last_name) AS full_name
            FROM employees
            WHERE department_id = '" . $empConn->real_escape_string($departmentId) . "' 
            AND position_id = '" . $empConn->real_escape_string($roleId) . "'
            ORDER BY first_name
        ");
        
        $employeeIds = [];
        while ($emp = $employeesRes->fetch_assoc()) {
            $response['employees'][] = $emp;
            $employeeIds[] = $emp['employee_id'];
        }
        
        if (!empty($employeeIds)) {
            $employeeIdsStr = "'" . implode("','", array_map([$shiftConn, 'real_escape_string'], $employeeIds)) . "'";
            
            // Get schedules - REMOVED 'color' column
            $scheduleRes = $shiftConn->query("
                SELECT es.*, s.shift_code, s.name as shift_name, 
                       s.start_time, s.end_time
                FROM employee_schedules es
                LEFT JOIN shifts s ON es.shift_id = s.shift_id
                WHERE es.employee_id IN ($employeeIdsStr) 
                AND es.work_date BETWEEN '$weekStart' AND '$weekEnd'
            ");
            
            while ($row = $scheduleRes->fetch_assoc()) {
                if (!isset($response['schedules'][$row['employee_id']])) {
                    $response['schedules'][$row['employee_id']] = [];
                }
                $response['schedules'][$row['employee_id']][$row['work_date']] = $row;
            }
            
            // Get notes
            $notesRes = $shiftConn->query("
                SELECT employee_id, work_date, notes
                FROM employee_schedules
                WHERE employee_id IN ($employeeIdsStr)
                AND work_date BETWEEN '$weekStart' AND '$weekEnd'
            ");
            
            while ($row = $notesRes->fetch_assoc()) {
                if (!isset($response['notes'][$row['employee_id']])) {
                    $response['notes'][$row['employee_id']] = [];
                }
                $response['notes'][$row['employee_id']][$row['work_date']] = $row['notes'];
            }
            
            // Get approved leaves
            $leavesRes = $shiftConn->query("
                SELECT employee_id, start_date, end_date, status 
                FROM leave_requests 
                WHERE status = 'Approved'
                AND employee_id IN ($employeeIdsStr)
                AND (
                    (start_date BETWEEN '$weekStart' AND '$weekEnd') 
                    OR (end_date BETWEEN '$weekStart' AND '$weekEnd') 
                    OR ('$weekStart' BETWEEN start_date AND end_date)
                )
            ");
            
            while ($row = $leavesRes->fetch_assoc()) {
                $empId = $row['employee_id'];
                $start = strtotime($row['start_date']);
                $end   = strtotime($row['end_date']);
                while ($start <= $end) {
                    if (!isset($response['leaves'][$empId])) {
                        $response['leaves'][$empId] = [];
                    }
                    $response['leaves'][$empId][date('Y-m-d', $start)] = true;
                    $start = strtotime('+1 day', $start);
                }
            }
        }
    }
    
    echo json_encode(['status' => 'success', 'data' => $response]);
}

function getShiftDetails($shiftConn) {
    $shiftId = $_GET['shift_id'] ?? '';
    
    if (!$shiftId) {
        // Get all shifts - REMOVED 'color' column
        $shiftsRes = $shiftConn->query("
            SELECT shift_id, shift_code, name, start_time, end_time, 
                   description, break_duration, is_active
            FROM shifts 
            ORDER BY start_time
        ");
        
        $shifts = [];
        while ($row = $shiftsRes->fetch_assoc()) {
            $shifts[] = $row;
        }
        
        echo json_encode(['status' => 'success', 'data' => ['shifts' => $shifts]]);
        return;
    }
    
    // Get specific shift - REMOVED 'color' column
    $shiftRes = $shiftConn->prepare("
        SELECT shift_id, shift_code, name, start_time, end_time, 
               description, break_duration, is_active
        FROM shifts 
        WHERE shift_id = ?
    ");
    $shiftRes->bind_param("s", $shiftId);
    $shiftRes->execute();
    $shiftResult = $shiftRes->get_result();
    
    if ($shiftResult->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Shift not found']);
        return;
    }
    
    $shift = $shiftResult->fetch_assoc();
    echo json_encode(['status' => 'success', 'data' => $shift]);
}

function getDiscordStatus($userId, $shiftConn) {
    // Get employee ID from user_id
    $empConn = $GLOBALS['empConn'];
    $empQuery = $empConn->prepare("SELECT employee_id FROM employees WHERE user_id = ?");
    $empQuery->bind_param("s", $userId);
    $empQuery->execute();
    $empResult = $empQuery->get_result();
    
    if ($empResult->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Employee not found']);
        return;
    }
    
    $employeeData = $empResult->fetch_assoc();
    $employeeId = $employeeData['employee_id'];
    
    // Check Discord connection
    $discordRes = $shiftConn->prepare("SELECT discord_id, connected_at FROM employee_discord WHERE employee_id = ?");
    $discordRes->bind_param("s", $employeeId);
    $discordRes->execute();
    $discordResult = $discordRes->get_result();
    
    $connected = $discordResult->num_rows > 0;
    $discordData = $connected ? $discordResult->fetch_assoc() : null;
    
    $response = [
        'connected' => $connected,
        'discord_data' => $discordData
    ];
    
    echo json_encode(['status' => 'success', 'data' => $response]);
}
?>