<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);
require_once __DIR__ . '/../../config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('Employee Management');

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Employee | View Employees'); ?>
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
  <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Employee', 'employee'); ?>



      <div class="hr-card page-panel">

        <?php
        // ==========================
        // AUTH
        // ==========================
        if (!isset($_SESSION['user_id'])) {
            exit;
        }

        $accessScope = hr_view_scope('employee.view'); // from permissions: 'all', 'department' or 'own'
        $employeeId = $_SESSION['employee_id'] ?? null;

        // ==========================
        // DB CONNECTION
        // ==========================
        include __DIR__ . '/../../config/database/employee.php';

        // ==========================
        // GET MANAGER DEPARTMENT
        // ==========================
        $userDeptId = null;

        if ($accessScope === 'department' && !empty($employeeId)) {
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
        if ($accessScope === 'department') {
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
        if ($accessScope === 'all' && !empty($_GET['department_id'])) {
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

        $sql .= " ORDER BY e.first_name, e.last_name";

        // ==========================
        // EXECUTE MAIN QUERY
        // ==========================
        $stmt = $conn->prepare($sql);
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();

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

        <!-- Message Display -->
        <?php if ($message): ?>
            <div class="hr-alert flex items-center space-x-2 <?= $messageType == 'success' ? 'hr-alert-success' : 'hr-alert-danger' ?>">
                <i data-lucide="<?= $messageType == 'success' ? 'check-circle' : 'alert-circle' ?>" class="w-5 h-5"></i>
                <span><?= htmlspecialchars($message) ?></span>
                <button type="button" class="ml-auto" onclick="this.parentElement.remove()">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
        <?php endif; ?>

        <!-- Search Form -->
        <div class="filter-panel bg-white rounded-xl p-6 w-full mx-auto mb-6">
            <h2 class="hr-card-title">Search Employees</h2>
            <form method="get" class="employee-filter-fields grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
                <div>
                    <label class="hr-label text-sm">Employee Name</label>
                    <input type="text" name="search_name"
                           value="<?php echo htmlspecialchars($_GET['search_name'] ?? '', ENT_QUOTES); ?>"
                           class="hr-input border rounded" placeholder="Enter name...">
                </div>
                <div>
                    <label class="hr-label text-sm">Department</label>
                    <select name="department_id" class="hr-input border rounded">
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
                    <label class="hr-label text-sm">Position</label>
                    <select name="position_id" class="hr-input border rounded">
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
                    <button type="submit" class="ui-button ui-button-primary rounded w-full sm:w-auto">
                        Search
                    </button>
                </div>
            </form>
        </div>

        <div class="flex justify-between items-center mb-4">
            <h2 class="hr-card-title">
                Employee MasterList
                <span id="recordCount" class="text-gray-600 font-normal ml-2"></span>
            </h2>
            <!-- Delete Selected Button (hidden by default) -->
            <div id="deleteSelectedBtnContainer" class="hidden">
                <button onclick="openDeleteModalSelected()"
                        class="ui-action ui-action-delete rounded space-x-2" data-ui-action="delete" data-ui-action-variant="label" aria-label="Delete selected employees" title="Delete selected employees" type="button">
                    <i data-lucide="trash-2" aria-hidden="true"></i>
                    <span>Delete Selected (<span id="selectedCount">0</span>)</span>
                </button>
            </div>
        </div>

        <!-- Employee Table -->
        <div class="ui-table-scroll">
            <table id="employeeTable" class="ui-table border text-sm">
                <thead>
                    <tr>
                        <th class="border text-center w-12">
                            <input type="checkbox" id="selectAll" onclick="toggleSelectAll(this)">
                        </th>
                        <th class="border">Code</th>
                        <th class="border">Name</th>
                        <th class="border">Department</th>
                        <th class="border">Position</th>
                        <th class="border">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php while($row = $result->fetch_assoc()): ?>
                            <tr class="hover:bg-gray-100">
                                <td class="border text-center">
                                    <input type="checkbox" class="rowCheckbox" value="<?php echo htmlspecialchars($row['employee_id']); ?>">
                                </td>
                                <td class="border"><?php echo htmlspecialchars($row['employee_code'] ?? ''); ?></td>
                                <td class="border"><?php echo htmlspecialchars(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')); ?></td>
                                <td class="border"><?php echo htmlspecialchars($row['department'] ?? ''); ?></td>
                                <td class="border"><?php echo htmlspecialchars($row['position'] ?? ''); ?></td>
                                <td class="border text-center">
                                    <div class="ui-actions flex items-center justify-center space-x-2">
                                        <!-- Edit Button -->
                                        <a href="viewPersonalDetails.php?id=<?php echo urlencode($row['employee_id']); ?>"
                                           class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" aria-label="Edit employee" title="Edit employee">
                                            <i data-lucide="pencil" aria-hidden="true"></i>
                                        </a>

                                        <!-- Delete Button -->
                                        <a href="javascript:void(0);"
                                           onclick="openDeleteModal('<?php echo htmlspecialchars($row['employee_id']); ?>')"
                                           class="ui-action ui-action-delete ui-action-icon rounded" data-ui-action="delete" aria-label="Delete employee" title="Delete employee">
                                            <i data-lucide="trash-2" aria-hidden="true"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <!-- <tr>
                            <td colspan="6" class="border text-center">
                                No employees found
                            </td>
                        </tr> -->
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php
        $stmt->close();
        $conn->close();
        ?>

        <!-- Delete Confirmation Modal -->
        <div id="deleteModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal aria-labelledby="deleteModalTitle" role="dialog" aria-modal="true" tabindex="-1">
            <div id="deleteModalContent" class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
                <h2 class="ui-modal-header text-lg font-bold mb-4" id="deleteModalTitle">Delete employee?</h2>
                <p id="deleteMessage" class="mb-6 text-gray-600">
                    The selected record will be permanently deleted. Are you sure you want to continue?
                </p>

                <div class="ui-modal-footer flex justify-end space-x-3">
                    <button onclick="closeDeleteModal()" class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close type="button">
                        Cancel
                    </button>
                    <a id="confirmDeleteBtn" href="#" class="ui-button ui-button-danger px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">
                        Delete
                    </a>
                </div>
            </div>
        </div>

        <!-- JavaScript -->
        <script>
        // Global variables
        let deleteEmployeeId = null;
        let multipleDelete = false;

        $(document).ready(function() {
            // Destroy any existing DataTable instance first
            if ($.fn.DataTable.isDataTable('#employeeTable')) {
                $('#employeeTable').DataTable().destroy();
            }

            // Initialize DataTable
            $('#employeeTable').DataTable({
                "order": [[1, "asc"]], // Sort by Code column by default
                "pageLength": 10,
                "lengthMenu": [[10, 20, 25, 50, -1], [10, 20, 25, 50, "All"]],
                "columnDefs": [
                    {
                        "orderable": false,
                        "targets": [0, 5] // Disable sorting on checkbox and action columns
                    }
                ],
                "autoWidth": false,
                "scrollX": true,
                "language": {
                    "search": "Search records:",
                    "lengthMenu": "Show _MENU_ entries",
                    "info": "Showing _START_ to _END_ of _TOTAL_ entries",
                    "infoEmpty": "Showing 0 to 0 of 0 entries",
                    "infoFiltered": "(filtered from _MAX_ total entries)",
                    "zeroRecords": "No matching records found"
                },
                "drawCallback": function(settings) {
                    // Update UI after each table redraw
                    setTimeout(updateSelectionUI, 50);

                    // Reattach event listeners to checkboxes
                    $('.rowCheckbox').off('click').on('click', function() {
                        updateSelectionUI();
                    });
                }
            });

            // Style DataTable controls
            $('.paginate_button').addClass('px-3 py-1 border rounded hover:bg-gray-100 text-sm');
            // The current page is styled by the shared theme (components.css); a fixed white text
            // color here made the page number invisible once the theme lightened the background.

            // Initial UI update
            setTimeout(updateSelectionUI, 200);
        });

        // Toggle all checkboxes
        function toggleSelectAll(source) {
            const checkboxes = document.querySelectorAll(".rowCheckbox");
            checkboxes.forEach(cb => cb.checked = source.checked);
            updateSelectionUI();
        }

        // Update selection UI (record count and delete button)
        function updateSelectionUI() {
            const checkboxes = document.querySelectorAll(".rowCheckbox");
            const selected = Array.from(checkboxes).filter(cb => cb.checked).length;
            const total = checkboxes.length;

            // Update record count span
            const recordCountSpan = document.getElementById("recordCount");
            if (recordCountSpan) {
                if (selected > 0) {
                    recordCountSpan.textContent = `(${selected} Selected of ${total} Records)`;
                } else {
                    recordCountSpan.textContent = `(${total} Records)`;
                }
            }

            // Handle select all checkbox
            const selectAll = document.getElementById("selectAll");
            if (selectAll) {
                selectAll.checked = (selected === total && total > 0);
            }

            // Show/hide delete selected button
            const deleteBtnContainer = document.getElementById("deleteSelectedBtnContainer");
            const selectedCountSpan = document.getElementById("selectedCount");

            if (deleteBtnContainer && selectedCountSpan) {
                if (selected > 0) {
                    deleteBtnContainer.classList.remove("hidden");
                    selectedCountSpan.textContent = selected;
                } else {
                    deleteBtnContainer.classList.add("hidden");
                }
            }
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
            modal.classList.add("hidden");
        }

        // Confirm delete
        document.getElementById("confirmDeleteBtn")?.addEventListener("click", function(e) {
            e.preventDefault();
            if (multipleDelete) {
                const ids = Array.from(document.querySelectorAll(".rowCheckbox:checked"))
                               .map(cb => cb.value);
                if (ids.length > 0) {
                    window.HR3Csrf.post("deleteEmployee.php", { ids: ids.join(","), confirm: "yes" });
                }
            } else if (deleteEmployeeId) {
                window.HR3Csrf.post("deleteEmployee.php", { id: deleteEmployeeId, confirm: "yes" });
            }
        });

        // Initialize Lucide icons when page loads
        document.addEventListener("DOMContentLoaded", function() {
            if (typeof lucide !== 'undefined') {
                lucide.createIcons();
            }
            // Initial UI update
            setTimeout(updateSelectionUI, 200);
        });
        </script>

      </div>
<?php hr_shell_close(); ?>
</div>
</body>
</html>
