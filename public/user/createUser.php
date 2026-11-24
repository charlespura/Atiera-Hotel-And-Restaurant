<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Enable MySQLi exceptions instead of fatal errors
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Include DB connections
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;

// Include the email verification function
require_once __DIR__ . '/../../app/Services/Mail/account-verification.php';

// Face++ credentials
require_once __DIR__ . '/../../app/Support/env.php';
$apiKey = hr3_env('FACEPP_ENROLL_API_KEY', '');
$apiSecret = hr3_env('FACEPP_ENROLL_API_SECRET', '');

// Display message from session if exists
$message = '';
$messageType = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $messageType = $_SESSION['messageType'];
    unset($_SESSION['message'], $_SESSION['messageType']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $employee_id = $_POST['employee_id'] ?? '';
    $username    = $_POST['username'] ?? '';
    $password    = $_POST['password'] ?? '';
    $role_id     = $_POST['role_id'] ?? '';

    $user_id = uniqid();
    $password_hash = password_hash($password, PASSWORD_BCRYPT);

    // Fetch employee email
    $stmt = $empConn->prepare("SELECT personal_email FROM employees WHERE employee_id = ?");
    $stmt->bind_param("s", $employee_id);
    $stmt->execute();
    $stmt->bind_result($employee_email);
    $stmt->fetch();
    $stmt->close();
    $email = $employee_email ?: '';

    // Initialize
    $reference_image = null;
    $faceToken = null;
    $faceError = null;

    // Default message
    $message = "User account created successfully. ";
    $messageType = 'success';

    // Handle image upload
    if (!empty($_FILES['reference_image']['name']) && $_FILES['reference_image']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/../uploads/reference_image/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $ext = pathinfo($_FILES['reference_image']['name'], PATHINFO_EXTENSION);
        $filename = $user_id . '.' . $ext;
        $filePath = $uploadDir . $filename;

        if (move_uploaded_file($_FILES['reference_image']['tmp_name'], $filePath)) {
            $reference_image = 'uploads/reference_image/' . $filename;

            // Call Face++ API
            try {
                $ch = curl_init();
                $data = [
                    'api_key' => $apiKey,
                    'api_secret' => $apiSecret,
                    'image_file' => new CURLFile($filePath)
                ];
                curl_setopt($ch, CURLOPT_URL, "https://api-us.faceplusplus.com/facepp/v3/detect");
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt($ch, CURLOPT_POST, 1);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
                $result = curl_exec($ch);
                $curl_error = curl_error($ch);
                curl_close($ch);

                if ($curl_error) {
                    $faceToken = null;
                    $faceError = "Face++ API request failed: $curl_error";
                } else {
                    $response = json_decode($result, true);
                    if (isset($response['faces'][0]['face_token'])) {
                        $faceToken = $response['faces'][0]['face_token'];
                    } else {
                        $faceToken = null;
                        $faceError = "Face++ did not detect a face in the uploaded image.";
                    }
                }
            } catch (Exception $e) {
                $faceToken = null;
                $faceError = "Face++ API call failed: " . $e->getMessage();
            }

            if ($faceError) {
                $messageType = 'warning';
                $message .= " ⚠️ " . $faceError;
            }

        } else {
            $faceError = "Failed to move uploaded image.";
            $messageType = 'warning';
            $message .= " ⚠️ " . $faceError;
        }
    }

    // Generate email verification token
    $verification_token = bin2hex(random_bytes(32)); // 64-character token
    $verification_expires = date('Y-m-d H:i:s', strtotime('+24 hours')); // Token expires in 24 hours

    // Insert into DB
// Insert into DB
try {
    $stmt = $mainConn->prepare("
        INSERT INTO users (user_id, username, email, password_hash, reference_image, face_token, is_active, is_verified, verification_token, verification_expires)
        VALUES (?, ?, ?, ?, ?, ?, 1, 0, ?, ?)
    ");
    // Correct parameter count: we have 8 placeholders (6 variables + 1 + 0 + 2 more variables = 8 parameters)
    // But actually looking at the VALUES: ?, ?, ?, ?, ?, ?, 1, 0, ?, ?
    // That's 8 question marks total, but we're passing 8 variables
    $stmt->bind_param("ssssssss", $user_id, $username, $email, $password_hash, $reference_image, $faceToken, $verification_token, $verification_expires);
    $stmt->execute();
        $stmt = $mainConn->prepare("
            INSERT INTO user_profiles (user_id, first_name, last_name)
            SELECT ?, first_name, last_name FROM hr3_employeedbhr3.employees WHERE employee_id = ?
        ");
        $stmt->bind_param("ss", $user_id, $employee_id);
        $stmt->execute();

        $assigned_by = null;
        $stmt = $mainConn->prepare("
            INSERT INTO user_roles (user_id, role_id, assigned_by)
            VALUES (?, ?, ?)
        ");
        $stmt->bind_param("sss", $user_id, $role_id, $assigned_by);
        $stmt->execute();

        $stmt = $empConn->prepare("
            UPDATE employees SET user_id = ? WHERE employee_id = ?
        ");
        $stmt->bind_param("ss", $user_id, $employee_id);
        $stmt->execute();

        // Send email verification
        if ($email) {
            // Generate dynamic verification link based on environment
            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
            $host = $_SERVER['HTTP_HOST'];

            // Check if we're in production or localhost
            if (strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false) {
                // Local development - adjust path as needed
                $verification_link = $protocol . $host . hr3_url('/user/verify-email.php?token=') . $verification_token;
            } else {
                // Production domain
                $verification_link = "https://hr3.atierahotelandrestaurant.com/user/verify-email.php?token=" . $verification_token;
            }

            // Send verification email
            $emailSent = sendVerificationEmail($email, $username, $verification_link);

            if ($emailSent) {
                $message .= " A verification email has been sent to " . htmlspecialchars($email) . ".";
            } else {
                $message .= " Warning: Could not send verification email. The user will need to request a new verification email.";
                $messageType = 'warning';
            }
        }

    } catch (mysqli_sql_exception $e) {
        $message = "Error: " . $e->getMessage();
        $messageType = 'error';
    }

    // ✅ Store message in session and redirect to avoid refresh issues
    $_SESSION['message'] = $message;
    $_SESSION['messageType'] = $messageType;
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}
?>

<?php

if (!isset($_SESSION['roles'])) {
    $roles = 'Employee'; // fallback to default
} else {
    $roles = $_SESSION['roles'];
}
?>



<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">

  <?php
  if (in_array($roles, ['Admin', 'Manager'])) {
      echo '<title>User Management | Create User</title>';
  } elseif ($roles === 'Employee') {
      echo '<title>User Management | Profile</title>';
  } else {
      echo '<title>User Management</title>';
  }
  ?>

  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />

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
        <div class="flex items-center justify-between border-b">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">User Management</h2>

          <!-- Profile -->
          <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>

        </div>
        <!-- Second Header: Submodules -->
        <?php include __DIR__ . '/userNavbar.php'; ?>
      </main>

      <!-- ADMIN AREA -->
      <?php if (in_array($roles, ['Admin', 'Manager'])): ?>

      <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-2 mb-2">
        <!-- Display Message -->
        <?php if (!empty($message)): ?>
        <?php
            // Determine Tailwind class based on message type
            $bgClass = match($messageType) {
                'success' => 'bg-green-500',
                'warning' => 'bg-yellow-500',
                default   => 'bg-red-500',
            };
        ?>
        <div class="mb-4 px-4 py-3 rounded-lg text-white <?= $bgClass ?>">
            <?= htmlspecialchars($message) ?>
        </div>
        <?php endif; ?>

        <div class="min-h-screen bg-gradient-to-br from-gray-50 to-blue-50 px-4 py-6 sm:py-8">
          <div class="max-w-4xl mx-auto">

            <!-- Header -->
            <div class="mb-8 text-center">
              <h2 class="text-3xl font-bold text-gray-900 mb-2">Create Employee Account</h2>
              <p class="text-gray-600">Add new team members to your organization</p>
            </div>

            <!-- Main Form Card -->
            <div class="bg-white rounded-2xl shadow-lg border border-gray-100 p-6 sm:p-8">
              <form action="" method="POST" enctype="multipart/form-data">

                <!-- Employee Selection Row -->
                <div class="ui-form-grid grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">

                  <!-- Employee Search -->
                  <div class="space-y-2 relative w-full max-w-md">
                    <label for="employeeInput" class="block text-gray-700 font-semibold">
                      Employee
                      <span class="text-red-500 ml-1">*</span>
                    </label>
                    <div class="ui-field ui-field-has-icon relative">
                <div class="ui-field-icon" aria-hidden="true">
                  <i data-lucide="search" class="h-5 w-5" aria-hidden="true"></i>
                      </div>
                      <input type="text" id="employeeInput"
                        class="ui-input w-full pl-10 pr-4 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200"
                        placeholder="Search employee name..." autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="suggestions" required>
                      <input type="hidden" id="employee_id" name="employee_id">
                    </div>

                    <!-- Suggestions Dropdown -->
                    <div id="suggestions" role="listbox" aria-label="Employees"
                         class="absolute left-0 right-0 mt-1 w-full border border-gray-200 rounded-xl bg-white shadow-lg max-h-60 overflow-auto hidden z-50">
                    </div>
                  </div>

                  <!-- Username -->
                  <div class="space-y-2">
                    <label for="username" class="block text-gray-700 font-semibold">
                      Username
                      <span class="text-red-500 ml-1">*</span>
                    </label>
                    <div class="ui-field ui-field-has-icon relative">
                <div class="ui-field-icon" aria-hidden="true">
                  <i data-lucide="user-round" class="h-5 w-5" aria-hidden="true"></i>
                      </div>
                      <input type="text" id="username" name="username" autocomplete="username" required
                        class="ui-input w-full pl-10 pr-4 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200"
                        placeholder="Enter username">
                    </div>
                  </div>

                  <!-- Email -->
                  <div class="space-y-2">
                    <label for="email" class="block text-gray-700 font-semibold">
                      Email Address
                      <span class="text-red-500 ml-1">*</span>
                    </label>
                    <div class="ui-field ui-field-has-icon relative">
                <div class="ui-field-icon" aria-hidden="true">
                  <i data-lucide="mail" class="h-5 w-5" aria-hidden="true"></i>
                      </div>
                      <input type="email" id="email" name="email" autocomplete="email" required readonly
                        class="ui-input w-full pl-10 pr-4 py-3 border border-gray-300 rounded-xl bg-gray-50 text-gray-600"
                        placeholder="Email will auto-fill">
                    </div>
                  </div>
                </div>

                <!-- Password Section -->
                <div class="mb-8">
                  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <label for="password" class="block text-gray-700 font-semibold">
                      Password
                      <span class="text-red-500 ml-1">*</span>
                    </label>
                <button type="button" id="generatePassword"
                      class="ui-button ui-button-secondary text-sm">
                      <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M12.586 4.586a2 2 0 112.828 2.828l-3 3a2 2 0 01-2.828 0 1 1 0 00-1.414 1.414 4 4 0 005.656 0l3-3a4 4 0 00-5.656-5.656l-1.5 1.5a1 1 0 101.414 1.414l1.5-1.5zm-5 5a2 2 0 012.828 0 1 1 0 101.414-1.414 4 4 0 00-5.656 0l-3 3a4 4 0 105.656 5.656l1.5-1.5a1 1 0 10-1.414-1.414l-1.5 1.5a2 2 0 11-2.828-2.828l3-3z" clip-rule="evenodd" />
                      </svg>
                      Generate Strong Password
                    </button>
                  </div>

                  <div class="relative mb-4">
                    <div class="ui-field ui-field-has-icon ui-field-has-action relative">
                <div class="ui-field-icon" aria-hidden="true">
                  <i data-lucide="lock-keyhole" class="h-5 w-5" aria-hidden="true"></i>
                      </div>
                      <input type="password" id="password" name="password" autocomplete="new-password" aria-describedby="strengthText password-tips" required
                        class="ui-input w-full pl-10 pr-12 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200"
                        placeholder="Enter secure password">
                      <button type="button" id="togglePassword" aria-label="Show password" aria-pressed="false" aria-controls="password"
                        class="ui-field-action text-gray-500 hover:text-blue-600 transition-colors duration-200">
                        <i id="passwordVisibilityIcon" data-lucide="eye" class="h-5 w-5" aria-hidden="true"></i>
                      </button>
                    </div>

                    <!-- Strength Meter -->
                    <div id="strengthWrapper" class="mt-4 space-y-2">
                      <div class="flex justify-between text-sm text-gray-600">
                        <span>Password Strength</span>
                        <span id="strengthText" class="font-medium">Very Weak</span>
                      </div>
                      <div class="w-full bg-gray-200 rounded-full h-2 overflow-hidden">
                        <div id="strengthBar" class="h-full rounded-full bg-red-500 transition-all duration-500 ease-out w-0"></div>
                      </div>
                    </div>
                  </div>

                  <!-- Password Tips Card -->
                  <div id="password-tips" class="ui-form-tip rounded-xl border p-5">
                    <p class="font-semibold text-gray-800 mb-3 flex items-center gap-2">
                      <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-blue-600" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
                      </svg>
                      Tips for a secure password
                    </p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                      <div class="flex items-center gap-2">
                        <div class="w-2 h-2 rounded-full bg-blue-500"></div>
                        <span class="text-sm text-gray-700">Uppercase & lowercase letters</span>
                      </div>
                      <div class="flex items-center gap-2">
                        <div class="w-2 h-2 rounded-full bg-blue-500"></div>
                        <span class="text-sm text-gray-700">At least one symbol (# $ ! % &)</span>
                      </div>
                      <div class="flex items-center gap-2">
                        <div class="w-2 h-2 rounded-full bg-blue-500"></div>
                        <span class="text-sm text-gray-700">No dictionary words</span>
                      </div>
                      <div class="flex items-center gap-2">
                        <div class="w-2 h-2 rounded-full bg-blue-500"></div>
                        <span class="text-sm text-gray-700">Minimum 12 characters</span>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Role Selection -->
                <div class="mb-8">
                  <label for="role_id" class="block text-gray-700 font-semibold mb-3">
                    Assign Role
                    <span class="text-red-500 ml-1">*</span>
                  </label>
                  <div class="ui-field ui-field-has-icon relative">
                <div class="ui-field-icon" aria-hidden="true">
                  <i data-lucide="shield-check" class="h-5 w-5" aria-hidden="true"></i>
                    </div>
                    <select id="role_id" name="role_id" required
                      class="ui-input w-full pl-10 pr-4 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200 appearance-none bg-white">
                      <?php
                      $rolesRes = $mainConn->query("SELECT role_id, name FROM roles");
                      while($role = $rolesRes->fetch_assoc()) {
                          echo "<option value='{$role['role_id']}'>{$role['name']}</option>";
                      }
                      ?>
                    </select>
                    <div class="absolute right-3 top-3 pointer-events-none">
                      <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-400" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                      </svg>
                    </div>
                  </div>
                </div>

                <!-- Profile Image Section -->
                <div class="mb-8">
                  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <label class="block text-gray-700 font-semibold">
                      Profile Image
                      <button type="button" id="profileInfoBtn"
                              class="ml-2 text-gray-400 hover:text-blue-600 focus:outline-none transition-colors duration-200"
                              aria-label="Information">
                        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                          <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
                        </svg>
                      </button>
                    </label>
                  </div>

                  <!-- Tooltip -->
                  <div id="profileInfoNote"
                       class="hidden mb-4 bg-blue-50 border border-blue-200 text-blue-700 p-4 rounded-xl text-sm">
                    This profile image will also be used for clock-in and clock-out facial recognition purposes.
                  </div>

                  <!-- Image Upload Area -->
                  <div class="flex flex-col sm:flex-row items-start gap-6">
                    <!-- Preview -->
                    <div class="flex-shrink-0">
                      <div class="relative group">
                        <img id="profile_preview" src="<?= hr3_url() ?>/picture/placeholder.jpg"
                             class="w-32 h-32 rounded-2xl object-cover border-2 border-gray-200 shadow-lg group-hover:border-blue-300 transition-all duration-300"
                             alt="Profile Preview">
                        <div class="absolute inset-0 bg-black/0 group-hover:bg-black/20 rounded-2xl transition-all duration-300 flex items-center justify-center opacity-0 group-hover:opacity-100">
                          <span class="text-white text-sm font-medium">Preview</span>
                        </div>
                      </div>
                    </div>

                    <!-- Upload Controls -->
                    <div class="flex-1 space-y-4">
                      <!-- File Input -->
                      <div class="relative">
                        <input type="file" id="reference_image" name="reference_image" accept="image/*"
                               class="w-full border-2 border-dashed border-gray-300 hover:border-blue-400 rounded-xl p-4 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-all duration-200 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 cursor-pointer">
                      </div>

                      <!-- Camera Button -->
                    <button type="button" id="openCamera"
                              class="ui-button ui-button-secondary w-full sm:w-auto">
                        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                          <path fill-rule="evenodd" d="M4 5a2 2 0 00-2 2v8a2 2 0 002 2h12a2 2 0 002-2V7a2 2 0 00-2-2h-1.586a1 1 0 01-.707-.293l-1.121-1.121A2 2 0 0011.172 3H8.828a2 2 0 00-1.414.586L6.293 4.707A1 1 0 015.586 5H4zm6 9a3 3 0 100-6 3 3 0 000 6z" clip-rule="evenodd" />
                        </svg>
                        Capture from Camera
                      </button>
                    </div>
                  </div>
                </div>

                <!-- Submit Button -->
                <div class="pt-6 border-t border-gray-100">
               <button type="submit" id="createButton"
                          class="ui-button ui-button-primary w-full sm:w-auto">
                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                      <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                    </svg>
                    Create Employee Account
                  </button>
                </div>

                <script>
                  const form = document.querySelector('form');
                  const button = document.getElementById('createButton');

                  form.addEventListener('submit', function(e) {
                    if (!form.checkValidity()) {
                      return;
                    }
                    button.disabled = true;
                    button.innerText = 'Creating...';
                  });
                </script>

                <p class="text-sm text-gray-600 mb-4">
                  All fields marked with <span class="text-red-500">*</span> are required.
                </p>

              </form>
            </div>
          </div>
        </div>

        <!-- Camera Modal -->
        <div id="cameraModal" data-ui-modal role="dialog" aria-modal="true" aria-labelledby="cameraModalTitle" tabindex="-1"
             class="ui-modal fixed inset-0 flex items-center justify-center bg-black/70 hidden z-50 px-4 backdrop-blur-sm">
          <div class="ui-modal-panel bg-white rounded-2xl p-6 w-full max-w-lg relative shadow-2xl">
            <!-- Modal Header -->
            <div class="ui-modal-header flex items-center justify-between gap-3 mb-4">
              <h3 id="cameraModalTitle" class="text-xl font-bold text-gray-900">Capture Profile Image</h3>
              <button type="button" id="closeCamera" data-ui-modal-close aria-label="Close camera"
                      class="ui-modal-close text-gray-400 hover:text-gray-600 transition-colors duration-200">
                <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>

            <!-- Camera Feed -->
            <div class="relative mb-4">
              <video id="cameraVideo" autoplay
                     class="w-full h-64 sm:h-80 rounded-xl object-cover bg-gray-100 shadow-inner"></video>
              <div id="cameraLiveIndicator" class="hidden absolute bottom-4 left-1/2 transform -translate-x-1/2 flex items-center gap-2 text-white bg-black/50 px-3 py-1 rounded-full">
                <div class="w-2 h-2 bg-red-500 rounded-full animate-pulse"></div>
                <span class="text-sm">Live</span>
              </div>
            </div>

            <canvas id="cameraCanvas" class="hidden"></canvas>

            <p id="cameraStatus" class="text-sm mb-4" role="status" aria-live="polite"></p>
            <!-- Buttons -->
            <div class="ui-modal-footer flex flex-col sm:flex-row gap-3">
           <button type="button" id="snapBtn"
                      class="ui-button ui-button-primary flex-1">
                <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                  <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM9.555 7.168A1 1 0 008 8v4a1 1 0 001.555.832l3-2a1 1 0 000-1.664l-3-2z" clip-rule="evenodd" />
                </svg>
                Capture Photo
              </button>
              <button type="button" id="retakeBtn"
                      class="ui-button ui-button-secondary flex-1 hidden">
                Retake
              </button>
            </div>

            <!-- Cropper Container -->
            <div class="mt-6 hidden" id="cropContainer">
              <p class="text-gray-600 mb-3 text-sm">Adjust the crop area for your profile image:</p>
              <img id="cropImage" class="w-full rounded-xl shadow-inner max-h-64 object-contain">
              <div class="flex justify-end gap-3 mt-4">
                <button type="button" id="cropBtn"
                        class="ui-button ui-button-primary">
                  Use This Image
                </button>
              </div>
            </div>
          </div>
        </div>

        <script>
        // Add smooth animations
        document.addEventListener('DOMContentLoaded', function() {
          const style = document.createElement('style');
          style.textContent = `
            @keyframes scaleIn {
              from {
                opacity: 0;
                transform: scale(0.95);
              }
              to {
                opacity: 1;
                transform: scale(1);
              }
            }
            .animate-scale-in {
              animation: scaleIn 0.2s ease-out;
            }
          `;
          document.head.appendChild(style);
        });
        </script>
        <script>
          const infoBtn = document.getElementById('profileInfoBtn');
          const infoNote = document.getElementById('profileInfoNote');

          infoBtn.addEventListener('click', () => {
            infoNote.classList.toggle('hidden');
          });

          document.addEventListener('click', (e) => {
            if (!infoBtn.contains(e.target) && !infoNote.contains(e.target)) {
              infoNote.classList.add('hidden');
            }
          });
        </script>
        <script>
        const employees = [
          <?php
          $res = $empConn->query("SELECT employee_id, first_name, last_name, employee_code, personal_email
                                  FROM employees WHERE user_id IS NULL");
          $empData = [];
          while($row = $res->fetch_assoc()) {
              $empData[] = [
                  'id' => $row['employee_id'],
                  'name' => $row['first_name'] . ' ' . $row['last_name'],
                  'code' => $row['employee_code'],
                  'email' => $row['personal_email'] ?? ''
              ];
          }
          echo json_encode($empData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
          ?>
        ][0];
        </script>

        <script>
        document.addEventListener("DOMContentLoaded", () => {
          const input = document.getElementById("employeeInput");
          const suggestions = document.getElementById("suggestions");
          const hiddenId = document.getElementById("employee_id");
          const emailField = document.getElementById("email");
          let activeSuggestion = -1;
          const closeSuggestions = () => {
            suggestions.classList.add('hidden');
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            activeSuggestion = -1;
          };
          const activateSuggestion = (index) => {
            const options = [...suggestions.querySelectorAll('[role="option"]')];
            if (!options.length) return;
            activeSuggestion = (index + options.length) % options.length;
            options.forEach((option, i) => option.setAttribute('aria-selected', String(i === activeSuggestion)));
            input.setAttribute('aria-activedescendant', options[activeSuggestion].id);
            options[activeSuggestion].scrollIntoView({ block: 'nearest' });
          };

          input.addEventListener("input", function() {
            const query = this.value.toLowerCase();
            suggestions.innerHTML = "";
            activeSuggestion = -1;
            input.removeAttribute('aria-activedescendant');
            if (!query) {
              closeSuggestions();
              return;
            }

            const matches = employees.filter(e => e.name.toLowerCase().includes(query));
            if (matches.length === 0) {
              closeSuggestions();
              return;
            }

            matches.forEach((emp, index) => {
              const div = document.createElement("button");
              div.type = 'button';
              div.tabIndex = -1;
              div.id = 'employee-suggestion-' + index;
              div.setAttribute('role', 'option');
              div.setAttribute('aria-selected', 'false');
              div.textContent = `${emp.code} - ${emp.name}`;
              div.className = 'ui-combobox-option w-full text-left p-3';
              div.addEventListener("click", () => {
                input.value = `${emp.code} - ${emp.name}`;
                hiddenId.value = emp.id;
                emailField.value = emp.email;
                closeSuggestions();
              });
              suggestions.appendChild(div);
            });

            suggestions.classList.remove("hidden");
            input.setAttribute('aria-expanded', 'true');
          });

          input.addEventListener('keydown', (event) => {
            if (suggestions.classList.contains('hidden')) return;
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
              event.preventDefault();
              activateSuggestion(event.key === 'ArrowDown' ? activeSuggestion + 1 : (activeSuggestion < 0 ? 0 : activeSuggestion) - 1);
            } else if (event.key === 'Enter' && activeSuggestion >= 0) {
              event.preventDefault();
              suggestions.querySelectorAll('[role="option"]')[activeSuggestion].click();
            } else if (event.key === 'Escape' || event.key === 'Tab') {
              closeSuggestions();
            }
          });

          document.addEventListener("click", (e) => {
            if (!suggestions.contains(e.target) && e.target !== input) {
              closeSuggestions();
            }
          });
        });
        </script>
        <script>
          // Password input and buttons
          const passwordInput = document.getElementById("password");
          const togglePasswordBtn = document.getElementById("togglePassword");
          const generatePasswordBtn = document.getElementById("generatePassword");

          const strengthBar = document.getElementById("strengthBar");
          const strengthText = document.getElementById("strengthText");

          function syncPasswordVisibility() {
            const visible = passwordInput.type === 'text';
            togglePasswordBtn.setAttribute('aria-pressed', String(visible));
            togglePasswordBtn.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
            document.getElementById('passwordVisibilityIcon').setAttribute('data-lucide', visible ? 'eye-off' : 'eye');
            if (window.lucide) lucide.createIcons();
          }

          togglePasswordBtn.addEventListener("click", () => {
            passwordInput.type = passwordInput.type === 'password' ? 'text' : 'password';
            syncPasswordVisibility();
          });

          // Generate strong password
          generatePasswordBtn.addEventListener("click", () => {
            const upper = "ABCDEFGHIJKLMNOPQRSTUVWXYZ";
            const lower = "abcdefghijklmnopqrstuvwxyz";
            const numbers = "0123456789";
            const symbols = "!@#$%^&*()_+";
            const all = upper + lower + numbers + symbols;

            let newPassword = "";
            // Ensure at least one of each type
            newPassword += upper.charAt(Math.floor(Math.random() * upper.length));
            newPassword += lower.charAt(Math.floor(Math.random() * lower.length));
            newPassword += numbers.charAt(Math.floor(Math.random() * numbers.length));
            newPassword += symbols.charAt(Math.floor(Math.random() * symbols.length));

            // Fill the rest of the password randomly
            for (let i = 4; i < 14; i++) {
              newPassword += all.charAt(Math.floor(Math.random() * all.length));
            }

            // Shuffle password so first 4 chars aren't predictable
            newPassword = newPassword.split('').sort(() => 0.5 - Math.random()).join('');

            passwordInput.value = newPassword;
            passwordInput.type = "text"; // show generated password
            syncPasswordVisibility();
            checkStrength(newPassword);
          });

          // Check password strength on input
          passwordInput.addEventListener("input", (e) => {
            checkStrength(e.target.value);
          });

          function checkStrength(password) {
            let strength = 0;

            if (password.length >= 8) strength++;
            if (password.length >= 12) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[a-z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;

            const strengthPercent = (strength / 6) * 100;
            strengthBar.style.width = strengthPercent + "%";

            strengthBar.className = "h-2 rounded-full transition-all duration-500 ease-out";

            if (strength <= 2) {
              strengthBar.classList.add("bg-red-500");
              strengthText.textContent = "Weak";
              strengthText.className = "mt-1 text-sm font-medium text-red-600";
            } else if (strength <= 4) {
              strengthBar.classList.add("bg-yellow-500");
              strengthText.textContent = "Medium";
              strengthText.className = "mt-1 text-sm font-medium text-yellow-600";
            } else {
              strengthBar.classList.add("bg-green-600");
              strengthText.textContent = "Strong";
              strengthText.className = "mt-1 text-sm font-medium text-green-600";
            }
          }
        </script>

        <!-- Cropper.js -->
        <link href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.5.13/cropper.min.css" rel="stylesheet">
        <script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.5.13/cropper.min.js"></script>

        <script>
        const openCamera = document.getElementById('openCamera');
        const cameraModal = document.getElementById('cameraModal');
        const video = document.getElementById('cameraVideo');
        const liveIndicator = document.getElementById('cameraLiveIndicator');
        const canvas = document.getElementById('cameraCanvas');
        const snapBtn = document.getElementById('snapBtn');
        const closeCamera = document.getElementById('closeCamera');
        const cropContainer = document.getElementById('cropContainer');
        const cropImage = document.getElementById('cropImage');
        const cropBtn = document.getElementById('cropBtn');
        const profilePreview = document.getElementById('profile_preview');
        const fileInput = document.getElementById('reference_image');
        let stream;
        let cropper;

        // Update preview when user selects a file
        fileInput.addEventListener('change', () => {
          if (fileInput.files && fileInput.files[0]) {
            const reader = new FileReader();
            reader.onload = e => profilePreview.src = e.target.result;
            reader.readAsDataURL(fileInput.files[0]);
          }
        });

        // Open camera modal
        openCamera.addEventListener('click', async () => {
          cameraModal.classList.remove('hidden');
          liveIndicator.classList.add('hidden');
          cropContainer.classList.add('hidden');
          video.classList.remove('hidden');
          if (stream) stream.getTracks().forEach(track => track.stop());
          const cameraStatus = document.getElementById('cameraStatus');
          cameraStatus.textContent = 'Starting camera…';
          snapBtn.disabled = true;
          try {
            stream = await navigator.mediaDevices.getUserMedia({ video: true });
            if (cameraModal.classList.contains('hidden')) {
              stream.getTracks().forEach(track => track.stop());
              return;
            }
            video.srcObject = stream;
            liveIndicator.classList.remove('hidden');
            cameraStatus.textContent = '';
            snapBtn.disabled = false;
          } catch (error) {
            cameraStatus.textContent = 'Camera unavailable. Allow camera access or close this dialog and upload an image.';
          }
        });

        // Close camera modal
        closeCamera.addEventListener('click', () => {
          cameraModal.classList.add('hidden');
          liveIndicator.classList.add('hidden');
          if (stream) stream.getTracks().forEach(track => track.stop());
        });

        // Take photo
        snapBtn.addEventListener('click', () => {
          canvas.width = video.videoWidth;
          canvas.height = video.videoHeight;
          canvas.getContext('2d').drawImage(video, 0, 0);
          cropImage.src = canvas.toDataURL('image/png');

          cropContainer.classList.remove('hidden');
          video.classList.add('hidden');
          liveIndicator.classList.add('hidden');

          if (cropper) cropper.destroy();
          cropper = new Cropper(cropImage, {
            aspectRatio: 1,
            viewMode: 1,
            autoCropArea: 1,
          });
        });

        // Crop and use
        cropBtn.addEventListener('click', () => {
          const croppedCanvas = cropper.getCroppedCanvas({ width: 300, height: 300 });
          const croppedDataURL = croppedCanvas.toDataURL('image/png');

          profilePreview.src = croppedDataURL;

          // Replace file input content with cropped image
          fetch(croppedDataURL)
            .then(res => res.blob())
            .then(blob => {
              const file = new File([blob], "profile.png", { type: "image/png" });
              const dt = new DataTransfer();
              dt.items.add(file);
              fileInput.files = dt.files;
            });

          // Close modal
          cameraModal.classList.add('hidden');
          liveIndicator.classList.add('hidden');
          cropContainer.classList.add('hidden');
          video.classList.remove('hidden');
          if (stream) stream.getTracks().forEach(track => track.stop());
        });
        </script>

      </div>

      <?php else: ?>
        <!-- EMPLOYEE AREA -->
        <?php
        // Assume session stores the logged-in user's ID and role
        include __DIR__ . '/../../config/database/main.php'; // hr3_maindbhr3
        $mainConn = $conn;

        $user_id = $_SESSION['user_id'];
        $roles = $_SESSION['roles']; // 'Admin', 'Manager', or 'Employee'

        // Connect to mainDB
        include __DIR__ . '/../../config/database/main.php';

        // Only allow employees to view this page
        if ($roles !== 'Employee') {
          exit;
        }

        // Fetch employee profile using their user_id
        $stmt = $mainConn->prepare("
            SELECT u.username, u.email, up.first_name, up.last_name
            FROM users u
            JOIN user_profiles up ON u.user_id = up.user_id
            WHERE u.user_id = ?
        ");
        $stmt->bind_param("s", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $employee = $result->fetch_assoc();
        ?>

        <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-2 mb-2 max-w-lg">
            <h2 class="text-2xl font-bold mb-6 text-center">My Account</h2>

            <?php if ($employee): ?>
            <div class="space-y-4">
                <div>
                    <label class="block text-gray-700 font-semibold mb-1">Username</label>
                    <p class="p-2 border rounded bg-gray-50"><?php echo htmlspecialchars($employee['username']); ?></p>
                </div>
                <div>
                    <label class="block text-gray-700 font-semibold mb-1">Email</label>
                    <p class="p-2 border rounded bg-gray-50"><?php echo htmlspecialchars($employee['email']); ?></p>
                </div>
                <div>
                    <label class="block text-gray-700 font-semibold mb-1">First Name</label>
                    <p class="p-2 border rounded bg-gray-50"><?php echo htmlspecialchars($employee['first_name']); ?></p>
                </div>
                <div>
                    <label class="block text-gray-700 font-semibold mb-1">Last Name</label>
                    <p class="p-2 border rounded bg-gray-50"><?php echo htmlspecialchars($employee['last_name']); ?></p>
                </div>
            </div>
            <?php else: ?>
                <p class="text-center text-red-500">Your account information could not be found.</p>
            <?php endif; ?>
        </div>
      <?php endif; ?>

    </div>
  </div>
</body>
</html>
