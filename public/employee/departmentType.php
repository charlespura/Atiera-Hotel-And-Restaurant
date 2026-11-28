<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

// --- Add Department ---
if(isset($_POST['add_department'])){
    $id = uniqid(); // simple unique ID (not full UUID)
    // Or for full UUID v4: $id = bin2hex(random_bytes(16));

    $code = $_POST['code'];
    $name = $_POST['name'];
    $description = $_POST['description'];

    $stmt = $empConn->prepare("INSERT INTO departments (department_id, code, name, description, created_at) VALUES (?, ?, ?, ?, NOW())");
    $stmt->bind_param("ssss", $id, $code, $name, $description);
    $stmt->execute();
    $stmt->close();

    header("Location: departmentType.php");
    exit;
}

// --- Edit Department ---
if(isset($_POST['edit_department'])){
    $id = $_POST['id'];
    $code = $_POST['code'];
    $name = $_POST['name'];
    $description = $_POST['description'];

    $stmt = $empConn->prepare("UPDATE departments SET code=?, name=?, description=? WHERE department_id=?");
    $stmt->bind_param("ssss", $code, $name, $description, $id);
    $stmt->execute();
    $stmt->close();

    header("Location: departmentType.php");
    exit;
}

// --- Delete Department ---
// A POST with the form token (app/Support/csrf_guard.php): a link can no longer delete.
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])){
    $id = $_POST['delete'];
    $stmt = $empConn->prepare("DELETE FROM departments WHERE department_id=?");
    $stmt->bind_param("s", $id);
    $stmt->execute();
    $stmt->close();

    header("Location: departmentType.php");
    exit;
}
?>

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

    <title>Employee | Department Types</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });

    // --- Populate Edit Modal ---
    function editDepartment(id, code, name, description){
      document.getElementById('edit_id').value = id;
      document.getElementById('edit_code').value = code;
      document.getElementById('edit_name').value = name;
      document.getElementById('edit_description').value = description;
      document.getElementById('editModal').classList.remove('hidden');
    }

    function closeModal(modalId){
      document.getElementById(modalId).classList.add('hidden');
    }
  </script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden bg-gray-100">

  <div class="flex h-full">
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
      <main class="p-6 space-y-4">

        <!-- Header -->
        <div class="flex items-center justify-between border-b">
                <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Department Types</h2>
          <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
        </div>

        <?php include __DIR__ . '/employeeNavbar.php'; ?>

        <!-- Page Body -->
        <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">
          <div class="flex justify-between items-center mb-6">
            <h2 class="text-2xl font-semibold">Department Types</h2>
            <button onclick="document.getElementById('addModal').classList.remove('hidden')" class="bg-blue-500 text-white px-4 py-2 rounded hover:bg-blue-600">Add Department</button>
          </div>
<!-- Responsive Wrapper -->
<div class="overflow-x-auto w-full">
  <table id="departmentsTable" class="ui-table min-w-full w-full divide-y divide-gray-200">
    <thead class="bg-gray-50">
      <tr>
        <th class="px-4 py-2 text-left text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Code</th>
        <th class="px-4 py-2 text-left text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Name</th>
        <th class="px-4 py-2 text-left text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Description</th>
        <th class="px-4 py-2 text-left text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Created</th>
        <th class="px-4 py-2 text-center text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Actions</th>
      </tr>
    </thead>

    <tbody class="bg-white divide-y divide-gray-200">
      <?php
      $sql = "SELECT * FROM `departments` ORDER BY `created_at` DESC";
      $result = $empConn->query($sql);

      if($result->num_rows > 0){
          while($row = $result->fetch_assoc()){
              $id = $row['department_id'];
              $code = htmlspecialchars($row['code'] ?? '', ENT_QUOTES);
              $name = htmlspecialchars($row['name'] ?? '', ENT_QUOTES);
              $description = htmlspecialchars($row['description'] ?? '', ENT_QUOTES);

              echo "<tr class='text-xs sm:text-sm'>";
              echo "<td class='px-4 py-3 whitespace-nowrap'>{$row['code']}</td>";
              echo "<td class='px-4 py-3 whitespace-nowrap'>{$row['name']}</td>";
              echo "<td class='px-4 py-3'>{$row['description']}</td>";
              echo "<td class='px-4 py-3 whitespace-nowrap'>{$row['created_at']}</td>";

              // Actions column
              echo "<td class='px-4 py-3 text-center whitespace-nowrap'>
                      <div class='ui-actions flex items-center justify-center space-x-2'>
                        <button
                          onclick=\"editDepartment('{$id}','{$code}','{$name}','{$description}')\"
                          class='ui-action ui-action-edit ui-action-icon p-2 bg-blue-500 hover:bg-blue-600 text-white rounded transition' data-ui-action='edit' aria-label='Edit department' title='Edit department' type='button'>
                          <i data-lucide='pencil' aria-hidden='true'></i>
                        </button>

                        <button
                          onclick=\"openDeleteModal('{$id}')\"
                          class='ui-action ui-action-delete ui-action-icon p-2 bg-red-500 hover:bg-red-700 text-white rounded transition' data-ui-action='delete' aria-label='Delete department' title='Delete department' type='button'>
                          <i data-lucide='trash-2' aria-hidden='true'></i>
                        </button>
                      </div>
                    </td>";
              echo "</tr>";
          }
      }
      ?>
    </tbody>
  </table>
