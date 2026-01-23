
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>

<?php
session_start();
include __DIR__ . '/../dbconnection/mainDb.php';

function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (!$line || strpos($line, '#') === 0) continue;

        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $value = trim($value);
            $value = preg_replace('/^["\'](.*)["\']$/', '$1', $value);
            putenv(trim($name) . "=" . $value);
            $_ENV[trim($name)] = $value;
        }
    }
}
loadEnv(__DIR__ . '/../../.env');
// loadEnv(__DIR__ . '/../.env');



$FIREBASE_API_KEY = getenv('FIREBASE_API_KEY');
if (!$FIREBASE_API_KEY) {
    die("Firebase API key is not set. Please check your environment configuration.");
}

// ---- Initial state ----
$message        = '';
$messageType    = '';
$showResetForm  = false;
$showRequestForm = false;

// ---- Detect Firebase Action ----
$mode    = $_GET['mode']    ?? null;
$oobCode = $_GET['oobCode'] ?? null;


// ✅ 1. Handle Email Verification
if ($mode === 'verifyEmail' && $oobCode) {
    $payload = json_encode(["oobCode" => $oobCode]);

    $ch = curl_init("https://identitytoolkit.googleapis.com/v1/accounts:update?key=$FIREBASE_API_KEY");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    $response = json_decode(curl_exec($ch), true);
    curl_close($ch);

    if (isset($response['email'])) {
        $email = $response['email'];
        $stmt = $conn->prepare("UPDATE users SET is_verified=1 WHERE email=?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->close();

        $message = "✅ Your email ($email) has been verified! You can now log in.";
        $messageType = "success";
    } else {
        $message = "❌ Email verification failed. Please try again.";
        $messageType = "error";
    }
}
// ✅ 2. Show reset form if link clicked
elseif ($mode === 'resetPassword' && $oobCode && !isset($_POST['reset_password'])) {
    $payload = json_encode(["oobCode" => $oobCode]);

    $ch = curl_init("https://identitytoolkit.googleapis.com/v1/accounts:resetPassword?key=$FIREBASE_API_KEY");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    $response = json_decode(curl_exec($ch), true);
    curl_close($ch);

    if (isset($response['email'])) {
        $showResetForm = true;
    } else {
        $message = "❌ Invalid or expired password reset link.";
        $messageType = "error";
        $showRequestForm = true;
    }
}

// ✅ 3. Send reset email
elseif (isset($_POST['send_reset'])) {
    $email = trim($_POST['email'] ?? '');

    if (!$email) {
        $message = "Please enter your email.";
        $messageType = "error";
        $showRequestForm = true;
    } else {
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE email=? AND is_active=1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            $message = "No active user found with that email.";
            $messageType = "error";
            $showRequestForm = true;
        } else {
            $payload = json_encode([
                "requestType" => "PASSWORD_RESET",
                "email"       => $email
            ]);

            $ch = curl_init("https://identitytoolkit.googleapis.com/v1/accounts:sendOobCode?key=$FIREBASE_API_KEY");
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            $response = json_decode(curl_exec($ch), true);
            curl_close($ch);

            if (isset($response['error'])) {
                $message = "Firebase error: " . $response['error']['message'];
                $messageType = "error";
                $showRequestForm = true;
            } else {
                $message = "✅ Reset link sent! Check your email.";
                $messageType = "success";
                $showRequestForm = false; // 👈 hide form after success
            }
        }
    }
}

