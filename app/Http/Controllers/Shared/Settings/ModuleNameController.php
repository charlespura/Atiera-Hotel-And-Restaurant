<?php

/**
 * Settings → System status (administrators). Replaces the old "Module Status" heartbeat list, which called a
 * module OFFLINE whenever nobody had opened its page for five minutes and compared MySQL times with PHP's clock.
 * It now shows, for all ten departments and the guest website: whether the database tables are installed (and
 * which SQL file to import), when something last changed (audit trail), email and Discord delivery, and the
 * .env settings a live server needs. Logic: app/Support/system/system-status.php.
 * (/shared/settings/module-name.php through public/router.php, which signs the user in first.) The page is resources/views/shared/settings/module-name.php.
 */
require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)
require_once APP_ROOT . '/app/Support/system/system-status.php';
require_once APP_ROOT . '/app/Support/system/backup.php';

$Main = hr_db();

$departments = app_system_department_status($Main);
$email = app_system_email_status($Main);
$discord = app_system_discord_status($Main);
$settings = app_system_setting_checks();
$visits = app_system_page_visits($Main);
$backupHealth = backup_health();
$backupStatus = backup_status();
$backupFiles = backup_list();

$ready = count(array_filter($departments, static fn ($d) => $d['state'] === 'ready'));
$changesThisWeek = array_sum(array_column($departments, 'week_changes'));
// Email has a queue, so "ok" means it is really sending. Discord has none: "ok" only means it is set up without failures.
$deliveryLabel = ['ok' => ['Working', 'success'], 'warning' => ['Needs attention', 'warning'], 'off' => ['Not set up', 'neutral']];
$discordLabel = ['ok' => ['Set up', 'success']] + $deliveryLabel;
$e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

require APP_ROOT . '/resources/views/shared/settings/module-name.php';
