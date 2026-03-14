
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>

<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn;

$message = ""; // message container

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action     = $_POST['action'] ?? '';
    $type_id    = $_POST['type_id'] ?? '';
    $type_name  = trim($_POST['type_name'] ?? '');
    $description= $_POST['description'] ?? '';
    $is_active  = isset($_POST['is_active']) ? 1 : 0;

    try {
        if ($action === 'add' && $type_name) {
            $stmt = $shiftConn->prepare("INSERT INTO request_types (type_id, type_name, description, is_active, created_at, updated_at) VALUES (UUID(), ?, ?, ?, NOW(), NOW())");
            $stmt->bind_param("ssi", $type_name, $description, $is_active);
            if ($stmt->execute()) {
                $message = "Request type $type_name added successfully.";
                $messageType = "success";
            }
        }

        if ($action === 'edit' && $type_id) {
            $stmt = $shiftConn->prepare("UPDATE request_types SET type_name=?, description=?, is_active=?, updated_at=NOW() WHERE type_id=?");
            $stmt->bind_param("ssis", $type_name, $description, $is_active, $type_id);
            if ($stmt->execute()) {
                $message = "Request type updated successfully.";
                $messageType = "success";
            }
        }

        if ($action === 'delete' && $type_id) {
            $stmt = $shiftConn->prepare("DELETE FROM request_types WHERE type_id=?");
            $stmt->bind_param("s", $type_id);
            if ($stmt->execute()) {
                $message = " Request type deleted.";
            }
        }
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() == 1062) { // duplicate entry
            $message = " A request type with the same name already exists!";
        } else {
            $message = " Database error: " . $e->getMessage();
        }
    }
}

// Fetch all request types
$result = $shiftConn->query("SELECT * FROM request_types ORDER BY created_at DESC");
?>
<?php
if (!$result) {
    echo " Query error: " . $shiftConn->error;
} elseif ($result->num_rows === 0) {
    echo " No request types found in the database.";
}
?>


<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title> Shift and Schedule | Request Types</title>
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
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Shift and Schedule | Request Types</h2>


          <!-- ito yung profile ng may login wag kalimutan lagyan ng session yung profile.php para madetect nya if may login or wala -->
<?php include '../profile.php'; ?>

        </div>
        <?php
include 'shiftnavbar.php';
?>

</main>
<div class="container mx-auto p-6">
    <h2 class="text-2xl font-bold mb-4">Manage Request Types</h2>

<?php if (!empty($message)): ?>
    <div class="mb-4 px-4 py-3 rounded-lg text-white 
        <?= (isset($messageType) && $messageType === 'success') ? 'bg-green-500' : 'bg-red-500' ?>">
        <?= htmlspecialchars($message) ?>
    </div>
<?php endif; ?>


    <!-- Add / Edit Form -->
    <form method="post" class="mb-6 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
        <input type="hidden" name="action" value="add" id="form_action">
        <input type="hidden" name="type_id" id="type_id">
        
        <div>
            <label class="block mb-1 font-medium">Type Name</label>
            <input type="text" name="type_name" id="type_name" required class="border rounded w-full p-2">
        </div>
        <div>
            <label class="block mb-1 font-medium">Description</label>
            <input type="text" name="description" id="description" class="border rounded w-full p-2">
        </div>
        <div class="flex items-center">
            <input type="checkbox" name="is_active" id="is_active" checked class="mr-2">
            <label for="is_active">Active</label>
        </div>
        <div>
            <button type="submit" class="bg-gray-800 hover:bg-gray-900 text-white hover:text-yellow-500 px-4 py-2 rounded w-full sm:w-auto" id="form_submit">Add</button>
        </div>
    </form>

    <?php
$result = $shiftConn->query("SELECT * FROM request_types ORDER BY created_at DESC");
?>

