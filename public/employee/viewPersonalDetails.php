<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)
require_once APP_ROOT . '/app/Support/profile.php';

error_reporting(E_ALL);


function safe($value)
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

// Saving employee records needs RBAC employee.edit for all departments (Admin, Super Admin).
// Others who may view employees (managers, HR3 Admin, payroll) get a read-only page.
$canEditEmployee = hr_scope('employee.edit') === 'all';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$canEditEmployee) {
    http_response_code(403);
    exit('You do not have permission to edit employee records.');
}

$departments = hr_all("SELECT department_id, code, name FROM departments ORDER BY name");
$positions = hr_all("SELECT position_id, title, department_id FROM positions ORDER BY title");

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
    $auditBefore = hr_one("SELECT * FROM employees WHERE employee_id = ?", [(string) $employee_id]) ?: [];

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

    $departmentIds = array_column($departments, 'department_id');
    $positionsById = array_column($positions, null, 'position_id');
    $selectionIsValid = in_array((string) $department_id, $departmentIds, true)
        && isset($positionsById[$position_id])
        && hr_employee_position_matches_department($positionsById[$position_id], (string) $department_id);
    $contractTypeId = trim((string) ($contract_type_id ?? ''));
    $contractTypeAllowed = $contractTypeId === ''
        || (string) ($auditBefore['contract_type_id'] ?? '') === $contractTypeId
        || (bool) hr_val('SELECT 1 FROM contract_types WHERE contract_type_id = ? AND is_active = 1', [$contractTypeId]);

    if (!$selectionIsValid) {
        $message = 'Choose a position that belongs to the selected department.';
        $messageType = 'error';
    } elseif (!$contractTypeAllowed) {
        $message = 'Choose an active employment type.';
        $messageType = 'error';
    } elseif ($dateProblems = profile_employee_date_problems($dob, $hire_date, $end_date)) {
        $message = implode(' ', $dateProblems);
        $messageType = 'error';
    } else {
        try {
            hr_exec($sql, [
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
                $contractTypeId !== '' ? $contractTypeId : null,
                $status === null ? null : (int) $status,
                $salary_currency,
                $salary_amount === null ? null : (float) $salary_amount,
                $employee_id,
            ]);
            profile_sync_phone((string) $employee_id); // the account shows the same phone
            require_once APP_ROOT . '/app/Support/user_accounts.php';
            ua_follow_employee_status((string) $employee_id, $status); // Terminated: the account is turned off
            $message = "Employee updated successfully!";
            $messageType = "success";
            $auditAfter = compact(
                'employee_code',
                'first_name',
                'middle_name',
                'last_name',
                'preferred_name',
                'dob',
                'gender',
                'personal_email',
                'phone',
                'hire_date',
                'end_date',
                'department_id',
                'position_id',
                'contract_type_id',
                'status',
                'salary_currency',
                'salary_amount'
            );
            app_audit('employee.employee.update', [
                'description' => 'Updated employee record of ' . trim($first_name . ' ' . $last_name) . ' (' . $employee_code . ')',
                'details' => ['employee_id' => $employee_id],
                'target_user_id' => $auditBefore['user_id'] ?? null,
                'before' => array_intersect_key($auditBefore, $auditAfter),
                'after' => $auditAfter,
            ]);
        } catch (mysqli_sql_exception $e) {
            $message = "Error: " . $e->getMessage();
            $messageType = "error";
        }
    }
}

// -------------------------
// Show form (GET request)
// -------------------------
$employee_id = $_GET['id'] ?? $_POST['employee_id'] ?? '';
if (empty($employee_id)) {
    die("Invalid Employee ID");
}

$employee = hr_one("SELECT * FROM employees WHERE employee_id = ?", [(string) $employee_id]);

if (!$employee) {
    die("Employee not found.");
}
// Viewing follows the employee.view scope: a manager sees only their own department.
if (!empty($_SESSION['rbac_loaded']) && !hr_can('employee.view', ['employee_id' => $employee['employee_id'], 'department_id' => $employee['department_id']])) {
    http_response_code(403);
    exit('You do not have permission to view this employee.');
}

// Fetch the remaining dropdown data.
$contracts   = hr_all("SELECT contract_type_id, name FROM contract_types WHERE name <> '' AND (is_active = 1 OR contract_type_id = ?) ORDER BY name", [$employee['contract_type_id'] ?? '']);
$statuses    = hr_all("SELECT status_id, name FROM employee_statuses ORDER BY status_id");
?>

