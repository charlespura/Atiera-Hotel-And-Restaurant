<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include __DIR__ . '/../../config/database/main.php';

date_default_timezone_set('Asia/Manila');
$conn->query("SET time_zone = '+08:00'");

$admin_id = $_SESSION['user_id'] ?? null;
if (!$admin_id) die("You must be logged in as admin.");

// Messages
$message = '';
$success = false;

// ---------------- Handle Add / Update / Delete ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $report_name = trim($_POST['report_name'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $is_protected = isset($_POST['is_protected']) ? 1 : 0;
    $id = $_POST['id'] ?? null;

    if ($action === 'add' && $report_name) {
        $stmt = $conn->prepare("INSERT INTO report_passwords (report_name, password, is_protected, updated_by) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssii", $report_name, $password, $is_protected, $admin_id);
        $stmt->execute();
        $stmt->close();
        $message = "✅ Report password added.";
        $success = true;
    }

    if ($action === 'update' && $id) {
        $stmt = $conn->prepare("UPDATE report_passwords SET password=?, is_protected=?, updated_by=? WHERE id=?");
        $stmt->bind_param("siii", $password, $is_protected, $admin_id, $id);
        $stmt->execute();
        $stmt->close();
        $message = "✅ Report password updated.";
        $success = true;
    }

    if ($action === 'delete' && $id) {
        $stmt = $conn->prepare("DELETE FROM report_passwords WHERE id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
        $message = "✅ Report password deleted.";
        $success = true;
    }

    if ($action === 'toggle' && $id) {
        $stmt = $conn->prepare("UPDATE report_passwords SET is_protected = IF(is_protected=1, 0, 1), updated_by=? WHERE id=?");
        $stmt->bind_param("ii", $admin_id, $id);
        $stmt->execute();
        $stmt->close();
        $message = "✅ Report password protection toggled.";
        $success = true;
    }
}

// ---------------- Fetch all report passwords ----------------
$result = $conn->query("SELECT * FROM report_passwords ORDER BY report_name ASC");
$reports = $result->fetch_all(MYSQLI_ASSOC);

?>


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Settings | PDF Report Passwords</title>
<link rel="icon" type="image/png" href="../picture/logo2.png" />
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
            <main class="p-6 space-y-4">
            <div class="flex items-center justify-between border-b">
                <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Settings | PDF Report Passwords</h2>
                <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
            </div>

                 <?php include __DIR__ . '/settingNavbar.php'; ?>
    <div class="flex justify-between items-center mb-6">

        <h1 class="text-2xl font-bold pt-12">Report Passwords</h1>
    </div>


    <?php if ($message): ?>
        <div class="<?= $success ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?> p-3 rounded mb-4">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <!-- Add new report password -->
    <div class="bg-white shadow rounded p-6 mb-6 w-full max-w-lg">
        <h2 class="text-lg font-semibold mb-4">Add / Update Report Password</h2>
        <form method="POST" class="space-y-3">
            <input type="hidden" name="id" id="report_id">
            <input type="hidden" name="action" id="form_action" value="add">
            <label for="report_name" class="block text-sm font-medium">Report name</label>
            <input type="text" name="report_name" id="report_name" placeholder="Report Name" class="border rounded px-3 py-2 w-full" required>
            <label for="password" class="block text-sm font-medium">Report password</label>
            <input type="text" name="password" id="password" placeholder="Password (leave blank to disable)" class="border rounded px-3 py-2 w-full">
            <label class="inline-flex items-center space-x-2">
                <input type="checkbox" name="is_protected" id="is_protected" class="form-checkbox">
                <span>Enable Password Protection</span>
            </label>
            <div class="flex space-x-2">
                <button type="submit" class="ui-button ui-button-primary bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded">Save</button>
                <button type="button" id="cancel_edit" class="ui-button ui-button-secondary bg-gray-300 hover:bg-gray-400 px-4 py-2 rounded">Cancel</button>
            </div>
        </form>
    </div>


