<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_errors', 0); // hide warnings
header('Content-Type: application/json');

// Include heartbeat file
require_once '../config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('TimeSheet');

session_start();

use Mpdf\Mpdf;
require_once __DIR__ . '/../vendor/autoload.php';

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// Get session info

$roles = $_SESSION['roles'] ?? 'Employee';
$roleArray = explode(',', $roles);
$role = trim($roleArray[0]);

$userName = $_SESSION['user_name'] ?? 'Guest';
$userId = $_SESSION['user_id'] ?? null;
$employeeId = $_SESSION['employee_id'] ?? null;
$userDepartmentId = $_SESSION['department_id'] ?? null;

// Can edit timesheets?
$canEdit = in_array($role, ['Admin','Manager']);


date_default_timezone_set('Asia/Manila');

// DB connections
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;
include __DIR__ . '/../dbconnection/mainDb.php';
$mainConn = $conn;

// Auto-sync daily timesheet
// ✅ Auto-sync daily timesheet (with Overnight Shift Handling)
$syncSql = "
INSERT INTO hr3_maindbhr3.timesheet (
    timesheet_id, user_id, schedule_id, period_start, period_end,
    total_hours, break_hours, overtime_hours, undertime_hours, status
)
SELECT 
    UUID(),
    a.user_id,
    a.schedule_id,
    DATE(a.clock_in) AS period_start,
    DATE(a.clock_in) AS period_end,

    -- ✅ Actual total hours worked
    ROUND(SUM(a.hours_worked), 2) AS total_hours,

    -- ✅ Total break hours (in decimal)
    IFNULL(SUM(TIMESTAMPDIFF(MINUTE, a.break_in, a.break_out)) / 60, 0) AS break_hours,

    -- ✅ Compute shift duration in hours (handles overnight)
    ROUND(SUM(
        CASE 
            WHEN a.hours_worked > (
                (TIME_TO_SEC(
                    TIMEDIFF(
                        IF(s.end_time < s.start_time, ADDTIME(s.end_time, '24:00:00'), s.end_time),
                        s.start_time
                    )
                ) / 60 - IFNULL(s.break_minutes, 0)
                ) / 60
            )
            THEN a.hours_worked - (
                (TIME_TO_SEC(
                    TIMEDIFF(
                        IF(s.end_time < s.start_time, ADDTIME(s.end_time, '24:00:00'), s.end_time),
                        s.start_time
                    )
                ) / 60 - IFNULL(s.break_minutes, 0)
                ) / 60
            )
            ELSE 0
        END
    ), 2) AS overtime_hours,

    -- ✅ Compute Undertime hours
    ROUND(SUM(
        CASE 
            WHEN a.hours_worked < (
                (TIME_TO_SEC(
                    TIMEDIFF(
                        IF(s.end_time < s.start_time, ADDTIME(s.end_time, '24:00:00'), s.end_time),
                        s.start_time
                    )
                ) / 60 - IFNULL(s.break_minutes, 0)
                ) / 60
            )
            THEN (
                (TIME_TO_SEC(
                    TIMEDIFF(
                        IF(s.end_time < s.start_time, ADDTIME(s.end_time, '24:00:00'), s.end_time),
                        s.start_time
                    )
                ) / 60 - IFNULL(s.break_minutes, 0)
                ) / 60
            ) - a.hours_worked
            ELSE 0
        END
    ), 2) AS undertime_hours,

    'Pending' AS status

FROM hr3_maindbhr3.attendance a
LEFT JOIN hr3_maindbhr3.employee_schedules es ON a.schedule_id = es.schedule_id
LEFT JOIN hr3_maindbhr3.shifts s ON es.shift_id = s.shift_id
WHERE a.clock_in IS NOT NULL
GROUP BY a.user_id, a.schedule_id, DATE(a.clock_in)
ON DUPLICATE KEY UPDATE
    schedule_id = VALUES(schedule_id),
    total_hours = VALUES(total_hours),
    break_hours = VALUES(break_hours),
    overtime_hours = VALUES(overtime_hours),
    undertime_hours = VALUES(undertime_hours),
    updated_at = NOW();
";


$mainConn->query($syncSql);

// Handle single Approve/Reject
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['timesheet_action'], $_POST['timesheet_id'])) {
    $timesheet_id = $_POST['timesheet_id'];
    $action = $_POST['timesheet_action'];

    $stmt = $mainConn->prepare("UPDATE timesheet SET status = ? WHERE timesheet_id = ?");
    $stmt->bind_param('ss', $action, $timesheet_id);
    $stmt->execute();
}

