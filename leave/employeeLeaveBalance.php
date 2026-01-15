<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$roles = $_SESSION['roles'] ?? 'Employee'; // Role of logged-in user

$message = '';
$messageType = '';

include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;
include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn;

// ==========================
// Handle Edit / Update / Delete
// ==========================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_balance']) && in_array($roles, ['Admin','Manager'])) {
    $balance_id = intval($_POST['balance_id']);
    $total_days = intval($_POST['total_days']);

    $stmt = $shiftConn->prepare("UPDATE employee_leave_balance SET total_days=? WHERE id=?");
    $stmt->bind_param("ii", $total_days, $balance_id);
    if ($stmt->execute()) {
        $message = "Leave balance updated successfully!";
        $messageType = "success";
    } else {
        $message = "Error updating balance: " . $shiftConn->error;
        $messageType = "error";
    }
    $stmt->close();
}

if (isset($_GET['delete_id']) && in_array($roles, ['Admin','Manager'])) {
    $delete_id = intval($_GET['delete_id']);
    $stmt = $shiftConn->prepare("DELETE FROM employee_leave_balance WHERE id=?");
    $stmt->bind_param("i", $delete_id);
    if ($stmt->execute()) {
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
$employees = $empConn->query("SELECT employee_id, first_name, last_name FROM hr3_employeedbhr3.employees ORDER BY first_name")->fetch_all(MYSQLI_ASSOC);
$leaveTypes = $shiftConn->query("SELECT leave_type_id, leave_name FROM leave_types ORDER BY leave_name")->fetch_all(MYSQLI_ASSOC);

// ==========================
// Fetch All Leave Balances
// ==========================
$balances = $shiftConn->query("
    SELECT elb.id AS balance_id, e.first_name, e.last_name, lt.leave_name, elb.total_days, elb.used_days, (elb.total_days - elb.used_days) AS remaining_days
    FROM employee_leave_balance elb
    JOIN hr3_employeedbhr3.employees e ON elb.employee_id = e.employee_id
    JOIN leave_types lt ON elb.leave_type_id = lt.leave_type_id
    ORDER BY e.first_name, lt.leave_name
")->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Leave | Employee Leave Balances</title>
  <script src="https://cdn.tailwindcss.com"></script>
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
</head>

<body class="h-screen overflow-hidden">

<div class="flex h-full">
  <!-- Sidebar -->
  <?php include '../sidebar.php'; ?>

  <!-- Main -->
  <div class="flex-1 flex flex-col overflow-y-auto">
    <main class="p-6 bg-gray-100 flex-1">
      <div class="flex items-center justify-between border-b">
        <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Leave Management</h2>
        <?php include '../profile.php'; ?>
      </div>

      <?php include 'leavenavbar.php'; ?>

    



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

  <!-- Optional mobile scroll hint
  <div class="text-xs text-gray-500 mb-2 sm:hidden">
    ← Swipe left / right to see full table →
  </div> -->

  <div class="overflow-x-auto overflow-y-hidden">
    <table class="min-w-[800px] w-full border-collapse border text-sm whitespace-nowrap" id="balanceTable">
      <thead class="bg-gray-200 text-sm">
        <tr>
          <th class="border px-3 py-2">Employee</th>
          <th class="border px-3 py-2">Leave Type</th>
          <th class="border px-3 py-2">Total Days</th>
          <th class="border px-3 py-2 text-center">Used Days</th>
          <th class="border px-3 py-2 text-center">Remaining</th>
          <?php if (in_array($roles, ['Admin','Manager'])): ?>
          <th class="border px-3 py-2">Actions</th>
          <?php endif; ?>
        </tr>
      </thead>
<tbody>
<?php
$prevEmployee = '';
$rowCount = 0;
foreach ($balances as $index => $b):
    $currentEmployee = $b['first_name'].' '.$b['last_name'];

    // Count how many leave types this employee has
    $employeeLeaves = array_filter($balances, fn($bal) => $bal['first_name'].' '.$bal['last_name'] === $currentEmployee);
    $rowspan = count($employeeLeaves);

    if ($currentEmployee !== $prevEmployee):
        $firstRow = true;
    endif;
?>
<tr class="hover:bg-gray-50">
    <?php if ($currentEmployee !== $prevEmployee): ?>
        <td class="border px-3 py-2" rowspan="<?= $rowspan ?>"><?= htmlspecialchars($currentEmployee) ?></td>
    <?php endif; ?>
    <td class="border px-3 py-2"><?= htmlspecialchars($b['leave_name']) ?></td>
    <td class="border px-3 py-2">
        <?php if (in_array($roles, ['Admin','Manager'])): ?>
        <form method="POST" class="flex items-center gap-2">
            <input type="number" name="total_days" value="<?= $b['total_days'] ?>" class="w-20 border p-1 rounded" required>
            <input type="hidden" name="balance_id" value="<?= $b['balance_id'] ?>">
            <button type="submit" name="update_balance" class="bg-blue-600 hover:bg-blue-700 text-white px-2 py-1 rounded">Update</button>
        </form>
        <?php else: ?>
          <?= $b['total_days'] ?>
        <?php endif; ?>
    </td>
    <td class="border px-3 py-2 text-center"><?= $b['used_days'] ?></td>
    <td class="border px-3 py-2 text-center"><?= $b['remaining_days'] ?></td>
    <?php if (in_array($roles, ['Admin','Manager'])): ?>
    <td class="border px-3 py-2">
        <button onclick="openDeleteModal(<?= $b['balance_id'] ?>)" 
                class="px-3 py-1 bg-red-500 text-white rounded hover:bg-red-600">
            Delete
        </button>
    </td>
    <?php endif; ?>
</tr>
<?php
$prevEmployee = $currentEmployee;
endforeach;
?>
</tbody>

    </table>
  </div>
</div>

<!-- jQuery + DataTables JS -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<script>
  $(document).ready(function () {
    $('#balanceTable').DataTable({
      "pageLength": 10,
      "lengthMenu": [5, 10, 25, 50, 100],
      "ordering": true,
      "searching": true,
      "language": {
        "search": "🔍 Search:",
        "searchPlaceholder": "Search balances...",
        "lengthMenu": "Show _MENU_ entries",
        "info": "Showing _START_ to _END_ of _TOTAL_ balances",
        "paginate": {
          "first": "First",
          "last": "Last",
          "next": "Next",
          "previous": "Prev"
        }
      }
    });
  });
</script>


<!-- Delete Modal -->
<div id="deleteModal" class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50 transition-opacity duration-300 opacity-0">
  <div class="bg-white rounded-lg shadow-lg w-96 p-6 transform scale-90 transition-transform duration-300">
    <h2 class="text-lg font-bold mb-4">Are you sure?</h2>
    <p class="mb-6 text-gray-600">The selected leave request will be permanently deleted. Continue?</p>
    <div class="flex justify-end space-x-3">
      <button onclick="closeDeleteModal()" class="px-4 py-2 rounded bg-gray-300 hover:bg-gray-400">Cancel</button>
      <a id="confirmDeleteBtn" href="#" class="px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">Delete</a>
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
    setTimeout(() => {
        modal.classList.add("hidden");
    }, 300); // match duration-300
}
</script>

</body>
</html>
