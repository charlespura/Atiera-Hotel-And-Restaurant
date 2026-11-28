<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
// Include heartbeat file
require_once __DIR__ . '/../../config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('Leave Management');

?>




<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title> Leave | Assign Leave</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>
    document.addEventListener("DOMContentLoaded", () => lucide.createIcons());
    function openDeleteModal(id) {
      document.getElementById("deleteModal").classList.remove("hidden");
      document.getElementById("confirmDeleteId").value = id;
    }
    function closeDeleteModal() {
      document.getElementById("deleteModal").classList.add("hidden");
    }
  </script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>

<body class="h-screen overflow-hidden">

<div class="flex h-full">
  <!-- Sidebar -->
  <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

  <!-- Main -->
  <div class="flex-1 flex flex-col overflow-y-auto">
    <main class="p-6 space-y-4">
      <div class="flex items-center justify-between border-b">
            <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Leave Management | Assign Leave</h2>
        <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
      </div>

      <?php include __DIR__ . '/leavenavbar.php'; ?>

      <div class="bg-white shadow-md rounded-2xl p-8 w-full mx-auto mt-8">




        
<?php
// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, ['Admin', 'Manager'])): 
?>


<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Make sure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$roles = $_SESSION['roles'] ?? 'Employee';
$loggedInUserId = $_SESSION['employee_id'] ?? null;

// DB Connections
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
require_once __DIR__ . '/../../app/Support/form_token.php'; // approve, reject and delete are forms with this token
$shiftConn = $conn;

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

// Department filter for queries
$deptFilter = ($roles === 'Manager' && !empty($userDeptId)) 
    ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."' "
    : "";

// ==========================
// DASHBOARD METRICS
// ==========================

// Total employees
$empCountRes = $empConn->query("
    SELECT COUNT(*) AS total 
    FROM employees e
    " . ($roles === 'Manager' && !empty($userDeptId) ? "WHERE e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : "")
);
$totalEmployees = $empCountRes->fetch_assoc()['total'] ?? 0;

