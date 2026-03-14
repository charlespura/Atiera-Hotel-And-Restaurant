
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>


<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Shift and Schedule | Add Shift</title>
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
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Shift and Schedule | Add Shift</h2>


          <!-- ito yung profile ng may login wag kalimutan lagyan ng session yung profile.php para madetect nya if may login or wala -->
<?php 
include '../profile.php'; 
?>

        </div>


     <?php 
include 'shiftnavbar.php';
?>

<div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">
    <h2 class="text-2xl font-bold mb-6">Manage Shifts</h2>

<?php
include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn;

// --- HANDLE ADD/EDIT/DELETE ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ADD SHIFT
    if (isset($_POST['action']) && $_POST['action'] === 'add') {
        $shift_id      = bin2hex(random_bytes(16));
        $shift_code    = $_POST['shift_code'] ?? '';
        $name          = $_POST['name'] ?? '';
        $start_time    = $_POST['start_time'] ?? '';
        $end_time      = $_POST['end_time'] ?? '';
        $break_minutes = $_POST['break_minutes'] ?? 0;
        $is_overnight  = isset($_POST['is_overnight']) ? 1 : 0;

        if ($shift_code && $name && $start_time && $end_time) {
            $stmt = $shiftConn->prepare("INSERT INTO shifts 
                (shift_id, shift_code, name, start_time, end_time, break_minutes, is_overnight) 
                VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssssi", $shift_id, $shift_code, $name, $start_time, $end_time, $break_minutes, $is_overnight);
            if ($stmt->execute()) {
                echo '<div class="bg-green-100 text-green-700 p-3 mb-4 rounded">Shift added successfully!</div>';
            } else {
                echo '<div class="bg-red-100 text-red-700 p-3 mb-4 rounded"> Error: ' . htmlspecialchars($stmt->error) . '</div>';
            }
        } else {
            echo '<div class="bg-red-100 text-red-700 p-3 mb-4 rounded"> Please fill in all required fields.</div>';
        }
    }

    // EDIT SHIFT
    if (isset($_POST['action']) && $_POST['action'] === 'edit') {
        $shift_id      = $_POST['shift_id'] ?? '';
        $shift_code    = $_POST['shift_code'] ?? '';
        $name          = $_POST['name'] ?? '';
        $start_time    = $_POST['start_time'] ?? '';
        $end_time      = $_POST['end_time'] ?? '';
        $break_minutes = $_POST['break_minutes'] ?? 0;
        $is_overnight  = isset($_POST['is_overnight']) ? 1 : 0;

        if ($shift_id && $shift_code && $name && $start_time && $end_time) {
            $stmt = $shiftConn->prepare("UPDATE shifts SET shift_code=?, name=?, start_time=?, end_time=?, break_minutes=?, is_overnight=? WHERE shift_id=?");
            $stmt->bind_param("ssssiis", $shift_code, $name, $start_time, $end_time, $break_minutes, $is_overnight, $shift_id);
            if ($stmt->execute()) {
                echo '<div class="bg-green-100 text-green-700 p-3 mb-4 rounded">Shift updated successfully!</div>';
            } else {
                echo '<div class="bg-red-100 text-red-700 p-3 mb-4 rounded"> Error: ' . htmlspecialchars($stmt->error) . '</div>';
            }
        }
    }

// DELETE SHIFT
if (isset($_POST['action']) && $_POST['action'] === 'delete') {

    $shift_id = $_POST['shift_id'] ?? '';

    if ($shift_id) {

        // 1. Check if shift is used in employee_schedules
        $checkStmt = $shiftConn->prepare(
            "SELECT COUNT(*) FROM employee_schedules WHERE shift_id = ?"
        );
        $checkStmt->bind_param("s", $shift_id);
        $checkStmt->execute();
        $checkStmt->bind_result($count);
        $checkStmt->fetch();
        $checkStmt->close();

        // 2. If shift is in use, block deletion
        if ($count > 0) {
            echo '<div class="bg-yellow-100 text-yellow-700 p-3 mb-4 rounded">
                    Cannot delete shift. This shift is already assigned to employees.
                  </div>';
        } else {

            // 3. Safe to delete
            $stmt = $shiftConn->prepare("DELETE FROM shifts WHERE shift_id = ?");
            $stmt->bind_param("s", $shift_id);

            if ($stmt->execute()) {
                echo '<div class="bg-green-100 text-green-700 p-3 mb-4 rounded">
                        Shift deleted successfully!
                      </div>';
            } else {
                echo '<div class="bg-red-100 text-red-700 p-3 mb-4 rounded">
                        Error: ' . htmlspecialchars($stmt->error) . '
                      </div>';
            }

            $stmt->close();
        }
    }
}
}
// FETCH ALL SHIFTS
$shifts = $shiftConn->query("SELECT * FROM shifts ORDER BY start_time");
?>

