<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

include __DIR__ . '/../../config/database/main.php';
$Main = $conn;

include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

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

    $sql = "UPDATE notification_role_status SET is_enabled = ? WHERE recipient_role = ?";
    $stmt = $Main->prepare($sql);
    $stmt->bind_param("is", $new_status, $role);
    $stmt->execute();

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

    if (in_array($notif['source_table'], ['employees', 'leave_requests', 'employee_shift_requests'])) {
        $query = '';
        $params = [];
        $types = '';

        switch ($notif['source_table']) {
            case 'employees':
                // Direct employee lookup
                $query = "SELECT CONCAT(e.first_name, ' ', COALESCE(e.middle_name, ''), ' ', e.last_name) as full_name,
                                 d.name as department_name
                          FROM employees e
                          LEFT JOIN departments d ON e.department_id = d.department_id
                          WHERE e.employee_id = ?";
                $params = [$notif['source_id']];
                $types = 's';
                break;

            case 'leave_requests':
                // FIXED: Use leave_request_id instead of id
                $query = "SELECT CONCAT(e.first_name, ' ', COALESCE(e.middle_name, ''), ' ', e.last_name) as full_name,
                                 d.name as department_name
                          FROM employees e
                          LEFT JOIN departments d ON e.department_id = d.department_id
                          WHERE e.employee_id = ?";

                // Get employee_id from leave_requests using leave_request_id
                $sql_leave = "SELECT employee_id FROM leave_requests WHERE leave_request_id = ?";
                $stmt_leave = $Main->prepare($sql_leave);
                $stmt_leave->bind_param("s", $notif['source_id']);
                $stmt_leave->execute();
                $result_leave = $stmt_leave->get_result();
                if ($leave_data = $result_leave->fetch_assoc()) {
                    $params = [$leave_data['employee_id']];
                    $types = 's';
                }
                $stmt_leave->close();
                break;

            case 'employee_shift_requests':
                // FIXED: Use request_id instead of id
                $query = "SELECT CONCAT(e.first_name, ' ', COALESCE(e.middle_name, ''), ' ', e.last_name) as full_name,
                                 d.name as department_name
                          FROM employees e
                          LEFT JOIN departments d ON e.department_id = d.department_id
                          WHERE e.employee_id = ?";

                // Get employee_id from employee_shift_requests using request_id
                $sql_shift = "SELECT employee_id FROM employee_shift_requests WHERE request_id = ?";
                $stmt_shift = $Main->prepare($sql_shift);
                $stmt_shift->bind_param("s", $notif['source_id']);
                $stmt_shift->execute();
                $result_shift = $stmt_shift->get_result();
                if ($shift_data = $result_shift->fetch_assoc()) {
                    $params = [$shift_data['employee_id']];
                    $types = 's';
                }
                $stmt_shift->close();
                break;
        }

        if (!empty($query) && !empty($params)) {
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
                    $stmtEmp->close();
                }
            } catch (Exception $e) {
                error_log("Error fetching employee data: " . $e->getMessage());
            }
        }
    }

    $notif['employee_name'] = $employeeName;
    $notif['department_name'] = $departmentName;
}
unset($notif);
?>


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Notification Management</title>
<link rel="icon" type="image/png" href="../picture/logo2.png" />
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden bg-gray-50">

