<?php
require_once __DIR__ . '/../../bootstrap/app.php';

// absenceManagement.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
error_reporting(E_ALL);

// Include main DB connection (for absences, attendance, schedules, leave_requests)
include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;

// Include employee DB connection (for employees, departments, positions)
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

// Get user role and department from session
$user_role = $_SESSION['roles'] ?? 'Employee';
$user_department_id = $_SESSION['department_id'] ?? '';

/* ---------------- FILTER LOGIC ---------------- */
$where = [];
$params = [];
$types = "";

/* Employee filter (Name OR ID) */
if (!empty($_GET['employee_id'])) {
    $where[] = "(a.employee_id LIKE ? OR CONCAT(e.first_name, ' ', e.last_name) LIKE ?)";
    $params[] = "%" . $_GET['employee_id'] . "%";
    $params[] = "%" . $_GET['employee_id'] . "%";
    $types .= "ss";
}

/* Date filters */
if (!empty($_GET['date_from'])) {
    $where[] = "a.absence_date >= ?";
    $params[] = $_GET['date_from'];
    $types .= "s";
}

if (!empty($_GET['date_to'])) {
    $where[] = "a.absence_date <= ?";
    $params[] = $_GET['date_to'];
    $types .= "s";
}

/* Status filter */
if (!empty($_GET['status'])) {
    $where[] = "a.status = ?";
    $params[] = $_GET['status'];
    $types .= "s";
}

/* Absence type filter */
if (!empty($_GET['absence_type'])) {
    $where[] = "a.absence_type = ?";
    $params[] = $_GET['absence_type'];
    $types .= "s";
}

/* Auto-detected filter */
if (isset($_GET['auto_detected']) && $_GET['auto_detected'] !== '') {
    $where[] = "a.auto_detected = ?";
    $params[] = $_GET['auto_detected'];
    $types .= "i";
}

/* Role-based filter */
if ($user_role === 'Manager' && $user_department_id) {
    $where[] = "e.department_id = ?";
    $params[] = $user_department_id;
    $types .= "s";
}

/* ---------------- MAIN QUERY ---------------- */
// Note: absences table is in main database (hr3_maindbhr3)
// employees, departments, positions are in employee database (hr3_employeedbhr3)
$sql = "
SELECT 
    a.*,
    CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
    e.employee_code,
    d.name AS department_name,
    p.title AS position_title,
    es.work_date as scheduled_date,
    lr.leave_request_id,
    lr.status as leave_status,
    lr.reason as leave_reason
FROM absences a
LEFT JOIN hr3_employeedbhr3.employees e 
    ON a.employee_id = e.employee_id
LEFT JOIN hr3_employeedbhr3.departments d 
    ON e.department_id = d.department_id
LEFT JOIN hr3_employeedbhr3.positions p 
    ON e.position_id = p.position_id
LEFT JOIN employee_schedules es 
    ON a.schedule_id = es.schedule_id
LEFT JOIN leave_requests lr 
    ON a.employee_id = lr.employee_id 
    AND a.absence_date BETWEEN lr.start_date AND lr.end_date
    AND lr.status = 'Approved'
";

if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY a.absence_date DESC, a.created_at DESC";

/* Execute query using main connection */
$stmt = $mainConn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

/* Fetch results */
$absences = [];
while ($row = $result->fetch_assoc()) {
    $absences[] = $row;
}

/* Get statistics from main database */
$statsQuery = "
    SELECT 
        COUNT(*) as total_absences,
        SUM(CASE WHEN status = 'Recorded' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'Excused' THEN 1 ELSE 0 END) as excused,
        SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN absence_type = 'Unexcused' THEN 1 ELSE 0 END) as unexcused,
        SUM(penalty_applied) as penalties,
        SUM(deducted_amount) as total_deductions
    FROM absences 
    WHERE MONTH(absence_date) = MONTH(CURRENT_DATE())
        AND YEAR(absence_date) = YEAR(CURRENT_DATE())
";

$statsResult = $mainConn->query($statsQuery);
$statistics = $statsResult->fetch_assoc();

/* Dashboard summary */
$employeeCount = 0;
$scheduledToday = 0;
$attendanceToday = 0;
$hoursWorkedToday = 0.0;
$todayDate = date('Y-m-d');

