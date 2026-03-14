<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set timezone FIRST
date_default_timezone_set('Asia/Manila');

session_start();
include __DIR__ . '/../dbconnection/mainDb.php';

// Load PHPMailer
require __DIR__ . '/../vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Load environment variables
function loadEnv($path) {
    if (!file_exists($path)) return false;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (!$line || strpos($line, '#') === 0) continue;
        
        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value);
            $value = preg_replace('/^["\'](.*)["\']$/', '$1', $value);
            putenv($name . "=" . $value);
            $_ENV[$name] = $value;
        }
    }
    return true;
}

// Try multiple paths for .env
$envPaths = [
    __DIR__ . '/../.env',
    __DIR__ . '/../../.env',
    __DIR__ . '/../../../.env',
    dirname(__DIR__, 3) . '/.env',
];

$envLoaded = false;
foreach ($envPaths as $path) {
    if (file_exists($path)) {
        $envLoaded = loadEnv($path);
        break;
    }
}

// Get email configuration
$mailHost = $_ENV['MAIL_HOST'] ?? getenv('MAIL_HOST');
$mailUsername = $_ENV['MAIL_USERNAME'] ?? getenv('MAIL_USERNAME');
$mailPassword = $_ENV['MAIL_PASSWORD'] ?? getenv('MAIL_PASSWORD');
$mailPort = $_ENV['MAIL_PORT'] ?? getenv('MAIL_PORT') ?: 587;
$mailFromName = $_ENV['MAIL_FROM_NAME'] ?? getenv('MAIL_FROM_NAME') ?: 'ATIERA System';

// ---- Initial state ----
$message = '';
$messageType = '';
$showResetForm = false;
$showRequestForm = true;

// ---- Token validation functions ----
function generateToken($length = 32) {
    return bin2hex(random_bytes($length));
}

function savePasswordResetToken($conn, $email, $token) {
    $expires = date('Y-m-d H:i:s', time() + 3600);
    
    // Clear any old tokens first
    $stmt = $conn->prepare("UPDATE users SET verification_token = NULL, verification_expires = NULL WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->close();
    
    // Save new token
    $stmt = $conn->prepare("UPDATE users SET verification_token = ?, verification_expires = ? WHERE email = ?");
    $stmt->bind_param("sss", $token, $expires, $email);
    
    if ($stmt->execute()) {
        $stmt->close();
        return $token;
    }
    
    $stmt->close();
    return false;
}

function validateResetToken($conn, $token) {
    // Validate token and check expiration
    $stmt = $conn->prepare("SELECT email, verification_expires FROM users WHERE verification_token = ?");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        $expires = strtotime($user['verification_expires']);
        $now = time();
        
        if ($expires > $now) {
            $stmt->close();
            return $user['email'];
        } else {
            // Token expired, clean it up
            $cleanupStmt = $conn->prepare("UPDATE users SET verification_token = NULL, verification_expires = NULL WHERE verification_token = ?");
            $cleanupStmt->bind_param("s", $token);
            $cleanupStmt->execute();
            $cleanupStmt->close();
        }
    }
    
    $stmt->close();
    return false;
}

