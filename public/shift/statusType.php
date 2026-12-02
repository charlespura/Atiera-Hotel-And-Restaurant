<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);
?>

<?php
include __DIR__ . '/../../config/database/connection.php';
$shiftConn = $conn;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $status_id = $_POST['status_id'] ?? '';
    $status_name = $_POST['status_name'] ?? '';
    $description = $_POST['description'] ?? '';
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($action === 'add') {
        $stmt = $shiftConn->prepare("INSERT INTO request_statuses (status_id, status_name, description, is_active, created_at, updated_at) VALUES (UUID(), ?, ?, ?, NOW(), NOW())");
        $stmt->bind_param("ssi", $status_name, $description, $is_active);
        $stmt->execute();
    } elseif ($action === 'edit' && $status_id) {
        $stmt = $shiftConn->prepare("UPDATE request_statuses SET status_name=?, description=?, is_active=?, updated_at=NOW() WHERE status_id=?");
        $stmt->bind_param("ssis", $status_name, $description, $is_active, $status_id);
        $stmt->execute();
    } elseif ($action === 'delete' && $status_id) {
        $stmt = $shiftConn->prepare("DELETE FROM request_statuses WHERE status_id=?");
        $stmt->bind_param("s", $status_id);
        $stmt->execute();
    }

    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

?>

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Shift and Schedule | Status Types'); ?>
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and Schedule | Status Types', 'shift'); ?>

<?php
// Fetch all request statuses
$result = $shiftConn->query("SELECT * FROM request_statuses ORDER BY created_at DESC
");
?>

<div class="container mx-auto p-6">
    <h2 class="hr-card-title">Manage Request Statuses</h2>

    <!-- Add / Edit Form -->
    <form method="post" class="mb-6 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
        <input type="hidden" name="action" value="add" id="form_action">
        <input type="hidden" name="status_id" id="status_id">
        
        <div>
            <label class="hr-label">Status Name</label>
            <input type="text" name="status_name" id="status_name" required class="hr-input">
        </div>
        <div>
            <label class="hr-label">Description</label>
            <input type="text" name="description" id="description" class="hr-input">
        </div>
        <div class="flex items-center">
            <input type="checkbox" name="is_active" id="is_active" checked class="mr-2">
            <label for="is_active">Active</label>
        </div>
        <div>
            <button type="submit" class="ui-button ui-button-primary w-full sm:w-auto" id="form_submit">Add</button>
        </div>
    </form>

    <!-- Status Table -->
    <div class="ui-table-scroll">
        <table class="ui-table">
            <thead>
                <tr class="text-left">
                    <th>Status Name</th>
                    <th>Description</th>
                    <th>Active</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($row = $result->fetch_assoc()): ?>
                <tr>
                    <td><?= htmlspecialchars($row['status_name']) ?></td>
                    <td><?= htmlspecialchars($row['description']) ?></td>
                 <td>
    <?php if ($row['is_active'] == 1): ?>
        <span class="bg-green-100 text-green-800 px-2 py-1 rounded text-sm">Yes</span>
    <?php elseif ($row['is_active'] == 0): ?>
        <span class="bg-red-100 text-red-800 px-2 py-1 rounded text-sm">No</span>
    <?php else: ?>
        <span class="bg-gray-100 text-gray-800 px-2 py-1 rounded text-sm">Unknown</span>
    <?php endif; ?>
</td>

               <td>
  <div class="ui-actions flex items-center space-x-2">
    <!-- Edit Button (Pencil-Square Icon) -->
    <button type="button"
      class="ui-action-icon ui-action ui-action-edit editBtn"
      data-id="<?= $row['status_id'] ?>"
      data-name="<?= htmlspecialchars($row['status_name']) ?>"
      data-desc="<?= htmlspecialchars($row['description']) ?>"
      data-active="<?= $row['is_active'] ?>"
     data-ui-action="edit" title="Edit shift status" aria-label="Edit shift status">
      <i data-lucide="pencil" aria-hidden="true"></i>
    </button>

    <!-- Delete Button (Trash Icon) -->
    <button type="button"
      class="ui-action-icon ui-action ui-action-delete deleteBtn"
      data-id="<?= $row['status_id'] ?>"
      data-name="<?= htmlspecialchars($row['status_name']) ?>"
     data-ui-action="delete" title="Delete shift status" aria-label="Delete shift status">
      <i data-lucide="trash-2" aria-hidden="true"></i>
    </button>
  </div>
</td>

                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="statusType-deleteModal-title">
  <div id="deleteModalContent" 
       class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="ui-modal-title text-lg font-bold mb-4" id="statusType-deleteModal-title">Are you Sure?</h2>
    <p id="deleteMessage" class="mb-6 text-gray-600">
      The selected record will be permanently deleted. Are you sure you want to continue?
    </p>
    
    <div class="ui-modal-footer flex justify-end space-x-3">
      <button onclick="closeDeleteModal()" 
              class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close="" aria-label="No, Cancel" type="button">
        No, Cancel
      </button>
      <form method="post" id="deleteForm">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="status_id" id="delete_status_id">
        <button type="submit" 
                class="ui-button ui-button-danger px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">
          Yes, Delete
        </button>
      </form>
    </div>
  </div>
</div>

<script>
const deleteModal = document.getElementById('deleteModal');
const deleteForm = document.getElementById('deleteForm');
const deleteStatusId = document.getElementById('delete_status_id');
const deleteMessage = document.getElementById('deleteMessage');

document.querySelectorAll('.deleteBtn').forEach(btn => {
    btn.addEventListener('click', () => {
        const statusId = btn.getAttribute('data-id');
        const statusName = btn.getAttribute('data-name');
        deleteStatusId.value = statusId;
        deleteMessage.textContent = `The status "${statusName}" will be permanently deleted. Are you sure?`;
        deleteModal.classList.remove('hidden');
        setTimeout(() => {
            document.getElementById('deleteModalContent').classList.remove('scale-95', 'opacity-0');
        }, 10);
    });
});

function closeDeleteModal() {
    const content = document.getElementById('deleteModalContent');
    content.classList.add('scale-95', 'opacity-0');
    deleteModal.classList.add('hidden');
}

// Edit button functionality
document.querySelectorAll('.editBtn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('form_action').value = 'edit';
        document.getElementById('status_id').value = btn.dataset.id;
        document.getElementById('status_name').value = btn.dataset.name;
        document.getElementById('description').value = btn.dataset.desc;
        document.getElementById('is_active').checked = btn.dataset.active == 1;
        document.getElementById('form_submit').textContent = 'Update';
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
});
</script>





<?php hr_shell_close(); ?>
</div>
</body>
</html>