<!-- Table of report passwords -->
<div class="bg-white shadow rounded p-6 overflow-x-auto">
    <table class="ui-table w-full table-auto">
        <thead>
            <tr class="bg-gray-100">
                <th class="px-3 py-2 text-left">Report Name</th>
                <th class="px-3 py-2 text-left">Password</th>
                <th class="px-3 py-2 text-center">Protected</th>
                <th class="px-3 py-2 text-left">Updated By</th>
                <th class="px-3 py-2 text-left">Updated At</th>
                <th class="px-3 py-2 text-center">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($reports as $r): ?>
                <tr class="border-b">
                    <td class="px-3 py-2"><?= htmlspecialchars($r['report_name']) ?></td>
                    <td class="px-3 py-2"><?= htmlspecialchars($r['password']) ?></td>
                    <td class="px-3 py-2 text-center"><?= $r['is_protected'] ? '✅' : '❌' ?></td>
                    <td class="px-3 py-2"><?= htmlspecialchars($r['updated_by']) ?></td>
                    <td class="px-3 py-2"><?= htmlspecialchars($r['updated_at']) ?></td>
                    <td class="px-3 py-2 text-center"><div class="ui-actions justify-center">
                        <!-- Edit Button -->
                        <button onclick="editReport(<?= $r['id'] ?>, '<?= htmlspecialchars($r['report_name']) ?>', '<?= htmlspecialchars($r['password']) ?>', <?= $r['is_protected'] ?>)"
                                class="ui-action ui-action-edit bg-yellow-500 hover:bg-yellow-600 text-white px-2 py-1 rounded text-sm" data-ui-action="edit" aria-label="Edit report password" title="Edit report password" type="button"><i data-lucide="pencil" aria-hidden="true"></i> Edit</button>

                        <!-- Delete Button -->
                        <button onclick="openDeleteModal(<?= $r['id'] ?>, '<?= htmlspecialchars($r['report_name']) ?>')"
                                class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" aria-label="Delete report password" title="Delete report password" type="button"><i data-lucide="trash-2" aria-hidden="true"></i><span class="sr-only">Delete report password</span></button>

                        <!-- Enable/Disable triggers modal -->
                        <button onclick="openToggleModal(<?= $r['id'] ?>, '<?= htmlspecialchars($r['report_name']) ?>', <?= $r['is_protected'] ?>)"
                                class="ui-button ui-button-secondary bg-gray-500 hover:bg-gray-600 text-white px-2 py-1 rounded text-sm">
                            <?= $r['is_protected'] ? 'Disable' : 'Enable' ?>
                        </button>
                    </div></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
</main>
<!-- Disable/Enable Confirmation Modal -->
<div id="toggleModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50" data-ui-modal aria-labelledby="toggleModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div id="toggleModalContent" class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="ui-modal-header text-lg font-bold mb-4 text-gray-800" id="toggleModalTitle">Confirm Action</h2>
    <p id="toggleMessage" class="mb-4 text-gray-600"></p>

    <input type="text" id="toggleInput" aria-label="Type the report name to confirm" placeholder=""
           class="border rounded w-full px-3 py-2 mb-4" />

    <div class="ui-modal-footer flex justify-end space-x-3">
      <button onclick="closeToggleModal()" class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close type="button">
        Cancel
      </button>
      <form method="POST" id="toggleForm">
        <input type="hidden" name="action" id="toggleAction">
        <input type="hidden" name="id" id="toggleId">
        <button type="submit" id="toggleConfirmBtn" class="ui-button ui-button-primary px-4 py-2 rounded bg-gray-600 hover:bg-gray-700 text-white" disabled>
          Confirm
        </button>
      </form>
    </div>
  </div>
</div>

