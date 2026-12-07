<?php

/**
 * Where Discord sends people back after "Connect with Discord" (Roster, Settings). Links the Discord account to the
 * signed-in employee when the one-time token matches (app/Support/hr3/discord.php), then returns to the page the
 * link was on.
 */
require_once __DIR__ . '/../../../bootstrap/app.php'; // sign-in, form token, permissions, audit trail and page access
require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/hr3/discord.php';

$back = (string) ($_SESSION['discord_oauth_back'] ?? '/hr3/shift/assign-shift.php');
unset($_SESSION['discord_oauth_back']);
if (!preg_match('#^/[A-Za-z0-9_/.-]+\.php$#', $back)) {
    $back = '/hr3/shift/assign-shift.php';
}

if (isset($_GET['error'])) {
    unset($_SESSION['discord_oauth_state']);
    hr_flash('info', 'Discord was not connected.');
} else {
    $result = hr3_discord_complete((string) $_SESSION['employee_id'], (string) ($_GET['state'] ?? ''), (string) ($_GET['code'] ?? ''));
    hr_flash($result['ok'] ? 'success' : 'danger', $result['message']);
}
hr_redirect(app_url($back));
