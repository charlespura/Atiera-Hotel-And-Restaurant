<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Database Connections ---
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
$shiftConn = $conn;

// --- .env loader ---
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
loadEnv(__DIR__ . '/../../../.env');
$bot_token = getenv('DISCORD_BOT_TOKEN');
if (!$bot_token) die("Discord bot token missing in .env");

// --- Discord DM function ---
function sendDiscordDM($bot_token, $discord_id, $message) {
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
    $res = curl_exec($ch);
    curl_close($ch);

    $res_data = json_decode($res, true);
    $channel_id = $res_data['id'] ?? null;

    if ($channel_id) {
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
        curl_exec($ch);
        curl_close($ch);
    }
}

// --- Session info ---
$roles = $_SESSION['roles'] ?? 'Employee';
$user_department_id = $_SESSION['department_id'] ?? '';

$message = '';
$messageType = '';

// --- Handle form submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $department_id = $_POST['department_id'] ?? '';
    $position_id   = $_POST['position_id'] ?? '';
    $start_date    = $_POST['start_date'] ?? '';
    $duration_days = intval($_POST['duration_days'] ?? 0);

    // --- Enforce Manager role department restriction ---
    if ($roles === 'Manager') {
        $department_id = $user_department_id; // Managers can only assign in their own department
    }

    if (!$department_id || !$position_id || !$start_date || !$duration_days) {
        $message = "Please fill in all required fields.";
        $messageType = "error";
    } else {

        // --- Fetch employees ---
        $empStmt = $empConn->prepare("
            SELECT employee_id, first_name, last_name 
            FROM employees 
            WHERE department_id=? AND position_id=? AND status=1
        ");
        $empStmt->bind_param("ss", $department_id, $position_id);
        $empStmt->execute();
        $employees = $empStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $empStmt->close();

        if (empty($employees)) {
            $message = "No employees found for this department and position.";
            $messageType = "error";
        } else {

            // --- Fetch shifts ---
            $shiftsResult = $shiftConn->query("SELECT * FROM shifts ORDER BY is_overnight ASC");
            $shifts = [];
            while ($row = $shiftsResult->fetch_assoc()) $shifts[] = $row;

            // --- Function to insert or update schedule ---
            function insertOrUpdateSchedule($conn, $employee_id, $shift_id, $work_date) {
                $stmt = $conn->prepare("
                    INSERT INTO employee_schedules (employee_id, shift_id, work_date, status, created_at, updated_at)
                    VALUES (?, ?, ?, 'scheduled', NOW(), NOW())
                    ON DUPLICATE KEY UPDATE shift_id=VALUES(shift_id), updated_at=NOW()
                ");
                $stmt->bind_param("sss", $employee_id, $shift_id, $work_date);
                $stmt->execute();
                if ($stmt->error) error_log("Schedule insert/update error for $employee_id: " . $stmt->error);
                else hr3_schedule_changed($employee_id, $work_date); // one message per employee and week
                $stmt->close();
            }

            $previousShifts = [];
            $totalAssignments = 0;
            $employeeShifts = []; // employee_id => array of assigned shifts

            // --- Auto-balance shifts ---
            for ($i = 0; $i < $duration_days; $i++) {
                $date = date('Y-m-d', strtotime("$start_date +$i days"));
                $shuffledEmployees = $employees;
                shuffle($shuffledEmployees);

                foreach ($shuffledEmployees as $emp) {
                    $emp_id = $emp['employee_id'];

                    // Avoid consecutive overnight shifts
                    $availableShifts = $shifts;
                    if (isset($previousShifts[$emp_id]) && !empty($previousShifts[$emp_id]['is_overnight'])) {
                        $availableShifts = array_filter($shifts, fn($s) => $s['is_overnight'] == 0);
                        if (empty($availableShifts)) $availableShifts = $shifts;
                    }

                    $shiftToAssign = array_values($availableShifts)[array_rand($availableShifts)];

                    insertOrUpdateSchedule($shiftConn, $emp_id, $shiftToAssign['shift_id'], $date);
                    $previousShifts[$emp_id] = $shiftToAssign;
                    $totalAssignments++;

                    // Collect shifts for Discord message
                    $employeeShifts[$emp_id][] = [
                        'date' => $date,
                        'shift_code' => $shiftToAssign['shift_code'],
                        'shift_name' => $shiftToAssign['name'],
                        'start_time' => $shiftToAssign['start_time'],
                        'end_time' => $shiftToAssign['end_time']
                    ];
                }
            }

            // --- Send one Discord DM per employee ---
            foreach ($employeeShifts as $emp_id => $shiftsAssigned) {
                $discord_stmt = $shiftConn->prepare("SELECT discord_id FROM employee_discord WHERE employee_id=?");
                $discord_stmt->bind_param("s", $emp_id);
                $discord_stmt->execute();
                $discord_data = $discord_stmt->get_result()->fetch_assoc();
                $discord_stmt->close();

                $discord_id = $discord_data['discord_id'] ?? null;
                if ($discord_id) {
                    $msg = "✅ Your shifts have been assigned for the upcoming period:\n";
                    foreach ($shiftsAssigned as $s) {
                        $msg .= "{$s['date']}: ⏰ {$s['shift_code']} - {$s['shift_name']} ({$s['start_time']} - {$s['end_time']})\n";
                    }
                    sendDiscordDM($bot_token, $discord_id, $msg);
                }
            }

            $message = "Shifts auto-balanced successfully for $totalAssignments assignments from $start_date for $duration_days days.";
            $messageType = 'success';
        }
    }
}

// --- Fetch departments and positions ---
if ($roles === 'Manager') {
    // Managers see only their department
    $departments = $empConn->query("
        SELECT * FROM departments WHERE department_id='" . $empConn->real_escape_string($user_department_id) . "'
    ")->fetch_all(MYSQLI_ASSOC);
} else {
    // Admin sees all departments
    $departments = $empConn->query("SELECT * FROM departments")->fetch_all(MYSQLI_ASSOC);
}
$positions = $empConn->query("SELECT * FROM positions")->fetch_all(MYSQLI_ASSOC);
?>




<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Shift and Schedule | Auto Balance</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden">

<div class="flex h-full">
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
        <main class="p-6 space-y-4">
            <div class="flex items-center justify-between border-b">
                <h2 class="text-xl font-semibold text-gray-800 mt-4">Shift and Schedule | Auto Balance</h2>
                <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
            </div>

            <?php include __DIR__ . '/shiftnavbar.php'; ?>

            <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">

                <!-- Feedback Message -->
                <?php if ($message): ?>
                <div class="mb-4 px-4 py-3 rounded-lg text-white <?= $messageType === 'success' ? 'bg-green-500' : 'bg-red-500' ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
                <?php endif; ?>

                <h2 class="text-2xl font-bold mb-6">Shift Auto Balance</h2>

                <form method="POST" class="space-y-4">
                <?php
// User info from session
$user_role = $_SESSION['roles'] ?? 'Employee';
$user_department_id = $_SESSION['department_id'] ?? '';
$user_department_name = $_SESSION['department_name'] ?? '';

// Selected department (from form POST or default for Manager)
$selected_department = $_POST['department_id'] ?? ($user_role == 'Manager' ? $user_department_id : '');
?>
<?php
$selected_department = $_POST['department_id'] ?? ($_SESSION['department_id'] ?? '');
$user_role = $_SESSION['roles'] ?? 'Employee';

if ($user_role === 'Manager') {
    // Managers can only see their own department
    $selected_department = $_SESSION['department_id'];
}

// Fetch positions for the selected department only
if ($selected_department) {
    $stmt = $empConn->prepare("
        SELECT DISTINCT p.position_id, p.title
        FROM positions p
        INNER JOIN employees e ON e.position_id = p.position_id
        WHERE e.department_id = ?
        ORDER BY p.title
    ");
    $stmt->bind_param("s", $selected_department);
    $stmt->execute();
    $positions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    // No department selected, show empty list or all positions if Admin
    if ($user_role === 'Admin') {
        $positions = $empConn->query("SELECT * FROM positions ORDER BY title")->fetch_all(MYSQLI_ASSOC);
    } else {
        $positions = [];
    }
}
?>
<!-- Replace the entire auto-balance form section with this -->

<div>
    <label class="block text-sm font-medium text-gray-700 mb-1">Department</label>
    <select id="department" name="department_id"
            class="w-full p-2 border rounded-lg focus:ring-2 focus:ring-blue-500"
            <?= $user_role == 'Manager' ? 'disabled' : '' ?>
            onchange="loadPositions(this.value)">
        <option value="">--Select Department--</option>
        <?php foreach ($departments as $dept): 
            $selected = ($dept['department_id'] == ($selected_department ?? ''));
        ?>
            <option value="<?= $dept['department_id'] ?>" <?= $selected ? 'selected' : '' ?>>
                <?= htmlspecialchars($dept['name']) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <?php if ($user_role == 'Manager'): ?>
        <input type="hidden" name="department_id" value="<?= $user_department_id ?>">
    <?php endif; ?>
</div>

<div>
    <label class="block mb-2 font-semibold">Position</label>
    <select name="position_id" id="position" 
            class="border p-2 w-full"
            onchange="fetchEmployees()">
        <option value="">--Select Position--</option>
        <?php 
        // Reset positions array for the selected department
        $selected_department = $_POST['department_id'] ?? ($_SESSION['department_id'] ?? '');
        $positions = [];
        
        if ($selected_department) {
            $stmt = $empConn->prepare("
                SELECT DISTINCT p.position_id, p.title
                FROM positions p
                INNER JOIN employees e ON e.position_id = p.position_id
                WHERE e.department_id = ?
                ORDER BY p.title
            ");
            $stmt->bind_param("s", $selected_department);
            $stmt->execute();
            $positions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            
            foreach($positions as $pos): 
                $selected = ($pos['position_id'] == ($_POST['position_id'] ?? ''));
        ?>
            <option value="<?= $pos['position_id'] ?>" <?= $selected ? 'selected' : '' ?>>
                <?= htmlspecialchars($pos['title']) ?>
            </option>
        <?php 
            endforeach;
        } 
        ?>
    </select>
</div>

<div>
    <label class="block mb-2 font-semibold">Employees in Selection</label>
    <ul id="employeeList" class="border p-2 h-32 overflow-auto bg-gray-50">
        <?php
        // Load employees if both department and position are selected
        if (!empty($_POST['department_id']) && !empty($_POST['position_id'])) {
            $empStmt = $empConn->prepare("
                SELECT employee_id, first_name, last_name 
                FROM employees 
                WHERE department_id=? AND position_id=? AND status=1
                ORDER BY first_name
            ");
            $empStmt->bind_param("ss", $_POST['department_id'], $_POST['position_id']);
            $empStmt->execute();
            $employeesList = $empStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $empStmt->close();
            
            if (empty($employeesList)) {
                echo '<li class="text-gray-500">No employees found</li>';
            } else {
                foreach ($employeesList as $emp) {
                    echo '<li>' . htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']) . '</li>';
                }
            }
        }
        ?>
    </ul>
</div>

<div>
    <label class="block mb-2 font-semibold">Start Date</label>
    <input type="date" name="start_date" class="border p-2 w-full" 
           value="<?= htmlspecialchars($_POST['start_date'] ?? '') ?>" required>
</div>

<div>
    <label class="block mb-2 font-semibold">Duration</label>
    <select name="duration_days" class="border p-2 w-full">
        <option value="7" <?= ($_POST['duration_days'] ?? '') == '7' ? 'selected' : '' ?>>1 Week</option>
        <option value="14" <?= ($_POST['duration_days'] ?? '') == '14' ? 'selected' : '' ?>>2 Weeks</option>
        <option value="21" <?= ($_POST['duration_days'] ?? '') == '21' ? 'selected' : '' ?>>3 Weeks</option>
        <option value="30" <?= ($_POST['duration_days'] ?? '') == '30' ? 'selected' : '' ?>>1 Month</option>
    </select>
       <button type="submit" class="bg-blue-500 text-white p-3 rounded-lg mt-4">Auto Balance Shifts</button>
</div>

<script>
// JavaScript for dynamic loading
document.addEventListener("DOMContentLoaded", function() {
    // Load positions when department changes
    window.loadPositions = function(departmentId) {
        const posSelect = document.getElementById("position");
        
        if (!departmentId) {
            posSelect.innerHTML = '<option value="">--Select Position--</option>';
            document.getElementById("employeeList").innerHTML = '';
            return;
        }
        
        // Fetch positions via AJAX
        fetch(`getPositions.php?department_id=${departmentId}`)
            .then(res => res.json())
            .then(data => {
                let options = '<option value="">--Select Position--</option>';
                if (data.length === 0) {
                    options += '<option value="" disabled>No positions available</option>';
                } else {
                    data.forEach(pos => {
                        options += `<option value="${pos.position_id}">${pos.title}</option>`;
                    });
                }
                posSelect.innerHTML = options;
            })
            .catch(err => console.error('Error loading positions:', err));
    };

    // Fetch employees when position changes
    window.fetchEmployees = function() {
        const dept = document.getElementById("department").value;
        const pos = document.getElementById("position").value;
        const empList = document.getElementById("employeeList");
        
        if (dept && pos) {
            fetch(`getEmployees.php?department_id=${dept}&position_id=${pos}`)
                .then(res => res.json())
                .then(data => {
                    empList.innerHTML = "";
                    if (data.length === 0) {
                        empList.innerHTML = "<li class='text-gray-500'>No employees found</li>";
                    } else {
                        data.forEach(emp => {
                            empList.innerHTML += `<li>${emp.first_name} ${emp.last_name}</li>`;
                        });
                    }
                })
                .catch(err => {
                    console.error('Error loading employees:', err);
                    empList.innerHTML = "<li class='text-red-500'>Error loading employees</li>";
                });
        } else {
            empList.innerHTML = "";
        }
    };

    // Auto-load employees if both department and position are already selected
    const dept = document.getElementById("department").value;
    const pos = document.getElementById("position").value;
    if (dept && pos) {
        fetchEmployees();
    }
});
</script>
</body>
</html>