</div>

        </div>
      </main>
    </div>
  </div>
<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal aria-labelledby="deleteModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div id="deleteModalContent"
       class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="ui-modal-header text-lg font-bold mb-4" id="deleteModalTitle">Delete department?</h2>
    <p id="deleteMessage" class="mb-6 text-gray-600">
      The selected record will be permanently deleted. Are you sure you want to continue?
    </p>

    <div class="ui-modal-footer flex justify-end space-x-3">
      <button onclick="closeDeleteModal()"
              class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close type="button">
        Cancel
      </button>
      <a id="confirmDeleteBtn" href="#" data-hr-post
         class="ui-button ui-button-danger px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">
        Delete
      </a>
    </div>
  </div>
</div>

<script>
let deleteId = null;

// Open delete modal
function openDeleteModal(id){
    deleteId = id;
    document.getElementById('deleteModal').classList.remove('hidden');
    setTimeout(() => {
        const modalContent = document.getElementById('deleteModalContent');
        modalContent.classList.remove('scale-95','opacity-0');
        modalContent.classList.add('scale-100','opacity-100');
    }, 10);
    document.getElementById('confirmDeleteBtn').href = '?delete=' + id;
}

// Close delete modal
function closeDeleteModal(){
    const modalContent = document.getElementById('deleteModalContent');
    modalContent.classList.add('scale-95','opacity-0');
    modalContent.classList.remove('scale-100','opacity-100');
    document.getElementById('deleteModal').classList.add('hidden');
}
</script>

  <!-- Add Modal -->
  <div id="addModal" class="ui-modal fixed inset-0 bg-black/40 hidden flex items-center justify-center z-50" data-ui-modal aria-labelledby="addModalTitle" role="dialog" aria-modal="true" tabindex="-1">
    <div class="ui-modal-panel bg-white rounded-lg shadow-lg p-6 w-full max-w-md mx-2">
      <h3 class="ui-modal-header text-lg font-semibold mb-4" id="addModalTitle">Add Department</h3>
      <form method="POST">
        <label for="addModal_code" class="block text-sm font-medium mb-1">Code</label>
        <input type="text" name="code" placeholder="Code" class="w-full mb-3 p-2 border rounded" required id="addModal_code">
        <label for="addModal_name" class="block text-sm font-medium mb-1">Department name</label>
        <input type="text" name="name" placeholder="Name" class="w-full mb-3 p-2 border rounded" required id="addModal_name">
        <label for="addModal_description" class="block text-sm font-medium mb-1">Description</label>
        <textarea name="description" placeholder="Description" class="w-full mb-3 p-2 border rounded" id="addModal_description"></textarea>
        <div class="ui-modal-footer flex justify-end space-x-2">
          <button type="button" onclick="closeModal('addModal')" class="ui-button ui-button-secondary px-4 py-2 bg-gray-300 rounded hover:bg-gray-400" data-ui-modal-close>Cancel</button>
          <button type="submit" name="add_department" class="ui-button ui-button-primary px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600">Add</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Edit Modal -->
  <div id="editModal" class="ui-modal fixed inset-0 bg-black/40 hidden flex items-center justify-center z-50" data-ui-modal aria-labelledby="editModalTitle" role="dialog" aria-modal="true" tabindex="-1">
    <div class="ui-modal-panel bg-white rounded-lg shadow-lg p-6 w-full max-w-md mx-2">
      <h3 class="ui-modal-header text-lg font-semibold mb-4" id="editModalTitle">Edit Department</h3>
      <form method="POST">
        <input type="hidden" name="id" id="edit_id">
        <label for="edit_code" class="block text-sm font-medium mb-1">Code</label>
        <input type="text" name="code" id="edit_code" placeholder="Code" class="w-full mb-3 p-2 border rounded" required>

        <label for="edit_name" class="block text-sm font-medium mb-1">Department name</label>
        <input type="text" name="name" id="edit_name" placeholder="Name" class="w-full mb-3 p-2 border rounded" required>

        <label for="edit_description" class="block text-sm font-medium mb-1">Description</label>
        <textarea name="description" id="edit_description" placeholder="Description" class="w-full mb-3 p-2 border rounded"></textarea>

        <div class="ui-modal-footer flex justify-end space-x-2">
          <button type="button" onclick="closeModal('editModal')" class="ui-button ui-button-secondary px-4 py-2 bg-gray-300 rounded hover:bg-gray-400" data-ui-modal-close>Cancel</button>
          <button type="submit" name="edit_department" class="ui-button ui-button-primary px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600">Save</button>
        </div>
      </form>
    </div>
  </div>

<script>
$(function () {
    $('#departmentsTable').DataTable({
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50, 100],
        order: [[3, 'desc']],
        scrollX: true,
        autoWidth: false,
        columnDefs: [{ targets: 4, orderable: false, searchable: false }],
        language: {
            search: 'Search records:',
            searchPlaceholder: 'Search departments...',
            lengthMenu: 'Show _MENU_ entries',
            info: 'Showing _START_ to _END_ of _TOTAL_ departments',
            infoEmpty: 'No departments to display',
            emptyTable: 'No departments found.',
            zeroRecords: 'No matching departments found.',
            paginate: { previous: 'Prev', next: 'Next' }
        }
    });
});
</script>
</body>
</html>
