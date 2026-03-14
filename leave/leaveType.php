<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Leave | Leave Types</title>
  <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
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
      <div class="flex items-center justify-between border-b">
        <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Leave Management | Leave Types</h2>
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
    $is_paid = isset($_POST['is_paid']) ? intval($_POST['is_paid']) : 1; // ✅ added

    if ($name !== '') {
        $stmt = $conn->prepare("INSERT INTO leave_types (leave_name, description, max_days_per_year, gender, is_paid) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("ssisi", $name, $description, $max_days, $gender, $is_paid);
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
    $is_paid = isset($_POST['is_paid']) ? intval($_POST['is_paid']) : 1; // ✅ added

    $stmt = $conn->prepare("UPDATE leave_types 
        SET leave_name=?, description=?, max_days_per_year=?, gender=?, is_paid=? 
        WHERE leave_type_id=?");
    $stmt->bind_param("ssisii", $name, $description, $max_days, $gender, $is_paid, $id);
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
            'is_paid'           => (int)$row['is_paid'] // ✅ added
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
    <label class="block">Days Per Year</label>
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
  <!-- ✅ Paid Leave -->
  <div>
    <label class="block">Paid Leave</label>
    <select name="is_paid" class="w-full border p-2 rounded" required>
      <option value="1">Yes (Paid)</option>
      <option value="0">No (Unpaid)</option>
    </select>
  </div>
  <button type="submit" name="add_leave" class="px-4 py-2 rounded bg-blue-600 text-white hover:bg-blue-700">Add Leave Type</button>
</form>


       <!-- DataTables CSS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">


<!-- Leave Types Table -->
<div class="bg-white shadow rounded-2xl p-4 md:p-6">
  <h3 class="text-lg font-semibold mb-4">Leave Types List</h3>
<!-- Responsive Scroll Container -->
<div class="relative">
  <div class="overflow-x-auto -mx-4 md:mx-0">
    <div class="inline-block align-middle min-w-full">

 <table id="leaveTypesTable" class="min-w-[900px] border-collapse border">
  <thead class="bg-gray-200">
    <tr>
      <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">ID</th>
      <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Leave Name</th>
      <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Description</th>
      <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Days</th>
      <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Gender</th>
      <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Paid?</th>
      <th class="border px-3 py-2 whitespace-nowrap text-xs md:text-sm">Actions</th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($leaveTypes as $row): ?>
    <tr class="hover:bg-gray-50">
      <td class="border px-3 py-2 text-xs md:text-sm font-medium whitespace-nowrap">
        <?= $row['leave_type_id'] ?>
      </td>

      <td class="border px-3 py-2 text-xs md:text-sm whitespace-nowrap">
        <?= htmlspecialchars($row['leave_name']) ?>
      </td>

      <td class="border px-3 py-2 text-xs md:text-sm max-w-sm break-words">
        <?= $row['description'] ? htmlspecialchars($row['description']) : '-' ?>
      </td>

      <td class="border px-3 py-2 text-xs md:text-sm text-center font-bold whitespace-nowrap">
        <?= $row['max_days_per_year'] ?? '-' ?>
      </td>

      <td class="border px-3 py-2 text-xs md:text-sm whitespace-nowrap">
        <span class="inline-flex px-2 py-1 rounded-full text-xs font-medium
          <?= $row['gender'] === 'Both'
              ? 'bg-blue-100 text-blue-800'
              : ($row['gender'] === 'Male'
                  ? 'bg-green-100 text-green-800'
                  : ($row['gender'] === 'Female'
                      ? 'bg-pink-100 text-pink-800'
                      : 'bg-gray-100 text-gray-800')) ?>">
          <?= htmlspecialchars($row['gender']) ?>
        </span>
      </td>

      <!-- ✅ Paid Column -->
      <td class="border px-3 py-2 text-xs md:text-sm text-center whitespace-nowrap">
        <span class="inline-flex px-2 py-1 rounded-full text-xs font-medium
          <?= $row['is_paid'] ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
          <?= $row['is_paid'] ? 'Yes' : 'No' ?>
        </span>
      </td>

      <td class="border px-3 py-2 whitespace-nowrap">
        <div class="flex gap-2">
          <!-- Edit button -->
          <button
            onclick="openEditModal(
              <?= $row['leave_type_id'] ?>,
              '<?= htmlspecialchars($row['leave_name'], ENT_QUOTES) ?>',
              '<?= htmlspecialchars($row['description'] ?? '', ENT_QUOTES) ?>',
              '<?= $row['max_days_per_year'] ?>',
              '<?= htmlspecialchars($row['gender'], ENT_QUOTES) ?>',
              <?= $row['is_paid'] ?>
            )"
            class="p-2 bg-gray-800 text-white rounded hover:bg-gray-900 flex items-center justify-center">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
              viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M16.862 4.487l1.651 1.65a1.5 1.5 0 010 2.121l-8.486 8.486-3.182.53.53-3.182 
                   8.486-8.486a1.5 1.5 0 012.121 0z" />
            </svg>
          </button>

          <!-- Delete button -->
          <button
            onclick="openDeleteModal(<?= $row['leave_type_id'] ?>)"
            class="p-2 bg-red-500 text-white rounded hover:bg-red-600 flex items-center justify-center">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
              viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 
                   01-1.995-1.858L5 7m5-4h4" />
            </svg>
          </button>
        </div>
      </td>
    </tr>
    <?php endforeach; ?>
  </tbody>
</table>


    </div>
  </div>
</div>

<style>
@media (max-width: 768px) {
  #leaveTypesTable {
    min-width: 900px; /* reduced width to make scroll easier */
  }

  .overflow-x-auto {
    overflow-x: auto !important;
    overflow-y: hidden;
    -webkit-overflow-scrolling: touch;
  }

  .overflow-x-auto::-webkit-scrollbar {
    height: 6px;
  }

  .overflow-x-auto::-webkit-scrollbar-thumb {
    background: #888;
    border-radius: 10px;
  }
}
</style>



<!-- jQuery + DataTables JS -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<script>
  
  $(document).ready(function () {
    $('#leaveTypesTable').DataTable({
      pageLength: 10,
      lengthMenu: [5, 10, 25, 50, 100],
      ordering: true,
      searching: true,
      autoWidth: false,
      scrollX: true,
      scrollCollapse: true,
      language: {
        search: "🔍 Search:",
        lengthMenu: "Show _MENU_ entries",
        info: "Showing _START_ to _END_ of _TOTAL_ leave types",
        paginate: {
          next: "Next",
          previous: "Prev"
        }
      },
      dom:
        '<"flex flex-col md:flex-row justify-between items-start md:items-center mb-4"<"mb-2 md:mb-0"l><"mb-2 md:mb-0"f>>' +
        '<"table-container"t>' +
        '<"flex flex-col md:flex-row justify-between items-start md:items-center mt-4"<"mb-2 md:mb-0"i><"mb-2 md:mb-0"p>>',
      initComplete: function () {
        $('.dataTables_length select').addClass('border rounded px-2 py-1 text-sm');
        $('.dataTables_filter input').addClass('border rounded px-3 py-1 text-sm');
        $('.dataTables_paginate .paginate_button').addClass('px-2 py-1 border rounded mx-1 text-sm');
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
        <label class="block">Days Per Year</label>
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
      <div>
        <label class="block">Paid Leave</label>
        <select name="is_paid" id="edit_is_paid" class="w-full border p-2 rounded">
          <option value="1">Yes (Paid)</option>
          <option value="0">No (Unpaid)</option>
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
// Open Edit Modal and fill Paid
function openEditModal(id, name, description, maxDays, gender, isPaid) {
  document.getElementById("edit_leave_type_id").value = id;
  document.getElementById("edit_leave_name").value = name;
  document.getElementById("edit_description").value = description || '';
  document.getElementById("edit_max_days").value = maxDays || '';
  document.getElementById("edit_gender").value = gender || 'Both';
  document.getElementById("edit_is_paid").value = isPaid;
  openModal("editModal");
}


function closeEditModal() {
  closeModal("editModal");
}
</script>

</body>
</html>
