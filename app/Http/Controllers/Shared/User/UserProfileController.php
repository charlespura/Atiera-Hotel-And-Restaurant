<?php

/**
 * User accounts: every account, with invite, one-time password, turn off / on, edit and delete for user admins
 * (department managers only view). (/shared/user/user-profile.php through public/router.php, which signs the user in first.)
 * The queries are in app/Shared/User/UserAccountService.php and the access rules in app/Support/shared/user-accounts.php;
 * the page is resources/views/shared/user/user-profile.php.
 */

use Atiera\Shared\User\UserAccountService;

require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);
require_once APP_ROOT . '/config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('User Management');

?>

<?php
// Deleting or editing user accounts needs the RBAC permission user.manage (all scope).
// Others who may open this page (department managers) can only view it.
$canManageUsers = hr_scope('user.manage') === 'all';
if (!$canManageUsers && (($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])))) {
    http_response_code(403);
    exit('You do not have permission to change user accounts.');
}

// ================== Account access: invite, one-time password, turn off/on ==================
// app/Support/shared/user-accounts.php. A new one-time password and turning an account off ask the admin to confirm it's them.
// ua_manage_block_reason(): nobody resets, turns off or deletes their own account here, and only a Super Admin
// acts on an Admin or Super Admin account. Every action below asks it on the server; hidden buttons are only a convenience.
$accounts = new UserAccountService();
$canInvite = ua_creator_scope() !== null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ua_action'])) {
    $targetId = (string) ($_POST['user_id'] ?? '');
    $uaAction = (string) $_POST['ua_action'];
    try {
        if (!$canManageUsers) {
            throw new RuntimeException('You do not have permission to change user accounts.');
        }
        if (!in_array($uaAction, ['invite', 'otp', 'disable', 'enable'], true)) {
            throw new RuntimeException('Unknown account action.');
        }
        $targetName = $accounts->username($targetId);
        if ($targetName === '') {
            throw new RuntimeException('That account no longer exists.');
        }
        if ($blocked = ua_manage_block_reason($uaAction, $targetId)) {
            throw new RuntimeException($blocked);
        }
        if ($uaAction === 'invite') {
            [$inviteUrl, $emailed] = ua_send_invite($targetId);
            hr_flash($emailed ? 'success' : 'warning', $emailed ? "A new invite was emailed to $targetName." : "The email could not be sent from this computer. Give $targetName this link (valid " . UA_INVITE_HOURS . ' hours):', $emailed ? null : $inviteUrl);
        } elseif ($uaAction === 'otp') {
            hr_step_up_require('give a one-time password');
            $password = ua_issue_one_time_password($targetId);
            hr_flash('info', "One-time password for $targetName: $password  (shown only now; works " . UA_OTP_HOURS . ' hours; they must change it at first sign-in)');
        } elseif ($uaAction === 'disable' || $uaAction === 'enable') {
            hr_step_up_require(($uaAction === 'disable' ? 'turn off' : 'turn on') . ' an account');
            ua_set_active($targetId, $uaAction === 'enable');
            hr_flash('success', ($uaAction === 'enable' ? 'Turned on ' : 'Turned off ') . $targetName . '.' . ($uaAction === 'disable' ? ' They were signed out everywhere.' : ''));
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self());
}

// ================== Handle Delete ==================
// A POST with the form token (app/Support/system/csrf-guard.php): a link can no longer delete.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    $deleteId = (string) $_POST['delete'];
    try {
        if ($blocked = ua_manage_block_reason('delete', $deleteId)) {
            throw new RuntimeException($blocked);
        }
        hr_step_up_require('delete a user account');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        hr_redirect(hr_self());
    }

    $accounts->delete($deleteId);
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// ================== Handle Update ==================
$imageUploadError = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {
    $user_id    = (string) $_POST['user_id'];
    if ($blocked = ua_manage_block_reason('edit', $user_id)) {
        hr_flash('danger', $blocked);
        hr_redirect(hr_self());
    }
    $imageUploadError = $accounts->update($user_id, [
        'first_name' => $_POST['first_name'], 'last_name' => $_POST['last_name'], 'phone' => $_POST['phone'],
        'address' => $_POST['address'], 'timezone' => $_POST['timezone'], 'locale' => $_POST['locale'],
    ], $_FILES['reference_image'] ?? null);

    // Redirect back to the same page
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// ================== Fetch Records ==================
$users = $accounts->all();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require APP_ROOT . '/resources/views/shared/user/user-profile.php';
