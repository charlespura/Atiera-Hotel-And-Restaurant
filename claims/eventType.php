<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['user_id'])) {
  header("Location: ../index.php");
  exit;
}

include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn;

$message = '';
$messageType = '';

// ===== ADD / UPDATE EVENT =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $eventId = $_POST['event_type_id'] ?? null;
    $eventName = trim($_POST['event_name']);
    $description = trim($_POST['description']);
    $isActive = isset($_POST['is_active']) ? 1 : 0;

    if ($eventId) {
        // Update existing event
        $stmt = $shiftConn->prepare("UPDATE claim_event_types SET event_name=?, description=?, is_active=? WHERE event_type_id=?");
        $stmt->bind_param("ssis", $eventName, $description, $isActive, $eventId);
        $stmt->execute();
        $message = 'Event Type updated successfully.';
        $messageType = 'success';
    } else {
        // Add new event
        $newId = uniqid();
        $stmt = $shiftConn->prepare("INSERT INTO claim_event_types (event_type_id, event_name, description, is_active, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->bind_param("sssi", $newId, $eventName, $description, $isActive);
        $stmt->execute();
        $message = 'New Event Type added successfully.';
        $messageType = 'success';
    }
    $stmt->close();
}

// ===== DELETE EVENT =====
if (isset($_GET['delete'])) {
    $deleteId = $_GET['delete'];
    $shiftConn->query("DELETE FROM claim_event_types WHERE event_type_id = '$deleteId'");
    $message = 'Event Type deleted.';
    $messageType = 'success';
}

// ===== FETCH ALL EVENTS =====
$events = $shiftConn->query("SELECT * FROM claim_event_types ORDER BY created_at DESC");
?>

<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Claims | Event Types</title>
  <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>document.addEventListener("DOMContentLoaded",()=>{lucide.createIcons();});</script>
</head>
<body class="h-screen overflow-hidden bg-gray-100">
<div class="flex h-full">
  <?php include '../sidebar.php'; ?>

  <div class="flex-1 flex flex-col overflow-y-auto">
    <main class="p-6 space-y-4">
      <!-- Header -->

      <div class="flex items-center justify-between border-b">
            <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Claims | Event Types</h2>
        <?php include '../profile.php'; ?>
      </div>

      <!-- ✅ Include Claims Navbar -->
      <?php include 'claimsnavbar.php'; ?>

      <?php if ($message): ?>
        <div class="p-3 rounded <?= $messageType=='success'?'bg-green-100 text-green-700':'bg-red-100 text-red-700' ?>">
          <?= htmlspecialchars($message) ?>
        </div>
      <?php endif; ?>

      <div class="bg-white shadow-md rounded-2xl p-6">
        <h3 class="text-lg font-semibold mb-4">Add / Edit Event Type</h3>

        <form method="POST" class="grid grid-cols-2 gap-4">
          <input type="hidden" id="event_type_id" name="event_type_id">
          <div>
            <label class="block mb-1">Event Name</label>
            <input type="text" id="event_name" name="event_name" required class="border rounded w-full p-2">
          </div>
          <div>
            <label class="block mb-1">Description</label>
            <input type="text" id="description" name="description" class="border rounded w-full p-2">
          </div>
          <div class="flex items-center mt-2">
            <input type="checkbox" id="is_active" name="is_active" class="mr-2">
            <label for="is_active">Active</label>
          </div>
          <div class="col-span-2 text-right">
            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">Save</button>
          </div>
        </form>
      </div>


      <div class="bg-white shadow-md rounded-2xl p-6">
        <h3 class="text-lg font-semibold mb-4">Event Types List</h3>
