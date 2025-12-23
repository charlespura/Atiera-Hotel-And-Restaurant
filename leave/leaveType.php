<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Leave | Leave Types</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
</head>

<body class="h-screen overflow-hidden">
<div class="flex h-full">
  <!-- Sidebar -->
  <?php include '../sidebar.php'; ?>

  <!-- Main -->
  <div class="flex-1 flex flex-col overflow-y-auto">
    <main class="p-6 space-y-4">
      <div class="flex items-center justify-between border-b py-6">
        <h2 class="text-xl font-semibold text-gray-800">Leave Management</h2>
        <?php include '../profile.php'; ?>
      </div>

      <?php include 'leavenavbar.php'; ?>

      <div class="bg-white shadow-md rounded-2xl p-8 w-full mx-auto mt-8">

<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// DB Connection
include __DIR__ . '/../dbconnection/mainDb.php';
$conn = $conn;

$message = '';
$messageType = '';

/* ========================
   ADD Leave Type
======================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_leave'])) {
    $name = trim($_POST['leave_name']);
    $description = trim($_POST['description']);
    $max_days = $_POST['max_days_per_year'] !== '' ? intval($_POST['max_days_per_year']) : null;
    $gender = $_POST['gender'] ?? 'Both';

    if ($name !== '') {
        $stmt = $conn->prepare("INSERT INTO leave_types (leave_name, description, max_days_per_year, gender) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssis", $name, $description, $max_days, $gender);
        if ($stmt->execute()) {
            $message = "Leave type added successfully!";
            $messageType = "success";
        } else {
            $message = "Error: " . $stmt->error;
            $messageType = "error";
        }
    } else {
        $message = "Leave name is required.";
        $messageType = "error";
    }
}

/* ========================
   UPDATE Leave Type
======================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_leave'])) {
    $id = intval($_POST['leave_type_id']);
    $name = trim($_POST['leave_name']);
    $description = trim($_POST['description']);
    $max_days = $_POST['max_days_per_year'] !== '' ? intval($_POST['max_days_per_year']) : null;
    $gender = $_POST['gender'] ?? 'Both';

    $stmt = $conn->prepare("UPDATE leave_types 
        SET leave_name=?, description=?, max_days_per_year=?, gender=? 
        WHERE leave_type_id=?");
    $stmt->bind_param("ssisi", $name, $description, $max_days, $gender, $id);
    if ($stmt->execute()) {
        $message = "Leave type updated successfully!";
        $messageType = "success";
    } else {
        $message = "Error: " . $stmt->error;
        $messageType = "error";
    }
}

/* ========================
   DELETE Leave Type
======================== */
if (isset($_GET['delete_id'])) {
    $id = intval($_GET['delete_id']);
    $stmt = $conn->prepare("DELETE FROM leave_types WHERE leave_type_id=?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        $message = "Leave type deleted successfully!";
        $messageType = "success";
    } else {
        $message = "Error: " . $stmt->error;
        $messageType = "error";
    }
}

