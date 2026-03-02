<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include heartbeat file
require_once '../config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('Time & Attendance');

// Your existing time.php logic continues here

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Convert full file path to relative URL
function imageUrl($fullPath) {
    if (empty($fullPath)) return '';

    $fullPath = str_replace('\\', '/', $fullPath);

    if (strpos($fullPath, '/public_html/') !== false) {
        $relative = substr($fullPath, strpos($fullPath, '/public_html/') + strlen('/public_html'));
    } else {
        $relative = $fullPath;
    }

    return $relative;
}
?>

<?php


date_default_timezone_set('Asia/Manila');

// DB CONNECTIONS
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';
$mainConn = $conn;

// Helper: set flash message
function set_flash_message(string $type, string $message) {
    $_SESSION['flash_message'] = [
        'type' => $type, // success | error
        'text' => $message
    ];
}

// Get schedule
function get_schedule(mysqli $db, string $employee_id, string $work_date): ?array {
    $sql = "
        SELECT es.schedule_id, es.work_date, s.shift_id, s.name AS shift_name,
               s.start_time, s.end_time, s.is_overnight
        FROM employee_schedules es
        INNER JOIN shifts s ON es.shift_id = s.shift_id
        WHERE es.employee_id = ? AND es.work_date = ?
        LIMIT 1
    ";
    $stmt = $db->prepare($sql);
    $stmt->bind_param('ss', $employee_id, $work_date);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) return $res->fetch_assoc();
    return null;
}

// Fetch attendance
function get_attendance(mysqli $db, string $schedule_id, string $user_id): ?array {
    $sql = "SELECT * FROM attendance WHERE schedule_id = ? AND user_id = ? LIMIT 1";
    $stmt = $db->prepare($sql);
    $stmt->bind_param('ss', $schedule_id, $user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) return null;
    return $res->fetch_assoc();
}

// AI Analysis Functions
function getAIAttendanceInsights($mainConn, $empConn, $employee_id = null, $department_id = null) {
    $insights = [];
    
    // Get attendance patterns for the last 30 days
    $sql = "
        SELECT 
            e.employee_id,
            CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
            d.name AS department,
            s.work_date,
            DAYNAME(s.work_date) as day_of_week,
            a.clock_in,
            a.clock_out,
            a.break_violation,
            a.hours_worked,
            TIMEDIFF(a.clock_in, CONCAT(s.work_date, ' ', sh.start_time)) as late_minutes
        FROM hr3_maindbhr3.attendance a
        JOIN hr3_maindbhr3.employee_schedules s ON a.schedule_id = s.schedule_id
        JOIN hr3_employeedbhr3.employees e ON s.employee_id = e.employee_id
        LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
        JOIN hr3_maindbhr3.shifts sh ON s.shift_id = sh.shift_id
        WHERE s.work_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    ";
    
    if ($employee_id) {
        $sql .= " AND e.employee_id = '" . $mainConn->real_escape_string($employee_id) . "'";
    }
    if ($department_id) {
        $sql .= " AND e.department_id = '" . $empConn->real_escape_string($department_id) . "'";
    }
    
    $sql .= " ORDER BY s.work_date DESC";
    
    $result = $mainConn->query($sql);
    $attendance_data = [];
    while ($row = $result->fetch_assoc()) {
        $attendance_data[] = $row;
    }
    
    if (empty($attendance_data)) {
        return ["No attendance data available for analysis"];
    }
    
    // Calculate patterns
    $late_count = 0;
    $early_departure_count = 0;
    $break_violations = 0;
    $day_patterns = [];
    $employee_totals = [];
    
    foreach ($attendance_data as $record) {
        $emp = $record['employee_name'];
        $day = $record['day_of_week'];
        
        if (!isset($employee_totals[$emp])) {
            $employee_totals[$emp] = ['days' => 0, 'late' => 0, 'violations' => 0];
        }
        
        $employee_totals[$emp]['days']++;
        
        // Check for lateness (more than 15 minutes late)
        if (isset($record['late_minutes']) && strtotime($record['late_minutes']) > strtotime('00:15:00')) {
            $late_count++;
            $employee_totals[$emp]['late']++;
        }
        
        if ($record['break_violation']) {
            $break_violations++;
            $employee_totals[$emp]['violations']++;
        }
        
        // Track patterns by day of week
        if (!isset($day_patterns[$day])) {
            $day_patterns[$day] = ['total' => 0, 'late' => 0];
        }
        $day_patterns[$day]['total']++;
        if (isset($record['late_minutes']) && strtotime($record['late_minutes']) > strtotime('00:15:00')) {
            $day_patterns[$day]['late']++;
        }
    }
    
    // Generate AI Insights
    $total_records = count($attendance_data);
    $late_percentage = $total_records > 0 ? round(($late_count / $total_records) * 100) : 0;
    
    // 1. Overall Pattern
    if ($late_percentage > 20) {
        $insights[] = [
            'type' => 'warning',
            'title' => 'High Lateness Rate',
            'message' => "{$late_percentage}% of clock-ins are late. Consider reviewing shift start times."
        ];
    } else {
        $insights[] = [
            'type' => 'success',
            'title' => 'Good Punctuality',
            'message' => "Only {$late_percentage}% late rate. Great job!"
        ];
    }
    
    // 2. Day-specific patterns
    $problem_days = [];
    foreach ($day_patterns as $day => $stats) {
        if ($stats['total'] > 0) {
            $late_pct = round(($stats['late'] / $stats['total']) * 100);
            if ($late_pct > 30) {
                $problem_days[] = $day;
            }
        }
    }
    
    if (!empty($problem_days)) {
        $insights[] = [
            'type' => 'info',
            'title' => 'Problem Days Detected',
            'message' => "High lateness on: " . implode(', ', array_unique($problem_days))
        ];
    }
    
    // 3. Break violation trends
    if ($break_violations > 0) {
        $violation_pct = round(($break_violations / $total_records) * 100);
        if ($violation_pct > 15) {
            $insights[] = [
                'type' => 'warning',
                'title' => 'Break Time Abuse',
                'message' => "{$violation_pct}% of breaks exceed allowed time. Consider sending reminders."
            ];
        }
    }
    
    // 4. Employee-specific recommendations
    $at_risk_employees = [];
    foreach ($employee_totals as $emp => $stats) {
        if ($stats['days'] >= 5) {
            $late_ratio = round(($stats['late'] / $stats['days']) * 100);
            if ($late_ratio > 30) {
                $at_risk_employees[] = $emp;
            }
        }
    }
    
    if (!empty($at_risk_employees) && count($at_risk_employees) <= 3) {
        $insights[] = [
            'type' => 'warning',
            'title' => 'At-Risk Employees',
            'message' => "These employees need attention: " . implode(', ', $at_risk_employees)
        ];
    }
    
    // 5. Productivity pattern
    $total_hours = array_sum(array_column($attendance_data, 'hours_worked'));
    $avg_hours = $total_records > 0 ? round($total_hours / $total_records, 1) : 0;
    
    $insights[] = [
        'type' => 'info',
        'title' => 'Productivity Insight',
        'message' => "Average daily hours worked: {$avg_hours}. " . ($avg_hours < 7 ? "Consider schedule optimization." : "Good productivity level.")
    ];
    
    return $insights;
}

