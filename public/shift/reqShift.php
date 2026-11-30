<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
?>

<?php
// Include DB connections
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn; // Employee DB
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn; // Shift DB
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$roles       = $_SESSION['roles'] ?? 'Employee';
$employeeId  = $_SESSION['employee_id'] ?? null;

// Get manager department
$userDeptId = null;
if ($roles === 'Manager' && $employeeId) {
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
$deptFilter = "";
if ($roles === 'Manager' && $userDeptId) {
    $deptFilter = " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."' ";
}

$selfFilter = "";
if ($roles === 'Employee' && $employeeId) {
    $selfFilter = " AND r.employee_id = '".$shiftConn->real_escape_string($employeeId)."' ";
}
$requestedId = isset($_GET['id']) ? $shiftConn->real_escape_string($_GET['id']) : '';
$requestFilter = $requestedId !== '' ? " AND r.request_id = '".$requestedId."' " : "";

// Shift request rules: app/Support/hr3_shift_requests.php (swap needs the co-worker first, change of rest day,
// extra shift; approve only pending requests of your department, never your own; cancel instead of delete).
require_once __DIR__ . '/../../app/Support/hr3_shift_requests.php';
require_once __DIR__ . '/../../app/Support/form_token.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = null;
    if (!hr3_form_token_valid()) {
        $result = ['ok' => false, 'message' => 'This form expired. Refresh the page and try again.'];
    } elseif (isset($_POST['submit_request'])) {
        $result = hr3sr_file([
            'employee_id' => in_array($roles, ['Admin', 'Manager'], true) ? (string) ($_POST['employee_id'] ?? $employeeId) : (string) $employeeId,
            'request_type' => (string) ($_POST['request_type'] ?? ''), 'request_date' => (string) ($_POST['request_date'] ?? ''),
            'other_date' => (string) ($_POST['other_date'] ?? ''), 'shift_id' => (string) ($_POST['shift_id'] ?? ''),
            'swap_employee_id' => (string) ($_POST['swap_employee_id'] ?? ''), 'notes' => (string) ($_POST['notes'] ?? ''),
        ]);
    } elseif (isset($_POST['approve_request']) || isset($_POST['reject_request'])) {
        $result = hr3sr_decide((string) ($_POST['request_id'] ?? ''), isset($_POST['approve_request']), (string) ($_POST['review_note'] ?? ''));
    } elseif (isset($_POST['peer_accept']) || isset($_POST['peer_decline'])) {
        $result = hr3sr_peer((string) ($_POST['request_id'] ?? ''), isset($_POST['peer_accept']));
    } elseif (isset($_POST['cancel_request']) || isset($_POST['delete_request'])) {
        // The old "delete" now cancels pending requests; decided ones stay for the record.
        $ids = (array) ($_POST['request_id'] ?? []);
        $done = 0;
        $last = '';
        foreach ($ids as $id) {
            $one = hr3sr_cancel((string) $id);
            $done += $one['ok'] ? 1 : 0;
            $last = $one['message'];
        }
        $result = ['ok' => $done > 0, 'message' => $done > 0 ? "$done request(s) cancelled." : ($last ?: 'Nothing was cancelled.')];
    }
    if ($result) {
        $_SESSION['flash_message'] = ($result['ok'] ? '✅ ' : '⚠️ ') . $result['message'];
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }
}

