<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);

// Include the database connection file
include __DIR__ . '/../../config/database/employee.php';

function safe($value) {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

// Saving employee records needs RBAC employee.edit for all departments (Admin, Super Admin).
// Others who may view employees (managers, HR3 Admin, payroll) get a read-only page.
$canEditEmployee = !empty($_SESSION['rbac_loaded']) ? hr_scope('employee.edit') === 'all' : (($_SESSION['roles'] ?? '') === 'Admin');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$canEditEmployee) {
    http_response_code(403);
    exit('You do not have permission to edit employee records.');
}

// Initialize message variables
$message = '';
$messageType = '';

// -------------------------
// Handle form submission
// -------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employee_id      = $_POST['employee_id'];
    $employee_code    = $_POST['employee_code'];
    $first_name       = $_POST['first_name'];
    $middle_name      = $_POST['middle_name'] ?? null;
    $last_name        = $_POST['last_name'];
    $preferred_name   = $_POST['preferred_name'] ?? null;
    $dob              = $_POST['dob'] ?? null;
    $gender           = $_POST['gender'] ?? null;
    $personal_email   = $_POST['personal_email'] ?? null;
    $phone            = $_POST['phone'] ?? null;
    $hire_date        = $_POST['hire_date'];
    $end_date         = $_POST['end_date'] ?? null;
    $department_id    = $_POST['department_id'];
    $position_id      = $_POST['position_id'];
    $contract_type_id = $_POST['contract_type_id'] ?? null;
    $status           = $_POST['status'];
    $salary_currency  = $_POST['salary_currency'] ?? null;
    $salary_amount    = $_POST['salary_amount'] ?? null;

    // Fix: Handle empty date values - convert empty string to NULL
    $dob = empty($dob) ? null : $dob;
    $end_date = empty($end_date) ? null : $end_date;
    $hire_date = empty($hire_date) ? null : $hire_date;

    // Audit trail: the record as it was before this change.
    $auditBefore = $conn->prepare("SELECT * FROM employees WHERE employee_id = ?");
    $auditBefore->bind_param("s", $employee_id);
    $auditBefore->execute();
    $auditBefore = $auditBefore->get_result()->fetch_assoc() ?: [];

    $sql = "UPDATE employees SET
                employee_code = ?,
                first_name = ?,
                middle_name = ?,
                last_name = ?,
                preferred_name = ?,
                dob = ?,
                gender = ?,
                personal_email = ?,
                phone = ?,
                hire_date = ?,
                end_date = ?,
                department_id = ?,
                position_id = ?,
                contract_type_id = ?,
                status = ?,
                salary_currency = ?,
                salary_amount = ?
            WHERE employee_id = ?";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        "ssssssssssssssisds",
        $employee_code,
        $first_name,
        $middle_name,
        $last_name,
        $preferred_name,
        $dob,
        $gender,
        $personal_email,
        $phone,
        $hire_date,
        $end_date,
        $department_id,
        $position_id,
        $contract_type_id,
        $status,
        $salary_currency,
        $salary_amount,
        $employee_id
    );

    if ($stmt->execute()) {
        $message = "Employee updated successfully!";
        $messageType = "success";
        $auditAfter = compact('employee_code', 'first_name', 'middle_name', 'last_name', 'preferred_name', 'dob', 'gender', 'personal_email',
            'phone', 'hire_date', 'end_date', 'department_id', 'position_id', 'contract_type_id', 'status', 'salary_currency', 'salary_amount');
        hr3_audit('employee.employee.update', [
            'description' => 'Updated employee record of ' . trim($first_name . ' ' . $last_name) . ' (' . $employee_code . ')',
            'details' => ['employee_id' => $employee_id],
            'target_user_id' => $auditBefore['user_id'] ?? null,
            'before' => array_intersect_key($auditBefore, $auditAfter),
            'after' => $auditAfter,
        ]);
    } else {
        $message = "Error: " . $stmt->error;
        $messageType = "error";
    }
}

