<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);

// DB connection
include __DIR__ . '/../../config/database/main.php';

$message = "";
$messageType = "";

// Enable exceptions for mysqli
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Function to generate UUID (v4)
function generate_uuid() {
    return sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
}

// Handle Add Role
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_role'])) {
    $role_id = generate_uuid();
    $name = $_POST['name'];
    $description = $_POST['description'];

    try {
        $stmt = $conn->prepare("INSERT INTO roles (role_id, name, description, created_at) VALUES (?, ?, ?, NOW())");
        $stmt->bind_param("sss", $role_id, $name, $description);
        $stmt->execute();

        $message = "Role added successfully!";
        $messageType = "success";
    } catch (mysqli_sql_exception $e) {
        // If duplicate entry, show error
        if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
            $message = "Role name '$name' already exists. Please choose another name.";
        } else {
            $message = "Failed to add role: " . $e->getMessage();
        }
        $messageType = "error";
    }
}

// Handle Edit Role
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_role'])) {
    $role_id = $_POST['role_id'];
    $name = $_POST['name'];
    $description = $_POST['description'];

    try {
        $stmt = $conn->prepare("UPDATE roles SET name=?, description=? WHERE role_id=?");
        $stmt->bind_param("sss", $name, $description, $role_id);
        $stmt->execute();

        $message = "Role updated successfully!";
        $messageType = "success";
    } catch (mysqli_sql_exception $e) {
        $message = "Failed to update role: " . $e->getMessage();
        $messageType = "error";
    }
}

// Handle Delete Role
// A POST with the form token (app/Support/csrf_guard.php): a link can no longer delete.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    $deleteId = $_POST['delete'];

    try {
        // Check if role is assigned to users
        $stmt = $conn->prepare("SELECT COUNT(*) FROM user_roles WHERE role_id = ?");
        $stmt->bind_param("s", $deleteId);
        $stmt->execute();
        $stmt->bind_result($count);
        $stmt->fetch();
        $stmt->close();

        if ($count > 0) {
            $message = "Cannot delete role. It is assigned to $count user(s).";
            $messageType = "error";
        } else {
            $stmt = $conn->prepare("DELETE FROM roles WHERE role_id=?");
            $stmt->bind_param("s", $deleteId);
            $stmt->execute();

            $message = "Role deleted successfully!";
            $messageType = "success";
        }
    } catch (mysqli_sql_exception $e) {
        $message = "Failed to delete role: " . $e->getMessage();
        $messageType = "error";
    }
}

// Fetch roles
$res = $conn->query("SELECT * FROM roles ORDER BY created_at DESC");
?>

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>User Management | Role Types</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />

  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden">

  <!-- FLEX LAYOUT: Sidebar + Main -->
  <div class="flex h-full">

    <!-- Sidebar -->
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto">

      <!-- Main Top Header (inside content) -->
      <main class="p-6 space-y-4">
        <!-- Header -->
        <div class="flex items-center justify-between border-b">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">User Management | Role Types</h2>

  <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>


        </div>




<!-- Second Header: Submodules -->

<?php
include __DIR__ . '/userNavbar.php'; ?>


        <!-- Page Body -->
        <p class="text-gray-600"></p>
      </main>


  <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">


<!-- Alert Message -->
<?php if($message): ?>
<div class="mb-4 px-4 py-3 rounded
            <?php echo $messageType === 'success' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
    <?php echo htmlspecialchars($message); ?>
</div>
<?php endif; ?>



  <div class="bg-white shadow-lg rounded-2xl p-6 mb-8">
    <h2 class="text-xl font-bold mb-4">Add Role</h2>
    <form method="POST" class="flex space-x-4">
      <input type="text" name="name" placeholder="Role Name" required
             class="border p-2 rounded w-1/3">
      <input type="text" name="description" placeholder="Description"
             class="border p-2 rounded flex-1">
      <button type="submit" name="add_role"
              class="bg-gray-800 hover:bg-gray-900 text-white hover:text-yellow-500 px-4 py-2 rounded w-full sm:w-auto">
        Add
      </button>
    </form>
  </div>
<div class="bg-white shadow-lg rounded-2xl p-6">

  <h2 class="text-xl font-bold mb-4">Roles List</h2>

  <!-- Responsive scroll wrapper -->
  <div class="w-full overflow-x-auto">
    <table class="ui-table min-w-full border border-gray-300 rounded-lg overflow-hidden">
      <thead class="bg-gray-200">
        <tr>
          <th class="p-2 text-left">Role ID</th>
          <th class="p-2 text-left">Name</th>
          <th class="p-2 text-left">Description</th>
          <th class="p-2 text-left">Created At</th>
          <th class="p-2 text-center">Actions</th>
        </tr>
      </thead>

      <tbody>
        <?php while ($row = $res->fetch_assoc()): ?>
          <tr class="border-t">
            <td class="p-2"><?= htmlspecialchars($row['role_id']) ?></td>
            <td class="p-2"><?= htmlspecialchars($row['name']) ?></td>
            <td class="p-2">
              <?= !empty($row['description']) ? htmlspecialchars($row['description']) : '-' ?>
            </td>
            <td class="p-2"><?= htmlspecialchars($row['created_at']) ?></td>

            <td class="p-2"><div class="ui-actions justify-center">

              <!-- Edit button -->
              <button onclick='openEditModal(<?= json_encode($row) ?>)'
                      class="ui-action ui-action-edit ui-action-icon p-2 bg-gray-800 hover:bg-gray-900 text-white rounded flex items-center justify-center" data-ui-action="edit" aria-label="Edit role" title="Edit role" type="button">
                <i data-lucide="pencil" aria-hidden="true"></i>
              </button>

              <!-- Delete button -->
              <button onclick="openDeleteModal('<?= $row['role_id'] ?>')"
                      class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" aria-label="Delete role" title="Delete role" type="button">
                <i data-lucide="trash-2" aria-hidden="true"></i>
              </button>

            </div></td>
          </tr>
        <?php endwhile; ?>
      </tbody>

    </table>
  </div>

