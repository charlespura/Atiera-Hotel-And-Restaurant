<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

include __DIR__ . '/../dbconnection/mainDb.php';
$Main = $conn;

include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;

session_start();

/* -----------------------------
   AUTH CHECK (ADMIN ONLY)
--------------------------------*/
if (!isset($_SESSION['user_id']) || strtolower($_SESSION['roles']) !== 'admin') {
    die('Access denied');
}

/* -----------------------------
   HANDLE GLOBAL ENABLE / DISABLE PER NOTIFICATION
--------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['role_target'], $_POST['role_action'])) {
    $role = $_POST['role_target'];
    $action = $_POST['role_action'];
    $new_status = $action === 'enable' ? 1 : 0;

    // Update global role status table
    $sql = "UPDATE notification_role_status SET is_enabled = ? WHERE recipient_role = ?";
    $stmt = $Main->prepare($sql);
    $stmt->bind_param("is", $new_status, $role);
    $stmt->execute();

    // Also update existing notifications for that role
    $sql2 = "UPDATE notifications SET is_enabled = ? WHERE recipient_role = ?";
    $stmt2 = $Main->prepare($sql2);
    $stmt2->bind_param("is", $new_status, $role);
    $stmt2->execute();

    header("Location: notificationManagement.php");
    exit;
}

/* -----------------------------
   HANDLE SINGLE NOTIFICATION ENABLE/DISABLE
--------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['source_table'], $_POST['source_id'], $_POST['new_status'])) {
    $source_table = $_POST['source_table'];
    $source_id = $_POST['source_id'];
    $new_status = $_POST['new_status'];

    // Update single notification status
    $sql = "UPDATE notifications SET is_enabled = ? WHERE source_table = ? AND source_id = ?";
    $stmt = $Main->prepare($sql);
    $stmt->bind_param("iss", $new_status, $source_table, $source_id);
    $stmt->execute();

    header("Location: notificationManagement.php");
    exit;
}

/* -----------------------------
   FETCH ALL NOTIFICATIONS
--------------------------------*/
$sql = "SELECT * FROM notifications ORDER BY created_at DESC";
$stmt = $Main->prepare($sql);
$stmt->execute();
$result = $stmt->get_result();
$notifications = $result->fetch_all(MYSQLI_ASSOC);

// Fetch employee and department info for each notification
foreach ($notifications as &$notif) {
    $employeeName = null;
    $departmentName = null;
    
    // Only process if source_table is one that has employee data
    if (in_array($notif['source_table'], ['employees', 'leave_requests', 'employee_shift_requests'])) {
        $query = '';
        $params = [];
        $types = '';
        
        switch ($notif['source_table']) {
            case 'employees':
                // For employee records directly
                $query = "SELECT CONCAT(first_name, ' ', COALESCE(middle_name, ''), ' ', last_name) as full_name, 
                                 d.name as department_name 
                          FROM employees e 
                          LEFT JOIN departments d ON e.department_id = d.department_id 
                          WHERE e.employee_id = ?";
                $params = [$notif['source_id']];
                $types = 's';
                break;
                
            case 'leave_requests':
                // For leave requests - try to get employee from leave_requests table
                try {
                    $query = "SELECT CONCAT(e.first_name, ' ', COALESCE(e.middle_name, ''), ' ', e.last_name) as full_name, 
                                     d.name as department_name 
                              FROM employees e 
                              LEFT JOIN departments d ON e.department_id = d.department_id 
                              WHERE e.employee_id = (SELECT employee_id FROM leave_requests WHERE leave_request_id = ? LIMIT 1)";
                    $params = [$notif['source_id']];
                    $types = 's';
                } catch (Exception $e) {
                    // If leave_requests doesn't exist in employee DB, skip
                    continue;
                }
                break;
                
            case 'employee_shift_requests':
                // For shift requests
                try {
                    $query = "SELECT CONCAT(e.first_name, ' ', COALESCE(e.middle_name, ''), ' ', e.last_name) as full_name, 
                                     d.name as department_name 
                              FROM employees e 
                              LEFT JOIN departments d ON e.department_id = d.department_id 
                              WHERE e.employee_id = (SELECT employee_id FROM employee_shift_requests WHERE shift_request_id = ? LIMIT 1)";
                    $params = [$notif['source_id']];
                    $types = 's';
                } catch (Exception $e) {
                    // If employee_shift_requests doesn't exist, skip
                    continue;
                }
                break;
        }
        
        if (!empty($query)) {
            try {
                $stmtEmp = $empConn->prepare($query);
                if ($stmtEmp) {
                    $stmtEmp->bind_param($types, ...$params);
                    $stmtEmp->execute();
                    $resultEmp = $stmtEmp->get_result();
                    if ($empData = $resultEmp->fetch_assoc()) {
                        $employeeName = trim($empData['full_name']);
                        $departmentName = $empData['department_name'];
                    }
                }
            } catch (Exception $e) {
                // Silently fail - employee data just won't be displayed
                error_log("Error fetching employee data: " . $e->getMessage());
            }
        }
    }
    
    $notif['employee_name'] = $employeeName;
    $notif['department_name'] = $departmentName;
}
unset($notif); // Break reference
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Notification Management</title>
  <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="src/output.css">
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
</head>
<body class="h-screen overflow-hidden bg-gray-50">