// Approved requests are applied when they are approved (reqshift_apply_to_schedule()), not on every page load.
// 2️⃣ Then fetch schedules to display
$schedulesResult = $shiftConn->query("
    SELECT * 
    FROM employee_schedules
    ORDER BY work_date, employee_id
");

// Build employee lookup from employee DB
$employeeLookup = [];
$empResult = $empConn->query("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS fullname FROM employees");
while ($emp = $empResult->fetch_assoc()) {
    $employeeLookup[$emp['employee_id']] = $emp['fullname'];
}

// Fetch requests based on role
if ($roles === 'Employee') {
    // For employees: only show their own requests
    $requests = $shiftConn->query("
        SELECT 
            r.request_id,
            r.employee_id,
            r.shift_id,
            r.request_date,
            r.other_date,
            r.swap_employee_id,
            r.peer_status,
            r.review_note,
            r.notes,
            r.created_at,
            rt.type_name AS request_type,
            rs.status_name AS status,
            s.shift_code,
            s.name AS shift_name,
            s.start_time,
            s.end_time
        FROM employee_shift_requests r
        LEFT JOIN shifts s ON r.shift_id = s.shift_id
        LEFT JOIN request_types rt ON r.request_type_id = rt.type_id
        LEFT JOIN request_statuses rs ON r.status_id = rs.status_id
        WHERE r.employee_id = '" . $shiftConn->real_escape_string($employeeId) . "'
           OR r.swap_employee_id = '" . $shiftConn->real_escape_string($employeeId) . "'
        ORDER BY r.created_at DESC
    ");
} else {
    // For Admin/Manager: show filtered requests
    $requests = $shiftConn->query("
        SELECT 
            r.request_id,
            r.employee_id,
            r.shift_id,
            r.request_date,
            r.other_date,
            r.swap_employee_id,
            r.peer_status,
            r.review_note,
            r.notes,
            r.created_at,
            rt.type_name AS request_type,
            rs.status_name AS status,
            s.shift_code,
            s.name AS shift_name,
            s.start_time,
            s.end_time
        FROM employee_shift_requests r
        LEFT JOIN shifts s ON r.shift_id = s.shift_id
        LEFT JOIN request_types rt ON r.request_type_id = rt.type_id
        LEFT JOIN request_statuses rs ON r.status_id = rs.status_id
        LEFT JOIN employees e ON e.employee_id = r.employee_id
        WHERE 1=1
            $deptFilter
            $requestFilter
        ORDER BY r.created_at DESC
    ");
}

// Fetch employees for dropdown (Admin/Manager only)
if (in_array($roles, ['Admin', 'Manager'])) {
    $empSql = "
        SELECT employee_id, CONCAT(first_name,' ',last_name) AS fullname
        FROM employees
        WHERE 1=1
    ";
    
    if ($roles === 'Manager' && $userDeptId) {
        $empSql .= " AND department_id = '".$empConn->real_escape_string($userDeptId)."'";
    }
    
    $empSql .= " ORDER BY first_name, last_name";
    $employees = $empConn->query($empSql);
}

// Fetch shifts for dropdown
$shifts = $shiftConn->query("
    SELECT shift_id, shift_code, name, start_time, end_time 
    FROM shifts 
    WHERE is_active = 1
    ORDER BY start_time
");

// Fetch request types
$requestTypes = $shiftConn->query("SELECT type_name FROM request_types WHERE is_active = 1 ORDER BY type_name");

// Request Stats for Admin/Manager
if (in_array($roles, ['Admin', 'Manager'])) {
    // Approved
    $approvedRes = $shiftConn->query("
        SELECT COUNT(*) AS total 
        FROM employee_shift_requests r
        LEFT JOIN request_statuses rs ON r.status_id = rs.status_id
        WHERE rs.status_name = 'approved'
    ");
    $approvedCount = $approvedRes->fetch_assoc()['total'] ?? 0;

    // Rejected
    $rejectedRes = $shiftConn->query("
        SELECT COUNT(*) AS total 
        FROM employee_shift_requests r
        LEFT JOIN request_statuses rs ON r.status_id = rs.status_id
        WHERE rs.status_name = 'rejected'
    ");
    $rejectedCount = $rejectedRes->fetch_assoc()['total'] ?? 0;

    // Pending
    $pendingRes = $shiftConn->query("
        SELECT COUNT(*) AS total
        FROM employee_shift_requests r
        JOIN request_statuses rs ON r.status_id = rs.status_id
        JOIN employees e ON e.employee_id = r.employee_id
        WHERE rs.status_name = 'pending'
            $deptFilter
    ");
    $pendingCount = $pendingRes->fetch_assoc()['total'] ?? 0;
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Shift and Schedule | Request Shift</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />

  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
  <style>
    .shift-request-panel, .shift-request-records { min-width: 0; }
    .shift-request-records { width: 100%; max-width: 100%; }
    .shift-request-table { min-width: 1080px; }
    .shift-request-table .request-employee { min-width: 170px; white-space: normal; overflow-wrap: anywhere; }
    .shift-request-table :is(.request-employee, .request-employee-heading) { position: sticky; left: 0; z-index: 1; background: var(--surface); box-shadow: 1px 0 0 var(--border); }
    .shift-request-table .request-employee-heading { z-index: 2; background: var(--surface-muted); }
    .shift-request-table .request-shift { min-width: 190px; max-width: 240px; white-space: normal; }
    .shift-request-table .request-notes { min-width: 120px; max-width: 200px; white-space: normal; overflow-wrap: anywhere; }
    .shift-request-table .request-type { white-space: normal; }
    .shift-request-table .request-actions { min-width: 300px; }
    .shift-request-table .ui-actions > form { display: inline-flex; margin: 0; }
    .shift-request-records .ui-table-scroll:focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; }
    .request-scroll-hint { margin: 0 0 12px; color: var(--muted); font-size: 13px; }
    .shift-request-table .request-highlight > td { background: var(--warning-bg) !important; }
    .request-highlight { outline: 2px solid var(--warning-text); outline-offset: -2px; }
    @media (max-width: 640px) {
      .shift-request-panel { padding: 18px; }
      .shift-request-records { padding: 0; box-shadow: none; }
    }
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
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Shift and Schedule | Request Shift</h2>

          <!-- Profile -->
          <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
        </div>

        <?php include __DIR__ . '/shiftnavbar.php'; ?>

        <!-- Flash Message -->
        <?php if (!empty($_SESSION['flash_message'])): ?>
            <div class="bg-green-100 text-green-700 p-3 mb-4 rounded">
                <?= htmlspecialchars($_SESSION['flash_message']) ?>
            </div>
            <?php unset($_SESSION['flash_message']); ?>
        <?php endif; ?>

        <div class="shift-request-panel bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">

            <?php if (in_array($roles, ['Admin', 'Manager'])): ?>
                <!-- Admin/Manager Dashboard -->
                <h2 class="text-2xl font-bold mt-12 mb-6">Request a Shift</h2>

                <!-- Request Dashboard Cards -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mt-6">
                    <!-- Card: Pending Requests -->
                    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                        <div>
                            <h3 class="text-gray-500 text-sm font-medium">Pending Requests</h3>
                            <p class="text-2xl font-bold text-gray-800"><?= $pendingCount ?></p>
                        </div>
                        <i data-lucide="hourglass" class="w-10 h-10 text-yellow-500"></i>
                    </div>

                    <!-- Card: Approved Requests -->
                    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                        <div>
                            <h3 class="text-gray-500 text-sm font-medium">Approved Requests</h3>
                            <p class="text-2xl font-bold text-gray-800"><?= $approvedCount ?></p>
                        </div>
                        <i data-lucide="check-circle" class="w-10 h-10 text-green-500"></i>
                    </div>

                    <!-- Card: Rejected Requests -->
                    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                        <div>
                            <h3 class="text-gray-500 text-sm font-medium">Rejected Requests</h3>
                            <p class="text-2xl font-bold text-gray-800"><?= $rejectedCount ?></p>
                        </div>
                        <i data-lucide="x-circle" class="w-10 h-10 text-red-500"></i>
                    </div>
                </div>

                <!-- Admin/Manager Request Form -->
                <form method="post" class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-5">
                    <?= hr3_form_token_field() ?>
                    <!-- Employee -->
                    <div>
                        <label class="block mb-1 font-medium">Employee</label>
                        <select name="employee_id" required class="border rounded w-full p-2">
                            <option value="">-- Select Employee --</option>
                            <?php while ($e = $employees->fetch_assoc()): ?>
                                <option value="<?= $e['employee_id'] ?>">
                                    <?= htmlspecialchars($e['fullname']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <!-- Request Date -->
                    <div>
                        <label class="block mb-1 font-medium">Request Date</label>
                        <input type="date" name="request_date" required class="border rounded w-full p-2">
                    </div>

                    <!-- Request Type -->
                    <?php 
                    // Reset request types pointer
                    $shiftConn->query("SELECT type_name FROM request_types WHERE is_active = 1 ORDER BY type_name");
                    $requestTypes = $shiftConn->query("SELECT type_name FROM request_types WHERE is_active = 1 ORDER BY type_name");
                    ?>
                    <div>
                        <label class="block mb-1 font-medium">Request Type</label>
                        <select name="request_type" id="request_type" required class="border rounded w-full p-2" onchange="toggleShiftSelect()">
                            <option value="">-- Select Type --</option>
                            <?php while ($rt = $requestTypes->fetch_assoc()): ?>
                                <option value="<?= htmlspecialchars($rt['type_name']) ?>">
                                    <?= htmlspecialchars(['day_off' => 'Change of rest day', 'swap' => 'Swap with a co-worker', 'extra_shift' => 'Extra shift'][$rt['type_name']] ?? ucwords(str_replace('_', ' ', $rt['type_name']))) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <!-- Shift -->
                    <div id="shift_select_wrapper">
                        <label class="block mb-1 font-medium">Shift</label>
                        <select name="shift_id" class="border rounded w-full p-2">
                            <option value="">-- Select Shift (if applicable) --</option>
                            <?php 
                            // Reset shifts pointer
                            $shifts = $shiftConn->query("SELECT shift_id, shift_code, name, start_time, end_time FROM shifts WHERE is_active = 1 ORDER BY start_time");
                            while ($s = $shifts->fetch_assoc()): 
                            ?>
                                <option value="<?= $s['shift_id'] ?>">
                                    <?= htmlspecialchars($s['shift_code'] . " - " . $s['name']) ?>
                                    (<?= substr($s['start_time'],0,5) ?> - <?= substr($s['end_time'],0,5) ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>


                    <!-- Change of rest day: the day worked instead -->
                    <div class="request-extra" data-for="day_off">
                        <label class="block mb-1 font-medium">Work instead on (same week)</label>
                        <input type="date" name="other_date" class="border rounded w-full p-2" min="<?= date('Y-m-d') ?>">
                        <small class="text-gray-500">To be absent without working another day, file leave instead.</small>
                    </div>
                    <!-- Swap: the co-worker (same department), who accepts first -->
                    <div class="request-extra" data-for="swap">
                        <label class="block mb-1 font-medium">Swap with</label>
                        <select name="swap_employee_id" class="border rounded w-full p-2">
                            <option value="">-- Co-worker --</option>
                            <?php foreach (hr_all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees
                                                    WHERE status IN (1, 2) AND department_id = (SELECT department_id FROM employees WHERE employee_id = ?) AND employee_id <> ?
                                                    ORDER BY first_name", [(string) $employeeId, (string) $employeeId]) as $mate): ?>
                                <option value="<?= htmlspecialchars($mate['employee_id']) ?>"><?= htmlspecialchars($mate['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-gray-500">Your co-worker accepts the swap first, then your manager approves it.</small>
                    </div>
                    <!-- Notes -->
                    <div class="md:col-span-2">
                        <label class="block mb-1 font-medium">Notes</label>
                        <textarea name="notes" rows="2" class="border rounded w-full p-2"></textarea>
                    </div>

                    <!-- Submit -->
                    <div class="md:col-span-2 flex justify-end">
                        <button type="submit" name="submit_request" class="ui-button ui-button-primary w-full sm:w-auto">
                            📌 Submit Request
                        </button>
                    </div>
                </form>

                <!-- Bulk Delete Button (Admin/Manager only) -->
                <button id="bulkDeleteBtn" onclick="showDeleteModal()" 
                        class="ui-action ui-action-delete bg-red-600 text-white px-4 py-2 rounded mb-4 hidden mt-10" data-ui-action="delete" data-ui-action-variant="label" title="Delete selected shift requests" aria-label="Delete selected shift requests" type="button"><i data-lucide="trash-2" aria-hidden="true"></i>
                    Delete Selected
                </button>

            <?php else: ?>
                <!-- Employee View -->
                <h2 class="text-2xl font-bold mb-6">Request a Shift</h2>

                <!-- Employee Request Form -->
                <form method="post" class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-5">
                    <?= hr3_form_token_field() ?>
                    <!-- Request Date -->
                    <div>
                        <label class="block mb-1 font-medium">Request Date *</label>
                        <input type="date" name="request_date" required class="border rounded w-full p-2">
                    </div>

                    <!-- Request Type -->
                    <div>
                        <label class="block mb-1 font-medium">Request Type *</label>
                        <select name="request_type" id="request_type" required class="border rounded w-full p-2" onchange="toggleShiftSelect()">
                            <option value="">-- Select Type --</option>
                            <?php 
                            // Reset request types pointer
                            $shiftConn->query("SELECT type_name FROM request_types WHERE is_active = 1 ORDER BY type_name");
                            $requestTypes = $shiftConn->query("SELECT type_name FROM request_types WHERE is_active = 1 ORDER BY type_name");
                            while ($rt = $requestTypes->fetch_assoc()): 
                            ?>
                                <option value="<?= htmlspecialchars($rt['type_name']) ?>">
                                    <?= htmlspecialchars(['day_off' => 'Change of rest day', 'swap' => 'Swap with a co-worker', 'extra_shift' => 'Extra shift'][$rt['type_name']] ?? ucwords(str_replace('_', ' ', $rt['type_name']))) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <!-- Shift -->
                    <div id="shift_select_wrapper">
                        <label class="block mb-1 font-medium">Shift</label>
                        <select name="shift_id" class="border rounded w-full p-2">
                            <option value="">-- Select Shift (if applicable) --</option>
                            <?php 
                            // Reset shifts pointer
                            $shifts = $shiftConn->query("SELECT shift_id, shift_code, name, start_time, end_time FROM shifts WHERE is_active = 1 ORDER BY start_time");
                            while ($s = $shifts->fetch_assoc()): 
                            ?>
                                <option value="<?= $s['shift_id'] ?>">
                                    <?= htmlspecialchars($s['shift_code'] . " - " . $s['name']) ?>
                                    (<?= substr($s['start_time'],0,5) ?> - <?= substr($s['end_time'],0,5) ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>


                    <!-- Change of rest day: the day worked instead -->
                    <div class="request-extra" data-for="day_off">
                        <label class="block mb-1 font-medium">Work instead on (same week)</label>
                        <input type="date" name="other_date" class="border rounded w-full p-2" min="<?= date('Y-m-d') ?>">
                        <small class="text-gray-500">To be absent without working another day, file leave instead.</small>
                    </div>
                    <!-- Swap: the co-worker (same department), who accepts first -->
                    <div class="request-extra" data-for="swap">
                        <label class="block mb-1 font-medium">Swap with</label>
                        <select name="swap_employee_id" class="border rounded w-full p-2">
                            <option value="">-- Co-worker --</option>
                            <?php foreach (hr_all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees
                                                    WHERE status IN (1, 2) AND department_id = (SELECT department_id FROM employees WHERE employee_id = ?) AND employee_id <> ?
                                                    ORDER BY first_name", [(string) $employeeId, (string) $employeeId]) as $mate): ?>
                                <option value="<?= htmlspecialchars($mate['employee_id']) ?>"><?= htmlspecialchars($mate['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-gray-500">Your co-worker accepts the swap first, then your manager approves it.</small>
                    </div>
                    <!-- Notes -->
                    <div class="md:col-span-2">
                        <label class="block mb-1 font-medium">Notes</label>
                        <textarea name="notes" rows="2" class="border rounded w-full p-2"></textarea>
                    </div>

                    <!-- Hidden employee_id -->
                    <input type="hidden" name="employee_id" value="<?= htmlspecialchars($employeeId) ?>">

                    <!-- Submit -->
                    <div class="md:col-span-2 flex justify-end">
                        <button type="submit" name="submit_request" class="ui-button ui-button-primary w-full sm:w-auto">
                            📌 Submit Request
                        </button>
                    </div>
                </form>

                <script>
                function toggleShiftSelect() {
                    const type = document.getElementById('request_type').value;
                    const wrapper = document.getElementById('shift_select_wrapper');
                    // Shift: for an extra shift, and for the day worked instead in a change of rest day.
                    wrapper.style.display = (type === 'swap' || type === '') ? 'none' : 'block';
                    document.querySelectorAll('.request-extra').forEach(el => { el.style.display = el.dataset.for === type ? 'block' : 'none'; });
                }
                toggleShiftSelect();
                </script>
            <?php endif; ?>

            <!-- Requests Table (for all roles) -->
            <div class="shift-request-records relative mx-auto bg-white shadow-md rounded-2xl p-4 sm:p-6 mt-10">
                <h2 id="shift-requests-title" class="text-xl font-bold mb-4">
                    <?= $roles === 'Employee' ? 'My Shift Requests' : 'Submitted Requests' ?>
                </h2>

                <p id="shift-requests-scroll-hint" class="request-scroll-hint">Scroll horizontally to view all request details and actions.</p>
                <div class="ui-table-scroll" role="region" aria-labelledby="shift-requests-title" aria-describedby="shift-requests-scroll-hint" tabindex="0">
                    <table class="shift-request-table ui-table w-full whitespace-nowrap text-sm">
                        <thead>
                            <tr class="bg-gray-100 text-left">
                                <?php if (in_array($roles, ['Admin', 'Manager'])): ?>
                                    <th class="px-2 py-1 border">
                                        <input type="checkbox" id="selectAll" onclick="toggleSelectAll(this)" aria-label="Select all shift requests">
                                    </th>
                                <?php endif; ?>
                                <th class="request-employee-heading px-2 py-1 border">Employee</th>
                                <th class="px-2 py-1 border">Request Date</th>
                                <th class="px-2 py-1 border">Type</th>
                                <th class="px-2 py-1 border">Shift</th>
                                <th class="px-2 py-1 border">Notes</th>
                                <th class="px-2 py-1 border">Status</th>
                                <th class="px-2 py-1 border">Submitted</th>
                                <th class="px-2 py-1 border">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($requests && $requests->num_rows > 0): ?>
                                <?php while ($row = $requests->fetch_assoc()): ?>
                                    <?php $isHighlighted = $requestedId && $row['request_id'] === $requestedId; ?>
                                    <tr class="hover:bg-gray-50<?= $isHighlighted ? ' request-highlight' : '' ?>">
                                        <?php if (in_array($roles, ['Admin', 'Manager'])): ?>
                                            <td class="px-2 py-1 border text-center">
                                                <input type="checkbox" class="request_checkbox" value="<?= htmlspecialchars($row['request_id']) ?>" onchange="toggleBulkButton()" aria-label="Select request from <?= htmlspecialchars($employeeLookup[$row['employee_id']] ?? 'Unknown employee') ?> for <?= htmlspecialchars($row['request_date']) ?>">
                                            </td>
                                        <?php endif; ?>
                                        <td class="request-employee px-2 py-1 border" title="<?= htmlspecialchars($employeeLookup[$row['employee_id']] ?? "Unknown") ?>">
                                            <?= htmlspecialchars($employeeLookup[$row['employee_id']] ?? "Unknown") ?>
                                        </td>
                                        <td class="px-2 py-1 border"><?= htmlspecialchars($row['request_date']) ?></td>
                                        <td class="request-type px-2 py-1 border"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $row['request_type']))) ?></td>
                                        <td class="request-shift px-2 py-1 border" title="<?= $row['shift_id'] ? htmlspecialchars($row['shift_code'] . " - " . $row['shift_name'] . " (" . substr($row['start_time'],0,5) . " - " . substr($row['end_time'],0,5) . ")") : "-" ?>">
                                            <?= $row['shift_id'] ? htmlspecialchars($row['shift_code'] . " - " . $row['shift_name'] . " (" . substr($row['start_time'],0,5) . " - " . substr($row['end_time'],0,5) . ")") : "-" ?>
                                        </td>
                                        <?php
                                        $details = [];
                                        if (!empty($row['other_date'])) $details[] = 'Works instead on ' . $row['other_date'];
                                        if (!empty($row['swap_employee_id'])) $details[] = 'Swap with ' . ($employeeLookup[$row['swap_employee_id']] ?? 'co-worker') . ' (' . strtolower((string) $row['peer_status']) . ')';
                                        if (!empty($row['notes'])) $details[] = $row['notes'];
                                        if (!empty($row['review_note'])) $details[] = 'Reviewer: ' . $row['review_note'];
                                        $detailText = implode(' · ', $details);
                                        ?>
                                        <td class="request-notes px-2 py-1 border" title="<?= htmlspecialchars($detailText) ?>">
                                            <?= htmlspecialchars($detailText) ?>
                                        </td>
                                        <td class="px-2 py-1 border">
                                            <?php if ($row['status'] === "pending"): ?>
                                                <span class="bg-yellow-100 text-yellow-800 px-1 py-0.5 rounded text-xs">Pending</span>
                                            <?php elseif ($row['status'] === "approved"): ?>
                                                <span class="bg-green-100 text-green-800 px-1 py-0.5 rounded text-xs">Approved</span>
                                            <?php elseif ($row['status'] === "rejected"): ?>
                                                <span class="bg-red-100 text-red-800 px-1 py-0.5 rounded text-xs">Rejected</span>
                                            <?php elseif ($row['status'] === "cancelled"): ?>
                                                <span class="bg-gray-100 text-gray-700 px-1 py-0.5 rounded text-xs">Cancelled</span>
                                            <?php else: ?>
                                                <span class="bg-gray-100 text-gray-800 px-1 py-0.5 rounded text-xs">Unknown</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-2 py-1 border text-gray-600 text-xs"><?= htmlspecialchars($row['created_at']) ?></td>
                                        <?php
                                        $isMine = (string) $row['employee_id'] === (string) $employeeId;
                                        $isPeer = (string) ($row['swap_employee_id'] ?? '') === (string) $employeeId;
                                        $waitsForPeer = $row['request_type'] === 'swap' && $row['peer_status'] !== 'Accepted';
                                        ?>
                                        <td class="request-actions px-2 py-1 border text-center">
                                            <div class="ui-actions flex items-center justify-center gap-2">
                                                <?php if ($row['status'] === 'pending' && $isPeer && $row['peer_status'] === 'Pending'): ?>
                                                    <form method="POST" class="inline">
                                                        <?= hr3_form_token_field() ?>
                                                        <input type="hidden" name="request_id" value="<?= htmlspecialchars($row['request_id']) ?>">
                                                        <button type="submit" name="peer_accept" class="ui-action ui-action-approve">Accept swap</button>
                                                        <button type="submit" name="peer_decline" class="ui-action ui-action-reject">Decline</button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if ($row['status'] === 'pending' && in_array($roles, ['Admin', 'Manager']) && !$isMine): ?>
                                                    <?php if ($waitsForPeer): ?>
                                                        <span class="text-xs text-gray-500">Waiting for the co-worker</span>
                                                    <?php else: ?>
                                                    <form method="POST" class="inline flex gap-1">
                                                        <?= hr3_form_token_field() ?>
                                                        <input type="hidden" name="request_id" value="<?= htmlspecialchars($row['request_id']) ?>">
                                                        <input type="text" name="review_note" maxlength="500" placeholder="Note" aria-label="Note for this decision" class="border rounded px-1 text-xs w-20">
                                                        <button type="submit" name="approve_request" class="ui-action ui-action-approve" title="Approve shift request">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
                                                            Approve
                                                        </button>
                                                        <button type="submit" name="reject_request" class="ui-action ui-action-reject" title="Reject shift request">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                                                            Reject
                                                        </button>
                                                    </form>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                <?php if ($row['status'] === 'pending' && ($isMine || in_array($roles, ['Admin', 'Manager']))): ?>
                                                    <form method="POST" class="inline" onsubmit="return confirm('Cancel this request?');">
                                                        <?= hr3_form_token_field() ?>
                                                        <input type="hidden" name="request_id[]" value="<?= htmlspecialchars($row['request_id']) ?>">
                                                        <button type="submit" name="cancel_request" class="ui-action ui-action-delete" title="Cancel shift request">Cancel</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="<?= in_array($roles, ['Admin', 'Manager']) ? 9 : 8 ?>" class="text-center py-4 text-gray-500">
                                        No requests submitted yet.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
      </main>
    </div>
  </div>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="reqShift-deleteModal-title">
  <div id="deleteModalContent" 
       class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="ui-modal-title text-lg font-bold mb-4" id="reqShift-deleteModal-title">Are you Sure?</h2>
    <p id="deleteMessage" class="mb-6 text-gray-600">
      The selected pending request(s) will be cancelled. Decided requests are kept for the record.
    </p>
    
    <div class="ui-modal-footer flex justify-end space-x-3">
      <button onclick="closeDeleteModal()" 
              class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close="" aria-label="No, Cancel" type="button">
        No, Cancel
      </button>
      <form method="POST" id="bulkDeleteForm">
        <?= hr3_form_token_field() ?>
        <div id="bulkInputs"></div>
        <button type="submit" name="delete_request" 
                class="ui-button ui-button-danger px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">
          Yes, Cancel them
        </button>
      </form>
    </div>
  </div>
</div>

<script>
function toggleShiftSelect() {
    const type = document.getElementById("request_type").value;
    const shiftWrapper = document.getElementById("shift_select_wrapper");
    shiftWrapper.style.display = (type === "swap" || type === "") ? "none" : "block";
    document.querySelectorAll('.request-extra').forEach(el => { el.style.display = el.dataset.for === type ? 'block' : 'none'; });
}

// Bulk selection logic (Admin/Manager only)
<?php if (in_array($roles, ['Admin', 'Manager'])): ?>
function toggleSelectAll(source) {
    const checkboxes = document.querySelectorAll('.request_checkbox');
    checkboxes.forEach(cb => cb.checked = source.checked);
    toggleBulkButton();
}

function toggleBulkButton() {
    const selected = document.querySelectorAll('.request_checkbox:checked').length;
    document.getElementById('bulkDeleteBtn').classList.toggle('hidden', selected === 0);
}

// Show modal for bulk delete
function showDeleteModal() {
    const selected = Array.from(document.querySelectorAll('.request_checkbox:checked'));
    if (selected.length === 0) return;

    populateDeleteModal(selected.map(cb => cb.value), selected.length);
}
<?php endif; ?>

// Show modal for single delete
function showDeleteModalSingle(requestId) {
    populateDeleteModal([requestId], 1);
}

// Populate modal inputs and message
function populateDeleteModal(ids, count) {
    const bulkInputs = document.getElementById('bulkInputs');
    bulkInputs.innerHTML = '';

    ids.forEach(id => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'request_id[]';
        input.value = id;
        bulkInputs.appendChild(input);
    });

    // Update modal message dynamically
    const deleteMessage = document.getElementById('deleteMessage');
    deleteMessage.textContent = count === 1 
        ? "This request will be permanently deleted. Are you sure you want to continue?" 
        : `These ${count} requests will be permanently deleted. Are you sure you want to continue?`;

    // Show modal
    const modal = document.getElementById('deleteModal');
    modal.classList.remove('hidden');
    setTimeout(() => {
        document.getElementById('deleteModalContent').classList.add('scale-100', 'opacity-100');
    }, 10);
}

// Close modal
function closeDeleteModal() {
    const modal = document.getElementById('deleteModal');
    document.getElementById('deleteModalContent').classList.remove('scale-100', 'opacity-100');
    modal.classList.add('hidden');
}
</script>

</body>
</html>
