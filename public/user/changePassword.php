<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
?>

<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include __DIR__ . '/../../config/database/main.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword     = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (!$currentPassword || !$newPassword || !$confirmPassword) {
        $message = " All fields are required";
        $messageType = "error";
    } elseif ($newPassword !== $confirmPassword) {
        $message = " New password and confirmation do not match";
        $messageType = "error";
    } elseif (strlen($newPassword) < 8) {
        $message = " Password must be at least 8 characters long";
        $messageType = "error";
    } else {
        $user_id = $_SESSION['user_id'];

        // Fetch current password
        $stmt = $conn->prepare("SELECT password_hash, email FROM users WHERE user_id = ?");
        $stmt->bind_param("s", $user_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        if (!$row || !password_verify($currentPassword, $row['password_hash'])) {
            $message = " Current password is incorrect";
            $messageType = "error";
        } else {
            // Update password in MySQL
            $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
            $updateStmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
            $updateStmt->bind_param("ss", $newHash, $user_id);

            if ($updateStmt->execute()) {
                // Every other browser is signed out and "Remember me" stops everywhere (app/Support/login_security.php).
                require_once HR3_ROOT . '/app/Support/login_security.php';
                hr3_auth_after_password_change($conn, $user_id, true);
                $message = "Password changed successfully. Your other sessions were signed out. You will be logged out in 5 seconds.";
                $messageType = "success";

                // Sign out after 5 seconds: a POST with the form token (assets/js/csrf.js, app/Support/csrf_guard.php).
                $logoutRedirect = json_encode(hr3_url('logout.php'));
                echo "<script>
                    setTimeout(function() {
                        if (window.HR3Csrf) window.HR3Csrf.post({$logoutRedirect}, {});
                        else window.location.href = {$logoutRedirect};
                    }, 5000);
                </script>";
            } else {
                $message = " Failed to update password. Please try again.";
                $messageType = "error";
            }
            $updateStmt->close();
        }
        $stmt->close();
    }
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>User Management | Change Password</title>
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
  <div class="flex h-full">
    <!-- Sidebar -->
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
      <main class="p-6 space-y-4">
        <!-- Header -->
        <div class="flex items-center justify-between border-b">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Change Password</h2>

          <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
        </div>

        <?php include __DIR__ . '/userNavbar.php'; ?>

        <div class="page-panel bg-white shadow-md rounded-2xl p-6 w-full mx-auto mt-6 mb-6">
          <?php if ($message): ?>
            <div class="p-4 mb-6 rounded-lg <?= $messageType === 'success' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>">
              <?= htmlspecialchars($message) ?>
            </div>
          <?php endif; ?>

          <form method="POST" action="" id="passwordForm">
            <!-- Current Password -->
            <div class="mb-6">
              <label for="current_password" class="block mb-2 text-gray-700 font-semibold">Current Password <span class="text-red-500" aria-hidden="true">*</span></label>
              <div class="ui-field ui-field-has-icon ui-field-has-action relative">
                <div class="ui-field-icon" aria-hidden="true">
                  <i data-lucide="lock-keyhole" class="h-5 w-5" aria-hidden="true"></i>
                </div>
                <input type="password" id="current_password" name="current_password" autocomplete="current-password" placeholder="Enter your current password" required
                  class="ui-input w-full pl-10 pr-12 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200">
                <button type="button" aria-label="Show current password" aria-pressed="false" aria-controls="current_password" onclick="togglePassword('current_password', 'toggleCurrentEye')"
                  class="ui-field-action text-gray-500 hover:text-blue-600 transition-colors duration-200">
                  <i id="toggleCurrentEye" aria-hidden="true" data-lucide="eye" class="h-5 w-5"></i>
                </button>
              </div>
            </div>

            <!-- New Password Section -->
            <div class="mb-8">
              <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <label for="new_password" class="block text-gray-700 font-semibold">
                  New Password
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
                  <input type="password" id="new_password" name="new_password" autocomplete="new-password" aria-describedby="strengthText password-tips" required
                    class="ui-input w-full pl-10 pr-12 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200"
                    placeholder="Enter secure password">
                  <button type="button" aria-label="Show new password" aria-pressed="false" aria-controls="new_password" onclick="togglePassword('new_password', 'toggleNewEye')"
                    class="ui-field-action text-gray-500 hover:text-blue-600 transition-colors duration-200">
                    <i id="toggleNewEye" aria-hidden="true" data-lucide="eye" class="h-5 w-5"></i>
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
              <div id="password-tips" class="ui-form-tip rounded-xl border p-5 mb-6">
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

            <!-- Confirm New Password -->
            <div class="mb-8">
              <label for="confirm_password" class="block mb-2 text-gray-700 font-semibold">Confirm New Password <span class="text-red-500" aria-hidden="true">*</span></label>
              <div class="ui-field ui-field-has-icon ui-field-has-action relative">
                <div class="ui-field-icon" aria-hidden="true">
                  <i data-lucide="lock-keyhole" class="h-5 w-5" aria-hidden="true"></i>
                </div>
                <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" aria-describedby="confirmMessage" placeholder="Confirm your new password" required
                  class="ui-input w-full pl-10 pr-12 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200">
                <button type="button" aria-label="Show confirmed password" aria-pressed="false" aria-controls="confirm_password" onclick="togglePassword('confirm_password', 'toggleConfirmEye')"
                  class="ui-field-action text-gray-500 hover:text-blue-600 transition-colors duration-200">
                  <i id="toggleConfirmEye" aria-hidden="true" data-lucide="eye" class="h-5 w-5"></i>
                </button>
              </div>
              <div id="confirmMessage" class="mt-2 text-sm" aria-live="polite"></div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
              <button type="button" id="toggleAllPasswordsBtn" class="ui-button ui-button-secondary" aria-pressed="false" aria-controls="current_password new_password confirm_password" onclick="toggleAllPasswords()">
                <i id="toggleAllEye" data-lucide="eye" class="h-5 w-5" aria-hidden="true"></i>
                <span id="toggleAllLabel">Show all passwords</span>
              </button>

              <button type="submit" class="ui-button ui-button-primary">
                Change Password
              </button>
            </div>
          </form>

          <script>
            // Password input and buttons
            const passwordInput = document.getElementById("new_password");
            const confirmInput = document.getElementById("confirm_password");
            const generatePasswordBtn = document.getElementById("generatePassword");

            const strengthBar = document.getElementById("strengthBar");
            const strengthText = document.getElementById("strengthText");
            const confirmMessage = document.getElementById("confirmMessage");

            // Keep visibility controls in sync after a field toggle or generation.
            function syncPasswordVisibility() {
              const fields = [
                ['current_password', 'toggleCurrentEye', 'current password'],
                ['new_password', 'toggleNewEye', 'new password'],
                ['confirm_password', 'toggleConfirmEye', 'confirmed password']
              ];
              fields.forEach(([inputId, iconId, label]) => {
                const input = document.getElementById(inputId);
                const icon = document.getElementById(iconId);
                const button = icon.closest('button');
                const visible = input.type === 'text';
                icon.setAttribute('data-lucide', visible ? 'eye-off' : 'eye');
                button.setAttribute('aria-pressed', String(visible));
                button.setAttribute('aria-label', (visible ? 'Hide ' : 'Show ') + label);
              });
              const allVisible = fields.every(([id]) => document.getElementById(id).type === 'text');
              document.getElementById('toggleAllPasswordsBtn').setAttribute('aria-pressed', String(allVisible));
              document.getElementById('toggleAllLabel').textContent = allVisible ? 'Hide all passwords' : 'Show all passwords';
              document.getElementById('toggleAllEye').setAttribute('data-lucide', allVisible ? 'eye-off' : 'eye');
              if (window.lucide) lucide.createIcons();
            }

            function togglePassword(inputId) {
              const input = document.getElementById(inputId);
              input.type = input.type === 'password' ? 'text' : 'password';
              syncPasswordVisibility();
              if (inputId === 'new_password' && input.value) checkStrength(input.value);
            }

            function toggleAllPasswords() {
              const fields = ['current_password', 'new_password', 'confirm_password'];
              const anyHidden = fields.some(id => document.getElementById(id).type === 'password');
              fields.forEach(id => { document.getElementById(id).type = anyHidden ? 'text' : 'password'; });
              syncPasswordVisibility();
            }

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

              // Fill the rest of the password randomly (total 12-16 chars)
              const targetLength = 12 + Math.floor(Math.random() * 5);
              for (let i = 4; i < targetLength; i++) {
                newPassword += all.charAt(Math.floor(Math.random() * all.length));
              }

              // Shuffle password so first 4 chars aren't predictable
              newPassword = newPassword.split('').sort(() => 0.5 - Math.random()).join('');

              passwordInput.value = newPassword;
              confirmInput.value = newPassword; // auto fill confirm password

              // Show generated password
              passwordInput.type = "text";
              confirmInput.type = "text";

              syncPasswordVisibility();

              checkStrength(newPassword);
              updateConfirmMessage();
            });

            // Check password strength on input
            passwordInput.addEventListener("input", (e) => {
              checkStrength(e.target.value);
              confirmInput.value = ""; // clear confirm field if typing manually
              updateConfirmMessage();
            });

            // Check password confirmation
            confirmInput.addEventListener("input", updateConfirmMessage);

            function updateConfirmMessage() {
              const password = passwordInput.value;
              const confirm = confirmInput.value;

              if (!password && !confirm) {
                confirmInput.removeAttribute('aria-invalid');
                confirmMessage.textContent = "";
                confirmMessage.className = "mt-2 text-sm";
                return;
              }

              if (!confirm) {
                confirmInput.removeAttribute('aria-invalid');
                confirmMessage.textContent = "Please confirm your password";
                confirmMessage.className = "mt-2 text-sm text-yellow-600";
                return;
              }

              if (password === confirm) {
                confirmInput.removeAttribute('aria-invalid');
                confirmMessage.textContent = "✓ Passwords match";
                confirmMessage.className = "mt-2 text-sm text-green-600 font-medium";
              } else {
                confirmInput.setAttribute('aria-invalid', 'true');
                confirmMessage.textContent = "✗ Passwords do not match";
                confirmMessage.className = "mt-2 text-sm text-red-600 font-medium";
              }
            }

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

              strengthBar.className = "h-full rounded-full transition-all duration-500 ease-out";

              if (strength <= 2) {
                strengthBar.classList.add("bg-red-500");
                strengthText.textContent = "Weak";
                strengthText.className = "font-medium text-red-600";
              } else if (strength <= 4) {
                strengthBar.classList.add("bg-yellow-500");
                strengthText.textContent = "Medium";
                strengthText.className = "font-medium text-yellow-600";
              } else {
                strengthBar.classList.add("bg-green-600");
                strengthText.textContent = "Strong";
                strengthText.className = "font-medium text-green-600";
              }
            }

            // Form validation
            document.getElementById('passwordForm').addEventListener('submit', function(e) {
              const newPass = passwordInput.value;
              const confirmPass = confirmInput.value;

              if (newPass !== confirmPass) {
                e.preventDefault();
                confirmInput.setAttribute('aria-invalid', 'true');
                confirmMessage.textContent = "✗ Please ensure passwords match before submitting";
                confirmMessage.className = "mt-2 text-sm text-red-600 font-medium";
                confirmInput.focus();
              }
            });

            // Initialize
            lucide.createIcons();
          </script>
        </div>
      </main>
    </div>
  </div>
</body>
</html>
