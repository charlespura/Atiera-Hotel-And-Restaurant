<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include __DIR__ . '/../dbconnection/dbEmployee.php';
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
if(isset($_GET['delete'])){
    $id = $_GET['delete'];
    $stmt = $empConn->prepare("DELETE FROM positions WHERE position_id=?");
    $stmt->bind_param("s", $id);
    $stmt->execute();
    $stmt->close();

    header("Location: positionType.php");
    exit;
}
?>

<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Employee | Position Types</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
<script src="https://unpkg.com/lucide@latest"></script>
<link rel="icon" type="image/png" href="../picture/logo2.png" />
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
    setTimeout(() => {
        document.getElementById('deleteModal').classList.add('hidden');
    }, 200);
}
</script>
</head>
<body class="h-screen overflow-hidden bg-gray-100">

<div class="flex h-full">
    <?php include '../sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
        <main class="p-6 space-y-4">
            <div class="flex items-center justify-between border-b">         
        <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Position Types</h2>
                <?php include '../profile.php'; ?>
            </div>

            <?php include 'employeeNavbar.php'; ?>

            <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">
                <div class="flex justify-between items-center mb-6">
                    <h2 class="text-2xl font-semibold">Positions Types</h2>
                    <button onclick="document.getElementById('addModal').classList.remove('hidden')" class="bg-blue-500 text-white px-4 py-2 rounded hover:bg-blue-600">Add Position</button>
                </div>

            <!-- Mobile Responsive Wrapper -->
<div class="overflow-x-auto w-full">
    <table class="min-w-full divide-y divide-gray-200">
        <thead class="bg-gray-50">
            <tr>
                <th class="px-4 py-2 text-left text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Code</th>
                <th class="px-4 py-2 text-left text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Title</th>
                <th class="px-4 py-2 text-left text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Grade</th>
                <th class="px-4 py-2 text-left text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Hours/Week</th>
                <th class="px-4 py-2 text-left text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Created At</th>
                <th class="px-4 py-2 text-center text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Actions</th>
            </tr>
        </thead>

        <tbody class="bg-white divide-y divide-gray-200">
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
                            <div class='flex items-center justify-center space-x-2'>

                                <!-- Edit Button -->
                                <button 
                                    onclick=\"editPosition('{$id}','{$code}','{$title}','{$grade}','{$hours}')\" 
                                    class='p-2 bg-blue-500 hover:bg-blue-600 text-white rounded transition'>
                                    <svg xmlns='http://www.w3.org/2000/svg' class='h-4 w-4 sm:h-5 sm:w-5' fill='none' viewBox='0 0 24 24' stroke='currentColor' stroke-width='2'>
                                        <path stroke-linecap='round' stroke-linejoin='round' d='M16.862 4.487l1.651 1.65a1.5 1.5 0 010 2.121l-8.486 8.486-3.182.53.53-3.182 8.486-8.486a1.5 1.5 0 012.121 0z' />
                                        <path stroke-linecap='round' stroke-linejoin='round' d='M19 13v6a2 2 0 01-2 2H7a2 2 0 01-2-2V7a2 2 0 012-2h6' />
                                    </svg>
                                </button>

                                <!-- Delete Button -->
                                <button 
                                    onclick=\"openDeleteModal('{$id}')\" 
                                    class='p-2 bg-red-500 hover:bg-red-700 text-white rounded transition'>
                                    <svg xmlns='http://www.w3.org/2000/svg' class='h-4 w-4 sm:h-5 sm:w-5' fill='none' viewBox='0 0 24 24' stroke='currentColor' stroke-width='2'>
                                        <path stroke-linecap='round' stroke-linejoin='round' d='M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5-4h4m-4 0a1 1 0 00-1 1v1h6V4a1 1 0 00-1-1m-4 0h4' />
                                    </svg>
                                </button>

                            </div>
                          </td>";

                    echo "</tr>";
                }
            } else {
                echo "<tr><td colspan='6' class='px-6 py-4 text-center text-sm'>No positions found.</td></tr>";
            }
            ?>
        </tbody>
    </table>
</div>

            </div>
        </main>
    </div>
</div>

<!-- Add Modal -->
<div id="addModal" class="fixed inset-0 bg-black bg-opacity-40 hidden flex items-center justify-center z-50">
  <div class="bg-white rounded-lg shadow-lg p-6 w-full max-w-md mx-2">
    <h3 class="text-lg font-semibold mb-4">Add Position</h3>
    <form method="POST">
      <input type="text" name="code" placeholder="Code" class="w-full mb-3 p-2 border rounded" required>
      <input type="text" name="title" placeholder="Title" class="w-full mb-3 p-2 border rounded" required>
      <input type="text" name="grade" placeholder="Grade" class="w-full mb-3 p-2 border rounded">
      <input type="number" step="0.01" name="default_hours_per_week" placeholder="Hours per Week" class="w-full mb-3 p-2 border rounded">
      <div class="flex justify-end space-x-2">
        <button type="button" onclick="closeModal('addModal')" class="px-4 py-2 bg-gray-300 rounded hover:bg-gray-400">Cancel</button>
        <button type="submit" name="add_position" class="px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600">Add</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Modal -->
<div id="editModal" class="fixed inset-0 bg-black bg-opacity-40 hidden flex items-center justify-center z-50">
  <div class="bg-white rounded-lg shadow-lg p-6 w-full max-w-md mx-2">
    <h3 class="text-lg font-semibold mb-4">Edit Position</h3>
    <form method="POST">
      <input type="hidden" name="id" id="edit_id">
      <input type="text" name="code" id="edit_code" placeholder="Code" class="w-full mb-3 p-2 border rounded" required>
      <input type="text" name="title" id="edit_title" placeholder="Title" class="w-full mb-3 p-2 border rounded" required>
      <input type="text" name="grade" id="edit_grade" placeholder="Grade" class="w-full mb-3 p-2 border rounded">
      <input type="number" step="0.01" name="default_hours_per_week" id="edit_hours" placeholder="Hours per Week" class="w-full mb-3 p-2 border rounded">
      <div class="flex justify-end space-x-2">
        <button type="button" onclick="closeModal('editModal')" class="px-4 py-2 bg-gray-300 rounded hover:bg-gray-400">Cancel</button>
        <button type="submit" name="edit_position" class="px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- Delete Modal -->
<div id="deleteModal" class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50 transition-opacity duration-300">
  <div id="deleteModalContent" class="bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-lg font-bold mb-4">Are you Sure?</h2>
    <p id="deleteMessage" class="mb-6 text-gray-600">
      The selected record will be permanently deleted. Are you sure you want to continue?
    </p>
    <div class="flex justify-end space-x-3">
      <button onclick="closeDeleteModal()" class="px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700">No, Cancel</button>
      <a id="confirmDeleteBtn" href="#" class="px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">Yes, Delete</a>
    </div>
  </div>
</div>

</body>
</html>
