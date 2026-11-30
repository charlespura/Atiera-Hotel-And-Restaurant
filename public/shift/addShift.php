<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once __DIR__ . '/../../app/Support/hr.php';

error_reporting(E_ALL);
?>


<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Shift and Schedule | Add Shift'); ?>
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and Schedule | Add Shift', 'shift'); ?>


<div class="hr-card">
    <h2 class="hr-card-title">Manage Shifts</h2>

<?php
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn;

// --- HANDLE ADD/EDIT/DELETE ---
// Shifts are company-wide: only HR (schedule.manage for all departments) changes them; managers see the list.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && hr_scope('schedule.manage') !== 'all') {
    echo '<div class="bg-red-100 text-red-700 p-3 mb-4 rounded">Only HR can change shifts.</div>';
    $_POST = [];
}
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

        // Times of a shift that already has a clock-in, or is on a past or approved-payroll date, never change: the
        // late, undertime and overtime of those days were worked out with them. Rename it, or switch it off and
        // create a new shift for the new times. (A shift used only on future days can still be changed.)
        $current = hr_one('SELECT start_time, end_time, break_minutes, is_overnight FROM shifts WHERE shift_id = ?', [$shift_id]);
        $timesChange = $current && (substr((string) $current['start_time'], 0, 5) !== substr((string) $start_time, 0, 5)
            || substr((string) $current['end_time'], 0, 5) !== substr((string) $end_time, 0, 5)
            || (int) $current['break_minutes'] !== (int) $break_minutes || (int) $current['is_overnight'] !== (int) $is_overnight);
        $usedInPast = $timesChange && hr_val("SELECT 1 FROM employee_schedules WHERE shift_id = ? AND work_date < CURDATE() LIMIT 1", [$shift_id]);
        if ($usedInPast) {
            echo '<div class="bg-yellow-100 text-yellow-700 p-3 mb-4 rounded">This shift was already worked, so its times cannot change (past late and overtime used them). '
                . 'Create a new shift with the new times and assign it from now on; switch this one off below.</div>';
        } elseif ($shift_id && $shift_code && $name && $start_time && $end_time) {
            $stmt = $shiftConn->prepare("UPDATE shifts SET shift_code=?, name=?, start_time=?, end_time=?, break_minutes=?, is_overnight=? WHERE shift_id=?");
            $stmt->bind_param("ssssiis", $shift_code, $name, $start_time, $end_time, $break_minutes, $is_overnight, $shift_id);
            if ($stmt->execute()) {
                echo '<div class="bg-green-100 text-green-700 p-3 mb-4 rounded">Shift updated successfully!</div>';
            } else {
                echo '<div class="bg-red-100 text-red-700 p-3 mb-4 rounded"> Error: ' . htmlspecialchars($stmt->error) . '</div>';
            }
        }
    }