// -------------------------
// Show form (GET request)
// -------------------------
$employee_id = $_GET['id'] ?? $_POST['employee_id'] ?? '';
if (empty($employee_id)) {
    die("Invalid Employee ID");
}

$stmt = $conn->prepare("SELECT * FROM employees WHERE employee_id = ?");
$stmt->bind_param("s", $employee_id);
$stmt->execute();
$result = $stmt->get_result();
$employee = $result->fetch_assoc();

if (!$employee) {
    die("Employee not found.");
}
// Viewing follows the employee.view scope: a manager sees only their own department.
if (!empty($_SESSION['rbac_loaded']) && !hr_can('employee.view', ['employee_id' => $employee['employee_id'], 'department_id' => $employee['department_id']])) {
    http_response_code(403);
    exit('You do not have permission to view this employee.');
}

// Fetch dropdown data
$departments = $conn->query("SELECT department_id, name FROM departments ORDER BY name");
$positions   = $conn->query("SELECT position_id, title FROM positions ORDER BY title");
$contracts   = $conn->query("SELECT contract_type_id, name FROM contract_types ORDER BY name");
$statuses    = $conn->query("SELECT status_id, name FROM employee_statuses ORDER BY status_id");
?>

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title><?= $canEditEmployee ? 'Edit Employee' : 'Employee Details' ?></title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <style>
    .input-icon-wrapper {
      position: relative;
      display: flex;
      align-items: center;
    }
    .input-icon-wrapper i {
      position: absolute;
      left: 10px;
      color: #6B7280;
      pointer-events: none;
      z-index: 10;
    }
    .input-icon-wrapper input,
    .input-icon-wrapper select {
      padding-left: 2.5rem;
    }
  </style>
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden">

  <!-- FLEX LAYOUT: Sidebar + Main -->
  <div class="flex h-full">

    <!-- Sidebar -->
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto">

      <!-- Main Top Header (inside content) -->
      <main class="p-6 space-y-4">
        <!-- Header -->
        <div class="flex items-center justify-between border-b ">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 flex items-center">
            <i data-lucide="<?= $canEditEmployee ? 'edit' : 'user' ?>" class="w-5 h-5 mr-2"></i>
            <?= $canEditEmployee ? 'Edit Employee' : 'Employee Details' ?>
          </h2>
          <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
        </div>

        <!-- Second Header: Submodules -->
        <?php include __DIR__ . '/employeeNavbar.php'; ?>

        <!-- Page Body -->
        <div class="bg-white shadow-md rounded-2xl p-8 w-full mx-auto mt-6">

          <!-- Message Display -->
          <?php if ($message): ?>
            <div class="mb-6 p-4 rounded-lg flex items-center space-x-2
              <?= $messageType == 'success' ? 'bg-green-100 text-green-800 border border-green-200' : 'bg-red-100 text-red-800 border border-red-200' ?>">
              <i data-lucide="<?= $messageType == 'success' ? 'check-circle' : 'alert-circle' ?>" class="w-5 h-5"></i>
              <span><?= $message ?></span>
            </div>
          <?php endif; ?>

          <form method="post" action="" class="space-y-6">
            <input type="hidden" name="employee_id" value="<?php echo safe($employee['employee_id']); ?>">
            <?php if (!$canEditEmployee): ?>
            <p class="text-sm text-gray-600">View only: editing employee records needs the employee edit permission.</p>
            <?php endif; ?>
            <fieldset <?= $canEditEmployee ? '' : 'disabled' ?> style="border:0;padding:0;margin:0;min-width:0" class="space-y-6">

            <!-- Personal Info -->
            <div class="border-b pb-6">
              <h3 class="text-lg font-medium text-gray-800 mb-4 flex items-center">
                <i data-lucide="user" class="w-5 h-5 mr-2"></i>
                Personal Information
              </h3>
              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                  <label for="employee_employee_code" class="block text-sm font-medium text-gray-600 mb-1">Employee Code</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="hash" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" id="employee_employee_code" name="employee_code" value="<?php echo safe($employee['employee_code']); ?>"
                           class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500" required>
                  </div>
                </div>
                <div>
                  <label for="employee_first_name" class="block text-sm font-medium text-gray-600 mb-1">First Name</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="user" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" id="employee_first_name" name="first_name" value="<?php echo safe($employee['first_name']); ?>"
                           class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500" required>
                  </div>
                </div>
                <div>
                  <label for="employee_middle_name" class="block text-sm font-medium text-gray-600 mb-1">Middle Name</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="user" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" id="employee_middle_name" name="middle_name" value="<?php echo safe($employee['middle_name']); ?>"
                           class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
                           placeholder="Optional">
                  </div>
                </div>
                <div>
                  <label for="employee_last_name" class="block text-sm font-medium text-gray-600 mb-1">Last Name</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="user" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" id="employee_last_name" name="last_name" value="<?php echo safe($employee['last_name']); ?>"
                           class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500" required>
                  </div>
                </div>
                <div>
                  <label for="employee_preferred_name" class="block text-sm font-medium text-gray-600 mb-1">Preferred Name</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="star" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" id="employee_preferred_name" name="preferred_name" value="<?php echo safe($employee['preferred_name']); ?>"
                           class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
                           placeholder="Nickname">
                  </div>
                </div>
                <div>
                  <label for="employee_dob" class="block text-sm font-medium text-gray-600 mb-1">Date of Birth</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="calendar" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="date" id="employee_dob" name="dob" value="<?php echo safe($employee['dob']); ?>"
                           class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                  </div>
                </div>
                <div>
                  <label for="employee_gender" class="block text-sm font-medium text-gray-600 mb-1">Gender</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="users" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select id="employee_gender" name="gender" class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 bg-white appearance-none">
                      <option value="">Select Gender</option>
                      <option <?php if($employee['gender'] === 'Male') echo 'selected'; ?>>Male</option>
                      <option <?php if($employee['gender'] === 'Female') echo 'selected'; ?>>Female</option>
                      <option <?php if($employee['gender'] === 'Other') echo 'selected'; ?>>Other</option>
                    </select>
                  </div>
                </div>
              </div>
            </div>

            <!-- Contact Info -->
            <div class="border-b pb-6">
              <h3 class="text-lg font-medium text-gray-800 mb-4 flex items-center">
                <i data-lucide="mail" class="w-5 h-5 mr-2"></i>
                Contact Information
              </h3>
              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                  <label for="employee_personal_email" class="block text-sm font-medium text-gray-600 mb-1">Personal Email</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="mail" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="email" id="employee_personal_email" name="personal_email" value="<?php echo safe($employee['personal_email']); ?>"
                           class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
                           placeholder="email@example.com">
                  </div>
                </div>
                <div>
                  <label for="employee_phone" class="block text-sm font-medium text-gray-600 mb-1">Phone Number</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="phone" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" id="employee_phone" name="phone" value="<?php echo safe($employee['phone']); ?>"
                           placeholder="09171234567"
                           class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
                           pattern="\d{11}" maxlength="11"
                           title="Please enter exactly 11 digits" inputmode="numeric" required>
                  </div>
                </div>
              </div>
            </div>

            <!-- Job Info -->
            <div class="border-b pb-6">
              <h3 class="text-lg font-medium text-gray-800 mb-4 flex items-center">
                <i data-lucide="briefcase" class="w-5 h-5 mr-2"></i>
                Employment Details
              </h3>
              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                  <label for="employee_hire_date" class="block text-sm font-medium text-gray-600 mb-1">Hire Date</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="calendar" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="date" id="employee_hire_date" name="hire_date" value="<?php echo safe($employee['hire_date']); ?>"
                           class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500" required>
                  </div>
                </div>
                <div>
                  <label for="employee_end_date" class="block text-sm font-medium text-gray-600 mb-1">End Date</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="calendar" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="date" id="employee_end_date" name="end_date" value="<?php echo safe($employee['end_date']); ?>"
                           class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                  </div>
                </div>
                <div>
                  <label for="employee_department_id" class="block text-sm font-medium text-gray-600 mb-1">Department</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="building" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select id="employee_department_id" name="department_id" class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 bg-white appearance-none" required>
                      <?php while($d = $departments->fetch_assoc()): ?>
                        <option value="<?php echo $d['department_id']; ?>" <?php if($employee['department_id'] == $d['department_id']) echo 'selected'; ?>>
                          <?php echo safe($d['name']); ?>
                        </option>
                      <?php endwhile; ?>
                    </select>
                  </div>
                </div>
                <div>
                  <label for="employee_position_id" class="block text-sm font-medium text-gray-600 mb-1">Position</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="badge" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select id="employee_position_id" name="position_id" class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 bg-white appearance-none" required>
                      <?php while($p = $positions->fetch_assoc()): ?>
                        <option value="<?php echo $p['position_id']; ?>" <?php if($employee['position_id'] == $p['position_id']) echo 'selected'; ?>>
                          <?php echo safe($p['title']); ?>
                        </option>
                      <?php endwhile; ?>
                    </select>
                  </div>
                </div>
                <div>
                  <label for="employee_contract_type_id" class="block text-sm font-medium text-gray-600 mb-1">Contract Type</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="file-text" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select id="employee_contract_type_id" name="contract_type_id" class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 bg-white appearance-none">
                      <?php while($c = $contracts->fetch_assoc()): ?>
                        <option value="<?php echo $c['contract_type_id']; ?>" <?php if($employee['contract_type_id'] == $c['contract_type_id']) echo 'selected'; ?>>
                          <?php echo safe($c['name']); ?>
                        </option>
                      <?php endwhile; ?>
                    </select>
                  </div>
                </div>
                <div>
                  <label for="employee_status" class="block text-sm font-medium text-gray-600 mb-1">Status</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="activity" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select id="employee_status" name="status" class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 bg-white appearance-none" required>
                      <?php while($s = $statuses->fetch_assoc()): ?>
                        <option value="<?php echo $s['status_id']; ?>" <?php if($employee['status'] == $s['status_id']) echo 'selected'; ?>>
                          <?php echo safe($s['name']); ?>
                        </option>
                      <?php endwhile; ?>
                    </select>
                  </div>
                </div>
              </div>
            </div>

            <!-- Salary Info -->
            <div class="">
              <h3 class="text-lg font-medium text-gray-800 mb-4 flex items-center">
                <i data-lucide="wallet" class="w-5 h-5 mr-2"></i>
                Compensation
              </h3>
              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                  <label for="employee_salary_currency" class="block text-sm font-medium text-gray-600 mb-1">Currency</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="dollar-sign" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" id="employee_salary_currency" name="salary_currency" value="<?php echo safe($employee['salary_currency']); ?>"
                           class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
                           placeholder="PHP">
                  </div>
                </div>
                <div>
                  <label for="employee_salary_amount" class="block text-sm font-medium text-gray-600 mb-1">Salary Amount</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="credit-card" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="number" step="0.01" id="employee_salary_amount" name="salary_amount" value="<?php echo safe($employee['salary_amount']); ?>"
                           class="ui-input border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
                           placeholder="0.00">
                  </div>
                </div>
              </div>
            </div>

            </fieldset>

            <div class="flex items-center space-x-4 pt-4">
              <?php if ($canEditEmployee): ?>
              <button type="submit" class="ui-button ui-button-primary bg-blue-600 hover:bg-blue-700 text-white font-medium py-2.5 px-6 rounded-lg flex items-center space-x-2 transition duration-200">
                <i data-lucide="save" class="w-4 h-4"></i>
                <span>Save Changes</span>
              </button>
              <?php endif; ?>
              <a href="employee.php" class="ui-button ui-button-secondary bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium py-2.5 px-6 rounded-lg flex items-center space-x-2 transition duration-200 border border-gray-300">
                <i data-lucide="x" class="w-4 h-4"></i>
                <span>Cancel</span>
              </a>
            </div>
          </form>
        </div>
      </main>
    </div>
  </div>
</body>
</html>
<?php $conn->close(); ?>