<div class="flex h-full">

  <!-- Sidebar -->
  <?php include '../sidebar.php'; ?>

  <!-- Main Content -->
  <div class="flex-1 flex flex-col overflow-y-auto">
    <main class="p-6 space-y-6">

      <!-- Header -->
      <div class="flex items-center justify-between border-b pb-4">
        <h2 class="text-xl font-semibold text-gray-800">
          Notification Management
        </h2>
        <?php include '../profile.php'; ?>
      </div>

      <?php include '../user/settingNavbar.php'; ?>

      <!-- Global Disable Buttons --><!-- Compact Role Controls -->
<div class="mb-6">
    <h3 class="text-sm font-semibold text-gray-700 uppercase tracking-wide mb-3">Bulk Actions by Role</h3>
    
    <div class="flex flex-wrap gap-3">
        <?php foreach(['admin','manager','employee'] as $role): 
            $roleName = ucfirst($role);
        ?>
        <div class="inline-flex rounded-lg border border-gray-200 divide-x divide-gray-200 overflow-hidden bg-white shadow-sm">
            <span class="px-4 py-2 bg-gray-50 text-gray-700 text-sm font-medium">
                <?= $roleName ?>
            </span>
            <button onclick="openConfirmModal('role','<?= $role ?>','enable','Are you sure you want to enable all <?= $roleName ?> notifications?')"
                    class="px-3 py-2 text-sm text-green-600 hover:bg-green-50 hover:text-green-700 transition-colors">
                Enable All
            </button>
            <button onclick="openConfirmModal('role','<?= $role ?>','disable','Are you sure you want to disable all <?= $roleName ?> notifications?')"
                    class="px-3 py-2 text-sm text-red-600 hover:bg-red-50 hover:text-red-700 transition-colors">
                Disable All
            </button>
        </div>
        <?php endforeach; ?>
    </div>
</div>
   <!-- Include jQuery and DataTables (once) -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>

<!-- Notifications Table -->
<div class="overflow-x-auto mt-6 p-0 sm:p-6 md:p-8 lg:p-10 ">
  <table id="notificationsTable" class="min-w-90 border border-gray-300 rounded-lg text-sm">
    <thead class="bg-gray-100 text-xs">
      <tr>
        <th class="px-2 py-1 border-b">ID</th>
        <th class="px-2 py-1 border-b">Role</th>
        <th class="px-2 py-1 border-b">Employee</th>
        <th class="px-2 py-1 border-b">Department</th>
        <th class="px-2 py-1 border-b">Source Table</th>
        <th class="px-2 py-1 border-b">Source ID</th>
        <th class="px-2 py-1 border-b">Title</th>
        <th class="px-2 py-1 border-b">Message</th>
        <th class="px-2 py-1 border-b">Read Status</th>
        <th class="px-2 py-1 border-b">Enabled</th>
        <th class="px-2 py-1 border-b">Created At</th>
        <th class="px-2 py-1 border-b">Action</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($notifications as $notif): ?>
        <tr class="<?= !$notif['is_enabled'] ? 'bg-gray-200 opacity-70' : '' ?>">
          <td class="px-2 py-1 border-b"><?= $notif['notification_id'] ?></td>
          <td class="px-2 py-1 border-b"><?= htmlspecialchars($notif['recipient_role']) ?></td>
          <td class="px-2 py-1 border-b">
            <?php if (!empty($notif['employee_name'])): ?>
              <?= htmlspecialchars($notif['employee_name']) ?>
            <?php else: ?>
              <span class="text-gray-400">-</span>
            <?php endif; ?>
          </td>
          <td class="px-2 py-1 border-b">
            <?php if (!empty($notif['department_name'])): ?>
              <?= htmlspecialchars($notif['department_name']) ?>
            <?php else: ?>
              <span class="text-gray-400">-</span>
            <?php endif; ?>
          </td>
          <td class="px-2 py-1 border-b"><?= htmlspecialchars($notif['source_table']) ?></td>
          <td class="px-2 py-1 border-b">
            <span class="font-mono text-xs"><?= htmlspecialchars($notif['source_id']) ?></span>
          </td>
          <td class="px-2 py-1 border-b"><?= htmlspecialchars($notif['title']) ?></td>
          <td class="px-2 py-1 border-b">
            <div class="max-w-xs truncate"><?= htmlspecialchars($notif['message']) ?></div>
          </td>
          <td class="px-2 py-1 border-b">
            <span class="<?= $notif['is_read'] ? 'text-blue-600 font-semibold' : 'text-yellow-600 font-semibold' ?>">
              <?= $notif['is_read'] ? 'Read' : 'Unread' ?>
            </span>
          </td>
          <td class="px-2 py-1 border-b">
            <span class="<?= $notif['is_enabled'] ? 'text-green-600 font-semibold' : 'text-red-600 font-semibold' ?>">
              <?= $notif['is_enabled'] ? 'Enabled' : 'Disabled' ?>
            </span>
          </td>
          <td class="px-2 py-1 border-b"><?= date('M d, Y h:i A', strtotime($notif['created_at'])) ?></td>
          <td class="px-2 py-1 border-b">
            <button onclick="openConfirmModal('notif','<?= $notif['source_table'] ?>|<?= $notif['source_id'] ?>','<?= $notif['is_enabled'] ? 'disable' : 'enable' ?>','<?= $notif['is_enabled'] ? 'Disable' : 'Enable' ?> this notification?')"
                    class="px-1 py-0.5 text-[10px] rounded text-white <?= $notif['is_enabled'] ? 'bg-red-500' : 'bg-green-600' ?>">
              <?= $notif['is_enabled'] ? 'Disable' : 'Enable' ?>
            </button>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<!-- Initialize DataTable -->