// ---- Send reset email function ----
function sendResetEmail($email, $token) {
    global $mailHost, $mailUsername, $mailPassword, $mailPort, $mailFromName, $conn;
    
    if (empty($mailHost) || empty($mailUsername) || empty($mailPassword)) {
        return ['success' => false, 'error' => 'Email configuration is incomplete'];
    }
    
    // Get base URL
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
    $host = $_SERVER['HTTP_HOST'];
    $scriptPath = dirname($_SERVER['SCRIPT_NAME']);
    $baseUrl = $protocol . "://" . $host . rtrim($scriptPath, '/');
    
    $resetLink = $baseUrl . "/forgotPassword.php?token=" . urlencode($token);
    
    try {
        // Get user info
        $stmt = $conn->prepare("SELECT username FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $username = $user['username'] ?? 'User';
        $stmt->close();
        
        // Create PHPMailer instance
        $mail = new PHPMailer(true);
        
        // SMTP configuration
        $mail->isSMTP();
        $mail->Host       = $mailHost;
        $mail->SMTPAuth   = true;
        $mail->Username   = $mailUsername;
        $mail->Password   = $mailPassword;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = (int)$mailPort;
        $mail->Timeout    = 30;
        
        // Sender and recipient
        $mail->setFrom($mailUsername, $mailFromName);
        $mail->addAddress($email);
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = 'Password Reset Request - ATIERA';
        
        $htmlBody = "
        <?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #1b2f73 0%, #0f1c49 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
                .button { display: inline-block; background: linear-gradient(135deg, #1b2f73 0%, #0f1c49 100%); color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px; font-weight: bold; margin: 20px 0; }
                .code { font-size: 16px; background: #f1f1f1; padding: 15px; border-radius: 5px; word-break: break-all; margin: 20px 0; font-family: monospace; }
                .footer { margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd; color: #777; font-size: 12px; text-align: center; }
                .warning { color: #ff9800; font-weight: bold; }
                .info { background: #e8f4fd; border-left: 4px solid #2196F3; padding: 15px; margin: 20px 0; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>🔐 Password Reset Request</h1>
                </div>
                <div class='content'>
                    <p>Hello <strong>" . htmlspecialchars($username) . "</strong>,</p>
                    
                    <p>We received a request to reset your password for your ATIERA account. If you didn't make this request, you can safely ignore this email.</p>
                    
                    <div class='info'>
                        <strong>Click the button below to reset your password:</strong>
                    </div>
                    
                    <div style='text-align: center; margin: 30px 0;'>
                        <a href='$resetLink' class='button'>Reset Your Password</a>
                    </div>
                    
                    <p>Or copy and paste this link into your browser:</p>
                    <div class='code'>$resetLink</div>
                    
                    <p class='warning'>⚠️ This reset link will expire in 1 hour for security reasons.</p>
                    
                    <div class='info'>
                        <strong>Security Tips:</strong>
                        <ul>
                            <li>Never share your password with anyone</li>
                            <li>Use a strong, unique password</li>
                            <li>Enable two-factor authentication if available</li>
                        </ul>
                    </div>
                    
                    <div class='footer'>
                        <p>This is an automated message from ATIERA Hotel & Restaurant System.</p>
                        <p>© " . date('Y') . " ATIERA BSIT 4101 CLUSTER 1. All rights reserved.</p>
                    </div>
                </div>
            </div>
        </body>
        </html>
        ";
        
        $mail->Body = $htmlBody;
        
        $plainBody = "Password Reset Request\n\n";
        $plainBody .= "Hello $username,\n\n";
        $plainBody .= "Click this link to reset your password:\n";
        $plainBody .= "$resetLink\n\n";
        $plainBody .= "This link expires in 1 hour.\n\n";
        $plainBody .= "If you didn't request this, please ignore this email.\n";
        
        $mail->AltBody = $plainBody;
        
        // Send email
        $mail->send();
        return ['success' => true];
        
    } catch (Exception $e) {
        error_log("Email error: " . $e->getMessage());
        return ['success' => false, 'error' => 'Mailer Error: ' . $e->getMessage()];
    }
}

// ---- Process requests (ORDER IS IMPORTANT) ----

// 1. PROCESS RESET FORM (POST)
if (isset($_POST['reset_password'])) {

    $token = $_POST['oobCode'] ?? ($_SESSION['reset_token'] ?? '');
    $newPassword = trim($_POST['new_password'] ?? '');
    $confirmPassword = trim($_POST['confirm_password'] ?? '');

    if (empty($token)) {
        $message = "❌ Reset token missing. Please request a new reset link.";
        $messageType = "error";
        $showRequestForm = true;
        $showResetForm = false;
    }
    elseif (empty($newPassword) || empty($confirmPassword)) {
        $message = "❌ Please fill in all fields.";
        $messageType = "error";
        $showResetForm = true;
        $showRequestForm = false;
    }
    elseif ($newPassword !== $confirmPassword) {
        $message = "❌ Passwords do not match.";
        $messageType = "error";
        $showResetForm = true;
        $showRequestForm = false;
    }
    elseif (strlen($newPassword) < 8) {
        $message = "❌ Password must be at least 8 characters.";
        $messageType = "error";
        $showResetForm = true;
        $showRequestForm = false;
    }
    else {
        $email = validateResetToken($conn, $token);

        if ($email) {
            $newHash = password_hash($newPassword, PASSWORD_BCRYPT);

            $stmt = $conn->prepare("
                UPDATE users 
                SET password_hash = ?, verification_token = NULL, verification_expires = NULL 
                WHERE email = ?
            ");
            $stmt->bind_param("ss", $newHash, $email);

            if ($stmt->execute()) {
                $stmt->close();

                unset($_SESSION['reset_token']);
                unset($_SESSION['reset_email']);

                $message = "✅ Password updated successfully! You can now log in.";
                $messageType = "success";
                $showResetForm = false;
                $showRequestForm = false;
            } else {
                $message = "❌ Database error while updating password.";
                $messageType = "error";
                $showResetForm = true;
                $showRequestForm = false;
            }
        } else {
            $message = "❌ Reset token expired or invalid.";
            $messageType = "error";
            $showRequestForm = true;
            $showResetForm = false;
        }
    }
}


// 2. TOKEN FROM EMAIL LINK (GET)
elseif (isset($_GET['token'])) {

    $token = trim($_GET['token']);
    $email = validateResetToken($conn, $token);

    if ($email) {
        $_SESSION['reset_token'] = $token;
        $_SESSION['reset_email'] = $email;

        $showResetForm = true;
        $showRequestForm = false;
        $message = "✅ Valid reset link. Please enter your new password.";
        $messageType = "success";
    } else {
        $message = "❌ Invalid or expired reset link.";
        $messageType = "error";
        $showRequestForm = true;
        $showResetForm = false;
    }
}


// 3. SEND RESET LINK
elseif (isset($_POST['send_reset'])) {

    $email = trim($_POST['email'] ?? '');

    if (!$email) {
        $message = "❌ Please enter your email.";
        $messageType = "error";
        $showRequestForm = true;
    } else {

        $stmt = $conn->prepare("SELECT user_id FROM users WHERE email=? AND is_active=1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if (!$user) {
            $message = "❌ No active user found with that email.";
            $messageType = "error";
            $showRequestForm = true;
        } else {
            $token = generateToken();
            $saved = savePasswordResetToken($conn, $email, $token);

            if ($saved) {
                $send = sendResetEmail($email, $token);

                if ($send['success']) {
                    $message = "✅ Reset link sent! Check your email.";
                    $messageType = "success";
                    $showRequestForm = false;
                } else {
                    $message = "❌ Failed to send email.";
                    $messageType = "error";
                    $showRequestForm = true;
                }
            } else {
                $message = "❌ Failed to save reset token.";
                $messageType = "error";
                $showRequestForm = true;
            }
        }
    }
}

// 4. DEFAULT
else {
    $showRequestForm = true;
    $showResetForm = false;
}

// Get theme from localStorage/cookie
$theme = 'light';
if (isset($_COOKIE['theme'])) {
    $theme = $_COOKIE['theme'];
}
?>
<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth <?php echo $theme === 'dark' ? 'dark' : ''; ?>">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1"/>
<title>ATIERA — Password Recovery</title>
<link rel="icon" href="/public_html/picture/logo2.png">
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">

<style>
  :root{
    --blue-600:#1b2f73; --blue-700:#15265e; --blue-800:#0f1c49; --blue-a:#2342a6;
    --gold:#d4af37; --ink:#0f172a; --muted:#64748b;
    --ring:0 0 0 3px rgba(35,66,166,.28);
    --card-bg: rgba(255,255,255,.95); --card-border: rgba(226,232,240,.9);
    --wm-opa-light:.35; --wm-opa-dark:.55;
  }
  @media (prefers-color-scheme: dark){ :root{ --ink:#e5e7eb; --muted:#9ca3af; } }

  body{
    min-height:100svh; margin:0; color:var(--ink);
    background:
      radial-gradient(70% 60% at 8% 10%, rgba(255,255,255,.18) 0, transparent 60%),
      radial-gradient(40% 40% at 100% 0%, rgba(212,175,55,.08) 0, transparent 40%),
      linear-gradient(140deg, rgba(15,28,73,1) 50%, rgba(255,255,255,1) 50%);
  }
  html.dark body{
    background:
      radial-gradient(70% 60% at 8% 10%, rgba(212,175,55,.08) 0, transparent 60%),
      radial-gradient(40% 40% at 100% 0%, rgba(212,175,55,.12) 0, transparent 40%),
      linear-gradient(140deg, rgba(7,12,38,1) 50%, rgba(11,21,56,1) 50%);
    color:#e5e7eb;
  }

  .bg-watermark{ position:fixed; inset:0; z-index:-1; display:grid; place-items:center; pointer-events:none; }
  .bg-watermark img{
    width:min(820px,70vw); max-height:68vh; object-fit:contain; opacity:var(--wm-opa-light);
    filter: drop-shadow(0 0 26px rgba(255,255,255,.40)) drop-shadow(0 14px 34px rgba(0,0,0,.25));
    transition:opacity .25s ease, filter .25s ease, transform .6s ease;
  }
  html.dark .bg-watermark img{
    opacity:var(--wm-opa-dark);
    filter: drop-shadow(0 0 34px rgba(255,255,255,.55)) drop-shadow(0 16px 40px rgba(0,0,0,.30));
  }

  .card{
    background:var(--card-bg); -webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px);
    border:1px solid var(--card-border); border-radius:18px; box-shadow:0 16px 48px rgba(2,6,23,.18);
  }
  html.dark .card{ background:rgba(17,24,39,.92); border-color:rgba(71,85,105,.55); box-shadow:0 16px 48px rgba(0,0,0,.5); }
  
  /* Fix autofill colors in dark mode */
  html.dark input:-webkit-autofill,
  html.dark input:-webkit-autofill:hover,
  html.dark input:-webkit-autofill:focus,
  html.dark input:-webkit-autofill:active {
    -webkit-box-shadow: 0 0 0 1000px #0b1220 inset !important;
    -webkit-text-fill-color: #e5e7eb !important;
    caret-color: #e5e7eb;
    transition: background-color 9999s ease-in-out 0s;
  }

  .btn{
    width:100%; display:inline-flex; align-items:center; justify-content:center; gap:.6rem;
    background:linear-gradient(180deg, var(--blue-600), var(--blue-800));
    color:#fff; font-weight:800; border-radius:14px; padding:.95rem 1rem; border:1px solid rgba(255,255,255,.06);
    transition:transform .08s ease, filter .15s ease, box-shadow .2s ease; box-shadow:0 8px 18px rgba(2,6,23,.18);
  }
  .btn:hover{ filter:saturate(1.08); box-shadow:0 12px 26px rgba(2,6,23,.26); }
  .btn:active{ transform:translateY(1px) scale(.99); }
  
  /* Input styling for dark mode */
  html.dark input[type="text"],
  html.dark input[type="email"],
  html.dark input[type="password"] {
    background: #0b1220;
    border-color: #243041;
    color: #e5e7eb;
  }
  
  html.dark input[type="text"]:focus,
  html.dark input[type="email"]:focus,
  html.dark input[type="password"]:focus {
    border-color: var(--blue-a);
    box-shadow: var(--ring);
    background: #0b1220;
  }
  
  html.dark input::placeholder {
    color: #94a3b8;
  }
</style>
</head>

<body class="grid md:grid-cols-2 gap-0 place-items-center p-6 md:p-10">

<!-- Watermark -->
<div class="bg-watermark" aria-hidden="true">
    <img src="/public_html/picture/logo.png" alt="ATIERA watermark" id="wm">
</div>

<!-- Left panel -->
<section class="hidden md:flex w-full h-full items-center justify-center">
    <div class="max-w-lg text-white px-6">
      <img src="/public_html/picture/logo.png" alt="ATIERA" class="w-56 mb-6 drop-shadow-xl select-none" draggable="false">
      <h1 class="text-4xl font-extrabold leading-tight tracking-tight">
        ATIERA <span style="color:var(--gold)">HOTEL & RESTAURANT</span> HR3 <br>
      </h1>
      <p class="mt-4 text-white/90 text-lg">Secure • Fast • Intuitive</p>
    </div>
</section>

<!-- Right panel - Main UI -->
<main class="w-full max-w-md mx-auto">
<div class="card p-6 sm:p-8">

  <!-- Add Dark Mode Toggle Button -->
  <div class="flex items-center justify-between mb-4">
    <h3 class="text-xl font-bold text-slate-600 dark:text-slate-400 mb-0">Password Recovery</h3>
    <button id="modeBtn" class="px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-700 text-sm hover:bg-white/60 dark:hover:bg-slate-800" aria-pressed="false" title="Toggle dark mode">🌓</button>
  </div>

  <?php if ($message): ?>
    <div class="<?= $messageType === 'success'
                  ? 'bg-green-100 dark:bg-green-900/30 border-green-300 dark:border-green-700 text-green-700 dark:text-green-300'
                  : 'bg-red-100 dark:bg-red-900/30 border-red-300 dark:border-red-700 text-red-700 dark:text-red-300' ?> 
                p-3 rounded mb-4 border">
      <?= $message ?>
    </div>
  <?php endif; ?>

  <?php if ($showResetForm): ?>
    <!-- SIMPLIFIED Reset Form -->
    <form method="POST" id="resetForm">
      <input type="hidden" name="oobCode" value="<?= isset($_SESSION['reset_token']) ? htmlspecialchars($_SESSION['reset_token']) : '' ?>">

      <div class="mb-8">
        <div class="flex items-center justify-between mb-4">
          <label class="block text-gray-900 dark:text-gray-300 font-semibold">
            New Password <span class="text-red-500 ml-1">*</span>
          </label>
        </div>

        <!-- New Password -->
        <div class="relative mb-4">
          <div class="relative">
            <input type="password" id="password" name="new_password" required
              class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200 text-black dark:text-white dark:bg-gray-900 placeholder:text-gray-500 dark:placeholder:text-gray-400"
              placeholder="Enter new password (min 8 characters)">
          </div>
        </div>

        <!-- Confirm Password -->
        <label class="block text-gray-900 dark:text-gray-300 font-semibold mb-2">Confirm Password <span class="text-red-500 ml-1">*</span></label>
        <input type="password" id="confirm_password" name="confirm_password" required
          class="w-full border border-gray-300 dark:border-gray-600 p-3 rounded-xl mb-4 focus:ring-2 focus:ring-blue-500 text-black dark:text-white dark:bg-gray-900 placeholder:text-gray-500 dark:placeholder:text-gray-400"
          placeholder="Re-enter password">

        <div class="bg-blue-50 dark:bg-blue-900/20 rounded-xl border border-blue-100 dark:border-blue-800 p-4 mt-4">
          <p class="font-semibold text-black dark:text-white mb-2 flex items-center gap-2">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-blue-600 dark:text-blue-400" viewBox="0 0 20 20" fill="currentColor">
              <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
            </svg>
            Password Requirements
          </p>
          <ul class="text-sm text-black dark:text-gray-300 list-disc pl-5">
            <li>Minimum 8 characters</li>
            <li>Include uppercase and lowercase letters</li>
            <li>Include at least one number</li>
          </ul>
        </div>
      </div>

      <button type="submit" name="reset_password" class="w-full btn mt-4">Reset Password</button>
    </form>
    
    <a href="/public_html/user/forgotPassword.php" class="block text-center mt-4 py-3 text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-300 font-medium">
      Request New Link
    </a>

  <?php elseif ($showRequestForm): ?>
    <!-- Request Reset Link Form -->
    <form method="POST" class="space-y-6">
      <div class="mb-4">
        <p class="text-gray-600 dark:text-gray-400 mb-4">Enter your email address and we'll send you a password reset link.</p>
        
        <div class="relative">
          <div class="absolute left-3 top-3 text-gray-400 dark:text-gray-500">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
              <path d="M2.003 5.884L10 9.882l7.997-3.998A2 2 0 0016 4H4a2 2 0 00-1.997 1.884z" />
              <path d="M18 8.118l-8 4-8-4V14a2 2 0 002 2h12a2 2 0 002-2V8.118z" />
            </svg>
          </div>
          <input id="email" name="email" type="email" 
            class="w-full pl-10 pr-4 py-3 
                  border border-gray-300 dark:border-gray-600 
                  rounded-xl 
                  focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent 
                  transition-all duration-200 
                  text-black dark:text-white 
                  bg-white dark:bg-gray-900
                  placeholder-gray-500 dark:placeholder-gray-400"
            placeholder="Enter your registered email" 
            required>
        </div>
        
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-2">
          Check your spam folder if you don't see the email
        </p>
      </div>
      
      <button type="submit" name="send_reset" class="w-full btn">Send Reset Link</button>
    </form>
  <?php endif; ?>

  <p class="text-xs text-center text-slate-500 dark:text-slate-400 mt-8">
    © <?= date('Y') ?> ATIERA BSIT 4101 CLUSTER 1
  </p>
  
  <div class="mt-6 pt-6 border-t border-gray-200 dark:border-gray-700">
    <a href="/public_html/index.php" class="block w-full text-center py-3 text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-300 font-medium">
      ← Back to Login
    </a>
  </div>
</div>
</main>

<!-- SIMPLE JavaScript for password match only and theme sync -->
<script>
// Password match validation
const passwordInput = document.getElementById("password");
const confirmInput = document.getElementById("confirm_password");

if (passwordInput && confirmInput) {
    confirmInput.addEventListener("input", function() {
        if (passwordInput.value !== confirmInput.value) {
            confirmInput.setCustomValidity("Passwords do not match");
        } else {
            confirmInput.setCustomValidity("");
        }
    });
    
    passwordInput.addEventListener("input", function() {
        confirmInput.setCustomValidity("");
    });
}

// Dark Mode Toggle - SYNCED with index.php and downloadApp.php
const modeBtn = document.getElementById('modeBtn');
const wmImg = document.getElementById('wm');

// Function to set theme
function setTheme(isDark) {
    const root = document.documentElement;
    const theme = isDark ? 'dark' : 'light';
    
    if (isDark) {
        root.classList.add('dark');
    } else {
        root.classList.remove('dark');
    }
    
    // Save to localStorage (same key as index.php)
    localStorage.setItem('theme', theme);
    
    // Save to cookie for PHP to read
    document.cookie = `theme=${theme}; path=/; max-age=31536000`; // 1 year
    
    // Update button state
    modeBtn.setAttribute('aria-pressed', String(isDark));
    
    // Visual feedback
    if (wmImg) {
        wmImg.style.transform = 'scale(1.01)';
        setTimeout(() => wmImg.style.transform = '', 220);
    }
    
    // Dispatch event for cross-tab sync
    window.dispatchEvent(new CustomEvent('themeChanged', { detail: { theme } }));
}

// Theme toggle click handler
modeBtn.addEventListener('click', () => {
    const isDark = !document.documentElement.classList.contains('dark');
    setTheme(isDark);
});

// Apply theme on page load
document.addEventListener('DOMContentLoaded', () => {
    // Check localStorage first (this is the source of truth)
    const savedTheme = localStorage.getItem('theme');
    
    if (savedTheme === 'dark') {
        document.documentElement.classList.add('dark');
        modeBtn.setAttribute('aria-pressed', 'true');
    } else if (savedTheme === 'light') {
        document.documentElement.classList.remove('dark');
        modeBtn.setAttribute('aria-pressed', 'false');
    } else {
        // If no saved theme, check system preference
        const systemPrefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        if (systemPrefersDark) {
            document.documentElement.classList.add('dark');
            modeBtn.setAttribute('aria-pressed', 'true');
            // Save to localStorage
            localStorage.setItem('theme', 'dark');
        }
    }
    
    // Fallback: check cookie
    const cookies = document.cookie.split(';').map(c => c.trim());
    const themeCookie = cookies.find(c => c.startsWith('theme='));
    if (themeCookie) {
        const cookieTheme = themeCookie.split('=')[1];
        if (cookieTheme === 'dark' && savedTheme !== 'dark') {
            document.documentElement.classList.add('dark');
            modeBtn.setAttribute('aria-pressed', 'true');
        }
    }
});

// Listen for theme changes from other tabs
window.addEventListener('storage', (e) => {
    if (e.key === 'theme') {
        const isDark = e.newValue === 'dark';
        if (isDark) {
            document.documentElement.classList.add('dark');
            modeBtn.setAttribute('aria-pressed', 'true');
        } else {
            document.documentElement.classList.remove('dark');
            modeBtn.setAttribute('aria-pressed', 'false');
        }
    }
});

// Listen for custom theme change events
window.addEventListener('themeChanged', (e) => {
    const isDark = e.detail.theme === 'dark';
    if (isDark) {
        document.documentElement.classList.add('dark');
        modeBtn.setAttribute('aria-pressed', 'true');
    } else {
        document.documentElement.classList.remove('dark');
        modeBtn.setAttribute('aria-pressed', 'false');
    }
});

// Listen for system preference changes
window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (e) => {
    if (!localStorage.getItem('theme')) {
        setTheme(e.matches);
    }
});

// Security warning
console.clear();
console.log(
    "%cSTOP!",
    "color: #d4af37; font-size: 40px; font-weight: bold;"
);
console.log(
    "%cThis console is intended for developers.\n" +
    "Do not paste or run code here unless you fully understand what it does.\n" +
    "Running unknown code may compromise your system or account.",
    "font-size: 14px; color: #666;"
);
</script>

</body>
</html>