$employeeCountResult = $empConn->query("SELECT COUNT(*) AS total FROM hr3_employeedbhr3.employees WHERE status = 1");
if ($employeeCountResult) {
    $employeeCount = (int) ($employeeCountResult->fetch_assoc()['total'] ?? 0);
}

$scheduledStmt = $mainConn->prepare("SELECT COUNT(*) AS total FROM employee_schedules WHERE work_date = ? AND status = 'scheduled'");
$scheduledStmt->bind_param("s", $todayDate);
$scheduledStmt->execute();
$scheduledToday = (int) ($scheduledStmt->get_result()->fetch_assoc()['total'] ?? 0);
$scheduledStmt->close();

$attendanceStmt = $mainConn->prepare("SELECT COUNT(*) AS total FROM attendance WHERE DATE(clock_in) = ?");
$attendanceStmt->bind_param("s", $todayDate);
$attendanceStmt->execute();
$attendanceToday = (int) ($attendanceStmt->get_result()->fetch_assoc()['total'] ?? 0);
$attendanceStmt->close();

$hoursStmt = $mainConn->prepare("SELECT SUM(TIMESTAMPDIFF(MINUTE, clock_in, clock_out)) AS minutes FROM attendance WHERE DATE(clock_in) = ? AND clock_out IS NOT NULL");
$hoursStmt->bind_param("s", $todayDate);
$hoursStmt->execute();
$hoursMinutes = (int) ($hoursStmt->get_result()->fetch_assoc()['minutes'] ?? 0);
$hoursStmt->close();
$hoursWorkedToday = $hoursMinutes > 0 ? ($hoursMinutes / 60) : 0;

$inlineFlash = '';
if (!empty($_GET['flash_message'])) {
    $inlineFlash = $_GET['flash_message'];
}

/* Changing absences (status, penalties, manual absences) needs RBAC
   attendance.correction.approve for all departments; other viewers only read. */
$canManageAbsences = !empty($_SESSION['rbac_loaded']) ? hr_scope('attendance.correction.approve') === 'all' : (($_SESSION['roles'] ?? '') === 'Admin');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['action_update']) || isset($_POST['action_create'])) && !$canManageAbsences) {
    http_response_code(403);
    exit('You do not have permission to change absences.');
}

/* Handle status update */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_update'])) {
    $absence_id = $_POST['absence_id'];
    $status = $_POST['status'];
    $penalty_applied = isset($_POST['penalty_applied']) ? 1 : 0;
    $deducted_amount = $_POST['deducted_amount'] ?? 0.00;
    $absence_type = $_POST['absence_type'];
    
    $updateSql = "UPDATE absences SET 
                  status = ?, 
                  penalty_applied = ?, 
                  deducted_amount = ?,
                  absence_type = ? 
                  WHERE absence_id = ?";
    
    $updateStmt = $mainConn->prepare($updateSql);
    $deducted_amount = (float) $deducted_amount;
    $updateStmt->bind_param("sidss", $status, $penalty_applied, $deducted_amount, $absence_type, $absence_id);
    
    if ($updateStmt->execute()) {
        $_SESSION['flash_message'] = "✅ Absence record updated successfully";
    } else {
        $_SESSION['flash_message'] = "❌ Error updating record";
    }
    
    header("Location: absenceManagement.php?" . http_build_query($_GET));
    exit;
}