<!-- ADD SHIFT FORM -->
<form method="post" class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-10">
    <input type="hidden" name="action" value="add">
    <div>
        <label class="block mb-1 font-medium">Shift Code <span class="text-red-500">*</span></label>
        <input type="text" name="shift_code" required class="border rounded w-full p-2">
    </div>
    <div>
        <label class="block mb-1 font-medium">Shift Name <span class="text-red-500">*</span></label>
        <input type="text" name="name" required class="border rounded w-full p-2">
    </div>
    <div>
        <label class="block mb-1 font-medium">Start Time <span class="text-red-500">*</span></label>
        <input type="time" name="start_time" required class="border rounded w-full p-2">
    </div>
    <div>
        <label class="block mb-1 font-medium">End Time <span class="text-red-500">*</span></label>
        <input type="time" name="end_time" required class="border rounded w-full p-2">
    </div>
    <div>
        <label class="block mb-1 font-medium">Break Minutes</label>
        <input type="number" name="break_minutes" value="0" min="0" class="border rounded w-full p-2">
    </div>
    <div class="flex items-center">
        <input type="checkbox" name="is_overnight" value="1" class="mr-2">
        <label class="font-medium">Overnight Shift</label>
    </div>
    <div class="md:col-span-2 flex justify-end">
        <button type="submit" class="bg-gray-800 hover:bg-gray-900 text-white hover:text-yellow-500 px-4 py-2 rounded w-full sm:w-auto">➕ Add Shift</button>
    </div>
</form>


<div class="relative -mx-4 sm:-mx-0">

    <!-- SHIFT TABLE -->
    <h2 class="text-2xl font-bold mb-4">All Shifts</h2>

    <div class="overflow-x-auto overflow-y-hidden">
        <table id="shiftsTable"
               class="min-w-[950px] w-full bg-white border rounded shadow whitespace-nowrap">
            <thead class="bg-gray-100 text-sm">
                <tr>
                    <th class="py-2 px-3 border text-left">Code</th>
                    <th class="py-2 px-3 border text-left">Name</th>
                    <th class="py-2 px-3 border text-left">Start</th>
                    <th class="py-2 px-3 border text-left">End</th>
                    <th class="py-2 px-3 border text-left">Break</th>
                    <th class="py-2 px-3 border text-left">Overnight</th>
                    <th class="py-2 px-3 border text-left">Actions</th>
                </tr>
            </thead>

            <tbody>
                <?php while($s = $shifts->fetch_assoc()): ?>
                    <tr class="hover:bg-gray-50 text-sm">
                        <td class="py-2 px-3 border"><?= htmlspecialchars($s['shift_code']) ?></td>
                        <td class="py-2 px-3 border"><?= htmlspecialchars($s['name']) ?></td>
                        <td class="py-2 px-3 border"><?= $s['start_time'] ?></td>
                        <td class="py-2 px-3 border"><?= $s['end_time'] ?></td>

                        <td class="py-2 px-3 border">
                            <?= $s['break_minutes'] ?> min
                        </td>

                        <td class="py-2 px-3 border">
                            <?= $s['is_overnight'] ? 'Yes' : 'No' ?>
                        </td>

                        <td class="py-2 px-3 border">
                            <div class="flex items-center justify-center gap-2">
                                <!-- Edit -->
                                <button type="button"
                                    onclick="openEditModal(
                                      '<?= $s['shift_id'] ?>',
                                      '<?= htmlspecialchars($s['shift_code'],ENT_QUOTES) ?>',
                                      '<?= htmlspecialchars($s['name'],ENT_QUOTES) ?>',
                                      '<?= $s['start_time'] ?>',
                                      '<?= $s['end_time'] ?>',
                                      '<?= $s['break_minutes'] ?>',
                                      '<?= $s['is_overnight'] ?>'
                                    )"
                                    class="p-2 bg-gray-800 hover:bg-gray-900 text-white rounded">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4"
                                         fill="none" viewBox="0 0 24 24"
                                         stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                              d="M16.862 4.487l1.651 1.65a1.5 1.5 0 010 2.121l-8.486 8.486-3.182.53.53-3.182 
                                                 8.486-8.486a1.5 1.5 0 012.121 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                              d="M19 13v6a2 2 0 01-2 2H7a2 2 0 01-2-2V7a2 2 0 012-2h6" />
                                    </svg>
                                </button>

                                <!-- Delete -->
                                <button type="button"
                                    onclick="openDeleteModal(
                                      '<?= $s['shift_id'] ?>',
                                      '<?= htmlspecialchars($s['name'],ENT_QUOTES) ?>'
                                    )"
                                    class="p-2 bg-red-500 hover:bg-red-600 text-white rounded">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4"
                                         fill="none" viewBox="0 0 24 24"
                                         stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                              d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 
                                                 01-1.995-1.858L5 7m5-4h4" />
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