<?php if (session_status() === PHP_SESSION_NONE) {
    session_start();
} ?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head($canEditEmployee ? 'Edit Employee' : 'Employee Details'); ?>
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

      const departmentSelect = document.getElementById('employee_department_id');
      const positionSelect = document.getElementById('employee_position_id');
      const positionChoices = Array.from(positionSelect.options).slice(1).map(option => option.cloneNode(true));
      const positionPrompt = positionSelect.options[0].cloneNode(true);

      function refreshPositions(preserveSelection) {
        const selectedPosition = preserveSelection ? positionSelect.value : '';
        const departmentId = departmentSelect.value;
        positionSelect.replaceChildren(positionPrompt.cloneNode(true));
        positionSelect.options[0].textContent = departmentId ? 'Select Position' : 'Select Department First';

        if (departmentId) {
          positionChoices.forEach(option => {
            const scope = option.dataset.departmentId || '';
            if (!scope || scope === departmentId) positionSelect.appendChild(option.cloneNode(true));
          });
        }

        if (selectedPosition && Array.from(positionSelect.options).some(option => option.value === selectedPosition)) {
          positionSelect.value = selectedPosition;
        }
      }

      departmentSelect.addEventListener('change', function () { refreshPositions(false); });
      refreshPositions(true);
    });
  </script>
</head>
<body class="h-screen overflow-hidden">

  <!-- FLEX LAYOUT: Sidebar + Main -->
  <div class="flex h-full">
