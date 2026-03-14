<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include the database connection file
include __DIR__ .'/../dbconnection/dbEmployee.php';

function safe($value) {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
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

// Fetch dropdown data
$departments = $conn->query("SELECT department_id, name FROM departments ORDER BY name");
$positions   = $conn->query("SELECT position_id, title FROM positions ORDER BY title");
$contracts   = $conn->query("SELECT contract_type_id, name FROM contract_types ORDER BY name");
$statuses    = $conn->query("SELECT status_id, name FROM employee_statuses ORDER BY status_id");
?>

<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Edit Employee</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="/public_html/src/output.css">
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
        <div class="flex items-center justify-between border-b ">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 flex items-center">
            <i data-lucide="edit" class="w-5 h-5 mr-2"></i>
            Edit Employee
          </h2>
          <?php include '../profile.php'; ?>
        </div>

        <!-- Second Header: Submodules -->
        <?php include 'employeeNavbar.php'; ?>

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

            <!-- Personal Info -->
            <div class="border-b pb-6">
              <h3 class="text-lg font-medium text-gray-800 mb-4 flex items-center">
                <i data-lucide="user" class="w-5 h-5 mr-2"></i>
                Personal Information
              </h3>
              <div class="grid grid-cols-2 gap-6">
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Employee Code</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="hash" class="w-4 h-4 absolute left-3 top-3"></i>
                    <input type="text" name="employee_code" value="<?php echo safe($employee['employee_code']); ?>" 
                           class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500" required>
                  </div>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">First Name</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="user" class="w-4 h-4 absolute left-3 top-3"></i>
                    <input type="text" name="first_name" value="<?php echo safe($employee['first_name']); ?>" 
                           class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500" required>
                  </div>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Middle Name</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="user" class="w-4 h-4 absolute left-3 top-3"></i>
                    <input type="text" name="middle_name" value="<?php echo safe($employee['middle_name']); ?>" 
                           class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
                           placeholder="Optional">
                  </div>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Last Name</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="user" class="w-4 h-4 absolute left-3 top-3"></i>
                    <input type="text" name="last_name" value="<?php echo safe($employee['last_name']); ?>" 
                           class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500" required>
                  </div>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Preferred Name</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="star" class="w-4 h-4 absolute left-3 top-3"></i>
                    <input type="text" name="preferred_name" value="<?php echo safe($employee['preferred_name']); ?>" 
                           class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
                           placeholder="Nickname">
                  </div>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Date of Birth</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="calendar" class="w-4 h-4 absolute left-3 top-3"></i>
                    <input type="date" name="dob" value="<?php echo safe($employee['dob']); ?>" 
                           class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                  </div>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Gender</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="users" class="w-4 h-4 absolute left-3 top-3"></i>
                    <select name="gender" class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 bg-white appearance-none">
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
              <div class="grid grid-cols-2 gap-6">
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Personal Email</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="mail" class="w-4 h-4 absolute left-3 top-3"></i>
                    <input type="email" name="personal_email" value="<?php echo safe($employee['personal_email']); ?>" 
                           class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
                           placeholder="email@example.com">
                  </div>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Phone Number</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="phone" class="w-4 h-4 absolute left-3 top-3"></i>
                    <input type="text" name="phone" value="<?php echo safe($employee['phone']); ?>" 
                           placeholder="09171234567" 
                           class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500" 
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
              <div class="grid grid-cols-2 gap-6">
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Hire Date</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="calendar" class="w-4 h-4 absolute left-3 top-3"></i>
                    <input type="date" name="hire_date" value="<?php echo safe($employee['hire_date']); ?>" 
                           class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500" required>
                  </div>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">End Date</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="calendar" class="w-4 h-4 absolute left-3 top-3"></i>
                    <input type="date" name="end_date" value="<?php echo safe($employee['end_date']); ?>" 
                           class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                  </div>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Department</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="building" class="w-4 h-4 absolute left-3 top-3"></i>
                    <select name="department_id" class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 bg-white appearance-none" required>
                      <?php while($d = $departments->fetch_assoc()): ?>
                        <option value="<?php echo $d['department_id']; ?>" <?php if($employee['department_id'] == $d['department_id']) echo 'selected'; ?>>
                          <?php echo safe($d['name']); ?>
                        </option>
                      <?php endwhile; ?>
                    </select>
                  </div>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Position</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="badge" class="w-4 h-4 absolute left-3 top-3"></i>
                    <select name="position_id" class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 bg-white appearance-none" required>
                      <?php while($p = $positions->fetch_assoc()): ?>
                        <option value="<?php echo $p['position_id']; ?>" <?php if($employee['position_id'] == $p['position_id']) echo 'selected'; ?>>
                          <?php echo safe($p['title']); ?>
                        </option>
                      <?php endwhile; ?>
                    </select>
                  </div>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Contract Type</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="file-text" class="w-4 h-4 absolute left-3 top-3"></i>
                    <select name="contract_type_id" class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 bg-white appearance-none">
                      <?php while($c = $contracts->fetch_assoc()): ?>
                        <option value="<?php echo $c['contract_type_id']; ?>" <?php if($employee['contract_type_id'] == $c['contract_type_id']) echo 'selected'; ?>>
                          <?php echo safe($c['name']); ?>
                        </option>
                      <?php endwhile; ?>
                    </select>
                  </div>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Status</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="activity" class="w-4 h-4 absolute left-3 top-3"></i>
                    <select name="status" class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 bg-white appearance-none" required>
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
              <div class="grid grid-cols-2 gap-6">
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Currency</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="dollar-sign" class="w-4 h-4 absolute left-3 top-3"></i>
                    <input type="text" name="salary_currency" value="<?php echo safe($employee['salary_currency']); ?>" 
                           class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
                           placeholder="PHP">
                  </div>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-600 mb-1">Salary Amount</label>
                  <div class="input-icon-wrapper">
                    <i data-lucide="credit-card" class="w-4 h-4 absolute left-3 top-3"></i>
                    <input type="number" step="0.01" name="salary_amount" value="<?php echo safe($employee['salary_amount']); ?>" 
                           class="border border-gray-300 rounded-lg w-full p-2.5 pl-10 focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
                           placeholder="0.00">
                  </div>
                </div>
              </div>
            </div>

            <div class="flex items-center space-x-4 pt-4">
              <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-2.5 px-6 rounded-lg flex items-center space-x-2 transition duration-200">
                <i data-lucide="save" class="w-4 h-4"></i>
                <span>Save Changes</span>
              </button>
              <a href="employee.php" class="bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium py-2.5 px-6 rounded-lg flex items-center space-x-2 transition duration-200 border border-gray-300">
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