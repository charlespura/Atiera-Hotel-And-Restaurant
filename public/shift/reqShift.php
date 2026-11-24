<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);
?>

<?php
// Include DB connections
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn; // Employee DB
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn; // Shift DB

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['delete_request'])) {
        $ids = $_POST['request_id'] ?? [];
        if (!empty($ids)) {
            if (!is_array($ids)) $ids = [$ids]; // single delete
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $types = str_repeat('s', count($ids));

            $stmt = $shiftConn->prepare("DELETE FROM employee_shift_requests WHERE request_id IN ($placeholders)");
            $stmt->bind_param($types, ...$ids);
            $stmt->execute();

            $_SESSION['flash_message'] = "✅ Selected request(s) deleted successfully!";
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        }
    }

    // Handle new request submission
    if (isset($_POST['submit_request'])) {
        $request_id   = bin2hex(random_bytes(16));
        $employee_id  = $_POST['employee_id'] ?? $employeeId; // Use session employee_id for employees
        $shift_id     = $_POST['shift_id'] ?? null;
        $request_date = $_POST['request_date'] ?? '';
        $request_type = $_POST['request_type'] ?? '';
        $notes        = $_POST['notes'] ?? '';

        if ($employee_id && $request_date && $request_type) {

            // Lookup request_type_id
            $typeStmt = $shiftConn->prepare("SELECT type_id FROM request_types WHERE type_name = ?");
            $typeStmt->bind_param("s", $request_type);
            $typeStmt->execute();
            $typeResult = $typeStmt->get_result();
            $typeRow = $typeResult->fetch_assoc();
            $request_type_id = $typeRow['type_id'] ?? null;

            if (!$request_type_id) {
                $_SESSION['flash_message'] = "Invalid request type selected.";
                header("Location: " . $_SERVER['PHP_SELF']);
                exit();
            }

            // Determine status: Auto-approve if Admin/Manager
            if (in_array($roles, ['Admin','Manager'])) {
                // Auto-approved
                $statusStmt = $shiftConn->prepare("SELECT status_id FROM request_statuses WHERE status_name = 'approved'");
                $statusStmt->execute();
                $statusRow = $statusStmt->get_result()->fetch_assoc();
                $status_id = $statusRow['status_id'];
                $approved_by = $employeeId;
                $approved_at = date('Y-m-d H:i:s');
            } else {
                // Default pending
                $statusStmt = $shiftConn->prepare("SELECT status_id FROM request_statuses WHERE status_name = 'pending'");
                $statusStmt->execute();
                $statusRow = $statusStmt->get_result()->fetch_assoc();
                $status_id = $statusRow['status_id'];
                $approved_by = null;
                $approved_at = null;
            }

            // Force shift_id to NULL if request type is day_off or shift not selected
            if ($request_type === "day_off" || empty($shift_id)) {
                $shift_id = null;
            }

            $stmt = $shiftConn->prepare("
                INSERT INTO employee_shift_requests 
                (request_id, employee_id, shift_id, request_date, request_type_id, status_id, approver_id, approved_at, notes, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ");

            $stmt->bind_param(
                "sssssssss",
                $request_id,
                $employee_id,
                $shift_id,
                $request_date,
                $request_type_id,
                $status_id,
                $approved_by,
                $approved_at,
                $notes
            );

            if ($stmt->execute()) {
                $_SESSION['flash_message'] = in_array($roles, ['Admin','Manager']) 
                    ? "✅ Shift request submitted and auto-approved!" 
                    : "✅ Shift request submitted successfully!";
                header("Location: " . $_SERVER['PHP_SELF']);
                exit();
            } else {
                $_SESSION['flash_message'] = "Error: " . $stmt->error;
                header("Location: " . $_SERVER['PHP_SELF']);
                exit();
            }
        }
    }

    // ----------------- APPROVE REQUEST -----------------
    if (isset($_POST['approve_request'])) {
        if (!in_array($roles, ['Admin', 'Manager'])) {
            $_SESSION['flash_message'] = "Access denied: only Admin/Manager can approve requests.";
            header("Location: " . $_SERVER['PHP_SELF']);
            exit;
        }
        $reqId = $_POST['request_id'] ?? '';
        if ($reqId === '') {
            error_log("approve_request missing request_id");
        } else {
            // 1) Mark request as approved
            $upd = $shiftConn->prepare("
                UPDATE employee_shift_requests
                SET status_id = (SELECT status_id FROM request_statuses WHERE status_name = 'approved'),
                    approver_id = ?, 
                    approved_at = NOW()
                WHERE request_id = ?
            ");
            $approverId = $_SESSION['employee_id'] ?? null;
            $upd->bind_param("ss", $approverId, $reqId);
            $upd->execute();
            $upd->close();

            // 2) Fetch request details
            $stmt = $shiftConn->prepare("
                SELECT r.employee_id, r.shift_id, r.request_date, rt.type_name AS request_type
                FROM employee_shift_requests r
                LEFT JOIN request_types rt ON r.request_type_id = rt.type_id
                WHERE r.request_id = ?
                LIMIT 1
            ");
            $stmt->bind_param("s", $reqId);
            $stmt->execute();
            $res = $stmt->get_result();
            $reqDetails = ($res && $res->num_rows) ? $res->fetch_assoc() : null;
            $stmt->close();

            if ($reqDetails) {
                $employeeId = $reqDetails['employee_id'];
                $shiftId    = $reqDetails['shift_id'] ?? null;
                $reqDate    = $reqDetails['request_date'];
                $reqType    = strtolower(trim($reqDetails['request_type'] ?? ''));

                error_log("approve_request: Applying {$reqType} for employee={$employeeId}, date={$reqDate}, shift={$shiftId}");

                if (!empty($employeeId) && !empty($reqDate)) {
                    switch ($reqType) {
                        case 'extra_shift':
                            $status = 'scheduled';
                            $sql = "
                                INSERT INTO employee_schedules
                                    (employee_id, work_date, shift_id, status, created_at, updated_at)
                                VALUES (?, ?, ?, ?, NOW(), NOW())
                                ON DUPLICATE KEY UPDATE
                                    shift_id   = VALUES(shift_id),
                                    status     = VALUES(status),
                                    updated_at = NOW()
                            ";
                            $i = $shiftConn->prepare($sql);
                            $i->bind_param("ssss", $employeeId, $reqDate, $shiftId, $status);
                            if (!$i->execute()) {
                                error_log("approve_request: failed insert/update schedule: " . $i->error);
                            } else {
                                error_log("approve_request: schedule set to shift_id={$shiftId} for employee={$employeeId} on {$reqDate}");
                            }
                            $i->close();
                            break;

                        case 'day_off':
                            $d = $shiftConn->prepare("
                                DELETE FROM employee_schedules 
                                WHERE employee_id = ? AND work_date = ?
                            ");
                            $d->bind_param("ss", $employeeId, $reqDate);
                            if (!$d->execute()) {
                                error_log("approve_request: failed delete schedule: " . $d->error);
                            } else {
                                error_log("approve_request: day_off removed rows = " . $d->affected_rows);
                            }
                            $d->close();
                            break;

                        case 'half_day':
                            $status = 'half_day';
                            $sql = "
                                INSERT INTO employee_schedules
                                    (employee_id, work_date, shift_id, status, created_at, updated_at)
                                VALUES (?, ?, ?, ?, NOW(), NOW())
                                ON DUPLICATE KEY UPDATE
                                    shift_id   = VALUES(shift_id),
                                    status     = VALUES(status),
                                    updated_at = NOW()
                            ";
                            $h = $shiftConn->prepare($sql);
                            $h->bind_param("ssss", $employeeId, $reqDate, $shiftId, $status);
                            if (!$h->execute()) {
                                error_log("approve_request: failed half_day schedule: " . $h->error);
                            } else {
                                error_log("approve_request: half_day schedule set for employee={$employeeId} on {$reqDate}");
                            }
                            $h->close();
                            break;

                        default:
                            error_log("approve_request: unknown request type '{$reqType}' for request_id={$reqId}");
                            break;
                    }
                }
            } else {
                error_log("approve_request: no request details found for request_id={$reqId}");
            }

            hr3_audit('shift.request.approve', [
                'description' => 'Approved shift request' . ($reqDetails ? ' (' . str_replace('_', ' ', $reqType) . ') of ' . hr3_audit_employee_name($reqDetails['employee_id']) . ' for ' . $reqDetails['request_date'] : ' ' . $reqId),
                'details' => ['request_id' => $reqId, 'employee_id' => $reqDetails['employee_id'] ?? null, 'request_type' => $reqDetails['request_type'] ?? null, 'request_date' => $reqDetails['request_date'] ?? null],
                'after' => ['status' => 'approved'],
            ]);
            $_SESSION['flash_message'] = "✅ Request approved successfully!";
            header("Location: " . $_SERVER['PHP_SELF']);
            exit;
        }
    }

    // ----------------- REJECT REQUEST -----------------
    if (isset($_POST['reject_request'])) {
        if (!in_array($roles, ['Admin', 'Manager'])) {
            $_SESSION['flash_message'] = "Access denied: only Admin/Manager can reject requests.";
            header("Location: " . $_SERVER['PHP_SELF']);
            exit;
        }
        $reqId = $_POST['request_id'] ?? '';
        if ($reqId === '') {
            error_log("reject_request missing request_id");
        } else {
            $stmt = $shiftConn->prepare("
                UPDATE employee_shift_requests
                SET status_id = (SELECT status_id FROM request_statuses WHERE status_name = 'rejected')
                WHERE request_id = ?
            ");
            $stmt->bind_param("s", $reqId);
            $rejected = $stmt->execute();
            if (!$rejected) {
                error_log("reject_request: update failed: " . $stmt->error);
            }
            $stmt->close();
            hr3_audit('shift.request.reject', ['description' => 'Rejected shift request ' . $reqId, 'status' => $rejected ? 'success' : 'failed', 'details' => ['request_id' => $reqId], 'after' => ['status' => 'rejected']]);

            $_SESSION['flash_message'] = "✅ Request rejected successfully!";
            header("Location: " . $_SERVER['PHP_SELF']);
            exit;
        }
    }
}

// 1️⃣ Sync all approved requests to employee_schedules
$syncApproved = $shiftConn->query("
    INSERT INTO employee_schedules (employee_id, work_date, shift_id, status, created_at, updated_at)
    SELECT 
        r.employee_id, 
        r.request_date, 
        r.shift_id, 
        'scheduled', 
        NOW(), 
        NOW()
    FROM employee_shift_requests r
    JOIN request_statuses rs ON r.status_id = rs.status_id
    WHERE rs.status_name = 'approved'
    ON DUPLICATE KEY UPDATE
        shift_id = VALUES(shift_id),
        status   = VALUES(status),
        updated_at = NOW()
");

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
        LEFT JOIN hr3_employeedbhr3.employees e ON e.employee_id = r.employee_id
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
        JOIN hr3_employeedbhr3.employees e ON e.employee_id = r.employee_id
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
                                    <?= ucwords(str_replace('_', ' ', htmlspecialchars($rt['type_name']))) ?>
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
                            $shifts = $shiftConn->query("SELECT shift_id, shift_code, name, start_time, end_time FROM shifts ORDER BY start_time");
                            while ($s = $shifts->fetch_assoc()): 
                            ?>
                                <option value="<?= $s['shift_id'] ?>">
                                    <?= htmlspecialchars($s['shift_code'] . " - " . $s['name']) ?>
                                    (<?= substr($s['start_time'],0,5) ?> - <?= substr($s['end_time'],0,5) ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <!-- Notes -->
                    <div class="md:col-span-2">
                        <label class="block mb-1 font-medium">Notes</label>
                        <textarea name="notes" rows="2" class="border rounded w-full p-2"></textarea>
                    </div>

                    <!-- Submit -->
                    <div class="md:col-span-2 flex justify-end">
                        <button type="submit" name="submit_request" class="bg-gray-800 hover:bg-gray-900 text-white hover:text-yellow-500 px-4 py-2 rounded w-full sm:w-auto">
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
                                    <?= ucwords(str_replace('_', ' ', htmlspecialchars($rt['type_name']))) ?>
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
                            $shifts = $shiftConn->query("SELECT shift_id, shift_code, name, start_time, end_time FROM shifts ORDER BY start_time");
                            while ($s = $shifts->fetch_assoc()): 
                            ?>
                                <option value="<?= $s['shift_id'] ?>">
                                    <?= htmlspecialchars($s['shift_code'] . " - " . $s['name']) ?>
                                    (<?= substr($s['start_time'],0,5) ?> - <?= substr($s['end_time'],0,5) ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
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
                        <button type="submit" name="submit_request" class="bg-gray-800 hover:bg-gray-900 text-white hover:text-yellow-500 px-4 py-2 rounded w-full sm:w-auto">
                            📌 Submit Request
                        </button>
                    </div>
                </form>

                <script>
                function toggleShiftSelect() {
                    const type = document.getElementById('request_type').value;
                    const wrapper = document.getElementById('shift_select_wrapper');
                    wrapper.style.display = (type === 'day_off' || type === '') ? 'none' : 'block';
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
                                <?php if (in_array($roles, ['Admin', 'Manager'])): ?>
                                    <th class="px-2 py-1 border">Action</th>
                                <?php endif; ?>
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
                                        <td class="request-notes px-2 py-1 border" title="<?= htmlspecialchars($row['notes'] ?? "") ?>">
                                            <?= htmlspecialchars($row['notes'] ?? "") ?>
                                        </td>
                                        <td class="px-2 py-1 border">
                                            <?php if ($row['status'] === "pending"): ?>
                                                <span class="bg-yellow-100 text-yellow-800 px-1 py-0.5 rounded text-xs">Pending</span>
                                            <?php elseif ($row['status'] === "approved"): ?>
                                                <span class="bg-green-100 text-green-800 px-1 py-0.5 rounded text-xs">Approved</span>
                                            <?php elseif ($row['status'] === "rejected"): ?>
                                                <span class="bg-red-100 text-red-800 px-1 py-0.5 rounded text-xs">Rejected</span>
                                            <?php else: ?>
                                                <span class="bg-gray-100 text-gray-800 px-1 py-0.5 rounded text-xs">Unknown</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-2 py-1 border text-gray-600 text-xs"><?= htmlspecialchars($row['created_at']) ?></td>
                                        <?php if (in_array($roles, ['Admin', 'Manager'])): ?>
                                            <td class="request-actions px-2 py-1 border text-center">
                                                <div class="ui-actions flex items-center justify-center gap-2">
                                                    <?php if ($row['status'] === 'pending'): ?>
                                                        <form method="POST" class="inline">
                                                            <input type="hidden" name="request_id" value="<?= htmlspecialchars($row['request_id']) ?>">
                                                            <button type="submit" name="approve_request"
                                                                    class="ui-action ui-action-approve" title="Approve shift request">
                                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
                                                                Approve
                                                            </button>
                                                        </form>
                                                        <form method="POST" class="inline">
                                                            <input type="hidden" name="request_id" value="<?= htmlspecialchars($row['request_id']) ?>">
                                                            <button type="submit" name="reject_request"
                                                                    class="ui-action ui-action-reject" title="Reject shift request">
                                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                                                                Reject
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <button type="button" 
                                                            class="ui-action ui-action-delete ui-action-icon"
                                                            onclick="showDeleteModalSingle('<?= htmlspecialchars($row['request_id']) ?>')" data-ui-action="delete" title="Delete shift request" aria-label="Delete shift request"><i data-lucide="trash-2" aria-hidden="true"></i>
                                                        <span class="sr-only">Delete shift request</span>
                                                    </button>
                                                </div>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="<?= in_array($roles, ['Admin', 'Manager']) ? 9 : 7 ?>" class="text-center py-4 text-gray-500">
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
      The selected record(s) will be permanently deleted. Are you sure you want to continue?
    </p>
    
    <div class="ui-modal-footer flex justify-end space-x-3">
      <button onclick="closeDeleteModal()" 
              class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close="" aria-label="No, Cancel" type="button">
        No, Cancel
      </button>
      <form method="POST" id="bulkDeleteForm">
        <div id="bulkInputs"></div>
        <button type="submit" name="delete_request" 
                class="ui-button ui-button-danger px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">
          Yes, Delete
        </button>
      </form>
    </div>
  </div>
</div>

<script>
function toggleShiftSelect() {
    const type = document.getElementById("request_type").value;
    const shiftWrapper = document.getElementById("shift_select_wrapper");
    shiftWrapper.style.display = (type === "day_off") ? "none" : "block";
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
    setTimeout(() => modal.classList.add('hidden'), 300);
}
</script>

</body>
</html>
