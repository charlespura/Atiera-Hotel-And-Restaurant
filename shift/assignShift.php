


<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// Include heartbeat file
require_once '../config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('Shift and Schedule');

?>
<?php
// Handle AJAX request for dashboard stats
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

    if (!empty($days)) {
        $dayStart = $days[0];
        $dayEnd   = end($days);

        $weekRes = $shiftConn->query("
            SELECT DISTINCT es.employee_id
            FROM employee_schedules es
            JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
            WHERE es.work_date BETWEEN '$dayStart' AND '$dayEnd' $deptFilter
        ");

        $scheduledEmployeesWeek = [];
        while ($row = $weekRes->fetch_assoc()) {
            $scheduledEmployeesWeek[] = $row['employee_id'];
        }

        $withShiftThisWeek = count($scheduledEmployeesWeek);
        $noShiftThisWeek   = max(0, $empCount - $withShiftThisWeek);
    }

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
  <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />

  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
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
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Shift and Schedule</h2>


          <!-- ito yung profile ng may login wag kalimutan lagyan ng session yung profile.php para madetect nya if may login or wala -->
<?php include '../profile.php'; ?>

        </div>
<!-- Second Header: Submodules -->


<?php 
include 'shiftnavbar.php'; ?>

<div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">
    <!-- <h2 class="text-2xl font-bold mb-6">Assign Shift Schedule</h2> -->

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

// -------------------------
// Employee Connect Link
// -------------------------
$discord_link = 'https://discord.com/oauth2/authorize?client_id=' . $client_id
              . '&redirect_uri=' . urlencode($redirect_uri)
              . '&response_type=code'
              . '&scope=' . $scope
              . '&permissions=' . $permissions
              . '&state=' . urlencode($employee_id);

// -------------------------
// Direct Bot Invite Link
// -------------------------
$bot_invite_link = 'https://discord.com/oauth2/authorize?client_id=' . $client_id
                 . '&scope=bot%20applications.commands'
                 . '&permissions=' . $permissions;

// -------------------------
// Output Links
// -------------------------
// echo "🔗 Employee Connect Link (with slash commands):\n$discord_link\n\n";
// echo "🤖 Direct Bot Invite Link (with slash commands):\n$bot_invite_link\n";

?>


<?php if ($connected): ?>
    <!-- Connected button (styled, but disabled for clicks) -->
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



<script>
  // Disable button if already connected
  let isConnected = <?= $connected ? 'true' : 'false' ?>;
  if (isConnected) {
      let btn = document.getElementById('discordButton');
      btn.setAttribute("disabled", "true"); // works with Tailwind disabled: classes
  }
</script>


<?php
// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, ['Admin', 'Manager'])): 
?>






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
</style>

<?php
  // --- INITIAL DASHBOARD METRICS (for first page load) ---
  $today = date("Y-m-d");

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

  $withShiftThisWeek = 0;
  $noShiftThisWeek   = 0;

  if (!empty($days)) {
      $dayStart = $days[0];
      $dayEnd   = end($days);

      $weekRes = $shiftConn->query("
        SELECT DISTINCT employee_id 
        FROM employee_schedules 
        WHERE work_date BETWEEN '$dayStart' AND '$dayEnd'
      ");
      $scheduledEmployeesWeek = [];
      while ($row = $weekRes->fetch_assoc()) {
          $scheduledEmployeesWeek[] = $row['employee_id'];
      }

      $withShiftThisWeek = count($scheduledEmployeesWeek);
      $noShiftThisWeek   = max(0, $empCount - $withShiftThisWeek);
  }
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


<script>
document.addEventListener("DOMContentLoaded", function () {
  lucide.createIcons();
});

async function refreshDashboardStats() {
  try {
    const res = await fetch(window.location.pathname + '?action=get_stats');
    const data = await res.json();

    document.getElementById('empCount').textContent = data.empCount;
    document.getElementById('totalSchedToday').textContent = data.totalSchedToday;
    document.getElementById('noShiftToday').textContent = data.noShiftToday;
    document.getElementById('withShiftThisWeek').textContent = data.withShiftThisWeek;
    document.getElementById('noShiftThisWeek').textContent = data.noShiftThisWeek;
  } catch (err) {
    console.error("Error fetching dashboard stats:", err);
  }
}

// Refresh every 5 seconds
setInterval(refreshDashboardStats, 5000);
refreshDashboardStats();
</script>



<?php

// User info from session
$user_role = $_SESSION['roles'] ?? 'Employee';
$user_department_id = $_SESSION['department_id'] ?? '';
$user_department_name = $_SESSION['department_name'] ?? '';


// DB Connections
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;
include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn;

// Filters from GET
$selected_department = $_GET['department'] ?? ($user_role == 'Manager' ? $user_department_id : '');
$selected_role = $_GET['role'] ?? '';
$week_start_input = $_GET['week_start'] ?? date('Y-m-d', strtotime('monday this week'));

// Departments
$departments = $empConn->query("SELECT department_id, name FROM departments ORDER BY name");

// Positions based on role & department
$roles = [];
$dept_for_positions = $user_role == 'Manager' ? $user_department_id : $selected_department;

if ($dept_for_positions) {
    $roles = $empConn->query("
        SELECT DISTINCT p.position_id, p.title
        FROM positions p
        INNER JOIN employees e 
            ON e.position_id = p.position_id
        WHERE e.department_id = '{$dept_for_positions}'
        ORDER BY p.title
    ");



}

// Employees filtered by department + position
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
// Existing schedules

// ✅ Get schedule data from DB
$schedules = [];
$result = $shiftConn->query("
    SELECT employee_id, work_date, shift_id
    FROM employee_schedules
    WHERE work_date BETWEEN '$week_start' AND '$week_end'
");
while ($row = $result->fetch_assoc()) {
    $schedules[$row['employee_id']][$row['work_date']] = $row['shift_id'];
}

// ✅ Get notes data from the same table
$notes = [];
$resultNotes = $shiftConn->query("
    SELECT employee_id, work_date, notes
    FROM employee_schedules
    WHERE work_date BETWEEN '$week_start' AND '$week_end'
");
while ($row = $resultNotes->fetch_assoc()) {
    $notes[$row['employee_id']][$row['work_date']] = $row['notes'];
}

?>

<h2 class="text-2xl font-bold mt-12 mb-4">Role-Based Shift Scheduling</h2>

<form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end mb-6">

  <!-- Department -->
  <div>
    <label class="block text-sm font-medium text-gray-700 mb-1">Department</label>
    <select name="department"
            class="w-full p-2 border rounded-lg focus:ring-2 focus:ring-blue-500"
            <?= $user_role == 'Manager' ? 'disabled' : '' ?>
            onchange="this.form.submit()">
      <option value="">--Select Department--</option>
      <?php while ($d = $departments->fetch_assoc()): 
        $selected = ($user_role == 'Manager') ? ($d['department_id'] == $user_department_id) : ($selected_department == $d['department_id']);
      ?>
        <option value="<?= $d['department_id'] ?>" <?= $selected ? 'selected' : '' ?>>
          <?= htmlspecialchars($d['name']) ?>
        </option>
      <?php endwhile; ?>
    </select>
    <?php if ($user_role == 'Manager'): ?>
      <input type="hidden" name="department" value="<?= $user_department_id ?>">
    <?php endif; ?>
  </div>

  <!-- Position -->
  <div>
    <label class="block text-sm font-medium text-gray-700 mb-1">Position</label>
    <select name="role"
            class="w-full p-2 border rounded-lg focus:ring-2 focus:ring-blue-500"
            onchange="this.form.submit()">
      <option value="">--Select Position--</option>
      <?php if ($roles->num_rows > 0):
          while ($r = $roles->fetch_assoc()): ?>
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
    <input type="date" name="week_start" 
           value="<?= htmlspecialchars($week_start) ?>"
           class="w-full p-2 border rounded-lg focus:ring-2 focus:ring-blue-500"
           onchange="this.form.submit()">
  </div>

  <!-- PDF Report -->
  <?php if ($selected_role && isset($employees) && $employees->num_rows > 0): ?>
  <div>
    <button type="submit" formaction="pdfreport.php"
            class="w-full px-4 py-2 bg-green-600 text-white rounded-lg shadow hover:bg-green-700 transition">
      View PDF Report
    </button>
  </div>
  <?php endif; ?>

</form>


<?php
// Step: Fetch approved leaves for selected days (from $shiftConn)
$leaves = [];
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
?>

<!-- Zoom Button -->
<?php if($selected_role && $employees->num_rows>0): ?>
<div class="flex justify-between items-center mb-2">
  <h2 class="font-semibold text-lg">Schedule</h2>

  <!-- Button with Zoomable SVG + Tooltip -->
  <button onclick="openZoom()" class="bg-blue-500 hover:bg-blue-600 text-white p-2 rounded flex items-center justify-center">
    
    <!-- Zoomable SVG with tooltip -->
    <div class="relative group">
      <svg id="zoom" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" class="w-6 h-6 cursor-pointer">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
              d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path>
      </svg>

      <!-- Tooltip -->
      <span class="absolute bottom-full mb-2 left-1/2 -translate-x-1/2 w-max bg-gray-700 text-white text-xs rounded px-2 py-1 opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none">
        Toggle Fullscreen
      </span>
    </div>

  </button>
</div>
<!-- Zoom Modal -->
<div id="zoomModal" 
     class="fixed inset-0 bg-white z-50 hidden overflow-auto p-2 sm:p-4">

  <div class="flex flex-col gap-3 sm:gap-4">

    <!-- Header -->
    <div class="flex justify-between items-center 
                mb-2 sm:mb-4 
                sticky top-0 bg-white py-2 border-b">
      <h2 class="font-semibold text-base sm:text-xl">
        Zoomed Schedule
      </h2>

      <button onclick="closeZoom()" 
        class="bg-red-500 text-white 
               px-2 py-1 sm:px-3 sm:py-1 
               rounded text-xs sm:text-base 
               hover:bg-red-600">
        Close
      </button>
    </div>

    <!-- Schedule table content will go here -->
  </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
  let scheduleTable = document.getElementById('scheduleTable');
  let zoomModal = document.getElementById('zoomModal');
  let originalParent = scheduleTable.parentNode;

  window.openZoom = function () {
    zoomModal.appendChild(scheduleTable);
    zoomModal.classList.remove('hidden');
  }

  window.closeZoom = function () {
    originalParent.appendChild(scheduleTable);
    zoomModal.classList.add('hidden');
  }
});
</script>


<!-- Schedule Table -->
<div class=" bg-white shadow rounded-lg overflow-x-auto overflow-y-hidden p-2">
<table id="scheduleTable" class="table-fixed w-full border-collapse text-sm whitespace-nowrap min-w-[700px]">

    <thead>
      <tr class="bg-gray-100">
        <th class="px-2 py-2 text-left font-semibold w-32">Employee</th>
        <?php foreach($days as $day): ?>
          <th class="px-1 py-2 text-center font-semibold w-[12%]">
            <div class="text-xs sm:text-sm">
              <?= date('D', strtotime($day)) ?><br>
              <span class="text-[10px] text-gray-500"><?= date('m/d', strtotime($day)) ?></span>
            </div>
          </th>
        <?php endforeach; ?>
      </tr>
    </thead>
    <tbody class="divide-y">
      <?php while($emp=$employees->fetch_assoc()): ?>
        <tr>
          <td class="px-2 py-1 font-medium text-xs sm:text-sm whitespace-nowrap"><?= htmlspecialchars($emp['fullname']) ?></td>
          <?php foreach($days as $day): 
            $shift_id = $schedules[$emp['employee_id']][$day] ?? '';
            $note_text = $notes[$emp['employee_id']][$day] ?? '';
            $isLeave = isset($leaves[$emp['employee_id']][$day]);
          ?>
          <td class="px-1 py-1 text-center align-middle">
            <div class="flex flex-col items-center gap-1">
              <select data-employee="<?= $emp['employee_id'] ?>" data-date="<?= $day ?>" onchange="saveShift(this)"
                class="w-full text-[10px] sm:text-xs p-1 border rounded focus:ring-1 focus:ring-blue-500"
                <?= $isLeave ? 'disabled' : '' ?>>
                <?php if ($isLeave): ?>
                  <option value="" selected>On Leave</option>
                <?php else: ?>
                  <option value="" <?= $shift_id==''?'selected':'' ?>>Off</option>
                  <?php foreach($shiftsArray as $s): ?>
                    <option value="<?= $s['shift_id'] ?>" <?= $shift_id==$s['shift_id']?'selected':'' ?>>
                      <?= $s['shift_code'] ?> (<?= substr($s['start_time'],0,5) ?>-<?= substr($s['end_time'],0,5) ?>)
                    </option>
                  <?php endforeach; ?>
                <?php endif; ?>
              </select>
              <button type="button" class="text-blue-500 hover:text-blue-700 text-lg sm:text-base"
                onclick="openNoteModal('<?= $emp['employee_id'] ?>','<?= $day ?>','<?= htmlspecialchars($note_text,ENT_QUOTES) ?>')">
                📝
              </button>
            </div>
          </td>
          <?php endforeach; ?>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>
</div>

<?php elseif($selected_role): ?>
<p class="text-gray-600 italic">No employees found for this role.</p>
<?php endif; ?>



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

<script>
let currentEmployee = null;
let currentDate = null;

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
        if(data.status==="success") select.style.backgroundColor="#d4edda";
        else select.style.backgroundColor="#f8d7da";
        setTimeout(()=>select.style.backgroundColor='',1000);
    })
    .catch(err=>{
        select.style.backgroundColor="#f8d7da";
        setTimeout(()=>select.style.backgroundColor='',1000);
        alert("Error saving schedule");
    });
}

