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

// ===== ADD / UPDATE EXPENSE =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $expenseId = $_POST['expense_type_id'] ?? null;
    $expenseName = trim($_POST['expense_name']);
    $description = trim($_POST['description']);
    $isActive = isset($_POST['is_active']) ? 1 : 0;

    if ($expenseId) {
        // Update existing expense
        $stmt = $shiftConn->prepare("UPDATE claim_expense_types SET expense_name=?, description=?, is_active=? WHERE expense_type_id=?");
        $stmt->bind_param("ssis", $expenseName, $description, $isActive, $expenseId);
        $stmt->execute();
        $message = 'Expense Type updated successfully.';
        $messageType = 'success';
    } else {
        // Add new expense
        $newId = uniqid();
        $stmt = $shiftConn->prepare("INSERT INTO claim_expense_types (expense_type_id, expense_name, description, is_active, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->bind_param("sssi", $newId, $expenseName, $description, $isActive);
        $stmt->execute();
        $message = 'New Expense Type added successfully.';
        $messageType = 'success';
    }
    $stmt->close();
}

// ===== DELETE EXPENSE =====
if (isset($_GET['delete'])) {
    $deleteId = $_GET['delete'];
    $shiftConn->query("DELETE FROM claim_expense_types WHERE expense_type_id = '$deleteId'");
    $message = 'Expense Type deleted.';
    $messageType = 'success';
}

// ===== FETCH ALL EXPENSES =====
$expenses = $shiftConn->query("SELECT * FROM claim_expense_types ORDER BY created_at DESC");
?>

<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Claims | Expense Types</title>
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
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Claims | Expense Types</h2>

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
        <h3 class="text-lg font-semibold mb-4">Add / Edit Expense Type</h3>

        <form method="POST" class="grid grid-cols-2 gap-4">
          <input type="hidden" id="expense_type_id" name="expense_type_id">
          <div>
            <label class="block mb-1">Expense Name</label>
            <input type="text" id="expense_name" name="expense_name" required class="border rounded w-full p-2">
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
<div class="bg-white shadow-md rounded-2xl p-6 mt-8 relative -mx-4 sm:-mx-0">

  <h3 class="text-lg font-semibold mb-4">Existing Expense Types</h3>

  <!-- Optional mobile scroll hint
  <div class="text-xs text-gray-500 mb-2 sm:hidden">
    ← Swipe left / right to see full table →
  </div> -->

  <div class="overflow-x-auto overflow-y-hidden">
    <table class="min-w-[850px] w-full border text-sm whitespace-nowrap">
      <thead class="bg-gray-50 text-sm">
        <tr class="border-b">
          <th class="px-4 py-2 text-left">Expense Name</th>
          <th class="px-4 py-2 text-left">Description</th>
          <th class="px-4 py-2 text-center">Active</th>
          <th class="px-4 py-2 text-center">Created At</th>
          <th class="px-4 py-2 text-center">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php while($r = $expenses->fetch_assoc()): ?>
          <tr class="border-b hover:bg-gray-50">
            <td class="px-4 py-2"><?= htmlspecialchars($r['expense_name']) ?></td>
            <td class="px-4 py-2"><?= htmlspecialchars($r['description']) ?></td>
            <td class="px-4 py-2 text-center"><?= $r['is_active'] ? '✅' : '❌' ?></td>
            <td class="px-4 py-2 text-center"><?= htmlspecialchars($r['created_at']) ?></td>
            <td class="px-4 py-2 text-center">
              <div class="flex items-center justify-center space-x-2">
                <!-- Edit Button -->
                <button type="button"
                  class="p-2 bg-gray-800 hover:bg-gray-900 text-white rounded flex items-center justify-center"
                  onclick="editExpense(
                    '<?= $r['expense_type_id'] ?>', 
                    '<?= htmlspecialchars(addslashes($r['expense_name'])) ?>', 
                    '<?= htmlspecialchars(addslashes($r['description'])) ?>', 
                    <?= $r['is_active'] ?>
                  )"
                  title="Edit"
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

                <!-- Delete Button -->
                <button type="button"
                  onclick="openDeleteModal('<?= $r['expense_type_id'] ?>', '<?= htmlspecialchars(addslashes($r['expense_name'])) ?>', 'expense')"
                  class="p-2 bg-red-500 hover:bg-red-600 text-white rounded flex items-center justify-center"
                  title="Delete"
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
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>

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
  function openDeleteModal(id, name, type = 'event') {
    const modal = document.getElementById('deleteModal');
    const modalContent = document.getElementById('deleteModalContent');
    const message = document.getElementById('deleteMessage');
    const confirmBtn = document.getElementById('confirmDeleteBtn');

    // Update modal content dynamically
    message.textContent = `Are you sure you want to delete "${name}"? This action cannot be undone.`;
    confirmBtn.href = `?delete=${id}&type=${type}`;

    // Show modal with fade-in
    modal.classList.remove('hidden');
    modal.style.opacity = '0';
    modalContent.style.transform = 'scale(0.9)';
    modalContent.style.opacity = '0';

    // Animate in
    requestAnimationFrame(() => {
      modal.style.transition = 'opacity 0.25s ease';
      modalContent.style.transition = 'all 0.25s cubic-bezier(0.4, 0, 0.2, 1)';
      modal.style.opacity = '1';
      modalContent.style.transform = 'scale(1)';
      modalContent.style.opacity = '1';
    });
  }

  function closeDeleteModal() {
    const modal = document.getElementById('deleteModal');
    const modalContent = document.getElementById('deleteModalContent');

    // Animate out
    modal.style.transition = 'opacity 0.2s ease';
    modalContent.style.transition = 'all 0.2s ease';
    modal.style.opacity = '0';
    modalContent.style.transform = 'scale(0.95)';
    modalContent.style.opacity = '0';

    // Hide after animation completes
    setTimeout(() => {
      modal.classList.add('hidden');
    }, 200);
  }
</script>


<script>
function editExpense(id, name, description, active) {
  document.getElementById('expense_type_id').value = id;
  document.getElementById('expense_name').value = name;
  document.getElementById('description').value = description;
  document.getElementById('is_active').checked = active == 1;
  window.scrollTo({ top: 0, behavior: 'smooth' });
}
</script>
</body>
</html>