/* Handle manual absence creation */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_create'])) {
    $employee_id = $_POST['employee_id'];
    $absence_date = $_POST['absence_date'];
    $absence_type = $_POST['absence_type'];
    $reason = $_POST['reason'];
    
    // Check if schedule exists for this employee on this date
    $scheduleQuery = "SELECT schedule_id FROM employee_schedules 
                      WHERE employee_id = ? AND work_date = ? AND status = 'scheduled'";
    $scheduleStmt = $mainConn->prepare($scheduleQuery);
    $scheduleStmt->bind_param("ss", $employee_id, $absence_date);
    $scheduleStmt->execute();
    $scheduleResult = $scheduleStmt->get_result();
    
    if ($scheduleRow = $scheduleResult->fetch_assoc()) {
        $schedule_id = $scheduleRow['schedule_id'];
    } else {
        // Create a placeholder schedule ID if none exists
        $schedule_id = 'MANUAL-' . uniqid();
    }
    
    $insertSql = "INSERT INTO absences (schedule_id, employee_id, absence_date, absence_type, reason, auto_detected, status) 
                  VALUES (?, ?, ?, ?, ?, 0, 'Recorded')";
    
    $insertStmt = $mainConn->prepare($insertSql);
    $insertStmt->bind_param("sssss", $schedule_id, $employee_id, $absence_date, $absence_type, $reason);
    
    if ($insertStmt->execute()) {
        $_SESSION['flash_message'] = "✅ Absence record created successfully";
    } else {
        $_SESSION['flash_message'] = "❌ Error creating record";
    }
    
    header("Location: absenceManagement.php?" . http_build_query($_GET));
    exit;
}

/* Get employees for dropdown from employee database */
$empQuery = "SELECT employee_id, CONCAT(first_name, ' ', last_name) as full_name, employee_code 
             FROM hr3_employeedbhr3.employees WHERE status = 1 ORDER BY first_name";