// ✅ 4. Process reset form
elseif (isset($_POST['reset_password'])) {
    $oobCode         = $_POST['oobCode'] ?? '';
    $newPassword     = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (!$oobCode || !$newPassword || !$confirmPassword) {
        $message = "All fields are required.";
        $messageType = "error";
        $showResetForm = true;
    } elseif ($newPassword !== $confirmPassword) {
        $message = "Passwords do not match.";
        $messageType = "error";
        $showResetForm = true;
    } elseif (strlen($newPassword) < 8) {
        $message = "Password must be at least 8 characters.";
        $messageType = "error";
        $showResetForm = true;
    } else {
        $payload = json_encode([
            "oobCode"     => $oobCode,
            "newPassword" => $newPassword
        ]);

        $ch = curl_init("https://identitytoolkit.googleapis.com/v1/accounts:resetPassword?key=$FIREBASE_API_KEY");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        $response = json_decode(curl_exec($ch), true);
        curl_close($ch);

        if (isset($response['error'])) {
            $message = "Firebase error: " . $response['error']['message'];
            $messageType = "error";
            $showResetForm = true;
        } else {
            $email = $response['email'] ?? null;
            if ($email) {
                $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
                $stmt = $conn->prepare("UPDATE users SET password_hash=? WHERE email=?");
                $stmt->bind_param("ss", $newHash, $email);
                $stmt->execute();
                $stmt->close();

                $message = "✅ Password updated successfully! You can now login.";
                $messageType = "success";
            } else {
                $message = "❌ Password reset failed. Please request a new reset link.";
                $messageType = "error";
                $showRequestForm = true;
            }
        }
    }
}
// ✅ 5. Default view
else {
    $showRequestForm = true;
}
?>


<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1"/>
<title>ATIERA — Secure Login</title>
<link rel="icon" href="/public_html/picture/logo2.png">
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="src/output.css">

