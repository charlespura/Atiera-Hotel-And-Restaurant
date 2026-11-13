<?php
require_once __DIR__ . '/../../bootstrap/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('Settings');

include __DIR__ . '/../../config/database/main.php';
require __DIR__ . '/../../lib/google-authenticator/PHPGangsta/GoogleAuthenticator.php';

$ga = new PHPGangsta_GoogleAuthenticator();

// ---------------- SESSION & USER VALIDATION ----------------
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Fetch user safely
$stmt = $conn->prepare("SELECT user_id, email, two_factor_enabled, two_factor_secret FROM users WHERE user_id = ?");
$stmt->bind_param("s", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result ? $result->fetch_assoc() : null;

// Ensure $user is always an array
if (!is_array($user)) {
    $user = [
        'email' => '',
        'two_factor_enabled' => 0,
        'two_factor_secret' => ''
    ];
}

$email = $user['email'] ?? '';
$enabled = $user['two_factor_enabled'] ?? 0;
$secret = $user['two_factor_secret'] ?? '';
$qrCodeUrl = '';

// ---------------- 2FA LOGIC ----------------

// Step 1: Enable 2FA (generate secret + QR)
if (isset($_POST['enable_2fa'])) {
    $secret = $ga->createSecret();

    $stmt = $conn->prepare("UPDATE users SET two_factor_secret = ?, two_factor_enabled = 0 WHERE user_id = ?");
    $stmt->bind_param("ss", $secret, $user_id);
    $stmt->execute();

    $user['two_factor_secret'] = $secret;
    $user['two_factor_enabled'] = 0;

    // Generate QR code immediately
    if (!empty($email)) {
        $qrCodeUrl = $ga->getQRCodeGoogleUrl('HR3System', $secret, $email);
    }
}
// Step 2: Verify 2FA code
if (isset($_POST['verify_2fa'])) {
    $code = $_POST['2fa_code'] ?? '';
    $secret = $user['two_factor_secret'] ?? '';

    if (!empty($secret) && $ga->verifyCode($secret, $code, 2)) {
        $stmt = $conn->prepare("UPDATE users SET two_factor_enabled = 1 WHERE user_id = ?");
        $stmt->bind_param("s", $user_id);
        $stmt->execute();

        $user['two_factor_enabled'] = 1;
        $enabled = 1;

        // ✅ Generate recovery codes
        $recoveryCodes = [];
        for ($i = 0; $i < 10; $i++) {
            $plainCode = bin2hex(random_bytes(4)) . "-" . bin2hex(random_bytes(2)); // e.g. ab12cd34-ef56
            $hash = password_hash($plainCode, PASSWORD_DEFAULT);

            $uuid = sprintf(
                '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                mt_rand(0, 0xffff), mt_rand(0, 0xffff),
                mt_rand(0, 0xffff),
                mt_rand(0, 0x0fff) | 0x4000,
                mt_rand(0, 0x3fff) | 0x8000,
                mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
            );

            $stmt = $conn->prepare("INSERT INTO user_recovery_codes (id, user_id, code_hash) VALUES (?, ?, ?)");
            $stmt->bind_param("sss", $uuid, $user_id, $hash);
            $stmt->execute();

            $recoveryCodes[] = $plainCode; // Store plain text to show to user
        }

        // Store in session to display once
        $_SESSION['recovery_codes'] = $recoveryCodes;

        $message = "Two-factor authentication enabled successfully!";
        $messageType = "success";
    } else {
        $message = "Invalid code. Please try again.";
        $messageType = "error";
        if (!empty($email)) {
            $qrCodeUrl = $ga->getQRCodeGoogleUrl('HR3System', $secret, $email);
        }
    }
}

// Step 3: Disable 2FA
if (isset($_POST['disable_2fa'])) {
    $stmt = $conn->prepare("UPDATE users
        SET two_factor_enabled = 0, two_factor_secret = NULL
        WHERE user_id = ?");
    $stmt->bind_param("s", $user_id);
    $stmt->execute();

    // ✅ Also clear recovery codes when disabling
    $stmt = $conn->prepare("DELETE FROM user_recovery_codes WHERE user_id = ?");
    $stmt->bind_param("s", $user_id);
    $stmt->execute();

    // ✅ Reset PHP variables too
    $user['two_factor_enabled'] = 0;
    $user['two_factor_secret'] = '';
    $enabled = 0;
    $secret = '';   // <--- this was missing
    $qrCodeUrl = '';

    $message = "Two-factor authentication disabled.";
    $messageType = "success";
}


// ---------------- SESSION INACTIVITY CHECK ----------------
$timeout = 900; // 15 minutes
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $timeout) {
    session_unset();
    session_destroy();
    header("Location: ../index.php?timeout=1");
    exit;
}
$_SESSION['last_activity'] = time();

// Optional user info
$roles = $_SESSION['roles'] ?? 'Employee';
$loggedInUserId = $_SESSION['employee_id'] ?? null;
$loggedInUserName = $_SESSION['user_name'] ?? 'Guest';

if (!$loggedInUserId) {
    header("Location: ../index.php");
    exit;
}
?>
<?php
        if (session_status() === PHP_SESSION_NONE) session_start();
        $employee_id = $_SESSION['employee_id'] ?? null;
        if (!$employee_id) die("Error: employee_id not found in session.");
        include __DIR__ . '/../../config/database/main.php';

        // Handle disconnect action
        if (isset($_GET['disconnect']) && $_GET['disconnect'] == $employee_id) {
            $delStmt = $conn->prepare("DELETE FROM employee_discord WHERE employee_id=?");
            $delStmt->bind_param("s", $employee_id);
            $delStmt->execute();
            $delStmt->close();

            // Add a flag so we can trigger toast after reload
            $_SESSION['toast'] = "Discord account disconnected successfully.";
            header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
            exit;
        }

        // Check if employee is connected
        $stmt = $conn->prepare("SELECT discord_id, username FROM employee_discord WHERE employee_id=?");
        $stmt->bind_param("s", $employee_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $discord_data = $result->fetch_assoc();
        $stmt->close();

        $connected = !empty($discord_data['discord_id']);
        $discord_username = $discord_data['username'] ?? '';

        // Discord OAuth link
       // Build Combined Discord OAuth2 link
$client_id = '1418948681310404670';
$redirect_uri = 'https://hr3.atierahotelandrestaurant.com/shift/discord_callback.php';
$employee_id = $employee_id ?? '';

$permissions = '2147592672'; // Send messages, embeds, etc.
$scope = 'identify%20bot%20applications.commands'; // multiple scopes, space-separated and URL-encoded

$discord_link = 'https://discord.com/oauth2/authorize?client_id=' . $client_id
              . '&redirect_uri=' . urlencode($redirect_uri)
              . '&response_type=code'
              . '&scope=' . $scope
              . '&permissions=' . $permissions
              . '&state=' . urlencode($employee_id);


// Build Bot Invite link (for adding bot to server)
$permissions = '2147592672'; // Safe and useful permissions (send messages, embed, etc.)
$bot_invite_link = 'https://discord.com/oauth2/authorize?client_id=' . $client_id
                 . '&scope=bot'
                 . '&permissions=' . $permissions;
        ?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Settings | 2FA</title>
<link rel="icon" type="image/png" href="../picture/logo2.png" />
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
             <main class="p-6 space-y-4">
            <div class="flex items-center justify-between border-b">
                <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Settings</h2>
                <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
            </div>

                 <?php include __DIR__ . '/settingNavbar.php'; ?>

<?php if (isset($_SESSION['recovery_codes'])): ?>
    <div class="p-4 bg-yellow-50 border border-yellow-200 rounded-lg text-yellow-800 text-center">
        <p class="font-medium text-lg">Save Your Recovery Codes</p>
        <p class="text-sm mt-1">
            These codes can be used if you lose access to your authenticator app.
            Each code can only be used once.
        </p>
        <ul class="mt-3 font-mono text-sm space-y-1" id="recoveryCodesList">
            <?php foreach ($_SESSION['recovery_codes'] as $code): ?>
                <li><?= htmlspecialchars($code) ?></li>
            <?php endforeach; ?>
        </ul>
        <p class="text-xs mt-3">⚠️ Store them in a safe place. You will not see them again.</p>

        <!-- Buttons -->
        <div class="mt-4 flex justify-center gap-3">
            <button id="copyBtn"
                onclick="copyCodes()"
                class="px-3 py-1 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm shadow">
                Copy Codes
            </button>
            <button onclick="downloadCodes()"
                class="px-3 py-1 bg-green-600 hover:bg-green-700 text-white rounded-lg text-sm shadow">
                Download Codes
            </button>
            <button onclick="printCodes()"
                class="px-3 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-sm shadow">
                Print Codes
            </button>
        </div>
    </div>
    <?php unset($_SESSION['recovery_codes']); ?>
<?php endif; ?>

<script>
function getCodesText() {
    return Array.from(document.querySelectorAll("#recoveryCodesList li"))
        .map(li => li.innerText.trim())
        .join("\n");
}

// ✅ Copy (button text feedback instead of alert)
function copyCodes() {
    const codes = getCodesText();
    navigator.clipboard.writeText(codes).then(() => {
        const btn = document.getElementById("copyBtn");
        btn.innerText = "Copied!";
        btn.classList.remove("bg-blue-600","hover:bg-blue-700");
        btn.classList.add("bg-green-600","hover:bg-green-700");

        setTimeout(() => {
            btn.innerText = "Copy Codes";
            btn.classList.remove("bg-green-600","hover:bg-green-700");
            btn.classList.add("bg-blue-600","hover:bg-blue-700");
        }, 2000);
    });
}

// ✅ Download
function downloadCodes() {
    const blob = new Blob([getCodesText()], { type: "text/plain" });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = "recovery-codes.txt";
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

// ✅ Print (centered layout with logo + warning + timestamp)
function printCodes() {
    const codes = getCodesText().replace(/\n/g, "<br>");
    const printWindow = window.open("", "_blank");
    printWindow.document.write(`
        <html>
        <head>
            <title>Recovery Codes</title>
            <style>
                body {
                    font-family: Arial, sans-serif;
                    padding: 40px;
                    color: #1e293b;
                    text-align: center;
                }
                .logo { max-width: 160px; margin-bottom: 20px; }
                h2 { color: #111827; margin-bottom: 10px; }
                .warning {
                    background: #fef3c7;
                    color: #92400e;
                    padding: 10px;
                    border-radius: 6px;
                    margin: 20px auto;
                    display: inline-block;
                    max-width: 500px;
                    text-align: center;
                }
                .codes {
                    font-family: monospace;
                    font-size: 14px;
                    background: #f9fafb;
                    border: 1px solid #d1d5db;
                    padding: 15px;
                    border-radius: 8px;
                    margin: 20px auto;
                    display: inline-block;
                    text-align: left;
                }
                .timestamp {
                    margin-top: 20px;
                    font-size: 12px;
                    color: #6b7280;
                }
            </style>
        </head>
        <body>
            <img src="../picture/logo2.png" alt="Company Logo" class="logo" onerror="this.remove()">
            <h2>Recovery Codes</h2>
            <div class="warning">
                ⚠️ Keep these codes private and secure. Each code can only be used once.<br>
                Do not share them with anyone.
            </div>
            <div class="codes">${codes}</div>
            <div class="timestamp">
                Generated on: ${new Date().toLocaleString()}
            </div>
        </body>
        </html>
    `);
    printWindow.document.close();
    printWindow.print();
}
</script>


<div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10 space-y-6">

   <h2 class="text-2xl font-bold text-gray-800 text-center">Two-Factor Authentication (2FA)</h2>

    <?php if (!empty($message)): ?>
        <div class="p-4 mb-4 rounded-lg <?= $messageType === 'success' ? 'bg-green-100 text-green-700 border border-green-300' : 'bg-red-100 text-red-700 border border-red-300' ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($enabled == 0 && empty($secret)): ?>
        <!-- Info Note -->



        <div class="p-4 bg-blue-50 border border-blue-200 rounded-lg text-blue-800">


            <p class="font-medium">What is 2FA?</p>
            <p class="text-sm mt-1">Two-factor authentication adds an extra layer of security.
                You will need your password <strong>and</strong> a code from Google Authenticator.</p>
        </div>

        <!-- Step 1 -->
        <div class="p-4 bg-gray-50 border rounded-lg space-y-2">
            <p class="font-medium">Step 1: Enable 2FA</p>
            <p class="text-sm">Click the button below to generate your QR code.</p>
            <form method="POST">
                <button type="submit" name="enable_2fa"
                    class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg shadow">
                    Generate QR Code
                </button>
            </form>
        </div>

    <?php elseif ($enabled == 0 && !empty($secret)): ?>
        <!-- Step 2 -->
        <div class="p-4 bg-gray-50 border rounded-lg space-y-2">
            <p class="font-medium">Step 2: Scan QR Code</p>
            <p class="text-sm">Open the <strong>Google Authenticator</strong> app, tap <em>+</em> and scan this QR code.</p>
            <?php if (!empty($qrCodeUrl)): ?>
                <img src="<?= $qrCodeUrl ?>" alt="QR Code" class="my-4 mx-auto border p-2 rounded">
            <?php endif; ?>
        </div>

        <!-- Step 3 -->
        <div class="p-4 bg-gray-50 border rounded-lg space-y-2">
            <p class="font-medium">Step 3: Verify Code</p>
            <p class="text-sm">Enter the 6-digit code shown in your authenticator app.</p>
            <form method="POST" class="space-y-2">
                <input type="text" name="2fa_code" placeholder="Enter 6-digit code"
                       class="border rounded-lg w-full px-3 py-2 focus:ring focus:ring-blue-300" required>
                <button type="submit" name="verify_2fa"
                    class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg shadow">
                    Verify & Enable 2FA
                </button>
            </form>
        </div>

    <?php else: ?>
        <!-- Enabled State -->
        <div class="p-4 bg-green-50 border border-green-200 rounded-lg text-green-800">
            <p class="font-medium">2FA is enabled</p>
            <p class="text-sm mt-1">Your account is protected with two-factor authentication.</p>
        </div>

        <div class="p-4 bg-gray-50 border rounded-lg space-y-2">
            <p class="font-medium text-red-600">Disable 2FA</p>
            <p class="text-sm">If you disable 2FA, your account will only be protected by your password.</p>
          <form id="disable-2fa-form" method="POST">
    <button type="button"
        onclick="openDisableModal()"
        class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg shadow">
        Disable 2FA
    </button>
    <input type="hidden" name="disable_2fa" value="1">
</form>

        </div>
    <?php endif; ?>
</div>

<!-- Disable 2FA Confirmation Modal -->
<div id="disable-2fa-modal"
     class="ui-modal fixed inset-0 bg-black/50 flex items-center justify-center hidden transition-opacity duration-300 ease-out opacity-0" data-ui-modal aria-labelledby="disable-2fa-modalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div class="ui-modal-panel bg-white rounded-2xl shadow-lg p-6 w-96 transform scale-95 transition-all duration-300 ease-out">
    <h2 class="ui-modal-header text-lg font-semibold text-gray-800" id="disable-2fa-modalTitle">Disable 2FA?</h2>
    <p class="text-sm text-gray-600 mt-2">
      If you disable 2FA, your recovery codes will be deleted and your account will only be protected by your password.
    </p>

    <!-- Typing confirmation -->
    <div class="mt-4">
      <label for="disable-confirm-input" class="text-sm font-medium text-gray-700">
        Type <span class="font-mono font-bold">DISABLE</span> to confirm:
      </label>
      <input id="disable-confirm-input" type="text"
             class="mt-1 w-full border rounded-lg px-3 py-2 focus:ring focus:ring-red-300">
    </div>

    <div class="ui-modal-footer mt-6 flex justify-end space-x-3">
      <button type="button" onclick="closeDisableModal()"
              class="ui-button ui-button-secondary px-4 py-2 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-100 active:scale-95 transition-transform duration-150" data-ui-modal-close>
        Cancel
      </button>
      <button id="confirm-disable-btn" type="button" disabled
              onclick="confirmDisable()"
              class="ui-button ui-button-danger px-4 py-2 rounded-lg bg-red-600 text-white opacity-50 cursor-not-allowed transition-all duration-150 active:scale-95">
        Yes, Disable
      </button>
    </div>
  </div>
</div>

<script>
function openDisableModal() {
  const modal = document.getElementById('disable-2fa-modal');
  const content = modal.querySelector('div.bg-white');

  modal.classList.remove('hidden');
  setTimeout(() => {
    modal.classList.remove('opacity-0');
    content.classList.remove('scale-95');
  }, 10);

  document.getElementById('disable-confirm-input').value = '';
  updateDisableButton();
}

function closeDisableModal() {
  const modal = document.getElementById('disable-2fa-modal');
  const content = modal.querySelector('div.bg-white');

  modal.classList.add('opacity-0');
  content.classList.add('scale-95');
  setTimeout(() => modal.classList.add('hidden'), 300);
}

function confirmDisable() {
  document.getElementById('disable-2fa-form').submit();
}

function updateDisableButton() {
  const input = document.getElementById('disable-confirm-input').value.trim();
  const btn = document.getElementById('confirm-disable-btn');
  if (input === 'DISABLE') {
    btn.disabled = false;
    btn.classList.remove('opacity-50', 'cursor-not-allowed');
  } else {
    btn.disabled = true;
    btn.classList.add('opacity-50', 'cursor-not-allowed');
  }
}

document.getElementById('disable-confirm-input')
  .addEventListener('input', updateDisableButton);
</script>
<div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10 space-y-6">

        <h2 class="text-2xl font-bold text-gray-800 text-center">Connect Your Discord</h2>
        <p class="text-gray-500 text-center">
            Register your Discord account to receive your shift updates directly in Discord.
        </p>



        <?php if (!$connected): ?>
            <!-- Connect Button -->
        <a
  href="<?= htmlspecialchars($discord_link) ?>"
  target="_blank"
  class="discord-btn w-full flex justify-center items-center gap-3 py-3 rounded-xl text-white font-semibold text-lg transition hover:bg-indigo-700 shadow-md bg-[#5865F2]"
>
  <img src="https://cdn.jsdelivr.net/gh/simple-icons/simple-icons/icons/discord.svg"
       alt="Discord Logo"
       class="w-6 h-6 invert" />
  Connect with Discord
</a>
        <?php else: ?>
            <!-- Connected State -->
            <div class="flex flex-col items-center space-y-4">
                <div class="flex items-center gap-3 bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl">
                    <img src="https://cdn.jsdelivr.net/gh/simple-icons/simple-icons/icons/discord.svg"
                         alt="Discord Logo" class="w-6 h-6">
                    <span class="font-semibold"><?= htmlspecialchars($discord_username) ?> Connected ✅</span>
                </div>
                <button onclick="openDeleteModal('<?= $employee_id ?>', '<?= htmlspecialchars($discord_username) ?>')"
                        class="ui-button ui-button-danger px-5 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white font-semibold transition" type="button">
                    Disconnect
                </button>
            </div>
        <?php endif; ?>

        <div class="p-4 bg-blue-50 border border-blue-200 rounded-lg text-blue-800 text-center">
            Once connected, you will receive your shift schedules directly on Discord.
        </div>
    </div>
</div>

<!-- ✅ Disconnect Confirmation Modal -->
<div id="deleteModal"
     class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal aria-labelledby="deleteModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div id="deleteModalContent"
       class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="ui-modal-header text-xl font-bold mb-4 text-gray-800 text-center" id="deleteModalTitle">Disconnect Discord Account?</h2>
    <p id="deleteMessage" class="mb-6 text-gray-600 text-center leading-relaxed">
      You’re about to disconnect your Discord account from Atiera HR.<br>
      Once disconnected, you will <strong>no longer receive shift updates or notifications</strong> on Discord.
    </p>

    <div class="ui-modal-footer flex justify-center space-x-4">
      <button onclick="closeDeleteModal()"
              class="ui-button ui-button-secondary px-5 py-2 rounded-lg bg-gray-300 hover:bg-gray-400 text-gray-700 font-semibold transition" data-ui-modal-close type="button">
        No, Keep Connected
      </button>
      <a id="confirmDeleteBtn" href="#"
         class="ui-button ui-button-danger px-5 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white font-semibold transition">
        Yes, Disconnect
      </a>
    </div>
  </div>
</div>

<!-- ✅ Toast Notification -->
<div id="toast"
     class="fixed bottom-6 right-6 bg-green-600 text-white font-semibold px-5 py-3 rounded-xl shadow-lg opacity-0 pointer-events-none transform translate-y-4 transition-all duration-300 z-50">
  ✅ Discord disconnected successfully
</div>

<script>
  function openDeleteModal(id, name) {
    const modal = document.getElementById('deleteModal');
    const modalContent = document.getElementById('deleteModalContent');
    const confirmBtn = document.getElementById('confirmDeleteBtn');

    confirmBtn.href = `?disconnect=${id}`;

    modal.classList.remove('hidden');
    modal.style.opacity = '0';
    modalContent.style.opacity = '0';
    modalContent.style.transform = 'scale(0.9) translateY(10px)';

    requestAnimationFrame(() => {
      modal.style.transition = 'opacity 0.25s ease';
      modalContent.style.transition = 'all 0.25s cubic-bezier(0.4, 0, 0.2, 1)';
      modal.style.opacity = '1';
      modalContent.style.opacity = '1';
      modalContent.style.transform = 'scale(1) translateY(0)';
    });
  }

  function closeDeleteModal() {
    const modal = document.getElementById('deleteModal');
    const modalContent = document.getElementById('deleteModalContent');

    modal.style.transition = 'opacity 0.2s ease';
    modalContent.style.transition = 'all 0.2s ease';
    modal.style.opacity = '0';
    modalContent.style.opacity = '0';
    modalContent.style.transform = 'scale(0.95) translateY(10px)';

    setTimeout(() => modal.classList.add('hidden'), 200);
  }

  // ✅ Toast display if disconnect was successful
  <?php if (!empty($_SESSION['toast'])): ?>
    document.addEventListener('DOMContentLoaded', () => {
      const toast = document.getElementById('toast');
      toast.textContent = "✅ <?= addslashes($_SESSION['toast']) ?>";
      toast.classList.remove('opacity-0', 'translate-y-4');
      toast.classList.add('opacity-100', 'translate-y-0');
      setTimeout(() => {
        toast.classList.add('opacity-0', 'translate-y-4');
      }, 3000);
    });
    <?php unset($_SESSION['toast']); ?>
  <?php endif; ?>
</script>

<style>
.discord-btn {
    background-color: #5865F2;
}
.discord-btn:hover {
    background-color: #4752c4;
}
</style>

        </main>
    </div>
</div>
</body>
</html>
