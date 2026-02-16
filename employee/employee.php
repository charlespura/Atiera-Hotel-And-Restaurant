<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once '../config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('Employee Management');

?>
  <script>
    function openFullscreen() {
      let elem = document.documentElement;
      if (elem.requestFullscreen) {
        elem.requestFullscreen();
      } else if (elem.mozRequestFullScreen) { // Firefox
        elem.mozRequestFullScreen();
      } else if (elem.webkitRequestFullscreen) { // Chrome, Safari, Opera
        elem.webkitRequestFullscreen();
      } else if (elem.msRequestFullscreen) { // IE/Edge
        elem.msRequestFullscreen();
      }
    }

    // Try to launch fullscreen as soon as page loads
    window.onload = openFullscreen;
  </script>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Employee | View Employees</title>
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
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Employee  </h2>

  <?php include '../profile.php'; ?>


        </div>




<!-- Second Header: Submodules -->
        
<?php 
include 'employeeNavbar.php'; ?>


        <!-- Page Body -->
        <p class="text-gray-600"></p>
      </main>


  <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto ">

  

<?php


// ==========================
// AUTH
// ==========================
if (!isset($_SESSION['user_id'])) {
    exit;
}

$roles      = $_SESSION['roles'] ?? 'Employee';
$employeeId = $_SESSION['employee_id'] ?? null;

// ==========================
// DB CONNECTION
// ==========================
include __DIR__ . '/../dbconnection/dbEmployee.php';

// ==========================
// PAGINATION
// ==========================
$limit = 20;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int) $_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

// ==========================
// GET MANAGER DEPARTMENT
// ==========================
$userDeptId = null;

if ($roles === 'Manager' && !empty($employeeId)) {
    $stmt = $conn->prepare(
        "SELECT department_id 
         FROM employees 
         WHERE employee_id = ? 
         LIMIT 1"
    );
    $stmt->bind_param("s", $employeeId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $userDeptId = $row['department_id'];
    }
    $stmt->close();
}

// ==========================
// BUILD CONDITIONS
// ==========================
$where  = [];
$params = [];
$types  = "";

// ---- ROLE-BASED ACCESS ----
if ($roles === 'Manager') {

    if (empty($userDeptId)) {
        // Manager without department sees NOTHING
        $where[] = "1=0";
    } else {
        $where[] = "e.department_id = ?";
        $params[] = $userDeptId;
        $types .= "s";
    }

}
// Admin → no restriction

// ---- SEARCH FILTERS ----
if (!empty($_GET['search_name'])) {
    $where[] = "(e.first_name LIKE ? OR e.last_name LIKE ? OR e.preferred_name LIKE ?)";
    $search = "%" . $_GET['search_name'] . "%";
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $types .= "sss";
}

// ---- DEPARTMENT FILTER (ADMIN ONLY) ----
if ($roles === 'Admin' && !empty($_GET['department_id'])) {
    $where[] = "e.department_id = ?";
    $params[] = $_GET['department_id'];
    $types .= "s";
}

// ---- POSITION FILTER ----
if (!empty($_GET['position_id'])) {
    $where[] = "e.position_id = ?";
    $params[] = $_GET['position_id'];
    $types .= "s";
}

// ==========================
// MAIN QUERY
// ==========================
$sql = "
    SELECT 
        e.employee_id,
        e.employee_code,
        e.first_name,
        e.last_name,
        d.name AS department,
        p.title AS position
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN positions p ON e.position_id = p.position_id
";

if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY e.first_name, e.last_name LIMIT ? OFFSET ?";

// LIMIT + OFFSET
$params_with_limit = $params;
$types_with_limit  = $types . "ii";
$params_with_limit[] = $limit;
$params_with_limit[] = $offset;

// ==========================
// EXECUTE MAIN QUERY
// ==========================
$stmt = $conn->prepare($sql);
$stmt->bind_param($types_with_limit, ...$params_with_limit);
$stmt->execute();
$result = $stmt->get_result();

// ==========================
// COUNT QUERY
// ==========================
$count_sql = "
    SELECT COUNT(*) AS total
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN positions p ON e.position_id = p.position_id
";

if ($where) {
    $count_sql .= " WHERE " . implode(" AND ", $where);
}

$count_stmt = $conn->prepare($count_sql);
if ($where) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_rows  = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_rows / $limit);

// ==========================
// PAGINATION URL
// ==========================
$query_params = $_GET;
unset($query_params['page']);
$base_url = '?' . http_build_query($query_params);
if ($base_url === '?') $base_url = '';

?>

<?php


// Get message from session or URL parameter
$message = '';
$messageType = '';

// Check for session messages (from delete operation)
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $messageType = $_SESSION['message_type'] ?? 'success';
    // Clear session messages
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

