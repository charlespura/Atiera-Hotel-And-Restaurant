<?php
session_start();
include __DIR__ . '/../dbconnection/mainDb.php';

// Must be logged in
if (!isset($_SESSION['user_id'])) {
    die("Please login first.");
}

// Initialize variables
$nfc_error = null;
$show_nfc_modal = false;
$show_content = false;

// === CHECK FOR EXISTING VALID NFC SESSION FIRST ===
if (isset($_SESSION['nfc_token']) && isset($_SESSION['nfc_verified_at'])) {
    if (time() - $_SESSION['nfc_verified_at'] <= 300) {
        // Valid NFC session exists, check if token is still valid in DB
        $stmt = $conn->prepare("SELECT used FROM nfc_tokens WHERE token = ? AND user_id = ?");
        $stmt->bind_param("ss", $_SESSION['nfc_token'], $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        // If token exists in DB, allow access even if used (for page refreshes)
        if ($row) {
            $show_content = true;
            $show_nfc_modal = false;
        }
    } else {
        // Session expired - clear it
        unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at']);
    }
}

// Only proceed with token verification if we don't already have valid content
if (!$show_content) {
    // Check if this is an NFC-triggered request
    $has_nfc_token = isset($_GET['token']) && !empty($_GET['token']);

    if (!$has_nfc_token) {
        // No token in URL - check if we have valid session (double-check)
        if (isset($_SESSION['nfc_token']) && isset($_SESSION['nfc_verified_at']) && 
            time() - $_SESSION['nfc_verified_at'] <= 300) {
            // We have a valid session, allow access
            $show_content = true;
            $show_nfc_modal = false;
        } else {
            // No token and no valid session - require NFC
            $nfc_error = "This page requires NFC verification. Please tap your NFC tag to access.";
            $show_nfc_modal = true;
        }
    } else {
        // We have a token in the URL, verify it
        $token = $_GET['token'];
        
        // First check if token exists and is unused in database
        $stmt = $conn->prepare("SELECT used, user_id FROM nfc_tokens WHERE token = ?");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        if (!$row) {
            // Token not in database
            $nfc_error = "Invalid NFC token. Please tap your NFC tag again.";
            $show_nfc_modal = true;
        } elseif ($row['used'] == 1) {
            // Token already used - check if it's the current session token
            if (isset($_SESSION['nfc_token']) && $_SESSION['nfc_token'] === $token && 
                isset($_SESSION['nfc_verified_at']) && time() - $_SESSION['nfc_verified_at'] <= 300) {
                // This is the same token from an active session - allow access
                $show_content = true;
                $show_nfc_modal = false;
                $_SESSION['nfc_verified_page'] = true;
            } else {
                // Token already used and not in active session
                $nfc_error = "This NFC token has already been used. Please tap your NFC tag again.";
                $show_nfc_modal = true;
            }
        } elseif ($row['user_id'] != $_SESSION['user_id']) {
            // Token belongs to different user
            $nfc_error = "This NFC token belongs to another user.";
            $show_nfc_modal = true;
        } else {
            // Token exists and is unused - check session
            if (!isset($_SESSION['nfc_token']) || !isset($_SESSION['nfc_verified_at'])) {
                // Session lost but token is valid - recreate session
                $_SESSION['nfc_token'] = $token;
                $_SESSION['nfc_verified_at'] = time();
            }
            
            // Now check if session token matches
            if ($_SESSION['nfc_token'] !== $token) {
                $nfc_error = "Session mismatch. Please tap your NFC tag again.";
                $show_nfc_modal = true;
            } elseif (time() - $_SESSION['nfc_verified_at'] > 300) {
                // Session expired
                unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at']);
                $nfc_error = "NFC session expired. Please tap your NFC tag again.";
                $show_nfc_modal = true;
            } else {
                // SUCCESS! All checks passed
                $show_content = true;
                $show_nfc_modal = false;
                
                // Mark token as used so it can't be reused by others
                $stmt = $conn->prepare("UPDATE nfc_tokens SET used = 1, used_at = NOW() WHERE token = ?");
                $stmt->bind_param("s", $token);
                $stmt->execute();
                $stmt->close();
                
                // Store in session that NFC was verified for this page load
                $_SESSION['nfc_verified_page'] = true;
            }
        }
    }
}
?>
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once '../config/heartbeat.php';

// Update heartbeat
updateModuleHeartbeat('Claims And Reimbursement');


// ==========================
// AUTH CHECK
// ==========================
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// ==========================
// SESSION DATA
// ==========================
$userId     = $_SESSION['user_id'];
$employeeId = $_SESSION['employee_id'] ?? null;
$roles      = $_SESSION['roles'] ?? 'Employee';

// ==========================
// DB Connections
// ==========================
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn;

// ==========================
// GET MANAGER DEPARTMENT
// ==========================
// ==========================
// GET MANAGER DEPARTMENT (FIXED)
// ==========================
$userDeptId = null;

if ($roles === 'Manager') {

    if (empty($employeeId)) {
        // Safety: Manager without employee record sees nothing
        $userDeptId = null;
    } else {
        $stmt = $empConn->prepare(
            "SELECT department_id 
             FROM employees 
             WHERE employee_id = ? 
             LIMIT 1"
        );
        $stmt->bind_param("s", $employeeId);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($row = $res->fetch_assoc()) {
            $userDeptId = $row['department_id'];
        }

        $stmt->close();
    }
}


// ==========================
// FILTERS
// ==========================
$filters = [
    'employee_name' => $_GET['employee_name'] ?? '',
    'reference_id'  => $_GET['reference_id'] ?? '',
    'event_type'    => $_GET['event_type'] ?? '',
    'status'        => $_GET['status'] ?? '',
    'from_date'     => $_GET['from_date'] ?? '',
    'to_date'       => $_GET['to_date'] ?? '',
    'current_only'  => isset($_GET['current_only'])
];

// ==========================
// BASE QUERY
// ==========================
$sql = "
    SELECT 
        c.claim_id,
        c.reference_id,
        CONCAT(e.first_name,' ',e.last_name) AS employee_name,
        et.event_name,
        c.currency_code,
        c.status,
        c.total_amount,
        DATE(c.created_at) AS submitted_date
    FROM hr3_maindbhr3.claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    LEFT JOIN hr3_maindbhr3.claim_event_types et ON et.event_type_id = c.event_type_id
    WHERE 1=1
";

$params = [];
$types  = "";

// ==========================
// ROLE-BASED VISIBILITY
// ==========================
// ==========================
// ROLE-BASED VISIBILITY (FIXED)
// ==========================
if ($roles === 'Manager') {

    if (empty($userDeptId)) {
        // Safety net: manager without department sees NOTHING
        $sql .= " AND 1=0 ";
    } else {
        $sql .= " AND e.department_id = ?";
        $params[] = $userDeptId;
        $types .= "i";
    }

} elseif ($roles === 'Employee') {

    $sql .= " AND c.employee_id = ?";
    $params[] = $employeeId;
    $types .= "s";

}
// Admin sees all

// Admin sees all (no restriction)

// ==========================
// APPLY FILTERS
// ==========================
if ($filters['employee_name'] !== '') {
    $sql .= " AND (e.first_name LIKE ? OR e.last_name LIKE ?)";
    $params[] = '%' . $filters['employee_name'] . '%';
    $params[] = '%' . $filters['employee_name'] . '%';
    $types .= "ss";
}

if ($filters['reference_id'] !== '') {
    $sql .= " AND c.reference_id LIKE ?";
    $params[] = '%' . $filters['reference_id'] . '%';
    $types .= "s";
}

if ($filters['event_type'] !== '') {
    $sql .= " AND et.event_name = ?";
    $params[] = $filters['event_type'];
    $types .= "s";
}

if ($filters['status'] !== '') {
    $sql .= " AND c.status = ?";
    $params[] = $filters['status'];
    $types .= "s";
}

if ($filters['from_date'] !== '') {
    $sql .= " AND DATE(c.created_at) >= ?";
    $params[] = $filters['from_date'];
    $types .= "s";
}

if ($filters['to_date'] !== '') {
    $sql .= " AND DATE(c.created_at) <= ?";
    $params[] = $filters['to_date'];
    $types .= "s";
}

if ($filters['current_only']) {
    $sql .= " AND e.status = 'Active'";
}

// ==========================
// FINALIZE QUERY
// ==========================
$sql .= " ORDER BY c.created_at DESC";

$stmt = $shiftConn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$claims = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ==========================
// EVENT TYPES (FILTER DROPDOWN)
// ==========================
$eventTypesRes = $shiftConn->query(
    "SELECT event_name FROM claim_event_types WHERE is_active = 1 ORDER BY event_name ASC"
);
$eventTypes = $eventTypesRes->fetch_all(MYSQLI_ASSOC);
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Claims | View Claims</title>
  <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
  <script src="https://unpkg.com/lucide@latest"></script>
  
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>document.addEventListener("DOMContentLoaded", () => lucide.createIcons());</script>
</head>


<body class="h-screen overflow-hidden bg-gray-50">

<?php if ($show_nfc_modal): ?>
<!-- NFC Verification Modal -->
<div id="nfcModal" class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
        <!-- Background overlay -->
        <div class="fixed inset-0 bg-gray-900 bg-opacity-75 transition-opacity" aria-hidden="true"></div>
        
        <!-- Modal panel -->
        <div class="inline-block align-bottom bg-white rounded-2xl px-4 pt-5 pb-4 text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full sm:p-6">
            <div class="sm:flex sm:items-start">
                <!-- Warning icon -->
                <div class="mx-auto flex-shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-red-100 sm:mx-0 sm:h-10 sm:w-10">
                    <i data-lucide="fingerprint" class="h-6 w-6 text-red-600"></i>
                </div>
                
                <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left">
                    <h3 class="text-lg leading-6 font-medium text-gray-900" id="modal-title">
                        NFC Verification Required
                    </h3>
                    <div class="mt-2">
                        <p class="text-sm text-gray-500">
                            <?= htmlspecialchars($nfc_error) ?>
                        </p>
                    </div>
                    
                    <!-- NFC tap animation -->
                    <div class="mt-4 flex justify-center">
                        <div class="relative">
                            <div class="animate-ping absolute inset-0 rounded-full bg-blue-400 opacity-75"></div>
                            <div class="relative rounded-full bg-blue-500 p-4">
                                <i data-lucide="smartphone" class="h-8 w-8 text-white"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-4 text-sm text-gray-600">
                        <p class="font-medium">Steps to verify:</p>
                        <ol class="list-decimal list-inside mt-2 space-y-1">
                            <li>Hold your NFC card/tag near the reader</li>
                            <li>Wait for the verification process</li>
                            <li>You will be automatically redirected</li>
                        </ol>
                    </div>
                </div>
            </div>
            
            <div class="mt-5 sm:mt-4 sm:flex sm:flex-row-reverse">
                <button onclick="window.location.reload()" 
                        class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-blue-600 text-base font-medium text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:ml-3 sm:w-auto sm:text-sm">
                    Try Again
                </button>
                
                <!-- Cancel button with history back -->
                <button onclick="handleCancel()" 
                        class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:mt-0 sm:w-auto sm:text-sm">
                    Cancel
                </button>
            </div>
            
           
        </div>
    </div>
</div>

<script>
// Handle cancel button - go back to previous page
function handleCancel() {
    // Check if there's a history to go back to
    if (document.referrer) {
        window.location.href = document.referrer;
    } else {
        // Fallback if no referrer
        window.location.href = '/public_html/claims/claims.php';
    }
}

// Auto-refresh to check for NFC token every 3 seconds
let retryCount = 0;
const maxRetries = 20; // Try for 60 seconds max

function checkNfcStatus() {
    if (retryCount >= maxRetries) {
        console.log('Max retries reached');
        return;
    }
    
    retryCount++;
    
    // Make AJAX call to check if NFC token is now valid
    fetch('/public_html/include/check_nfc_status.php')
        .then(response => response.json())
        .then(data => {
            if (data.valid) {
                window.location.reload();
            }
        })
        .catch(error => console.error('Error:', error));
}

// Check every 3 seconds
setInterval(checkNfcStatus, 3000);

// Also check when page becomes visible again (user returns from NFC app)
document.addEventListener('visibilitychange', function() {
    if (!document.hidden) {
        // Page is visible again, check NFC status
        checkNfcStatus();
    }
});

// Initialize Lucide icons
document.addEventListener("DOMContentLoaded", () => lucide.createIcons());
</script>
<?php endif; ?>

<?php if (!$show_content): ?>
    <?php exit; // Stop execution if NFC verification fails ?>
<?php endif; ?>

  <div class="flex h-full">

    <?php include '../sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
      <main class="p-6 space-y-4">
        <div class="flex items-center justify-between border-b">
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Employee Claims</h2>
          <?php include '../profile.php'; ?>
        </div>

        <?php include 'claimsnavbar.php'; ?>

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
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;
include __DIR__ . '/../dbconnection/mainDb.php';
$claimConn = $conn;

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

// Department filter for queries (safe even if not a manager)
$deptFilter = ($roles === 'Manager' && !empty($userDeptId)) 
    ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."' "
    : "";

// ==========================
// DASHBOARD METRICS
// ==========================

// Total Claims
$totalClaimsRes = $claimConn->query("
    SELECT COUNT(*) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE 1=1 $deptFilter
");
$totalClaims = $totalClaimsRes->fetch_assoc()['total'] ?? 0;

// Pending Claims
$pendingClaimsRes = $claimConn->query("
    SELECT COUNT(*) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE c.status='Submitted' $deptFilter
");
$pendingClaims = $pendingClaimsRes->fetch_assoc()['total'] ?? 0;

// Approved Claims
$approvedClaimsRes = $claimConn->query("
    SELECT COUNT(*) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE c.status='Approved' $deptFilter
");
$approvedClaims = $approvedClaimsRes->fetch_assoc()['total'] ?? 0;

// Paid Claims
$paidClaimsRes = $claimConn->query("
    SELECT COUNT(*) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE c.status='Paid' $deptFilter
");
$paidClaims = $paidClaimsRes->fetch_assoc()['total'] ?? 0;

// Cancelled Claims
$cancelledClaimsRes = $claimConn->query("
    SELECT COUNT(*) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE c.status='Cancelled' $deptFilter
");
$cancelledClaims = $cancelledClaimsRes->fetch_assoc()['total'] ?? 0;

// Total Amount Claimed
$totalAmountRes = $claimConn->query("
    SELECT IFNULL(SUM(c.total_amount),0) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE 1=1 $deptFilter
");
$totalAmount = $totalAmountRes->fetch_assoc()['total'] ?? 0;

// Upcoming Claims (Created today)
$today = date("Y-m-d");
$upcomingClaimsRes = $claimConn->prepare("
    SELECT COUNT(*) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE c.created_at >= ? AND c.status IN ('Submitted','Approved') $deptFilter
");
$upcomingClaimsRes->bind_param("s", $today);
$upcomingClaimsRes->execute();
$upcomingClaimsData = $upcomingClaimsRes->get_result()->fetch_assoc();
$upcomingClaims = $upcomingClaimsData['total'] ?? 0;
$upcomingClaimsRes->close();
?>




<?php
// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, ['Admin', 'Manager'])): 
?>


<!-- Dashboard Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mt-6">

    <!-- Total Claims -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Total Claims</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $totalClaims ?></p>
        </div>
        <i data-lucide="file-text" class="w-10 h-10 text-purple-500"></i>
    </div>

    <!-- Pending Claims -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Pending Claims</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $pendingClaims ?></p>
        </div>
        <i data-lucide="clock" class="w-10 h-10 text-yellow-500"></i>
    </div>

    <!-- Approved Claims -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Approved Claims</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $approvedClaims ?></p>
        </div>
        <i data-lucide="check-circle" class="w-10 h-10 text-green-500"></i>
    </div>

    <!-- Paid Claims -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Paid Claims</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $paidClaims ?></p>
        </div>
        <i data-lucide="dollar-sign" class="w-10 h-10 text-teal-500"></i>
    </div>

    <!-- Cancelled Claims -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Cancelled Claims</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $cancelledClaims ?></p>
        </div>
        <i data-lucide="x-circle" class="w-10 h-10 text-red-500"></i>
    </div>

    <!-- Total Amount Claimed -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Total Amount Claimed</h3>
            <p class="text-2xl font-bold text-gray-800"><?= number_format($totalAmount, 2) ?></p>
        </div>
        <i data-lucide="trending-up" class="w-10 h-10 text-indigo-500"></i>
    </div>

</div>
 
<!-- FILTER FORM -->
<form id="filterForm" class="bg-white shadow-md rounded-2xl p-6 mt-6 space-y-4">

  <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
    <div>
      <label class="block text-sm font-medium mb-1">Employee Name</label>
      <input type="text" name="employee_name" value="<?= htmlspecialchars($filters['employee_name']) ?>" placeholder="Type for hints..." class="w-full border rounded-lg p-2.5">
    </div>
    <div>
      <label class="block text-sm font-medium mb-1">Reference ID</label>
      <input type="text" name="reference_id" value="<?= htmlspecialchars($filters['reference_id']) ?>" placeholder="Type for hints..." class="w-full border rounded-lg p-2.5">
    </div>
    <div>
      <label class="block text-sm font-medium mb-1">Event Name</label>
      <select name="event_type" class="w-full border rounded-lg p-2.5">
        <option value="">-- Select --</option>
        <?php foreach ($eventTypes as $event): ?>
          <option value="<?= htmlspecialchars($event['event_name']) ?>" <?= $filters['event_type'] == $event['event_name'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($event['event_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="block text-sm font-medium mb-1">Status</label>
      <select name="status" class="w-full border rounded-lg p-2.5">
        <option value="">-- Select --</option>
        <?php foreach (['Initiated','Submitted','Approved','Rejected','Paid','Cancelled'] as $st): ?>
          <option value="<?= $st ?>" <?= $filters['status'] == $st ? 'selected' : '' ?>><?= $st ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="block text-sm font-medium mb-1">From Date</label>
      <input type="date" name="from_date" value="<?= htmlspecialchars($filters['from_date']) ?>" class="w-full border rounded-lg p-2.5">
    </div>
    <div>
      <label class="block text-sm font-medium mb-1">To Date</label>
      <input type="date" name="to_date" value="<?= htmlspecialchars($filters['to_date']) ?>" class="w-full border rounded-lg p-2.5">
    </div>
  </div>

  <div class="flex items-center justify-between mt-4">
  
    <div class="space-x-2">
      <a href="viewAssignClaim.php" class="px-4 py-2 bg-gray-200 rounded-lg hover:bg-gray-300">Reset</a>
    </div>
  </div>
</form>

<script>
function fetchFilteredResults() {
    let formData = new FormData(document.getElementById("filterForm"));

    fetch("ajax_filter_claims.php", {
        method: "POST",
        body: formData
    })
    .then(res => res.text())
    .then(html => {
        let table = $("#claimsTable").DataTable();

        // Clear old rows
        table.clear().draw();

        // Inject new rows
        $("#claimsTable tbody").html(html);

        // If there are actual data rows (not the "No records found" row), add to DataTable
        if ($("#claimsTable tbody tr").find("td[colspan]").length === 0) {
            table.rows.add($("#claimsTable tbody tr")).draw();
        }
        // Otherwise, just leave the "No records found" row visible
    });
}

// --- Debounce function to avoid excessive requests ---
function debounce(func, delay = 500) {
    let timeout;
    return function(...args) {
        clearTimeout(timeout);
        timeout = setTimeout(() => func.apply(this, args), delay);
    };
}

let debouncedFetch = debounce(fetchFilteredResults, 600);

// Auto-search for text inputs
document.querySelectorAll('#filterForm input[type="text"]').forEach(input => {
    input.addEventListener('input', debouncedFetch);
});

// Auto-search for date & selects
document.querySelectorAll('#filterForm select, #filterForm input[type="date"]').forEach(item => {
    item.addEventListener('change', fetchFilteredResults);
});

</script>

       <?php 
else: 
  
endif; 
?>


<?php
date_default_timezone_set('Asia/Manila');

// --- DB CONNECTIONS ---
include __DIR__ . '/../dbconnection/dbEmployee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';     // Claims DB
$claimConn = $conn;

// --- SESSION CHECK ---
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit();
}

// --- USER INFO ---
$emp_id = $_SESSION['user_id'];
$role   = strtolower($_SESSION['roles'] ?? 'employee');

// --- DATABASE NAMES ---
$employeeDB = 'hr3_employeedbhr3';
$claimsDB   = 'hr3_maindbhr3';

// --- CHECK IF event_types TABLE EXISTS ---
$eventTypesCheck = $claimConn->query("SHOW TABLES LIKE 'claim_event_types'");
$hasEventTypes = $eventTypesCheck && $eventTypesCheck->num_rows > 0;

// Select event labels
/* SELECT */
$eventSelect = $hasEventTypes ? "et.event_name AS event_name" : "c.event_type_id AS event_name";
$eventColumn = $hasEventTypes ? "et.event_name" : "c.event_type_id";

/* FILTERS */
if ($filters['event_type']) {
    $query .= " AND $eventColumn LIKE ?";
    $params[] = "%".$filters['event_type']."%";
    $types   .= "s";
}

$eventJoin = $hasEventTypes
    ? "LEFT JOIN {$claimsDB}.claim_event_types et ON c.event_type_id = et.event_type_id"
    : "";

// --- FIND EMPLOYEE UUID ---
$empUuid = null;

$stmtEmp = $empConn->prepare("
    SELECT employee_id 
    FROM employees 
    WHERE employee_id = ? OR employee_code = ? OR user_id = ?
");
$stmtEmp->bind_param("sss", $emp_id, $emp_id, $emp_id);
$stmtEmp->execute();
$res = $stmtEmp->get_result()->fetch_assoc();
$stmtEmp->close();

if ($res) {
    $empUuid = $res['employee_id'];
}


?>

<!-- ================== RESULTS ================== -->
<div class="bg-white shadow-md rounded-2xl p-6 mt-6">
  <div class="flex justify-between items-center mb-4">
    <h3 class="text-lg font-semibold text-gray-800">Employee Claims</h3>
    <span class="text-sm text-gray-600">(<?= count($claims) ?>) Records Found</span>
  </div>


<!-- Responsive Table Wrapper -->
<div class="overflow-x-auto w-full">
  <table id="claimsTable" class="min-w-full border border-gray-300 rounded-lg overflow-hidden text-sm md:text-base">
    <thead class="bg-gray-100 text-gray-700 uppercase text-xs md:text-sm">
      <tr>
        <th class="px-3 py-2 text-left">Reference ID</th>
        <th class="px-3 py-2 text-left">Employee Name</th>
        <th class="px-3 py-2 text-left">Event</th>
        <th class="px-3 py-2 text-left">Currency</th>
        <th class="px-3 py-2 text-left">Submitted Date</th>
        <th class="px-3 py-2 text-left">Status</th>
        <th class="px-3 py-2 text-right">Amount</th>
        <th class="px-3 py-2 text-center">Actions</th>
      </tr>
    </thead>
    <tbody class="bg-white divide-y divide-gray-200">
      <?php if (!empty($claims)): ?>
        <?php foreach ($claims as $row): ?>
          <tr class="hover:bg-gray-50 transition-colors">
            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['reference_id'] ?? '-') ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['employee_name'] ?? '-') ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['event_name'] ?? '-') ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['currency_code'] ?? '-') ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['submitted_date'] ?? '-') ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php 
                $status = htmlspecialchars($row['status'] ?? '');
                $statusColor = match(strtolower($status)) {
                  'approved'  => 'bg-green-100 text-green-700',
                  'submitted' => 'bg-blue-100 text-blue-700',
                  'pending'   => 'bg-yellow-100 text-yellow-700',
                  'rejected'  => 'bg-red-100 text-red-700',
                  'cancelled' => 'bg-purple-100 text-purple-700',
                  default     => 'bg-gray-100 text-gray-700'
                };
              ?>
              <span class="px-2 py-1 rounded-full text-xs font-medium <?= $statusColor ?>">
                <?= $status ?: '-' ?>
              </span>
            </td>
            <td class="px-3 py-2 text-right whitespace-nowrap"><?= number_format($row['total_amount'] ?? 0, 2) ?></td>
            <td class="px-3 py-2 text-center whitespace-nowrap">
              <a href="claims.php?claim_id=<?= $row['claim_id'] ?? 0 ?>" 
                 class="text-blue-600 hover:underline font-medium">View</a>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php else: ?>
        <tr>
          <td colspan="8" class="px-3 py-4 text-center text-gray-500">No claims found.</td>
        </tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<!-- jQuery + DataTables -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<script>
$(document).ready(function () {
    $('#claimsTable').DataTable({
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50, 100],
        ordering: true,
        searching: false,
        scrollX: true, // horizontal scrolling for mobile
        autoWidth: false, // prevent auto column width issues
        language: {
            search: "🔍 Search:",
            lengthMenu: "Show _MENU_ entries",
            info: "Showing _START_ to _END_ of _TOTAL_ claims",
            infoEmpty: "No records found.",
            emptyTable: "No claims records found.",
            paginate: {
                first: "First",
                last: "Last",
                next: "Next",
                previous: "Prev"
            }
        },
        columnDefs: [
            { orderable: false, targets: -1 } // Actions column not sortable
        ],
        drawCallback: function(settings) {
            if (!settings.aoData.length) {
                const colspan = settings.aoColumns.length;
                $(settings.nTBody).html(
                    '<tr><td colspan="' + colspan + '" class="text-center text-gray-500 py-4">No claims records found.</td></tr>'
                );
            }
        }
    });
});
</script>




      </main>
    </div>
  </div>
</body>
</html>