<!-- Force the wrapper to handle horizontal scroll -->
<div class="w-full overflow-x-scroll border rounded-lg">
  
  <!-- Force the table to be wider than the container to GUARANTEE a scrollbar -->
  <table class="min-w-[800px] w-full table-auto border text-sm">
    <thead class="bg-gray-50">
      <tr class="border-b">
        <!-- 'whitespace-nowrap' prevents text from squashing -->
        <th class="px-4 py-2 text-left whitespace-nowrap">Event Name</th>
        <th class="px-4 py-2 text-left whitespace-nowrap">Description</th>
        <th class="px-4 py-2 text-center whitespace-nowrap">Active</th>
        <th class="px-4 py-2 text-center whitespace-nowrap">Created At</th>
        <th class="px-4 py-2 text-center whitespace-nowrap">Actions</th>
      </tr>
    </thead>
    <tbody>
      <!-- ... your rows ... -->
          <?php while($r = $events->fetch_assoc()): ?>
          <tr class="border-b hover:bg-gray-50">
            <!-- max-w-xs and truncate work best if the container has space -->
            <td class="px-2 sm:px-4 py-2 max-w-[200px] truncate" title="<?= htmlspecialchars($r['event_name']) ?>">
              <?= htmlspecialchars($r['event_name']) ?>
            </td>
            <td class="px-2 sm:px-4 py-2 max-w-[200px] truncate" title="<?= htmlspecialchars($r['description']) ?>">
              <?= htmlspecialchars($r['description']) ?>
            </td>
            <td class="px-2 sm:px-4 py-2 text-center whitespace-nowrap"><?= $r['is_active'] ? '✅' : '❌' ?></td>
            <td class="px-2 sm:px-4 py-2 text-center whitespace-nowrap"><?= htmlspecialchars($r['created_at']) ?></td>
            <td class="px-2 sm:px-4 py-2 text-center">
              <div class="flex items-center justify-center space-x-1 sm:space-x-2">
                <!-- Edit Button -->
                <button type="button"
                  class="p-2 bg-gray-800 hover:bg-gray-900 text-white rounded flex items-center justify-center"
                  onclick="editEvent('<?= $r['event_type_id'] ?>', '<?= htmlspecialchars(addslashes($r['event_name'])) ?>', '<?= htmlspecialchars(addslashes($r['description'])) ?>', <?= $r['is_active'] ?>)"
                  title="Edit">
                  <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.651 1.65a1.5 1.5 0 010 2.121l-8.486 8.486-3.182.53.53-3.182 8.486-8.486a1.5 1.5 0 012.121 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 13v6a2 2 0 01-2 2H7a2 2 0 01-2-2V7a2 2 0 012-2h6" />
                  </svg>
                </button>

                <!-- Delete Button -->
                <button type="button"
                  onclick="openDeleteModal('<?= $r['event_type_id'] ?>', '<?= htmlspecialchars(addslashes($r['event_name'])) ?>')"
                  class="p-2 bg-red-500 hover:bg-red-600 text-white rounded flex items-center justify-center"
                  title="Delete">
                  <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5-4h4m-4 0a1 1 0 00-1 1v1h6V4a1 1 0 00-1-1m-4 0h4" />
                  </svg>
                </button>
              </div>
            </td>
          </tr>
        <?php endwhile; ?>
    </tbody>
  </table>
</div>


<style>
  /* Custom scrollbar styling for the wrapper */
.overflow-x-scroll::-webkit-scrollbar {
  height: 8px; /* Thickness of the horizontal scrollbar */
}

.overflow-x-scroll::-webkit-scrollbar-track {
  background: #f1f1f1;
  border-radius: 10px;
}

.overflow-x-scroll::-webkit-scrollbar-thumb {
  background: #888;
  border-radius: 10px;
}

.overflow-x-scroll::-webkit-scrollbar-thumb:hover {
  background: #555;
}

</style>

    </main>
  </div>
</div>
<!-- Delete Confirmation Modal -->
<div id="deleteModal" 
     class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50 transition-opacity duration-300">
  <div id="deleteModalContent" 
       class="bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-lg font-bold mb-4 text-gray-800">Are you sure?</h2>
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
  function openDeleteModal(id, name) {
    const modal = document.getElementById('deleteModal');
    const modalContent = document.getElementById('deleteModalContent');
    const message = document.getElementById('deleteMessage');
    const confirmBtn = document.getElementById('confirmDeleteBtn');

    // Update message and link
    message.textContent = `Are you sure you want to delete "${name}"? This action cannot be undone.`;
    confirmBtn.href = `?delete=${id}`;

    // Initial state before animation
    modal.classList.remove('hidden');
    modal.style.opacity = '0';
    modalContent.style.opacity = '0';
    modalContent.style.transform = 'scale(0.9) translateY(10px)';

    // Trigger animation
    requestAnimationFrame(() => {
      modal.style.transition = 'opacity 0.25s ease';
      modalContent.style.transition = 'all 0.25s cubic-bezier(0.4, 0, 0.2, 1)';
      modal.style.opacity = '1';
      modalContent.style.opacity = '1';
      modalContent.style.transform = 'scale(1) translateY(0)';
    });
  }

  function closeDeleteModal() {
    const modal = document.getElementById('deleteModal');
    const modalContent = document.getElementById('deleteModalContent');

    // Animate out (fade + slide down)
    modal.style.transition = 'opacity 0.2s ease';
    modalContent.style.transition = 'all 0.2s ease';
    modal.style.opacity = '0';
    modalContent.style.opacity = '0';
    modalContent.style.transform = 'scale(0.95) translateY(10px)';

    // Hide after animation finishes
    setTimeout(() => {
      modal.classList.add('hidden');
    }, 200);
  }
</script>


<script>
function editEvent(id, name, description, active) {
  document.getElementById('event_type_id').value = id;
  document.getElementById('event_name').value = name;
  document.getElementById('description').value = description;
  document.getElementById('is_active').checked = active == 1;
  window.scrollTo({ top: 0, behavior: 'smooth' });
}
</script>
</body>
</html>
