<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>

<?php
session_start();
include __DIR__ . '/../dbconnection/mainDb.php';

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
                $message = "Password changed successfully. You will be logged out in 5 seconds.";
                $messageType = "success";

                // Destroy session after 5 seconds
                echo "<script>
                    setTimeout(function() {
                        window.location.href = '/public_html/logout.php?logout=1';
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

<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>User Management | Change Password</title>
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
  <div class="flex h-full">
    <!-- Sidebar -->
    <?php include '../sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
      <main class="p-6 space-y-4">
        <!-- Header -->
        <div class="flex items-center justify-between border-b">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Change Password</h2>

          <?php include '../profile.php'; ?>
        </div>

        <?php include 'userNavbar.php'; ?>

        <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">
          <?php if ($message): ?>
            <div class="p-4 mb-6 rounded-lg <?= $messageType === 'success' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>">
              <?= htmlspecialchars($message) ?>
            </div>
          <?php endif; ?>

          <form method="POST" action="" id="passwordForm">
            <!-- Current Password -->
            <div class="mb-6">
              <label class="block mb-2 text-gray-700 font-semibold">Current Password:</label>
              <div class="relative">
                <div class="absolute left-3 top-3 text-gray-400">
                  <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
                  </svg>
                </div>
                <input type="password" id="current_password" name="current_password" placeholder="Enter your current password" required
                  class="w-full pl-10 pr-12 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200">
                <button type="button" onclick="togglePassword('current_password', 'toggleCurrentEye')"
                  class="absolute right-3 top-3 text-gray-500 hover:text-blue-600 transition-colors duration-200">
                  <i id="toggleCurrentEye" data-lucide="eye" class="h-5 w-5"></i>
                </button>
              </div>
            </div>

            <!-- New Password Section -->
            <div class="mb-8">
              <div class="flex items-center justify-between mb-4">
                <label class="block text-gray-700 font-semibold">
                  New Password
                  <span class="text-red-500 ml-1">*</span>
                </label>
                <button type="button" id="generatePassword"
                  class="text-sm bg-gradient-to-r from-blue-600 to-blue-700 hover:from-blue-700 hover:to-blue-800 text-white px-4 py-2 rounded-lg transition-all duration-200 shadow-sm hover:shadow-md flex items-center gap-2">
                  <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M12.586 4.586a2 2 0 112.828 2.828l-3 3a2 2 0 01-2.828 0 1 1 0 00-1.414 1.414 4 4 0 005.656 0l3-3a4 4 0 00-5.656-5.656l-1.5 1.5a1 1 0 101.414 1.414l1.5-1.5zm-5 5a2 2 0 012.828 0 1 1 0 101.414-1.414 4 4 0 00-5.656 0l-3 3a4 4 0 105.656 5.656l1.5-1.5a1 1 0 10-1.414-1.414l-1.5 1.5a2 2 0 11-2.828-2.828l3-3z" clip-rule="evenodd" />
                  </svg>
                  Generate Strong Password
                </button>
              </div>

              <div class="relative mb-4">
                <div class="relative">
                  <div class="absolute left-3 top-3 text-gray-400">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                      <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
                    </svg>
                  </div>
                  <input type="password" id="new_password" name="new_password" required
                    class="w-full pl-10 pr-12 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200"
                    placeholder="Enter secure password">
                  <button type="button" onclick="togglePassword('new_password', 'toggleNewEye')"
                    class="absolute right-3 top-3 text-gray-500 hover:text-blue-600 transition-colors duration-200">
                    <i id="toggleNewEye" data-lucide="eye" class="h-5 w-5"></i>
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
              <div class="bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-5 mb-6">
                <p class="font-semibold text-gray-800 mb-3 flex items-center gap-2">
                  <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-blue-600" viewBox="0 0 20 20" fill="currentColor">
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
              <label class="block mb-2 text-gray-700 font-semibold">Confirm New Password:</label>
              <div class="relative">
                <div class="absolute left-3 top-3 text-gray-400">
                  <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
                  </svg>
                </div>
                <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm your new password" required
                  class="w-full pl-10 pr-12 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200">
                <button type="button" onclick="togglePassword('confirm_password', 'toggleConfirmEye')"
                  class="absolute right-3 top-3 text-gray-500 hover:text-blue-600 transition-colors duration-200">
                  <i id="toggleConfirmEye" data-lucide="eye" class="h-5 w-5"></i>
                </button>
              </div>
              <div id="confirmMessage" class="mt-2 text-sm"></div>
            </div>

            <div class="flex items-center justify-between">
              <div class="flex items-center cursor-pointer" onclick="toggleAllPasswords()">
                <i id="toggleAllEye" data-lucide="eye" class="mr-2 h-5 w-5"></i>
                <span>Show/Hide All Passwords</span>
              </div>
              
              <button type="submit" class="bg-gray-800 hover:bg-gray-900 text-white hover:text-yellow-500 px-6 py-3 rounded-lg transition-all duration-200 shadow-sm hover:shadow-md">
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

            // Individual password toggle
            function togglePassword(inputId, iconId) {
              const input = document.getElementById(inputId);
              const icon = document.getElementById(iconId);
              const isPassword = input.type === "password";
              input.type = isPassword ? "text" : "password";
              
              // Update icon
              icon.setAttribute('data-lucide', isPassword ? 'eye-off' : 'eye');
              lucide.createIcons();
              
              // If toggling new password, check strength
              if (inputId === 'new_password' && input.value) {
                checkStrength(input.value);
              }
            }

            // Toggle all passwords
            function toggleAllPasswords() {
              const fields = ['current_password', 'new_password', 'confirm_password'];
              const eyeIcon = document.getElementById('toggleAllEye');
              let anyHidden = fields.some(id => document.getElementById(id).type === 'password');

              fields.forEach(id => {
                document.getElementById(id).type = anyHidden ? 'text' : 'password';
              });

              // Update all toggle icons
              ['toggleCurrentEye', 'toggleNewEye', 'toggleConfirmEye'].forEach(iconId => {
                const icon = document.getElementById(iconId);
                if (icon) {
                  icon.setAttribute('data-lucide', anyHidden ? 'eye-off' : 'eye');
                }
              });

              eyeIcon.setAttribute('data-lucide', anyHidden ? 'eye-off' : 'eye');
              lucide.createIcons();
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
              
              // Update icons
              ['toggleNewEye', 'toggleConfirmEye'].forEach(iconId => {
                const icon = document.getElementById(iconId);
                if (icon) icon.setAttribute('data-lucide', 'eye-off');
              });
              lucide.createIcons();
              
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
                confirmMessage.textContent = "";
                confirmMessage.className = "mt-2 text-sm";
                return;
              }
              
              if (!confirm) {
                confirmMessage.textContent = "Please confirm your password";
                confirmMessage.className = "mt-2 text-sm text-yellow-600";
                return;
              }
              
              if (password === confirm) {
                confirmMessage.textContent = "✓ Passwords match";
                confirmMessage.className = "mt-2 text-sm text-green-600 font-medium";
              } else {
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