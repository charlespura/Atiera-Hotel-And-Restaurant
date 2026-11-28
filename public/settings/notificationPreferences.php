<?php
/**
 * Settings → Notification Preferences: where each person gets their notifications.
 *   Everything      Bell / Email / Discord for all notifications (notification_preferences, one row per person)
 *   By department   Bell / Email / Discord per department (notification_department_preferences)
 * A channel is on when both switches are on. Work waiting for the person (requests to approve, tasks assigned
 * to them) always shows in the bell; email and Discord follow the switches. Rules: app/Support/notification_preferences.php.
 */
require_once __DIR__ . '/../../app/Support/navigation.php';
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php'; // form token and flash messages
require_once HR3_ROOT . '/app/Support/notification_preferences.php';

if (session_status() === PHP_SESSION_NONE) session_start();

include __DIR__ . '/../../config/database/main.php';
$Main = $conn;
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

if (!isset($_SESSION['user_id'])) {
    die('Access denied - Please login');
}

$userId = (string) $_SESSION['user_id'];
$employeeId = null;
$stmt = $empConn->prepare('SELECT employee_id FROM employees WHERE user_id = ?');
if ($stmt) {
    $stmt->bind_param('s', $userId);
    $stmt->execute();
    $employeeId = $stmt->get_result()->fetch_column() ?: null;
    $stmt->close();
}

$discordConnected = false;
$discordUsername = '';
$stmt = $Main->prepare('SELECT discord_id, username FROM employee_discord WHERE employee_id = ?');
if ($stmt) {
    $stmt->bind_param('s', $employeeId);
    $stmt->execute();
    if ($row = $stmt->get_result()->fetch_assoc()) {
        $discordConnected = !empty($row['discord_id']);
        $discordUsername = (string) ($row['username'] ?? '');
    }
    $stmt->close();
}

$departments = hr_notification_departments();
$channels = ['bell' => 'Bell', 'email' => 'Email', 'discord' => 'Discord'];
$prefs = app_notification_user_preferences($Main, $userId);