<div class="relative -mx-4 sm:-mx-0">
    <!-- Mobile scroll hint -->
  

    <div class="overflow-x-auto overflow-y-hidden">
        <table class="min-w-[900px] w-full border border-gray-200 rounded-lg whitespace-nowrap">
            <thead>
                <tr class="bg-gray-100 text-left text-sm">
                    <th class="px-3 py-2 border">Type ID</th>
                    <th class="px-3 py-2 border">Type Name</th>
                    <th class="px-3 py-2 border">Description</th>
                    <th class="px-3 py-2 border">Active</th>
                    <th class="px-3 py-2 border hidden md:table-cell">Created</th>
                    <th class="px-3 py-2 border hidden md:table-cell">Updated</th>
                    <th class="px-3 py-2 border">Actions</th>
                </tr>
            </thead>

            <tbody>
                <?php if ($result && $result->num_rows > 0): ?>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <tr class="hover:bg-gray-50 text-sm">
                            <td class="px-3 py-2 border"><?= htmlspecialchars($row['type_id']) ?></td>
                            <td class="px-3 py-2 border"><?= htmlspecialchars($row['type_name']) ?></td>
                            <td class="px-3 py-2 border"><?= htmlspecialchars($row['description']) ?></td>

                            <td class="px-3 py-2 border">
                                <?php if ($row['is_active'] == 1): ?>
                                    <span class="bg-green-100 text-green-800 px-2 py-1 rounded text-xs">Yes</span>
                                <?php elseif ($row['is_active'] == 0): ?>
                                    <span class="bg-red-100 text-red-800 px-2 py-1 rounded text-xs">No</span>
                                <?php else: ?>
                                    <span class="bg-gray-100 text-gray-800 px-2 py-1 rounded text-xs">Unknown</span>
                                <?php endif; ?>
                            </td>

                            <td class="px-3 py-2 border hidden md:table-cell">
                                <?= htmlspecialchars($row['created_at']) ?>
                            </td>

                            <td class="px-3 py-2 border hidden md:table-cell">
                                <?= htmlspecialchars($row['updated_at']) ?>
                            </td>

                            <td class="px-3 py-2 border">
                                <div class="flex items-center gap-2">
                                    <!-- Edit -->
                                    <button
                                        class="p-2 bg-gray-800 hover:bg-gray-900 text-white rounded editBtn"
                                        data-id="<?= $row['type_id'] ?>"
                                        data-name="<?= htmlspecialchars($row['type_name']) ?>"
                                        data-desc="<?= htmlspecialchars($row['description']) ?>"
                                        data-active="<?= $row['is_active'] ?>"
                                    >
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                             viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                  d="M16.862 4.487l1.651 1.65a1.5 1.5 0 010 2.121l-8.486 8.486-3.182.53.53-3.182 
                                                     8.486-8.486a1.5 1.5 0 012.121 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                  d="M19 13v6a2 2 0 01-2 2H7a2 2 0 01-2-2V7a2 2 0 012-2h6" />
                                        </svg>
                                    </button>

                                    <!-- Delete -->
                                    <button
                                        class="p-2 bg-red-500 hover:bg-red-600 text-white rounded deleteBtn"
                                        data-id="<?= $row['type_id'] ?>"
                                        data-name="<?= htmlspecialchars($row['type_name']) ?>"
                                    >
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                             viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                  d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 
                                                     01-1.995-1.858L5 7m5-4h4" />
                                        </svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="px-4 py-2 border text-yellow-600 text-center">
                            No request types found in the database.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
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
      <form method="post" id="deleteForm">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="type_id" id="delete_type_id">
        <button type="submit" 
                class="px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">
          Yes, Delete
        </button>
      </form>
    </div>
  </div>
</div>

<script>
const deleteModal = document.getElementById('deleteModal');
const deleteForm = document.getElementById('deleteForm');
const deleteTypeId = document.getElementById('delete_type_id');
const deleteMessage = document.getElementById('deleteMessage');

document.querySelectorAll('.deleteBtn').forEach(btn => {
    btn.addEventListener('click', () => {
        const typeId = btn.getAttribute('data-id');
        const typeName = btn.getAttribute('data-name');
        deleteTypeId.value = typeId;
        deleteMessage.textContent = `The request type "${typeName}" will be permanently deleted. Are you sure?`;
        deleteModal.classList.remove('hidden');
        setTimeout(() => {
            document.getElementById('deleteModalContent').classList.remove('scale-95', 'opacity-0');
        }, 10);
    });
});

function closeDeleteModal() {
    const content = document.getElementById('deleteModalContent');
    content.classList.add('scale-95', 'opacity-0');
    setTimeout(() => {
        deleteModal.classList.add('hidden');
    }, 200);
}
</script>

<script>
// Edit button functionality
document.querySelectorAll('.editBtn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('type_id').value = btn.dataset.id;
        document.getElementById('type_name').value = btn.dataset.name;
        document.getElementById('description').value = btn.dataset.desc;
        document.getElementById('is_active').checked = btn.dataset.active == 1;
        document.getElementById('form_action').value = 'edit';
        document.getElementById('form_submit').textContent = 'Update';
    });
});
</script>



</body>
</html>