<div class="flex h-full">
  <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>
  <div class="flex-1 flex flex-col overflow-y-auto">
    <main class="p-6 space-y-6">

      <div class="flex items-center justify-between border-b ">
        <h2 class="text-xl font-semibold text-gray-800">Notification Management</h2>
        <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
      </div>

      <?php include __DIR__ . '/../user/settingNavbar.php'; ?>

      <!-- Bulk Role Actions -->
      <div class="mb-6">
        <h3 class="text-sm font-semibold text-gray-700 uppercase tracking-wide mb-3">Bulk Actions by Role</h3>
        <div class="flex flex-wrap gap-3">
          <?php foreach(['admin','manager','employee'] as $role):
              $roleName = ucfirst($role);
          ?>
          <div class="inline-flex rounded-lg border border-gray-200 divide-x divide-gray-200 overflow-hidden bg-white shadow-sm">
            <span class="px-4 py-2 bg-gray-50 text-gray-700 text-sm font-medium"><?= $roleName ?></span>
            <button onclick="openConfirmModal('role','<?= $role ?>','enable','Are you sure you want to enable all <?= $roleName ?> notifications?')" class="ui-button ui-button-secondary px-3 py-2 text-sm text-green-600 hover:bg-green-50 hover:text-green-700 transition-colors">Enable All</button>
            <button onclick="openConfirmModal('role','<?= $role ?>','disable','Are you sure you want to disable all <?= $roleName ?> notifications?')" class="ui-button ui-button-secondary px-3 py-2 text-sm text-red-600 hover:bg-red-50 hover:text-red-700 transition-colors">Disable All</button>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Notifications Table -->
      <div class="overflow-x-auto mt-6 p-0 sm:p-6 md:p-8 lg:p-10">
        <table id="notificationsTable" class="ui-table min-w-90 border border-gray-300 rounded-lg text-sm">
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
              <td class="px-2 py-1 border-b"><?= htmlspecialchars($notif['employee_name'] ?? '-') ?></td>
              <td class="px-2 py-1 border-b"><?= htmlspecialchars($notif['department_name'] ?? '-') ?></td>
              <td class="px-2 py-1 border-b"><?= htmlspecialchars($notif['source_table']) ?></td>
              <td class="px-2 py-1 border-b"><span class="font-mono text-xs"><?= htmlspecialchars($notif['source_id']) ?></span></td>
              <td class="px-2 py-1 border-b"><?= htmlspecialchars($notif['title']) ?></td>
              <td class="px-2 py-1 border-b"><div class="max-w-xs truncate"><?= htmlspecialchars($notif['message']) ?></div></td>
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
                <button onclick="openConfirmModal('notif','<?= $notif['source_table'] ?>|<?= $notif['source_id'] ?>','<?= $notif['is_enabled'] ? 'disable' : 'enable' ?>','<?= $notif['is_enabled'] ? 'Disable' : 'Enable' ?> this notification?')" class="ui-button ui-button-secondary px-1 py-0.5 text-[10px] rounded text-white <?= $notif['is_enabled'] ? 'bg-red-500' : 'bg-green-600' ?>"><?= $notif['is_enabled'] ? 'Disable' : 'Enable' ?></button>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

    </main>
  </div>
</div>

<!-- DataTables -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script>
  $(document).ready(function () {
    $('#notificationsTable').DataTable({
      pageLength: 10,
      lengthMenu: [5,10,25,50],
      order: [[10,'desc']],
      columnDefs: [{ orderable: false, targets: [2,3,5,8,11] }],
      responsive: true
    });
  });
</script>

<!-- Confirm Modal -->
<div id="confirmModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50" data-ui-modal aria-labelledby="confirmModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div id="confirmModalContent" class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="ui-modal-header text-lg font-bold mb-4" id="confirmModalTitle">Confirm notification change</h2>
    <p class="mb-6 text-gray-600" id="confirmModalMessage"></p>
    <div class="ui-modal-footer flex justify-end space-x-3">
      <button onclick="closeConfirmModal()" class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close type="button">Cancel</button>
      <form id="confirmForm" method="POST"></form>
    </div>
  </div>
</div>

<script>
function openConfirmModal(type,id,action,message){
    document.getElementById('confirmModal').classList.remove('hidden');
    document.getElementById('confirmModalMessage').innerText = message;
    const modalContent = document.getElementById('confirmModalContent');
    setTimeout(()=>{modalContent.classList.remove('scale-95','opacity-0');modalContent.classList.add('scale-100','opacity-100');},10);

    const form = document.getElementById('confirmForm');
    form.innerHTML = '';
    if(type==='role'){
        form.innerHTML = `<input type="hidden" name="role_action" value="${action}"><input type="hidden" name="role_target" value="${id}"><button type="submit" class="ui-button ${action==='enable'?'ui-button-primary':'ui-button-danger'} px-4 py-2 rounded ${action==='enable'?'bg-green-600 hover:bg-green-700':'bg-red-600 hover:bg-red-700'} text-white">Yes, ${action==='enable'?'Enable':'Disable'}</button>`;
    }else if(type==='notif'){
        const parts=id.split('|');
        form.innerHTML = `<input type="hidden" name="source_table" value="${parts[0]}"><input type="hidden" name="source_id" value="${parts[1]}"><input type="hidden" name="new_status" value="${action==='enable'?1:0}"><button type="submit" class="ui-button ${action==='enable'?'ui-button-primary':'ui-button-danger'} px-4 py-2 rounded ${action==='enable'?'bg-green-600 hover:bg-green-700':'bg-red-600 hover:bg-red-700'} text-white">Yes, ${action==='enable'?'Enable':'Disable'}</button>`;
    }
}
function closeConfirmModal(){const modalContent=document.getElementById('confirmModalContent');modalContent.classList.add('scale-95','opacity-0');modalContent.classList.remove('scale-100','opacity-100');setTimeout(()=>{document.getElementById('confirmModal').classList.add('hidden');},200);}
</script>

</body>
</html>