function getAIPredictions($mainConn, $empConn, $employee_id = null) {
    $predictions = [];
    
    // Get last 3 months attendance patterns for prediction
    $sql = "
        SELECT 
            e.employee_id,
            e.first_name,
            e.last_name,
            MONTH(s.work_date) as month,
            DAYOFWEEK(s.work_date) as weekday,
            COUNT(CASE WHEN a.clock_in > CONCAT(s.work_date, ' ', sh.start_time) THEN 1 END) as late_count,
            COUNT(*) as total_days
        FROM hr3_maindbhr3.employee_schedules s
        JOIN hr3_employeedbhr3.employees e ON s.employee_id = e.employee_id
        LEFT JOIN hr3_maindbhr3.attendance a ON s.schedule_id = a.schedule_id
        JOIN hr3_maindbhr3.shifts sh ON s.shift_id = sh.shift_id
        WHERE s.work_date >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
    ";
    
    if ($employee_id) {
        $sql .= " AND e.employee_id = '" . $mainConn->real_escape_string($employee_id) . "'";
    }
    
    $sql .= " GROUP BY e.employee_id, MONTH(s.work_date), DAYOFWEEK(s.work_date)";
    
    $result = $mainConn->query($sql);
    
    $risk_scores = [];
    while ($row = $result->fetch_assoc()) {
        $emp_key = $row['employee_id'];
        if (!isset($risk_scores[$emp_key])) {
            $risk_scores[$emp_key] = [
                'name' => $row['first_name'] . ' ' . $row['last_name'],
                'total_days' => 0,
                'late_patterns' => [],
                'weekday_risk' => []
            ];
        }
        
        if ($row['total_days'] > 0) {
            $late_ratio = $row['late_count'] / $row['total_days'];
            if ($late_ratio > 0.3) {
                $risk_scores[$emp_key]['weekday_risk'][$row['weekday']] = $late_ratio;
            }
        }
    }
    
    // Generate predictions based on patterns
    $today = date('w'); // 0 (Sunday) to 6 (Saturday)
    $tomorrow = date('w', strtotime('+1 day'));
    
    foreach ($risk_scores as $emp_id => $data) {
        // Predict tomorrow's attendance
        if (isset($data['weekday_risk'][$tomorrow])) {
            $risk = $data['weekday_risk'][$tomorrow];
            if ($risk > 0.5) {
                $predictions[] = [
                    'employee' => $data['name'],
                    'prediction' => 'HIGH RISK of lateness tomorrow',
                    'confidence' => round($risk * 100) . '%'
                ];
            }
        }
        
        // Check for Monday pattern
        if ($today == 0 && isset($data['weekday_risk'][1]) && $data['weekday_risk'][1] > 0.4) {
            $predictions[] = [
                'employee' => $data['name'],
                'prediction' => 'Likely to be late tomorrow (Monday pattern)',
                'confidence' => round($data['weekday_risk'][1] * 100) . '%'
            ];
        }
    }
    
    // Department-wide predictions
    $dept_sql = "
        SELECT 
            d.name as department,
            COUNT(CASE WHEN a.break_violation = 1 THEN 1 END) as violation_count,
            COUNT(DISTINCT e.employee_id) as emp_count
        FROM hr3_employeedbhr3.departments d
        JOIN hr3_employeedbhr3.employees e ON d.department_id = e.department_id
        JOIN hr3_maindbhr3.employee_schedules s ON e.employee_id = s.employee_id
        LEFT JOIN hr3_maindbhr3.attendance a ON s.schedule_id = a.schedule_id
        WHERE s.work_date >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)
        GROUP BY d.department_id
        HAVING emp_count > 0
    ";
    
    $dept_result = $mainConn->query($dept_sql);
    while ($dept = $dept_result->fetch_assoc()) {
        if ($dept['violation_count'] > 10) {
            $predictions[] = [
                'department' => $dept['department'],
                'prediction' => 'Break violations trending up',
                'recommendation' => 'Schedule department meeting about break policies'
            ];
        }
    }
    
    return $predictions;
}

