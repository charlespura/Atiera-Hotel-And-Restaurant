<?php
$departmentCode = $_GET['department_code'] ?? 'hr3_budget';
$apiUrl = "https://hr3.atierahotelandrestaurant.com/claims/claimsSummary.php?department_code=" . urlencode($departmentCode);

$response = file_get_contents($apiUrl);
$data = json_decode($response, true);
$periods = $data['periods'] ?? [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Claims Summary</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100 p-6">

<div class="max-w-5xl mx-auto bg-white rounded shadow p-6">
  <h1 class="text-xl font-bold mb-4">
    Claims Summary – <?= htmlspecialchars($departmentCode) ?>
  </h1>

  <table class="w-full border-collapse">
    <thead>
      <tr class="bg-gray-200 text-left">
        <th class="p-3">Period</th>
        <th class="p-3">Total</th>
        <th class="p-3">Allocated</th>
        <th class="p-3">Spent</th>
        <th class="p-3">Remaining</th>
        <th class="p-3 text-center">Actions</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($periods as $r): ?>
      <tr class="border-b hover:bg-gray-50">
        <td class="p-3 capitalize"><?= $r['period'] ?></td>
        <td class="p-3"><?= number_format($r['total_budget'], 2) ?></td>
        <td class="p-3"><?= number_format($r['allocated'], 2) ?></td>
        <td class="p-3"><?= number_format($r['spent'], 2) ?></td>
        <td class="p-3"><?= number_format($r['remaining'], 2) ?></td>
        <td class="p-3 flex gap-2 justify-center">

          <!-- Edit Button -->
          <button
            class="p-2 bg-gray-800 hover:bg-gray-900 text-white rounded"
            onclick="openEditModal(
              '<?= $departmentCode ?>',
              '<?= $r['period'] ?>',
              <?= $r['total_budget'] ?>,
              <?= $r['allocated'] ?>,
              <?= $r['spent'] ?>
            )">
            ✏️
          </button>

          <!-- Delete Button -->
          <button
            onclick="openDeleteModal(
              '<?= $departmentCode ?>',
              '<?= $r['period'] ?>'
            )"
            class="p-2 bg-red-500 hover:bg-red-600 text-white rounded">
            🗑️
          </button>

        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<!-- ================= DELETE MODAL (YOUR VERSION) ================= -->
<div id="deleteModal"
     class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50">
  <div id="deleteModalContent"
       class="bg-white rounded-lg shadow-lg w-96 p-6">
    <h2 class="text-lg font-bold mb-4">Are you sure?</h2>
    <p id="deleteMessage" class="mb-6 text-gray-600"></p>

    <div class="flex justify-end space-x-3">
      <button onclick="closeDeleteModal()"
        class="px-4 py-2 bg-gray-300 rounded">
        Cancel
      </button>
      <button onclick="confirmDelete()"
        class="px-4 py-2 bg-red-600 text-white rounded">
        Delete
      </button>
    </div>
  </div>
</div>

<!-- ================= EDIT MODAL ================= -->
<div id="editModal"
     class="fixed inset-0 hidden bg-black bg-opacity-50 flex items-center justify-center z-50">
  <div class="bg-white rounded-lg p-6 w-96">
    <h2 class="text-lg font-bold mb-4">Edit Budget</h2>

    <input type="hidden" id="editDept">
    <input type="hidden" id="editPeriod">

    <label class="block mb-2">Total</label>
    <input id="editTotal" class="w-full border p-2 mb-3">

    <label class="block mb-2">Allocated</label>
    <input id="editAllocated" class="w-full border p-2 mb-3">

    <label class="block mb-2">Spent</label>
    <input id="editSpent" class="w-full border p-2 mb-4">

    <div class="flex justify-end gap-2">
      <button onclick="closeEditModal()" class="px-4 py-2 bg-gray-300 rounded">
        Cancel
      </button>
      <button onclick="saveEdit()" class="px-4 py-2 bg-blue-600 text-white rounded">
        Save
      </button>
    </div>
  </div>
</div>

<script>
let deleteDept = '';
let deletePeriod = '';

function openDeleteModal(dept, period) {
  deleteDept = dept;
  deletePeriod = period;
  document.getElementById('deleteMessage').textContent =
    `Delete ${period} record? This cannot be undone.`;
  document.getElementById('deleteModal').classList.remove('hidden');
}

function closeDeleteModal() {
  document.getElementById('deleteModal').classList.add('hidden');
}

function confirmDelete() {
  fetch(`https://hr3.atierahotelandrestaurant.com/claims/claimsSummary.php?department_code=${deleteDept}&period=${deletePeriod}`, {
    method: 'DELETE'
  }).then(() => location.reload());
}

// ---------- EDIT ----------
function openEditModal(dept, period, total, allocated, spent) {
  document.getElementById('editDept').value = dept;
  document.getElementById('editPeriod').value = period;
  document.getElementById('editTotal').value = total;
  document.getElementById('editAllocated').value = allocated;
  document.getElementById('editSpent').value = spent;
  document.getElementById('editModal').classList.remove('hidden');
}

function closeEditModal() {
  document.getElementById('editModal').classList.add('hidden');
}

function saveEdit() {
  fetch('https://hr3.atierahotelandrestaurant.com/claims/claimsSummary.php', {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      department_code: document.getElementById('editDept').value,
      period: document.getElementById('editPeriod').value,
      total_budget: document.getElementById('editTotal').value,
      allocated: document.getElementById('editAllocated').value,
      spent: document.getElementById('editSpent').value
    })
  }).then(() => location.reload());
}
</script>

</body>
</html>