// Check for URL parameters (from direct redirects)
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'deleted') {
        $message = 'Employee(s) deleted successfully';
        $messageType = 'success';
    } elseif ($_GET['msg'] === 'error') {
        $message = 'Error deleting employee(s)';
        $messageType = 'error';
    } elseif ($_GET['msg'] === 'invalid') {
        $message = 'Invalid request - No employee selected';
        $messageType = 'error';
    }
}
?>

<!-- Rest of your HTML code -->
<!-- Add this message display section where you want the notifications to appear -->

<!-- Message Display -->
<?php if ($message): ?>
    <div class="mb-6 p-4 rounded-lg flex items-center space-x-2 
        <?= $messageType == 'success' ? 'bg-green-100 text-green-800 border border-green-200' : 'bg-red-100 text-red-800 border border-red-200' ?>">
        <i data-lucide="<?= $messageType == 'success' ? 'check-circle' : 'alert-circle' ?>" class="w-5 h-5"></i>
        <span><?= htmlspecialchars($message) ?></span>
        <button type="button" class="ml-auto" onclick="this.parentElement.remove()">
            <i data-lucide="x" class="w-4 h-4"></i>
        </button>
    </div>
<?php endif; ?>

<!-- Rest of your employee.php content -->

<!-- Search Form -->
<div class="bg-white shadow-md rounded-2xl p-6 w-full mx-auto mt-6 mb-6">
    <h2 class="text-xl font-bold mb-4">Search Employees</h2>
    <form method="get" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
        <div>
            <label class="block mb-1 text-sm font-medium">Employee Name</label>
            <input type="text" name="search_name" 
                   value="<?php echo htmlspecialchars($_GET['search_name'] ?? '', ENT_QUOTES); ?>" 
                   class="border rounded w-full p-2" placeholder="Enter name...">
        </div>
        <div>
            <label class="block mb-1 text-sm font-medium">Department</label>
            <select name="department_id" class="border rounded w-full p-2">
                <option value="">-- All Departments --</option>
                <?php
                $departments = $conn->query("SELECT department_id, name FROM departments ORDER BY name");
                while ($d = $departments->fetch_assoc()): ?>
                    <option value="<?php echo $d['department_id']; ?>" 
                        <?php if(($_GET['department_id'] ?? '') == $d['department_id']) echo 'selected'; ?>>
                        <?php echo htmlspecialchars($d['name'] ?? ''); ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div>
            <label class="block mb-1 text-sm font-medium">Position</label>
            <select name="position_id" class="border rounded w-full p-2">
                <option value="">-- All Positions --</option>
                <?php
                $positions = $conn->query("SELECT position_id, title FROM positions ORDER BY title");
                while ($p = $positions->fetch_assoc()): ?>
                    <option value="<?php echo $p['position_id']; ?>" 
                        <?php if(($_GET['position_id'] ?? '') == $p['position_id']) echo 'selected'; ?>>
                        <?php echo htmlspecialchars($p['title'] ?? ''); ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="flex items-end">
      <button type="submit" 
    class="bg-gray-800 hover:bg-gray-900 text-white hover:text-yellow-500 px-4 py-2 rounded w-full sm:w-auto">
    Search
</button>


        </div>
    </form>
</div>


<h2 class="text-xl font-bold mb-4 flex justify-between items-center">
  <span>
    Employee MasterList 
    <span id="recordCount" class="text-gray-600 font-normal ml-2"></span>
  </span>

</h2>