// Handle POST
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['manual_submit'])) {
    $employee_id = $_POST['employee_id'];
    $work_date   = $_POST['work_date'];
    $clock_in    = !empty($_POST['clock_in']) ? $_POST['clock_in'] : null;
    $clock_out   = !empty($_POST['clock_out']) ? $_POST['clock_out'] : null;
    $remarks     = !empty($_POST['remarks']) ? $_POST['remarks'] : "Manual Entry";

    // Step 1: Find schedule
   // Step 1: Find schedule
$sched = get_schedule($mainConn, $employee_id, $work_date);
if (!$sched) {
    set_flash_message('error', "No schedule found for employee on {$work_date}");
} else {
    $schedule_id = $sched['schedule_id'];

    // Step 2: Find employee user_id
    $empStmt = $empConn->prepare("SELECT user_id FROM employees WHERE employee_id = ? LIMIT 1");
    $empStmt->bind_param('s', $employee_id);
    $empStmt->execute();
    $empRes = $empStmt->get_result();

    if (!$empRes || $empRes->num_rows == 0) {
        set_flash_message('error', "No employee record found for employee_id {$employee_id}");
    } else {
        $row = $empRes->fetch_assoc();
        $user_id = $row['user_id'];

        if (empty($user_id)) {
            set_flash_message('error', "This employee has no linked account (no user_id). Manual clock-in is not allowed.");
        } else {
            // Step 3: Calculate worked hours
            $workedHours = null;
            $clockInDT = $clock_outDT = null;

            if ($clock_in) $clockInDT = "$work_date $clock_in:00";
            if ($clock_out) $clockOutDT = "$work_date $clock_out:00";

            if ($clock_in && $clock_out) {
                $inDT  = new DateTime($clockInDT);
                $outDT = new DateTime($clockOutDT);
                if ($outDT < $inDT) $outDT->modify('+1 day'); // overnight
                $seconds = $outDT->getTimestamp() - $inDT->getTimestamp();
                $workedHours = max(0, $seconds / 3600);
            }

            // Step 4: Insert / Update attendance
            $attendance = get_attendance($mainConn, $schedule_id, $user_id);

            if ($attendance === null) {
                // INSERT
                $ins = $mainConn->prepare("
                    INSERT INTO attendance (attendance_id, schedule_id, user_id, clock_in, clock_out, remarks, hours_worked)
                    VALUES (UUID(), ?, ?, ?, ?, ?, ?)
                ");
                $ins->bind_param('sssssd', $schedule_id, $user_id, $clockInDT, $clockOutDT, $remarks, $workedHours);

                if ($ins->execute()) {
                    set_flash_message('success', "Attendance added for {$work_date}");
                } else {
                    set_flash_message('error', "Insert Error: " . $ins->error);
                }
            } else {
                // UPDATE
                $upd = $mainConn->prepare("
                    UPDATE attendance
                       SET clock_in = ?, clock_out = ?, remarks = ?, hours_worked = ?
                     WHERE attendance_id = ?
                     LIMIT 1
                ");
                $upd->bind_param('sssds', $clockInDT, $clockOutDT, $remarks, $workedHours, $attendance['attendance_id']);

                if ($upd->execute()) {
                    set_flash_message('success', "Attendance updated for {$work_date}");
                } else {
                    set_flash_message('error', "Update Error: " . $upd->error);
                }
            }
        }
    }
}
}

?>



<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title> Time and Attendance | Log</title>
  <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
  <style>
    .ai-insight-card {
        transition: all 0.3s ease;
    }
    .ai-insight-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
    }
    .prediction-badge {
        animation: pulse 2s infinite;
    }
    @keyframes pulse {
        0% { opacity: 1; }
        50% { opacity: 0.8; }
        100% { opacity: 1; }
    }
  </style>
</head>
<body class="h-screen overflow-hidden">
  <div class="flex h-full">
    <!-- Sidebar -->
    <?php include '../sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto">
      <main class="p-6 space-y-4">
        <div class="flex items-center justify-between border-b">
              <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Time and Attendance | Log</h2>
          <?php include '../profile.php'; ?>
        </div>
        <?php include 'timenavbar.php'; ?>
      </main>

      <!-- Attendance Table -->
      <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mb-2">
<?php
// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, ['Admin', 'Manager'])): 
?>
<!-- AI Insights Section -->
<div class="mb-8">
    <div class="flex items-center gap-2 mb-4">
        <i data-lucide="brain" class="w-6 h-6 text-purple-600"></i>
        <h3 class="text-lg font-semibold text-gray-800">AI Attendance Insights</h3>
        <span class="bg-purple-100 text-purple-800 text-xs font-medium px-2.5 py-0.5 rounded">Live Analysis</span>
    </div>
    
    <?php
    $userDeptId = null;
    if ($roles === 'Manager' && !empty($employeeId)) {
        $stmt = $empConn->prepare("SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1");
        $stmt->bind_param("s", $employeeId);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $userDeptId = $row['department_id'];
        }
        $stmt->close();
    }
    
    $insights = getAIAttendanceInsights($mainConn, $empConn, null, $userDeptId);
    $predictions = getAIPredictions($mainConn, $empConn);
    ?>
    
    <!-- Insights Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-4">
        <?php foreach ($insights as $index => $insight): ?>
        <div class="ai-insight-card bg-gradient-to-br <?php 
            echo $insight['type'] == 'warning' ? 'from-orange-50 to-red-50 border-l-4 border-red-500' : 
                 ($insight['type'] == 'success' ? 'from-green-50 to-emerald-50 border-l-4 border-green-500' : 
                 'from-blue-50 to-indigo-50 border-l-4 border-blue-500'); 
        ?> p-4 rounded-lg shadow-sm">
            <div class="flex items-start gap-3">
                <div class="mt-1">
                    <?php if ($insight['type'] == 'warning'): ?>
                        <i data-lucide="alert-triangle" class="w-5 h-5 text-red-600"></i>
                    <?php elseif ($insight['type'] == 'success'): ?>
                        <i data-lucide="check-circle" class="w-5 h-5 text-green-600"></i>
                    <?php else: ?>
                        <i data-lucide="info" class="w-5 h-5 text-blue-600"></i>
                    <?php endif; ?>
                </div>
                <div>
                    <h4 class="font-semibold text-gray-800 text-sm"><?= $insight['title'] ?></h4>
                    <p class="text-sm text-gray-600 mt-1"><?= $insight['message'] ?></p>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    
    <!-- Predictions Section -->
    <?php if (!empty($predictions)): ?>
    <div class="mt-6 bg-gradient-to-r from-purple-50 to-pink-50 rounded-lg p-4 border border-purple-200">
        <div class="flex items-center gap-2 mb-3">
            <i data-lucide="sparkles" class="w-5 h-5 text-purple-600"></i>
            <h4 class="font-semibold text-gray-800">AI Predictions for Tomorrow</h4>
        </div>
        <div class="space-y-2">
            <?php foreach ($predictions as $prediction): ?>
            <div class="prediction-badge flex items-center justify-between bg-white bg-opacity-70 p-3 rounded-lg">
                <div>
                    <?php if (isset($prediction['employee'])): ?>
                        <span class="font-medium text-gray-800"><?= $prediction['employee'] ?></span>
                    <?php else: ?>
                        <span class="font-medium text-gray-800"><?= $prediction['department'] ?> Department</span>
                    <?php endif; ?>
                    <span class="text-sm text-gray-600 ml-2"><?= $prediction['prediction'] ?></span>
                </div>
                <?php if (isset($prediction['confidence'])): ?>
                <span class="text-xs font-medium px-2 py-1 bg-purple-100 text-purple-700 rounded-full">
                    Confidence: <?= $prediction['confidence'] ?>
                </span>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Dashboard Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mt-6">
  <?php
// --- DASHBOARD METRICS ---

// SESSION DATA (make sure you have this from your session)
$userId     = $_SESSION['user_id'] ?? null;
$employeeId = $_SESSION['employee_id'] ?? null;
$roles      = $_SESSION['roles'] ?? 'Employee';