<script>
function openToggleModal(id, reportName, currentStatus) {
    const modal = document.getElementById('toggleModal');
    const content = document.getElementById('toggleModalContent');
    const message = document.getElementById('toggleMessage');
    const input = document.getElementById('toggleInput');
    const confirmBtn = document.getElementById('toggleConfirmBtn');

    document.getElementById('toggleId').value = id;
    document.getElementById('toggleAction').value = 'toggle';
    input.value = '';
    confirmBtn.disabled = true;

    if(currentStatus) {
        message.textContent = `Type "disable" to disable password protection for "${reportName}"`;
        input.placeholder = 'Type disable to confirm';
        input.dataset.confirmText = 'disable';
    } else {
        message.textContent = `Type "enable" to enable password protection for "${reportName}"`;
        input.placeholder = 'Type enable to confirm';
        input.dataset.confirmText = 'enable';
    }

    modal.classList.remove('hidden');
    requestAnimationFrame(() => {
        modal.style.opacity = '1';
        content.style.opacity = '1';
        content.style.transform = 'scale(1)';
    });

    input.addEventListener('input', function() {
        confirmBtn.disabled = input.value.trim().toLowerCase() !== input.dataset.confirmText;
    });
}

function closeToggleModal() {
    const modal = document.getElementById('toggleModal');
    const content = document.getElementById('toggleModalContent');
    modal.style.opacity = '0';
    content.style.opacity = '0';
    content.style.transform = 'scale(0.95)';
    setTimeout(() => modal.classList.add('hidden'), 300);
}

// Close modal when clicking outside
document.getElementById('toggleModal').addEventListener('click', function(e) {
    if(e.target === this) closeToggleModal();
});
</script>


<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50" data-ui-modal aria-labelledby="deleteModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div id="deleteModalContent" class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="ui-modal-header text-lg font-bold mb-4 text-gray-800" id="deleteModalTitle">Delete report password?</h2>
    <p id="deleteMessage" class="mb-6 text-gray-600">
      The selected record will be permanently deleted. Are you sure you want to continue?
    </p>

    <div class="ui-modal-footer flex justify-end space-x-3">
      <button onclick="closeDeleteModal()" class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close type="button">
        Cancel
      </button>
      <form method="POST" id="confirmDeleteForm">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" id="deleteId">
        <button type="submit" class="ui-button ui-button-danger px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">
          Delete
        </button>
      </form>
    </div>
  </div>
</div>


<script>
function openDeleteModal(id, name) {
    const modal = document.getElementById('deleteModal');
    const content = document.getElementById('deleteModalContent');

    document.getElementById('deleteId').value = id;
    document.getElementById('deleteMessage').textContent = `Are you sure you want to delete "${name}"? This action cannot be undone.`;

    modal.classList.remove('hidden');

    // Animate in
    requestAnimationFrame(() => {
        modal.style.opacity = '1';
        content.style.opacity = '1';
        content.style.transform = 'scale(1)';
    });
}

function closeDeleteModal() {
    const modal = document.getElementById('deleteModal');
    const content = document.getElementById('deleteModalContent');

    // Animate out
    content.style.opacity = '0';
    content.style.transform = 'scale(0.95)';
    modal.style.opacity = '0';

    setTimeout(() => {
        modal.classList.add('hidden');
    }, 300); // match transition duration
}

// Close modal when clicking outside content
document.getElementById('deleteModal').addEventListener('click', function(e) {
    if (e.target === this) closeDeleteModal();
});
</script>


<script>
function editReport(id, name, password, isProtected) {
    document.getElementById('report_id').value = id;
    document.getElementById('report_name').value = name;
    document.getElementById('password').value = password;
    document.getElementById('is_protected').checked = isProtected == 1;
    document.getElementById('form_action').value = 'update';
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

document.getElementById('cancel_edit').addEventListener('click', function() {
    document.getElementById('report_id').value = '';
    document.getElementById('report_name').value = '';
    document.getElementById('password').value = '';
    document.getElementById('is_protected').checked = true;
    document.getElementById('form_action').value = 'add';
});
</script>

</body>
</html>