// SWITCH A SHIFT ON / OFF (an inactive shift keeps its history but is not offered for new schedules)
if (isset($_POST['action']) && $_POST['action'] === 'toggle_active') {
    $changed = hr_exec('UPDATE shifts SET is_active = 1 - is_active WHERE shift_id = ?', [(string) ($_POST['shift_id'] ?? '')]);
    echo $changed ? '<div class="bg-green-100 text-green-700 p-3 mb-4 rounded">Shift switched ' . (hr_val('SELECT is_active FROM shifts WHERE shift_id = ?', [(string) $_POST['shift_id']]) ? 'on' : 'off') . '.</div>' : '';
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
        <label class="hr-label">Shift Code <span class="text-red-500">*</span></label>
        <input type="text" name="shift_code" required class="hr-input">
    </div>
    <div>
        <label class="hr-label">Shift Name <span class="text-red-500">*</span></label>
        <input type="text" name="name" required class="hr-input">
    </div>
    <div>
        <label class="hr-label">Start Time <span class="text-red-500">*</span></label>
        <input type="time" name="start_time" required class="hr-input">
    </div>
    <div>
        <label class="hr-label">End Time <span class="text-red-500">*</span></label>
        <input type="time" name="end_time" required class="hr-input">
    </div>
    <div>
        <label class="hr-label">Break Minutes</label>
        <input type="number" name="break_minutes" value="0" min="0" class="hr-input">
    </div>
    <div class="flex items-center">
        <input type="checkbox" name="is_overnight" value="1" class="mr-2">
        <label class="font-medium">Overnight Shift</label>
    </div>
    <div class="md:col-span-2 flex justify-end">
        <button type="submit" class="ui-button ui-button-primary w-full sm:w-auto">➕ Add Shift</button>
    </div>
</form>


<div class="relative -mx-4 sm:-mx-0">

    <!-- SHIFT TABLE -->
    <h2 class="hr-card-title">All Shifts</h2>

    <div class="ui-table-scroll">
        <table id="shiftsTable"
               class="ui-table min-w-[950px] whitespace-nowrap">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Name</th>
                    <th>Start</th>
                    <th>End</th>
                    <th>Break</th>
                    <th>Overnight</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>
                <?php while($s = $shifts->fetch_assoc()): ?>
                    <tr>
                        <td><?= htmlspecialchars($s['shift_code']) ?></td>
                        <td><?= htmlspecialchars($s['name']) ?></td>
                        <td><?= $s['start_time'] ?></td>
                        <td><?= $s['end_time'] ?></td>

                        <td>
                            <?= $s['break_minutes'] ?> min
                        </td>

                        <td>
                            <?= $s['is_overnight'] ? 'Yes' : 'No' ?><?= (int) ($s['is_active'] ?? 1) ? '' : ' · <span class="text-gray-500">off</span>' ?>
                        </td>

                        <td>
                            <div class="ui-actions flex items-center justify-center gap-2">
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
                                    class="ui-action-icon ui-action ui-action-edit" data-ui-action="edit" title="Edit shift" aria-label="Edit shift">
                                    <i data-lucide="pencil" aria-hidden="true"></i>
                                </button>

                                <!-- On / off: an inactive shift keeps its history but is not offered for new schedules -->
                                <form method="POST" class="inline">
                                    <input type="hidden" name="action" value="toggle_active">
                                    <input type="hidden" name="shift_id" value="<?= htmlspecialchars($s['shift_id']) ?>">
                                    <button type="submit" class="text-xs border rounded px-2 py-1" title="<?= (int) ($s['is_active'] ?? 1) ? 'Switch off' : 'Switch on' ?>"><?= (int) ($s['is_active'] ?? 1) ? 'Switch off' : 'Switch on' ?></button>
                                </form>

                                <!-- Delete -->
                                <button type="button"
                                    onclick="openDeleteModal(
                                      '<?= $s['shift_id'] ?>',
                                      '<?= htmlspecialchars($s['name'],ENT_QUOTES) ?>'
                                    )"
                                    class="ui-action-icon ui-action ui-action-delete" data-ui-action="delete" title="Delete shift" aria-label="Delete shift">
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
<div id="editModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="addShift-editModal-title">
  <div class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="ui-modal-title text-lg font-bold mb-4" id="addShift-editModal-title">Edit Shift</h2>
    <form id="editShiftForm" method="POST">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="shift_id" id="editShiftId">
        <div class="mb-2">
            <label class="font-medium">Shift Code</label>
            <input type="text" name="shift_code" id="editShiftCode" class="hr-input" required>
        </div>
        <div class="mb-2">
            <label class="font-medium">Shift Name</label>
            <input type="text" name="name" id="editShiftName" class="hr-input" required>
        </div>
        <div class="mb-2">
            <label class="font-medium">Start Time</label>
            <input type="time" name="start_time" id="editStartTime" class="hr-input" required>
        </div>
        <div class="mb-2">
            <label class="font-medium">End Time</label>
            <input type="time" name="end_time" id="editEndTime" class="hr-input" required>
        </div>
        <div class="mb-2">
            <label class="font-medium">Break Minutes</label>
            <input type="number" name="break_minutes" id="editBreak" class="hr-input">
        </div>
        <div class="flex items-center mb-4">
            <input type="checkbox" name="is_overnight" id="editOvernight" class="mr-2">
            <label class="font-medium">Overnight Shift</label>
        </div>
        <div class="ui-modal-footer flex justify-end space-x-2">
            <button type="button" onclick="closeEditModal()" class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close="" aria-label="Cancel">Cancel</button>
            <button type="submit" class="ui-button ui-button-primary px-4 py-2 rounded bg-blue-600 hover:bg-blue-700 text-white">Save</button>
        </div>
    </form>
  </div>
</div>

<!-- DELETE MODAL -->
<div id="deleteModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="addShift-deleteModal-title">
  <div class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="ui-modal-title text-lg font-bold mb-4" id="addShift-deleteModal-title">Are you Sure?</h2>
    <p id="deleteMessage" class="mb-6 text-gray-600"></p>
    <form method="POST">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="shift_id" id="deleteShiftId">
        <div class="ui-modal-footer flex justify-end space-x-3">
            <button type="button" onclick="closeDeleteModal()" class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close="" aria-label="No, Cancel">No, Cancel</button>
            <button type="submit" class="ui-button ui-button-danger px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">Yes, Delete</button>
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
    modal.classList.add('hidden');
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
    modal.classList.add('hidden');
}
</script>


<?php hr_shell_close(); ?>
</div>
</body>
</html>