// --- GET MANAGER DEPARTMENT ---
$userDeptId = null;
if ($roles === 'Manager' && !empty($employeeId)) {
    $stmt = $empConn->prepare("
        SELECT department_id 
        FROM employees 
        WHERE employee_id = ? 
        LIMIT 1
    ");
    $stmt->bind_param("s", $employeeId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $userDeptId = $row['department_id'];
    }
    $stmt->close();
}

// --- DEPARTMENT FILTER ---
$deptFilter = ($roles === 'Manager' && !empty($userDeptId)) 
    ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."' "
    : "";

// --- Total employees ---
$empCountRes = $empConn->query("
    SELECT COUNT(*) AS total 
    FROM employees e
    " . ($roles === 'Manager' && !empty($userDeptId) ? "WHERE e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : "")
);
$empCount = $empCountRes->fetch_assoc()['total'] ?? 0;

// --- Today's date ---
$today = date("Y-m-d");

// --- Total scheduled today ---
$schedRes = $mainConn->prepare("
    SELECT COUNT(*) AS total_sched
    FROM employee_schedules es
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
    WHERE es.work_date = ? $deptFilter
");
$schedRes->bind_param("s", $today);
$schedRes->execute();
$schedData = $schedRes->get_result()->fetch_assoc();
$totalSched = $schedData['total_sched'] ?? 0;

// --- Attendance today ---
$attRes = $mainConn->prepare("
    SELECT COUNT(*) AS total_att
    FROM attendance a
    JOIN employee_schedules es ON a.schedule_id = es.schedule_id
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
    WHERE es.work_date = ? $deptFilter
");
$attRes->bind_param("s", $today);
$attRes->execute();
$attData = $attRes->get_result()->fetch_assoc();
$totalAtt = $attData['total_att'] ?? 0;

// --- Hours worked today ---
$hoursRes = $mainConn->prepare("
    SELECT SUM(a.hours_worked) AS total_hours
    FROM attendance a
    JOIN employee_schedules es ON a.schedule_id = es.schedule_id
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
    WHERE es.work_date = ? $deptFilter
");
$hoursRes->bind_param("s", $today);
$hoursRes->execute();
$hoursData = $hoursRes->get_result()->fetch_assoc();
$totalHours = round($hoursData['total_hours'] ?? 0, 2);
?>

  <!-- Card: Employees -->
  <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
    <div>
      <h3 class="text-gray-500 text-sm">Total Employees</h3>
      <p class="text-2xl font-bold text-gray-800"><?= $empCount ?></p>
    </div>
    <i data-lucide="users" class="w-8 h-8 text-blue-500"></i>
  </div>

  <!-- Card: Scheduled Today -->
  <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
    <div>
      <h3 class="text-gray-500 text-sm">Scheduled Today</h3>
      <p class="text-2xl font-bold text-gray-800"><?= $totalSched ?></p>
    </div>
    <i data-lucide="calendar" class="w-8 h-8 text-green-500"></i>
  </div>

  <!-- Card: Attendance Today -->
  <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
    <div>
      <h3 class="text-gray-500 text-sm">Attendance Today</h3>
      <p class="text-2xl font-bold text-gray-800"><?= $totalAtt ?></p>
    </div>
    <i data-lucide="clock" class="w-8 h-8 text-purple-500"></i>
  </div>

  <!-- Card: Total Hours Worked -->
  <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
    <div>
      <h3 class="text-gray-500 text-sm">Hours Worked Today</h3>
      <p class="text-2xl font-bold text-gray-800"><?= $totalHours ?></p>
    </div>
    <i data-lucide="activity" class="w-8 h-8 text-red-500"></i>
  </div>
</div>


        <?php 
else: 
  
endif; 
?>
<script>
  // re-render lucide icons for dynamically loaded PHP content
  document.addEventListener("DOMContentLoaded", function () {
    lucide.createIcons();
  });
</script>


<?php
// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, ['Admin', 'Manager'])): 
?>
<!-- Include jQuery and Select2 CSS/JS -->
<!-- jQuery (single version) -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

<!-- DataTables CSS & JS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<!-- Select2 CSS & JS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<!-- Manual Clock In/Out Form -->
<div class="bg-white shadow-md rounded-2xl p-6 w-full mx-auto mt-10">
  <h2 class="text-xl font-bold mb-4">Manual Clock In/Out</h2>
  
<?php if (!empty($_SESSION['flash_message'])): ?>
<?php $f = $_SESSION['flash_message']; ?>
<div class="mb-4 p-3 rounded-lg
    <?= $f['type'] === 'success'
        ? 'bg-green-100 text-green-800'
        : 'bg-red-100 text-red-800'; ?>">
    <?= htmlspecialchars($f['text']) ?>
</div>
<?php unset($_SESSION['flash_message']); ?>
<?php endif; ?>


  <form method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <!-- Select Employee -->
<div>
  <label class="block text-sm font-medium text-gray-700">Employee</label>
  <select id="employee-select" name="employee_id" class="w-full border rounded-lg p-2" required>
    <option value="">Select Employee</option>
    <?php
    $user_role = $_SESSION['roles'] ?? 'Employee';
    $user_department_id = $_SESSION['department_id'] ?? '';

    $empSql = "SELECT employee_id, CONCAT(first_name,' ',last_name) AS name FROM hr3_employeedbhr3.employees WHERE 1=1";

    // Manager: filter by department
    if ($user_role === 'Manager' && $user_department_id) {
        $empSql .= " AND department_id = '" . $empConn->real_escape_string($user_department_id) . "'";
    }

    $empSql .= " ORDER BY name";

    $empRes = $empConn->query($empSql);
    while ($emp = $empRes->fetch_assoc()) {
        echo "<option value='{$emp['employee_id']}'>" . htmlspecialchars($emp['name']) . "</option>";
    }
    ?>
  </select>
</div>


    <!-- Work Date -->
    <div>
      <label class="block text-sm font-medium text-gray-700">Work Date</label>
      <input type="date" name="work_date" class="w-full border rounded-lg p-2" required>
    </div>

    <!-- Clock In -->
    <div>
      <label class="block text-sm font-medium text-gray-700">Clock In</label>
      <input type="time" name="clock_in" class="w-full border rounded-lg p-2">
    </div>

    <!-- Clock Out -->
    <div>
      <label class="block text-sm font-medium text-gray-700">Clock Out</label>
      <input type="time" name="clock_out" class="w-full border rounded-lg p-2">
    </div>

    <!-- Remarks -->
    <div class="md:col-span-2">
      <label class="block text-sm font-medium text-gray-700">Remarks</label>
      <textarea name="remarks" class="w-full border rounded-lg p-2" rows="2"></textarea>
    </div>

    <!-- Submit -->
    <div class="md:col-span-2 text-right">
      <button type="submit" name="manual_submit" class="bg-gray-800 hover:bg-gray-900 text-white hover:text-yellow-500 px-4 py-2 rounded w-full sm:w-auto">
        Save Attendance
      </button>
    </div>
  </form>
</div>



<script>
  $(document).ready(function() {
    // Make the employee dropdown searchable
    $('#employee-select').select2({
      placeholder: "Select Employee",
      allowClear: true
    });
  });
</script>



<?php

// DB connections
include __DIR__ . '/../dbconnection/dbEmployee.php'; // hr3_employeedbhr3
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php'; // hr3_maindbhr3
$mainConn = $conn;

// Get role and department from session
$user_role = $_SESSION['roles'] ?? 'Employee';
$user_department_id = $_SESSION['department_id'] ?? '';

// Helper function for hours worked
function formatHoursWorked($decimalHours) {
    if ($decimalHours === null || $decimalHours === '') return '';
    $totalMinutes = round($decimalHours * 60);
    $hours = floor($totalMinutes / 60);
    $minutes = $totalMinutes % 60;
    $text = '';
    if ($hours > 0) $text .= $hours . ' hr' . ($hours > 1 ? 's ' : ' ');
    if ($minutes > 0) $text .= $minutes . ' min';
    if ($hours == 0 && $minutes == 0) $text = '0 min';
    return $text;
}

// Optional: imageUrl function
if (!function_exists('imageUrl')) {
    function imageUrl($filename) {
        if (!$filename) return '';
        $fullPath = __DIR__ . '/../uploads/attendance/' . $filename;
        return file_exists($fullPath) ? $fullPath : '';
    }
}

// ------------------- ROLE-AWARE FILTER -------------------
$departmentFilter = '';
if ($user_role === 'Manager' && $user_department_id) {
    $departmentFilter = "WHERE e.department_id = '" . $empConn->real_escape_string($user_department_id) . "'";
}

// ------------------- MAIN QUERY -------------------
$sql = "
SELECT 
    e.employee_id,
    CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
    d.name AS department_name,
    p.title AS position,
    u.username,
    s.work_date,
    a.clock_in,
    a.clock_out,
    a.break_in,
    a.break_out,
    a.break_violation,
    a.break_over_minutes,
    a.clock_in_image,
    a.clock_out_image,
    a.hours_worked,
    a.remarks
FROM hr3_maindbhr3.attendance a
JOIN hr3_maindbhr3.users u ON a.user_id = u.user_id
JOIN hr3_maindbhr3.employee_schedules s ON a.schedule_id = s.schedule_id
JOIN hr3_employeedbhr3.employees e ON s.employee_id = e.employee_id
LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
$departmentFilter
ORDER BY e.employee_id ASC, s.work_date DESC
";

$result = $mainConn->query($sql);
if (!$result) die("Query failed: " . $mainConn->error);
?>

<div class="overflow-x-auto p-4 bg-gray-50">
  
<!-- Filter + Export Section -->
<div class="flex flex-wrap items-center justify-between mb-4 space-y-2">
  <div class="flex items-center space-x-2">
    <label for="employeeFilter" class="font-semibold text-gray-700">Employee:</label>
    <input type="text" id="employeeFilter" class="border rounded px-2 py-1 text-sm" placeholder="Enter employee name">
  </div>

  <div class="flex items-center space-x-2">
    <label for="startDate" class="font-semibold text-gray-700">From:</label>
    <input type="date" id="startDate" class="border rounded px-2 py-1 text-sm">

    <label for="endDate" class="font-semibold text-gray-700">To:</label>
    <input type="date" id="endDate" class="border rounded px-2 py-1 text-sm">

    <button id="applyFilter" class="bg-blue-600 text-white px-3 py-1 rounded hover:bg-blue-700 text-sm">Apply Filter</button>

    <!-- Export PDF Button -->
    <button id="exportPDF" class="bg-green-600 text-white px-3 py-1 rounded hover:bg-green-700 text-sm">Export PDF</button>
  </div>
</div>
<script>

    // Initialize DataTable
    const table = $('#attendanceTable').DataTable({
        "order": [[0, "asc"], [5, "desc"]], // Default sorting
        "pageLength": 10,
        "lengthMenu": [10, 25, 50, 100],
        "columnDefs": [
            { "orderable": false, "targets": [10, 11] } // Disable sorting on image columns
        ]
    });
    </script>

<div class="overflow-x-auto">
  <table id="attendanceTable" class="min-w-full divide-y divide-gray-300 table-auto text-xs md:text-sm">
    <thead class="bg-gray-100">
      <tr>
        <th class="px-2 py-1 text-left font-semibold text-gray-700">Employee</th>
        <th class="px-2 py-1 text-left font-semibold text-gray-700">Username</th>
        <th class="px-2 py-1 text-left font-semibold text-gray-700">Work Date</th>
        <th class="px-2 py-1 text-left font-semibold text-gray-700">Clock In</th>
        <th class="px-2 py-1 text-left font-semibold text-gray-700">Clock Out</th>
        <th class="px-2 py-1 text-left font-semibold text-gray-700">Break In</th>
        <th class="px-2 py-1 text-left font-semibold text-gray-700">Break Out</th>
        <th class="px-2 py-1 text-left font-semibold text-gray-700">Break Violation</th>
        <th class="px-2 py-1 text-left font-semibold text-gray-700">Clock In Photo</th>
        <th class="px-2 py-1 text-left font-semibold text-gray-700">Clock Out Photo</th>
        <th class="px-2 py-1 text-left font-semibold text-gray-700">Hours Worked</th>
        <th class="px-2 py-1 text-left font-semibold text-gray-700">Remarks</th>
      </tr>
    </thead>

    <tbody class="bg-white divide-y divide-gray-200">
      <?php if ($result->num_rows > 0): ?>
        <?php while ($row = $result->fetch_assoc()): ?>
          <tr class="<?= $row['break_violation'] ? 'bg-red-50' : '' ?>">
            <td class="px-2 py-1">
              <div class="font-semibold text-gray-900 text-sm"><?= htmlspecialchars($row['employee_name']) ?></div>
              <div class="text-xs text-gray-600"><?= htmlspecialchars($row['position']) ?> • <?= htmlspecialchars($row['department_name']) ?></div>
              <div class="text-[10px] text-gray-400">ID: <?= htmlspecialchars($row['employee_id']) ?></div>
            </td>
            <td class="px-2 py-1 text-sm"><?= htmlspecialchars($row['username']) ?></td>
            <td class="px-2 py-1 text-sm"><?= htmlspecialchars($row['work_date']) ?></td>
            <td class="px-2 py-1 text-sm"><?= htmlspecialchars($row['clock_in'] ?? 'Not Clocked In') ?></td>
            <td class="px-2 py-1 text-sm"><?= htmlspecialchars($row['clock_out'] ?? 'Not Clocked Out') ?></td>
            <td class="px-2 py-1 text-sm"><?= htmlspecialchars($row['break_in'] ?? 'Not Started') ?></td>
            <td class="px-2 py-1 text-sm"><?= htmlspecialchars($row['break_out'] ?? 'Not Ended') ?></td>
            <td class="px-2 py-1 text-red-600 font-semibold text-sm">
              <?= $row['break_violation'] ? "Exceeded {$row['break_over_minutes']} min" : '-' ?>
            </td>
            <td class="px-2 py-1">
              <?php if ($row['clock_in_image']): ?>
                <img src="/public_html/<?= htmlspecialchars(imageUrl($row['clock_in_image'])) ?>"
                     data-src="/public_html/<?= htmlspecialchars(imageUrl($row['clock_in_image'])) ?>"
                     class="h-12 w-12 object-cover rounded border preview-img">
              <?php else: ?>No Photo<?php endif; ?>
            </td>
            <td class="px-2 py-1">
              <?php if ($row['clock_out_image']): ?>
                <img src="/public_html/<?= htmlspecialchars(imageUrl($row['clock_out_image'])) ?>"
                     data-src="/public_html/<?= htmlspecialchars(imageUrl($row['clock_out_image'])) ?>"
                     class="h-12 w-12 object-cover rounded border preview-img">
              <?php else: ?>No Photo<?php endif; ?>
            </td>
            <td class="px-2 py-1 text-sm"><?= htmlspecialchars(formatHoursWorked($row['hours_worked'])) ?></td>
            <td class="px-2 py-1 text-sm"><?= htmlspecialchars($row['remarks'] ?? '-') ?></td>
          </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr><td colspan="12" class="text-center text-gray-500 py-2 text-sm">No attendance records found.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

</div>




<!-- Image Preview Modal -->
<div id="imagePreviewModal" class="fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center hidden z-50">
  <div class="relative">
    <button id="closeImagePreview" class="absolute top-2 right-2 text-white text-3xl font-bold">&times;</button>
    <img id="imagePreview" src="" class="max-w-[90vw] max-h-[90vh] rounded shadow-lg" alt="Preview">
  </div>
</div>

<script>
document.querySelectorAll('.preview-img').forEach(img => {
  img.addEventListener('click', function() {
    const src = this.dataset.src;
    const modal = document.getElementById('imagePreviewModal');
    document.getElementById('imagePreview').src = src;
    modal.classList.remove('hidden');
  });
});
document.getElementById('closeImagePreview').addEventListener('click', function() {
  document.getElementById('imagePreviewModal').classList.add('hidden');
});
document.getElementById('imagePreviewModal').addEventListener('click', function(e) {
  if(e.target === this) this.classList.add('hidden');
});
</script>



        <?php 
else: 
  
endif; 
?>


<?php
// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, [ 'Employee'])): 
?>

<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['employee_id'])) {
    header("Location: ../index.php");
    exit;
}

$loggedInEmployeeId = $_SESSION['employee_id'];

// DB connections
include __DIR__ . '/../dbconnection/dbEmployee.php'; // hr3_employeedbhr3
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php'; // hr3_maindbhr3
$mainConn = $conn;

date_default_timezone_set('Asia/Manila');
$now = date('Y-m-d H:i:s');

// Get employee-specific AI insights
$personalInsights = getAIAttendanceInsights($mainConn, $empConn, $loggedInEmployeeId);
$personalPredictions = getAIPredictions($mainConn, $empConn, $loggedInEmployeeId);

// ---------------------------
// Handle Break In / Break Out
// ---------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    // Fetch latest ongoing attendance with shift info
    $sqlCheck = "
        SELECT a.attendance_id, a.break_in, a.break_out, a.clock_in,
               s.work_date, s.shift_id, sh.start_time, sh.end_time, sh.break_minutes
        FROM hr3_maindbhr3.attendance a
        JOIN hr3_maindbhr3.employee_schedules s ON a.schedule_id = s.schedule_id
        JOIN hr3_employeedbhr3.employees e ON s.employee_id = e.employee_id
        JOIN hr3_maindbhr3.shifts sh ON s.shift_id = sh.shift_id
        WHERE e.employee_id = ? AND a.clock_out IS NULL
        ORDER BY a.clock_in DESC
        LIMIT 1
    ";
    $stmtCheck = $mainConn->prepare($sqlCheck);
    $stmtCheck->bind_param("s", $loggedInEmployeeId);
    $stmtCheck->execute();
    $resultCheck = $stmtCheck->get_result();
    $attendance = $resultCheck->fetch_assoc();

    if ($attendance) {
        // Determine shift start/end based on clock-in date
        $clockInDate = date('Y-m-d', strtotime($attendance['clock_in']));
        $shiftStart = strtotime($clockInDate . ' ' . $attendance['start_time']);
        $shiftEnd   = strtotime($clockInDate . ' ' . $attendance['end_time']);

        // Handle overnight shifts
        if ($attendance['start_time'] > $attendance['end_time']) {
            $shiftEnd += 24*3600; // add 1 day
        }

        $nowTimestamp = strtotime($now);

        if ($nowTimestamp < $shiftStart || $nowTimestamp > $shiftEnd) {
            echo "<div class='text-red-500'>Cannot record break outside shift hours ({$attendance['start_time']} - {$attendance['end_time']})</div>";
        } else {
            // Enforce break_minutes
            $breakAllowed = (int)$attendance['break_minutes'];

            if ($_POST['action'] === 'break_in' && !$attendance['break_in']) {
                if ($breakAllowed === 0) {
                    echo "<div class='text-red-500'>This shift does not allow a break.</div>";
                } else {
                    $sqlUpdate = "UPDATE hr3_maindbhr3.attendance SET break_in=? WHERE attendance_id=? LIMIT 1";
                    $stmtUpdate = $mainConn->prepare($sqlUpdate);
                    $stmtUpdate->bind_param("ss", $now, $attendance['attendance_id']);
                    $stmtUpdate->execute();
                }
            }elseif ($_POST['action'] === 'break_out' && $attendance['break_in'] && !$attendance['break_out']) {
    if ($breakAllowed === 0) {
        echo "<div class='text-red-500'>This shift does not allow a break.</div>";
    } else {
        $breakStart = strtotime($attendance['break_in']);
        $breakDurationMinutes = ($nowTimestamp - $breakStart) / 60;

        $breakViolation = 0;
        $overMinutes = 0;

        if ($breakDurationMinutes > $breakAllowed) {
            $breakViolation = 1;
            $overMinutes = round($breakDurationMinutes - $breakAllowed, 2);
        }

        $sqlUpdate = "
            UPDATE hr3_maindbhr3.attendance 
            SET break_out=?, break_violation=?, break_over_minutes=?
            WHERE attendance_id=? LIMIT 1
        ";
        $stmtUpdate = $mainConn->prepare($sqlUpdate);
        $stmtUpdate->bind_param("siis", $now, $breakViolation, $overMinutes, $attendance['attendance_id']);
        $stmtUpdate->execute();

        if ($breakViolation) {
            echo "<div class='text-red-500'>Break exceeded allowed {$breakAllowed} minutes by {$overMinutes} minutes.</div>";
        }
    }
}

        }
    }
}