// Note modal
function openNoteModal(employeeId, workDate, text){
    currentEmployee = employeeId;
    currentDate = workDate;
    document.getElementById('noteText').value = text;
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
    .then(res => res.json())   // parse JSON instead of text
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

        // ⏳ Remove message after 2s, then close modal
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

</script>

        <?php 
else: 
  
endif; 
?>

<?php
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
?>

<?php if($employee): ?>
<div class="bg-white shadow rounded-lg p-4">

    <!-- Calendar Navigation -->
    <div class="flex justify-between items-center mb-4">
        <a href="?month=<?= date('m', strtotime($prevMonth)) ?>&year=<?= date('Y', strtotime($prevMonth)) ?>" class="px-3 py-1 bg-gray-200 rounded hover:bg-gray-300">&larr; Previous</a>
        <h2 class="text-xl font-semibold"><?= date('F Y', strtotime($month_start)) ?></h2>
        <a href="?month=<?= date('m', strtotime($nextMonth)) ?>&year=<?= date('Y', strtotime($nextMonth)) ?>" class="px-3 py-1 bg-gray-200 rounded hover:bg-gray-300">Next &rarr;</a>
    </div>

    <!-- Weekday headers -->
    <div class="grid grid-cols-7 text-center font-semibold text-gray-700 border-b pb-2">
        <?php foreach(['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $wd): ?>
            <div><?= $wd ?></div>
        <?php endforeach; ?>
    </div>

    <!-- Calendar grid -->
    <div class="grid grid-cols-7 gap-2 mt-2">
        <?php
        $firstDayWeek = date('w', strtotime($month_start));
        for($i=0;$i<$firstDayWeek;$i++){
            echo '<div class="border rounded-lg p-2 bg-gray-50 min-h-[80px]"></div>';
        }

        foreach($days as $day):
            $shift_id = $schedules[$employee['employee_id']][$day] ?? '';
            $note_text = $notes[$employee['employee_id']][$day] ?? '';
            $isLeave = isset($leaves[$employee['employee_id']][$day]);

            if($isLeave){
                $shiftCode = 'Leave';
                $shiftTime = '';
                $shiftColor = 'red-400';
            } elseif($shift_id){
                $shiftCode = strtoupper($shiftsArray[$shift_id]['shift_code']);
                $shiftTime = $shiftsArray[$shift_id]['start_time'].' - '.$shiftsArray[$shift_id]['end_time'];
                $shiftColor = $shiftColors[$shiftCode] ?? 'gray-300';
            } else {
                $shiftCode = 'Off';
                $shiftTime = '';
                $shiftColor = $shiftColors['Off'];
            }

            $isWeekend = in_array(date('N', strtotime($day)), [6,7]);
        ?>
        <div class="border rounded-lg p-2 flex flex-col items-center justify-between min-h-[80px] <?= $isWeekend?'bg-gray-50':'' ?>">
            <div class="text-xs text-gray-500 mb-1"><?= date('d', strtotime($day)) ?></div>
            <div class="text-sm font-medium text-white px-2 py-1 rounded w-full text-center <?= "bg-$shiftColor" ?>">
                <div><?= $shiftCode ?></div>
                <?php if($shiftTime): ?>
                <div class="text-xs mt-1"><?= $shiftTime ?></div>
                <?php endif; ?>
            </div>
            <?php if($note_text): ?>
            <button type="button" class="mt-1 text-blue-500 hover:text-blue-700 text-lg"
                onclick="openNoteModal('<?= $employee['employee_id'] ?>','<?= $day ?>','<?= htmlspecialchars($note_text,ENT_QUOTES) ?>')">
                📝
            </button>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>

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
    </div>
</div>

<!-- Note Modal -->
<div id="noteModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50">
    <div class="bg-white rounded-lg p-4 w-11/12 max-w-md">
        <h2 class="text-lg font-semibold mb-2">Shift Note</h2>
        <p id="noteContent" class="text-gray-700 whitespace-pre-wrap"></p>
        <button onclick="closeNoteModal()" class="mt-4 px-3 py-1 bg-blue-500 text-white rounded hover:bg-blue-600">Close</button>
    </div>
</div>

<script>
function openNoteModal(employeeId, date, note) {
    const modal = document.getElementById('noteModal');
    const content = document.getElementById('noteContent');
    content.textContent = note || 'No notes for this shift.';
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}
function closeNoteModal() {
    const modal = document.getElementById('noteModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}
</script>

<?php else: ?>
<p class="text-gray-600 italic">No schedule found for you.</p>
<?php endif; ?>
<?php
endif;
?>


</body>
</html>


