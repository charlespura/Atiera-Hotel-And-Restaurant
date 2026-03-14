<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// DB connection
include __DIR__ . '/../dbconnection/mainDb.php';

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
if (isset($_GET['delete'])) {
    $deleteId = $_GET['delete'];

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

<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>User Management | Role Types</title>
  <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />

  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
</head>
<body class="h-screen overflow-hidden">

  <!-- FLEX LAYOUT: Sidebar + Main -->
  <div class="flex h-full">

    <!-- Sidebar -->
    <?php include '../sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto">

      <!-- Main Top Header (inside content) -->
      <main class="p-6 space-y-4">
        <!-- Header -->
        <div class="flex items-center justify-between border-b">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">User Management | Role Types</h2>

  <?php include '../profile.php'; ?>


        </div>




<!-- Second Header: Submodules -->
        
<?php 
include 'userNavbar.php'; ?>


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
    <table class="min-w-full border border-gray-300 rounded-lg overflow-hidden">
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

            <td class="p-2 flex justify-center space-x-2">

              <!-- Edit button -->
              <button onclick='openEditModal(<?= json_encode($row) ?>)'
                      class="p-2 bg-gray-800 hover:bg-gray-900 text-white rounded flex items-center justify-center">
                <svg xmlns="http://www.w3.org/2000/svg"
                     class="h-5 w-5"
                     fill="none"
                     viewBox="0 0 24 24"
                     stroke="currentColor"
                     stroke-width="2">
                  <path stroke-linecap="round" stroke-linejoin="round"
                        d="M16.862 4.487l1.651 1.65a1.5 1.5 0 010 2.121l-8.486 8.486-3.182.53.53-3.182 
                           8.486-8.486a1.5 1.5 0 012.121 0z" />
                  <path stroke-linecap="round" stroke-linejoin="round"
                        d="M19 13v6a2 2 0 01-2 2H7a2 2 0 
                           01-2-2V7a2 2 0 012-2h6" />
                </svg>
              </button>

              <!-- Delete button -->
              <button onclick="openDeleteModal('<?= $row['role_id'] ?>')"
                      class="p-2 bg-red-500 hover:bg-red-600 text-white rounded flex items-center justify-center">
                <svg xmlns="http://www.w3.org/2000/svg"
                     class="h-5 w-5"
                     fill="none"
                     viewBox="0 0 24 24"
                     stroke="currentColor"
                     stroke-width="2">
                  <path stroke-linecap="round" stroke-linejoin="round"
                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 
                           01-1.995-1.858L5 7m5-4h4m-4 
                           0a1 1 0 00-1 1v1h6V4a1 1 0 
                           00-1-1m-4 0h4" />
                </svg>
              </button>

            </td>
          </tr>
        <?php endwhile; ?>
      </tbody>

    </table>
  </div>

</div>

<!-- Edit Modal -->
<div id="editModal" 
     class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50 opacity-0 transition-opacity duration-300">
  <div id="editModalContent"
       class="bg-white rounded-lg shadow-lg w-96 p-6 transform scale-90 transition-all duration-300">
    <h2 class="text-lg font-bold mb-4">Edit Role</h2>
    <form method="POST" class="space-y-3">
      <input type="hidden" name="role_id" id="edit_role_id">
      <div>
        <label class="block">Name</label>
        <input type="text" name="name" id="edit_name" class="w-full border p-2 rounded" required>
      </div>
      <div>
        <label class="block">Description</label>
        <textarea name="description" id="edit_description" class="w-full border p-2 rounded"></textarea>
      </div>
      <div class="flex justify-end space-x-2 pt-3">
        <button type="button" onclick="closeEditModal()" 
                class="px-3 py-1 rounded bg-gray-300 hover:bg-gray-400">Cancel</button>
        <button type="submit" name="update_role" 
                class="px-3 py-1 rounded bg-green-500 text-white hover:bg-green-600">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- Delete Modal -->
<div id="deleteModal" 
     class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50 opacity-0 transition-opacity duration-300">
  <div id="deleteModalContent"
       class="bg-white rounded-lg shadow-lg w-96 p-6 transform scale-90 transition-all duration-300">
    <h2 class="text-lg font-bold mb-4">Are you Sure?</h2>
    <p class="mb-6 text-gray-600">
      The selected role will be permanently deleted. Continue?
    </p>
    <div class="flex justify-end space-x-3">
      <button onclick="closeDeleteModal()" 
              class="px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700">Cancel</button>
      <a id="confirmDeleteBtn" href="#" 
         class="px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">Delete</a>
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

    setTimeout(() => editModal.classList.add('hidden'), 300);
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

    setTimeout(() => deleteModal.classList.add('hidden'), 300);
  }

  // Close modal on clicking outside content
  deleteModal.addEventListener('click', (e) => {
    if (e.target === deleteModal) closeDeleteModal();
  });
</script>







</body>
</html>