<style>
  :root{
    --blue-600:#1b2f73; --blue-700:#15265e; --blue-800:#0f1c49; --blue-a:#2342a6;
    --gold:#d4af37; --ink:#0f172a; --muted:#64748b;
    --ring:0 0 0 3px rgba(35,66,166,.28);
    --card-bg: rgba(255,255,255,.95); --card-border: rgba(226,232,240,.9);
    --wm-opa-light:.35; --wm-opa-dark:.55;
  }
  @media (prefers-color-scheme: dark){ :root{ --ink:#e5e7eb; --muted:#9ca3af; } }

  /* ===== Background ===== */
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

  /* ===== Watermark ===== */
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

  .reveal { opacity:0; transform:translateY(8px); animation:reveal .45s .05s both; }
  @keyframes reveal { to { opacity:1; transform:none; } }

  /* ===== Card ===== */
  .card{
    background:var(--card-bg); -webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px);
    border:1px solid var(--card-border); border-radius:18px; box-shadow:0 16px 48px rgba(2,6,23,.18);
  }
  html.dark .card{ background:rgba(17,24,39,.92); border-color:rgba(71,85,105,.55); box-shadow:0 16px 48px rgba(0,0,0,.5); }

  /* ===== Inputs ===== */
  .field{ position:relative; }
  .input{
    width:100%; border:1px solid #e5e7eb; border-radius:12px; background:#fff;
    padding:1rem 2.6rem 1rem .95rem; outline:none; color:#0f172a; transition:border-color .15s, box-shadow .15s, background .15s;
  }
  .input:focus{ border-color:var(--blue-a); box-shadow:var(--ring) }
  html.dark .input{ background:#0b1220; border-color:#243041; color:#e5e7eb; }

  
  .float-label{
    position:absolute; left:.9rem; top:50%; transform:translateY(-50%); padding:0 .25rem; color:#94a3b8;
    pointer-events:none; background:transparent; transition:all .15s ease;
  }
  .input:focus + .float-label,
  .input:not(:placeholder-shown) + .float-label{
    top:0; transform:translateY(-50%) scale(.92); color:var(--blue-a); background:#fff;
  }
  html.dark .input:focus + .float-label,
  html.dark .input:not(:placeholder-shown) + .float-label{ background:#0b1220; }
  .icon-right{ position:absolute; right:.6rem; top:50%; transform:translateY(-50%); color:#64748b; }
  html.dark .icon-right{ color:#94a3b8; }

  /* ===== Buttons ===== */
  .btn{
    width:100%; display:inline-flex; align-items:center; justify-content:center; gap:.6rem;
    background:linear-gradient(180deg, var(--blue-600), var(--blue-800));
    color:#fff; font-weight:800; border-radius:14px; padding:.95rem 1rem; border:1px solid rgba(255,255,255,.06);
    transition:transform .08s ease, filter .15s ease, box-shadow .2s ease; box-shadow:0 8px 18px rgba(2,6,23,.18);
  }
  .btn:hover{ filter:saturate(1.08); box-shadow:0 12px 26px rgba(2,6,23,.26); }
  .btn:active{ transform:translateY(1px) scale(.99); }
  .btn[disabled]{ opacity:.85; cursor:not-allowed; }

  /* ===== Alerts (inline attempts/info) ===== */
  .alert{ border-radius:12px; padding:.65rem .8rem; font-size:.9rem }
  .alert-error{ border:1px solid #fecaca; background:#fef2f2; color:#b91c1c }
  .alert-info{ border:1px solid #c7d2fe; background:#eef2ff; color:#3730a3 }
  html.dark .alert-error{ background:#3f1b1b; border-color:#7f1d1d; color:#fecaca }
  html.dark .alert-info{ background:#1e1b4b; border-color:#3730a3; color:#c7d2fe }

  /* ===== Popup animations (slow) ===== */
  @keyframes popSpring { 0%{transform:scale(.92);opacity:0} 60%{transform:scale(1.04);opacity:1} 85%{transform:scale(.98)} 100%{transform:scale(1)} }
  @keyframes fadeBackdrop { from{opacity:0} to{opacity:1} }
  @keyframes ripple { 0%{transform:scale(.6);opacity:.35} 70%{transform:scale(1.4);opacity:.18} 100%{transform:scale(1.8);opacity:0} }
  @keyframes slideUp { from { transform: translateY(6px) } to { transform: translateY(0) } }
  @keyframes shakeX { 0%,100%{transform:translateX(0)} 20%{transform:translateX(-8px)} 40%{transform:translateX(6px)} 60%{transform:translateX(-4px)} 80%{transform:translateX(2px)} }
  @media (prefers-reduced-motion: reduce){
    #popupCard, #popupBackdrop, #popupTitle, #popupMsg { animation: none !important }
  }
  .popup-success #popupIconWrap{ background:linear-gradient(180deg,#16a34a,#15803d) }
  .popup-info    #popupIconWrap{ background:linear-gradient(180deg,#2563eb,#1d4ed8) }
  .popup-error   #popupIconWrap{ background:linear-gradient(180deg,#ef4444,#b91c1c) }
  .popup-goodbye #popupIconWrap{ background:linear-gradient(180deg,var(--blue-600),var(--blue-800)) }

  .typing::after{ content:'|'; margin-left:2px; opacity:.6; animation: blink 1s steps(1) infinite; }
  @keyframes blink { 50%{opacity:0} }
</style>
</head>


<body class="grid md:grid-cols-2 gap-0 place-items-center p-6 md:p-10">

<!-- Watermark -->
<div class="bg-watermark" aria-hidden="true">
    <img src="/public_html/picture/logo.png" alt="ATIERA watermark" id="wm">
</div>

<!-- Left panel -->
<section class="hidden md:flex w-full h-full items-center justify-center">
    <div class="max-w-lg text-white px-6 reveal">
      <img src="/public_html/picture/logo.png" alt="ATIERA" class="w-56 mb-6 drop-shadow-xl select-none" draggable="false">
      <h1 class="text-4xl font-extrabold leading-tight tracking-tight">
        ATIERA <span style="color:var(--gold)">HOTEL & RESTAURANT</span> HR3 <br>
      </h1>
      <p class="mt-4 text-white/90 text-lg">Secure • Fast • Intuitive</p>
    </div>

    
</section>


<!-- UI -->
<main class="w-full max-w-md mx-auto">
<div class="card p-6 sm:p-8">

  <h3 class="text-xl font-bold text-slate-600 mb-4">Account Recovery</h3>

  <?php if ($message): ?>
    <div class="<?= $messageType === 'success'
                  ? 'bg-green-100 text-green-700'
                  : 'bg-red-100 text-red-700' ?> p-3 rounded mb-4 text-center">
      <?= htmlspecialchars($message) ?>
      <?php if ($messageType === 'success'): ?>
        <a href="/public_html/index.php" class="btn block text-center mt-5">Login</a>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($showResetForm): ?>
<!-- Reset Form -->
<form method="POST">
  <input type="hidden" name="oobCode" value="<?= htmlspecialchars($oobCode) ?>">

  <!-- Password Section -->
  <div class="mb-8">
    <div class="flex items-center justify-between mb-4">
      <label class="block text-gray-900 font-semibold">
        New Password <span class="text-red-500 ml-1">*</span>
      </label>

      <button type="button" id="generatePassword"
        class="text-sm bg-gradient-to-r from-blue-600 to-blue-700 hover:from-blue-700 hover:to-blue-800 text-white px-4 py-2 rounded-lg transition-all duration-200 shadow-sm hover:shadow-md flex items-center gap-2">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
          <path fill-rule="evenodd" d="M12.586 4.586a2 2 0 112.828 2.828l-3 3a2 2 0 01-2.828 0 1 1 0 00-1.414 1.414 4 4 0 005.656 0l3-3a4 4 0 00-5.656-5.656l-1.5 1.5a1 1 0 101.414 1.414l1.5-1.5zm-5 5a2 2 0 012.828 0 1 1 0 101.414-1.414 4 4 0 00-5.656 0l-3 3a4 4 0 105.656 5.656l1.5-1.5a1 1 0 10-1.414-1.414l-1.5 1.5a2 2 0 11-2.828-2.828l3-3z" clip-rule="evenodd" />
        </svg>
        Generate Strong Password
      </button>
    </div>

    <!-- New Password -->
    <div class="relative mb-4">
      <div class="relative">
        <div class="absolute left-3 top-3 text-gray-400">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
            <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
          </svg>
        </div>

        <input type="password" id="password" name="new_password" required
          value="3!GmRfDNl$HvPI"
          class="w-full pl-10 pr-12 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200 text-black placeholder:text-gray-500"
          placeholder="Enter secure password">

        <button type="button" id="togglePassword"
          class="absolute right-3 top-3 text-gray-500 hover:text-blue-600 transition-colors duration-200">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
            <path d="M10 12a2 2 0 100-4 2 2 0 000 4z" />
            <path fill-rule="evenodd" d="M.458 10C1.732 5.943 5.522 3 10 3s8.268 2.943 9.542 7c-1.274 4.057-5.064 7-9.542 7S1.732 14.057.458 10zM14 10a4 4 0 11-8 0 4 4 0 018 0z" clip-rule="evenodd" />
          </svg>
        </button>
      </div>

      <!-- Strength Meter -->
      <div id="strengthWrapper" class="mt-4 space-y-2">
        <div class="flex justify-between text-sm text-gray-800">
          <span>Password Strength</span>
          <span id="strengthText" class="font-medium">Very Weak</span>
        </div>
        <div class="w-full bg-gray-200 rounded-full h-2 overflow-hidden">
          <div id="strengthBar" class="h-full rounded-full bg-red-500 transition-all duration-500 ease-out w-0"></div>
        </div>
      </div>
    </div>

    <!-- Confirm Password -->
    <label class="block text-gray-900 font-semibold mb-2">Confirm Password</label>
    <input type="password" id="confirm_password" name="confirm_password" required
      value="3!GmRfDNl$HvPI"
      class="w-full border p-3 rounded-xl mb-2 focus:ring-2 focus:ring-blue-500 text-black placeholder:text-gray-500"
      placeholder="Re-enter password">

    <p id="matchText" class="text-sm font-medium"></p>

    <!-- Tips -->
    <div class="bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-5 mt-4">
      <p class="font-semibold text-black mb-3 flex items-center gap-2">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-blue-600" viewBox="0 0 20 20" fill="currentColor">
          <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
        </svg>
        Tips for a secure password
      </p>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
        <div class="flex items-center gap-2">
          <div class="w-2 h-2 rounded-full bg-blue-500"></div>
          <span class="text-sm text-black">Uppercase & lowercase letters</span>
        </div>
        <div class="flex items-center gap-2">
          <div class="w-2 h-2 rounded-full bg-blue-500"></div>
          <span class="text-sm text-black">At least one symbol (# $ ! % &)</span>
        </div>
        <div class="flex items-center gap-2">
          <div class="w-2 h-2 rounded-full bg-blue-500"></div>
          <span class="text-sm text-black">No dictionary words</span>
        </div>
        <div class="flex items-center gap-2">
          <div class="w-2 h-2 rounded-full bg-blue-500"></div>
          <span class="text-sm text-black">Minimum 12 characters</span>
        </div>
      </div>
    </div>
  </div>

  <button type="submit" name="reset_password" class="w-full btn mt-4">Reset Password</button>
</form>


<script>
const passwordInput = document.getElementById("password");
const confirmInput = document.getElementById("confirm_password");
const togglePasswordBtn = document.getElementById("togglePassword");
const generatePasswordBtn = document.getElementById("generatePassword");

const strengthBar = document.getElementById("strengthBar");
const strengthText = document.getElementById("strengthText");
const matchText = document.getElementById("matchText");

// Toggle Show / Hide
togglePasswordBtn.addEventListener("click", () => {
  passwordInput.type = passwordInput.type === "password" ? "text" : "password";
});

// Generate Strong Password
generatePasswordBtn.addEventListener("click", () => {
  const chars = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789!@#$%^&*()_+";
  let newPassword = "";
  for (let i = 0; i < 14; i++) newPassword += chars.charAt(Math.floor(Math.random() * chars.length));

  passwordInput.value = newPassword;
  passwordInput.type = "text";
  checkStrength(newPassword);
  checkMatch();
});

// Strength Meter
passwordInput.addEventListener("input", e => {
  checkStrength(e.target.value);
  checkMatch();
});

// Confirm Match
confirmInput.addEventListener("input", checkMatch);

function checkMatch() {
  if (!confirmInput.value) return matchText.textContent = "";
  if (passwordInput.value === confirmInput.value) {
    matchText.textContent = "Passwords match ✓";
    matchText.className = "text-green-600";
  } else {
    matchText.textContent = "Passwords do not match ✗";
    matchText.className = "text-red-600";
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

  const percent = (strength / 6) * 100;
  strengthBar.style.width = percent + "%";
  strengthBar.className = "h-full rounded-full transition-all duration-500";

  if (strength <= 2) {
    strengthBar.classList.add("bg-red-500");
    strengthText.textContent = "Weak";
  } else if (strength <= 4) {
    strengthBar.classList.add("bg-yellow-500");
    strengthText.textContent = "Medium";
  } else {
    strengthBar.classList.add("bg-green-600");
    strengthText.textContent = "Strong";
  }
}
</script>

  <?php elseif ($showRequestForm): ?>
      <!-- Request Reset Link -->
      <form method="POST" class="space-y-4">
          <input id="email" name="email" type="email" class="w-full border p-2 rounded" placeholder="Enter your email" required>
          <button type="submit" name="send_reset" class="btn w-full">Send Reset Link</button>
      </form>
      <a href="/public_html/index.php" class="btn block text-center mt-5">Login</a>
  <?php endif; ?>

  <p class="text-xs text-center text-slate-500 mt-4">
    © 2025 ATIERA BSIT 4101 CLUSTER 1
  </p>

</div>
</main>


<script src="https://unpkg.com/lucide@latest/dist/lucide.min.js"></script>
<script>
  // Dark mode toggle
  const modeBtn = document.getElementById('modeBtn');
  modeBtn.addEventListener('click', () => {
    document.documentElement.classList.toggle('dark');
    const isDark = document.documentElement.classList.contains('dark');
    modeBtn.setAttribute('aria-pressed', isDark);
    localStorage.setItem('theme', isDark ? 'dark' : 'light');
  });

  // Load saved theme preference
  const savedTheme = localStorage.getItem('theme');
  if (savedTheme === 'dark' || (!savedTheme && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
    document.documentElement.classList.add('dark');
    modeBtn.setAttribute('aria-pressed', 'true');
  }

  // Initialize lucide icons
  document.addEventListener("DOMContentLoaded", function () {
    lucide.createIcons();
  });

</body>
</html>
