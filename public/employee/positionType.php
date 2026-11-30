<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

// --- Add Position ---
if(isset($_POST['add_position'])){
    $code = $_POST['code'];
    $title = $_POST['title'];
    $grade = $_POST['grade'];
    $hours = $_POST['default_hours_per_week'];

    // Generate UUID for position_id
    $position_id = uniqid('', true);

    $stmt = $empConn->prepare("INSERT INTO positions (position_id, code, title, grade, default_hours_per_week, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param("ssssd", $position_id, $code, $title, $grade, $hours);
    $stmt->execute();
    $stmt->close();

    header("Location: positionType.php");
    exit;
}

// --- Edit Position ---
if(isset($_POST['edit_position'])){
    $id = $_POST['id'];
    $code = $_POST['code'];
    $title = $_POST['title'];
    $grade = $_POST['grade'];
    $hours = $_POST['default_hours_per_week'];

    $stmt = $empConn->prepare("UPDATE positions SET code=?, title=?, grade=?, default_hours_per_week=? WHERE position_id=?");
    $stmt->bind_param("sssds", $code, $title, $grade, $hours, $id);
    $stmt->execute();
    $stmt->close();

    header("Location: positionType.php");
    exit;
}

// --- Delete Position ---
// A POST with the form token (app/Support/csrf_guard.php): a link can no longer delete.
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])){
    $id = $_POST['delete'];
    $stmt = $empConn->prepare("DELETE FROM positions WHERE position_id=?");
    $stmt->bind_param("s", $id);
    $stmt->execute();
    $stmt->close();

    header("Location: positionType.php");
    exit;
}
?>

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Employee | Position Types'); ?>
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<script>
document.addEventListener("DOMContentLoaded", function () {
    lucide.createIcons();
});

// Open Edit Modal
function editPosition(id, code, title, grade, hours){
    document.getElementById('edit_id').value = id;
    document.getElementById('edit_code').value = code;
    document.getElementById('edit_title').value = title;
    document.getElementById('edit_grade').value = grade;
    document.getElementById('edit_hours').value = hours;
    document.getElementById('editModal').classList.remove('hidden');
}

// Close any modal
function closeModal(modalId){
    document.getElementById(modalId).classList.add('hidden');
}

// Delete Modal
let deleteId = null;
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
function closeDeleteModal(){
    const modalContent = document.getElementById('deleteModalContent');
    modalContent.classList.add('scale-95','opacity-0');
    modalContent.classList.remove('scale-100','opacity-100');
    document.getElementById('deleteModal').classList.add('hidden');
}
</script>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Position Types', 'employee'); ?>


            <div class="hr-card">
                <div class="flex justify-between items-center mb-6">
                    <h2 class="hr-card-title">Positions Types</h2>
                    <button onclick="document.getElementById('addModal').classList.remove('hidden')" class="ui-button ui-button-primary">Add Position</button>
                </div>

            <!-- Mobile Responsive Wrapper -->
<div class="ui-table-scroll">
    <table id="positionsTable" class="ui-table">
        <thead>
            <tr>
                <th>Code</th>
                <th>Title</th>
                <th>Grade</th>
                <th>Hours/Week</th>
                <th>Created At</th>
                <th class="text-center">Actions</th>
            </tr>
        </thead>

        <tbody>
            <?php
            $sql = "SELECT * FROM positions ORDER BY created_at DESC";
            $result = $empConn->query($sql);

            if($result->num_rows > 0){
                while($row = $result->fetch_assoc()){
                    $id = $row['position_id'];
                    $code = htmlspecialchars($row['code'] ?? '', ENT_QUOTES);
                    $title = htmlspecialchars($row['title'] ?? '', ENT_QUOTES);
                    $grade = htmlspecialchars($row['grade'] ?? '', ENT_QUOTES);
                    $hours = $row['default_hours_per_week'] ?? 40;

                    echo "<tr class='text-xs sm:text-sm'>";
                    echo "<td class='px-4 py-3 whitespace-nowrap'>{$code}</td>";
                    echo "<td class='px-4 py-3 whitespace-nowrap'>{$title}</td>";
                    echo "<td class='px-4 py-3 whitespace-nowrap'>{$grade}</td>";
                    echo "<td class='px-4 py-3 whitespace-nowrap'>{$hours}</td>";
                    echo "<td class='px-4 py-3 whitespace-nowrap'>{$row['created_at']}</td>";

                    echo "<td class='px-4 py-3 text-center whitespace-nowrap'>
                            <div class='ui-actions flex items-center justify-center space-x-2'>

                                <!-- Edit Button -->
                                <button
                                    onclick=\"editPosition('{$id}','{$code}','{$title}','{$grade}','{$hours}')\"
                                    class='ui-action ui-action-edit ui-action-icon p-2 bg-blue-500 hover:bg-blue-600 text-white rounded transition' data-ui-action='edit' aria-label='Edit position' title='Edit position' type='button'>
                                    <i data-lucide='pencil' aria-hidden='true'></i>
                                </button>

                                <!-- Delete Button -->
                                <button
                                    onclick=\"openDeleteModal('{$id}')\"
                                    class='ui-action ui-action-delete ui-action-icon p-2 bg-red-500 hover:bg-red-700 text-white rounded transition' data-ui-action='delete' aria-label='Delete position' title='Delete position' type='button'>
                                    <i data-lucide='trash-2' aria-hidden='true'></i>
                                </button>

                            </div>
                          </td>";

                    echo "</tr>";
                }
            }
            ?>
        </tbody>
    </table>
