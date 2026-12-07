<?php

/**
 * My settings: Discord notifications (connect, disconnect, invite the bot) and the ATIERAbot answers this
 * person shared for review. (/shared/user/setting.php through public/router.php, which signs the user in first.)
 * The queries are in app/Shared/User/AccountSettingsService.php; the page is resources/views/shared/user/setting.php.
 */

use Atiera\Shared\User\AccountSettingsService;

require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once APP_ROOT . '/config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('Settings');

// ---------------- SESSION & USER VALIDATION ----------------
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    header('Location: ' . app_url('/index.php'));
    exit;
}

$user_id = $_SESSION['user_id'];
$accountSettings = new AccountSettingsService();

// Two-factor authentication, passkeys and signed-in devices moved to Sign-in & security (shared/user/security.php).
$enabled = $accountSettings->twoFactorEnabled((string) $user_id);

// The inactivity sign-out is done by bootstrap/app.php (Settings → Session Timeout).

// Optional user info
$loggedInUserId = $_SESSION['employee_id'] ?? null;
$loggedInUserName = $_SESSION['user_name'] ?? 'Guest';

if (!$loggedInUserId) {
    header('Location: ' . app_url('/index.php'));
    exit;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$employee_id = $_SESSION['employee_id'] ?? null;
if (!$employee_id) {
    die("Error: employee_id not found in session.");
}

// Handle disconnect action
// A POST with the form token (app/Support/system/csrf-guard.php): a link can no longer disconnect.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['disconnect']) && $_POST['disconnect'] == $employee_id) {
    $accountSettings->disconnectDiscord((string) $employee_id);

    // Add a flag so we can trigger toast after reload
    $_SESSION['toast'] = "Discord account disconnected successfully.";
    header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
    exit;
}

// ATIERAbot answers this person shared for review (app/Services/Chatbot/ChatbotReview.php): see and delete them.
require_once APP_ROOT . '/app/Services/Chatbot/ChatbotReview.php';
$chatbotReviewStore = new ChatbotReviewStore();
$chatbotReviewReady = $chatbotReviewStore->ready();
if ($chatbotReviewReady && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_chatbot_shared') {
    $deleted = $chatbotReviewStore->deleteForUser((string) $user_id);
    hr_audit('chatbot.review_shared_deleted', ['deleted' => $deleted], null, ['description' => 'Deleted the ATIERAbot answers they had shared for review']);
    $_SESSION['toast'] = $deleted === 1 ? 'Deleted the answer you shared.' : "Deleted the $deleted answers you shared.";
    header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
    exit;
}
if ($chatbotReviewReady) {
    $chatbotReviewStore->purge();
}
$chatbotShared = $chatbotReviewReady ? $chatbotReviewStore->forUser((string) $user_id) : [];

// Check if employee is connected
$discord_data = $accountSettings->discordAccount((string) $employee_id);

$connected = !empty($discord_data['discord_id']);
$discord_username = $discord_data['username'] ?? '';

// Discord OAuth link: a one-time token, not the employee id (app/Support/hr3/discord.php).
require_once APP_ROOT . '/app/Support/hr3/discord.php';
$client_id = hr3_discord_setting('DISCORD_CLIENT_ID');
$discord_link = hr3_discord_link('/shared/user/setting.php');

// Build Bot Invite link (for adding bot to server)
$permissions = '2147592672'; // Safe and useful permissions (send messages, embed, etc.)
$bot_invite_link = 'https://discord.com/oauth2/authorize?client_id=' . $client_id
                 . '&scope=bot'
                 . '&permissions=' . $permissions;

require APP_ROOT . '/resources/views/shared/user/setting.php';