$empResult = $empConn->query($empQuery);
$employees = [];
while ($empRow = $empResult->fetch_assoc()) {
    $employees[] = $empRow;
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Time and Attendance | Absence Management</title>
    <link rel="icon" type="image/png" href="../picture/logo2.png" />
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden bg-gray-50">

<div class="flex h-full">

<!-- Sidebar -->
<?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

<!-- Main -->
<div class="attendance-workspace flex-1 flex flex-col overflow-y-auto min-w-0">
    <main class="p-6 space-y-4">

        <!-- Header -->
        <div class="flex items-center justify-between border-b ">
            <div class="min-w-0">
                <h2 class="text-2xl font-bold text-gray-800" id="main-content-title">Time and Attendance | Absence Management</h2>
          
            </div>
            <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
        </div>

        <?php include __DIR__ . '/timenavbar.php'; ?>

        <!-- Statistics Cards -->
        <div class="attendance-stat-grid grid gap-4 mb-6">
            <div class="stat-card bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                <div>
                    <h3 class="text-gray-500 text-sm">Total Employees</h3>
                    <p class="text-2xl font-bold text-gray-800"><?= $employeeCount ?></p>
                </div>
                <i data-lucide="users" class="w-8 h-8 text-blue-500"></i>
            </div>
            <div class="stat-card bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                <div>
                    <h3 class="text-gray-500 text-sm">Scheduled Today</h3>
                    <p class="text-2xl font-bold text-gray-800"><?= $scheduledToday ?></p>
                </div>
                <i data-lucide="calendar" class="w-8 h-8 text-green-500"></i>
            </div>
            <div class="stat-card bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                <div>
                    <h3 class="text-gray-500 text-sm">Attendance Today</h3>
                    <p class="text-2xl font-bold text-gray-800"><?= $attendanceToday ?></p>
                </div>
                <i data-lucide="clock" class="w-8 h-8 text-purple-500"></i>
            </div>
            <div class="stat-card bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                <div>
                    <h3 class="text-gray-500 text-sm">Hours Worked Today</h3>
                    <p class="text-2xl font-bold text-gray-800"><?= number_format($hoursWorkedToday, 2) ?></p>
                </div>
                <i data-lucide="activity" class="w-8 h-8 text-red-500"></i>
            </div>
        </div>

        <div class="page-panel bg-white shadow-md rounded-2xl p-6">

            <?php if (!empty($_SESSION['flash_message']) || $inlineFlash): ?>
            <div class="mb-4 p-3 rounded-lg 
                <?= strpos(($_SESSION['flash_message'] ?? $inlineFlash), '✅') !== false ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                <?= $_SESSION['flash_message'] ?? $inlineFlash; unset($_SESSION['flash_message']); ?>
            </div>
            <?php endif; ?>

            <!-- Action Buttons -->
            <div class="flex flex-wrap gap-4 justify-between items-center mb-6">
                <h3 class="text-lg font-semibold">Absence Records</h3>
                <div class="flex flex-wrap gap-2">
                    <button onclick="openRunModal()" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm inline-flex items-center">
                        <i data-lucide="search" class="w-4 h-4 mr-2"></i>
                        Run Absence Detection
                    </button>
                    <button onclick="openCreateModal()" class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700 text-sm inline-flex items-center">
                        <i data-lucide="plus" class="w-4 h-4 mr-2"></i>
                        Add Manual Absence
                    </button>
                </div>
            </div>

            <!-- Filter Section -->
            <form method="GET" class="bg-gray-50 p-4 rounded-lg mb-6">
                <div class="attendance-filter-grid grid gap-3">
                    <input type="text" name="employee_id" placeholder="Employee Name or ID" aria-label="Employee name or ID"
                           value="<?= htmlspecialchars($_GET['employee_id'] ?? '') ?>" 
                           class="border px-3 py-2 rounded text-sm">
                    
                    <input type="date" name="date_from" value="<?= $_GET['date_from'] ?? '' ?>" aria-label="Start date"
                           class="border px-3 py-2 rounded text-sm">
                    
                    <input type="date" name="date_to" value="<?= $_GET['date_to'] ?? '' ?>" aria-label="End date"
                           class="border px-3 py-2 rounded text-sm">
                    
                    <select name="status" aria-label="Absence status" class="border px-3 py-2 rounded text-sm">
                        <option value="">All Status</option>
                        <option value="Recorded" <?= ($_GET['status'] ?? '') == 'Recorded' ? 'selected' : '' ?>>Recorded</option>
                        <option value="Reviewed" <?= ($_GET['status'] ?? '') == 'Reviewed' ? 'selected' : '' ?>>Reviewed</option>
                        <option value="Approved" <?= ($_GET['status'] ?? '') == 'Approved' ? 'selected' : '' ?>>Approved</option>
                        <option value="Rejected" <?= ($_GET['status'] ?? '') == 'Rejected' ? 'selected' : '' ?>>Rejected</option>
                        <option value="Excused" <?= ($_GET['status'] ?? '') == 'Excused' ? 'selected' : '' ?>>Excused</option>
                    </select>
                    
                    <select name="absence_type" aria-label="Absence type" class="border px-3 py-2 rounded text-sm">
                        <option value="">All Types</option>
                        <option value="Unexcused" <?= ($_GET['absence_type'] ?? '') == 'Unexcused' ? 'selected' : '' ?>>Unexcused</option>
                        <option value="Excused" <?= ($_GET['absence_type'] ?? '') == 'Excused' ? 'selected' : '' ?>>Excused</option>
                        <option value="Sick-No-Cert" <?= ($_GET['absence_type'] ?? '') == 'Sick-No-Cert' ? 'selected' : '' ?>>Sick (No Cert)</option>
                        <option value="Emergency" <?= ($_GET['absence_type'] ?? '') == 'Emergency' ? 'selected' : '' ?>>Emergency</option>
                        <option value="Approved Leave" <?= ($_GET['absence_type'] ?? '') == 'Approved Leave' ? 'selected' : '' ?>>Approved Leave</option>
                    </select>
                    
                    <button type="submit" class="bg-gray-800 text-white rounded px-4 py-2 hover:bg-gray-900 text-sm">
                        Apply Filter
                    </button>
                </div>
            </form>

            <!-- TABLE -->
            <div class="overflow-x-auto">
                <table id="absencesTable" class="ui-table min-w-full border border-gray-200 text-sm">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="px-4 py-2">Date</th>
                            <th class="px-4 py-2">Employee</th>
                            <th class="px-4 py-2">Department</th>
                            <th class="px-4 py-2">Type</th>
                            <th class="px-4 py-2">Status</th>
                            <th class="px-4 py-2">Source</th>
                            <th class="px-4 py-2">Penalty</th>
                            <th class="px-4 py-2">Deduction</th>
                            <th class="px-4 py-2">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($absences as $row): ?>
                        <tr class="border-t hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <?= date('M d, Y', strtotime($row['absence_date'])) ?>
                                <?php if ($row['leave_request_id']): ?>
                                    <span class="ml-1 text-xs bg-green-100 text-green-800 px-1 rounded">Has Leave</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-gray-900"><?= htmlspecialchars($row['employee_name'] ?? 'Unknown') ?></div>
                                <div class="text-xs text-gray-600"><?= htmlspecialchars($row['position_title'] ?? '—') ?></div>
                                <div class="text-xs text-gray-400">ID: <?= htmlspecialchars($row['employee_code'] ?? $row['employee_id']) ?></div>
                            </td>
                            <td class="px-4 py-3"><?= htmlspecialchars($row['department_name'] ?? '—') ?></td>
                            <td class="px-4 py-3">
                                <?php
                                $typeColors = [
                                    'Unexcused' => 'bg-red-100 text-red-800',
                                    'Excused' => 'bg-green-100 text-green-800',
                                    'Sick-No-Cert' => 'bg-yellow-100 text-yellow-800',
                                    'Emergency' => 'bg-orange-100 text-orange-800',
                                    'Approved Leave' => 'bg-blue-100 text-blue-800',
                                    'Extended Weekend' => 'bg-purple-100 text-purple-800'
                                ];
                                $typeColor = $typeColors[$row['absence_type']] ?? 'bg-gray-100 text-gray-800';
                                ?>
                                <span class="px-2 py-1 rounded-full text-xs font-medium <?= $typeColor ?>">
                                    <?= htmlspecialchars($row['absence_type']) ?>
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <?php
                                $statusColors = [
                                    'Recorded' => 'bg-gray-100 text-gray-800',
                                    'Reviewed' => 'bg-blue-100 text-blue-800',
                                    'Approved' => 'bg-green-100 text-green-800',
                                    'Rejected' => 'bg-red-100 text-red-800',
                                    'Excused' => 'bg-purple-100 text-purple-800'
                                ];
                                $statusColor = $statusColors[$row['status']] ?? 'bg-gray-100 text-gray-800';
                                ?>
                                <span class="px-2 py-1 rounded-full text-xs font-medium <?= $statusColor ?>">
                                    <?= htmlspecialchars($row['status']) ?>
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <?php if ($row['auto_detected']): ?>
                                    <span class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded">Auto</span>
                                <?php else: ?>
                                    <span class="text-xs bg-gray-100 text-gray-800 px-2 py-1 rounded">Manual</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <?php if ($row['penalty_applied']): ?>
                                    <span class="text-red-600 font-semibold">Yes</span>
                                <?php else: ?>
                                    <span class="text-gray-400">No</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3">₱<?= number_format($row['deducted_amount'], 2) ?></td>
                            <td class="px-4 py-3">
                                <button onclick="openEditModal('<?= $row['absence_id'] ?>', '<?= $row['status'] ?>', '<?= $row['absence_type'] ?>', <?= $row['penalty_applied'] ?>, <?= $row['deducted_amount'] ?>)" 
                                        class="ui-action-icon ui-action ui-action-edit text-blue-600 hover:text-blue-800 mr-2" data-ui-action="edit" title="Edit absence record" aria-label="Edit absence record" type="button">
                                    <i data-lucide="pencil" aria-hidden="true"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <?php if (empty($absences)): ?>
                        <!-- <tr>
                            <td colspan="9" class="text-center py-8 text-gray-500">
                                No absence records found
                            </td>
                        </tr> -->
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
</div>

<!-- Edit Modal -->
<div id="editModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="absenceManagement-editModal-title">
    <div id="editModalContent" class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
        <div class="mt-3">
            <h3 class="ui-modal-title text-lg font-medium leading-6 text-gray-900 mb-4" id="absenceManagement-editModal-title">Update Absence Record</h3>
            <form method="POST">
                <input type="hidden" name="action_update" value="1">
                <input type="hidden" name="absence_id" id="edit_absence_id">
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                    <select name="status" id="edit_status" class="w-full border rounded px-3 py-2">
                        <option value="Recorded">Recorded</option>
                        <option value="Reviewed">Reviewed</option>
                        <option value="Approved">Approved</option>
                        <option value="Rejected">Rejected</option>
                        <option value="Excused">Excused</option>
                    </select>
                </div>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Absence Type</label>
                    <select name="absence_type" id="edit_absence_type" class="w-full border rounded px-3 py-2">
                        <option value="Unexcused">Unexcused</option>
                        <option value="Excused">Excused</option>
                        <option value="Sick-No-Cert">Sick (No Cert)</option>
                        <option value="Emergency">Emergency</option>
                        <option value="Approved Leave">Approved Leave</option>
                    </select>
                </div>
                
                <div class="mb-4">
                    <label class="flex items-center">
                        <input type="checkbox" name="penalty_applied" id="edit_penalty" value="1" class="mr-2">
                        <span class="text-sm text-gray-700">Apply Penalty</span>
                    </label>
                </div>
                
                <div class="mb-4" id="deduction_amount_div">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Deduction Amount (₱)</label>
                    <input type="number" step="0.01" name="deducted_amount" id="edit_deducted_amount" class="w-full border rounded px-3 py-2">
                </div>
                
                <div class="ui-modal-footer flex justify-end space-x-2">
                    <button type="button" onclick="closeEditModal()" class="ui-button ui-button-secondary bg-gray-300 text-gray-700 px-4 py-2 rounded hover:bg-gray-400" data-ui-modal-close="" aria-label="Cancel">
                        Cancel
                    </button>
                    <button type="submit" class="ui-button ui-button-primary bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
                        Update
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Create Modal -->
<div id="createModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="absenceManagement-createModal-title">
    <div id="createModalContent" class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
        <div class="mt-3">
            <h3 class="ui-modal-title text-lg font-medium leading-6 text-gray-900 mb-4" id="absenceManagement-createModal-title">Add Manual Absence</h3>
            <form method="POST">
                <input type="hidden" name="action_create" value="1">
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Employee</label>
                    <select name="employee_id" required class="w-full border rounded px-3 py-2">
                        <option value="">Select Employee</option>
                        <?php foreach ($employees as $emp): ?>
                            <option value="<?= $emp['employee_id'] ?>">
                                <?= htmlspecialchars($emp['full_name']) ?> (<?= $emp['employee_code'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Absence Date</label>
                    <input type="date" name="absence_date" required class="w-full border rounded px-3 py-2">
                </div>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Absence Type</label>
                    <select name="absence_type" required class="w-full border rounded px-3 py-2">
                        <option value="Unexcused">Unexcused</option>
                        <option value="Excused">Excused</option>
                        <option value="Sick-No-Cert">Sick (No Cert)</option>
                        <option value="Emergency">Emergency</option>
                        <option value="Approved Leave">Approved Leave</option>
                    </select>
                </div>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Reason</label>
                    <textarea name="reason" rows="3" class="w-full border rounded px-3 py-2"></textarea>
                </div>
                
                <div class="ui-modal-footer flex justify-end space-x-2">
                    <button type="button" onclick="closeCreateModal()" class="ui-button ui-button-secondary bg-gray-300 text-gray-700 px-4 py-2 rounded hover:bg-gray-400" data-ui-modal-close="" aria-label="Cancel">
                        Cancel
                    </button>
                    <button type="submit" class="ui-button ui-button-primary bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
                        Create
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Run Detection Modal -->
<div id="runModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="absenceManagement-runModal-title">
    <div id="runModalContent" class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
        <div class="mt-3">
            <h3 class="ui-modal-title text-lg font-medium leading-6 text-gray-900 mb-2" id="absenceManagement-runModal-title">Run Absence Detection</h3>
            <p class="text-sm text-gray-600 mb-4">Choose a date range to run detection.</p>
            <div class="grid grid-cols-1 gap-3 mb-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Start Date</label>
                    <input type="date" id="run_start_date" class="w-full border rounded px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">End Date</label>
                    <input type="date" id="run_end_date" class="w-full border rounded px-3 py-2">
                </div>
            </div>
            <div class="ui-modal-footer flex justify-end space-x-2">
                <button type="button" onclick="closeRunModal()" class="ui-button ui-button-secondary bg-gray-300 text-gray-700 px-4 py-2 rounded hover:bg-gray-400" data-ui-modal-close="" aria-label="Cancel">
                    Cancel
                </button>
                <button type="button" onclick="runAbsenceDetectionConfirm()" class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
                    Run Now
                </button>
            </div>
        </div>
    </div>
</div>

<script>
lucide.createIcons();

$(document).ready(function () {
    $('#absencesTable').DataTable({
        pageLength: 25,
        ordering: true,
        searching: true,
        order: [[0, 'desc']]
    });
});

function openEditModal(id, status, type, penalty, deducted) {
    document.getElementById('edit_absence_id').value = id;
    document.getElementById('edit_status').value = status;
    document.getElementById('edit_absence_type').value = type;
    document.getElementById('edit_penalty').checked = penalty == 1;
    document.getElementById('edit_deducted_amount').value = deducted;
    const modal = document.getElementById('editModal');
    const modalContent = document.getElementById('editModalContent');
    modal.classList.remove('hidden');
    setTimeout(() => {
        modalContent.classList.remove('scale-95', 'opacity-0');
        modalContent.classList.add('scale-100', 'opacity-100');
    }, 50);
}

function closeEditModal() {
    const modal = document.getElementById('editModal');
    const modalContent = document.getElementById('editModalContent');
    modalContent.classList.remove('scale-100', 'opacity-100');
    modalContent.classList.add('scale-95', 'opacity-0');
    setTimeout(() => {
        modal.classList.add('hidden');
    }, 200);
}

function openCreateModal() {
    const modal = document.getElementById('createModal');
    const modalContent = document.getElementById('createModalContent');
    modal.classList.remove('hidden');
    setTimeout(() => {
        modalContent.classList.remove('scale-95', 'opacity-0');
        modalContent.classList.add('scale-100', 'opacity-100');
    }, 50);
}

function closeCreateModal() {
    const modal = document.getElementById('createModal');
    const modalContent = document.getElementById('createModalContent');
    modalContent.classList.remove('scale-100', 'opacity-100');
    modalContent.classList.add('scale-95', 'opacity-0');
    setTimeout(() => {
        modal.classList.add('hidden');
    }, 200);
}

function openRunModal() {
    const modal = document.getElementById('runModal');
    const modalContent = document.getElementById('runModalContent');
    const defaultDate = '<?= date('Y-m-d', strtotime('-1 day')) ?>';
    document.getElementById('run_start_date').value = defaultDate;
    document.getElementById('run_end_date').value = defaultDate;
    modal.classList.remove('hidden');
    setTimeout(() => {
        modalContent.classList.remove('scale-95', 'opacity-0');
        modalContent.classList.add('scale-100', 'opacity-100');
    }, 50);
}

function closeRunModal() {
    const modal = document.getElementById('runModal');
    const modalContent = document.getElementById('runModalContent');
    modalContent.classList.remove('scale-100', 'opacity-100');
    modalContent.classList.add('scale-95', 'opacity-0');
    setTimeout(() => {
        modal.classList.add('hidden');
    }, 200);
}

function runAbsenceDetectionConfirm() {
    const startDate = document.getElementById('run_start_date').value;
    const endDate = document.getElementById('run_end_date').value;
    if (!startDate || !endDate) {
        const message = 'Please select start and end dates';
        window.location.href = `absenceManagement.php?flash_message=${encodeURIComponent(message)}`;
        return;
    }
    fetch(`cronjobAbsence.php?run_cron=1&action=range&start_date=${startDate}&end_date=${endDate}`, {
        method: 'GET'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            const message = Number(data.detected) > 0
                ? `✅ Absence detection completed: ${data.detected} absences found`
                : '✅ Absence detection completed. No new absences found.';
            window.location.href = `absenceManagement.php?flash_message=${encodeURIComponent(message)}`;
        } else {
            const message = `Error: ${data.error || 'Unknown error'}`;
            window.location.href = `absenceManagement.php?flash_message=${encodeURIComponent(message)}`;
        }
    })
    .catch(error => {
        console.error(error);
        const message = 'Error running detection';
        window.location.href = `absenceManagement.php?flash_message=${encodeURIComponent(message)}`;
    })
    .finally(() => {
        closeRunModal();
    });
}

// Show/hide deduction amount based on penalty checkbox
document.getElementById('edit_penalty')?.addEventListener('change', function() {
    document.getElementById('deduction_amount_div').style.display = this.checked ? 'block' : 'block';
});

// Close modals when clicking outside
window.onclick = function(event) {
    if (event.target.classList.contains('bg-black')) {
        closeEditModal();
        closeCreateModal();
        closeRunModal();
    }
}
</script>

</body>
</html>