<?php hr_shell_open($canEditEmployee ? 'Employee | Edit Employee' : 'Employee | Employee Details', 'employee'); ?>

        <!-- Page Body -->
        <div class="hr-card">

          <!-- Message Display -->
          <?php if ($message): ?>
            <div class="hr-alert flex items-center space-x-2 <?= $messageType == 'success' ? 'hr-alert-success' : 'hr-alert-danger' ?>">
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
                  <label for="employee_employee_code" class="hr-label">Employee Code</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="hash" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" id="employee_employee_code" name="employee_code" value="<?php echo safe($employee['employee_code']); ?>"
                           class="hr-input ui-input" required>
                  </div>
                </div>
                <div>
                  <label for="employee_first_name" class="hr-label">First Name</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="user" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" id="employee_first_name" name="first_name" value="<?php echo safe($employee['first_name']); ?>"
                           class="hr-input ui-input" required>
                  </div>
                </div>
                <div>
                  <label for="employee_middle_name" class="hr-label">Middle Name</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="user" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" id="employee_middle_name" name="middle_name" value="<?php echo safe($employee['middle_name']); ?>"
                           class="hr-input ui-input"
                           placeholder="Optional">
                  </div>
                </div>
                <div>
                  <label for="employee_last_name" class="hr-label">Last Name</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="user" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" id="employee_last_name" name="last_name" value="<?php echo safe($employee['last_name']); ?>"
                           class="hr-input ui-input" required>
                  </div>
                </div>
                <div>
                  <label for="employee_preferred_name" class="hr-label">Preferred Name</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="star" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" id="employee_preferred_name" name="preferred_name" value="<?php echo safe($employee['preferred_name']); ?>"
                           class="hr-input ui-input"
                           placeholder="Nickname">
                  </div>
                </div>
                <div>
                  <label for="employee_dob" class="hr-label">Date of Birth</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="calendar" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="date" id="employee_dob" name="dob" value="<?php echo safe($employee['dob']); ?>"
                           class="hr-input ui-input">
                  </div>
                </div>
                <div>
                  <label for="employee_gender" class="hr-label">Gender</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="users" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select id="employee_gender" name="gender" class="hr-input ui-input">
                      <option value="">Select Gender</option>
                      <option <?php if ($employee['gender'] === 'Male') {
                          echo 'selected';
                      } ?>>Male</option>
                      <option <?php if ($employee['gender'] === 'Female') {
                          echo 'selected';
                      } ?>>Female</option>
                      <option <?php if ($employee['gender'] === 'Other') {
                          echo 'selected';
                      } ?>>Other</option>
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
                  <label for="employee_personal_email" class="hr-label">Personal Email</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="mail" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="email" id="employee_personal_email" name="personal_email" value="<?php echo safe($employee['personal_email']); ?>"
                           class="hr-input ui-input"
                           placeholder="email@example.com">
                  </div>
                </div>
                <div>
                  <label for="employee_phone" class="hr-label">Phone Number</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="phone" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" id="employee_phone" name="phone" value="<?php echo safe($employee['phone']); ?>"
                           placeholder="09171234567"
                           class="hr-input ui-input"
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
                  <label for="employee_hire_date" class="hr-label">Hire Date</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="calendar" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="date" id="employee_hire_date" name="hire_date" value="<?php echo safe($employee['hire_date']); ?>"
                           class="hr-input ui-input" required>
                  </div>
                </div>
                <div>
                  <label for="employee_end_date" class="hr-label">End Date</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="calendar" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="date" id="employee_end_date" name="end_date" value="<?php echo safe($employee['end_date']); ?>"
                           class="hr-input ui-input">
                  </div>
                </div>
                <div>
                  <label for="employee_department_id" class="hr-label">Department</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="building" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select id="employee_department_id" name="department_id" class="hr-input ui-input" required>
                      <?php foreach ($departments as $d): ?>
                        <option value="<?php echo $d['department_id']; ?>" <?php if ($employee['department_id'] == $d['department_id']) {
                            echo 'selected';
                        } ?>>
                          <?php echo safe($d['name']); ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>
                <div>
                  <label for="employee_position_id" class="hr-label">Position</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="badge" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select id="employee_position_id" name="position_id" class="hr-input ui-input" required>
                      <option value="">Select Position</option>
                      <?php foreach ($positions as $p): ?>
                        <?php $positionScope = hr_employee_position_department_scope($p); ?>
                        <option value="<?php echo safe($p['position_id']); ?>"
                          data-department-id="<?php echo safe($positionScope ?? ''); ?>"
                          <?php if ($employee['position_id'] == $p['position_id']) {
                              echo 'selected';
                          } ?>>
                          <?php echo safe($p['title'] . ($positionScope === null ? ' · All departments' : '')); ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>
                <div>
                  <label for="employee_contract_type_id" class="hr-label">Employment Type<?php if ($canEditEmployee): ?> · <a class="hr-link" href="<?= hr_e(app_url('/employee/contractType.php')) ?>">Manage types</a><?php endif; ?></label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="file-text" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select id="employee_contract_type_id" name="contract_type_id" class="hr-input ui-input">
                      <option value="">No employment type</option>
                      <?php foreach ($contracts as $c): ?>
                        <option value="<?php echo $c['contract_type_id']; ?>" <?php if ($employee['contract_type_id'] == $c['contract_type_id']) {
                            echo 'selected';
                        } ?>>
                          <?php echo safe($c['name']); ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>
                <div>
                  <label for="employee_status" class="hr-label">Status</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="activity" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select id="employee_status" name="status" class="hr-input ui-input" required>
                      <?php foreach ($statuses as $s): ?>
                        <option value="<?php echo $s['status_id']; ?>" <?php if ($employee['status'] == $s['status_id']) {
                            echo 'selected';
                        } ?>>
                          <?php echo safe($s['name']); ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>
              </div>
            </div>

            <!-- Salary Info -->
            <div>
              <h3 class="text-lg font-medium text-gray-800 mb-4 flex items-center">
                <i data-lucide="wallet" class="w-5 h-5 mr-2"></i>
                Compensation
              </h3>
              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                  <label for="employee_salary_currency" class="hr-label">Currency</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="dollar-sign" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" id="employee_salary_currency" name="salary_currency" value="<?php echo safe($employee['salary_currency']); ?>"
                           class="hr-input ui-input"
                           placeholder="PHP">
                  </div>
                </div>
                <div>
                  <label for="employee_salary_amount" class="hr-label">Salary Amount</label>
                  <div class="ui-field ui-field-has-icon input-icon-wrapper">
                    <i data-lucide="credit-card" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="number" step="0.01" id="employee_salary_amount" name="salary_amount" value="<?php echo safe($employee['salary_amount']); ?>"
                           class="hr-input ui-input"
                           placeholder="0.00">
                  </div>
                </div>
              </div>
            </div>

            </fieldset>

            <div class="flex items-center space-x-4 pt-4">
              <?php if ($canEditEmployee): ?>
              <button type="submit" class="ui-button ui-button-primary">
                <i data-lucide="save" class="w-4 h-4"></i>
                <span>Save Changes</span>
              </button>
              <?php endif; ?>
              <a href="employee.php" class="ui-button ui-button-secondary">
                <i data-lucide="x" class="w-4 h-4"></i>
                <span>Cancel</span>
              </a>
            </div>
          </form>
        </div>
<?php hr_shell_close(); ?>
</div>
</body>
</html>
