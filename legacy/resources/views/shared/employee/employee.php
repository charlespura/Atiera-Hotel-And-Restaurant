<?php
/**
 * shared/employee/employee.php, drawn by app/Http/Controllers/Shared/Employee/EmployeeController.php.
 *
 * Values from the controller: $departmentFilter, $departmentOptions, $employees, $message, $messageType, $positionFilter, $positionOptions, $searchName.
 */
?>

<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Employee | View Employees'); ?>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Employee', 'employee'); ?>



      <div class="hr-card page-panel">

        <?php /* The list and the message come from the controller. */ ?>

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
                           value="<?php echo htmlspecialchars($searchName, ENT_QUOTES); ?>"
                           class="hr-input border rounded" placeholder="Enter name...">
                </div>
                <div>
                    <label class="hr-label text-sm">Department</label>
                    <select name="department_id" class="hr-input border rounded">
                        <option value="">-- All Departments --</option>
                        <?php
                foreach ($departmentOptions as $d): ?>
                            <option value="<?php echo $d['department_id']; ?>"
                                <?php if ($departmentFilter == $d['department_id']) {
                                    echo 'selected';
                                } ?>>
                                <?php echo htmlspecialchars($d['name'] ?? ''); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="hr-label text-sm">Position</label>
                    <select name="position_id" class="hr-input border rounded">
                        <option value="">-- All Positions --</option>
                        <?php
                        foreach ($positionOptions as $p): ?>
                            <option value="<?php echo $p['position_id']; ?>"
                                <?php if ($positionFilter == $p['position_id']) {
                                    echo 'selected';
                                } ?>>
                                <?php echo htmlspecialchars($p['title'] ?? ''); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex items-end">
                    <button type="submit" class="ui-button ui-button-primary w-full sm:w-auto">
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
                    <?php if ($employees): ?>
                        <?php foreach ($employees as $row): ?>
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
                                        <a href="view-personal-details.php?id=<?php echo urlencode($row['employee_id']); ?>"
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
                        <?php endforeach; ?>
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

        <!-- Delete Confirmation Modal -->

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
                order: [[1, "asc"]],
                columnDefs: [
                    {
                        "orderable": false,
                        "targets": [0, 5] // Disable sorting on checkbox and action columns
                    }
                ],
                language: { zeroRecords: "No matching records found" },
                drawCallback: function(settings) {
                    // Update UI after each table redraw
                    setTimeout(updateSelectionUI, 50);

                    // Reattach event listeners to checkboxes
                    $('.rowCheckbox').off('click').on('click', function() {
                        updateSelectionUI();
                    });
                }
            });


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
                    window.HR3Csrf.post("delete-employee.php", { ids: ids.join(","), confirm: "yes" });
                }
            } else if (deleteEmployeeId) {
                window.HR3Csrf.post("delete-employee.php", { id: deleteEmployeeId, confirm: "yes" });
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
        <div id="deleteModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal aria-labelledby="deleteModalTitle" role="dialog" aria-modal="true" tabindex="-1">
            <div id="deleteModalContent" class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
                <h2 class="ui-modal-header text-lg font-bold mb-4" id="deleteModalTitle">Delete employee?</h2>
                <p id="deleteMessage" class="mb-6 text-gray-600">
                    The selected record will be permanently deleted. Are you sure you want to continue?
                </p>

                <div class="ui-modal-footer flex justify-end space-x-3">
                    <button onclick="closeDeleteModal()" class="ui-button ui-button-secondary" data-ui-modal-close type="button">
                        Cancel
                    </button>
                    <a id="confirmDeleteBtn" href="#" class="ui-button ui-button-danger">
                        Delete
                    </a>
                </div>
            </div>
        </div>
</div>
</body>
</html>