// ---------------------------
// Fetch all attendance for display
// ---------------------------
$sql = "
SELECT 
    e.employee_id,
    CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
    d.name AS department_name,
    p.title AS position,
    u.username,
    s.work_date,
    a.attendance_id,
    a.clock_in,
    a.clock_out,
    a.break_in,
    a.break_out,
    a.clock_in_image,
    a.clock_out_image,
    a.hours_worked,
    a.remarks,
    sh.start_time AS shift_start,
    sh.end_time AS shift_end,
    sh.break_minutes
FROM hr3_maindbhr3.attendance a
JOIN hr3_maindbhr3.users u ON a.user_id = u.user_id
JOIN hr3_maindbhr3.employee_schedules s ON a.schedule_id = s.schedule_id
JOIN hr3_employeedbhr3.employees e ON s.employee_id = e.employee_id
LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
LEFT JOIN hr3_maindbhr3.shifts sh ON s.shift_id = sh.shift_id
WHERE e.employee_id = ?
ORDER BY s.work_date DESC, a.clock_in DESC
";
$stmt = $mainConn->prepare($sql);
$stmt->bind_param("s", $loggedInEmployeeId);
$stmt->execute();
$result = $stmt->get_result();

// Fetch latest attendance for live display
$sqlToday = "
SELECT a.attendance_id, a.clock_in, a.clock_out, a.break_in, a.break_out
FROM hr3_maindbhr3.attendance a
JOIN hr3_maindbhr3.employee_schedules s ON a.schedule_id = s.schedule_id
JOIN hr3_employeedbhr3.employees e ON s.employee_id = e.employee_id
WHERE e.employee_id = ?
ORDER BY a.clock_in DESC
LIMIT 1
";
$stmtToday = $mainConn->prepare($sqlToday);
$stmtToday->bind_param("s", $loggedInEmployeeId);
$stmtToday->execute();
$resultToday = $stmtToday->get_result();
$latest = $resultToday->fetch_assoc() ?? [];
$clockInTime = $latest['clock_in'] ?? null;
$clockOutTime = $latest['clock_out'] ?? null;
$breakInTime = $latest['break_in'] ?? null;
$breakOutTime = $latest['break_out'] ?? null;
?>