<div class="overflow-x-auto">
    <table class="table-auto w-full border border-gray-300 text-sm sm:text-base">
        <thead>
            <tr class="bg-gray-200">
                <th class="border px-4 py-2 text-center">
                    <input type="checkbox" id="selectAll" onclick="toggleSelectAll(this)">
                </th>
                <th class="border px-4 py-2">Code</th>
                <th class="border px-4 py-2">Name</th>
                <th class="border px-4 py-2">Department</th>
                <th class="border px-4 py-2">Position</th>
                <th class="border px-4 py-2">Action</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($result->num_rows > 0): ?>
                <?php while($row = $result->fetch_assoc()): ?>
                    <tr class="hover:bg-gray-100">
                        <td class="border px-4 py-2 text-center">
                            <input type="checkbox" class="rowCheckbox" value="<?php echo $row['employee_id']; ?>" onclick="toggleDeleteButton()">
                        </td>
                        <td class="border px-4 py-2"><?php echo htmlspecialchars($row['employee_code'] ?? ''); ?></td>
                        <td class="border px-4 py-2"><?php echo htmlspecialchars(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')); ?></td>
                        <td class="border px-4 py-2"><?php echo htmlspecialchars($row['department'] ?? ''); ?></td>
                        <td class="border px-4 py-2"><?php echo htmlspecialchars($row['position'] ?? ''); ?></td>
            <td class="border px-4 py-2 text-center">
  <div class="flex items-center justify-center space-x-2">
    <!-- Edit (Pencil-Square Icon) -->
    <a href="viewPersonalDetails.php?id=<?php echo urlencode($row['employee_id']); ?>" 
       class="p-2 bg-gray-800 hover:bg-gray-900 text-white rounded flex items-center justify-center">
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
    </a>

    <!-- Delete (Trash Icon) -->
    <a href="javascript:void(0);" 
       onclick="openDeleteModal('<?php echo $row['employee_id']; ?>')" 
       class="p-2 bg-red-500 hover:bg-red-700 text-white rounded flex items-center justify-center">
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
    </a>
  </div>
</td>

                    </tr>
                <?php endwhile; ?>
          <?php endif; ?>

        </tbody>
    </table>
</div>
<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<!-- DataTables CSS & JS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<script>
$(document).ready(function() {
    // Initialize DataTable on your table
    $('table').DataTable({
        "paging": true,        // Enable pagination
        "searching": false,     // Enable search
        "ordering": true,      // Enable column sorting
        "info": true,          // Show info text
        "autoWidth": false,    // Disable automatic column width
        "scrollX": true,       // Enable horizontal scroll if needed
        "order": [[1, "asc"]], // Default sorting on the 2nd column (Code)
        "columnDefs": [
            { "orderable": false, "targets": [0, 5] } // Disable sorting on checkbox & action columns
        ]
    });
});
</script>

    

</div>


<?php
$stmt->close();
$conn->close();
?>
</div>


<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="fixed inset-0 flex items-center justify-center bg-black bg-opacity-50 hidden z-50 transition-opacity duration-300">
  <div id="deleteModalContent" 
       class="bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-lg font-bold mb-4">Are you Sure?</h2>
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
  let deleteEmployeeId = null;
  let multipleDelete = false;

  // Show total record count on page load
  document.addEventListener("DOMContentLoaded", function() {
    updateRecordCount();
  });

  // Toggle all checkboxes
  function toggleSelectAll(source) {
    const checkboxes = document.querySelectorAll(".rowCheckbox");
    checkboxes.forEach(cb => cb.checked = source.checked);
    updateSelectionUI();
  }

  // Update delete button + count
  function toggleDeleteButton() {
    updateSelectionUI();
  }

  // Update record count & UI
  function updateSelectionUI() {
    const selected = document.querySelectorAll(".rowCheckbox:checked").length;
    const countSpan = document.getElementById("recordCount");
    const deleteBtn = document.getElementById("deleteSelectedBtn");
    const selectAll = document.getElementById("selectAll");
    const total = document.querySelectorAll(".rowCheckbox").length;

    if (selected > 0) {
      countSpan.textContent = `(${selected} Selected)`;
      deleteBtn.classList.remove("hidden");
    } else {
      countSpan.textContent = `(${total} Records)`;
      deleteBtn.classList.add("hidden");
    }

    // Keep select all checkbox in sync
    selectAll.checked = (selected === total && total > 0);
  }

  // Default record count
  function updateRecordCount() {
    const total = document.querySelectorAll(".rowCheckbox").length;
    document.getElementById("recordCount").textContent = `(${total} Records)`;
  }

  // Single delete modal
  function openDeleteModal(employeeId) {
    multipleDelete = false;
    deleteEmployeeId = employeeId;
    document.getElementById("deleteMessage").innerText = 
      "The selected record will be permanently deleted. Are you sure you want to continue?";
    showModal();
  }

  // Multiple delete modal
  function openDeleteModalSelected() {
    multipleDelete = true;
    document.getElementById("deleteMessage").innerText = 
      "The selected records will be permanently deleted. Are you sure you want to continue?";
    showModal();
  }

  // Show modal with animation
  function showModal() {
    const modal = document.getElementById("deleteModal");
    const modalContent = document.getElementById("deleteModalContent");
    modal.classList.remove("hidden");
    setTimeout(() => {
      modalContent.classList.remove("scale-95", "opacity-0");
      modalContent.classList.add("scale-100", "opacity-100");
    }, 50);
  }

  // Close modal
  function closeDeleteModal() {
    const modal = document.getElementById("deleteModal");
    const modalContent = document.getElementById("deleteModalContent");
    modalContent.classList.remove("scale-100", "opacity-100");
    modalContent.classList.add("scale-95", "opacity-0");
    setTimeout(() => {
      modal.classList.add("hidden");
    }, 200);
  }

  // Confirm delete
  document.getElementById("confirmDeleteBtn").addEventListener("click", function() {
    if (multipleDelete) {
      const ids = Array.from(document.querySelectorAll(".rowCheckbox:checked"))
                       .map(cb => cb.value);
      if (ids.length > 0) {
        window.location.href = "deleteEmployee.php?ids=" + ids.join(",") + "&confirm=yes";
      }
    } else if (deleteEmployeeId) {
      window.location.href = "deleteEmployee.php?id=" + deleteEmployeeId + "&confirm=yes";
    }
  });
</script>

</body>
</html>