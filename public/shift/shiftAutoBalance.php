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
$bot_token = getenv('DISCORD_BOT_TOKEN'); // optional: without it, employees get the bell notification only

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

// --- Auto-balance: a real rotation, checked by the HR3 schedule rules (app/Support/hr3_time.php) ---
//   * every employee gets one rest day a week, staggered so each day keeps about the same number of people;
//   * each week everyone moves forward one shift (morning -> afternoon -> night), so the chosen shifts get
//     an even share of the people and nobody changes shift in the middle of a week;
//   * a day that would leave less than min_rest_hours of rest becomes a rest day instead;
//   * approved leave, days with a clock-in, approved payroll and (unless "replace" is ticked) days that are
//     already scheduled are left as they are. Demo and inactive shifts are not offered.
require_once __DIR__ . '/../../app/Support/hr3_time.php';
require_once __DIR__ . '/../../app/Support/form_token.php';
$activeShifts = hr_all("SELECT * FROM shifts WHERE is_active = 1 AND shift_code NOT LIKE 'DEMO%' ORDER BY is_overnight, start_time");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $department_id = $_POST['department_id'] ?? '';
    $position_id   = $_POST['position_id'] ?? '';
    $start_date    = $_POST['start_date'] ?? '';
    $duration_days = max(0, min(31, intval($_POST['duration_days'] ?? 0)));
    $replace       = !empty($_POST['replace_existing']);
    $chosen        = array_values(array_filter($activeShifts, static fn ($sh) => in_array($sh['shift_id'], (array) ($_POST['shift_ids'] ?? []), true)));

    // --- Enforce Manager role department restriction ---
    if ($roles === 'Manager' || hr_scope('schedule.manage') === 'department') {
        $department_id = $user_department_id; // Managers can only assign in their own department
    }

    if (!hr3_form_token_valid()) {
        $message = "This form expired. Refresh the page and try again.";
        $messageType = "error";
    } elseif (!in_array(hr_scope('schedule.manage'), ['department', 'all'], true)) {
        $message = "You do not manage schedules.";
        $messageType = "error";
    } elseif (!$department_id || !$position_id || !$start_date || !$duration_days || !$chosen) {
        $message = "Please choose the department, position, start date, number of days and at least one shift.";
        $messageType = "error";
    } elseif ($start_date < date('Y-m-d')) {
        $message = "Auto-balance plans from today forward. Past schedules are corrected by HR one day at a time.";
        $messageType = "error";
    } else {
        $employees = hr_all("SELECT employee_id, first_name, last_name FROM employees WHERE department_id = ? AND position_id = ? AND status = 1 ORDER BY first_name, last_name",
            [$department_id, $position_id]);

        if (empty($employees)) {
            $message = "No employees found for this department and position.";
            $messageType = "error";
        } else {
            $k = count($chosen);
            $firstMonday = strtotime('monday this week', strtotime($start_date));
            $counts = ['shift' => 0, 'rest' => 0, 'kept' => 0, 'skipped' => 0];
            $reasons = [];
            $employeeShifts = []; // employee_id => array of assigned shifts (Discord message)

            foreach ($employees as $index => $emp) {
                $emp_id = $emp['employee_id'];
                $restWeekday = ($index % 7) + 1; // 1 = Monday ... 7 = Sunday, staggered
                $existing = hr3_schedule_rows($emp_id, $start_date, date('Y-m-d', strtotime("$start_date +" . ($duration_days - 1) . ' days')));
                for ($i = 0; $i < $duration_days; $i++) {
                    $date = date('Y-m-d', strtotime("$start_date +$i days"));
                    if (!$replace && hr3_day_kind($existing[$date] ?? null) !== 'none') {
                        $counts['kept']++;
                        continue;
                    }
                    $week = intdiv((int) ((strtotime($date) - $firstMonday) / 86400), 7);
                    $shift = $chosen[($index + $week) % $k];
                    $value = (int) date('N', strtotime($date)) === $restWeekday ? 'rest' : $shift['shift_id'];
                    $saved = hr3_schedule_save($emp_id, $date, $value);
                    if (!$saved['saved'] && $value !== 'rest') {
                        // Too little rest after the previous shift (a change of shift at the week boundary): rest day instead.
                        $restError = (bool) array_filter($saved['errors'], static fn ($e) => strpos($e, 'of rest') !== false);
                        $saved = $restError ? hr3_schedule_save($emp_id, $date, 'rest') : $saved;
                        $value = 'rest';
                    }
                    if (!$saved['saved']) {
                        $counts['skipped']++;
                        $reasons[$saved['errors'][0] ?? 'Skipped'] = true;
                        continue;
                    }
                    hr3_schedule_changed($emp_id, $date); // one message per employee and week
                    if ($value === 'rest') {
                        $counts['rest']++;
                        continue;
                    }
                    $counts['shift']++;
                    $employeeShifts[$emp_id][] = ['date' => $date, 'shift_code' => $shift['shift_code'], 'shift_name' => $shift['name'],
                        'start_time' => $shift['start_time'], 'end_time' => $shift['end_time']];
                }
            }

            // --- Send one Discord DM per employee (optional) ---
            foreach ($bot_token ? $employeeShifts : [] as $emp_id => $shiftsAssigned) {
                $discord_stmt = $shiftConn->prepare("SELECT discord_id FROM employee_discord WHERE employee_id=?");
                $discord_stmt->bind_param("s", $emp_id);
                $discord_stmt->execute();
                $discord_data = $discord_stmt->get_result()->fetch_assoc();
                $discord_stmt->close();

                $discord_id = $discord_data['discord_id'] ?? null;
                if ($discord_id) {
                    $msg = "✅ Your shifts have been assigned for the upcoming period:\n";
                    foreach ($shiftsAssigned as $sa) {
                        $msg .= "{$sa['date']}: ⏰ {$sa['shift_code']} - {$sa['shift_name']} ({$sa['start_time']} - {$sa['end_time']})\n";
                    }
                    sendDiscordDM($bot_token, $discord_id, $msg);
                }
            }

            hr3_audit('shift.autobalance', ['description' => "Auto-balanced $duration_days day(s) from $start_date", 'details' => ['department_id' => $department_id, 'position_id' => $position_id] + $counts]);
            $message = "Auto-balance done from $start_date for $duration_days days: {$counts['shift']} shift(s), {$counts['rest']} rest day(s)"
                . ($counts['kept'] ? ", {$counts['kept']} day(s) already scheduled kept" : '')
                . ($counts['skipped'] ? ", {$counts['skipped']} skipped (" . implode(' ', array_keys($reasons)) . ')' : '') . '.';
            $messageType = $counts['skipped'] && !$counts['shift'] ? 'error' : 'success';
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
                    <?= hr3_form_token_field() ?>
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
    <fieldset class="mt-4">
        <legend class="font-medium mb-1">Shifts to rotate through</legend>
        <?php $picked = (array) ($_POST['shift_ids'] ?? array_column($activeShifts, 'shift_id')); ?>
        <?php foreach ($activeShifts as $sh): ?>
            <label class="mr-4 inline-flex items-center gap-1">
                <input type="checkbox" name="shift_ids[]" value="<?= htmlspecialchars($sh['shift_id']) ?>"<?= in_array($sh['shift_id'], $picked, true) ? ' checked' : '' ?>>
                <?= htmlspecialchars($sh['shift_code'] . ' ' . $sh['name'] . ' (' . substr($sh['start_time'], 0, 5) . '–' . substr($sh['end_time'], 0, 5) . ')') ?>
            </label>
        <?php endforeach; ?>
    </fieldset>
    <label class="mt-2 inline-flex items-center gap-2">
        <input type="checkbox" name="replace_existing" value="1"<?= !empty($_POST['replace_existing']) ? ' checked' : '' ?>>
        Replace days that are already scheduled (approved leave and days with a clock-in are never changed)
    </label>
    <p class="text-sm text-gray-600 mt-2">Everyone gets one rest day a week (staggered), the same shift for the whole week, and moves to the next shift each week. A day with less than 8 hours of rest after the last shift becomes a rest day.</p>
       <button type="submit" class="ui-button ui-button-primary mt-4">Auto Balance Shifts</button>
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