/* ========================
   FETCH Leave Types
======================== */
$leaveTypes = [];
$result = $conn->query("SELECT * FROM leave_types ORDER BY leave_type_id ASC");

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $leaveTypes[] = [
            'leave_type_id'     => (int)$row['leave_type_id'],
            'leave_name'        => $row['leave_name'] ?? '',
            'description'       => $row['description'],
            'max_days_per_year' => $row['max_days_per_year'],
            'gender'            => $row['gender'] ?? 'Both',
        ];
    }
}
?>

        <!-- Display Message -->
        <?php if ($message): ?>
        <div class="mb-4 px-4 py-3 rounded-lg text-white <?= $messageType === 'success' ? 'bg-green-500' : 'bg-red-500' ?>">
            <?= htmlspecialchars($message) ?>
        </div>
        <?php endif; ?>

        <!-- Add Leave Type Form -->
        <h3 class="text-lg font-semibold mb-4">Add New Leave Type</h3>
        <form method="POST" class="space-y-4 mb-8">
          <div>
            <label class="block">Leave Name</label>
            <input type="text" name="leave_name" class="w-full border p-2 rounded" required>
          </div>
          <div>
            <label class="block">Description</label>
            <textarea name="description" class="w-full border p-2 rounded"></textarea>
          </div>
          <div>
            <label class="block">Max Days Per Year</label>
            <input type="number" name="max_days_per_year" class="w-full border p-2 rounded" min="0">
          </div>
          <div>
            <label class="block">Gender</label>
            <select name="gender" class="w-full border p-2 rounded">
              <option value="Both">Both</option>
              <option value="Male">Male</option>
              <option value="Female">Female</option>
            </select>
          </div>
          <button type="submit" name="add_leave" class="px-4 py-2 rounded bg-blue-600 text-white hover:bg-blue-700">Add Leave Type</button>
        </form>

       <!-- DataTables CSS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">

<!-- Leave Types Table -->
<div class="bg-white shadow rounded-2xl p-6">
  <h3 class="text-lg font-semibold mb-4">Leave Types List</h3>

  <table id="leaveTypesTable" class="min-w-full border text-sm">
    <thead>
      <tr class="bg-gray-200">
        <th class="py-2 px-4 border">ID</th>
        <th class="py-2 px-4 border">Leave Name</th>
        <th class="py-2 px-4 border">Description</th>
        <th class="py-2 px-4 border">Max Days</th>
        <th class="py-2 px-4 border">Gender</th>
        <th class="py-2 px-4 border">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($leaveTypes as $row): ?>
      <tr class="hover:bg-gray-50">
        <td class="py-2 px-4 border"><?= $row['leave_type_id'] ?></td>
        <td class="py-2 px-4 border"><?= htmlspecialchars($row['leave_name']) ?></td>
        <td class="py-2 px-4 border">
          <?= $row['description'] !== null ? htmlspecialchars($row['description']) : 'N/A' ?>
        </td>
        <td class="py-2 px-4 border">
          <?= $row['max_days_per_year'] !== null ? (int)$row['max_days_per_year'] : 'N/A' ?>
        </td>
   
        <td class="py-2 px-4 border"><?= htmlspecialchars($row['gender']) ?></td>
       <td class="py-2 px-4 border text-center">
  <div class="flex items-center justify-center space-x-2">
    <!-- Edit Button (Pencil-Square Icon) -->
    <button 
      onclick="openEditModal(
        <?= $row['leave_type_id'] ?>,
        '<?= htmlspecialchars($row['leave_name'], ENT_QUOTES) ?>',
        '<?= $row['description'] !== null ? htmlspecialchars($row['description'], ENT_QUOTES) : '' ?>',
        '<?= $row['max_days_per_year'] !== null ? (int)$row['max_days_per_year'] : '' ?>',
        '<?= htmlspecialchars($row['gender'], ENT_QUOTES) ?>'
      )"
      class="p-2 bg-gray-800 hover:bg-gray-900 text-white rounded flex items-center justify-center"
    >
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
              d="M19 13v6a2 2 0 01-2 2H7a2 2 0 01-2-2V7a2 2 0 012-2h6" />
      </svg>
    </button>

    <!-- Delete Button (Trash Icon) -->
    <button 
      onclick="openDeleteModal(<?= $row['leave_type_id'] ?>)" 
      class="p-2 bg-red-500 hover:bg-red-600 text-white rounded flex items-center justify-center"
    >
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
  </div>
