<?php
require_once __DIR__ . '/../../bootstrap/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
error_reporting(E_ALL);

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$employeeId = $_SESSION['employee_id'] ?? null;
$roles = $_SESSION['roles'] ?? 'Employee'; // Role of logged-in user

$message = '';
$messageType = '';

// ==========================
// DB Connections
// ==========================
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
$shiftConn = $conn;

// ==========================
// Leave balances are given by HR (leave.balance.manage), one per employee, leave type and YEAR
// (app/Support/hr3_leave.php). Approving leave is a separate permission.
// ==========================
require_once __DIR__ . '/../../app/Support/hr3_leave.php';
require_once __DIR__ . '/../../app/Support/form_token.php';
$balanceScope = hr_scope('leave.balance.manage');
$canManageBalance = in_array($balanceScope, ['department', 'all'], true);
$balanceYear = (int) date('Y');

// Start next leave year (credits) / close a leave year (carry-over and SIL cash conversion): HR for all departments.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['start_leave_year']) || isset($_POST['close_leave_year']))) {
    $year = (int) ($_POST['start_leave_year'] ?? $_POST['close_leave_year']);
    if (!hr3_form_token_valid() || $balanceScope !== 'all') {
        $message = 'Only HR (leave balances for all departments) can start or close a leave year.';
        $messageType = 'error';
    } elseif ($year < 2020 || $year > (int) date('Y') + 1) {
        $message = 'Choose a valid year.';
        $messageType = 'error';
    } else {
        try {
            if (isset($_POST['start_leave_year'])) {
                $made = hr3_leave_year_start($year);
                $message = "Leave year $year started: $made new balance(s) with the yearly credits.";
            } else {
                $closed = hr3_leave_year_close($year);
                $message = "Leave year $year closed: {$closed['closed']} balance(s), " . hr3_num($closed['carried']) . ' day(s) carried over to ' . ($year + 1)
                    . ', ' . hr3_num($closed['converted']) . ' unused SIL day(s) to be paid in cash in the next payroll.';
            }
            $messageType = 'success';
        } catch (Throwable $error) {
            $message = $error->getMessage();
            $messageType = 'error';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_balance']) && !$canManageBalance) {
    $message = 'Only HR can give leave balances.';
    $messageType = 'error';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_balance']) && $canManageBalance) {
    // Basic inputs (use null coalescing and ensure types)
    $emp_id = $_POST['employee_id'] ?? '';
    $leave_type_ids = $_POST['leave_type_id'] ?? [];
    if (!is_array($leave_type_ids)) {
        // single selection may come as a string
        $leave_type_ids = [$leave_type_ids];
    }
    // sanitize/normalize leave type ids to integers
    $leave_type_ids = array_map('intval', $leave_type_ids);

    $total_days = round(max(0, (float) ($_POST['total_days'] ?? 0)), 2);
    $balanceYear = (int) ($_POST['year'] ?? date('Y'));
    $targetEmployee = hr3_person((string) ($_POST['employee_id'] ?? ''));

    // Validate required fields
    if (empty($emp_id)) {
        $message = " Please select an employee before assigning leave balance.";
        $messageType = 'error';
    } elseif (!$targetEmployee || !hr_can('leave.balance.manage', $targetEmployee)) {
        $message = 'Choose an employee you manage balances for.';
        $messageType = 'error';
    } elseif ($balanceYear < (int) date('Y') - 1 || $balanceYear > (int) date('Y') + 1) {
        $message = 'Balances can be given for last year, this year or next year.';
        $messageType = 'error';
    } elseif (empty($leave_type_ids)) {
        $message = "Please select at least one leave type before assigning.";
        $messageType = 'error';
    } else {
        // Fetch employee gender for server-side validation
        $stmtEmp = $empConn->prepare("SELECT gender, first_name, last_name FROM employees WHERE employee_id = ? LIMIT 1");
        if ($stmtEmp) {
            $stmtEmp->bind_param('s', $emp_id);
            $stmtEmp->execute();
            $resEmp = $stmtEmp->get_result();
            $stmtEmp->close();

            if ($resEmp && $resEmp->num_rows > 0) {
                $empRow = $resEmp->fetch_assoc();
                $empGender = $empRow['gender'] ?? null;
            } else {
                $message = "Selected employee not found.";
                $messageType = 'error';
                $empGender = null;
            }
        } else {
            $message = "Unable to validate employee (DB error).";
            $messageType = 'error';
            $empGender = null;
        }

        // If employee exists, validate leave types against gender
        $validLeaveTypeIds = [];
        $skippedLeaveNames = [];

        if (empty($message)) {
            foreach ($leave_type_ids as $ltid) {
                // skip invalid ids
                if ($ltid <= 0) continue;

                $stmtLT = $shiftConn->prepare("SELECT leave_name, gender FROM leave_types WHERE leave_type_id = ? LIMIT 1");
                if (!$stmtLT) {
                    continue; // leave it; we'll try other ids
                }
                $stmtLT->bind_param('i', $ltid);
                $stmtLT->execute();
                $resLT = $stmtLT->get_result();
                $stmtLT->close();

                if (!$resLT || $resLT->num_rows === 0) {
                    // unknown leave type id — skip
                    $skippedLeaveNames[] = "ID {$ltid} (unknown)";
                    continue;
                }

                $ltRow = $resLT->fetch_assoc();
                $ltGender = $ltRow['gender'] ?? null;
                $ltName = $ltRow['leave_name'] ?? ("Leave #{$ltid}");

                // If leave type is gender-specific, ensure it matches employee gender
                // Treat null/empty employee gender as "unspecified" and disallow gender-specific leaves
                if ($ltGender !== 'Both' && (!isset($empGender) || strcasecmp(trim($ltGender), trim($empGender)) !== 0)) {
                    $skippedLeaveNames[] = $ltName;
                    continue; // skip this leave type
                }

                // passed validation — add to valid list
                $validLeaveTypeIds[] = $ltid;
            }

            // If no valid leave types after validation, set error
            if (empty($validLeaveTypeIds)) {
                if (!empty($skippedLeaveNames)) {
                    $message = "No leave types could be assigned. Skipped due to gender mismatch or invalid types: " . implode(', ', $skippedLeaveNames);
                } else {
                    $message = " No valid leave types selected.";
                }
                $messageType = 'error';
            } else {
                // Process only valid leave types — insert or update balances
                $processed = [];
                foreach ($validLeaveTypeIds as $leave_type_id) {
                    // Check if balance exists
                    $stmt = $shiftConn->prepare("SELECT * FROM employee_leave_balance WHERE employee_id=? AND leave_type_id=? AND year=?");
                    if (!$stmt) {
                        continue; // skip on prepare error
                    }
                    $stmt->bind_param("sii", $emp_id, $leave_type_id, $balanceYear);
                    $stmt->execute();
                    $result = $stmt->get_result();

                    if ($result && $result->num_rows > 0) {
                        // Update existing balance
                        $existing = $result->fetch_assoc();
                        if ($existing['closed_at'] !== null || $total_days < (float) $existing['used_days']) {
                            $skippedLeaveNames[] = $existing['closed_at'] !== null ? "leave type $leave_type_id (year closed)" : "leave type $leave_type_id (below the " . (float) $existing['used_days'] . ' day(s) already used)';
                            $stmt->close();
                            continue;
                        }
                        $stmtUpdate = $shiftConn->prepare("UPDATE employee_leave_balance SET total_days=? WHERE employee_id=? AND leave_type_id=? AND year=?");
                        if ($stmtUpdate) {
                            $stmtUpdate->bind_param("dsii", $total_days, $emp_id, $leave_type_id, $balanceYear);
                            if ($stmtUpdate->execute()) {
                                hr3_notify_leave_balance($emp_id, $leave_type_id, $existing['total_days'], $total_days); // bell only
                            }
                            $stmtUpdate->close();
                        }
                    } else {
                        // Insert new balance
                        $stmtInsert = $shiftConn->prepare("INSERT INTO employee_leave_balance (employee_id, leave_type_id, year, total_days, used_days) VALUES (?, ?, ?, ?, 0)");
                        if ($stmtInsert) {
                            $stmtInsert->bind_param("siid", $emp_id, $leave_type_id, $balanceYear, $total_days);
                            if ($stmtInsert->execute()) {
                                hr3_notify_leave_balance($emp_id, $leave_type_id, null, $total_days); // bell only
                            }
                            $stmtInsert->close();
                        }
                    }

                    $stmt->close();
                    $processed[] = $leave_type_id;
                }

                // Build success message and include skipped info if any
                $messageParts = [];
                if (!empty($processed)) {
                    $messageParts[] = " Leave balances updated for " . count($processed) . " leave type(s).";
                    $messageType = 'success';
                }
                if (!empty($skippedLeaveNames)) {
                    $messageParts[] = " Skipped: " . implode(', ', $skippedLeaveNames);
                    // keep success if something processed; otherwise mark error
                    if (empty($processed)) {
                        $messageType = 'error';
                    }
                }

                $message = implode(' ', $messageParts);
            }
        }
    }
}

// ==========================
// Fetch Employees and Leave Types
// ==========================
$userId = $_SESSION['user_id'] ?? null;

// Determine manager department
$userDeptId = null;
if ($roles === 'Manager') {
    $stmtDept = $empConn->prepare("SELECT department_id FROM employees WHERE user_id=? LIMIT 1");
    $stmtDept->bind_param("s", $userId);
    $stmtDept->execute();
    $resDept = $stmtDept->get_result();
    if ($rowDept = $resDept->fetch_assoc()) {
        $userDeptId = $rowDept['department_id'];
    }
    $stmtDept->close();
}

// Fetch employees based on role (for Admin/Manager only)
if (in_array($roles, ['Admin', 'Manager'])) {
    if ($roles === 'Admin') {
        $employees = $empConn->query("
            SELECT 
                e.employee_id,
                e.first_name,
                e.last_name,
                e.gender
            FROM employees e
            JOIN contract_types ct 
                ON ct.contract_type_id = e.contract_type_id
            WHERE ct.name = 'Regular'
              AND e.status = 1
            ORDER BY e.first_name
        ")->fetch_all(MYSQLI_ASSOC);
    } elseif ($roles === 'Manager' && $userDeptId) {
        $stmt = $empConn->prepare("
            SELECT 
                e.employee_id,
                e.first_name,
                e.last_name,
                e.gender
            FROM employees e
            JOIN contract_types ct 
                ON ct.contract_type_id = e.contract_type_id
            WHERE e.department_id = ?
              AND ct.name = 'Regular'
              AND e.status = 1
            ORDER BY e.first_name
        ");
        $stmt->bind_param("s", $userDeptId);
        $stmt->execute();
        $employees = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}

$leaveTypes = $shiftConn->query("SELECT leave_type_id, leave_name, gender FROM leave_types ORDER BY leave_name")
    ->fetch_all(MYSQLI_ASSOC);

// ==========================
// Fetch Employee Leave Balance (for logged-in user)
// ==========================
$balances = $shiftConn->query(
    "SELECT lt.leave_name, elb.total_days, elb.used_days, (elb.total_days - elb.used_days) AS remaining_days
    FROM employee_leave_balance elb
    JOIN leave_types lt ON elb.leave_type_id = lt.leave_type_id
    WHERE elb.year = " . (int) date('Y') . " AND elb.employee_id = '" . $shiftConn->real_escape_string($employeeId) . "'"
)->fetch_all(MYSQLI_ASSOC);

// Fetch all balances for the employee lookup (for Admin/Manager only)
$allBalances = [];
if (in_array($roles, ['Admin', 'Manager'])) {
    $result = $shiftConn->query("SELECT elb.employee_id, lt.leave_name
        FROM employee_leave_balance elb
        JOIN leave_types lt ON elb.leave_type_id = lt.leave_type_id
        WHERE elb.year = " . (int) date('Y'));

    while ($row = $result->fetch_assoc()) {
        $empId = $row['employee_id'];
        if (!isset($allBalances[$empId])) {
            $allBalances[$empId] = [];
        }
        $allBalances[$empId][] = $row['leave_name'];
    }
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title> Leave | Leave Balance</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>
    document.addEventListener("DOMContentLoaded", () => lucide.createIcons());
  </script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>

<body class="h-screen overflow-hidden">

<div class="flex h-full">
  <!-- Sidebar -->
  <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

  <!-- Main -->
  <div class="flex-1 flex flex-col overflow-y-auto">
    <main class="p-6 space-y-4">
      <div class="flex items-center justify-between border-b">
        <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Leave Management | Leave Balance</h2>
        <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
      </div>

      <?php include __DIR__ . '/leavenavbar.php'; ?>

      <div class="bg-white shadow-md rounded-2xl p-8 w-full mx-auto mt-8">

        <?php if ($message): ?>
            <div class="mb-4 px-4 py-3 rounded-lg text-white <?= $messageType === 'success' ? 'bg-green-500' : 'bg-red-500' ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <!-- ========================== -->
        <!-- Admin/Manager Assign Leave Balance -->
        <!-- ========================== -->
        <?php if ($balanceScope === 'all'): ?>
            <div class="bg-white shadow-md rounded-2xl p-4 sm:p-6 mb-6">
                <h3 class="text-lg font-semibold mb-2">Leave year</h3>
                <p class="text-sm text-gray-600 mb-3">Start the next year in December so leave for January can be filed (each employee gets the yearly credit of each leave type).
                    Close a year from January 1: unused days carry over up to each type's limit, and unused Service Incentive Leave is paid in cash in the next payroll.</p>
                <div class="flex flex-wrap gap-2">
                    <form method="POST" onsubmit="return confirm('Give every employee the <?= (int) date('Y') + 1 ?> leave credits?');">
                        <?= hr3_form_token_field() ?>
                        <button type="submit" name="start_leave_year" value="<?= (int) date('Y') + 1 ?>" class="bg-gray-800 text-white px-4 py-2 rounded">Start leave year <?= (int) date('Y') + 1 ?></button>
                    </form>
                    <form method="POST" onsubmit="return confirm('Close leave year <?= (int) date('Y') - 1 ?>? Carry-over and SIL conversion cannot be undone.');">
                        <?= hr3_form_token_field() ?>
                        <button type="submit" name="close_leave_year" value="<?= (int) date('Y') - 1 ?>" class="border border-gray-800 px-4 py-2 rounded">Close leave year <?= (int) date('Y') - 1 ?></button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($canManageBalance): ?>
            <div class="bg-white shadow-md rounded-2xl p-4 sm:p-6 mb-6">
                <h3 class="text-lg font-semibold mb-4">Assign Leave Balance</h3>
                <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">

                    <!-- Employee Input -->
                    <div>
                        <label class="block mb-1">Employee</label>
                        <input type="hidden" name="employee_id" id="employeeIdInput" required>
                        <input type="text" id="employeeInput" class="w-full border p-2 rounded" placeholder="Type employee name..." autocomplete="off" required>
                        <div id="suggestions" class="border rounded mt-1 max-h-40 overflow-auto hidden"></div>
                        <p id="employeeGender" class="mt-2 text-sm text-gray-600 hidden"></p>
                    </div>

                    <!-- Leave Types -->
                    <div>
                        <label class="block mb-2">Leave Types</label>
                        <div id="leaveTypeContainer" class="hidden">
                            <?php foreach ($leaveTypes as $lt): ?>
                                <div class="flex items-center mb-1 leave-type" data-gender="<?= $lt['gender'] ?>">
                                    <input type="checkbox" name="leave_type_id[]" value="<?= $lt['leave_type_id'] ?>" id="leaveType_<?= $lt['leave_type_id'] ?>" class="mr-2">
                                    <label for="leaveType_<?= $lt['leave_type_id'] ?>"><?= htmlspecialchars($lt['leave_name']) ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Year -->
                    <div>
                        <label class="block mb-1">Year</label>
                        <select name="year" class="w-full border p-2 rounded">
                            <?php foreach ([(int) date('Y'), (int) date('Y') + 1, (int) date('Y') - 1] as $y): ?>
                                <option value="<?= $y ?>"><?= $y ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Total Days -->
                    <div>
                        <label class="block mb-1">Total Days</label>
                        <input type="number" name="total_days" class="w-full border p-2 rounded" required min="0" step="0.5">
                    </div>

                    <!-- Submit Button -->
                    <div class="col-span-1 sm:col-span-2 lg:col-span-3 flex justify-end mt-4">
                        <button type="submit" name="assign_balance" class="bg-gray-800 hover:bg-gray-900 text-white hover:text-yellow-500 px-4 py-2 rounded w-full sm:w-auto">
                            Assign / Update Balance
                        </button>
                    </div>

                </form>
            </div>

            <script>
                // Pass PHP data to JavaScript
                window.phpEmployees = <?= json_encode($employees) ?>;
                window.allEmployeeLeaveBalances = <?= json_encode($allBalances) ?>;
                
                document.addEventListener("DOMContentLoaded", () => {
                    const employeeInput = document.getElementById("employeeInput");
                    const employeeIdInput = document.getElementById("employeeIdInput");
                    const suggestions = document.getElementById("suggestions");
                    const leaveTypeContainer = document.getElementById("leaveTypeContainer");
                    const employeeGenderElem = document.getElementById("employeeGender");

                    let employees = window.phpEmployees || [];

                    function filterEmployees(query) {
                        query = query.toLowerCase().trim();
                        return employees.filter(emp => {
                            const fullName = `${emp.first_name} ${emp.last_name}`.toLowerCase();
                            return fullName.includes(query);
                        });
                    }

                    function showSuggestions(filtered) {
                        suggestions.innerHTML = '';
                        if (filtered.length === 0) {
                            suggestions.classList.add("hidden");
                            return;
                        }
                        filtered.forEach(emp => {
                            const div = document.createElement("div");
                            div.className = "px-2 py-1 hover:bg-gray-200 cursor-pointer";
                            div.textContent = `${emp.first_name} ${emp.last_name}`;
                            div.dataset.employeeId = emp.employee_id;
                            div.dataset.gender = emp.gender;
                            div.addEventListener("click", () => selectEmployee(emp));
                            suggestions.appendChild(div);
                        });
                        suggestions.classList.remove("hidden");
                    }

                    function selectEmployee(emp) {
                        employeeInput.value = `${emp.first_name} ${emp.last_name}`;
                        employeeIdInput.value = emp.employee_id;
                        employeeGenderElem.textContent = `Gender: ${emp.gender || "Unspecified"}`;
                        employeeGenderElem.classList.remove("hidden");
                        suggestions.classList.add("hidden");

                        // Get existing leave balances for this selected employee
                        const existingLeaves = (window.allEmployeeLeaveBalances[emp.employee_id] || []).map(l => l.toLowerCase());

                        // Show/hide leave types based on gender AND existing leave balance
                        const leaveDivs = leaveTypeContainer.querySelectorAll(".leave-type");
                        let anyVisible = false;
                        leaveDivs.forEach(div => {
                            const ltGender = div.dataset.gender;
                            const ltName = div.querySelector("label").textContent.trim();
                            const checkbox = div.querySelector("input");

                            if ((ltGender === "Both" || ltGender.toLowerCase() === emp.gender?.toLowerCase()) 
                                && !existingLeaves.includes(ltName.toLowerCase())) {
                                div.style.display = "flex";
                                anyVisible = true;
                            } else {
                                div.style.display = "none";
                                checkbox.checked = false;
                            }
                        });

                        if (anyVisible) {
                            leaveTypeContainer.classList.remove("hidden");
                        } else {
                            leaveTypeContainer.classList.add("hidden");
                        }
                    }

                    employeeInput.addEventListener("input", () => {
                        const query = employeeInput.value;
                        // Reset hidden ID if typing manually
                        employeeIdInput.value = "";
                        employeeGenderElem.classList.add("hidden");
                        leaveTypeContainer.classList.add("hidden");

                        if (!query) {
                            suggestions.classList.add("hidden");
                            return;
                        }
                        const filtered = filterEmployees(query);
                        showSuggestions(filtered);
                    });

                    // Hide suggestions when clicking outside
                    document.addEventListener("click", (e) => {
                        if (!employeeInput.contains(e.target) && !suggestions.contains(e.target)) {
                            suggestions.classList.add("hidden");
                        }
                    });
                });
            </script>
        <?php endif; ?>

        <!-- ========================== -->
        <!-- Employee Leave Balance Table (Visible to ALL roles) -->
        <!-- ========================== -->
        <div class="bg-white shadow-md rounded-2xl p-6">
            <h3 class="text-lg font-semibold mb-4">Your Leave Balance</h3>
            <?php if (count($balances) > 0): ?>
                <div class="ui-table-scroll w-full overflow-x-auto">
<table class="ui-table w-full border-collapse border">
                    <thead class="bg-gray-200">
                        <tr>
                            <th class="border px-3 py-2">Leave Type</th>
                            <th class="border px-3 py-2">Total Days</th>
                            <th class="border px-3 py-2">Used Days</th>
                            <th class="border px-3 py-2">Remaining Days</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($balances as $b): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="border px-3 py-2"><?= htmlspecialchars($b['leave_name']) ?></td>
                            <td class="border px-3 py-2 text-center"><?= $b['total_days'] ?></td>
                            <td class="border px-3 py-2 text-center"><?= $b['used_days'] ?></td>
                            <td class="border px-3 py-2 text-center"><?= $b['remaining_days'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
</div>
            <?php else: ?>
                <p class="text-gray-500 text-center py-4">No leave balances assigned yet.</p>
            <?php endif; ?>
        </div>

      </div>
    </main>
  </div>
</div>

</body>
</html>