/* ---------- Save ---------- */
if (hr_is_post() && isset($_POST['update_preferences'])) {
    hr_csrf_check();
    $checked = static fn (array $values, string $channel): int => isset($values[$channel]) ? 1 : 0;
    $all = is_array($_POST['all'] ?? null) ? $_POST['all'] : [];
    $byDepartment = is_array($_POST['dept'] ?? null) ? $_POST['dept'] : [];
    // Discord switches are only on the form when Discord is connected; otherwise keep what was saved.
    $discordFrom = static fn (array $values, bool $saved): int => $discordConnected ? $checked($values, 'discord') : (int) $saved;

    $bell = $checked($all, 'bell');
    $email = $checked($all, 'email');
    $discord = $discordFrom($all, $prefs['discord']);
    $stmt = $Main->prepare('INSERT INTO notification_preferences (user_id, employee_id, is_email_enabled, is_in_app_enabled, is_discord_enabled)
                            VALUES (?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE employee_id = VALUES(employee_id), is_email_enabled = VALUES(is_email_enabled),
                                                    is_in_app_enabled = VALUES(is_in_app_enabled), is_discord_enabled = VALUES(is_discord_enabled)');
    $stmt->bind_param('ssiii', $userId, $employeeId, $email, $bell, $discord);
    $stmt->execute();
    $stmt->close();

    try {
        $stmt = $Main->prepare('INSERT INTO notification_department_preferences (user_id, department, is_in_app_enabled, is_email_enabled, is_discord_enabled)
                                VALUES (?, ?, ?, ?, ?)
                                ON DUPLICATE KEY UPDATE is_in_app_enabled = VALUES(is_in_app_enabled), is_email_enabled = VALUES(is_email_enabled),
                                                        is_discord_enabled = VALUES(is_discord_enabled)');
        foreach (array_keys($departments) as $code) {
            $values = is_array($byDepartment[$code] ?? null) ? $byDepartment[$code] : [];
            $deptBell = $checked($values, 'bell');
            $deptEmail = $checked($values, 'email');
            $deptDiscord = $discordFrom($values, $prefs['departments'][$code]['discord']);
            $stmt->bind_param('ssiii', $userId, $code, $deptBell, $deptEmail, $deptDiscord);
            $stmt->execute();
        }
        $stmt->close();
        hr_flash('success', 'Your notification preferences are saved.');
    } catch (Throwable $error) {
        error_log('Saving department notification preferences failed: ' . $error->getMessage());
        hr_flash('warning', 'Your switches for everything are saved. The per-department switches need the 20261206_notification_upgrade.sql migration.');
    }
    hr_redirect('notificationPreferences.php');
}

$e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Settings | Notification Preferences</title>
    <link rel="icon" type="image/png" href="../picture/logo2.png" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
    <style>
        .notification-settings { width: 100%; max-width: 46rem; min-width: 0; margin-inline: auto; display: grid; gap: 20px; }
        .pref-card { border: 1px solid var(--border); background: var(--surface); color: var(--text); border-radius: 14px; overflow: hidden; }
        .pref-card-header { padding: 18px 22px; background: var(--surface-muted); border-bottom: 1px solid var(--border); }
        .pref-card-header h3 { margin: 0; color: var(--text); font-size: 16px; font-weight: 650; }
        .pref-card-header p { margin: 4px 0 0; color: var(--muted); font-size: 13px; line-height: 1.55; }
        .pref-card-body { padding: 18px 22px; }
        .pref-flashes { display: grid; gap: 8px; }
        .pref-discord { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
        .pref-discord strong { display: block; color: var(--text); font-weight: 600; }
        .pref-discord span, .pref-muted { color: var(--muted); font-size: 13px; }
        .pref-badge { font-size: 12px; font-weight: 600; padding: 3px 10px; border-radius: 999px; }
        .pref-badge.is-on { background: var(--success-bg); color: var(--success-text); }
        .pref-badge.is-off { background: var(--warning-bg); color: var(--warning-text); }
        .pref-switches { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
        .pref-switch { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 14px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface); }
        .pref-switch strong { color: var(--text); font-size: 14px; }
        .toggle-switch { position: relative; display: inline-block; flex: 0 0 48px; width: 48px; height: 26px; }
        .toggle-switch input { opacity: 0; width: 0; height: 0; }
        .toggle-slider { position: absolute; inset: 0; cursor: pointer; background: var(--border); transition: .2s; border-radius: 26px; }
        .toggle-slider::before { position: absolute; content: ""; height: 20px; width: 20px; left: 3px; bottom: 3px; background: var(--surface); transition: .2s; border-radius: 50%; }
        input:checked + .toggle-slider { background: var(--accent-strong); }
        input:checked + .toggle-slider::before { transform: translateX(22px); }
        .toggle-switch input:focus-visible + .toggle-slider { outline: 2px solid var(--accent); outline-offset: 3px; }
        input:disabled + .toggle-slider { opacity: .45; cursor: not-allowed; }
        .pref-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .pref-table th { text-align: center; color: var(--muted); font-size: 12px; font-weight: 650; text-transform: uppercase; letter-spacing: .04em; padding: 0 6px 10px; }
        .pref-table th:first-child, .pref-table td:first-child { text-align: left; }
        .pref-table td { padding: 10px 6px; border-top: 1px solid var(--border); text-align: center; color: var(--text); }
        .pref-table td:first-child { overflow-wrap: anywhere; }
        .pref-table input[type="checkbox"] { width: 18px; height: 18px; accent-color: var(--accent-strong); cursor: pointer; }
        .pref-table input[type="checkbox"]:disabled { cursor: not-allowed; }
        .pref-table .is-muted { opacity: .45; }
        .pref-note { margin: 14px 0 0; padding: 12px 14px; border-radius: 10px; background: var(--info-bg); color: var(--info-text); font-size: 13px; line-height: 1.55; }
        .pref-actions { display: flex; justify-content: flex-end; }
        .pref-save { padding: 9px 22px; border-radius: 10px; background: var(--accent-strong); color: #fff; font-weight: 600; }
        .pref-save:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        @media (max-width: 640px) {
            .pref-switches { grid-template-columns: 1fr; }
            .pref-card-header, .pref-card-body { padding: 16px; }
        }
    </style>
</head>
<body class="h-screen overflow-hidden bg-gray-50">
    <div class="flex h-full">
        <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>
        <div class="flex-1 flex flex-col overflow-y-auto">
            <main class="p-6 space-y-6">
                <div class="flex items-center justify-between border-b ">
                    <h2 class="text-xl font-semibold text-gray-800">Setting | Notification Preferences</h2>
                    <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
                </div>

                <?php include __DIR__ . '/../user/settingNavbar.php'; ?>

                <form method="POST" class="notification-settings" id="notificationPreferences">
                    <?= hr_csrf_field() ?>
                    <?php if (!empty($_SESSION['hr_flash'])): ?><div class="pref-flashes"><?php hr_render_flashes(); ?></div><?php endif; ?>

                    <section class="pref-card">
                        <div class="pref-card-body pref-discord">
                            <div>
                                <strong>Discord</strong>
                                <?php if ($discordConnected): ?>
                                    <span>Connected as <?= $e($discordUsername) ?>. Notifications arrive as DMs from the ATIERA bot.</span>
                                <?php else: ?>
                                    <span><a href="<?= hr3_url() ?>/user/setting.php" class="text-blue-600 hover:underline">Connect your Discord account</a> to get notifications as DMs.</span>
                                <?php endif; ?>
                            </div>
                            <span class="pref-badge <?= $discordConnected ? 'is-on' : 'is-off' ?>"><?= $discordConnected ? 'Connected' : 'Not connected' ?></span>
                        </div>
                    </section>

                    <section class="pref-card">
                        <div class="pref-card-header">
                            <h3>Everything</h3>
                            <p>Turn a channel off here to stop it for every department.</p>
                        </div>
                        <div class="pref-card-body pref-switches">
                            <?php foreach ($channels as $channel => $label): $disabled = $channel === 'discord' && !$discordConnected; ?>
                                <label class="pref-switch">
                                    <strong><?= $e($label) ?></strong>
                                    <span class="toggle-switch">
                                        <input type="checkbox" name="all[<?= $e($channel) ?>]" value="1" data-channel="<?= $e($channel) ?>"
                                               aria-label="<?= $e($label) ?> for everything" <?= $prefs[$channel] ? 'checked' : '' ?> <?= $disabled ? 'disabled' : '' ?>>
                                        <span class="toggle-slider"></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <section class="pref-card">
                        <div class="pref-card-header">
                            <h3>By department</h3>
                            <p>Choose where each department's notifications reach you.</p>
                        </div>
                        <div class="pref-card-body">
                            <table class="pref-table">
                                <thead>
                                    <tr><th scope="col">Department</th><?php foreach ($channels as $label): ?><th scope="col"><?= $e($label) ?></th><?php endforeach; ?></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($departments as $code => $label): ?>
                                        <tr>
                                            <td><?= $e($label) ?></td>
                                            <?php foreach ($channels as $channel => $channelLabel): $disabled = $channel === 'discord' && !$discordConnected; ?>
                                                <td data-channel="<?= $e($channel) ?>">
                                                    <input type="checkbox" name="dept[<?= $e($code) ?>][<?= $e($channel) ?>]" value="1"
                                                           aria-label="<?= $e("$channelLabel: $label") ?>"
                                                           <?= $prefs['departments'][$code][$channel] ? 'checked' : '' ?> <?= $disabled ? 'disabled' : '' ?>>
                                                </td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <p class="pref-note">Work waiting for you, such as requests to approve and tasks assigned to you, always shows in the bell, even when the bell is off here. Email and Discord follow these switches.</p>
                        </div>
                    </section>

                    <div class="pref-actions">
                        <button type="submit" name="update_preferences" value="1" class="pref-save">Save preferences</button>
                    </div>
                </form>
            </main>
        </div>
    </div>

    <script>
        // A channel turned off for everything dims its department column (the department switches are kept).
        (function () {
            const form = document.getElementById('notificationPreferences');
            if (!form) return;
            function sync() {
                form.querySelectorAll('input[name^="all["]').forEach(master => {
                    form.querySelectorAll(`td[data-channel="${master.dataset.channel}"]`).forEach(cell => {
                        cell.classList.toggle('is-muted', !master.checked);
                    });
                });
            }
            form.addEventListener('change', sync);
            sync();
        })();
    </script>
</body>
</html>
