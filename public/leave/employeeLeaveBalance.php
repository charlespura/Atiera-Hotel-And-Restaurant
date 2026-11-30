<?php
require_once __DIR__ . '/../../bootstrap/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
error_reporting(E_ALL);

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$roles = $_SESSION['roles'] ?? 'Employee'; // Role of logged-in user
$userId = $_SESSION['user_id'] ?? null;    // Logged-in user ID

$message = '';
$messageType = '';

include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
$shiftConn = $conn;

// ==========================
// Handle Edit / Update / Delete
// ==========================
// Balances are HR's (leave.balance.manage): never below the days already used, never in a closed year.
$canManageBalance = in_array(hr_scope('leave.balance.manage'), ['department', 'all'], true);
$balanceInScope = static function (?array $row): bool {
    return $row !== null && hr_can('leave.balance.manage', ['employee_id' => $row['employee_id'], 'department_id' => $row['department_id']]);
};
$balanceRow = static fn (int $id): ?array => hr3n_rows(hr3n_db('main'), 'SELECT b.employee_id, b.leave_type_id, b.year, b.total_days, b.used_days, b.closed_at, e.department_id
    FROM employee_leave_balance b JOIN employees e ON e.employee_id = b.employee_id WHERE b.id = ?', [$id])[0] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_balance']) && $canManageBalance) {
    $balance_id = intval($_POST['balance_id']);
    $total_days = round(max(0, (float) $_POST['total_days']), 2);

    $before = $balanceRow($balance_id);
    if (!$balanceInScope($before)) {
        $message = "Leave balance not found.";
        $messageType = "error";
    } elseif ($before['closed_at'] !== null) {
        $message = "The {$before['year']} leave year is closed: its balances can no longer change.";
        $messageType = "error";
    } elseif ($total_days < (float) $before['used_days']) {
        $message = "The total cannot be less than the " . (float) $before['used_days'] . " day(s) already used.";
        $messageType = "error";
    } else {
        $stmt = $shiftConn->prepare("UPDATE employee_leave_balance SET total_days=? WHERE id=?");
        $stmt->bind_param("di", $total_days, $balance_id);
        if ($stmt->execute()) {
            hr3_notify_leave_balance($before['employee_id'], $before['leave_type_id'], $before['total_days'], $total_days); // bell only
            hr3_audit('leave.balance.update', ['description' => 'Changed a leave balance from ' . (float) $before['total_days'] . ' to ' . $total_days . ' day(s)', 'details' => ['balance_id' => $balance_id, 'year' => $before['year']]]);
            $message = "Leave balance updated successfully!";
            $messageType = "success";
        } else {
            $message = "Error updating balance: " . $shiftConn->error;
            $messageType = "error";
        }
        $stmt->close();
    }
}

// A POST with the form token (app/Support/csrf_guard.php): a link can no longer delete.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id']) && $canManageBalance) {
    $delete_id = intval($_POST['delete_id']);
    $row = $balanceRow($delete_id);
    // A balance that days were taken from is history: set it to what was used instead of deleting it.
    $stmt = $shiftConn->prepare("DELETE FROM employee_leave_balance WHERE id=? AND used_days = 0 AND closed_at IS NULL");
    $stmt->bind_param("i", $delete_id);
    if (!$balanceInScope($row)) {
        $message = "Leave balance not found.";
        $messageType = "error";
    } elseif ((float) $row['used_days'] > 0 || $row['closed_at'] !== null) {
        $message = "This balance was already used (or its year is closed), so it is kept. Lower the total to the days used instead.";
        $messageType = "error";
    } elseif ($stmt->execute()) {
        $message = "Leave balance deleted!";
        $messageType = "success";
    } else {
        $message = "Error deleting balance: " . $shiftConn->error;
        $messageType = "error";
    }
    $stmt->close();
}

// ==========================
// Fetch Employees & Leave Types
// ==========================
$employees = $empConn->query("SELECT employee_id, first_name, last_name FROM employees ORDER BY first_name")->fetch_all(MYSQLI_ASSOC);
$leaveTypes = $shiftConn->query("SELECT leave_type_id, leave_name FROM leave_types ORDER BY leave_name")->fetch_all(MYSQLI_ASSOC);