<div class="overflow-x-auto p-4 bg-gray-50 min-h-screen">
  <h2 class="text-2xl font-bold mb-4 text-gray-800">My Attendance Log</h2>

  <!-- Personal AI Insights for Employee -->
  <div class="mb-6 p-4 bg-gradient-to-r from-purple-50 to-blue-50 rounded-lg border border-purple-200">
    <div class="flex items-center gap-2 mb-3">
      <i data-lucide="brain" class="w-5 h-5 text-purple-600"></i>
      <h3 class="font-semibold text-gray-800">Your Personal AI Insights</h3>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
      <?php foreach ($personalInsights as $insight): ?>
      <div class="bg-white bg-opacity-70 p-3 rounded-lg text-sm">
        <span class="font-medium text-gray-700"><?= $insight['title'] ?>:</span>
        <span class="text-gray-600 ml-1"><?= $insight['message'] ?></span>
      </div>
      <?php endforeach; ?>
      
      <?php if (!empty($personalPredictions)): ?>
      <div class="bg-purple-100 p-3 rounded-lg col-span-2">
        <div class="flex items-center gap-2">
          <i data-lucide="sparkles" class="w-4 h-4 text-purple-600"></i>
          <span class="font-medium text-gray-800">AI Suggestion:</span>
          <span class="text-gray-700"><?= $personalPredictions[0]['prediction'] ?></span>
        </div>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="mb-6 p-4 bg-white shadow rounded-lg border border-gray-200">
      <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4">
          <div>
              <span class="font-semibold text-gray-700">Today's Clock In:</span>
              <span class="text-gray-900"><?= htmlspecialchars($clockInTime ?? 'Not Clocked In') ?></span>
          </div>
          <div>
              <span class="font-semibold text-gray-700">Hours Worked So Far:</span>
              <span id="liveHoursWorked" class="text-gray-900">0 min</span>
          </div>
      </div>
  </div>


  <script>
  const clockInTime = "<?= $clockInTime ?? '' ?>";
  const clockOutTime = "<?= $clockOutTime ?? '' ?>";
  const breakInTime = "<?= $breakInTime ?? '' ?>";
  const breakOutTime = "<?= $breakOutTime ?? '' ?>";

  function getTimeDiffInSeconds(start, end = null) {
      if (!start) return 0;
      const s = new Date(start.replace(' ', 'T'));
      const e = end ? new Date(end.replace(' ', 'T')) : new Date();
      return Math.floor((e - s) / 1000);
  }

  function formatDuration(seconds) {
      const hours = Math.floor(seconds / 3600);
      seconds %= 3600;
      const minutes = Math.floor(seconds / 60);
      const secs = seconds % 60;
      let text = '';
      if (hours) text += hours + ' hr' + (hours>1?'s ':' ');
      if (minutes) text += minutes + ' min ';
      text += secs + ' sec';
      return text;
  }

  function updateLiveHours() {
      if (clockInTime) {
          let totalSeconds = getTimeDiffInSeconds(clockInTime, clockOutTime);
          if (breakInTime) {
              totalSeconds -= getTimeDiffInSeconds(breakInTime, breakOutTime);
          }
          document.getElementById('liveHoursWorked').textContent = formatDuration(totalSeconds);
      }
  }

  updateLiveHours();
  setInterval(updateLiveHours, 1000);

  // Handle Break In / Break Out buttons
  document.addEventListener('click', function(e){
      if(e.target.classList.contains('break-in-btn')){
          fetch('', {
              method: 'POST',
              headers: {'Content-Type':'application/x-www-form-urlencoded'},
              body: 'action=break_in'
          }).then(()=>location.reload());
      }
      if(e.target.classList.contains('break-out-btn')){
          fetch('', {
              method: 'POST',
              headers: {'Content-Type':'application/x-www-form-urlencoded'},
              body: 'action=break_out'
          }).then(()=>location.reload());
      }
  });
  </script>
  <form method="POST" class="bg-white shadow rounded-lg border border-gray-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="min-w-full divide-y divide-gray-200 table-auto">
          <thead class="bg-gray-100 sticky top-0 z-10">
              <tr>
                  <th class="px-4 py-2 text-left text-sm font-medium text-gray-700">Work Date</th>
                  <th class="px-4 py-2 text-left text-sm font-medium text-gray-700">Clock In</th>
                  <th class="px-4 py-2 text-left text-sm font-medium text-gray-700">Clock Out</th>
                  <th class="px-4 py-2 text-left text-sm font-medium text-gray-700">Break In</th>
                  <th class="px-4 py-2 text-left text-sm font-medium text-gray-700">Break Out</th>
                  <th class="px-4 py-2 text-left text-sm font-medium text-gray-700">Break Actions</th>
                  <th class="px-4 py-2 text-left text-sm font-medium text-gray-700">Clock In Photo</th>
                  <th class="px-4 py-2 text-left text-sm font-medium text-gray-700">Clock Out Photo</th>
                  <th class="px-4 py-2 text-left text-sm font-medium text-gray-700">Hours Worked</th>
                  <th class="px-4 py-2 text-left text-sm font-medium text-gray-700">Remarks</th>
              </tr>
          </thead>
          <tbody class="bg-white divide-y divide-gray-200">
          <?php
          function formatHoursWorked($decimalHours){
              if($decimalHours===null||$decimalHours==='') return '';
              $totalMinutes = round($decimalHours*60);
              $hours = floor($totalMinutes/60);
              $minutes = $totalMinutes%60;
              $text = '';
              if($hours>0) $text .= $hours.' hr'.($hours>1?'s ':' ');
              if($minutes>0) $text .= $minutes.' min';
              if($hours==0 && $minutes==0) $text='0 min';
              return $text;
          }

          if($result->num_rows>0):
              while($row=$result->fetch_assoc()):
          ?>
              <tr class="hover:bg-gray-50">
                  <td class="px-4 py-2 text-sm text-gray-700 whitespace-nowrap"><?= htmlspecialchars($row['work_date'] ?? '') ?></td>
                  <td class="px-4 py-2 text-sm text-gray-700 whitespace-nowrap"><?= htmlspecialchars($row['clock_in'] ?? '') ?></td>
                  <td class="px-4 py-2 text-sm text-gray-700 whitespace-nowrap"><?= htmlspecialchars($row['clock_out'] ?? '') ?></td>
                  <td class="px-4 py-2 text-sm text-gray-700 whitespace-nowrap"><?= htmlspecialchars($row['break_in'] ?? 'Not Started') ?></td>
                  <td class="px-4 py-2 text-sm text-gray-700 whitespace-nowrap"><?= htmlspecialchars($row['break_out'] ?? 'Not Ended') ?></td>
                  <td class="px-4 py-2 text-sm whitespace-nowrap">
                      <?php if(!$row['break_in']): ?>
                          <button type="submit" name="action" value="break_in" class="px-2 py-1 bg-blue-500 hover:bg-blue-600 text-white rounded text-sm">Break In</button>
                      <?php elseif(!$row['break_out']): ?>
                          <button type="submit" name="action" value="break_out" class="px-2 py-1 bg-green-500 hover:bg-green-600 text-white rounded text-sm">Break Out</button>
                      <?php else: ?>
                          <span class="text-gray-500 text-sm">Completed</span>
                      <?php endif; ?>
                  </td>
               <td class="px-4 py-2 whitespace-nowrap">
    <?php if($row['clock_in_image']): ?>
        <img 
            src="/public_html/<?= htmlspecialchars(imageUrl($row['clock_in_image'])) ?>" 
            data-src="/public_html/<?= htmlspecialchars(imageUrl($row['clock_in_image'])) ?>"
            class="h-16 w-16 object-cover rounded border cursor-pointer preview-img"
            alt="Clock In Photo"
        >
    <?php else: ?>
        <span class="text-gray-400 text-sm">No Photo</span>
    <?php endif; ?>