// Total leave requests
$totalLeavesRes = $shiftConn->query("
    SELECT COUNT(*) AS total 
    FROM leave_requests lr
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
    WHERE 1=1 $deptFilter
");
$totalLeaves = $totalLeavesRes->fetch_assoc()['total'] ?? 0;

// Pending leave requests
$pendingLeavesRes = $shiftConn->query("
    SELECT COUNT(*) AS total 
    FROM leave_requests lr
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
    WHERE lr.status='Pending' $deptFilter
");
$pendingLeaves = $pendingLeavesRes->fetch_assoc()['total'] ?? 0;

// Approved leave requests
$approvedLeavesRes = $shiftConn->query("
    SELECT COUNT(*) AS total 
    FROM leave_requests lr
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
    WHERE lr.status='Approved' $deptFilter
");
$approvedLeaves = $approvedLeavesRes->fetch_assoc()['total'] ?? 0;

// Rejected leave requests
$rejectedLeavesRes = $shiftConn->query("
    SELECT COUNT(*) AS total 
    FROM leave_requests lr
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
    WHERE lr.status='Rejected' $deptFilter
");
$rejectedLeaves = $rejectedLeavesRes->fetch_assoc()['total'] ?? 0;

// Upcoming leaves (from today)
$today = date("Y-m-d");
$upcomingLeavesRes = $shiftConn->prepare("
    SELECT COUNT(*) AS total 
    FROM leave_requests lr
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
    WHERE lr.start_date >= ? AND lr.status='Approved' $deptFilter
");
$upcomingLeavesRes->bind_param("s", $today);
$upcomingLeavesRes->execute();
$upcomingLeavesData = $upcomingLeavesRes->get_result()->fetch_assoc();
$upcomingLeaves = $upcomingLeavesData['total'] ?? 0;
$upcomingLeavesRes->close();
?>

<!-- Dashboard Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mt-6">

    <!-- Total Employees -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Total Employees</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $totalEmployees ?></p>
        </div>
        <i data-lucide="users" class="w-10 h-10 text-blue-500"></i>
    </div>

    <!-- Total Leave Requests -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Total Leave Requests</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $totalLeaves ?></p>
        </div>
        <i data-lucide="file-text" class="w-10 h-10 text-purple-500"></i>
    </div>

    <!-- Pending Leaves -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Pending Leaves</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $pendingLeaves ?></p>
        </div>
        <i data-lucide="clock" class="w-10 h-10 text-yellow-500"></i>
    </div>

    <!-- Approved Leaves -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Approved Leaves</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $approvedLeaves ?></p>
        </div>
        <i data-lucide="check-circle" class="w-10 h-10 text-green-500"></i>
    </div>

    <!-- Rejected Leaves -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Rejected Leaves</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $rejectedLeaves ?></p>
        </div>
        <i data-lucide="x-circle" class="w-10 h-10 text-red-500"></i>
    </div>

    <!-- Upcoming Leaves -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Upcoming Leaves</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $upcomingLeaves ?></p>
        </div>
        <i data-lucide="calendar" class="w-10 h-10 text-indigo-500"></i>
    </div>

</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
    lucide.createIcons();
});
</script>


<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Make sure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// Always set these before using them
$roles = $_SESSION['roles'] ?? 'Employee';          
$loggedInUserId = $_SESSION['employee_id'] ?? null; 
$loggedInUserName = $_SESSION['user_name'] ?? 'Guest';
$approver = $loggedInUserId; // keep for consistency

error_reporting(E_ALL);

// DB Connections
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn;

// ==========================
// MESSAGE FEEDBACK
// ==========================
$message = '';
$messageType = '';

// ==========================
// ADD LEAVE REQUEST
// ==========================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_leave_request'])) {

    $employee_id = $_POST['employee_id'] ?? '';
    $leave_type_id = isset($_POST['leave_type_id']) ? intval($_POST['leave_type_id']) : 0;
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $reason = isset($_POST['reason']) ? trim($_POST['reason']) : '';
    // Half-day leave: one date, morning (AM) or afternoon (PM), counts as 0.5 day.
    $half_day = in_array($_POST['half_day'] ?? '', ['AM', 'PM'], true) ? $_POST['half_day'] : null;
    if ($half_day) {
        $end_date = $start_date;
    }
    
    // Handle attachment
    $attachmentPath = null;
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/../uploads/leave_attachments/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $filename = basename($_FILES['attachment']['name']);
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        $newFileName = uniqid() . '.' . $ext;
        $targetFile = $uploadDir . $newFileName;

        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $targetFile)) {
            $attachmentPath = 'uploads/leave_attachments/' . $newFileName;
        } else {
            $message = "❌ Failed to upload attachment.";
            $messageType = "error";
            $_SESSION['flash_message'] = $message;
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        }
    }

    if (empty($employee_id) || $leave_type_id === 0 || empty($start_date) || empty($end_date)) {
        $message = "Please fill in all required fields.";
        $messageType = "error";
    } else {
        $start_ts = strtotime($start_date);
        $end_ts = strtotime($end_date);
        $today_ts = strtotime(date('Y-m-d'));
        $max_ts = strtotime('+1 year', $today_ts);

        if ($start_ts === false || $end_ts === false) {
            $message = "Invalid start or end date.";
            $messageType = "error";
        } elseif ($start_ts > $max_ts || $end_ts > $max_ts) {
            $message = "Start or end date cannot be more than 1 year from today.";
            $messageType = "error";
        } elseif ($end_ts < $start_ts) {
            $message = "End date cannot be before start date.";
            $messageType = "error";
        } else {
            $days = $half_day ? 0.5 : ($end_ts - $start_ts) / (60*60*24) + 1;

            // Check max days per leave type
            $stmt = $shiftConn->prepare("SELECT max_days_per_year FROM leave_types WHERE leave_type_id=?");
            $stmt->bind_param("i", $leave_type_id);
            $stmt->execute();
            $result = $stmt->get_result()->fetch_assoc();
            $max_days = $result['max_days_per_year'];
            $stmt->close();

            if ($days > $max_days) {
                $message = "Requested leave days ($days) exceed the maximum allowed ($max_days) for this leave type.";
                $messageType = "error";
            } else {
                // ==========================
                // Check employee leave balance
                // ==========================
                $stmt = $shiftConn->prepare("
                    SELECT total_days, used_days 
                    FROM employee_leave_balance 
                    WHERE employee_id = ? AND leave_type_id = ?
                ");
                $stmt->bind_param("si", $employee_id, $leave_type_id);
                $stmt->execute();
                $balanceResult = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$balanceResult) {
                    $message = "No leave balance found for this employee and leave type.";
                    $messageType = "error";
                } else {
                    $remainingDays = $balanceResult['total_days'] - $balanceResult['used_days'];

                    if ($days > $remainingDays) {
                        $message = "Requested leave days ($days) exceed remaining balance ($remainingDays).";
                        $messageType = "error";
                    } else {
                        // Check if logged-in user is admin or manager
                        $isAutoApprove = in_array($roles, ['Admin', 'Manager']);

                        if ($isAutoApprove) {
                            // Auto approve
                            $stmt = $shiftConn->prepare("
                                INSERT INTO leave_requests 
                                (employee_id, leave_type_id, start_date, end_date, half_day, total_days, reason, status, approved_by, approved_date, attachment) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, 'Approved', ?, NOW(), ?)
                            ");
                            $stmt->bind_param("sisssdsss", $employee_id, $leave_type_id, $start_date, $end_date, $half_day, $days, $reason, $loggedInUserId, $attachmentPath);
                        } else {
                            // Regular request (pending)
                            $stmt = $shiftConn->prepare("
                                INSERT INTO leave_requests 
                                (employee_id, leave_type_id, start_date, end_date, half_day, total_days, reason, status, attachment) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending', ?)
                            ");
                            $stmt->bind_param("sisssdss", $employee_id, $leave_type_id, $start_date, $end_date, $half_day, $days, $reason, $attachmentPath);
                        }

                        if ($stmt->execute()) {
                            hr3_leave_requested($stmt->insert_id); // approvers, or the employee when approved at once
                            // Update used_days if auto-approved
                            if ($isAutoApprove) {
                                $stmtUpdate = $shiftConn->prepare("
                                    UPDATE employee_leave_balance 
                                    SET used_days = used_days + ? 
                                    WHERE employee_id = ? AND leave_type_id = ?
                                ");
                                $stmtUpdate->bind_param("dsi", $days, $employee_id, $leave_type_id);
                                $stmtUpdate->execute();
                                $stmtUpdate->close();
                            }

                            $message = $isAutoApprove 
                                ? "Leave request submitted and auto-approved!" 
                                : "Leave request submitted successfully!";
                            $messageType = "success";
                        } else {
                            $message = "Error: " . $shiftConn->error;
                            $messageType = "error";
                        }
                        $stmt->close();
                    }
                }
            }
        }
    }
}

// ==========================
// UPDATE STATUS (Approve/Reject/Cancel)
// A form with the page's token, never a link: a refresh, a double click or the browser history must not
// decide a request again (that deducted the days twice). Only a pending request can be decided.
// ==========================
/** Managers may act only on their own department's requests (same rule as the mobile and chatbot APIs). */
$leaveInScope = static function (string $employeeId) use ($roles, $approver): bool {
    if ($roles === 'Admin') {
        return true;
    }
    $theirs = hr3_employee_info($employeeId)[1] ?? null;
    return $theirs !== null && $theirs === (hr3_employee_info($approver)[1] ?? null);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['leave_action'], $_POST['id'])) {
    $id = intval($_POST['id']);
    $action = $_POST['leave_action'];

    if (!hr3_form_token_valid()) {
        $message = "This form expired. Refresh the page and try again.";
        $messageType = "error";
    } elseif (in_array($action, ['Approved','Rejected','Cancelled'], true)) {
        if ($approver) {
            // ✅ Get leave details first
            $stmt = $shiftConn->prepare("
                SELECT employee_id, leave_type_id, total_days, status, start_date, end_date
                FROM leave_requests 
                WHERE leave_request_id = ?
            ");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $leaveData = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$leaveData || !$leaveInScope((string) $leaveData['employee_id'])) {
                $message = "Leave request not found!";
                $messageType = "error";
            } else {
                $employee_id = $leaveData['employee_id'];
                $leave_type_id = $leaveData['leave_type_id'];
                $days = $leaveData['total_days'];

                // ✅ Status and balance change together, and only while the request is still pending
                $shiftConn->begin_transaction();
                $stmt = $shiftConn->prepare("
                    UPDATE leave_requests 
                    SET status = ?, approved_by = ?, approved_date = NOW() 
                    WHERE leave_request_id = ? AND status = 'Pending'
                ");
                $stmt->bind_param("ssi", $action, $approver, $id);
                $ok = $stmt->execute();
                $changed = $stmt->affected_rows;
                $stmt->close();

                if (!$ok) {
                    $shiftConn->rollback();
                    $message = "Error updating leave request: " . $shiftConn->error;
                    $messageType = "error";
                } elseif ($changed !== 1) {
                    $shiftConn->rollback();
                    $message = "This leave request was already " . strtolower((string) $leaveData['status']) . ". Nothing was changed.";
                    $messageType = "error";
                } else {
                    // ✅ If approved → deduct from balance (a pending request has not used any days yet)
                    if ($action === 'Approved') {
                        $stmtUpdate = $shiftConn->prepare("
                            UPDATE employee_leave_balance 
                            SET used_days = used_days + ? 
                            WHERE employee_id = ? AND leave_type_id = ?
                        ");
                        $stmtUpdate->bind_param("dsi", $days, $employee_id, $leave_type_id);
                        $stmtUpdate->execute();
                        $stmtUpdate->close();
                    }
                    $shiftConn->commit();

                    $message = "Leave request $action successfully!";
                    $messageType = "success";
                    hr3_leave_decided($id); // tell the employee
                    hr3_audit('leave.request.' . ['Approved' => 'approve', 'Rejected' => 'reject', 'Cancelled' => 'cancel'][$action], [
                        'description' => $action . ' leave of ' . hr3_audit_employee_name($employee_id) . ' (' . $leaveData['start_date'] . ' to ' . $leaveData['end_date'] . ', ' . $days . ' day(s))',
                        'details' => ['leave_request_id' => $id, 'employee_id' => $employee_id, 'leave_type_id' => $leave_type_id, 'days' => $days],
                        'before' => ['status' => $leaveData['status']],
                        'after' => ['status' => $action],
                    ]);
                }
            }
        } else {
            $message = "No approver logged in!";
            $messageType = "error";
        }
    }
}



// ==========================
// DELETE REQUEST (a form with the page's token, like the status buttons)
// ==========================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $id = intval($_POST['delete_id']);
    $owner = $shiftConn->prepare("SELECT employee_id FROM leave_requests WHERE leave_request_id = ?");
    $owner->bind_param("i", $id);
    $owner->execute();
    $ownerId = $owner->get_result()->fetch_assoc()['employee_id'] ?? null;
    $owner->close();

    if (!hr3_form_token_valid()) {
        $message = "This form expired. Refresh the page and try again.";
        $messageType = "error";
    } elseif ($ownerId === null || !$leaveInScope((string) $ownerId)) {
        $message = "Leave request not found!";
        $messageType = "error";
    } else {
        $stmt = $shiftConn->prepare("DELETE FROM leave_requests WHERE leave_request_id=?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            $message = "Leave request deleted!";
            $messageType = "success";
        } else {
            $message = "Error deleting request: " . $shiftConn->error;
            $messageType = "error";
        }
        $stmt->close();
    }
}

// ==========================
// FETCH EMPLOYEES & LEAVE TYPES
// ==========================


// Employees (include gender)
$employees = $shiftConn->query("
    SELECT employee_id, first_name, last_name, gender 
    FROM hr3_employeedbhr3.employees 
    ORDER BY first_name
")->fetch_all(MYSQLI_ASSOC);

// Leave Types (include gender)
$leaveTypes = $shiftConn->query("
    SELECT leave_type_id, leave_name, description, max_days_per_year, gender
    FROM leave_types 
    ORDER BY leave_name
")->fetch_all(MYSQLI_ASSOC);

// ==========================
// FETCH LEAVE REQUESTS WITH APPROVER NAMES
// ==========================
$requests = $shiftConn->query("
    SELECT lr.*, lt.leave_name, 
           e.first_name AS emp_first, e.last_name AS emp_last,
           a.first_name AS approver_first, a.last_name AS approver_last
    FROM leave_requests lr
    JOIN leave_types lt ON lr.leave_type_id=lt.leave_type_id
    JOIN hr3_employeedbhr3.employees e ON lr.employee_id=e.employee_id
    LEFT JOIN hr3_employeedbhr3.employees a ON lr.approved_by=a.employee_id
    ORDER BY lr.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

?>
<?php
include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;

$userId    = $_SESSION['user_id'] ?? null;
$roles     = $_SESSION['roles'] ?? 'Employee';
$roleArray = explode(',', $roles);
$role      = trim($roleArray[0]);
$requestedId = isset($_GET['id']) ? intval($_GET['id']) : null;

$userDeptId = null;
if($role === 'Manager'){
    // Get manager's department
    $stmtDept = $mainConn->prepare("SELECT department_id FROM hr3_employeedbhr3.employees WHERE user_id=? LIMIT 1");
    $stmtDept->bind_param("s", $userId);
    $stmtDept->execute();
    $resDept = $stmtDept->get_result();
    if($rowDept = $resDept->fetch_assoc()){
        $userDeptId = $rowDept['department_id'];
    }
    $stmtDept->close();
}

// Build SQL based on role and optional request filter
$sql = "
SELECT lr.leave_request_id, e.first_name AS emp_first, e.last_name AS emp_last,
       lt.leave_name, lr.start_date, lr.end_date, lr.total_days, lr.half_day, lr.status,
       a.first_name AS approver_first, a.last_name AS approver_last, lr.attachment
FROM hr3_maindbhr3.leave_requests lr
JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
LEFT JOIN hr3_employeedbhr3.employees a ON lr.approved_by = a.employee_id
JOIN hr3_maindbhr3.leave_types lt ON lr.leave_type_id = lt.leave_type_id
";


// Build optional filters
$filters = [];
$params = [];
$types = '';

if ($role === 'Manager' && $userDeptId) {
    $filters[] = "e.department_id = ?";
    $params[] = $userDeptId;
    $types .= 's';
}

if ($requestedId) {
    $filters[] = "lr.leave_request_id = ?";
    $params[] = $requestedId;
    $types .= 'i';
}

if (!empty($filters)) {
    $sql .= " WHERE " . implode(" AND ", $filters);
    $stmt = $mainConn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
    } else {
        $res = false;
    }
} else {
    // Admin or other roles without filters
    $res = $mainConn->query($sql);
}

// Fetch results
$requests = [];
if($res && $res->num_rows>0){
    while($row = $res->fetch_assoc()){
        $requests[] = $row;
    }
}
?>

<?php
include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;

$employees = [];
$userId    = $_SESSION['user_id'] ?? null;
$roles     = $_SESSION['roles'] ?? 'Employee';
$roleArray = explode(',', $roles);
$role      = trim($roleArray[0]);

// Get department ID if manager
$userDeptId = null;
if($role === 'Manager'){
    $stmtDept = $mainConn->prepare("SELECT department_id FROM hr3_employeedbhr3.employees WHERE user_id=? LIMIT 1");
    $stmtDept->bind_param("s", $userId);
    $stmtDept->execute();
    $resDept = $stmtDept->get_result();
    if($rowDept = $resDept->fetch_assoc()){
        $userDeptId = $rowDept['department_id'];
    }
    $stmtDept->close();
}

// Fetch employees per role
if($role === 'Admin'){
   $empRes = $mainConn->query("
    SELECT 
        e.employee_id,
        e.first_name,
        e.last_name,
        e.gender
    FROM hr3_employeedbhr3.employees e
    JOIN hr3_employeedbhr3.contract_types ct
        ON ct.contract_type_id = e.contract_type_id
    WHERE ct.name = 'Regular'
    ORDER BY e.first_name
");

} elseif($role === 'Manager' && $userDeptId){
   $stmt = $mainConn->prepare("
    SELECT 
        e.employee_id,
        e.first_name,
        e.last_name,
        e.gender
    FROM hr3_employeedbhr3.employees e
    JOIN hr3_employeedbhr3.contract_types ct
        ON ct.contract_type_id = e.contract_type_id
    WHERE e.department_id = ?
      AND ct.name = 'Regular'
    ORDER BY e.first_name
");
$stmt->bind_param("s", $userDeptId);
$stmt->execute();
$empRes = $stmt->get_result();

}

if(isset($empRes)){
    while($emp = $empRes->fetch_assoc()){
        $employees[] = $emp;
    }
}
?>

        <!-- Feedback Message -->
        <?php if ($message): ?>
        <div class="mb-4 px-4 py-3 rounded-lg text-white <?= $messageType === 'success' ? 'bg-green-500' : 'bg-red-500' ?>">
          <?= htmlspecialchars($message) ?>
        </div>
        <?php endif; ?>



        <!-- Leave Assign -->
<div class="bg-white shadow rounded-2xl p-6">
  <h3 class="text-lg font-semibold mb-4">Assign Leave</h3>
  <form method="POST" enctype="multipart/form-data" class="grid grid-cols-2 gap-4"> <!-- 🔥 enctype required for file upload -->

    <!-- Employee input -->
    <div>
      <label class="block">Employee</label>
      <input type="text" id="employeeInput" name="employee_id" class="w-full border p-2 rounded" placeholder="Type employee name..." autocomplete="off" required>
      <div id="suggestions" class="border rounded mt-1 max-h-40 overflow-auto hidden"></div>
      <p id="employeeGender" class="mt-1 text-sm text-gray-600 hidden"></p>
    </div>

    <!-- Leave Type -->
    <div>
      <label class="block">Leave Type</label>
      <select id="leaveTypeSelect" name="leave_type_id" class="w-full border p-2 rounded" required>
        <option value="">Select Type</option>
        <!-- Options injected by JS -->
      </select>
    </div>

    <!-- Leave Details -->
    <div class="col-span-2 mt-2">
      <div id="leaveDetails" class="p-3 border rounded bg-gray-50 hidden">
        <p><strong>Description:</strong> <span id="leaveDescription"></span></p>
        <p><strong>Days per Year:</strong> <span id="leaveMaxDays"></span></p>
      </div>
    </div>

    <!-- Dates -->
    <div>
      <label class="block">Start Date</label>
      <input type="date" name="start_date" class="w-full border p-2 rounded" required>
    </div>
    <div>
      <label class="block">End Date</label>
      <input type="date" name="end_date" class="w-full border p-2 rounded" required>
    </div>
    <div class="col-span-2">
      <label class="block">Duration</label>
      <select name="half_day" class="w-full border p-2 rounded" data-half-day>
        <option value="">Full day(s)</option>
        <option value="AM">Half day: morning (0.5 day, start date only)</option>
        <option value="PM">Half day: afternoon (0.5 day, start date only)</option>
      </select>
    </div>

    <!-- Reason -->
    <div class="col-span-2">
      <label class="block">Reason</label>
      <textarea name="reason" class="w-full border p-2 rounded"></textarea>
    </div>

    <!-- Attachment -->
    <div class="col-span-2">
      <label class="block">Attachment (optional)</label>
      <input type="file" name="attachment" class="w-full border p-2 rounded" accept=".pdf,.doc,.docx,.jpg,.png">
    </div>

    <!-- Submit -->
    <div class="col-span-2 flex justify-end">
      <button type="submit" name="add_leave_request" class="bg-gray-800 hover:bg-gray-900 text-white hover:text-yellow-500 px-4 py-2 rounded w-full sm:w-auto">
        Assign Leave
      </button>
    </div>
  </form>
</div>

<script>
  // Employees & leave types from PHP
  const employeesData = <?php echo json_encode($employees); ?>; 
  const leaveTypesData = <?php echo json_encode($leaveTypes); ?>; 

  // Elements
  const employeeInputEl = document.getElementById('employeeInput');
  const suggestionsEl = document.getElementById('suggestions');
  const employeeGenderEl = document.getElementById('employeeGender');

  const leaveTypeSelectEl = document.getElementById('leaveTypeSelect');
  const leaveDetailsContainerEl = document.getElementById('leaveDetails');
  const leaveDescriptionEl = document.getElementById('leaveDescription');
  const leaveMaxDaysEl = document.getElementById('leaveMaxDays');

  // ------------------------------
  // Populate leave type dropdown based on gender
  function populateLeaveTypesByGender(empGender) {
    const genderNormalized = (empGender || "Both").toLowerCase().trim();

    leaveTypeSelectEl.innerHTML = '<option value="">Select Type</option>'; // reset options

    let optionsAdded = 0;

    leaveTypesData.forEach(leaveType => {
      const leaveGender = (leaveType.gender || "Both").toLowerCase().trim();

      if (leaveGender === "both" || leaveGender === genderNormalized) {
        const optionEl = document.createElement('option');
        optionEl.value = leaveType.leave_type_id;
        optionEl.textContent = leaveType.leave_name;
        optionEl.dataset.description = leaveType.description;
        optionEl.dataset.maxdays = leaveType.max_days_per_year;
        leaveTypeSelectEl.appendChild(optionEl);
        optionsAdded++;
      }
    });

    // Hide leave details initially
    leaveDetailsContainerEl.classList.add('hidden');
    console.log("Leave options added:", optionsAdded);
  }

  // ------------------------------
  // Employee search suggestions
  employeeInputEl.addEventListener('input', () => {
    const query = employeeInputEl.value.toLowerCase();
    suggestionsEl.innerHTML = '';

    if (!query) {
      suggestionsEl.classList.add('hidden');
      return;
    }

    const matchedEmployees = employeesData.filter(emp =>
      (emp.first_name + ' ' + emp.last_name).toLowerCase().includes(query)
    );

    if (matchedEmployees.length === 0) {
      suggestionsEl.classList.add('hidden');
      return;
    }

    matchedEmployees.forEach(emp => {
      const suggestionItemEl = document.createElement('div');
      suggestionItemEl.classList.add('p-2', 'cursor-pointer', 'hover:bg-gray-200');
      suggestionItemEl.textContent = emp.first_name + ' ' + emp.last_name;

      suggestionItemEl.addEventListener('click', () => {
        // Set input value
        employeeInputEl.value = emp.first_name + ' ' + emp.last_name;
        suggestionsEl.classList.add('hidden');

        // Create or update hidden employee_id input
        let hiddenEmployeeIdEl = document.getElementById('employee_id');
        if (!hiddenEmployeeIdEl) {
          hiddenEmployeeIdEl = document.createElement('input');
          hiddenEmployeeIdEl.type = 'hidden';
          hiddenEmployeeIdEl.name = 'employee_id';
          hiddenEmployeeIdEl.id = 'employee_id';
          employeeInputEl.parentNode.appendChild(hiddenEmployeeIdEl);
        }
        hiddenEmployeeIdEl.value = emp.employee_id;

        // Show employee gender
        employeeGenderEl.textContent = "Gender: " + (emp.gender || "Not specified");
        employeeGenderEl.classList.remove('hidden');

        // Populate leave types based on gender
        populateLeaveTypesByGender(emp.gender);
      });

      suggestionsEl.appendChild(suggestionItemEl);
    });

    suggestionsEl.classList.remove('hidden');
  });

  // ------------------------------
  // Hide suggestions when clicking outside
  document.addEventListener('click', (e) => {
    if (!employeeInputEl.contains(e.target) && !suggestionsEl.contains(e.target)) {
      suggestionsEl.classList.add('hidden');
    }
  });

  // ------------------------------
  // Show leave details on leave type selection
  leaveTypeSelectEl.addEventListener('change', () => {
    const selectedOption = leaveTypeSelectEl.selectedOptions[0];
    if (selectedOption && selectedOption.value) {
      leaveDescriptionEl.textContent = selectedOption.dataset.description;
      leaveMaxDaysEl.textContent = selectedOption.dataset.maxdays;
      leaveDetailsContainerEl.classList.remove('hidden');
    } else {
      leaveDetailsContainerEl.classList.add('hidden');
    }
  });
</script>



<script>
  const leaveSelect = document.getElementById('leaveTypeSelect');
  const leaveDetails = document.getElementById('leaveDetails');
  const leaveDescription = document.getElementById('leaveDescription');
  const leaveMaxDays = document.getElementById('leaveMaxDays');

  leaveSelect.addEventListener('change', () => {
    const selectedOption = leaveSelect.selectedOptions[0];
    if (selectedOption.value) {
      leaveDescription.textContent = selectedOption.dataset.description;
      leaveMaxDays.textContent = selectedOption.dataset.maxdays;
      leaveDetails.classList.remove('hidden');
    } else {
      leaveDetails.classList.add('hidden');
    }
  });
</script>


<!-- Include DataTables CSS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">


<!-- Leave Requests Table -->
<div class="bg-white shadow rounded-2xl p-4 md:p-6">
  <h3 class="text-lg font-semibold mb-4">Leave Requests</h3>
  
  <!-- Enhanced Mobile Responsive Container with Horizontal Scroll -->
  <div class="relative">

    <div class="overflow-x-auto -mx-4 md:mx-0">
      <div class="min-w-max md:min-w-full inline-block align-middle">
        <table id="leaveTable" class="ui-table display w-full border-collapse border">
          <thead class="bg-gray-200">
            <tr>
              <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Leave Id</th>
              <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Employee</th>
              <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Leave Type</th>
              <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Dates</th>
              <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Days</th>
              <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Status</th>
              <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Approved By</th>
              <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Attachment</th>
              <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($requests as $r): ?>
            <?php $isHighlighted = $requestedId && (int)$r['leave_request_id'] === (int)$requestedId; ?>
            <tr class="hover:bg-gray-50<?= $isHighlighted ? ' leave-highlight' : '' ?>">
              <td class="border px-3 py-2 text-xs md:text-sm font-medium"><?= $r['leave_request_id'] ?></td>
              <td class="border px-3 py-2 text-xs md:text-sm whitespace-nowrap">
                <?= htmlspecialchars($r['emp_first'].' '.$r['emp_last']) ?>
              </td>
              <td class="border px-3 py-2 text-xs md:text-sm whitespace-nowrap">
                <?= htmlspecialchars($r['leave_name']) ?>
              </td>
              <td class="border px-3 py-2 text-xs md:text-sm">
                <div class="whitespace-nowrap"><?= $r['start_date'] ?></div>
                <div class="text-gray-500 text-xs">→</div>
                <div class="whitespace-nowrap"><?= $r['end_date'] ?></div>
              </td>
              <td class="border px-3 py-2 text-center text-xs md:text-sm font-bold">
                <?= (float) $r['total_days'] ?><?= !empty($r['half_day']) ? ' (' . $r['half_day'] . ')' : '' ?>
              </td>
              <td class="border px-3 py-2 text-xs md:text-sm">
                <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium whitespace-nowrap
                  <?= $r['status'] == 'Approved' ? 'bg-green-100 text-green-800' : 
                     ($r['status'] == 'Rejected' ? 'bg-red-100 text-red-800' : 
                     'bg-yellow-100 text-yellow-800') ?>">
                  <?= $r['status'] ?>
                </span>
              </td>
              <td class="border px-3 py-2 text-xs md:text-sm whitespace-nowrap">
                <?= $r['approver_first'] ? htmlspecialchars($r['approver_first'].' '.$r['approver_last']) : '-' ?>
              </td>
              <td class="border px-3 py-2 text-center text-xs md:text-sm">
                <?php if (!empty($r['attachment'])): ?>
                  <a href="<?= hr3_url() ?>/<?= htmlspecialchars($r['attachment']) ?>" target="_blank"
                     class="text-blue-600 hover:underline inline-flex items-center gap-1 whitespace-nowrap">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                    </svg>
                    <span class="truncate max-w-[80px] md:max-w-none">View</span>
                  </a>
                <?php else: ?>
                  <span class="text-gray-400">-</span>
                <?php endif; ?>
              </td>
              <td class="border px-3 py-2">
                <div class="ui-actions flex gap-1 md:gap-2 justify-start">
                  <?php if ($r['status']=='Pending'): ?>
                    <form method="POST" class="flex gap-1" onsubmit="if (this.dataset.sent) return false; this.dataset.sent = '1';">
                      <?= hr3_form_token_field() ?>
                      <input type="hidden" name="id" value="<?= (int) $r['leave_request_id'] ?>">
                      <button type="submit" name="leave_action" value="Approved"
                         class="px-2 py-1 bg-green-500 text-white rounded hover:bg-green-600 text-xs whitespace-nowrap flex items-center gap-1 min-w-[60px] justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                        Approve
                      </button>
                      <button type="submit" name="leave_action" value="Rejected"
                         class="px-2 py-1 bg-yellow-500 text-white rounded hover:bg-yellow-600 text-xs whitespace-nowrap flex items-center gap-1 min-w-[60px] justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                        Reject
                      </button>
                    </form>
                  <?php endif; ?>

                  <!-- Trash Icon Button -->
                  <button onclick="openDeleteModal('<?= $r['leave_request_id'] ?>')" 
                          class="ui-action-icon ui-action ui-action-delete p-1 md:p-2 bg-red-500 text-white rounded hover:bg-red-600 flex items-center justify-center min-w-[32px] h-full" data-ui-action="delete" title="Delete leave request" aria-label="Delete leave request" type="button">
                    <i data-lucide="trash-2" aria-hidden="true"></i>
                  </button>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    

  </div>
</div>

<!-- jQuery + DataTables JS -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<style>
  /* Mobile-specific styles for better horizontal scrolling */
  @media (max-width: 768px) {
    .overflow-x-auto {
      -webkit-overflow-scrolling: touch; /* Smooth scrolling on iOS */
      scrollbar-width: thin; /* Firefox */
      overflow-x: auto !important;
      overflow-y: hidden;
      position: relative;
    }
    
    .overflow-x-auto::-webkit-scrollbar {
      height: 6px; /* Slim scrollbar for mobile */
    }
    
    .overflow-x-auto::-webkit-scrollbar-track {
      background: #f1f1f1;
      border-radius: 10px;
    }
    
    .overflow-x-auto::-webkit-scrollbar-thumb {
      background: #888;
      border-radius: 10px;
    }
    
    .overflow-x-auto::-webkit-scrollbar-thumb:hover {
      background: #555;
    }
    
    #leaveTable {
      min-width: 1200px; /* Force table to be wider than screen */
      margin-bottom: 10px;
    }
    
    .dataTables_wrapper .dataTables_length,
    .dataTables_wrapper .dataTables_filter,
    .dataTables_wrapper .dataTables_info,
    .dataTables_wrapper .dataTables_paginate {
      font-size: 12px;
    }
    
    .dataTables_wrapper .dataTables_length select,
    .dataTables_wrapper .dataTables_filter input {
      padding: 4px 8px;
      font-size: 12px;
    }
    
    /* Make sure the table container doesn't constrain width */
    .dataTables_scroll {
      overflow-x: auto;
      width: 100%;
    }
  }
  
  /* Tablet styles */
  @media (min-width: 769px) and (max-width: 1024px) {
    #leaveTable {
      min-width: 1000px;
    }
  }

  .leave-highlight {
    outline: 2px solid #f59e0b;
    background-color: #fffbeb;
  }
</style>

<script>
  $(document).ready(function () {
    $('#leaveTable').DataTable({
      "pageLength": 10,      // show 10 rows by default
      "lengthMenu": [5, 10, 25, 50, 100], // rows per page options
      "ordering": true,      // enable column sorting
      "searching": true,     // enable search box
      "autoWidth": false,    // disable auto width
      "scrollX": true,       // enable horizontal scrolling
      "scrollCollapse": true, // collapse table when scrolling
      "fixedColumns": false, // don't fix columns (for better mobile experience)
      "language": {
        "search": "🔍 Search:",
        "lengthMenu": "Show _MENU_ entries",
        "info": "Showing _START_ to _END_ of _TOTAL_ requests",
        "paginate": {
          "first": "First",
          "last": "Last",
          "next": "Next",
          "previous": "Prev"
        }
      },
      // Mobile-friendly layout
      "dom": '<"flex flex-col md:flex-row justify-between items-start md:items-center mb-4"<"mb-2 md:mb-0"l><"mb-2 md:mb-0"f>><"table-container"t><"flex flex-col md:flex-row justify-between items-start md:items-center mt-4"<"mb-2 md:mb-0"i><"mb-2 md:mb-0"p>>',
      "initComplete": function() {
        // Add custom styles after initialization
        $('.dataTables_scrollHead').css('overflow', 'visible');
        $('.dataTables_scrollBody').css('overflow-x', 'auto');
        
        // Add responsive classes to controls
        $('.dataTables_length select').addClass('border rounded px-2 py-1 text-sm');
        $('.dataTables_filter input').addClass('border rounded px-3 py-1 text-sm w-full md:w-auto');
        $('.dataTables_paginate .paginate_button').addClass('px-2 py-1 border rounded mx-1 text-sm');
      }
    });
    
    // Add touch-friendly scrolling
    let isDown = false;
    let startX;
    let scrollLeft;
    
    $('.overflow-x-auto').on('mousedown', function(e) {
      isDown = true;
      startX = e.pageX - $(this).offset().left;
      scrollLeft = $(this).scrollLeft();
    }).on('mouseleave', function() {
      isDown = false;
    }).on('mouseup', function() {
      isDown = false;
    }).on('mousemove', function(e) {
      if(!isDown) return;
      e.preventDefault();
      const x = e.pageX - $(this).offset().left;
      const walk = (x - startX) * 2; // Scroll multiplier
      $(this).scrollLeft(scrollLeft - walk);
    });
  });
</script>

<!-- Delete Modal -->
<div id="deleteModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300 opacity-0" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="assignLeave-deleteModal-title">
  <div class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-90 transition-transform duration-300">
    <h2 class="ui-modal-title text-lg font-bold mb-4" id="assignLeave-deleteModal-title">Are you sure?</h2>
    <p class="mb-6 text-gray-600">The selected leave request will be permanently deleted. Continue?</p>
    <form method="POST" class="ui-modal-footer flex justify-end space-x-3">
      <?= hr3_form_token_field() ?>
      <input type="hidden" name="delete_id" id="confirmDeleteId" value="">
      <button onclick="closeDeleteModal()" class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400" data-ui-modal-close="" aria-label="Cancel" type="button">Cancel</button>
      <button id="confirmDeleteBtn" type="submit" class="ui-button ui-button-danger px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">Delete</button>
    </form>
  </div>
</div>

<script>
// Open modal with animation
function openDeleteModal(id) {
    const modal = document.getElementById("deleteModal");
    document.getElementById("confirmDeleteId").value = id;

    modal.classList.remove("hidden");
    setTimeout(() => {
        modal.classList.remove("opacity-0");      // fade in
        modal.firstElementChild.classList.remove("scale-90"); // scale up
    }, 10); // slight delay to trigger transition
}

// Close modal with animation
function closeDeleteModal() {
    const modal = document.getElementById("deleteModal");
    modal.classList.add("opacity-0");          // fade out
    modal.firstElementChild.classList.add("scale-90"); // scale down
    modal.classList.add("hidden");
}

// Optional: close modal when clicking outside the content
document.getElementById("deleteModal").addEventListener("click", function(e) {
    if (e.target === this) closeDeleteModal();
});
</script>



  
        <?php 
else: 
  
endif; 
?>




<?php
// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['roles'];

// Admin & Manager → Assign Leave
if (in_array($roles, [ 'Employee'])): 
?> 

<?php
// Start session safely
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Make sure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// Employee info
$roles = $_SESSION['roles'] ?? 'Employee';
$employeeId = $_SESSION['employee_id'] ?? null;

// DB Connections
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn;

// Message feedback
$message = '';
$messageType = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_leave'])) {

   
$leave_type_id = intval($_POST['leave_type_id']);
$start_date = $_POST['start_date'];
$end_date = $_POST['end_date'];
$reason = trim($_POST['reason']);
// Half-day leave: one date, morning (AM) or afternoon (PM), counts as 0.5 day.
$half_day = in_array($_POST['half_day'] ?? '', ['AM', 'PM'], true) ? $_POST['half_day'] : null;
if ($half_day) {
    $end_date = $start_date;
}

// -----------------------------
// Handle optional file attachment
// -----------------------------
$attachmentPath = null;

if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
    $uploadDir = __DIR__ . '/../uploads/leave_attachments/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

    $filename = basename($_FILES['attachment']['name']);
    $ext = pathinfo($filename, PATHINFO_EXTENSION);
    $newFileName = uniqid() . '.' . $ext; // unique file name
    $targetFile = $uploadDir . $newFileName;

    if (move_uploaded_file($_FILES['attachment']['tmp_name'], $targetFile)) {
        $attachmentPath = 'uploads/leave_attachments/' . $newFileName;
    } else {
        $message = "❌ Failed to upload attachment.";
        $messageType = "error";
    }
}

    // Calculate total days
    $start_ts = strtotime($start_date);
    $end_ts = strtotime($end_date);
    $days = $half_day ? 0.5 : ($end_ts - $start_ts) / (60*60*24) + 1;

    // Get max days for selected leave type
    $stmt = $shiftConn->prepare("SELECT max_days_per_year FROM leave_types WHERE leave_type_id = ?");
    $stmt->bind_param("i", $leave_type_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $max_days = $result['max_days_per_year'] ?? 0;
    $stmt->close();

    // Check max days
    if ($days > $max_days) {
        $message = "Requested leave days ($days) exceed the maximum allowed ($max_days) for this leave type.";
        $messageType = "error";
    } else {
        // Insert leave request
       $stmt = $shiftConn->prepare("INSERT INTO leave_requests 
    (employee_id, leave_type_id, start_date, end_date, half_day, total_days, reason, status, attachment) 
    VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending', ?)");
$stmt->bind_param("sisssdss", $employeeId, $leave_type_id, $start_date, $end_date, $half_day, $days, $reason, $attachmentPath);


        if ($stmt->execute()) {
            hr3_leave_requested($stmt->insert_id); // tell the approvers
            $message = "Leave request submitted successfully!";
            $messageType = "success";
        } else {
            $message = "Error: " . $shiftConn->error;
            $messageType = "error";
        }
        $stmt->close();
    }
}


$employeeId = $_SESSION['employee_id'] ?? null;

$leaveTypes = $shiftConn->query("
    SELECT lt.leave_type_id, lt.leave_name, lt.description, lt.max_days_per_year
    FROM leave_types lt
    JOIN employee_leave_balance lb
      ON lb.leave_type_id = lt.leave_type_id
     AND lb.employee_id = '{$employeeId}'
     AND (lb.total_days - lb.used_days) > 0
    ORDER BY lt.leave_name
")->fetch_all(MYSQLI_ASSOC);


// ==========================
// FETCH EMPLOYEE LEAVE REQUESTS
$requests = $shiftConn->query("
    SELECT lr.*, lt.leave_name, 
           a.first_name AS approver_first, a.last_name AS approver_last
    FROM leave_requests lr
    JOIN leave_types lt ON lr.leave_type_id = lt.leave_type_id
    LEFT JOIN hr3_employeedbhr3.employees a ON lr.approved_by = a.employee_id
    WHERE lr.employee_id = '{$employeeId}'
    ORDER BY lr.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

?>

<?php
// Get logged-in employee's gender
$employeeGenderResult = $shiftConn->query("
    SELECT gender 
    FROM hr3_employeedbhr3.employees 
    WHERE employee_id = '{$employeeId}'
")->fetch_assoc();

$employeeGender = $employeeGenderResult['gender'] ?? 'Both';
?>
<div class="max-w-xl mx-auto bg-white p-6 rounded shadow mb-6">
    <h2 class="text-xl font-bold mb-4">Request Leave</h2>

    <!-- Feedback -->
    <?php if ($message): ?>
        <div class="mb-4 p-3 rounded <?= $messageType === 'success' ? 'bg-green-500 text-white' : 'bg-red-500 text-white' ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <!-- Add enctype for file upload -->
    <form method="POST" enctype="multipart/form-data" class="space-y-4">
        <div>
            <label class="block mb-1">Leave Type</label>
            <select id="leaveTypeSelect" name="leave_type_id" class="w-full border p-2 rounded" required>
                <option value="">Select Type</option>
                <?php foreach ($leaveTypes as $lt): ?>
                    <?php
                    $balanceQuery = $shiftConn->query("
                        SELECT total_days, used_days, (total_days - used_days) AS remaining_days
                        FROM employee_leave_balance
                        WHERE employee_id = '{$employeeId}' AND leave_type_id = {$lt['leave_type_id']}
                    ")->fetch_assoc();
                    $remainingDays = $balanceQuery['remaining_days'] ?? 0;
                    $totalDays = $balanceQuery['total_days'] ?? 0;
                    $usedDays = $balanceQuery['used_days'] ?? 0;
                    ?>
                    <option value="<?= $lt['leave_type_id'] ?>" 
                            data-total="<?= $totalDays ?>" 
                            data-used="<?= $usedDays ?>" 
                            data-remaining="<?= $remainingDays ?>">
                        <?= htmlspecialchars($lt['leave_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Leave Balance Info -->
        <div id="leaveBalanceContainer" class="mt-4 hidden">
            <h3 class="text-lg font-semibold mb-2">Your Leave Balance</h3>
            <div class="ui-table-scroll w-full overflow-x-auto">
<table class="ui-table w-full border-collapse border">
                <thead>
                    <tr class="bg-gray-100">
                        <th class="border p-2 text-left">Leave Type</th>
                        <th class="border p-2 text-left">Total Days</th>
                        <th class="border p-2 text-left">Used Days</th>
                        <th class="border p-2 text-left">Remaining Days</th>
                    </tr>
                </thead>
                <tbody id="leaveBalanceTableBody"></tbody>
            </table>
</div>
        </div>
        <div id="leaveWarning" class="mt-2 text-red-600 font-semibold hidden"></div>

        <!-- Dates -->
        <div>
            <label class="block mb-1">Start Date</label>
            <input type="date" name="start_date" class="w-full border p-2 rounded" required>
        </div>
        <div>
            <label class="block mb-1">End Date</label>
            <input type="date" name="end_date" class="w-full border p-2 rounded" required>
        </div>
        <div>
            <label class="block mb-1">Duration</label>
            <select name="half_day" class="w-full border p-2 rounded" data-half-day>
                <option value="">Full day(s)</option>
                <option value="AM">Half day: morning (0.5 day, start date only)</option>
                <option value="PM">Half day: afternoon (0.5 day, start date only)</option>
            </select>
        </div>

        <!-- Reason -->
        <div>
            <label class="block mb-1">Reason</label>
            <textarea name="reason" class="w-full border p-2 rounded"></textarea>
        </div>

        <!-- Attachment -->
        <div>
            <label class="block mb-1">Attachment (optional)</label>
            <input type="file" name="attachment" class="w-full border p-2 rounded">
        </div>

        <!-- Submit -->
        <div class="text-right">
            <button type="submit" name="request_leave" class="bg-gray-800 hover:bg-gray-900 text-white hover:text-yellow-500 px-4 py-2 rounded w-full sm:w-auto">Submit Request</button>
        </div>
    </form>
</div>

<script>
const leaveSelect = document.getElementById('leaveTypeSelect');
const container = document.getElementById('leaveBalanceContainer');
const tableBody = document.getElementById('leaveBalanceTableBody');
const form = document.querySelector('form');
const startInput = form.querySelector('input[name="start_date"]');
const endInput = form.querySelector('input[name="end_date"]');
const leaveWarning = document.getElementById('leaveWarning');

function updateBalanceAndCheck() {
    const selectedOption = leaveSelect.selectedOptions[0];
    if (!selectedOption || !selectedOption.value) {
        container.classList.add('hidden');
        tableBody.innerHTML = '';
        leaveWarning.classList.add('hidden');
        return;
    }

    const totalDays = parseFloat(selectedOption.dataset.total) || 0;
    const usedDays = parseFloat(selectedOption.dataset.used) || 0;
    const remainingDays = parseFloat(selectedOption.dataset.remaining) || 0;

    // Update leave balance table
    tableBody.innerHTML = `
        <tr>
            <td class="border p-2">${selectedOption.textContent}</td>
            <td class="border p-2">${totalDays}</td>
            <td class="border p-2">${usedDays}</td>
            <td class="border p-2">${remainingDays}</td>
        </tr>
    `;
    container.classList.remove('hidden');

    // Check requested days
    const startDate = new Date(startInput.value);
    const endDate = new Date(endInput.value);

    if (isNaN(startDate) || isNaN(endDate)) {
        leaveWarning.classList.add('hidden');
        return;
    }

    const halfDay = form.querySelector('[data-half-day]');
    const requestedDays = halfDay && halfDay.value ? 0.5 : Math.floor((endDate - startDate)/(1000*60*60*24)) + 1;

    if (requestedDays > remainingDays) {
        leaveWarning.textContent = `Requested leave (${requestedDays} days) exceeds your remaining balance (${remainingDays} days).`;
        leaveWarning.classList.remove('hidden');
    } else {
        leaveWarning.classList.add('hidden');
    }
}

// Update on leave type change or date change
leaveSelect.addEventListener('change', updateBalanceAndCheck);
startInput.addEventListener('input', updateBalanceAndCheck);
endInput.addEventListener('input', updateBalanceAndCheck);
form.querySelector('[data-half-day]')?.addEventListener('change', updateBalanceAndCheck);
</script>


<script>
const leaveSelect = document.getElementById('leaveTypeSelect');
const maxDaysDisplay = document.getElementById('maxDaysDisplay');
const maxDaysValue = document.getElementById('maxDaysValue');

// Employee gender from PHP
const employeeGender = "<?= strtolower($employeeGender) ?>";

// Leave types from PHP
const leaveTypes = <?= json_encode($leaveTypes) ?>;

// Populate leave types based on gender
function populateLeaveTypes() {
    leaveSelect.innerHTML = '<option value="">Select Type</option>';

    leaveTypes.forEach(lt => {
        const ltGender = (lt.gender || 'Both').toLowerCase().trim();

        if (ltGender === 'both' || ltGender === employeeGender) {
            const option = document.createElement('option');
            option.value = lt.leave_type_id;
            option.textContent = lt.leave_name;
            option.dataset.maxdays = lt.max_days_per_year;
            leaveSelect.appendChild(option);
        }
    });

    maxDaysDisplay.classList.add('hidden');
    maxDaysValue.textContent = '';
}

// Populate leave types on page load
populateLeaveTypes();

// Update max days when a leave type is selected
leaveSelect.addEventListener('change', () => {
    const selectedOption = leaveSelect.selectedOptions[0];
    if (selectedOption.value) {
        maxDaysValue.textContent = selectedOption.dataset.maxdays || 0;
        maxDaysDisplay.classList.remove('hidden');
    } else {
        maxDaysDisplay.classList.add('hidden');
        maxDaysValue.textContent = '';
    }
});
</script>


<div class="max-w-4xl mx-auto p-4">
  <h2 class="text-xl font-bold mb-4 text-gray-800">My Leave Requests</h2>
<div class="ui-table-scroll hidden md:block bg-white rounded shadow overflow-x-auto">
    <table class="ui-table w-full border-collapse">
      <thead class="bg-gray-200">
        <tr>
          <th class="border px-3 py-2 text-left">#</th>
          <th class="border px-3 py-2 text-left">Leave Type</th>
          <th class="border px-3 py-2 text-left">Dates</th>
          <th class="border px-3 py-2 text-center">Days</th>
          <th class="border px-3 py-2 text-left">Status</th>
          <th class="border px-3 py-2 text-left">Approved By</th>
          <th class="border px-3 py-2 text-left">Attachment</th> <!-- new column -->
        </tr>
      </thead>
      <tbody>
        <?php foreach ($requests as $r): ?>
          <tr class="hover:bg-gray-50">
            <td class="border px-3 py-2"><?= $r['leave_request_id'] ?></td>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['leave_name']) ?></td>
            <td class="border px-3 py-2"><?= $r['start_date'] ?> → <?= $r['end_date'] ?></td>
            <td class="border px-3 py-2 text-center"><?= (float) $r['total_days'] ?><?= !empty($r['half_day']) ? ' (' . $r['half_day'] . ')' : '' ?></td>
            <td class="border px-3 py-2"><?= $r['status'] ?></td>
            <td class="border px-3 py-2"><?= $r['approver_first'] ? htmlspecialchars($r['approver_first'].' '.$r['approver_last']) : '-' ?></td>
            <td class="border px-3 py-2">
              <?php if (!empty($r['attachment'])): ?>
                <a href="<?= hr3_url() ?>/<?= htmlspecialchars($r['attachment']) ?>" target="_blank" class="text-blue-600 hover:underline">
                  View
                </a>
              <?php else: ?>
                -
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
</div>


  <!-- Mobile Cards -->
  <div class="md:hidden space-y-4">
    <?php foreach ($requests as $r): ?>
      <div class="bg-white rounded shadow p-4 border">
        <div class="flex justify-between mb-2">
          <span class="font-semibold text-gray-700">#</span>
          <span><?= $r['leave_request_id'] ?></span>
        </div>
        <div class="flex justify-between mb-2">
          <span class="font-semibold text-gray-700">Leave Type</span>
          <span><?= htmlspecialchars($r['leave_name']) ?></span>
        </div>
        <div class="flex justify-between mb-2">
          <span class="font-semibold text-gray-700">Dates</span>
          <span><?= $r['start_date'] ?> → <?= $r['end_date'] ?></span>
        </div>
        <div class="flex justify-between mb-2">
          <span class="font-semibold text-gray-700">Days</span>
          <span><?= (float) $r['total_days'] ?><?= !empty($r['half_day']) ? ' (' . $r['half_day'] . ')' : '' ?></span>
        </div>
        <div class="flex justify-between mb-2">
          <span class="font-semibold text-gray-700">Status</span>
          <span><?= $r['status'] ?></span>
        </div>
        <div class="flex justify-between">
          <span class="font-semibold text-gray-700">Approved By</span>
          <span><?= $r['approver_first'] ? htmlspecialchars($r['approver_first'].' '.$r['approver_last']) : '-' ?></span>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<script>
leaveSelect.addEventListener('change', () => {
    const selectedOption = leaveSelect.selectedOptions[0];
    
    // Update max days as before
    if (selectedOption.value) {
        maxDaysValue.textContent = selectedOption.dataset.maxdays || 0;
        maxDaysDisplay.classList.remove('hidden');
    } else {
        maxDaysDisplay.classList.add('hidden');
        maxDaysValue.textContent = '';
    }

    const leaveTypeId = selectedOption.value;
    const container = document.getElementById('leaveBalanceContainer');
    const tableBody = document.getElementById('leaveBalanceTableBody');

    if (!leaveTypeId) {
        container.classList.add('hidden');
        tableBody.innerHTML = '';
        return;
    }

    fetch(`get_leave_balance.php?leave_type_id=${leaveTypeId}`)
        .then(response => response.json())
        .then(data => {
            if (!data) {
                container.classList.add('hidden');
                tableBody.innerHTML = '';
                return;
            }

            tableBody.innerHTML = `
                <tr>
                    <td class="border p-2">${data.leave_name}</td>
                    <td class="border p-2">${data.total_days}</td>
                    <td class="border p-2">${data.used_days}</td>
                    <td class="border p-2">${data.remaining_days}</td>
                </tr>
            `;
            container.classList.remove('hidden');
        })
        .catch(err => console.error(err));
});
</script>


<?php 
else: 
  
endif; 
?>

</body>
</html>