</div>

            </div>
        <?php hr_shell_close(); ?>
</div>

<!-- Add Modal -->
<div id="addModal" class="ui-modal fixed inset-0 bg-black/40 hidden flex items-center justify-center z-50" data-ui-modal aria-labelledby="addModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div class="ui-modal-panel bg-white rounded-lg shadow-lg p-6 w-full max-w-md mx-2">
    <h3 class="ui-modal-header text-lg font-semibold mb-4" id="addModalTitle">Add Position</h3>
    <form method="POST">
      <label for="addModal_code" class="hr-label">Code</label>
        <input type="text" name="code" placeholder="Code" class="hr-input mb-3" required id="addModal_code">
      <label for="addModal_title" class="hr-label">Position title</label>
        <input type="text" name="title" placeholder="Title" class="hr-input mb-3" required id="addModal_title">
      <label for="addModal_grade" class="hr-label">Grade</label>
        <input type="text" name="grade" placeholder="Grade" class="hr-input mb-3" id="addModal_grade">
      <label for="addModal_default_hours_per_week" class="hr-label">Hours per week</label>
        <input type="number" step="0.01" name="default_hours_per_week" placeholder="Hours per Week" class="hr-input mb-3" id="addModal_default_hours_per_week">
      <div class="ui-modal-footer flex justify-end space-x-2">
        <button type="button" onclick="closeModal('addModal')" class="ui-button ui-button-secondary px-4 py-2 bg-gray-300 rounded hover:bg-gray-400" data-ui-modal-close>Cancel</button>
        <button type="submit" name="add_position" class="ui-button ui-button-primary px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600">Add</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Modal -->
<div id="editModal" class="ui-modal fixed inset-0 bg-black/40 hidden flex items-center justify-center z-50" data-ui-modal aria-labelledby="editModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div class="ui-modal-panel bg-white rounded-lg shadow-lg p-6 w-full max-w-md mx-2">
    <h3 class="ui-modal-header text-lg font-semibold mb-4" id="editModalTitle">Edit Position</h3>
    <form method="POST">
      <input type="hidden" name="id" id="edit_id">
      <label for="edit_code" class="hr-label">Code</label>
        <input type="text" name="code" id="edit_code" placeholder="Code" class="hr-input mb-3" required>
      <label for="edit_title" class="hr-label">Position title</label>
        <input type="text" name="title" id="edit_title" placeholder="Title" class="hr-input mb-3" required>
      <label for="edit_grade" class="hr-label">Grade</label>
        <input type="text" name="grade" id="edit_grade" placeholder="Grade" class="hr-input mb-3">
      <label for="edit_hours" class="hr-label">Hours per week</label>
        <input type="number" step="0.01" name="default_hours_per_week" id="edit_hours" placeholder="Hours per Week" class="hr-input mb-3">
      <div class="ui-modal-footer flex justify-end space-x-2">
        <button type="button" onclick="closeModal('editModal')" class="ui-button ui-button-secondary px-4 py-2 bg-gray-300 rounded hover:bg-gray-400" data-ui-modal-close>Cancel</button>
        <button type="submit" name="edit_position" class="ui-button ui-button-primary px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- Delete Modal -->
<div id="deleteModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal aria-labelledby="deleteModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div id="deleteModalContent" class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="ui-modal-header text-lg font-bold mb-4" id="deleteModalTitle">Delete position?</h2>
    <p id="deleteMessage" class="mb-6 text-gray-600">
      The selected record will be permanently deleted. Are you sure you want to continue?
    </p>
    <div class="ui-modal-footer flex justify-end space-x-3">
      <button onclick="closeDeleteModal()" class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close type="button">Cancel</button>
      <a id="confirmDeleteBtn" href="#" data-hr-post class="ui-button ui-button-danger px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">Delete</a>
    </div>
  </div>
</div>

<script>
$(function () {
    $('#positionsTable').DataTable({
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50, 100],
        order: [[4, 'desc']],
        scrollX: true,
        autoWidth: false,
        columnDefs: [{ targets: 5, orderable: false, searchable: false }],
        language: {
            search: 'Search records:',
            searchPlaceholder: 'Search positions...',
            lengthMenu: 'Show _MENU_ entries',
            info: 'Showing _START_ to _END_ of _TOTAL_ positions',
            infoEmpty: 'No positions to display',
            emptyTable: 'No positions found.',
            zeroRecords: 'No matching positions found.',
            paginate: { previous: 'Prev', next: 'Next' }
        }
    });
});
</script>
</body>
</html>
