<?php

/**
 * Settings → Notification Preferences: where each person gets their notifications.
 *   Everything      Bell / Email / Discord for all notifications (notification_preferences, one row per person)
 *   By department   Bell / Email / Discord per department (notification_department_preferences)
 * A channel is on when both switches are on. Work waiting for the person (requests to approve, tasks assigned
 * to them) always shows in the bell; email and Discord follow the switches. Rules: app/Shared/Notifications/notification-preferences.php.
 * (/shared/settings/notification-preferences.php through public/router.php, which signs the user in first.)
 * The reads and the save are in app/Shared/Settings/NotificationPreferenceService.php; the page is resources/views/shared/settings/notification-preferences.php.
 */

use Atiera\Shared\Settings\NotificationPreferenceService;

require_once APP_ROOT . '/app/Support/system/hr.php'; // form token and flash messages
require_once APP_ROOT . '/app/Shared/Notifications/notification-preferences.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$Main = hr_db(); // the shared database connection (app/Support/system/db.php)

if (!isset($_SESSION['user_id'])) {
    die('Access denied - Please login');
}

$userId = (string) $_SESSION['user_id'];
$preferences = new NotificationPreferenceService($Main, $userId);
$employeeId = $preferences->employeeId();
[$discordConnected, $discordUsername] = $preferences->discord($employeeId);

$departments = hr_notification_departments();
$channels = ['bell' => 'Bell', 'email' => 'Email', 'discord' => 'Discord'];
$prefs = $preferences->preferences();

/* ---------- Save ---------- */
if (hr_is_post() && isset($_POST['update_preferences'])) {
    hr_csrf_check();
    $all = is_array($_POST['all'] ?? null) ? $_POST['all'] : [];
    $byDepartment = is_array($_POST['dept'] ?? null) ? $_POST['dept'] : [];
    if ($preferences->save($employeeId, $all, $byDepartment, $departments, $prefs, $discordConnected)) {
        hr_flash('success', 'Your notification preferences are saved.');
    } else {
        hr_flash('warning', 'Your switches for everything are saved. The per-department switches need the 20261206_notification_upgrade.sql migration.');
    }
    hr_redirect('notification-preferences.php');
}

$e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$signInEmail = $preferences->signInEmail();
$channelInfo = [
    'bell' => ['icon' => 'bell', 'text' => 'The bell at the top of every page'],
    'email' => ['icon' => 'mail', 'text' => $signInEmail !== '' ? 'Sent to ' . $signInEmail : 'Sent to your sign-in email'],
    'discord' => ['icon' => 'message-circle', 'text' => $discordConnected ? 'DMs from the ATIERA bot to ' . $discordUsername : 'Not connected yet'],
];
// "HR1 · Talent Acquisition" shows as a code chip plus the name; one-word groups show the name only.
$departmentParts = static function (string $code, string $label): array {
    $prefix = $code . ' · ';
    return str_starts_with($label, $prefix) ? [$code, substr($label, strlen($prefix))] : ['', $label];
};

require APP_ROOT . '/resources/views/shared/settings/notification-preferences.php';