// ==========================
// Determine Manager Department
// ==========================
$userDeptId = null;
if ($roles === 'Manager') {
    $stmtDept = $shiftConn->prepare("SELECT department_id FROM employees WHERE user_id=? LIMIT 1");
    $stmtDept->bind_param("s", $userId);
    $stmtDept->execute();
    $resDept = $stmtDept->get_result();
    if ($rowDept = $resDept->fetch_assoc()) {
        $userDeptId = $rowDept['department_id'];
    }
    $stmtDept->close();
}

// ==========================
// Fetch Leave Balances
// ==========================
$sql = "
    SELECT elb.id AS balance_id, elb.year, e.first_name, e.last_name, lt.leave_name,
           elb.total_days, elb.used_days, (elb.total_days - elb.used_days) AS remaining_days, elb.carried_over, elb.converted_days, elb.closed_at
    FROM employee_leave_balance elb
    JOIN employees e ON elb.employee_id = e.employee_id
    JOIN leave_types lt ON elb.leave_type_id = lt.leave_type_id
    WHERE elb.year = " . (int) ($_GET['year'] ?? date('Y')) . "
";

// Apply department filter if Manager (department IDs are text, e.g. "demo-dept-kitchen":
// the old intval() turned them into 0 and showed the wrong rows).
if ($roles === 'Manager' && $userDeptId) {
    $sql .= " AND e.department_id = '" . $shiftConn->real_escape_string((string) $userDeptId) . "'";
}

$sql .= " ORDER BY e.first_name, lt.leave_name";

$balances = $shiftConn->query($sql)->fetch_all(MYSQLI_ASSOC);
?>



