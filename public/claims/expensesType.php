<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
error_reporting(E_ALL);

if (!isset($_SESSION['user_id'])) {
  header("Location: ../index.php");
  exit;
}

include __DIR__ . '/../../config/database/connection.php';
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
<?php hr_head('Claims | Expense Types'); ?>
  <script>document.addEventListener("DOMContentLoaded",()=>{lucide.createIcons();});</script>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Claims | Expense Types', 'claims'); ?>


      <?php if ($message): ?>
        <div class="p-3 rounded <?= $messageType=='success'?'bg-green-100 text-green-700':'bg-red-100 text-red-700' ?>">
          <?= htmlspecialchars($message) ?>
        </div>
      <?php endif; ?>

      <div class="hr-card">
        <h3 class="hr-card-title">Add / Edit Expense Type</h3>

        <form method="POST" class="grid grid-cols-2 gap-4">
          <input type="hidden" id="expense_type_id" name="expense_type_id">
          <div>
            <label class="hr-label">Expense Name</label>
            <input type="text" id="expense_name" name="expense_name" required class="hr-input">
          </div>
          <div>
            <label class="hr-label">Description</label>
            <input type="text" id="description" name="description" class="hr-input">
          </div>
          <div>
            <label class="hr-label" for="max_amount">Most per expense (₱, empty = no limit)</label>
            <input type="number" step="0.01" min="0" id="max_amount" name="max_amount" class="hr-input">
          </div>
          <div class="flex items-center mt-2 gap-4">
            <label><input type="checkbox" id="is_active" name="is_active" class="mr-2">Active</label>
            <label><input type="checkbox" id="receipt_required" name="receipt_required" class="mr-2" checked>Receipt required</label>
          </div>
          <div class="col-span-2 text-right">
            <button type="submit" class="ui-button ui-button-primary">Save</button>
          </div>
        </form>
      </div>
<div class="hr-card relative">

  <h3 class="hr-card-title">Existing Expense Types</h3>

  <!-- Optional mobile scroll hint
  <div class="text-xs text-gray-500 mb-2 sm:hidden">
    ← Swipe left / right to see full table →
  </div> -->

  <div class="ui-table-scroll">
    <table class="ui-table min-w-[850px] whitespace-nowrap">
      <thead>
        <tr>
          <th>Expense Name</th>
          <th>Description</th>
          <th class="text-right">Limit</th>
          <th class="text-center">Receipt</th>
          <th class="text-center">Active</th>
          <th class="text-center">Created At</th>
          <th class="text-center">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php while($r = $expenses->fetch_assoc()): ?>
          <tr>
            <td><?= htmlspecialchars($r['expense_name']) ?></td>
            <td><?= htmlspecialchars($r['description']) ?></td>
            <td class="text-right"><?= $r['max_amount'] !== null ? '₱' . number_format((float) $r['max_amount'], 2) : '—' ?></td>
            <td class="text-center"><?= (int) $r['receipt_required'] ? 'Required' : 'Optional' ?></td>
            <td class="text-center"><?= $r['is_active'] ? '✅' : '❌' ?></td>
            <td class="text-center"><?= htmlspecialchars($r['created_at']) ?></td>
            <td class="text-center">
              <div class="ui-actions flex items-center justify-center space-x-2">
                <!-- Edit Button -->
                <button type="button"
                  class="ui-action-icon ui-action ui-action-edit"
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
                  class="ui-action-icon ui-action ui-action-delete"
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

    <?php hr_shell_close(); ?>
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