// Handle bulk Approve/Reject
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'], $_POST['timesheet_ids'])) {
    $bulk_action = $_POST['bulk_action'];
    $ids = $_POST['timesheet_ids'];

    if (!empty($ids) && in_array($bulk_action, ['Approved', 'Rejected'])) {
        $escaped_ids = array_map(function($id) use ($mainConn) {
            return "'" . $mainConn->real_escape_string($id) . "'";
        }, $ids);
        $ids_list = implode(',', $escaped_ids);
        $mainConn->query("UPDATE timesheet SET status='$bulk_action' WHERE timesheet_id IN ($ids_list)");
    }
}
// ==========================
// APPLY APPROVED LEAVE TO TIMESHEET
// ==========================
$leaveSql = "
SELECT 
    lr.leave_request_id,
    e.user_id,               -- ✅ CORRECT FOR TIMESHEET
    lr.start_date,
    lr.end_date,
    lt.leave_name,
    lt.is_paid
FROM hr3_maindbhr3.leave_requests lr
JOIN hr3_employeedbhr3.employees e 
    ON lr.employee_id = e.employee_id
JOIN hr3_maindbhr3.leave_types lt 
    ON lr.leave_type_id = lt.leave_type_id
WHERE lr.status = 'Approved'
";

$leaveRes = $mainConn->query($leaveSql);