<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Leave | Employee Leave Balances</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>
    document.addEventListener("DOMContentLoaded", () => lucide.createIcons());
    function openDeleteModal(id) {
      document.getElementById("deleteModal").classList.remove("hidden");
      document.getElementById("confirmDeleteBtn").href = "?delete_id=" + id;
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
        <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Leave Management | Employee Leave Balances</h2>
        <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
      </div>
      <?php include __DIR__ . '/leavenavbar.php'; ?>

    
<style>
  /* Hide repeated employee names */
.employee-name {
    font-weight: 500;
}

/* JS will hide duplicates after the first occurrence */

</style>


<h2 class="text-xl font-semibold mb-4 mt-4">Employee Leave Balances</h2>

<?php if ($message): ?>
<div class="mb-4 px-4 py-3 rounded-lg text-white <?= $messageType === 'success' ? 'bg-green-500' : 'bg-red-500' ?>">
    <?= htmlspecialchars($message) ?>
</div>
<?php endif; ?>


<!-- DataTables CSS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<!-- Leave Balance Table -->
<div class="bg-white shadow rounded-2xl p-6 relative -mx-4 sm:-mx-0">

  <h3 class="text-lg font-semibold mb-4">Leave Balances</h3>
  <form method="GET" class="mb-3 flex items-center gap-2 text-sm">
    <label for="balanceYear">Year</label>
    <select id="balanceYear" name="year" class="border rounded p-1" onchange="this.form.submit()">
      <?php $shownYear = (int) ($_GET['year'] ?? date('Y')); foreach (range((int) date('Y') + 1, (int) date('Y') - 3) as $y): ?>
        <option value="<?= $y ?>"<?= $y === $shownYear ? ' selected' : '' ?>><?= $y ?></option>
      <?php endforeach; ?>
    </select>
    <span class="text-gray-500">Carried-over days are included in the total; a closed year cannot change.</span>
  </form>

  <!-- Optional mobile scroll hint
  <div class="text-xs text-gray-500 mb-2 sm:hidden">
    ← Swipe left / right to see full table →
  </div> -->

<div class="overflow-x-auto overflow-y-hidden">
    <table class="ui-table min-w-[800px] w-full border-collapse border text-sm whitespace-nowrap" id="balanceTable">
        <thead class="bg-gray-200 text-sm">
            <tr>
                <th class="border px-3 py-2">Employee</th>
                <th class="border px-3 py-2">Leave Type</th>
                <th class="border px-3 py-2">Total Days</th>
                <th class="border px-3 py-2 text-center">Used Days</th>
                <th class="border px-3 py-2 text-center">Remaining</th>
                <th class="border px-3 py-2">Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php
        $prevEmployee = '';
        foreach ($balances as $b):
            $currentEmployee = $b['first_name'].' '.$b['last_name'];
        ?>
        <tr class="hover:bg-gray-50">
            <td class="border px-3 py-2 employee-name">
                <?= htmlspecialchars($currentEmployee) ?>
            </td>
            <td class="border px-3 py-2"><?= htmlspecialchars($b['leave_name']) ?></td>
            <td class="border px-3 py-2">
                <?php if ($canManageBalance && $b['closed_at'] === null): ?>
                    <form method="POST" class="flex items-center gap-2">
                        <input type="number" name="total_days" value="<?= $b['total_days'] ?>" min="<?= (float) $b['used_days'] ?>" step="0.5" class="w-20 border p-1 rounded" required>
                        <input type="hidden" name="balance_id" value="<?= $b['balance_id'] ?>">
                        <button type="submit" name="update_balance" class="ui-action ui-action-edit bg-blue-600 hover:bg-blue-700 text-white px-2 py-1 rounded" data-ui-action="edit" title="Update leave balance" aria-label="Update leave balance"><i data-lucide="pencil" aria-hidden="true"></i> Update</button>
                    </form>
                <?php else: ?>
                    <?= $b['total_days'] ?>
                <?php endif; ?>
            </td>
            <td class="border px-3 py-2 text-center"><?= $b['used_days'] ?></td>
            <td class="border px-3 py-2 text-center"><?= $b['remaining_days'] ?></td>
            <td class="border px-3 py-2">
                <?php if ($canManageBalance && (float) $b['used_days'] == 0 && $b['closed_at'] === null): ?>
                    <button onclick="openDeleteModal(<?= $b['balance_id'] ?>)" 
                            class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" title="Delete leave balance" aria-label="Delete leave balance" type="button"><i data-lucide="trash-2" aria-hidden="true"></i>
                        <span class="sr-only">Delete leave balance</span>
                    </button>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

</div>

<!-- jQuery + DataTables JS -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<script>
$(document).ready(function() {
    var table = $('#balanceTable').DataTable({
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50],
        ordering: true,
        order: [[0, 'asc']],
        columnDefs: [
            { orderable: false, targets: 5 } // Actions column
        ],
        language: {
            search: "Filter records:",
            lengthMenu: "Show _MENU_ entries",
            info: "Showing _START_ to _END_ of _TOTAL_ records",
            paginate: { previous: "Prev", next: "Next" }
        },
        responsive: true,
        autoWidth: false
    });

    function hideDuplicates(){
        var prev = null;
        $('#balanceTable tbody tr').each(function(){
            var current = $(this).find('td.employee-name').text().trim();
            if(current === prev){
                $(this).find('td.employee-name').text(''); // hide duplicate
            } else {
                prev = current;
            }
        });
    }

    // Hide duplicates initially
    hideDuplicates();

    // Hide duplicates after every draw (pagination, search, sort)
    table.on('draw', function(){
        hideDuplicates();
    });
});

</script>



<!-- Delete Modal -->
<div id="deleteModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300 opacity-0" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="employeeLeaveBalance-deleteModal-title">
  <div class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-90 transition-transform duration-300">
    <h2 class="ui-modal-title text-lg font-bold mb-4" id="employeeLeaveBalance-deleteModal-title">Are you sure?</h2>
    <p class="mb-6 text-gray-600">The selected leave request will be permanently deleted. Continue?</p>
    <div class="ui-modal-footer flex justify-end space-x-3">
      <button onclick="closeDeleteModal()" class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400" data-ui-modal-close="" aria-label="Cancel" type="button">Cancel</button>
      <a id="confirmDeleteBtn" href="#" data-hr-post class="ui-button ui-button-danger px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">Delete</a>
    </div>
  </div>
</div>

<script>
function openDeleteModal(id) {
    const modal = document.getElementById("deleteModal");
    const confirmBtn = document.getElementById("confirmDeleteBtn");
    confirmBtn.href = "?delete_id=" + id;

    modal.classList.remove("hidden");
    setTimeout(() => {
        modal.classList.remove("opacity-0");
        modal.firstElementChild.classList.remove("scale-90");
    }, 10); // tiny delay to trigger transition
}

function closeDeleteModal() {
    const modal = document.getElementById("deleteModal");
    modal.classList.add("opacity-0");
    modal.firstElementChild.classList.add("scale-90");
    modal.classList.add("hidden");
}
</script>

</body>
</html>