</div>

<!-- Edit Modal -->
<div id="editModal"
     class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 opacity-0 transition-opacity duration-300" data-ui-modal aria-labelledby="editModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div id="editModalContent"
       class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-90 transition-all duration-300">
    <h2 class="ui-modal-header text-lg font-bold mb-4" id="editModalTitle">Edit Role</h2>
    <form method="POST" class="space-y-3">
      <input type="hidden" name="role_id" id="edit_role_id">
      <div>
        <label for="edit_name" class="block">Name</label>
        <input type="text" name="name" id="edit_name" class="w-full border p-2 rounded" required>
      </div>
      <div>
        <label for="edit_description" class="block">Description</label>
        <textarea name="description" id="edit_description" class="w-full border p-2 rounded"></textarea>
      </div>
      <div class="ui-modal-footer flex justify-end space-x-2 pt-3">
        <button type="button" onclick="closeEditModal()"
                class="ui-button ui-button-secondary px-3 py-1 rounded bg-gray-300 hover:bg-gray-400" data-ui-modal-close>Cancel</button>
        <button type="submit" name="update_role"
                class="ui-button ui-button-primary px-3 py-1 rounded bg-green-500 text-white hover:bg-green-600">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- Delete Modal -->
<div id="deleteModal"
     class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 opacity-0 transition-opacity duration-300" data-ui-modal aria-labelledby="deleteModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div id="deleteModalContent"
       class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-90 transition-all duration-300">
    <h2 class="ui-modal-header text-lg font-bold mb-4" id="deleteModalTitle">Delete role?</h2>
    <p class="mb-6 text-gray-600">
      The selected role will be permanently deleted. Continue?
    </p>
    <div class="ui-modal-footer flex justify-end space-x-3">
      <button onclick="closeDeleteModal()"
              class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close type="button">Cancel</button>
      <a id="confirmDeleteBtn" href="#" data-hr-post
         class="ui-button ui-button-danger px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">Delete</a>
    </div>
  </div>
</div>
</div>
<script>
  // ---------- EDIT MODAL ----------
  const editModal = document.getElementById('editModal');
  const editModalContent = document.getElementById('editModalContent');
  const editRoleId = document.getElementById('edit_role_id');
  const editName = document.getElementById('edit_name');
  const editDescription = document.getElementById('edit_description');

  function openEditModal(role) {
    editRoleId.value = role.role_id;
    editName.value = role.name;
    editDescription.value = role.description || '';

    // Show modal
    editModal.classList.remove('hidden');
    setTimeout(() => {
      editModal.classList.remove('opacity-0');
      editModal.classList.add('opacity-100');
      editModalContent.classList.remove('scale-90');
      editModalContent.classList.add('scale-100');
    }, 10); // tiny delay to trigger transition
  }

  function closeEditModal() {
    editModal.classList.remove('opacity-100');
    editModal.classList.add('opacity-0');
    editModalContent.classList.remove('scale-100');
    editModalContent.classList.add('scale-90');

    editModal.classList.add('hidden');
  }

  // Close modal on clicking outside content
  editModal.addEventListener('click', (e) => {
    if (e.target === editModal) closeEditModal();
  });

  // ---------- DELETE MODAL ----------
function openDeleteModal(roleId) {
  // Set the confirm button to use the current page with ?delete=roleId
  confirmDeleteBtn.href = `${window.location.href.split('?')[0]}?delete=${roleId}`;

  // Show modal with animation
  deleteModal.classList.remove('hidden');
  setTimeout(() => {
    deleteModal.classList.remove('opacity-0');
    deleteModal.classList.add('opacity-100');
    deleteModalContent.classList.remove('scale-90');
    deleteModalContent.classList.add('scale-100');
  }, 10);
}


  function closeDeleteModal() {
    deleteModal.classList.remove('opacity-100');
    deleteModal.classList.add('opacity-0');
    deleteModalContent.classList.remove('scale-100');
    deleteModalContent.classList.add('scale-90');

    deleteModal.classList.add('hidden');
  }

  // Close modal on clicking outside content
  deleteModal.addEventListener('click', (e) => {
    if (e.target === deleteModal) closeDeleteModal();
  });
</script>







</body>
</html>
