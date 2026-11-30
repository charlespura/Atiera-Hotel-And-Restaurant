<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
// Include heartbeat file
require_once __DIR__ . '/../../config/heartbeat.php';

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
    $requested_week_start = (string) ($_GET['week_start'] ?? date('Y-m-d', strtotime('monday this week')));
    $parsed_week_start = DateTimeImmutable::createFromFormat('!Y-m-d', $requested_week_start);
    if (!$parsed_week_start || $parsed_week_start->format('Y-m-d') !== $requested_week_start) {
        $parsed_week_start = new DateTimeImmutable('monday this week');
    }
    $week_start = $parsed_week_start->format('Y-m-d');
    $user_role = $_SESSION['roles'] ?? 'Employee';
    $user_department_id = $_SESSION['department_id'] ?? '';

    // Only the Admin/Manager roster calls this endpoint; other roles must not read whole-department schedules.
    if (!in_array($user_role, ['Admin', 'Manager'], true)) {
        http_response_code(403);
        echo json_encode(['error' => 'You do not have permission to view team rosters.']);
        exit;
    }

    // Managers can only load rosters from their own department, even if a request is edited.
    if ($user_role === 'Manager') {
        if ($user_department_id === '') {
            http_response_code(403);
            echo json_encode(['error' => 'Your account is not linked to a department.']);
            exit;
        }
        if ($selected_department !== '' && (string) $selected_department !== (string) $user_department_id) {
            http_response_code(403);
            echo json_encode(['error' => 'You can only view your own department.']);
            exit;
        }
        $selected_department = $user_department_id;
    }
    
    include __DIR__ . '/../../config/database/employee.php';
    $empConn = $conn;
    include __DIR__ . '/../../config/database/main.php';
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
    $shiftsResult = $shiftConn->query("SELECT shift_id, shift_code, start_time, end_time FROM shifts WHERE is_active = 1 ORDER BY start_time");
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
                SELECT employee_id, work_date, shift_id, status, rest_day_work
                FROM employee_schedules
                WHERE employee_id IN ($employee_ids_str)
                AND work_date BETWEEN '$day_start' AND '$day_end'
            ");
            
            // A shift id, 'rest' for a rest day, or nothing. Rest-day work is marked so the grid can show it.
            while ($row = $scheduleRes->fetch_assoc()) {
                $value = $row['status'] === 'rest_day' ? 'rest' : ($row['status'] === 'scheduled' ? $row['shift_id'] : null);
                if ($value !== null) {
                    $response['schedules'][$row['employee_id']][$row['work_date']] = $value;
                }
                if ((int) $row['rest_day_work'] === 1) {
                    $response['rest_day_work'][$row['employee_id']][$row['work_date']] = true;
                }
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
                WHERE status = 'Approved' AND half_day IS NULL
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

    include __DIR__ . '/../../config/database/employee.php';
    $empConn = $conn;
    include __DIR__ . '/../../config/database/main.php';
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
        JOIN employees e ON e.employee_id = es.employee_id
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
        JOIN employees e ON e.employee_id = es.employee_id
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


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Shift and Schedule | Assign Shift</title>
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
    .shift-connection {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 14px 16px;
        border: 1px solid var(--success-border);
        border-radius: 10px;
        background: var(--success-bg);
        color: var(--success-text);
    }
    .shift-connection > :is(i, svg) { flex-shrink: 0; width: 22px; height: 22px; }
    .shift-connection p { margin: 2px 0 0; font-size: 13px; }
    .shift-connect-action {
        display: inline-flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
        padding: 11px 16px;
        border: 1px solid #414cc2;
        border-radius: 8px;
        background: #4e5ad1;
        color: #fff;
        font-weight: 600;
    }
    .shift-connect-action:hover { background: #414cc2; }
    .shift-connect-help { margin-top: 8px; color: var(--muted); font-size: 13px; }
    .shift-holidays {
        background: var(--warning-bg);
        border: 1px solid var(--warning-border);
        color: var(--text);
    }
    #filterFormContainer > div { min-width: 0; }
    .schedule-table-scroll { width: 100%; max-width: 100%; min-width: 0; }
    #scheduleTable { min-width: 1040px; }
    #scheduleTable :is(th, td) { border-color: var(--border); }
    #scheduleTable :is(th, td):first-child { text-align: left; }
    #scheduleTable tbody td:first-child { white-space: normal; overflow-wrap: anywhere; }
    #scheduleTable thead th { background: var(--surface-muted); color: var(--text); }
    #scheduleTable thead th .text-gray-500 { color: var(--muted); }
    #zoomModal > .schedule-zoom-panel {
        display: flex;
        flex-direction: column;
        min-height: 0;
        max-height: 100%;
        overflow: hidden;
    }
    #zoomModal .ui-modal-header { flex: 0 0 auto; margin-bottom: 0; }
    #zoomContent { display: flex; flex: 1 1 auto; min-width: 0; min-height: 0; overflow: hidden; }
    #zoomContent > .schedule-table-scroll { flex: 1 1 auto; overflow: auto !important; overscroll-behavior: contain; }
  

        .shift-roster { max-width: 1600px; margin-inline: auto; }
        .shift-roster .na-card { background: var(--surface); border: 1px solid var(--border); border-radius: 18px; box-shadow: var(--shadow-panel, 0 4px 18px rgb(15 23 42 / .05)); }
        .shift-roster .na-filter { background: var(--surface-muted); border: 1px solid var(--border); border-radius: 14px; }
        .shift-roster .na-field { display: grid; gap: 6px; min-width: 0; }
        .shift-roster .na-field label { font-size: 13px; font-weight: 650; color: var(--text); }
        .shift-roster .na-field select, .shift-roster .na-field input { min-height: 44px; width: 100%; padding: 9px 12px; border: 1px solid var(--border); border-radius: 9px; color: var(--text); background: var(--surface); }
        .shift-roster .na-field select:focus, .shift-roster .na-field input:focus { outline: 2px solid var(--accent); outline-offset: 1px; }
        .shift-roster .na-stat { min-height: 104px; padding: 17px 19px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); }
        .shift-roster .na-stat-label { color: var(--muted); font-size: 12px; font-weight: 650; }
        .shift-roster .na-stat-value { margin-top: 4px; color: var(--text); font-size: 27px; line-height: 1.2; font-weight: 750; font-variant-numeric: tabular-nums; }
        .shift-roster .na-table-wrap { width: 100%; overflow: auto; border: 1px solid var(--border); border-radius: 12px; overscroll-behavior: contain; }
        .shift-roster #assignScheduleTable { width: 100%; min-width: 1120px; border-collapse: separate; border-spacing: 0; color: var(--text); }
        .shift-roster #assignScheduleTable th, .shift-roster #assignScheduleTable td { padding: 10px 8px; border-right: 1px solid var(--border); border-bottom: 1px solid var(--border); text-align: center; vertical-align: middle; }
        .shift-roster #assignScheduleTable th { position: sticky; top: 0; z-index: 2; background: var(--surface-muted); font-size: 13px; }
        .shift-roster #assignScheduleTable tbody tr:last-child td { border-bottom: 0; }
        .shift-roster #assignScheduleTable tr > :last-child { border-right: 0; }
        .shift-roster #assignScheduleTable .na-employee-head, .shift-roster #assignScheduleTable .na-employee-cell { position: sticky; left: 0; z-index: 3; min-width: 220px; text-align: left; background: var(--surface); }
        .shift-roster #assignScheduleTable .na-employee-head { z-index: 4; background: var(--surface-muted); }
        .shift-roster #assignScheduleTable .na-day-head { min-width: 128px; }
        .shift-roster .na-day-count { display: block; margin-top: 5px; color: var(--muted); font-size: 11px; font-weight: 500; }
        .shift-roster .na-employee-name { font-weight: 650; }
        .shift-roster .na-employee-code { display: block; margin-top: 2px; color: var(--muted); font-size: 11px; }
        .shift-roster .na-shift-select { min-height: 40px; width: 100%; padding: 7px 9px; border: 1px solid var(--border); border-radius: 8px; color: var(--text); background: var(--surface); font-size: 12px; }
        .shift-roster .na-shift-select.is-assigned { border-color: var(--info-border); background: var(--info-bg); }
        .shift-roster .na-shift-select:disabled { cursor: not-allowed; opacity: .75; }
        .shift-roster .na-cell-status { min-height: 15px; display: block; margin-top: 3px; color: var(--muted); font-size: 10px; }
        .shift-roster .na-cell-status.is-error { color: var(--danger-text); }
        .shift-roster .na-cell-status.is-saved { color: var(--success-text); }
        .shift-roster .na-note-button { display: inline-flex; align-items: center; justify-content: center; gap: 4px; margin-top: 2px; padding: 3px 7px; border: 0; border-radius: 7px; color: var(--muted); background: transparent; font-size: 10px; cursor: pointer; }
        .shift-roster .na-note-button:hover, .shift-roster .na-note-button.has-note { color: var(--accent); background: var(--accent-soft); }
        .shift-roster .na-note-button svg { width: 13px; height: 13px; }
        .shift-roster .na-table-wrap:fullscreen { padding: 18px; border: 0; border-radius: 0; background: var(--surface); }
        .shift-roster .na-table-wrap:fullscreen #assignScheduleTable { min-width: 100%; }
        .shift-roster .na-fullscreen-toolbar { display: none; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 14px; color: var(--text); }
        .shift-roster .na-table-wrap:fullscreen .na-fullscreen-toolbar { display: flex; }
        .shift-roster .na-day-checks { display: flex; flex-wrap: wrap; gap: 7px; }
        .shift-roster .na-day-check { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-width: 68px; min-height: 44px; padding: 0 12px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface); color: var(--text); font-size: 13px; font-weight: 600; line-height: 1; white-space: nowrap; cursor: pointer; transition: border-color .15s ease, box-shadow .15s ease, background-color .15s ease; }
        .shift-roster .na-day-check:hover { border-color: var(--accent); background: var(--surface-muted); }
        .shift-roster .na-day-check:focus-within { border-color: #64748b; box-shadow: 0 0 0 2px rgb(71 85 105 / .14); }
        .shift-roster .na-day-check.is-selected { border-color: #64748b; background: color-mix(in srgb, #64748b 8%, var(--surface)); }
        .shift-roster .na-day-check .na-checkbox { flex: 0 0 16px; width: 16px; height: 16px; margin: 0; accent-color: #475569; outline: none; outline-offset: 0; }
        .shift-roster .na-day-check .na-checkbox:focus-visible { outline: none; }
        .shift-roster .na-quick-actions { display: grid; grid-template-columns: minmax(180px, 1fr) minmax(350px, 2fr) auto; gap: 14px; align-items: end; }
        .shift-roster .na-button { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 42px; padding: 9px 14px; border: 1px solid var(--border); border-radius: 9px; background: var(--surface); color: var(--text); font-size: 13px; font-weight: 650; cursor: pointer; }
        .shift-roster .na-button:hover { background: var(--surface-muted); }
        .shift-roster .na-button-primary { border-color: var(--accent); background: var(--accent); color: #fff; }
        .shift-roster .na-button-primary:hover { filter: brightness(.96); background: var(--accent); }
        .shift-roster .na-button:disabled { opacity: .55; cursor: not-allowed; }
        .na-roster-modal .na-button { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 42px; padding: 9px 14px; border: 1px solid var(--border); border-radius: 9px; background: var(--surface); color: var(--text); font-size: 13px; font-weight: 650; cursor: pointer; }
        .na-roster-modal .na-button-primary { border-color: var(--accent); background: var(--accent); color: #fff; }
        .na-roster-modal .na-button:disabled { opacity: .55; cursor: not-allowed; }
        .shift-roster .na-empty { padding: 42px 18px; text-align: center; color: var(--muted); }
        .shift-roster .na-empty strong { display: block; margin-bottom: 6px; color: var(--text); font-size: 17px; }
        .shift-roster .na-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
        .shift-roster .na-week-controls { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .shift-roster .na-checkbox { width: 17px; height: 17px; accent-color: var(--accent); }
        @media (max-width: 900px) { .shift-roster .na-quick-actions { grid-template-columns: 1fr; } }
        @media (max-width: 640px) { .shift-roster #assignScheduleTable { min-width: 1000px; } .shift-roster .na-card { border-radius: 14px; } }
    

  </style>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden">

  <!-- FLEX LAYOUT: Sidebar + Main -->
  <div class="flex h-full">

    <!-- Sidebar -->
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto">

      <!-- Main Top Header (inside content) -->
      <main class="p-6 space-y-4">
        <!-- Header -->
        <div class="flex items-center justify-between border-b">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Shift and Schedule  | Assign Shift </h2>

          <!-- Profile -->
          <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
        </div>
        
        <!-- Second Header: Submodules -->
        <?php include __DIR__ . '/shiftnavbar.php'; ?>

        <div class="page-panel bg-white shadow-md rounded-2xl p-6 w-full mx-auto mt-6 mb-6">
          <?php
          if (session_status() === PHP_SESSION_NONE) {
              session_start();
          }

          $employee_id = $_SESSION['employee_id'] ?? null;
          if (!$employee_id) {
              die("Error: employee_id not found in session.");
          }

          include __DIR__ . '/../../config/database/main.php';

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
            <div class="shift-connection" role="status">
              <i data-lucide="check-circle" aria-hidden="true"></i>
              <div>
                <strong>Discord connected</strong>
                <p>You will receive automatic shift notifications.</p>
              </div>
            </div>
          <?php else: ?>
            <!-- Connect with Discord -->
            <a 
              href="<?= htmlspecialchars($discord_link) ?>" 
              target="_blank" rel="noopener noreferrer"
              class="discord-btn shift-connect-action"
            >
              <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z" />
              </svg>
              Connect with Discord

            </a>
            <p class="shift-connect-help">Get automatic shift notifications through Discord.</p>
          <?php endif; ?>

          <?php
          $roles = $_SESSION['roles'] ?? 'Employee';
          if (in_array($roles, ['Admin', 'Manager'])): 
          ?>

          <?php
            // --- INITIAL DASHBOARD METRICS (for first page load) ---
            $today = date("Y-m-d");

            include __DIR__ . '/../../config/database/employee.php';
            $empConn = $conn;
            include __DIR__ . '/../../config/database/main.php';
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
            <div class="stat-card bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
              <div>
                <h3 class="text-gray-500 text-sm font-medium">Total Employees</h3>
                <p id="empCount" class="text-2xl font-bold text-gray-800"><?= $empCount ?></p>
              </div>
              <i data-lucide="users" class="w-10 h-10 text-blue-500"></i>
            </div>

            <!-- Card: Scheduled Today -->
            <div class="stat-card bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
              <div>
                <h3 class="text-gray-500 text-sm font-medium">Scheduled Today</h3>
                <p id="totalSchedToday" class="text-2xl font-bold text-gray-800"><?= $totalSchedToday ?></p>
              </div>
              <i data-lucide="calendar" class="w-10 h-10 text-green-500"></i>
            </div>

            <!-- Card: No Shift Today -->
            <div class="stat-card bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
              <div>
                <h3 class="text-gray-500 text-sm font-medium">No Shift Today</h3>
                <p id="noShiftToday" class="text-2xl font-bold text-gray-800"><?= $noShiftToday ?></p>
              </div>
              <i data-lucide="ban" class="w-10 h-10 text-red-500"></i>
            </div>
          </div>

          <?php include __DIR__ . '/../../resources/views/partials/shift-assignment-roster.php'; ?>

          <?php 
          else: 
            // Employee view (unchanged)
            if (in_array($roles, ['Employee'])):
              error_reporting(E_ALL);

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
              include __DIR__ . '/../../config/database/employee.php';
              $empConn = $conn;
              include __DIR__ . '/../../config/database/main.php';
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
              require_once __DIR__ . '/../../app/Support/hr.php'; // prepared queries (hr_one / hr_q)
              $employee = hr_one("SELECT employee_id, CONCAT(first_name,' ',last_name) AS fullname FROM employees WHERE employee_id = ?", [(string) $loggedInUserId]);

              // Fetch schedules & notes
              $schedules = [];
              $notes = [];
              // Staff see only published weeks (app/Support/hr3_roster.php); a draft week shows a note instead.
              require_once __DIR__ . '/../../app/Support/hr3_roster.php';
              $draftWeeks = hr3_roster_draft_weeks((string) $loggedInUserId, $month_start, $month_end);
              $res = hr_q("SELECT es.employee_id, es.shift_id, es.work_date, es.notes FROM employee_schedules es WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ? AND "
                  . hr3_roster_published_sql('es'), [(string) $loggedInUserId, $month_start, $month_end])->get_result();
              while($row = $res->fetch_assoc()){
                  $schedules[$row['employee_id']][$row['work_date']] = $row['shift_id'];
                  $notes[$row['employee_id']][$row['work_date']] = $row['notes'];
              }

              // Fetch approved leaves
              $leaves = [];
              $resLeaves = hr_q("SELECT employee_id, start_date, end_date FROM leave_requests WHERE employee_id = ? AND status = 'Approved' AND start_date <= ? AND end_date >= ?",
                  [(string) $loggedInUserId, $month_end, $month_start])->get_result();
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
    <?php if (!empty($draftWeeks)): ?>
      <div class="hr-alert hr-alert-info" style="margin-bottom:12px">Not published yet: the week<?= count($draftWeeks) > 1 ? 's' : '' ?> of
        <?= htmlspecialchars(implode(', ', array_map(static fn ($m) => date('M j', strtotime($m)), $draftWeeks))) ?>. Your manager sends your schedule when it is ready.</div>
    <?php endif; ?>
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
    <div class="shift-holidays mb-4 p-3 rounded-lg">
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
                    <span class="ml-2 px-1.5 py-0.5 bg-white/30 rounded-full text-[10px]">Paid</span>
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
            <button type="button" class="ui-action-icon ui-action ui-action-view mt-1 text-blue-500 hover:text-blue-700 text-xs"
                onclick="openNoteModal('<?= $employee['employee_id'] ?>','<?= $day ?>','<?= htmlspecialchars($note_text,ENT_QUOTES) ?>')" data-ui-action="view" title="View shift note" aria-label="View shift note">
                <i data-lucide="file-text" aria-hidden="true"></i>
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
            <button type="button" class="ui-action-icon ui-action ui-action-view mt-0.5 text-blue-500 hover:text-blue-700 text-xs"
                onclick="openNoteModal('<?= $employee['employee_id'] ?>','<?= $day ?>','<?= htmlspecialchars($note_text,ENT_QUOTES) ?>')"
                title="View shift note" data-ui-action="view" aria-label="View shift note">
                <i data-lucide="file-text" aria-hidden="true"></i>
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
    
    // Escape text from the schedule (titles and notes are typed by users).
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // Create modal content (found again by its id: the old ".bg-black" lookup never matched "bg-black/50")
    let content = `
        <div id="dayDetailsModal" class="fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50" role="dialog" aria-modal="true" aria-labelledby="dayDetailsTitle">
            <div class="bg-white rounded-lg p-6 max-w-sm w-full mx-auto">
                <h3 class="text-lg font-bold mb-2" id="dayDetailsTitle">${esc(formattedDate)}</h3>
    `;
    
    if (data.is_holiday) {
        content += `
            <div class="mb-2">
                <span class="font-semibold">Holiday:</span> ${esc(data.title)}
            </div>
        `;
    } else if (data.is_leave) {
        content += `
            <div class="mb-2">
                <span class="font-semibold">Leave:</span> ${esc(data.title)}
            </div>
        `;
    } else {
        content += `
            <div class="mb-2">
                <span class="font-semibold">Shift:</span> ${esc(data.shift)}
            </div>
            ${data.time ? `<div class="mb-2"><span class="font-semibold">Time:</span> ${esc(data.time)}</div>` : ''}
        `;
    }
    
    if (data.notes) {
        content += `
            <div class="mb-4">
                <span class="font-semibold">Notes:</span>
                <p class="mt-1 p-2 bg-gray-100 rounded">${esc(data.notes)}</p>
            </div>
        `;
    }
    
    content += `
                <button type="button" class="ui-button ui-button-primary mt-4 w-full" data-day-modal-close>
                    Close
                </button>
            </div>
        </div>
    `;
    
    // Remove existing modal if any
    const existingModal = document.getElementById('dayDetailsModal');
    if (existingModal) {
        existingModal.remove();
    }
    
    // Add modal to body and let keyboard users close it with Escape
    document.body.insertAdjacentHTML('beforeend', content);
    // Listeners, not inline onclick: page scripts run in their own scope (page-runtime.js),
    // so HTML inserted later cannot call closeModal() by name.
    const dayModal = document.getElementById('dayDetailsModal');
    dayModal.addEventListener('click', (e) => { if (e.target === dayModal) closeModal(); });
    dayModal.querySelector('[data-day-modal-close]').addEventListener('click', () => closeModal());
    dayModal.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeModal(); });
    dayModal.querySelector('[data-day-modal-close]').focus();
}

function closeModal(event) {
    if (event && event.target !== event.currentTarget) return;
    const modal = document.getElementById('dayDetailsModal');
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
<div id="eventDetailsModal" class="ui-modal fixed inset-0 bg-black/50 hidden items-center justify-center z-50" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="eventTitle">
    <div class="ui-modal-panel bg-white rounded-lg p-6 max-w-md w-full">
        <div class="ui-modal-header flex justify-between items-center mb-4">
            <h3 class="ui-modal-title text-xl font-semibold" id="eventTitle"></h3>
            <button onclick="closeEventModal()" class="ui-button ui-button-secondary text-gray-500 hover:text-gray-700" data-ui-modal-close="" aria-label="Close dialog" type="button">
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
                    class="ui-button ui-button-secondary px-4 py-2 bg-gray-300 text-gray-700 rounded-lg hover:bg-gray-400 transition" data-ui-modal-close="" aria-label="Close" type="button">
                Close
            </button>
        </div>
    </div>
</div>

<!-- Toast Notification Container -->
<div id="toastContainer" class="fixed bottom-4 right-4 z-50"></div>

<!-- Note Modal for Employee View -->
<div id="employeeNoteModal" class="ui-modal fixed inset-0 bg-black/50 hidden items-center justify-center z-50" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="assignShift-employeeNoteModal-title">
    <div class="ui-modal-panel bg-white rounded-lg p-4 w-11/12 max-w-md">
        <h2 class="ui-modal-title text-lg font-semibold mb-2" id="assignShift-employeeNoteModal-title">Shift Note</h2>
        <p id="employeeNoteContent" class="text-gray-700 whitespace-pre-wrap"></p>
        <button onclick="closeEmployeeNoteModal()" class="ui-button ui-button-secondary mt-4 px-3 py-1 bg-blue-500 text-white rounded hover:bg-blue-600" data-ui-modal-close="" aria-label="Close" type="button">Close</button>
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

  </script>
</body>
</html>
