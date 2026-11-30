<?php
require_once __DIR__ . '/../../bootstrap/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
error_reporting(E_ALL);

if (!isset($_SESSION['user_id'])) {
  header("Location: ../index.php");
  exit;
}

include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn;

$message = '';
$messageType = '';

// ===== DELETE EXPENSE =====
// A POST with the form token (app/Support/csrf_guard.php): a link can no longer delete.
// Expense types are set by company-wide claims staff (claims.approve: all).
$canEditExpenseTypes = hr_scope('claims.approve') === 'all';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$canEditExpenseTypes) {
    $message = 'Only Finance or Admin can change expense types.';
    $messageType = 'error';
}
elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    $deleteId = (string) $_POST['delete'];
    // Used in claims: keep it for the record and switch it off instead.
    $used = $shiftConn->prepare("SELECT COUNT(*) FROM claim_expenses WHERE expense_type_id = ?");
    $used->bind_param("s", $deleteId);
    $used->execute();
    $inUse = (int) $used->get_result()->fetch_row()[0];
    $used->close();
    $stmt = $shiftConn->prepare($inUse ? "UPDATE claim_expense_types SET is_active = 0 WHERE expense_type_id = ?" : "DELETE FROM claim_expense_types WHERE expense_type_id = ?");
    $stmt->bind_param("s", $deleteId);
    $stmt->execute();
    $stmt->close();
    $message = $inUse ? 'This expense type is used in claims, so it was switched off instead of deleted.' : 'Expense Type deleted.';
    $messageType = 'success';
}
// ===== ADD / UPDATE EXPENSE =====
elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $expenseId = $_POST['expense_type_id'] ?? null;
    $expenseName = trim($_POST['expense_name']);
    $description = trim($_POST['description']);
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $maxAmount = isset($_POST['max_amount']) && $_POST['max_amount'] !== '' ? max(0, (float) $_POST['max_amount']) : null;
    $receiptRequired = isset($_POST['receipt_required']) ? 1 : 0;

    if ($expenseId) {
        // Update existing expense
        $stmt = $shiftConn->prepare("UPDATE claim_expense_types SET expense_name=?, description=?, is_active=?, max_amount=?, receipt_required=? WHERE expense_type_id=?");
        $stmt->bind_param("ssidis", $expenseName, $description, $isActive, $maxAmount, $receiptRequired, $expenseId);
        $stmt->execute();
        $message = 'Expense Type updated successfully.';
        $messageType = 'success';
    } else {
        // Add new expense
        $newId = uniqid();
        $stmt = $shiftConn->prepare("INSERT INTO claim_expense_types (expense_type_id, expense_name, description, is_active, max_amount, receipt_required, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("sssidi", $newId, $expenseName, $description, $isActive, $maxAmount, $receiptRequired);
        $stmt->execute();
        $message = 'New Expense Type added successfully.';
        $messageType = 'success';
    }
    $stmt->close();
}

// ===== FETCH ALL EXPENSES =====
$expenses = $shiftConn->query("SELECT * FROM claim_expense_types ORDER BY created_at DESC");
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Claims | Expense Types</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>document.addEventListener("DOMContentLoaded",()=>{lucide.createIcons();});</script>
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
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Claims | Expense Types</h2>

        <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
      </div>

      <!-- ✅ Include Claims Navbar -->
      <?php include __DIR__ . '/claimsnavbar.php'; ?>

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
          <div>
            <label class="block mb-1" for="max_amount">Most per expense (₱, empty = no limit)</label>
            <input type="number" step="0.01" min="0" id="max_amount" name="max_amount" class="border rounded w-full p-2">
          </div>
          <div class="flex items-center mt-2 gap-4">
            <label><input type="checkbox" id="is_active" name="is_active" class="mr-2">Active</label>
            <label><input type="checkbox" id="receipt_required" name="receipt_required" class="mr-2" checked>Receipt required</label>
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
    <table class="ui-table min-w-[850px] w-full border text-sm whitespace-nowrap">
      <thead class="bg-gray-50 text-sm">
        <tr class="border-b">
          <th class="px-4 py-2 text-left">Expense Name</th>
          <th class="px-4 py-2 text-left">Description</th>
          <th class="px-4 py-2 text-right">Limit</th>
          <th class="px-4 py-2 text-center">Receipt</th>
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
            <td class="px-4 py-2 text-right"><?= $r['max_amount'] !== null ? '₱' . number_format((float) $r['max_amount'], 2) : '—' ?></td>
            <td class="px-4 py-2 text-center"><?= (int) $r['receipt_required'] ? 'Required' : 'Optional' ?></td>
            <td class="px-4 py-2 text-center"><?= $r['is_active'] ? '✅' : '❌' ?></td>
            <td class="px-4 py-2 text-center"><?= htmlspecialchars($r['created_at']) ?></td>
            <td class="px-4 py-2 text-center">
              <div class="ui-actions flex items-center justify-center space-x-2">
                <!-- Edit Button -->
                <button type="button"
                  class="ui-action-icon ui-action ui-action-edit p-2 bg-gray-800 hover:bg-gray-900 text-white rounded flex items-center justify-center"
                  onclick="editExpense(
                    '<?= $r['expense_type_id'] ?>', 
                    '<?= htmlspecialchars(addslashes($r['expense_name'])) ?>', 
                    '<?= htmlspecialchars(addslashes($r['description'])) ?>', 
                    <?= $r['is_active'] ?>,
                    '<?= $r['max_amount'] === null ? '' : (float) $r['max_amount'] ?>',
                    <?= (int) $r['receipt_required'] ?>
                  )"
                  title="Edit"
                 data-ui-action="edit" aria-label="Edit expense type">
                  <i data-lucide="pencil" aria-hidden="true"></i>
                </button>

                <!-- Delete Button -->
                <button type="button"
                  onclick="openDeleteModal('<?= $r['expense_type_id'] ?>', '<?= htmlspecialchars(addslashes($r['expense_name'])) ?>', 'expense')"
                  class="ui-action-icon ui-action ui-action-delete p-2 bg-red-500 hover:bg-red-600 text-white rounded flex items-center justify-center"
                  title="Delete"
                 data-ui-action="delete" aria-label="Delete expense type">
                  <i data-lucide="trash-2" aria-hidden="true"></i>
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
     class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="expensesType-deleteModal-title">
  <div id="deleteModalContent" 
       class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="ui-modal-title text-lg font-bold mb-4 text-gray-800" id="expensesType-deleteModal-title">Are you sure?</h2>
    <p id="deleteMessage" class="mb-6 text-gray-600">
      The selected record will be permanently deleted. Are you sure you want to continue?
    </p>

    <div class="ui-modal-footer flex justify-end space-x-3">
      <button onclick="closeDeleteModal()" 
              class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close="" aria-label="No, Cancel" type="button">
        No, Cancel
      </button>
      <a id="confirmDeleteBtn" href="#" data-hr-post 
         class="ui-button ui-button-danger px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">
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

    modal.classList.add('hidden');
  }
</script>


<script>
function editExpense(id, name, description, active, maxAmount, receipt) {
  document.getElementById('max_amount').value = maxAmount || '';
  document.getElementById('receipt_required').checked = receipt == 1;
  document.getElementById('expense_type_id').value = id;
  document.getElementById('expense_name').value = name;
  document.getElementById('description').value = description;
  document.getElementById('is_active').checked = active == 1;
  window.scrollTo({ top: 0, behavior: 'smooth' });
}
</script>
</body>
</html>
