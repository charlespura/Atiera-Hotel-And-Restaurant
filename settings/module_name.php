<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// DB Connection
include __DIR__ . '/../dbconnection/mainDb.php'; 

if (!$conn) die("Database connection failed");

// --------------------
// Delete Module
// --------------------
if (isset($_GET['delete'])) {
    $name = $_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM module_heartbeat WHERE module_name=?");
    $stmt->bind_param("s", $name);
    $stmt->execute();
    $stmt->close();
    header("Location: module_name.php");
    exit;
}

// --------------------
// Get Module List
// --------------------
$result = $conn->query("SELECT * FROM module_heartbeat ORDER BY module_name ASC");
if (!$result) die("Query failed: " . $conn->error);
?>
<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Settings | Module Status</title>
  <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
</head>
<body class="h-screen overflow-hidden bg-gray-100">

<div class="flex h-full">
  <?php include '../sidebar.php'; ?>

  <div class="flex-1 flex flex-col overflow-y-auto">
    <main class="p-6 space-y-4">

      <!-- Header -->
      <div class="flex items-center justify-between border-b">
        <h2 class="text-xl font-semibold text-gray-800 mt-4">Setting | Module Status</h2>
        <?php include '../profile.php'; ?>
      </div>

      <?php include '../user/settingNavbar.php'; ?>
<?php


// --------------------
// Get Module List
// --------------------
$result = $conn->query("SELECT * FROM module_heartbeat ORDER BY module_name ASC");
if (!$result) die("Query failed: " . $conn->error);
?>
      <!-- Module Table -->
      <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">
        <h1 class="text-2xl font-bold mb-6">HRMS Module Status</h1>

        <div class="bg-white shadow-md rounded-lg p-6 overflow-x-auto">
          <table class="w-full table-auto border-collapse text-left">
            <thead>
              <tr class="bg-gray-100">
                <th class="px-4 py-2">Module</th>
                <th class="px-4 py-2">Last Heartbeat</th>
                <th class="px-4 py-2">Status</th>
                <th class="px-4 py-2">Action</th>
              </tr>
            </thead>
            <tbody>
            <?php if ($result->num_rows > 0): ?>
              <?php while($row = $result->fetch_assoc()):
                  $moduleName = htmlspecialchars($row['module_name']); 
                  $lastHeartbeat = $row['last_heartbeat'] ?: 'N/A';
                  $last = strtotime($lastHeartbeat);
                  $now  = time();
                  $status = ($now - $last <= 300 && $lastHeartbeat !== 'N/A')
                            ? "<span class='text-green-600 font-bold'>OK</span>"
                            : "<span class='text-red-600 font-bold'>OFFLINE</span>";
              ?>
                <tr class="border-b <?php echo ($now - $last > 300) ? 'bg-red-50' : ''; ?>">
                  <td class="px-4 py-2"><?php echo $moduleName; ?></td>
                  <td class="px-4 py-2"><?php echo $lastHeartbeat; ?></td>
                  <td class="px-4 py-2"><?php echo $status; ?></td>
                  <td class="px-4 py-2">
                    <button onclick="openDeleteModal('<?php echo addslashes($moduleName); ?>')" 
                            class="px-3 py-1 bg-red-600 text-white rounded hover:bg-red-700">
                      DELETE
                    </button>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr>
                <td colspan="4" class="px-4 py-2 text-center text-gray-500">
                  No modules found.
                </td>
              </tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

    </main>
      <!-- Delete Modal -->
      <div id="deleteModal" class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50">
        <div id="deleteModalContent" 
             class="bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
          <h2 class="text-lg font-bold mb-4">Are you Sure?</h2>
          <p class="mb-6 text-gray-600" id="deleteModalMessage">
            The selected module will be permanently deleted.
          </p>
          
          <div class="flex justify-end space-x-3">
            <button onclick="closeDeleteModal()" 
                    class="px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700">
              Cancel
            </button>
            <a id="confirmDeleteBtn" href="#" 
               class="px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">
              Yes, Delete
            </a>
          </div>
        </div>
      </div>

  </div>
</div>

<script>
let deleteId = null;

function openDeleteModal(id){
    deleteId = id;
    document.getElementById('deleteModal').classList.remove('hidden');
    document.getElementById('deleteModalMessage').innerText = 
        'Are you sure you want to delete module "' + id + '"?';
    document.getElementById('confirmDeleteBtn').href = '?delete=' + encodeURIComponent(id);

    setTimeout(() => {
        const modalContent = document.getElementById('deleteModalContent');
        modalContent.classList.remove('scale-95','opacity-0');
        modalContent.classList.add('scale-100','opacity-100');
    }, 10);
}

function closeDeleteModal(){
    const modalContent = document.getElementById('deleteModalContent');
    modalContent.classList.add('scale-95','opacity-0');
    modalContent.classList.remove('scale-100','opacity-100');
    setTimeout(() => {
        document.getElementById('deleteModal').classList.add('hidden');
    }, 200);
}
</script>

</body>
</html>