if ($leaveRes && $leaveRes->num_rows > 0) {

    while ($leave = $leaveRes->fetch_assoc()) {

        // ✅ USE user_id (NOT employee_id)
        $userIdTS = $leave['user_id'];
        if (empty($userIdTS)) continue; // safety check

        $start = strtotime($leave['start_date']);
        $end   = strtotime($leave['end_date']);
        $leaveName = $leave['leave_name'];
        $isPaid = (int)$leave['is_paid'];

        // Company standard hours
        $paidHours = $isPaid ? 8 : 0;

        for ($date = $start; $date <= $end; $date = strtotime('+1 day', $date)) {

            // OPTIONAL: Skip weekends
            if (date('N', $date) >= 6) continue;

            $workDate = date('Y-m-d', $date);
            $remarks = $leaveName . ($isPaid ? ' (Paid)' : ' (Unpaid)');

            // Check if timesheet already exists
            $stmtCheck = $mainConn->prepare("
                SELECT timesheet_id, remarks 
                FROM timesheet
                WHERE user_id = ?
                  AND period_start = ?
            ");
            $stmtCheck->bind_param("ss", $userIdTS, $workDate);
            $stmtCheck->execute();
            $existing = $stmtCheck->get_result()->fetch_assoc();
            $stmtCheck->close();

            if ($existing) {
                // Only override empty or existing leave records
                if ($existing['remarks'] === null || str_contains($existing['remarks'], 'Leave')) {
                    $stmtUpdate = $mainConn->prepare("
                        UPDATE timesheet
                        SET total_hours = ?,
                            overtime_hours = 0,
                            undertime_hours = 0,
                            break_hours = 0,
                            status = 'Approved',
                            remarks = ?
                        WHERE timesheet_id = ?
                    ");
                    $stmtUpdate->bind_param(
                        "dss",
                        $paidHours,
                        $remarks,
                        $existing['timesheet_id']
                    );
                    $stmtUpdate->execute();
                    $stmtUpdate->close();
                }
            } else {
                // Insert new leave timesheet
                $stmtInsert = $mainConn->prepare("
                    INSERT INTO timesheet
                    (timesheet_id, user_id, schedule_id, period_start, period_end,
                     total_hours, break_hours, overtime_hours, undertime_hours,
                     late_minutes, break_violation, status, remarks, created_at)
                    VALUES
                    (UUID(), ?, NULL, ?, ?, ?, 0, 0, 0, 0, 0, 'Approved', ?, NOW())
                ");

                $stmtInsert->bind_param(
                    "sssds",
                    $userIdTS,
                    $workDate,
                    $workDate,
                    $paidHours,
                    $remarks
                );

                $stmtInsert->execute();
                $stmtInsert->close();
            }
        }
    }
}

// --- FILTERS ---
$filters = [];

// Employees: only their own
if ($role === 'Employee') {
    $filters[] = "t.user_id = '" . $mainConn->real_escape_string($userId) . "'";
}

// Managers: only employees in their department
elseif ($role === 'Manager' && $userDepartmentId) {
    $filters[] = "e.department_id = '" . $mainConn->real_escape_string($userDepartmentId) . "'";
}

// Admin: no restriction

// Additional GET filters
if (!empty($_GET['employee_name'])) {
    $filters[] = "CONCAT(e.first_name,' ',e.last_name) LIKE '%".$mainConn->real_escape_string($_GET['employee_name'])."%'";
}
if (!empty($_GET['department'])) {
    $filters[] = "e.department_id = '".$mainConn->real_escape_string($_GET['department'])."'";
}
if (!empty($_GET['position'])) {
    $filters[] = "e.position_id = '".$mainConn->real_escape_string($_GET['position'])."'";
}
if (!empty($_GET['status'])) {
    $filters[] = "t.status = '".$mainConn->real_escape_string($_GET['status'])."'";
}
if (!empty($_GET['start_date']) && !empty($_GET['end_date'])) {
    $filters[] = "t.period_start BETWEEN '".$mainConn->real_escape_string($_GET['start_date'])."' AND '".$mainConn->real_escape_string($_GET['end_date'])."'";
}

$where = !empty($filters) ? "WHERE ".implode(" AND ", $filters) : "";

// Fetch timesheets
$sql = "
SELECT 
    t.*, 
    CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
    d.name AS department_name,
    p.title AS position_title
FROM hr3_maindbhr3.timesheet t
INNER JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
$where
ORDER BY t.period_start DESC
";

$res = $mainConn->query($sql);


// Fetch all departments and positions
$deptRes = $mainConn->query("SELECT department_id, name FROM hr3_employeedbhr3.departments");
$posRes = $mainConn->query("SELECT position_id, title FROM hr3_employeedbhr3.positions");
// Function to generate PDF HTML
function generateTimesheetHTML($res) {
    $totalWorkedHours = 0;

    $html = '
    <div style="text-align:center; margin-bottom:20px;">
        <img src="../picture/logo2.png" style="width:100px; height:auto; margin-bottom:10px;">
        <div style="font-size:18px; font-weight:bold;">ATIÉRA Hotel and Restaurant</div>
    </div>

    <h2 style="text-align:center; margin-bottom:15px;">Timesheet Report</h2>

    <table border="1" cellpadding="6" cellspacing="0" width="100%" style="border-collapse:collapse; font-size:11px;">
        <thead>
            <tr style="background-color:#f2f2f2;">
                <th>Employee</th>
                <th>Department</th>
                <th>Position</th>
                <th>Period</th>
                <th>Total Hours</th>
                <th>Overtime</th>
                <th>Undertime</th>
                <th>Break</th>
                <th>Status</th>
                <th>Remarks</th>
            </tr>
        </thead>
        <tbody>';


     if ($res && $res->num_rows > 0) {
        while ($row = $res->fetch_assoc()) {

            $totalHours = floatval($row['total_hours']);
            $totalWorkedHours += $totalHours;

            $hours = floor($totalHours);
            $minutes = round(($totalHours - $hours) * 60);

            $html .= '<tr>
                <td>'.htmlspecialchars($row['employee_name']).'</td>
                <td>'.htmlspecialchars($row['department_name'] ?? 'N/A').'</td>
                <td>'.htmlspecialchars($row['position_title'] ?? 'N/A').'</td>
                <td>'.htmlspecialchars($row['period_start']).' → '.htmlspecialchars($row['period_end']).'</td>
                <td>'.$hours.' hrs '.$minutes.' mins</td>
                <td>'.number_format($row['overtime_hours'], 2).' hrs</td>
                <td>'.number_format($row['undertime_hours'], 2).' hrs</td>
                <td>'.number_format($row['break_hours'], 2).' hrs</td>
                <td>'.htmlspecialchars($row['status']).'</td>
                <td>'.htmlspecialchars($row['remarks'] ?? '').'</td>
            </tr>';
        }
    } else {
        $html .= '<tr>
            <td colspan="10" style="text-align:center;">No records found</td>
        </tr>';
    }


    $html .= '</tbody></table>';

    // Add cumulative total hours at the bottom
    $totalHrs = floor($totalWorkedHours);
    $totalMins = round(($totalWorkedHours - $totalHrs) * 60);

    $html .= '<p style="text-align:right; font-weight:bold; margin-top:10px;">
                Total Hours Worked: '.$totalHrs.' hrs '.$totalMins.' mins
              </p>';

    return $html;
}


// --- HANDLE PDF VIEW ---
if(isset($_GET['view_pdf'])){
    $html = generateTimesheetHTML($res);

    // Add buttons inside the PDF view (optional)
    $html .= '
    <div style="margin-top:20px; text-align:center;">
        <a href="timesheet.php" style="padding:8px 15px; background:#3490dc; color:#fff; text-decoration:none; border-radius:4px;">Back</a>
    </div>';

    // --- GET PDF PASSWORD ---
    $reportName = "Timesheet Report"; // Report name in your DB
    $password = '';
    $stmtPass = $conn->prepare("SELECT password, is_protected FROM report_passwords WHERE report_name = ? LIMIT 1");
    $stmtPass->bind_param("s", $reportName);
    $stmtPass->execute();
    $resultPass = $stmtPass->get_result();
    if ($rowPass = $resultPass->fetch_assoc()) {
        if ($rowPass['is_protected']) {
            $password = $rowPass['password'];
        }
    }
    $stmtPass->close();

    // --- GENERATE PDF ---
    $mpdf = new Mpdf([
        'format'=>'A4',
        'margin_left'=>10,
        'margin_right'=>10,
        'margin_top'=>15,
        'margin_bottom'=>15,
        'tempDir'=>__DIR__.'/../tmp'
    ]);

    // Apply password if protected
    if (!empty($password)) {
        $mpdf->SetProtection(['print','copy'], $password, $password);
    }

    $mpdf->WriteHTML($html);
    $mpdf->Output('timesheet_report.pdf','I'); // Inline view
    exit;
}

// --- HANDLE PDF DOWNLOAD ---
if(isset($_GET['download_pdf'])){
    $html = generateTimesheetHTML($res);

    // --- GET PDF PASSWORD ---
    $reportName = "Timesheet Report";
    $password = '';
    $stmtPass = $conn->prepare("SELECT password, is_protected FROM report_passwords WHERE report_name = ? LIMIT 1");
    $stmtPass->bind_param("s", $reportName);
    $stmtPass->execute();
    $resultPass = $stmtPass->get_result();
    if ($rowPass = $resultPass->fetch_assoc()) {
        if ($rowPass['is_protected']) {
            $password = $rowPass['password'];
        }
    }
    $stmtPass->close();

    // --- GENERATE PDF ---
    $mpdf = new Mpdf([
        'format'=>'A4',
        'margin_left'=>10,
        'margin_right'=>10,
        'margin_top'=>15,
        'margin_bottom'=>15,
        'tempDir'=>__DIR__.'/../tmp'
    ]);

    if (!empty($password)) {
        $mpdf->SetProtection(['print','copy'], $password, $password);
    }

    $mpdf->WriteHTML($html);

    // Use current date in filename
    $filename = 'Timesheet_Report_' . date("Y-m-d") . '.pdf';
    $mpdf->Output($filename, 'D'); // Force download
    exit;
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Timesheet | View Timesheet</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link rel="icon" type="image/png" href="../picture/logo2.png" />
<script>
document.addEventListener("DOMContentLoaded", function () {
    lucide.createIcons();
});
</script>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
    <?php include '../sidebar.php'; ?>
    <div class="flex-1 flex flex-col overflow-y-auto">
        <main class="p-6 space-y-4">
            <div class="flex items-center justify-between border-b">
                <h2 class="text-xl font-semibold text-gray-800">Timesheet</h2>
                <?php include '../profile.php'; ?>
            </div>

            <?php include 'timesheetnavbar.php'; ?>

         <div class="bg-white shadow-md rounded-2xl p-6 md:p-10 w-full mx-auto mt-6 mb-10">
    <div class="max-w-7xl mx-auto">
        <h1 class="text-2xl font-bold mb-4 flex items-center gap-2">
            <i data-lucide="clock"></i>
            Timesheet Management (<?= htmlspecialchars($role) ?>)
        </h1>

        <?php $canEdit = in_array($role, ['Manager', 'Admin']); ?>
        
<?php
// Current role
$roles = $_SESSION['roles'] ?? 'Employee';
$roleArray = explode(',', $roles);
$role = trim($roleArray[0]);

// Manager's department
$userDeptId = $_SESSION['department_id'] ?? '';

// Filters from GET
$employeeName   = $_GET['employee_name'] ?? '';
$selectedDept   = $_GET['department'] ?? ($role=='Manager' ? $userDeptId : '');
$selectedPos    = $_GET['position'] ?? '';
$selectedStatus = $_GET['status'] ?? '';
$startDate      = $_GET['start_date'] ?? '';
$endDate        = $_GET['end_date'] ?? '';
?>

<?php
// For admin, fetch all positions
if ($role === 'Admin') {
    $posSql = "SELECT position_id, title FROM hr3_employeedbhr3.positions";
} else {
    // Manager: fetch only positions of employees in their department
    $posSql = "
        SELECT DISTINCT p.position_id, p.title
        FROM hr3_employeedbhr3.positions p
        JOIN hr3_employeedbhr3.employees e 
          ON e.position_id = p.position_id
        WHERE e.department_id = ?
    ";
}
$posStmt = $empConn->prepare($posSql);
if ($role !== 'Admin') {
    $posStmt->bind_param("s", $userDeptId);
}
$posStmt->execute();
$posRes = $posStmt->get_result();
?>

<?php if (in_array($role, ['Admin', 'Manager'])): ?>
<form method="GET" class="mb-6 flex flex-wrap gap-2 items-end" id="filterForm">

    <!-- Employee Name -->
    <div class="flex flex-col">
        <label class="text-sm">Employee</label>
        <input type="text" 
               name="employee_name" 
               class="border rounded px-2 py-1 w-full md:w-48" 
               placeholder="Type employee..." 
               value="<?= htmlspecialchars($employeeName) ?>">
    </div>

    <!-- Department -->
    <div class="flex flex-col">
        <label class="text-sm">Department</label>
        <select name="department" class="border rounded px-2 py-1 w-full md:w-48" onchange="this.form.submit()" <?= $role=='Manager' ? 'disabled' : '' ?>>
            <option value="">All</option>
            <?php 
            if ($deptRes) {
                $deptRes->data_seek(0);
                while($dept = $deptRes->fetch_assoc()):
                    // Managers only see their own department
                    if ($role=='Manager' && $dept['department_id'] != $userDeptId) continue;
                    $isSelected = $selectedDept==$dept['department_id'] ? 'selected' : '';
            ?>
                <option value="<?= $dept['department_id'] ?>" <?= $isSelected ?>>
                    <?= htmlspecialchars($dept['name']) ?>
                </option>
            <?php endwhile; } ?>
        </select>

        <?php if ($role=='Manager'): ?>
            <input type="hidden" name="department" value="<?= htmlspecialchars($userDeptId) ?>">
        <?php endif; ?>
    </div>

    <!-- Position -->
    <div class="flex flex-col">
        <label class="text-sm">Position</label>
       <select name="position" class="border rounded px-2 py-1 w-full md:w-48" onchange="this.form.submit()">
    <option value="">All</option>
    <?php while($pos = $posRes->fetch_assoc()): ?>
        <option value="<?= $pos['position_id'] ?>" <?= $selectedPos == $pos['position_id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($pos['title']) ?>
        </option>
    <?php endwhile; ?>
</select>

    </div>

    <!-- Status -->
    <div class="flex flex-col">
        <label class="text-sm">Status</label>
        <select name="status" class="border rounded px-2 py-1 w-full md:w-36" onchange="this.form.submit()">
            <option value="">All</option>
            <option value="Pending" <?= $selectedStatus=='Pending'?'selected':'' ?>>Pending</option>
            <option value="Approved" <?= $selectedStatus=='Approved'?'selected':'' ?>>Approved</option>
            <option value="Rejected" <?= $selectedStatus=='Rejected'?'selected':'' ?>>Rejected</option>
        </select>
    </div>

    <!-- Start Date -->
    <div class="flex flex-col">
        <label class="text-sm">Start Date</label>
        <input type="date" name="start_date" class="border rounded px-2 py-1 w-full md:w-40" value="<?= htmlspecialchars($startDate) ?>" onchange="this.form.submit()">
    </div>

    <!-- End Date -->
    <div class="flex flex-col">
        <label class="text-sm">End Date</label>
        <input type="date" name="end_date" class="border rounded px-2 py-1 w-full md:w-40" value="<?= htmlspecialchars($endDate) ?>" onchange="this.form.submit()">
    </div>

    <!-- Buttons -->
    <div class="flex flex-col gap-1">
        <button type="submit" name="view_pdf" value="1" class="bg-green-500 text-white px-3 py-1 rounded w-full md:w-auto" onclick="this.form.target='_blank';">
            View PDF
        </button>
        <a href="<?= strtok($_SERVER['REQUEST_URI'], '?') ?>" class="bg-gray-500 text-white px-3 py-1 rounded w-full md:w-auto text-center">Clear Filters</a>
    </div>
</form>
<?php endif; ?>

<script>
// Auto-submit employee text field after typing (debounce 500ms)
let typingTimer;
document.getElementById("employeeInput").addEventListener("keyup", function() {
    clearTimeout(typingTimer);
    typingTimer = setTimeout(() => {
        document.getElementById("filterForm").submit();
    }, 1000);
});
</script>


        <!-- BULK ACTION -->
        <?php if ($canEdit): ?>
        <form method="POST">
            <div class="mb-4 flex flex-wrap gap-2 items-center">
                <select name="bulk_action" class="border rounded px-2 py-1">
                    <option value="">Bulk Action</option>
                    <option value="Approved">Approve Selected</option>
                    <option value="Rejected">Reject Selected</option>
                </select>
                <button type="submit" class="bg-blue-500 text-white px-3 py-1 rounded">Apply</button>
            </div>
        <?php endif; ?>


<!-- TIMESHEET TABLE -->
<h2 class="text-2xl font-bold mb-4">All Timesheets</h2>

<div class="overflow-x-auto">
<table id="timesheetTable" class="min-w-full bg-white border rounded shadow">
    <thead class="bg-gray-100">
        <tr>
            <?php if ($canEdit): ?>
                <th class="py-2 px-3 border text-left text-sm md:text-base">
                    <input type="checkbox" id="select_all">
                </th>
            <?php endif; ?>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Employee</th>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Period</th>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Total Hours</th>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Overtime</th>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Undertime</th>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Break</th>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Status</th>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Remarks</th>

            <th class="py-2 px-3 border text-left text-sm md:text-base">Actions</th>
        </tr>
    </thead>
   <tbody>
    <?php if ($res && $res->num_rows > 0): ?>
        <?php while($row = $res->fetch_assoc()): ?>
            <?php
                $totalHours = floatval($row['total_hours']);
                $hours = floor($totalHours);
                $minutes = round(($totalHours - $hours) * 60);
            ?>
       <tr class="hover:bg-gray-50">
    <?php if ($canEdit): ?>
        <td class="py-2 px-3 border text-sm md:text-base text-center">
            <input type="checkbox" name="timesheet_ids[]" value="<?= $row['timesheet_id'] ?>">
        </td>
    <?php endif; ?>

    <!-- Employee -->
    <td class="py-2 px-3 border text-sm md:text-base">
        <div class="text-gray-800 font-medium"><?= htmlspecialchars($row['employee_name']) ?></div>
        <div class="text-xs text-gray-500">
            <?= htmlspecialchars($row['department_name'] ?? 'N/A') ?> • <?= htmlspecialchars($row['position_title'] ?? 'N/A') ?>
        </div>
    </td>

    <!-- Period -->
    <td class="py-2 px-3 border text-sm md:text-base">
        <?= htmlspecialchars($row['period_start']) ?> → <?= htmlspecialchars($row['period_end']) ?>
    </td>

    <!-- Total Hours -->
    <td class="py-2 px-3 border text-sm md:text-base">
        <?php
            $totalHours = floatval($row['total_hours']);
            $hours = floor($totalHours);
            $minutes = round(($totalHours - $hours) * 60);
        ?>
        <?= $hours ?> hrs <?= $minutes ?> mins
    </td>

    <!-- Overtime -->
    <td class="py-2 px-3 border text-green-600 text-sm md:text-base">
        <?= $row['overtime_hours'] ?? 0 ?> hrs
    </td>

    <!-- Undertime -->
    <td class="py-2 px-3 border text-red-600 text-sm md:text-base">
        <?= $row['undertime_hours'] ?? 0 ?> hrs
    </td>

    <!-- Break -->
    <td class="py-2 px-3 border text-sm md:text-base">
        <?= $row['break_hours'] ?? 0 ?> hrs
    </td>

    <!-- Status -->
 <td class="py-2 px-3 border text-sm md:text-base">
    <span class="status-text px-2 py-1 rounded-full text-xs font-medium 
        <?= $row['status']=='Approved' ? 'bg-green-100 text-green-700' : 
           ($row['status']=='Rejected' ? 'bg-red-100 text-red-700' : 'bg-yellow-100 text-yellow-700') ?>">
        <?= htmlspecialchars($row['status']) ?>
    </span>
</td>


    <!-- Remarks -->
    <td class="py-2 px-3 border text-sm md:text-base">
        <?= htmlspecialchars($row['remarks'] ?? '') ?>
    </td>
<td class="py-2 px-3 border text-sm md:text-base">
    <?php 
        // Determine if this timesheet is finalized
        $isFinal = in_array($row['status'], ['Approved', 'Rejected']);
    ?>

    <?php if ($canEdit): ?>
        <div class="flex items-center justify-center space-x-2">

            <!-- Approve Button -->
            <button type="button"
                class="approve-btn p-3 rounded flex items-center justify-center
                    <?= $isFinal ? 'bg-gray-300 cursor-not-allowed' : 'bg-green-600 hover:bg-green-700 text-white' ?>"
                data-id="<?= $row['timesheet_id'] ?>"
                data-action="Approved"
                title="<?= $isFinal ? 'Already finalized' : 'Approve' ?>"
                <?= $isFinal ? 'disabled' : '' ?>>

                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6"
                     fill="none" viewBox="0 0 24 24"
                     stroke="<?= $isFinal ? '#9ca3af' : 'white' ?>" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                </svg>
            </button>

            <!-- Reject Button -->
            <button type="button"
                class="reject-btn p-3 rounded flex items-center justify-center
                    <?= $isFinal ? 'bg-gray-300 cursor-not-allowed' : 'bg-red-500 hover:bg-red-600 text-white' ?>"
                data-id="<?= $row['timesheet_id'] ?>"
                data-action="Rejected"
                title="<?= $isFinal ? 'Already finalized' : 'Reject' ?>"
                <?= $isFinal ? 'disabled' : '' ?>>

                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6"
                     fill="none" viewBox="0 0 24 24"
                     stroke="<?= $isFinal ? '#9ca3af' : 'white' ?>" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>

        </div>
    <?php else: ?>
        <span class="text-gray-400 text-xs">No Actions</span>
    <?php endif; ?>
</td>


</tr>

        <?php endwhile; ?>
    <?php else: ?>
        <!-- Empty row matching column count -->
        <tr>
          <?php 
    $cols = $canEdit ? 10 : 9; 
    for ($i = 0; $i < $cols; $i++): 
?>
    <td class="py-4 px-3 border text-center text-gray-500">
        <?php if ($i == 0): ?>No timesheet records found.<?php endif; ?>
    </td>
<?php endfor; ?>

        </tr>
    <?php endif; ?>
</tbody>

</table>
</div>

<!-- DataTables Setup -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<script>
$(document).ready(function () {
    $('#timesheetTable').DataTable({
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50, 100],
        ordering: true,
        searching: true,
        columnDefs: [
            { orderable: false, targets: [<?= $canEdit ? '0, 8' : '7' ?>] }
        ]
    });

    // Select All logic
    $('#select_all').on('click', function() {
        $('input[name="timesheet_ids[]"]').prop('checked', this.checked);
    });

    $(document).on('change', 'input[name="timesheet_ids[]"]', function() {
        $('#select_all').prop('checked', $('input[name="timesheet_ids[]"]').length === $('input[name="timesheet_ids[]"]:checked').length);
    });
});

</script>

    <?php if ($role === 'Employee'): ?>
        <?php
            $totalHrs = floor($totalWorkedHours);
            $totalMins = round(($totalWorkedHours - $totalHrs) * 60);
        ?>
        <p class="mt-4 font-bold text-right">
            Total Hours Worked: <?= $totalHrs ?> hrs <?= $totalMins ?> mins
        </p>
    <?php endif; ?>
</div>

<?php if ($canEdit): ?>
</form>
<?php endif; ?>

<!-- ✅ Select All Checkbox -->
<script>
document.getElementById('select_all')?.addEventListener('change', function(e){
    document.querySelectorAll('input[name="timesheet_ids[]"]').forEach(cb => cb.checked = e.target.checked);
});

</script>
<!-- ✅ Approve/Reject Confirmation Modal -->
<div id="actionModal"
     class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50 transition-opacity duration-300">
  <div id="actionModalContent"
       class="bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 id="actionTitle" class="text-lg font-bold mb-4 text-gray-800">Confirm Action</h2>
    <p id="actionMessage" class="mb-6 text-gray-600">
      Are you sure you want to approve this timesheet?
    </p>

    <div class="flex justify-end space-x-3">
      <button onclick="closeActionModal()"
              class="px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700">
        No, Cancel
      </button>
      <button id="confirmActionBtn"
              class="px-4 py-2 rounded text-white font-medium">
        Yes, Confirm
      </button>
    </div>
  </div>
</div>

<script>
let pendingAction = null;
let pendingData = {};

// 🔹 Open Modal with dynamic color and message
function openActionModal(actionType, callback, extraData = {}) {
  const modal = document.getElementById('actionModal');
  const modalContent = document.getElementById('actionModalContent');
  const title = document.getElementById('actionTitle');
  const message = document.getElementById('actionMessage');
  const confirmBtn = document.getElementById('confirmActionBtn');

  // Save callback & data for later confirmation
  pendingAction = callback;
  pendingData = extraData;

  // Set color scheme
  const isApprove = actionType.toLowerCase() === 'approve';
  confirmBtn.className = `px-4 py-2 rounded text-white font-medium transition-colors duration-200 ${
    isApprove ? 'bg-green-600 hover:bg-green-700' : 'bg-red-600 hover:bg-red-700'
  }`;

  // Update modal text
  title.textContent = isApprove ? 'Approve Timesheet' : 'Reject Timesheet';
  message.textContent = `Are you sure you want to ${actionType.toLowerCase()} ${extraData?.count ? extraData.count + ' selected timesheet(s)' : 'this timesheet'}?`;

  // Show modal with animation
  modal.classList.remove('hidden');
  modal.style.opacity = '0';
  modalContent.style.opacity = '0';
  modalContent.style.transform = 'scale(0.9) translateY(10px)';

  requestAnimationFrame(() => {
    modal.style.transition = 'opacity 0.25s ease';
    modalContent.style.transition = 'all 0.25s cubic-bezier(0.4, 0, 0.2, 1)';
    modal.style.opacity = '1';
    modalContent.style.opacity = '1';
    modalContent.style.transform = 'scale(1) translateY(0)';
  });
}

// 🔹 Close Modal
function closeActionModal() {
  const modal = document.getElementById('actionModal');
  const modalContent = document.getElementById('actionModalContent');

  modal.style.transition = 'opacity 0.2s ease';
  modalContent.style.transition = 'all 0.2s ease';
  modal.style.opacity = '0';
  modalContent.style.opacity = '0';
  modalContent.style.transform = 'scale(0.95) translateY(10px)';

  setTimeout(() => modal.classList.add('hidden'), 200);
}

// 🔹 Handle confirm button click
document.getElementById('confirmActionBtn').addEventListener('click', () => {
  if (pendingAction) pendingAction(pendingData);
  closeActionModal();
});


// ✅ SINGLE APPROVE/REJECT AJAX
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.approve-btn, .reject-btn').forEach(button => {
    button.addEventListener('click', function () {
      const timesheetId = this.dataset.id;
      const action = this.dataset.action;
      const row = this.closest('tr');
      const isApprove = action.toLowerCase() === 'approved';

      openActionModal(isApprove ? 'Approve' : 'Reject', async () => {
        this.disabled = true;

        try {
          const response = await fetch('timesheet_action.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
              timesheet_id: timesheetId,
              action: action
            })
          });

          const result = await response.json();

          if (result.status === 'success') {
            const statusCell = row.querySelector('.status-text');
            if (!statusCell) return;

            const newStatus = result.new_status.trim();

            // ✅ UPDATE TEXT
            statusCell.textContent = newStatus;

            // ✅ UPDATE COLOR
            statusCell.className =
              'status-text px-2 py-1 rounded-full text-xs font-medium ' +
              (newStatus === 'Approved'
                ? 'bg-green-100 text-green-700'
                : newStatus === 'Rejected'
                ? 'bg-red-100 text-red-700'
                : 'bg-yellow-100 text-yellow-700');

            // ✨ Highlight row
            row.style.transition = 'background 0.4s';
            row.style.backgroundColor = '#e6fffa';
            setTimeout(() => (row.style.backgroundColor = ''), 600);

            // 🔒 Disable buttons after final action
            row.querySelectorAll('.approve-btn, .reject-btn').forEach(btn => {
              btn.disabled = true;
              btn.classList.add('bg-gray-300', 'cursor-not-allowed');
              btn.classList.remove(
                'bg-green-600',
                'bg-red-500',
                'hover:bg-green-700',
                'hover:bg-red-600'
              );
            });
          } else {
            alert('Error: ' + result.message);
          }
        } catch (err) {
          alert('Request failed: ' + err.message);
        } finally {
          this.disabled = false;
        }
      });
    });
  });
});


