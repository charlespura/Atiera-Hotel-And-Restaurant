<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include __DIR__ . '/../dbconnection/dbEmployee.php';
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
if(isset($_GET['delete'])){
    $id = $_GET['delete'];
    $stmt = $empConn->prepare("DELETE FROM departments WHERE department_id=?");
    $stmt->bind_param("s", $id);
    $stmt->execute();
    $stmt->close();

    header("Location: departmentType.php");
    exit;
}
?>

<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Employee | Department Types</title>
  <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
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
</head>
<body class="h-screen overflow-hidden bg-gray-100">

  <div class="flex h-full">
    <?php include '../sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
      <main class="p-6 space-y-4">

        <!-- Header -->
        <div class="flex items-center justify-between border-b">
                <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Department Types</h2>
          <?php include '../profile.php'; ?>
        </div>

        <?php include 'employeeNavbar.php'; ?>

        <!-- Page Body -->
        <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">
          <div class="flex justify-between items-center mb-6">
            <h2 class="text-2xl font-semibold">Department Types</h2>
            <button onclick="document.getElementById('addModal').classList.remove('hidden')" class="bg-blue-500 text-white px-4 py-2 rounded hover:bg-blue-600">Add Department</button>
          </div>
<!-- Responsive Wrapper -->
<div class="overflow-x-auto w-full">
  <table class="min-w-full divide-y divide-gray-200">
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
                      <div class='flex items-center justify-center space-x-2'>
                        <button 
                          onclick=\"editDepartment('{$id}','{$code}','{$name}','{$description}')\" 
                          class='p-2 bg-blue-500 hover:bg-blue-600 text-white rounded transition'>
                          <svg xmlns='http://www.w3.org/2000/svg' class='h-4 w-4 sm:h-5 sm:w-5' fill='none' viewBox='0 0 24 24' stroke='currentColor' stroke-width='2'>
                            <path stroke-linecap='round' stroke-linejoin='round' d='M16.862 4.487l1.651 1.65a1.5 1.5 0 010 2.121l-8.486 8.486-3.182.53.53-3.182 8.486-8.486a1.5 1.5 0 012.121 0z' />
                            <path stroke-linecap='round' stroke-linejoin='round' d='M19 13v6a2 2 0 01-2 2H7a2 2 0 01-2-2V7a2 2 0 012-2h6' />
                          </svg>
                        </button>
                        
                        <button 
                          onclick=\"openDeleteModal('{$id}')\" 
                          class='p-2 bg-red-500 hover:bg-red-700 text-white rounded transition'>
                          <svg xmlns='http://www.w3.org/2000/svg' class='h-4 w-4 sm:h-5 sm:w-5' fill='none' viewBox='0 0 24 24' stroke='currentColor' stroke-width='2'>
                            <path stroke-linecap='round' stroke-linejoin='round' d='M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5-4h4m-4 0a1 1 0 00-1 1v1h6V4a1 1 0 00-1-1m-4 0h4' />
                          </svg>
                        </button>
                      </div>
                    </td>";
              echo "</tr>";
          }
      } else {
          echo "<tr><td colspan='5' class='px-6 py-4 text-center text-sm'>No departments found.</td></tr>";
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
<div id="deleteModal" class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50 transition-opacity duration-300">
  <div id="deleteModalContent" 
       class="bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-lg font-bold mb-4">Are you Sure?</h2>
    <p id="deleteMessage" class="mb-6 text-gray-600">
      The selected record will be permanently deleted. Are you sure you want to continue?
    </p>
    
    <div class="flex justify-end space-x-3">
      <button onclick="closeDeleteModal()" 
              class="px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700">
        No, Cancel
      </button>
      <a id="confirmDeleteBtn" href="#" 
         class="px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">
        Yes, Delete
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
    setTimeout(() => {
        document.getElementById('deleteModal').classList.add('hidden');
    }, 200);
}
</script>

  <!-- Add Modal -->
  <div id="addModal" class="fixed inset-0 bg-black bg-opacity-40 hidden flex items-center justify-center z-50">
    <div class="bg-white rounded-lg shadow-lg p-6 w-full max-w-md mx-2">
      <h3 class="text-lg font-semibold mb-4">Add Department</h3>
      <form method="POST">
        <input type="text" name="code" placeholder="Code" class="w-full mb-3 p-2 border rounded" required>
        <input type="text" name="name" placeholder="Name" class="w-full mb-3 p-2 border rounded" required>
        <textarea name="description" placeholder="Description" class="w-full mb-3 p-2 border rounded"></textarea>
        <div class="flex justify-end space-x-2">
          <button type="button" onclick="closeModal('addModal')" class="px-4 py-2 bg-gray-300 rounded hover:bg-gray-400">Cancel</button>
          <button type="submit" name="add_department" class="px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600">Add</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Edit Modal -->
  <div id="editModal" class="fixed inset-0 bg-black bg-opacity-40 hidden flex items-center justify-center z-50">
    <div class="bg-white rounded-lg shadow-lg p-6 w-full max-w-md mx-2">
      <h3 class="text-lg font-semibold mb-4">Edit Department</h3>
      <form method="POST">
        <input type="hidden" name="id" id="edit_id">
        <label class="block text-sm font-medium text-gray-700 mb-1">Code</label>
        <input type="text" name="code" id="edit_code" placeholder="Code" class="w-full mb-3 p-2 border rounded" required>

        <label class="block text-sm font-medium text-gray-700 mb-1">Name</label>
        <input type="text" name="name" id="edit_name" placeholder="Name" class="w-full mb-3 p-2 border rounded" required>

        <label class="block text-sm font-medium text-gray-700 mb-1">Description</label>
        <textarea name="description" id="edit_description" placeholder="Description" class="w-full mb-3 p-2 border rounded"></textarea>

        <div class="flex justify-end space-x-2">
          <button type="button" onclick="closeModal('editModal')" class="px-4 py-2 bg-gray-300 rounded hover:bg-gray-400">Cancel</button>
          <button type="submit" name="edit_department" class="px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600">Save</button>
        </div>
      </form>
    </div>
  </div>

</body>
</html>