<!-- jQuery + DataTables -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<script>
$(document).ready(function () {
    $('#shiftsTable').DataTable({
        "pageLength": 10,
        "lengthMenu": [5, 10, 25, 50, 100],
        "ordering": true,
        "searching": true,
        "language": {
            "search": "🔍 Search:",
            "lengthMenu": "Show _MENU_ entries",
            "info": "Showing _START_ to _END_ of _TOTAL_ shifts",
            "paginate": {
                "first": "First",
                "last": "Last",
                "next": "Next",
                "previous": "Prev"
            }
        },
        // Disable sorting on the Actions column
        "columnDefs": [
            { "orderable": false, "targets": 6 }
        ]
    });
});
</script>



<!-- EDIT MODAL -->
<div id="editModal" class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50 transition-opacity duration-300">
  <div class="bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-lg font-bold mb-4">Edit Shift</h2>
    <form id="editShiftForm" method="POST">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="shift_id" id="editShiftId">
        <div class="mb-2">
            <label class="font-medium">Shift Code</label>
            <input type="text" name="shift_code" id="editShiftCode" class="border rounded w-full p-2" required>
        </div>
        <div class="mb-2">
            <label class="font-medium">Shift Name</label>
            <input type="text" name="name" id="editShiftName" class="border rounded w-full p-2" required>
        </div>
        <div class="mb-2">
            <label class="font-medium">Start Time</label>
            <input type="time" name="start_time" id="editStartTime" class="border rounded w-full p-2" required>
        </div>
        <div class="mb-2">
            <label class="font-medium">End Time</label>
            <input type="time" name="end_time" id="editEndTime" class="border rounded w-full p-2" required>
        </div>
        <div class="mb-2">
            <label class="font-medium">Break Minutes</label>
            <input type="number" name="break_minutes" id="editBreak" class="border rounded w-full p-2">
        </div>
        <div class="flex items-center mb-4">
            <input type="checkbox" name="is_overnight" id="editOvernight" class="mr-2">
            <label class="font-medium">Overnight Shift</label>
        </div>
        <div class="flex justify-end space-x-2">
            <button type="button" onclick="closeEditModal()" class="px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700">Cancel</button>
            <button type="submit" class="px-4 py-2 rounded bg-blue-600 hover:bg-blue-700 text-white">Save</button>
        </div>
    </form>
  </div>
</div>

<!-- DELETE MODAL -->
<div id="deleteModal" class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50 transition-opacity duration-300">
  <div class="bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-lg font-bold mb-4">Are you Sure?</h2>
    <p id="deleteMessage" class="mb-6 text-gray-600"></p>
    <form method="POST">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="shift_id" id="deleteShiftId">
        <div class="flex justify-end space-x-3">
            <button type="button" onclick="closeDeleteModal()" class="px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700">No, Cancel</button>
            <button type="submit" class="px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">Yes, Delete</button>
        </div>
    </form>
  </div>
</div>

<script>
function openEditModal(id, code, name, start, end, breakMinutes, overnight){
    document.getElementById('editShiftId').value = id;
    document.getElementById('editShiftCode').value = code;
    document.getElementById('editShiftName').value = name;
    document.getElementById('editStartTime').value = start;
    document.getElementById('editEndTime').value = end;
    document.getElementById('editBreak').value = breakMinutes;
    document.getElementById('editOvernight').checked = overnight==1;
    const modal = document.getElementById('editModal');
    modal.classList.remove('hidden');
    setTimeout(()=>{ modal.children[0].classList.add('scale-100','opacity-100'); },50);
}

function closeEditModal(){
    const modal = document.getElementById('editModal');
    modal.children[0].classList.remove('scale-100','opacity-100');
    setTimeout(()=> modal.classList.add('hidden'),300);
}

function openDeleteModal(id, name){
    document.getElementById('deleteMessage').innerText = `Shift "${name}" will be permanently deleted. Are you sure?`;
    document.getElementById('deleteShiftId').value = id;
    const modal = document.getElementById('deleteModal');
    modal.classList.remove('hidden');
    setTimeout(()=>{ modal.children[0].classList.add('scale-100','opacity-100'); },50);
}

function closeDeleteModal(){
    const modal = document.getElementById('deleteModal');
    modal.children[0].classList.remove('scale-100','opacity-100');
    setTimeout(()=> modal.classList.add('hidden'),300);
}
</script>


</body>
</html>
