<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('Settings');

// ---------------- SESSION & USER VALIDATION ----------------
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Two-factor authentication, passkeys and signed-in devices moved to Sign-in & security (user/security.php).
$enabled = (int) (hr_val("SELECT two_factor_enabled FROM users WHERE user_id = ?", [(string) $user_id]) ?? 0);


// The inactivity sign-out is done by bootstrap/app.php (Settings → Session Timeout).

// Optional user info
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

        // Handle disconnect action
        // A POST with the form token (app/Support/csrf_guard.php): a link can no longer disconnect.
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['disconnect']) && $_POST['disconnect'] == $employee_id) {
            hr_exec("DELETE FROM employee_discord WHERE employee_id=?", [(string) $employee_id]);

            // Add a flag so we can trigger toast after reload
            $_SESSION['toast'] = "Discord account disconnected successfully.";
            header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
            exit;
        }

        // ATIERAbot answers this person shared for review (app/Services/Chatbot/ChatbotReview.php): see and delete them.
        require_once HR3_ROOT . '/app/Services/Chatbot/ChatbotReview.php';
        $chatbotReviewStore = new ChatbotReviewStore();
        $chatbotReviewReady = $chatbotReviewStore->ready();
        if ($chatbotReviewReady && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_chatbot_shared') {
            $deleted = $chatbotReviewStore->deleteForUser((string) $user_id);
            hr_audit('chatbot.review_shared_deleted', ['deleted' => $deleted], null, ['description' => 'Deleted the ATIERAbot answers they had shared for review']);
            $_SESSION['toast'] = $deleted === 1 ? 'Deleted the answer you shared.' : "Deleted the $deleted answers you shared.";
            header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
            exit;
        }
        if ($chatbotReviewReady) $chatbotReviewStore->purge();
        $chatbotShared = $chatbotReviewReady ? $chatbotReviewStore->forUser((string) $user_id) : [];

        // Check if employee is connected
        $discord_data = hr_one("SELECT discord_id, username FROM employee_discord WHERE employee_id=?", [(string) $employee_id]);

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
<?php hr_head('Settings'); ?>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Settings', 'settings'); ?>


<div class="hr-card space-y-3">
    <h2 class="hr-card-title">Sign-in &amp; security</h2>
    <p class="text-gray-600">Two-factor authentication (<?= $enabled ? '<span class="text-green-700 font-semibold">on</span>' : '<span class="text-red-600 font-semibold">off</span>' ?>),
       passkeys, the browsers where you are signed in and your trusted browsers are on one page.</p>
    <a href="<?= hr3_url() ?>/user/security.php" class="ui-button ui-button-primary">
        <i data-lucide="shield-check" class="w-4 h-4"></i> Open Sign-in &amp; security
    </a>
</div>

<?php if ($chatbotReviewReady): ?>
<div class="hr-card space-y-3">
    <h2 class="hr-card-title">Answers you shared with ATIERAbot reviewers</h2>
    <p class="text-gray-600">When you mark an ATIERAbot answer <strong>Incorrect</strong>, you can tick <strong>Share</strong> so the system admins can fix it.
       Only that question and answer is shared, with your name, emails, phone, ID numbers and peso amounts hidden. Admins do not see who sent it,
       and each one is deleted <?= ChatbotReview::RETENTION_DAYS ?> days after you shared it. Nothing is shared unless you tick the box.</p>
    <?php if ($chatbotShared): ?>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Shared</th><th>Question</th><th>Status</th><th>Deleted on</th></tr></thead><tbody>
        <?php foreach ($chatbotShared as $shared): ?>
            <tr>
                <td data-label="Shared"><?= hr_e(hr_date($shared['created_at'])) ?></td>
                <td data-label="Question"><?= hr_e(mb_strlen($shared['question']) > 120 ? mb_substr($shared['question'], 0, 119) . '…' : $shared['question']) ?></td>
                <td data-label="Status"><?= hr_badge($shared['status']) ?></td>
                <td data-label="Deleted on"><?= hr_e(hr_date($shared['expires_at'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <form method="post">
            <?= hr_csrf_field() ?>
            <input type="hidden" name="action" value="delete_chatbot_shared">
            <button type="submit" class="ui-button ui-button-secondary" data-ui-confirm="Delete every answer you shared? Reviewers will no longer see them." data-ui-confirm-accept="Delete">
                <i data-lucide="trash-2" class="w-4 h-4"></i> Delete all <?= count($chatbotShared) ?> now
            </button>
        </form>
    <?php else: ?>
        <p class="text-gray-500">You have not shared any answers.</p>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="hr-card space-y-6">

        <h2 class="hr-card-title text-center">Connect Your Discord</h2>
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
      <a id="confirmDeleteBtn" href="#" data-hr-post
         class="ui-button ui-button-danger px-5 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white font-semibold transition">
        Yes, Disconnect
      </a>
    </div>
  </div>
</div>

<!-- ✅ Toast Notification -->
<div id="toast"
     class="hr-alert hr-alert-success fixed bottom-6 right-6 opacity-0 pointer-events-none translate-y-4 z-50">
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

    modal.classList.add('hidden');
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

        <?php hr_shell_close(); ?>
</div>
</body>
</html>