</td>

<td class="px-4 py-2 whitespace-nowrap">
    <?php if($row['clock_out_image']): ?>
        <img 
            src="/public_html/<?= htmlspecialchars(imageUrl($row['clock_out_image'])) ?>" 
            data-src="/public_html/<?= htmlspecialchars(imageUrl($row['clock_out_image'])) ?>"
            class="h-16 w-16 object-cover rounded border cursor-pointer preview-img"
            alt="Clock Out Photo"
        >
    <?php else: ?>
        <span class="text-gray-400 text-sm">No Photo</span>
    <?php endif; ?>
</td>

                  <td class="px-4 py-2 text-sm text-gray-700 whitespace-nowrap"><?= htmlspecialchars(formatHoursWorked($row['hours_worked'])) ?></td>
                  <td class="px-4 py-2 text-sm text-gray-700"><?= htmlspecialchars($row['remarks'] ?? '') ?></td>
              </tr>
          <?php
              endwhile;
          else: ?>
              <tr>
                  <td colspan="10" class="text-center text-gray-500 py-4">No attendance records found.</td>
              </tr>
          <?php endif; ?>
          </tbody>
      </table>
    </div>
  </form>
</div>


<!-- Image Preview Modal -->
<div id="imagePreviewModal" class="fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center hidden z-50">
  <div class="relative">
    <button id="closeImagePreview" class="absolute top-2 right-2 text-white text-3xl font-bold">&times;</button>
    <img id="imagePreview" src="" class="max-w-[90vw] max-h-[90vh] rounded shadow-lg" alt="Preview">
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('imagePreviewModal');
    const modalImg = document.getElementById('imagePreview');
    const closeBtn = document.getElementById('closeImagePreview');

    // Open modal when any preview image is clicked
    document.querySelectorAll('.preview-img').forEach(img => {
        img.addEventListener('click', function() {
            modalImg.src = this.dataset.src;
            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden'); // optional: prevent background scroll
        });
    });

    // Close modal
    const closeModal = () => {
        modal.classList.add('hidden');
        modalImg.src = '';
        document.body.classList.remove('overflow-hidden');
    };

    closeBtn.addEventListener('click', closeModal);

    // Close modal on outside click
    modal.addEventListener('click', (e) => {
        if (e.target === modal) closeModal();
    });

    // Close modal on Escape key
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeModal();
        }
    });
});
</script>



        <?php 
else: 
  
endif; 
?>


</body>
</html>