<script>
  $(document).ready(function () {
    $('#notificationsTable').DataTable({
      pageLength: 10,
      lengthMenu: [5, 10, 25, 50],
      order: [[10, 'desc']],       // Sort by Created At (column 10)
      columnDefs: [
        { orderable: false, targets: [2, 3, 5, 8, 11] } // Disable sorting on Employee, Department, Source ID, Read Status, and Action columns
      ],
      responsive: true
    });
  });
</script>

<!-- Compact Tailwind-friendly styling -->
<style>
  .dataTables_wrapper select,
  .dataTables_wrapper input {
    padding: 2px 6px;
    border: 1px solid #d1d5db;
    border-radius: 4px;
    font-size: 12px;
  }
</style>

      

    </main>
  </div>
</div>
<!-- Confirm Modal -->
      <div id="confirmModal" class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50">
        <div id="confirmModalContent" 
             class="bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
          <h2 class="text-lg font-bold mb-4">Are you Sure?</h2>
          <p class="mb-6 text-gray-600" id="confirmModalMessage"></p>
          
          <div class="flex justify-end space-x-3">
            <button onclick="closeConfirmModal()" 
                    class="px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700">
              Cancel
            </button>
            <form id="confirmForm" method="POST">
              <button type="submit"
                      class="px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white"
                      id="confirmBtn">
                Yes, Proceed
              </button>
            </form>
          </div>
        </div>
      </div>
<script>
function openConfirmModal(type, id, action, message){
    document.getElementById('confirmModal').classList.remove('hidden');
    document.getElementById('confirmModalMessage').innerText = message;

    const modalContent = document.getElementById('confirmModalContent');
    setTimeout(() => {
        modalContent.classList.remove('scale-95','opacity-0');
        modalContent.classList.add('scale-100','opacity-100');
    }, 10);

    const form = document.getElementById('confirmForm');
    form.innerHTML = '';

    if(type === 'role'){
        // For role-based Enable/Disable
        const new_status = action === 'enable' ? 1 : 0;

        form.innerHTML = `
          <input type="hidden" name="role_action" value="${action}">
          <input type="hidden" name="role_target" value="${id}">
          <button type="submit" class="px-4 py-2 rounded ${action === 'enable' ? 'bg-green-600 hover:bg-green-700' : 'bg-red-600 hover:bg-red-700'} text-white">
            Yes, ${action === 'enable' ? 'Enable' : 'Disable'}
          </button>
        `;
    } else if(type === 'notif'){
        // Per-notification enable/disable
        const parts = id.split('|');
        const source_table = parts[0];
        const source_id = parts[1];
        const new_status = action === 'enable' ? 1 : 0;

        form.innerHTML = `
          <input type="hidden" name="source_table" value="${source_table}">
          <input type="hidden" name="source_id" value="${source_id}">
          <input type="hidden" name="new_status" value="${new_status}">
          <button type="submit" class="px-4 py-2 rounded ${action === 'enable' ? 'bg-green-600 hover:bg-green-700' : 'bg-red-600 hover:bg-red-700'} text-white">
            Yes, ${action === 'enable' ? 'Enable' : 'Disable'}
          </button>
        `;
    }
}

function closeConfirmModal(){
    const modalContent = document.getElementById('confirmModalContent');
    modalContent.classList.add('scale-95','opacity-0');
    modalContent.classList.remove('scale-100','opacity-100');
    setTimeout(() => {
        document.getElementById('confirmModal').classList.add('hidden');
    }, 200);
}

</script>

</body>
</html>