// ✅ BULK APPROVE/REJECT AJAX
document.addEventListener('DOMContentLoaded', () => {
  const bulkForm = document.getElementById('bulkForm');
  if (!bulkForm) return;

  bulkForm.addEventListener('submit', function (e) {
    e.preventDefault();

    const action = this.querySelector('select[name="bulk_action"]').value;
    const checkboxes = document.querySelectorAll('input[name="timesheet_ids[]"]:checked');
    const selectedIds = Array.from(checkboxes).map(cb => cb.value);

    if (!action) return alert('Please select a bulk action.');
    if (selectedIds.length === 0) return alert('Please select at least one timesheet.');

    openActionModal(action, async () => {
      try {
        const response = await fetch('timesheet_action.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({
            action: action,
            'timesheet_ids[]': selectedIds
          })
        });

        const result = await response.json();

        if (result.status === 'success') {
          selectedIds.forEach(id => {
            const row = document.querySelector(`input[value="${id}"]`)?.closest('tr');
            if (!row) return;

            const statusCell = row.querySelector('.status-text');
            if (!statusCell) return;

            // ✅ UPDATE TEXT
            statusCell.textContent = action;

            // ✅ UPDATE COLOR
            statusCell.className =
              'status-text px-2 py-1 rounded-full text-xs font-medium ' +
              (action === 'Approved'
                ? 'bg-green-100 text-green-700'
                : 'bg-red-100 text-red-700');

            // ✨ Highlight row
            row.style.transition = 'background 0.4s';
            row.style.backgroundColor = '#e6fffa';
            setTimeout(() => (row.style.backgroundColor = ''), 600);

            // 🔒 Disable buttons
            row.querySelectorAll('.approve-btn, .reject-btn').forEach(btn => {
              btn.disabled = true;
              btn.classList.add('bg-gray-300', 'cursor-not-allowed');
            });
          });

          alert(`✅ ${result.count} timesheet(s) ${action.toLowerCase()} successfully!`);
        } else {
          alert('Error: ' + result.message);
        }
      } catch (err) {
        alert('Request failed: ' + err.message);
      }
    }, { count: selectedIds.length });
  });
});

</script>

    </div>
</body>
</html>