</td>


      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<!-- jQuery + DataTables JS -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<script>
  $(document).ready(function () {
    $('#leaveTypesTable').DataTable({
      "pageLength": 10,
      "lengthMenu": [5, 10, 25, 50, 100],
      "ordering": true,
      "searching": true,
      "language": {
        "search": "🔍 Search:",
        "searchPlaceholder": "Search leave types...",
        "lengthMenu": "Show _MENU_ entries",
        "info": "Showing _START_ to _END_ of _TOTAL_ leave types",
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


      </div>
    </main>
  </div>
</div>

<!-- Delete Modal -->
<!-- Delete Modal -->
<div id="deleteModal" class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50 transition-opacity duration-300 ease-out opacity-0">
  <div id="deleteModalContent" class="bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 transition-transform duration-300 ease-out">
    <h2 class="text-lg font-bold mb-4">Are you sure?</h2>
    <p class="mb-6 text-gray-600">The selected leave type will be permanently deleted. Continue?</p>
    <div class="flex justify-end space-x-3">
      <button onclick="closeDeleteModal()" class="px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700">Cancel</button>
      <a id="confirmDeleteBtn" href="#" class="px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">Delete</a>
    </div>
  </div>
</div>


<!-- Edit Modal -->
<div id="editModal" class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50 transition-opacity duration-300 ease-out opacity-0">
  <div class="bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 transition-transform duration-300 ease-out">
    <!-- form content here -->
    <h2 class="text-lg font-bold mb-4">Edit Leave Type</h2>
    <form method="POST" class="space-y-3">
      <input type="hidden" name="leave_type_id" id="edit_leave_type_id">
      <div>
        <label class="block">Leave Name</label>
        <input type="text" name="leave_name" id="edit_leave_name" class="w-full border p-2 rounded" required>
      </div>
      <div>
        <label class="block">Description</label>
        <textarea name="description" id="edit_description" class="w-full border p-2 rounded"></textarea>
      </div>
      <div>
        <label class="block">Max Days Per Year</label>
        <input type="number" name="max_days_per_year" id="edit_max_days" class="w-full border p-2 rounded" min="0">
      </div>
      <div>
        <label class="block">Gender</label>
        <select name="gender" id="edit_gender" class="w-full border p-2 rounded">
          <option value="Both">Both</option>
          <option value="Male">Male</option>
          <option value="Female">Female</option>
        </select>
      </div>
      <div class="flex justify-end space-x-2 pt-3">
        <button type="button" onclick="closeEditModal()" class="px-3 py-1 rounded bg-gray-300 hover:bg-gray-400">Cancel</button>
        <button type="submit" name="update_leave" class="px-3 py-1 rounded bg-green-500 text-white hover:bg-green-600">Save</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
  lucide.createIcons();
});

// Generic function to open a modal with smooth animation
function openModal(modalId) {
  const modal = document.getElementById(modalId);
  const content = modal.querySelector(".bg-white, #deleteModalContent");

  modal.classList.remove("hidden");
  setTimeout(() => {
    modal.classList.remove("opacity-0");
    content.classList.remove("scale-95");
  }, 10);
}

// Generic function to close a modal with smooth animation
function closeModal(modalId) {
  const modal = document.getElementById(modalId);
  const content = modal.querySelector(".bg-white, #deleteModalContent");

  modal.classList.add("opacity-0");
  content.classList.add("scale-95");

  setTimeout(() => {
    modal.classList.add("hidden");
  }, 300);
}

// Open Delete Modal and set confirm link
function openDeleteModal(id) {
  document.getElementById("confirmDeleteBtn").href = "?delete_id=" + id;
  openModal("deleteModal");
}

function closeDeleteModal() {
  closeModal("deleteModal");
}

// Open Edit Modal and set form values
function openEditModal(id, name, description, maxDays, gender) {
  document.getElementById("edit_leave_type_id").value = id;
  document.getElementById("edit_leave_name").value = name;
  document.getElementById("edit_description").value = description || '';
  document.getElementById("edit_max_days").value = maxDays || '';
  document.getElementById("edit_gender").value = gender || 'Both';
  openModal("editModal");
}

function closeEditModal() {
  closeModal("editModal");
}
</script>

</body>
</html>
