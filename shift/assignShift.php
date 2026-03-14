<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// Include heartbeat file
require_once '../config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('Shift and Schedule');

// ==========================
// AJAX Filter Endpoint
// ==========================
if (isset($_GET['ajax_filter'])) {
    header('Content-Type: application/json');
    
    if (session_status() === PHP_SESSION_NONE) session_start();
    
    // Get filter parameters
    $selected_department = $_GET['department'] ?? '';
    $selected_role = $_GET['role'] ?? '';
    $week_start = $_GET['week_start'] ?? date('Y-m-d', strtotime('monday this week'));
    $user_role = $_SESSION['roles'] ?? 'Employee';
    $user_department_id = $_SESSION['department_id'] ?? '';
    
    // For Managers, force their department
    if ($user_role == 'Manager' && empty($selected_department)) {
        $selected_department = $user_department_id;
    }
    
    include __DIR__ . '/../dbconnection/dbEmployee.php';
    $empConn = $conn;
    include __DIR__ . '/../dbconnection/mainDb.php';
    $shiftConn = $conn;
    
    // Prepare response
    $response = [
        'roles' => [],
        'employees' => [],
        'schedules' => [],
        'notes' => [],
        'leaves' => [],
        'shifts' => [],
        'week_days' => [],
        'has_employees' => false,
        'holidays' => [] // Add holidays array
    ];
    
    // Get week days
    $week_end = date('Y-m-d', strtotime("$week_start +6 days"));
    $days = [];
    for ($i = 0; $i < 7; $i++) {
        $days[] = date('Y-m-d', strtotime("$week_start +$i days"));
    }
    $response['week_days'] = $days;
    
    // Get positions based on department
    if ($selected_department) {
        $rolesResult = $empConn->query("
            SELECT DISTINCT p.position_id, p.title
            FROM positions p
            INNER JOIN employees e ON e.position_id = p.position_id
            WHERE e.department_id = '".$empConn->real_escape_string($selected_department)."'
            ORDER BY p.title
        ");
        
        while ($row = $rolesResult->fetch_assoc()) {
            $response['roles'][] = $row;
        }
    }
    
    // Get shifts
    $shiftsResult = $shiftConn->query("SELECT shift_id, shift_code, start_time, end_time FROM shifts ORDER BY start_time");
    while ($row = $shiftsResult->fetch_assoc()) {
        $response['shifts'][$row['shift_id']] = $row;
    }
    
    // Get employees if position is selected
    if ($selected_role) {
        $employeesResult = $empConn->query("
            SELECT employee_id, employee_code, 
                   CONCAT(first_name, ' ', last_name) AS fullname,
                   department_id, position_id
            FROM employees
            WHERE department_id = '".$empConn->real_escape_string($selected_department)."' 
            AND position_id = '".$empConn->real_escape_string($selected_role)."'
            ORDER BY first_name
        ");
        
        $employee_ids = [];
        while ($row = $employeesResult->fetch_assoc()) {
            $response['employees'][] = $row;
            $employee_ids[] = $row['employee_id'];
        }
        
        if (!empty($employee_ids)) {
            $response['has_employees'] = true;
            
            // Get schedules for selected week and employees
            $employee_ids_str = "'" . implode("','", array_map([$shiftConn, 'real_escape_string'], $employee_ids)) . "'";
            $day_start = $days[0];
            $day_end = end($days);
            
            // Schedules
            $scheduleRes = $shiftConn->query("
                SELECT employee_id, work_date, shift_id
                FROM employee_schedules
                WHERE employee_id IN ($employee_ids_str)
                AND work_date BETWEEN '$day_start' AND '$day_end'
            ");
            
            while ($row = $scheduleRes->fetch_assoc()) {
                $response['schedules'][$row['employee_id']][$row['work_date']] = $row['shift_id'];
            }
            
            // Notes
            $notesRes = $shiftConn->query("
                SELECT employee_id, work_date, notes
                FROM employee_schedules
                WHERE employee_id IN ($employee_ids_str)
                AND work_date BETWEEN '$day_start' AND '$day_end'
            ");
            
            while ($row = $notesRes->fetch_assoc()) {
                $response['notes'][$row['employee_id']][$row['work_date']] = $row['notes'];
            }
            
            // Leaves
            $leavesRes = $shiftConn->query("
                SELECT employee_id, start_date, end_date, status 
                FROM leave_requests 
                WHERE status = 'Approved'
                AND employee_id IN ($employee_ids_str)
                AND (
                    (start_date BETWEEN '$day_start' AND '$day_end') 
                    OR (end_date BETWEEN '$day_start' AND '$day_end') 
                    OR ('$day_start' BETWEEN start_date AND end_date)
                )
            ");
            
            while ($row = $leavesRes->fetch_assoc()) {
                $empId = $row['employee_id'];
                $start = strtotime($row['start_date']);
                $end   = strtotime($row['end_date']);
                while ($start <= $end) {
                    $response['leaves'][$empId][date('Y-m-d', $start)] = true;
                    $start = strtotime('+1 day', $start);
                }
            }
            
            // Get holidays for the week
            $holidaysRes = $shiftConn->query("
                SELECT h.*, ht.type_name, ht.color_code, ht.is_paid
                FROM holidays h
                JOIN holiday_types ht ON h.holiday_type_id = ht.holiday_type_id
                WHERE h.holiday_date BETWEEN '$day_start' AND '$day_end'
                AND h.status = 'Active'
                ORDER BY h.holiday_date ASC
            ");
            
            while ($row = $holidaysRes->fetch_assoc()) {
                $response['holidays'][$row['holiday_date']] = $row;
            }
        }
    }
    
    echo json_encode($response);
    exit;
}

// ==========================
// Handle AJAX request for dashboard stats
// ==========================
if (isset($_GET['action']) && $_GET['action'] === 'get_stats') {
    header('Content-Type: application/json');

    if (session_status() === PHP_SESSION_NONE) session_start();
    $roles = $_SESSION['roles'] ?? 'Employee';
    $loggedInUserId = $_SESSION['employee_id'] ?? null;

    include __DIR__ . '/../dbconnection/dbEmployee.php';
    $empConn = $conn;
    include __DIR__ . '/../dbconnection/mainDb.php';
    $shiftConn = $conn;

    $today = date("Y-m-d");

    // ==========================
    // GET MANAGER DEPARTMENT
    // ==========================
    $userDeptId = null;
    if ($roles === 'Manager' && !empty($loggedInUserId)) {
        $stmt = $empConn->prepare("
            SELECT department_id 
            FROM employees 
            WHERE employee_id = ? 
            LIMIT 1
        ");
        $stmt->bind_param("s", $loggedInUserId);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $userDeptId = $row['department_id'];
        }
        $stmt->close();
    }

    // Department filter
    $deptFilter = ($roles === 'Manager' && !empty($userDeptId)) 
        ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."' "
        : "";

    // ==========================
    // Total employees
    // ==========================
    $empCountRes = $empConn->query("
        SELECT COUNT(*) AS total 
        FROM employees e
        " . ($roles === 'Manager' && $userDeptId ? "WHERE e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : "")
    );
    $empCount = $empCountRes->fetch_assoc()['total'] ?? 0;

    // ==========================
    // Employees scheduled today
    // ==========================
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

    // ==========================
    // Weekly stats
    // ==========================
    $withShiftThisWeek = 0;
    $noShiftThisWeek   = 0;

    // Get week days for stats (using current week)
    $week_start = date('Y-m-d', strtotime('monday this week'));
    $week_end = date('Y-m-d', strtotime("$week_start +6 days"));
    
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
    $noShiftThisWeek   = max(0, $empCount - $withShiftThisWeek);

    // ==========================
    // Return JSON
    // ==========================
    echo json_encode([
        "empCount"         => $empCount,
        "totalSchedToday"  => $totalSchedToday,
        "noShiftToday"     => $noShiftToday,
        "withShiftThisWeek"=> $withShiftThisWeek,
        "noShiftThisWeek"  => $noShiftThisWeek
    ]);
    exit;
}
?>

<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Shift and Schedule | Assign Shift</title>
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
    table { border-collapse: collapse; width: 100%; }
    th, td { border:1px solid #ddd; padding:8px; text-align:center; }
    th { background:#f4f4f4; }
    select { padding:5px; width:100%; }
    .note-icon { cursor:pointer; color: #007bff; font-weight:bold; margin-left:5px; }
    .modal { display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); justify-content:center; align-items:center; transition: all 0.3s ease; }
    .modal-content { background:#fff; padding:20px; border-radius:5px; width:300px; transform: translateY(-50px); transition: all 0.3s ease; }
    .modal.show { display:flex; }
    .modal.show .modal-content { transform: translateY(0); }
    
    /* Holiday styles */
    .holiday-badge {
        transition: all 0.2s ease;
    }
    .holiday-badge:hover {
        transform: scale(1.05);
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }
    .holiday-cell {
        transition: background-color 0.2s ease;
    }
    .holiday-cell:hover {
        filter: brightness(0.95);
    }
    .schedule-highlight {
        outline: 2px solid #f59e0b;
        background-color: #fffbeb;
    }
  </style>
</head>
<body class="h-screen overflow-hidden">

  <!-- FLEX LAYOUT: Sidebar + Main -->
  <div class="flex h-full">

    <!-- Sidebar -->
    <?php include '../sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto">

      <!-- Main Top Header (inside content) -->
      <main class="p-6 space-y-4">
        <!-- Header -->
        <div class="flex items-center justify-between border-b">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Shift and Schedule  | Assign Shift </h2>

          <!-- Profile -->
          <?php include '../profile.php'; ?>
        </div>
        
        <!-- Second Header: Submodules -->
        <?php include 'shiftnavbar.php'; ?>

        <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">
          <?php
          if (session_status() === PHP_SESSION_NONE) {
              session_start();
          }

          $employee_id = $_SESSION['employee_id'] ?? null;
          if (!$employee_id) {
              die("Error: employee_id not found in session.");
          }

          include __DIR__ . '/../dbconnection/mainDb.php';

          // Check if employee is already connected to Discord
          $stmt = $conn->prepare("SELECT discord_id FROM employee_discord WHERE employee_id=?");
          $stmt->bind_param("s", $employee_id);
          $stmt->execute();
          $result = $stmt->get_result();
          $discord_data = $result->fetch_assoc();
          $stmt->close();

          $connected = !empty($discord_data['discord_id']); // true if linked

          // Bot / App Info
          $client_id    = '1418948681310404670';
          $redirect_uri = 'https://hr3.atierahotelandrestaurant.com/shift/discord_callback.php';
          $permissions  = '2147592672'; // Send messages, embeds, manage messages, use slash commands
          $scope        = 'identify%20bot%20applications.commands'; // Scopes: identify + bot + slash commands

          // Employee Connect Link
          $discord_link = 'https://discord.com/oauth2/authorize?client_id=' . $client_id
                        . '&redirect_uri=' . urlencode($redirect_uri)
                        . '&response_type=code'
                        . '&scope=' . $scope
                        . '&permissions=' . $permissions
                        . '&state=' . urlencode($employee_id);
          ?>

          <?php if ($connected): ?>
            <!-- Connected button -->
            <button 
              disabled
              class="discord-btn w-full flex justify-center items-center gap-3 py-3 rounded-xl text-white font-semibold text-lg transition shadow-md bg-[#5865F2] cursor-not-allowed opacity-80"
            >
              <img src="https://cdn.jsdelivr.net/gh/simple-icons/simple-icons/icons/discord.svg" 
                   alt="Discord Logo" 
                   class="w-6 h-6 invert" />
              Connected ✅
            </button>
          <?php else: ?>
            <!-- Connect with Discord -->
            <a 
              href="<?= htmlspecialchars($discord_link) ?>" 
              target="_blank" 
              class="discord-btn w-full flex justify-center items-center gap-3 py-3 rounded-xl text-white font-semibold text-lg transition hover:bg-indigo-700 shadow-md bg-[#5865F2]"
            >
              <img src="https://cdn.jsdelivr.net/gh/simple-icons/simple-icons/icons/discord.svg" 
                   alt="Discord Logo" 
                   class="w-6 h-6 invert" />
              Connect with Discord

              <!-- Info tooltip -->
              <span class="relative flex items-center justify-center w-5 h-5 rounded-full border border-gray-200 font-bold text-xs bg-amber-50 text-amber-700 cursor-pointer group ml-1">
                !
                <span class="absolute bottom-full left-1/2 -translate-x-1/2 mb-2 hidden group-hover:block whitespace-nowrap px-2 py-1 rounded bg-gray-900 text-white text-xs shadow-lg">
                  Get automatic shift notifications via our Discord bot.
                  <span class="absolute top-full left-1/2 -translate-x-1/2 border-4 border-transparent border-t-gray-900"></span>
                </span>
              </span>
            </a>
          <?php endif; ?>

          <?php
          $roles = $_SESSION['roles'] ?? 'Employee';
          if (in_array($roles, ['Admin', 'Manager'])): 
          ?>

          <?php
            // --- INITIAL DASHBOARD METRICS (for first page load) ---
            $today = date("Y-m-d");

            include __DIR__ . '/../dbconnection/dbEmployee.php';
            $empConn = $conn;
            include __DIR__ . '/../dbconnection/mainDb.php';
            $shiftConn = $conn;

            $empCountRes = $empConn->query("SELECT COUNT(*) AS total FROM employees");
            $empCount = $empCountRes->fetch_assoc()['total'] ?? 0;

            $schedRes = $shiftConn->prepare("
              SELECT COUNT(DISTINCT employee_id) AS total_sched
              FROM employee_schedules
              WHERE work_date = ?
            ");
            $schedRes->bind_param("s", $today);
            $schedRes->execute();
            $schedData = $schedRes->get_result()->fetch_assoc();
            $totalSchedToday = $schedData['total_sched'] ?? 0;

            $noShiftToday = max(0, $empCount - $totalSchedToday);
          ?>

          <!-- Dashboard Cards -->
          <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mt-6">
            
            <!-- Card: Employees -->
            <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
              <div>
                <h3 class="text-gray-500 text-sm font-medium">Total Employees</h3>
                <p id="empCount" class="text-2xl font-bold text-gray-800"><?= $empCount ?></p>
              </div>
              <i data-lucide="users" class="w-10 h-10 text-blue-500"></i>
            </div>

            <!-- Card: Scheduled Today -->
            <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
              <div>
                <h3 class="text-gray-500 text-sm font-medium">Scheduled Today</h3>
                <p id="totalSchedToday" class="text-2xl font-bold text-gray-800"><?= $totalSchedToday ?></p>
              </div>
              <i data-lucide="calendar" class="w-10 h-10 text-green-500"></i>
            </div>

            <!-- Card: No Shift Today -->
            <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
              <div>
                <h3 class="text-gray-500 text-sm font-medium">No Shift Today</h3>
                <p id="noShiftToday" class="text-2xl font-bold text-gray-800"><?= $noShiftToday ?></p>
              </div>
              <i data-lucide="ban" class="w-10 h-10 text-red-500"></i>
            </div>
          </div>

          <?php
            // User info from session
            $user_role = $_SESSION['roles'] ?? 'Employee';
            $user_department_id = $_SESSION['department_id'] ?? '';
            $user_department_name = $_SESSION['department_name'] ?? '';

            // Filters from GET (for initial load)
            $selected_department = '';
            $selected_role = '';
            $week_start_input = '';
            $highlightEmployeeId = null;
            $highlightDate = null;

            // If coming from a notification, use schedule_id or employee_id to preselect filters
            $scheduleId = isset($_GET['id']) ? trim($_GET['id']) : '';
            if ($scheduleId !== '') {
                $stmt = $shiftConn->prepare("
                    SELECT es.employee_id, es.work_date, e.department_id, e.position_id
                    FROM hr3_maindbhr3.employee_schedules es
                    JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
                    WHERE es.schedule_id = ? OR es.employee_id = ?
                    ORDER BY (es.schedule_id = ?) DESC, es.work_date DESC
                    LIMIT 1
                ");
                if ($stmt) {
                    $stmt->bind_param("sss", $scheduleId, $scheduleId, $scheduleId);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    if ($row = $res->fetch_assoc()) {
                        $selected_department = $row['department_id'];
                        $selected_role = $row['position_id'];
                        $week_start_input = date('Y-m-d', strtotime('monday this week', strtotime($row['work_date'])));
                        $highlightEmployeeId = $row['employee_id'];
                        $highlightDate = $row['work_date'];
                    }
                    $stmt->close();
                }
            }

            if ($user_role == 'Manager' && $user_department_id && $selected_department && $selected_department !== $user_department_id) {
                $selected_department = '';
                $selected_role = '';
                $week_start_input = '';
                $highlightEmployeeId = null;
                $highlightDate = null;
            }

            if ($selected_department === '') {
                $selected_department = $_GET['department'] ?? ($user_role == 'Manager' ? $user_department_id : '');
            }
            if ($selected_role === '') {
                $selected_role = $_GET['role'] ?? '';
            }
            if ($week_start_input === '') {
                $week_start_input = $_GET['week_start'] ?? date('Y-m-d', strtotime('monday this week'));
            }

            // Departments
            $departments = $empConn->query("SELECT department_id, name FROM departments ORDER BY name");

            // Positions based on role & department
            $roles_result = [];
            $dept_for_positions = $user_role == 'Manager' ? $user_department_id : $selected_department;

            if ($dept_for_positions) {
                $roles_result = $empConn->query("
                    SELECT DISTINCT p.position_id, p.title
                    FROM positions p
                    INNER JOIN employees e 
                        ON e.position_id = p.position_id
                    WHERE e.department_id = '{$dept_for_positions}'
                    ORDER BY p.title
                ");
            }

            // Employees filtered by department + position (for initial load)
            $employees = [];
            if ($selected_role) {
                $employees = $empConn->query("
                    SELECT employee_id, employee_code, CONCAT(first_name, ' ', last_name) AS fullname,
                           department_id, position_id
                    FROM employees
                    WHERE department_id = '{$dept_for_positions}' AND position_id = '{$selected_role}'
                    ORDER BY first_name
                ");
            }

            // Week days
            $week_start = date('Y-m-d', strtotime($week_start_input));
            $week_end = date('Y-m-d', strtotime("$week_start +6 days"));
            $days = [];
            for ($i = 0; $i < 7; $i++) {
                $days[] = date('Y-m-d', strtotime("$week_start +$i days"));
            }

            // Shifts
            $shiftsArray = [];
            $shiftsResult = $shiftConn->query("SELECT shift_id, shift_code, start_time, end_time FROM shifts ORDER BY start_time");
            while ($row = $shiftsResult->fetch_assoc()) {
                $shiftsArray[$row['shift_id']] = $row;
            }

            // Existing schedules (for initial load)
            $schedules = [];
            $notes = [];
            $leaves = [];

            if ($selected_role && isset($employees) && $employees->num_rows > 0) {
                // Get schedule data
                $result = $shiftConn->query("
                    SELECT employee_id, work_date, shift_id
                    FROM employee_schedules
                    WHERE work_date BETWEEN '$week_start' AND '$week_end'
                ");
                while ($row = $result->fetch_assoc()) {
                    $schedules[$row['employee_id']][$row['work_date']] = $row['shift_id'];
                }

                // Get notes data
                $resultNotes = $shiftConn->query("
                    SELECT employee_id, work_date, notes
                    FROM employee_schedules
                    WHERE work_date BETWEEN '$week_start' AND '$week_end'
                ");
                while ($row = $resultNotes->fetch_assoc()) {
                    $notes[$row['employee_id']][$row['work_date']] = $row['notes'];
                }

                // Get approved leaves
                if (!empty($days)) {
                    $dayStart = $days[0];
                    $dayEnd   = end($days);
                    $resLeaves = $shiftConn->query("
                        SELECT employee_id, start_date, end_date, status 
                        FROM leave_requests 
                        WHERE status = 'Approved'
                          AND (
                              (start_date BETWEEN '$dayStart' AND '$dayEnd') 
                              OR (end_date BETWEEN '$dayStart' AND '$dayEnd') 
                              OR ('$dayStart' BETWEEN start_date AND end_date)
                          )
                    ");
                    while ($row = $resLeaves->fetch_assoc()) {
                        $empId = $row['employee_id'];
                        $start = strtotime($row['start_date']);
                        $end   = strtotime($row['end_date']);
                        while ($start <= $end) {
                            $leaves[$empId][date('Y-m-d', $start)] = true;
                            $start = strtotime('+1 day', $start);
                        }
                    }
                }
            }
            
            // Get holidays for initial load
            $holidays_by_date = [];
            if (!empty($days)) {
                $holidaysRes = $shiftConn->query("
                    SELECT h.*, ht.type_name, ht.color_code, ht.is_paid
                    FROM holidays h
                    JOIN holiday_types ht ON h.holiday_type_id = ht.holiday_type_id
                    WHERE h.holiday_date BETWEEN '$week_start' AND '$week_end'
                    AND h.status = 'Active'
                    ORDER BY h.holiday_date ASC
                ");
                
                while ($row = $holidaysRes->fetch_assoc()) {
                    $holidays_by_date[$row['holiday_date']] = $row;
                }
            }
          ?>

          <h2 class="text-2xl font-bold mt-12 mb-4">Role-Based Shift Scheduling</h2>

          <!-- Filter Form with AJAX -->
          <div id="filterFormContainer" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end mb-6">
            <!-- Department -->
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">Department</label>
              <select name="department" id="departmentSelect"
                      class="w-full p-2 border rounded-lg focus:ring-2 focus:ring-blue-500"
                      <?= $user_role == 'Manager' ? 'disabled' : '' ?>>
                <option value="">--Select Department--</option>
                <?php 
                $departments->data_seek(0); // Reset pointer
                while ($d = $departments->fetch_assoc()): 
                  $selected = ($user_role == 'Manager') ? ($d['department_id'] == $user_department_id) : ($selected_department == $d['department_id']);
                ?>
                  <option value="<?= $d['department_id'] ?>" <?= $selected ? 'selected' : '' ?>>
                    <?= htmlspecialchars($d['name']) ?>
                  </option>
                <?php endwhile; ?>
              </select>
              <?php if ($user_role == 'Manager'): ?>
                <input type="hidden" id="departmentHidden" value="<?= $user_department_id ?>">
              <?php endif; ?>
            </div>

            <!-- Position -->
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">Position</label>
              <select name="role" id="positionSelect"
                      class="w-full p-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
                <option value="">--Select Position--</option>
                <?php 
                if (isset($roles_result) && $roles_result->num_rows > 0):
                    $roles_result->data_seek(0); // Reset pointer
                    while ($r = $roles_result->fetch_assoc()): ?>
                  <option value="<?= $r['position_id'] ?>" <?= $selected_role == $r['position_id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($r['title']) ?>
                  </option>
                <?php endwhile; 
                else: ?>
                  <option value="">No positions available</option>
                <?php endif; ?>
              </select>
            </div>

            <!-- Week Start -->
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">Week Start</label>
              <input type="date" name="week_start" id="weekStart"
                     value="<?= htmlspecialchars($week_start) ?>"
                     class="w-full p-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>

            <!-- PDF Report -->
            <div id="pdfButtonContainer">
              <?php if ($selected_role && isset($employees) && $employees->num_rows > 0): ?>
              <button onclick="window.open('pdfreport.php?department=<?= $selected_department ?>&role=<?= $selected_role ?>&week_start=<?= $week_start ?>', '_blank')"
                      class="w-full px-4 py-2 bg-green-600 text-white rounded-lg shadow hover:bg-green-700 transition">
                View PDF Report
              </button>
              <?php endif; ?>
            </div>
          </div>

          <!-- Loading indicator -->
          <div id="loading" class="hidden text-center py-4">
            <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-blue-700"></div>
            <p class="mt-2 text-gray-600">Loading schedule...</p>
          </div>

          <!-- Schedule Container (will be updated via AJAX) -->
          <div id="scheduleContainer">
            <?php if($selected_role && isset($employees) && $employees->num_rows > 0): ?>
              <!-- Initial schedule table -->
              <?php include 'schedule_table_content.php'; ?>
            <?php elseif($selected_role): ?>
              <p class="text-gray-600 italic">No employees found for this role.</p>
            <?php endif; ?>
          </div>
          <?php if (!empty($highlightEmployeeId) && !empty($highlightDate)): ?>
          <script>
            document.addEventListener('DOMContentLoaded', () => {
              const target = document.querySelector('select[data-employee="<?= htmlspecialchars($highlightEmployeeId, ENT_QUOTES) ?>"][data-date="<?= htmlspecialchars($highlightDate, ENT_QUOTES) ?>"]');
              if (target) {
                const cell = target.closest('td');
                if (cell) {
                  cell.classList.add('schedule-highlight');
                  cell.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' });
                }
              }
            });
          </script>
          <?php endif; ?>

          <!-- Zoom Modal -->
          <div id="zoomModal" class="fixed inset-0 bg-white z-50 hidden overflow-auto p-2 sm:p-4">
            <div class="flex flex-col gap-3 sm:gap-4">
              <!-- Header -->
              <div class="flex justify-between items-center mb-2 sm:mb-4 sticky top-0 bg-white py-2 border-b">
                <h2 class="font-semibold text-base sm:text-xl">Zoomed Schedule</h2>
                <button onclick="closeZoom()" class="bg-red-500 text-white px-2 py-1 sm:px-3 sm:py-1 rounded text-xs sm:text-base hover:bg-red-600">
                  Close
                </button>
              </div>
              <!-- Schedule table content will go here -->
            </div>
          </div>

          <!-- Note Modal -->
          <div id="noteModal" class="modal">
            <div class="modal-content">
              <h4>Notes</h4>
              <textarea id="noteText" style="width:100%;height:100px"></textarea>
              <br><br>
              <button onclick="saveNote()" class="bg-blue-500 text-white px-4 py-2 rounded">Save</button>
              <button onclick="closeNoteModal()" class="bg-gray-300 px-4 py-2 rounded">Cancel</button>
            </div>
          </div>

          <?php 
          else: 
            // Employee view (unchanged)
            if (in_array($roles, ['Employee'])):
              error_reporting(E_ALL);
              ini_set('display_errors', 1);

              if (session_status() === PHP_SESSION_NONE) {
                  session_start();
              }

              if (!isset($_SESSION['employee_id'])) {
                  header("Location: ../index.php");
                  exit;
              }

              $loggedInUserId = $_SESSION['employee_id'];
              $loggedInUserName = $_SESSION['user_name'] ?? 'Guest';

              // Get current month/year from GET or default
              $year  = $_GET['year'] ?? date('Y');
              $month = $_GET['month'] ?? date('m');
              $month_start = date('Y-m-01', strtotime("$year-$month-01"));
              $month_end   = date('Y-m-t', strtotime($month_start));

              // Previous & next month
              $prevMonth = date('Y-m', strtotime("$month_start -1 month"));
              $nextMonth = date('Y-m', strtotime("$month_start +1 month"));

              // DB connections
              include __DIR__ . '/../dbconnection/dbEmployee.php';
              $empConn = $conn;
              include __DIR__ . '/../dbconnection/mainDb.php';
              $shiftConn = $conn;

              // Fetch shifts
              $shiftsArray = [];
              $shiftsResult = $shiftConn->query("SELECT shift_id, shift_code, start_time, end_time FROM shifts ORDER BY start_time");
              $shiftColors = ['Off'=>'red-400'];
              $colorPool = ['blue-400','green-400','orange-400','violet-400','pink-400','indigo-400','yellow-400'];

              while($row = $shiftsResult->fetch_assoc()){
                  $shiftsArray[$row['shift_id']] = $row;
                  $code = strtoupper($row['shift_code']);
                  if(!isset($shiftColors[$code])) {
                      $shiftColors[$code] = array_shift($colorPool) ?? 'gray-400';
                  }
              }

              // Generate all days in month
              $period = new DatePeriod(new DateTime($month_start), new DateInterval('P1D'), (new DateTime($month_end))->modify('+1 day'));
              $days = [];
              foreach ($period as $dt) $days[] = $dt->format('Y-m-d');

              // Fetch employee info
              $employeeRes = $empConn->query("SELECT employee_id, CONCAT(first_name,' ',last_name) AS fullname FROM employees WHERE employee_id = '{$loggedInUserId}'");
              $employee = $employeeRes->fetch_assoc();

              // Fetch schedules & notes
              $schedules = [];
              $notes = [];
              $res = $shiftConn->query("SELECT employee_id, shift_id, work_date, notes FROM employee_schedules WHERE employee_id='{$loggedInUserId}' AND work_date BETWEEN '$month_start' AND '$month_end'");
              while($row = $res->fetch_assoc()){
                  $schedules[$row['employee_id']][$row['work_date']] = $row['shift_id'];
                  $notes[$row['employee_id']][$row['work_date']] = $row['notes'];
              }

              // Fetch approved leaves
              $leaves = [];
              $resLeaves = $shiftConn->query("SELECT employee_id, start_date, end_date FROM leave_requests WHERE employee_id='{$loggedInUserId}' AND status='Approved' AND ((start_date BETWEEN '$month_start' AND '$month_end') OR (end_date BETWEEN '$month_start' AND '$month_end') OR ('$month_start' BETWEEN start_date AND end_date))");
              while($row = $resLeaves->fetch_assoc()){
                  $start = strtotime($row['start_date']);
                  $end = strtotime($row['end_date']);
                  while($start <= $end){
                      $leaves[$row['employee_id']][date('Y-m-d',$start)] = true;
                      $start = strtotime('+1 day',$start);
                  }
              }
              
              // Fetch holidays for the month
              $holidays_by_date = [];
              $holidaysRes = $shiftConn->query("
                  SELECT h.*, ht.type_name, ht.color_code, ht.is_paid
                  FROM holidays h
                  JOIN holiday_types ht ON h.holiday_type_id = ht.holiday_type_id
                  WHERE h.holiday_date BETWEEN '$month_start' AND '$month_end'
                  AND h.status = 'Active'
                  ORDER BY h.holiday_date ASC
              ");
              
              while ($row = $holidaysRes->fetch_assoc()) {
                  $holidays_by_date[$row['holiday_date']] = $row;
              }
          ?>

  <?php if($employee): ?>
<div class="bg-white shadow rounded-lg p-4">
    <!-- Calendar Navigation with Google Calendar Buttons -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-4 gap-4">
        <div class="flex items-center space-x-2">
            <a href="?month=<?= date('m', strtotime($prevMonth)) ?>&year=<?= date('Y', strtotime($prevMonth)) ?>" 
               class="px-3 py-1 bg-gray-200 rounded hover:bg-gray-300 transition">&larr; Previous</a>
            <h2 class="text-xl font-semibold"><?= date('F Y', strtotime($month_start)) ?></h2>
            <a href="?month=<?= date('m', strtotime($nextMonth)) ?>&year=<?= date('Y', strtotime($nextMonth)) ?>" 
               class="px-3 py-1 bg-gray-200 rounded hover:bg-gray-300 transition">Next &rarr;</a>
        </div>
        
        <!-- Google Calendar Sync Buttons -->
        <div class="flex flex-wrap gap-2">
            <button onclick="exportToGoogleCalendar()" 
                    class="flex items-center px-4 py-2 bg-[#4285F4] text-white rounded-lg hover:bg-[#3367D6] transition-all duration-300 transform hover:scale-105 shadow-md">
                <svg class="w-5 h-5 mr-2" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M19 3h-1V1h-2v2H8V1H6v2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 16H5V9h14v10zM7 11h5v5H7v-5z"/>
                </svg>
                Add to Google Calendar
            </button>
            
            <button onclick="downloadICS()" 
                    class="flex items-center px-4 py-2 bg-[#34A853] text-white rounded-lg hover:bg-[#2E7D32] transition-all duration-300 transform hover:scale-105 shadow-md">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                Download ICS File
            </button>
            
            <button onclick="syncWithDeviceCalendar()" 
                    class="flex items-center px-4 py-2 bg-[#EA4335] text-white rounded-lg hover:bg-[#C62828] transition-all duration-300 transform hover:scale-105 shadow-md">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                Sync to Device
            </button>
        </div>
    </div>
    
    <!-- Holiday Banner for the Month -->
    <?php if (!empty($holidays_by_date)): ?>
    <div class="mb-4 p-3 bg-gradient-to-r from-red-50 to-orange-50 rounded-lg">
        <h3 class="text-sm font-semibold text-gray-700 flex items-center mb-2">
            <i data-lucide="calendar-check" class="w-4 h-4 mr-1 text-red-500"></i>
            Holidays This Month:
        </h3>
        <div class="flex flex-wrap gap-2">
            <?php foreach ($holidays_by_date as $date => $holiday): ?>
            <div class="holiday-badge flex items-center px-3 py-1.5 rounded-full text-xs font-medium text-white shadow-sm" 
                 style="background-color: <?= $holiday['color_code'] ?>">
                <span><?= date('M d', strtotime($date)) ?>: <?= htmlspecialchars($holiday['holiday_name']) ?></span>
                <?php if ($holiday['is_paid']): ?>
                    <span class="ml-2 px-1.5 py-0.5 bg-white bg-opacity-30 rounded-full text-[10px]">Paid</span>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Weekday headers -->
    <div class="grid grid-cols-7 text-center font-semibold text-gray-700 border-b pb-2">
        <?php foreach(['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $wd): ?>
            <div><?= $wd ?></div>
        <?php endforeach; ?>
    </div>

  <!-- Calendar grid - Mobile Responsive -->
<div class="grid grid-cols-7 gap-1 sm:gap-2 mt-2">
    <?php
    $firstDayWeek = date('w', strtotime($month_start));
    for($i=0;$i<$firstDayWeek;$i++){
        echo '<div class="border rounded p-1 sm:p-2 bg-gray-50 min-h-[60px] sm:min-h-[80px]"></div>';
    }

    foreach($days as $day):
        $shift_id = $schedules[$employee['employee_id']][$day] ?? '';
        $note_text = $notes[$employee['employee_id']][$day] ?? '';
        $isLeave = isset($leaves[$employee['employee_id']][$day]);
        $isHoliday = isset($holidays_by_date[$day]);
        $holiday = $isHoliday ? $holidays_by_date[$day] : null;

        if($isLeave){
            $shiftCode = 'Leave';
            $shiftTime = '';
            $shiftColor = 'red-400';
            $bgClass = 'bg-red-400';
            $eventTitle = 'On Leave';
            $displayText = 'Leave';
            $mobileText = 'L';
        } elseif($isHoliday && !$holiday['is_paid']) {
            $shiftCode = 'Holiday';
            $shiftTime = '(Unpaid)';
            $shiftColor = 'gray-400';
            $bgClass = 'bg-gray-400';
            $eventTitle = $holiday['holiday_name'] . ' (Unpaid Holiday)';
            $displayText = 'Holiday';
            $mobileText = 'H';
        } elseif($isHoliday) {
            $shiftCode = $holiday['holiday_name'];
            $shiftTime = '(Paid)';
            $shiftColor = substr($holiday['color_code'], 1);
            $bgClass = '';
            $eventTitle = $holiday['holiday_name'] . ' (Paid Holiday)';
            $displayText = $holiday['short_name'] ?? substr($holiday['holiday_name'], 0, 3);
            $mobileText = $holiday['short_code'] ?? substr($holiday['holiday_name'], 0, 1);
        } elseif($shift_id){
            $shiftCode = strtoupper($shiftsArray[$shift_id]['shift_code']);
            $shiftTime = $shiftsArray[$shift_id]['start_time'].' - '.$shiftsArray[$shift_id]['end_time'];
            $shiftColor = $shiftColors[$shiftCode] ?? 'gray-300';
            $bgClass = "bg-$shiftColor";
            $eventTitle = "Shift: $shiftCode";
            $displayText = $shiftCode;
            $mobileText = $shiftCode;
        } else {
            $shiftCode = 'Off';
            $shiftTime = '';
            $shiftColor = $shiftColors['Off'];
            $bgClass = "bg-$shiftColor";
            $eventTitle = 'Day Off';
            $displayText = 'Off';
            $mobileText = 'O';
        }

        $isWeekend = in_array(date('N', strtotime($day)), [6,7]);
        
        // Cell background for holidays
        $cellBgStyle = '';
        if ($isHoliday && !$isLeave) {
            $cellBgStyle = 'style="background-color: ' . $holiday['color_code'] . '10;"';
        }
        
        // Add data attributes for calendar export
        $calendarData = htmlspecialchars(json_encode([
            'date' => $day,
            'title' => $eventTitle,
            'shift' => $shiftCode,
            'time' => $shiftTime,
            'notes' => $note_text,
            'is_holiday' => $isHoliday,
            'is_leave' => $isLeave
        ]));
    ?>
    
    <div class="border rounded-lg p-1 sm:p-2 flex flex-col items-center <?= $isWeekend?'bg-gray-50':'' ?>" 
         <?= $cellBgStyle ?>
         data-calendar-event="<?= $calendarData ?>">
        
        <!-- Date display -->
        <div class="text-xs text-gray-500 mb-0.5 sm:mb-1"><?= date('j', strtotime($day)) ?></div>
        
        <!-- Desktop view (hidden on mobile) -->
        <div class="hidden sm:flex sm:flex-col w-full">
            <?php if ($isHoliday && !$isLeave): ?>
            <div class="text-sm font-medium text-white px-2 py-1 rounded w-full text-center cursor-pointer hover:opacity-90 transition" 
                 style="background-color: <?= $holiday['color_code'] ?>"
                 onclick="showEventDetails(<?= $calendarData ?>)">
                <div class="truncate"><?= htmlspecialchars($displayText) ?></div>
                <?php if($holiday['is_paid']): ?>
                <div class="text-xs mt-1 opacity-90">Paid</div>
                <?php endif; ?>
            </div>
            <?php elseif($isLeave): ?>
            <div class="text-sm font-medium text-white px-2 py-1 rounded w-full text-center <?= $bgClass ?> cursor-pointer hover:opacity-90 transition"
                 onclick="showEventDetails(<?= $calendarData ?>)">
                <div>Leave</div>
            </div>
            <?php elseif($shift_id): ?>
            <div class="text-sm font-medium text-white px-2 py-1 rounded w-full text-center <?= $bgClass ?> cursor-pointer hover:opacity-90 transition"
                 onclick="showEventDetails(<?= $calendarData ?>)">
                <div class="truncate"><?= $displayText ?></div>
                <?php if($shiftTime): ?>
                <div class="text-xs mt-1 truncate hidden md:block"><?= $shiftTime ?></div>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="text-sm font-medium text-white px-2 py-1 rounded w-full text-center <?= $bgClass ?> cursor-pointer hover:opacity-90 transition"
                 onclick="showEventDetails(<?= $calendarData ?>)">
                <div>Off</div>
            </div>
            <?php endif; ?>
            
            <?php if($note_text): ?>
            <button type="button" class="mt-1 text-blue-500 hover:text-blue-700 text-xs"
                onclick="openNoteModal('<?= $employee['employee_id'] ?>','<?= $day ?>','<?= htmlspecialchars($note_text,ENT_QUOTES) ?>')">
                📝
            </button>
            <?php endif; ?>
        </div>
        
        <!-- Mobile view (visible only on mobile) -->
        <div class="sm:hidden flex flex-col items-center w-full">
            <?php if ($isHoliday && !$isLeave): ?>
            <div class="text-xs font-medium text-white px-1 py-0.5 rounded w-full text-center cursor-pointer hover:opacity-90 transition" 
                 style="background-color: <?= $holiday['color_code'] ?>"
                 onclick="showEventDetails(<?= $calendarData ?>)"
                 title="<?= htmlspecialchars($holiday['holiday_name']) ?>">
                <?= htmlspecialchars($mobileText) ?>
            </div>
            <?php elseif($isLeave): ?>
            <div class="text-xs font-medium text-white px-1 py-0.5 rounded w-full text-center bg-red-400 cursor-pointer hover:opacity-90 transition"
                 onclick="showEventDetails(<?= $calendarData ?>)"
                 title="On Leave">
                L
            </div>
            <?php elseif($shift_id): ?>
            <div class="text-xs font-medium text-white px-1 py-0.5 rounded w-full text-center <?= $bgClass ?> cursor-pointer hover:opacity-90 transition"
                 onclick="showEventDetails(<?= $calendarData ?>)"
                 title="<?= $shiftCode ?> <?= $shiftTime ?>">
                <?= htmlspecialchars($mobileText) ?>
            </div>
            <?php else: ?>
            <div class="text-xs font-medium text-white px-1 py-0.5 rounded w-full text-center bg-red-400 cursor-pointer hover:opacity-90 transition"
                 onclick="showEventDetails(<?= $calendarData ?>)"
                 title="Day Off">
                O
            </div>
            <?php endif; ?>
            
            <?php if($note_text): ?>
            <button type="button" class="mt-0.5 text-blue-500 hover:text-blue-700 text-xs"
                onclick="openNoteModal('<?= $employee['employee_id'] ?>','<?= $day ?>','<?= htmlspecialchars($note_text,ENT_QUOTES) ?>')"
                title="View note">
                📝
            </button>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Add this CSS to your stylesheet -->
<style>
/* Ensure touch targets are at least 44px for mobile */
@media (max-width: 640px) {
    .grid > div {
        touch-action: manipulation;
    }
    
    .grid > div [onclick] {
        min-height: 36px;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    /* Prevent text overflow on mobile */
    .grid > div {
        word-break: break-word;
        overflow-wrap: break-word;
    }
}
</style>

<!-- Add this JavaScript for better mobile handling -->
<script>
// Enhance touch events for mobile
document.addEventListener('DOMContentLoaded', function() {
    if ('ontouchstart' in window) {
        // Add active state for touch feedback
        const touchElements = document.querySelectorAll('[onclick]');
        touchElements.forEach(el => {
            el.addEventListener('touchstart', function() {
                this.style.opacity = '0.7';
            });
            el.addEventListener('touchend', function() {
                this.style.opacity = '1';
            });
        });
    }
});

// Make sure modal is mobile-friendly
function showEventDetails(eventData) {
    // Parse event data
    const data = typeof eventData === 'string' ? JSON.parse(eventData) : eventData;
    
    // Format date for display
    const date = new Date(data.date);
    const formattedDate = date.toLocaleDateString('en-US', { 
        weekday: 'short', 
        year: 'numeric', 
        month: 'short', 
        day: 'numeric' 
    });
    
    // Create modal content
    let content = `
        <div class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50" onclick="closeModal(event)">
            <div class="bg-white rounded-lg p-6 max-w-sm w-full mx-auto">
                <h3 class="text-lg font-bold mb-2">${formattedDate}</h3>
    `;
    
    if (data.is_holiday) {
        content += `
            <div class="mb-2">
                <span class="font-semibold">Holiday:</span> ${data.title}
            </div>
        `;
    } else if (data.is_leave) {
        content += `
            <div class="mb-2">
                <span class="font-semibold">Leave:</span> ${data.title}
            </div>
        `;
    } else {
        content += `
            <div class="mb-2">
                <span class="font-semibold">Shift:</span> ${data.shift}
            </div>
            ${data.time ? `<div class="mb-2"><span class="font-semibold">Time:</span> ${data.time}</div>` : ''}
        `;
    }
    
    if (data.notes) {
        content += `
            <div class="mb-4">
                <span class="font-semibold">Notes:</span>
                <p class="mt-1 p-2 bg-gray-100 rounded">${data.notes}</p>
            </div>
        `;
    }
    
    content += `
                <button class="mt-4 w-full bg-blue-500 text-white py-2 px-4 rounded hover:bg-blue-600" onclick="closeModal()">
                    Close
                </button>
            </div>
        </div>
    `;
    
    // Remove existing modal if any
    const existingModal = document.querySelector('.fixed.inset-0.bg-black');
    if (existingModal) {
        existingModal.remove();
    }
    
    // Add modal to body
    document.body.insertAdjacentHTML('beforeend', content);
}

function closeModal(event) {
    if (event && event.target !== event.currentTarget) return;
    const modal = document.querySelector('.fixed.inset-0.bg-black');
    if (modal) {
        modal.remove();
    }
}
</script>

    <!-- Shift Legend -->
    <div class="mt-4 border-t pt-4">
        <h3 class="font-semibold mb-2">Shift Legend</h3>
        <div class="flex flex-wrap gap-2">
            <?php foreach($shiftColors as $code => $color): ?>
                <div class="flex items-center gap-1">
                    <span class="w-4 h-4 rounded-full <?= "bg-$color" ?>"></span>
                    <span class="text-sm"><?= $code ?></span>
                </div>
            <?php endforeach; ?>
        </div>
        
        <?php if (!empty($holidays_by_date)): ?>
        <div class="mt-3">
            <h4 class="font-semibold text-sm mb-1">Holiday Types:</h4>
            <div class="flex flex-wrap gap-2">
                <?php 
                $unique_holidays = [];
                foreach ($holidays_by_date as $holiday) {
                    $unique_holidays[$holiday['holiday_type_id']] = $holiday;
                }
                foreach ($unique_holidays as $holiday): 
                ?>
                <div class="flex items-center gap-1">
                    <span class="w-4 h-4 rounded-full" style="background-color: <?= $holiday['color_code'] ?>"></span>
                    <span class="text-sm"><?= htmlspecialchars($holiday['type_name']) ?>: <?= $holiday['is_paid'] ? 'Paid' : 'Unpaid' ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Event Details Modal -->
<div id="eventDetailsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50">
    <div class="bg-white rounded-lg p-6 max-w-md w-full">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-semibold" id="eventTitle"></h3>
            <button onclick="closeEventModal()" class="text-gray-500 hover:text-gray-700">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>
        <div class="space-y-3">
            <p><span class="font-medium">Date:</span> <span id="eventDate"></span></p>
            <p><span class="font-medium">Shift:</span> <span id="eventShift"></span></p>
            <p><span class="font-medium">Time:</span> <span id="eventTime"></span></p>
            <p><span class="font-medium">Notes:</span> <span id="eventNotes"></span></p>
        </div>
        <div class="flex justify-end space-x-2 mt-6">
            <button onclick="addToGoogleCalendarFromModal()" 
                    class="px-4 py-2 bg-[#4285F4] text-white rounded-lg hover:bg-[#3367D6] transition">
                Add to Google Calendar
            </button>
            <button onclick="closeEventModal()" 
                    class="px-4 py-2 bg-gray-300 text-gray-700 rounded-lg hover:bg-gray-400 transition">
                Close
            </button>
        </div>
    </div>
</div>

<!-- Toast Notification Container -->
<div id="toastContainer" class="fixed bottom-4 right-4 z-50"></div>

<!-- Note Modal for Employee View -->
<div id="employeeNoteModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50">
    <div class="bg-white rounded-lg p-4 w-11/12 max-w-md">
        <h2 class="text-lg font-semibold mb-2">Shift Note</h2>
        <p id="employeeNoteContent" class="text-gray-700 whitespace-pre-wrap"></p>
        <button onclick="closeEmployeeNoteModal()" class="mt-4 px-3 py-1 bg-blue-500 text-white rounded hover:bg-blue-600">Close</button>
    </div>
</div>

          <script>
          function openNoteModal(employeeId, date, note) {
              const modal = document.getElementById('employeeNoteModal');
              const content = document.getElementById('employeeNoteContent');
              content.textContent = note || 'No notes for this shift.';
              modal.classList.remove('hidden');
              modal.classList.add('flex');
          }
          function closeEmployeeNoteModal() {
              const modal = document.getElementById('employeeNoteModal');
              modal.classList.add('hidden');
              modal.classList.remove('flex');
          }
          </script>

          <?php else: ?>
          <p class="text-gray-600 italic">No schedule found for you.</p>
          <?php endif; ?>
          <?php
          endif;
          endif; 
          ?>
        </div>
      </main>
    </div>
  </div>

  <script>
  // Dashboard stats refresh
  document.addEventListener("DOMContentLoaded", function () {
    lucide.createIcons();
  });

  async function refreshDashboardStats() {
    try {
      const res = await fetch(window.location.pathname + '?action=get_stats');
      if (!res.ok) {
        throw new Error('Stats request failed');
      }
      const data = await res.json();

      const empCountEl = document.getElementById('empCount');
      const totalSchedTodayEl = document.getElementById('totalSchedToday');
      const noShiftTodayEl = document.getElementById('noShiftToday');
      const withShiftThisWeekEl = document.getElementById('withShiftThisWeek');
      const noShiftThisWeekEl = document.getElementById('noShiftThisWeek');

      if (empCountEl) empCountEl.textContent = data.empCount ?? '0';
      if (totalSchedTodayEl) totalSchedTodayEl.textContent = data.totalSchedToday ?? '0';
      if (noShiftTodayEl) noShiftTodayEl.textContent = data.noShiftToday ?? '0';
      if (withShiftThisWeekEl) withShiftThisWeekEl.textContent = data.withShiftThisWeek ?? '0';
      if (noShiftThisWeekEl) noShiftThisWeekEl.textContent = data.noShiftThisWeek ?? '0';
    } catch (err) {
      console.error("Error fetching dashboard stats:", err);
    }
  }

  // Refresh every 5 seconds
  setInterval(refreshDashboardStats, 5000);
  refreshDashboardStats();

  const calendarConfig = {
    employeeId: <?= json_encode($_SESSION['employee_id'] ?? null) ?>,
    month: <?= json_encode($_GET['month'] ?? date('m')) ?>,
    year: <?= json_encode($_GET['year'] ?? date('Y')) ?>
  };

  function buildCalendarUrl() {
    const url = new URL('download_calendar.php', window.location.href);
    if (calendarConfig.employeeId) {
      url.searchParams.set('employee_id', calendarConfig.employeeId);
    }
    url.searchParams.set('month', calendarConfig.month);
    url.searchParams.set('year', calendarConfig.year);
    return url;
  }

  function exportToGoogleCalendar() {
    if (!calendarConfig.employeeId) {
      alert('Calendar export is only available for employee accounts.');
      return;
    }
    const icsUrl = buildCalendarUrl().toString();
    const googleUrl = new URL('https://calendar.google.com/calendar/r');
    googleUrl.searchParams.set('cid', icsUrl);
    window.open(googleUrl.toString(), '_blank');
  }

  function downloadICS() {
    if (!calendarConfig.employeeId) {
      alert('Calendar export is only available for employee accounts.');
      return;
    }
    window.location.href = buildCalendarUrl().toString();
  }

  function syncWithDeviceCalendar() {
    if (!calendarConfig.employeeId) {
      alert('Calendar export is only available for employee accounts.');
      return;
    }
    const icsUrl = buildCalendarUrl().toString();
    const webcalUrl = icsUrl.replace(/^https?:/, 'webcal:');
    window.location.href = webcalUrl;
  }

  // AJAX Filtering for Admin/Manager View
  <?php if (in_array($roles, ['Admin', 'Manager'])): ?>
  
  let currentEmployee = null;
  let currentDate = null;
  
  document.addEventListener('DOMContentLoaded', function() {
      // Get form elements
      const departmentSelect = document.getElementById('departmentSelect');
      const positionSelect = document.getElementById('positionSelect');
      const weekStart = document.getElementById('weekStart');
      const loading = document.getElementById('loading');
      const scheduleContainer = document.getElementById('scheduleContainer');
      const pdfButtonContainer = document.getElementById('pdfButtonContainer');
      const zoomModal = document.getElementById('zoomModal');

      // Event listeners for filter changes
      if (departmentSelect) {
          departmentSelect.addEventListener('change', function() {
              loadPositions(this.value);
          });
      }

      if (positionSelect) {
          positionSelect.addEventListener('change', loadSchedule);
      }

      if (weekStart) {
          weekStart.addEventListener('change', loadSchedule);
      }

      // Load positions based on department
      function loadPositions(departmentId, preserveSchedule = false) {
          if (!departmentId) {
              positionSelect.innerHTML = '<option value="">--Select Position--</option>';
              scheduleContainer.innerHTML = '';
              pdfButtonContainer.innerHTML = '';
              return;
          }

          // Show loading
          loading.classList.remove('hidden');
          if (!preserveSchedule) {
              scheduleContainer.innerHTML = '';
          }

          // Fetch positions via AJAX
          fetch(`?ajax_filter=1&department=${encodeURIComponent(departmentId)}`)
              .then(response => response.json())
              .then(data => {
                  // Update position dropdown
                  const currentPosition = positionSelect.value;
                  let options = '<option value="">--Select Position--</option>';
                  if (data.roles && data.roles.length > 0) {
                      data.roles.forEach(role => {
                          options += `<option value="${role.position_id}">${role.title}</option>`;
                      });
                  } else {
                      options += '<option value="">No positions available</option>';
                  }
                  positionSelect.innerHTML = options;
                  if (currentPosition) {
                      const hasCurrent = Array.from(positionSelect.options).some(opt => opt.value === currentPosition);
                      if (hasCurrent) {
                          positionSelect.value = currentPosition;
                          loadSchedule();
                      }
                  }

                  // Hide loading
                  loading.classList.add('hidden');
              })
              .catch(error => {
                  console.error('Error loading positions:', error);
                  loading.classList.add('hidden');
              });
      }

      // Load schedule based on filters
      function loadSchedule() {
          const department = document.getElementById('departmentHidden') ? 
                            document.getElementById('departmentHidden').value : 
                            departmentSelect.value;
          const position = positionSelect.value;
          const week = weekStart.value;

          if (!department || !position || !week) {
              scheduleContainer.innerHTML = '';
              pdfButtonContainer.innerHTML = '';
              return;
          }

          // Show loading
          loading.classList.remove('hidden');
          scheduleContainer.innerHTML = '';

          // Fetch schedule via AJAX
          fetch(`?ajax_filter=1&department=${encodeURIComponent(department)}&role=${encodeURIComponent(position)}&week_start=${encodeURIComponent(week)}`)
              .then(response => response.json())
              .then(data => {
                  // Build the schedule table HTML
                  let html = '';

                  if (data.has_employees && data.employees && data.employees.length > 0) {
                      // Add holiday banner if there are holidays
                      if (data.holidays && Object.keys(data.holidays).length > 0) {
                          html += `
                          <div class="mb-4 p-3 bg-gradient-to-r from-red-50 to-orange-50 rounded-lg">
                              <h3 class="text-sm font-semibold text-gray-700 flex items-center mb-2">
                                  <i data-lucide="calendar-check" class="w-4 h-4 mr-1 text-red-500"></i>
                                  Holidays This Week:
                              </h3>
                              <div class="flex flex-wrap gap-2">`;
                          
                          Object.entries(data.holidays).forEach(([date, holiday]) => {
                              const formattedDate = new Date(date).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
                              html += `
                                  <div class="holiday-badge flex items-center px-3 py-1.5 rounded-full text-xs font-medium text-white shadow-sm" 
                                       style="background-color: ${holiday.color_code}">
                                      <span>${formattedDate}: ${holiday.holiday_name}</span>
                                      ${holiday.is_paid ? '<span class="ml-2 px-1.5 py-0.5 bg-white bg-opacity-30 rounded-full text-[10px]">Paid</span>' : ''}
                                  </div>`;
                          });
                          
                          html += `</div></div>`;
                      }

                      // Build table header with days
                      html += `
                      <div class="flex justify-between items-center mb-2">
                          <h2 class="font-semibold text-lg">Schedule</h2>
                          <button onclick="openZoom()" class="bg-blue-500 hover:bg-blue-600 text-white p-2 rounded flex items-center justify-center">
                              <div class="relative group">
                                  <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" class="w-6 h-6 cursor-pointer">
                                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path>
                                  </svg>
                                  <span class="absolute bottom-full mb-2 left-1/2 -translate-x-1/2 w-max bg-gray-700 text-white text-xs rounded px-2 py-1 opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none">
                                      Toggle Fullscreen
                                  </span>
                              </div>
                          </button>
                      </div>
                      <div class="bg-white shadow rounded-lg overflow-x-auto overflow-y-hidden p-2">
                      <table id="scheduleTable" class="table-fixed w-full border-collapse text-sm whitespace-nowrap min-w-[700px]">
                          <thead>
                              <tr class="bg-gray-100">
                                  <th class="px-2 py-2 text-left font-semibold w-32">Employee</th>`;

                      // Add day headers with holiday indicators
                      data.week_days.forEach(day => {
                          const dayName = new Date(day).toLocaleDateString('en-US', { weekday: 'short' });
                          const monthDay = new Date(day).toLocaleDateString('en-US', { month: '2-digit', day: '2-digit' });
                          const isHoliday = data.holidays && data.holidays[day];
                          const holiday = isHoliday ? data.holidays[day] : null;
                          
                          html += `
                              <th class="px-1 py-2 text-center font-semibold w-[12%] ${isHoliday ? 'border-t-4' : ''}" 
                                  ${isHoliday ? `style="border-top-color: ${holiday.color_code}"` : ''}>
                                  <div class="text-xs sm:text-sm">
                                      ${dayName}<br>
                                      <span class="text-[10px] text-gray-500">${monthDay}</span>
                                  </div>`;
                          
                          if (isHoliday) {
                              html += `
                                  <div class="text-[8px] sm:text-[10px] font-normal text-white mt-1 px-1 py-0.5 rounded truncate max-w-full holiday-badge"
                                       style="background-color: ${holiday.color_code}; opacity: 0.9;">
                                      ${holiday.holiday_name}
                                  </div>`;
                          }
                          
                          html += `</th>`;
                      });

                      html += `</tr></thead><tbody class="divide-y">`;

                      // Add employee rows
                      data.employees.forEach(emp => {
                          html += `<tr>
                              <td class="px-2 py-1 font-medium text-xs sm:text-sm whitespace-nowrap">${emp.fullname}</td>`;

                          // Add schedule cells for each day
                          data.week_days.forEach(day => {
                              const shift_id = data.schedules[emp.employee_id] && data.schedules[emp.employee_id][day] ? data.schedules[emp.employee_id][day] : '';
                              const note_text = data.notes[emp.employee_id] && data.notes[emp.employee_id][day] ? data.notes[emp.employee_id][day] : '';
                              const isLeave = data.leaves[emp.employee_id] && data.leaves[emp.employee_id][day];
                              const isHoliday = data.holidays && data.holidays[day];
                              const holiday = isHoliday ? data.holidays[day] : null;
                              
                              // Determine cell style based on holiday
                              const cellStyle = isHoliday && !isLeave ? `background-color: ${holiday.color_code}10;` : '';
                              
                              // Escape for JavaScript
                              const escapedNote = note_text ? note_text.replace(/'/g, "\\'").replace(/"/g, '&quot;') : '';
                              
                              html += `
                              <td class="px-1 py-1 text-center align-middle holiday-cell" style="${cellStyle}">
                                  <div class="flex flex-col items-center gap-1">`;
                              
                              if (isHoliday && !isLeave) {
                                  html += `
                                      <div class="text-[8px] sm:text-[10px] font-medium text-gray-600 mb-1">
                                          ${holiday.holiday_name}
                                          ${holiday.is_paid ? '<span class="text-green-600">(Paid)</span>' : ''}
                                      </div>`;
                              }
                              
                              html += `
                                      <select data-employee="${emp.employee_id}" data-date="${day}" onchange="saveShift(this)"
                                          class="w-full text-[10px] sm:text-xs p-1 border rounded focus:ring-1 focus:ring-blue-500
                                          ${isHoliday && !holiday.is_paid ? 'bg-gray-100' : ''}"
                                          ${(isLeave || (isHoliday && !holiday.is_paid)) ? 'disabled' : ''}>`;
                              
                              if (isLeave) {
                                  html += `<option value="" selected>On Leave</option>`;
                              } else if (isHoliday && !holiday.is_paid) {
                                  html += `<option value="" selected>Holiday (Unpaid)</option>`;
                              } else {
                                  html += `<option value="" ${shift_id === '' ? 'selected' : ''}>
                                      ${isHoliday ? 'Holiday (Paid)' : 'Off'}
                                  </option>`;
                                  
                                  if (data.shifts) {
                                      Object.values(data.shifts).forEach(shift => {
                                          const isSelected = shift_id === shift.shift_id;
                                          const startTime = shift.start_time.substring(0,5);
                                          const endTime = shift.end_time.substring(0,5);
                                          html += `<option value="${shift.shift_id}" ${isSelected ? 'selected' : ''}>
                                              ${shift.shift_code} (${startTime}-${endTime})
                                          </option>`;
                                      });
                                  }
                              }

                              html += `</select>
                                      <button type="button" class="text-blue-500 hover:text-blue-700 text-lg sm:text-base"
                                          onclick="openNoteModal('${emp.employee_id}','${day}','${escapedNote}')">
                                          📝
                                      </button>
                                  </div>
                              </td>`;
                          });

                          html += `</tr>`;
                      });

                      html += `</tbody></table></div>`;

                      // Add legend if there are holidays
                      if (data.holidays && Object.keys(data.holidays).length > 0) {
                          const uniqueTypes = {};
                          Object.values(data.holidays).forEach(holiday => {
                              uniqueTypes[holiday.holiday_type_id] = holiday;
                          });
                          
                          html += `
                          <div class="mt-4 p-3 bg-gray-50 rounded-lg">
                              <h4 class="text-xs font-semibold text-gray-700 mb-2 flex items-center">
                                  <i data-lucide="info" class="w-3 h-3 mr-1"></i>
                                  Holiday Legend:
                              </h4>
                              <div class="flex flex-wrap gap-3 text-xs">`;
                          
                          Object.values(uniqueTypes).forEach(holiday => {
                              html += `
                                  <div class="flex items-center gap-1">
                                      <span class="w-3 h-3 rounded-full" style="background-color: ${holiday.color_code}"></span>
                                      <span>${holiday.type_name}:</span>
                                      <span class="text-gray-600">${holiday.is_paid ? 'Paid' : 'Unpaid'}</span>
                                  </div>`;
                          });
                          
                          html += `</div></div>`;
                      }

                      // Update PDF button
                      pdfButtonContainer.innerHTML = `
                          <button onclick="window.open('pdfreport.php?department=${department}&role=${position}&week_start=${week}', '_blank')"
                                  class="w-full px-4 py-2 bg-green-600 text-white rounded-lg shadow hover:bg-green-700 transition">
                              View PDF Report
                          </button>`;
                  } else {
                      html = '<p class="text-gray-600 italic">No employees found for this role.</p>';
                      pdfButtonContainer.innerHTML = '';
                  }

                  scheduleContainer.innerHTML = html;
                  loading.classList.add('hidden');
                  
                  // Re-initialize lucide icons
                  if (window.lucide) {
                      lucide.createIcons();
                  }
                  
                  // Re-initialize zoom functionality
                  initializeZoom();
              })
              .catch(error => {
                  console.error('Error loading schedule:', error);
                  scheduleContainer.innerHTML = '<p class="text-red-600">Error loading schedule. Please try again.</p>';
                  loading.classList.add('hidden');
              });
      }

      // Initialize zoom functionality
      function initializeZoom() {
          const scheduleTable = document.getElementById('scheduleTable');
          if (scheduleTable) {
              window.openZoom = function () {
                  zoomModal.appendChild(scheduleTable);
                  zoomModal.classList.remove('hidden');
              }

              window.closeZoom = function () {
                  const originalParent = document.querySelector('#scheduleContainer > div:last-child');
                  if (originalParent) {
                      originalParent.appendChild(scheduleTable);
                  }
                  zoomModal.classList.add('hidden');
              }
          }
      }

      // Load positions on page load if department is selected
      if (departmentSelect && departmentSelect.value) {
          loadPositions(departmentSelect.value, true);
      }
      
      // Initialize zoom
      initializeZoom();
  });

  // Save shift function
  function saveShift(select){
      const employeeId = select.dataset.employee;
      const workDate = select.dataset.date;
      const shiftId = select.value;

      fetch('save_schedule.php',{
          method:'POST',
          headers:{'Content-Type':'application/x-www-form-urlencoded'},
          body:new URLSearchParams({employee_id:employeeId, work_date:workDate, shift_id:shiftId})
      })
      .then(res=>res.json())
      .then(data=>{
          if(data.status==="success") {
              select.style.backgroundColor="#d4edda";
              // Refresh dashboard stats after saving
              refreshDashboardStats();
          } else {
              select.style.backgroundColor="#f8d7da";
          }
          setTimeout(()=>select.style.backgroundColor='',1000);
      })
      .catch(err=>{
          select.style.backgroundColor="#f8d7da";
          setTimeout(()=>select.style.backgroundColor='',1000);
          alert("Error saving schedule");
      });
  }

  // Note modal functions
  function openNoteModal(employeeId, workDate, text){
      currentEmployee = employeeId;
      currentDate = workDate;
      document.getElementById('noteText').value = text || '';
      const modal = document.getElementById('noteModal');
      modal.classList.add('show');
  }
  
  function closeNoteModal(){
      const modal = document.getElementById('noteModal');
      modal.classList.remove('show');
  }

  function saveNote(){
      const note = document.getElementById('noteText').value;

      fetch('save_note.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({
              employee_id: currentEmployee,
              work_date: currentDate,
              notes: note
          })
      })
      .then(res => res.json())
      .then(data => {
          const modal = document.getElementById('noteModal');
          const content = modal.querySelector('.modal-content');

          // Create feedback message
          const messageDiv = document.createElement('div');
          messageDiv.className = (data.status === "success") 
              ? "bg-green-100 text-green-700 p-2 rounded mt-2 text-sm"
              : "bg-red-100 text-red-700 p-2 rounded mt-2 text-sm";
          messageDiv.textContent = data.message;

          content.appendChild(messageDiv);

          // Remove message after 2s, then close modal
          setTimeout(() => {
              messageDiv.remove();
              if (data.status === "success") {
                  closeNoteModal();
              }
          }, 2000);
      })
      .catch(err => {
          alert("❌ Error saving note: " + err);
          closeNoteModal();
      });
  }
  
  <?php endif; ?>
  </script>
</body>
</html>
