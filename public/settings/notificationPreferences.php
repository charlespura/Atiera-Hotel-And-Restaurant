<?php
/**
 * Settings → Notification Preferences: where each person gets their notifications.
 *   Everything      Bell / Email / Discord for all notifications (notification_preferences, one row per person)
 *   By department   Bell / Email / Discord per department (notification_department_preferences)
 * A channel is on when both switches are on. Work waiting for the person (requests to approve, tasks assigned
 * to them) always shows in the bell; email and Discord follow the switches. Rules: app/Support/notification_preferences.php.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php'; // form token and flash messages
require_once APP_ROOT . '/app/Support/notification_preferences.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$Main = hr_db(); // the shared database connection (app/Support/db.php)

if (!isset($_SESSION['user_id'])) {
    die('Access denied - Please login');
}

$userId = (string) $_SESSION['user_id'];
$employeeId = null;
$employeeId = hr_val('SELECT employee_id FROM employees WHERE user_id = ?', [$userId]) ?: null;

$discordConnected = false;
$discordUsername = '';
if ($row = hr_one('SELECT discord_id, username FROM employee_discord WHERE employee_id = ?', [$employeeId])) {
    $discordConnected = !empty($row['discord_id']);
    $discordUsername = (string) ($row['username'] ?? '');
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
    hr_exec(
        'INSERT INTO notification_preferences (user_id, employee_id, is_email_enabled, is_in_app_enabled, is_discord_enabled)
                            VALUES (?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE employee_id = VALUES(employee_id), is_email_enabled = VALUES(is_email_enabled),
                                                    is_in_app_enabled = VALUES(is_in_app_enabled), is_discord_enabled = VALUES(is_discord_enabled)',
        [$userId, $employeeId, $email, $bell, $discord]
    );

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
$signInEmail = (string) hr_val('SELECT email FROM users WHERE user_id = ?', [$userId]);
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Settings | Notification Preferences'); ?>
    <style>
        .np { display: grid; gap: 20px; min-width: 0; }
        .np-grid { display: grid; gap: 20px; grid-template-columns: minmax(0, 1fr); align-items: start; }
        @media (min-width: 1100px) { .np-grid { grid-template-columns: 340px minmax(0, 1fr); } .np-side { position: sticky; top: 0; } }
        .np-side { display: grid; gap: 16px; }
        .np .hr-card { padding: 20px; }
        .np .hr-card-title { margin-bottom: 4px; }
        .np-sub { margin: 0 0 16px; color: var(--muted); font-size: 13px; line-height: 1.5; }
        .np-channel { display: grid; grid-template-columns: 36px minmax(0, 1fr) auto; gap: 12px; align-items: center; padding: 12px 0; border-top: 1px solid var(--border); cursor: pointer; }
        .np-channel:first-of-type { border-top: 0; padding-top: 0; }
        .np-channel.is-disabled { cursor: default; }
        .np-icon { width: 36px; height: 36px; border-radius: 10px; display: grid; place-items: center; background: var(--accent-soft); color: var(--accent); }
        .np-icon svg { width: 18px; height: 18px; }
        .np-channel strong { display: block; color: var(--text); font-size: 14px; font-weight: 600; }
        .np-channel small { display: block; margin-top: 2px; color: var(--muted); font-size: 12px; font-weight: 400; overflow-wrap: anywhere; }
        .np-channel small a { color: var(--accent); font-weight: 600; }
        .np-status { display: inline-flex; align-items: center; gap: 4px; margin-left: 6px; font-size: 11px; font-weight: 600; padding: 1px 8px; border-radius: 999px; vertical-align: 1px; }
        .np-status.is-on { background: var(--success-bg); color: var(--success-text); }
        .np-status.is-off { background: var(--warning-bg); color: var(--warning-text); }
        .toggle-switch { position: relative; display: inline-block; flex: 0 0 44px; width: 44px; height: 24px; }
        .toggle-switch input { position: absolute; opacity: 0; width: 0; height: 0; }
        .toggle-slider { position: absolute; inset: 0; cursor: pointer; background: var(--border); transition: .2s; border-radius: 24px; }
        .toggle-slider::before { position: absolute; content: ""; height: 18px; width: 18px; left: 3px; bottom: 3px; background: var(--surface); transition: .2s; border-radius: 50%; box-shadow: 0 1px 2px rgb(0 0 0 / .2); }
        input:checked + .toggle-slider { background: var(--accent-strong); }
        input:checked + .toggle-slider::before { transform: translateX(20px); }
        .toggle-switch input:focus-visible + .toggle-slider { outline: 2px solid var(--accent); outline-offset: 3px; }
        input:disabled + .toggle-slider { opacity: .45; cursor: not-allowed; }
        .np-note { display: flex; gap: 10px; margin: 0; padding: 12px 14px; border-radius: 12px; background: var(--info-bg); color: var(--info-text); font-size: 13px; line-height: 1.5; }
        .np-note svg { flex: none; width: 16px; height: 16px; margin-top: 2px; }
        .np-table-wrap { overflow-x: auto; border: 1px solid var(--border); border-radius: 12px; }
        .np-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .np-table th { padding: 10px 12px; background: var(--surface-muted); color: var(--muted); font-size: 12px; font-weight: 650; text-align: center; vertical-align: bottom; border-bottom: 1px solid var(--border); }
        .np-table th:first-child { text-align: left; }
        .np-col-head { display: grid; justify-items: center; gap: 4px; }
        .np-col-name { display: inline-flex; align-items: center; gap: 5px; color: var(--text); text-transform: none; letter-spacing: 0; font-size: 13px; }
        .np-col-name svg { width: 14px; height: 14px; color: var(--muted); }
        .np-col-actions { display: inline-flex; gap: 2px; font-weight: 500; }
        .np-col-actions button { border: 0; background: none; padding: 1px 4px; border-radius: 4px; color: var(--accent); font-size: 11px; cursor: pointer; }
        .np-col-actions button:hover { background: var(--accent-soft); }
        .np-col-actions button:disabled { color: var(--muted); cursor: not-allowed; background: none; }
        .np-table td { padding: 10px 12px; border-top: 1px solid var(--border); text-align: center; color: var(--text); }
        .np-table tbody tr:first-child td { border-top: 0; }
        .np-table tbody tr:hover td { background: var(--surface-muted); }
        .np-table td:first-child { text-align: left; }
        .np-dept { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .np-code { flex: none; min-width: 54px; padding: 2px 8px; border-radius: 6px; background: var(--surface-muted); border: 1px solid var(--border); color: var(--muted); font-size: 11px; font-weight: 700; text-align: center; }
        .np-table input[type="checkbox"] { width: 18px; height: 18px; accent-color: var(--accent-strong); cursor: pointer; vertical-align: middle; }
        .np-table input[type="checkbox"]:disabled { cursor: not-allowed; }
        .np-table .is-muted input { opacity: .35; }
        .np-savebar { position: sticky; bottom: 0; z-index: 5; display: flex; align-items: center; justify-content: flex-end; gap: 12px; padding: 12px 16px;
            background: var(--surface); border: 1px solid var(--border); border-radius: 14px; box-shadow: 0 -4px 16px rgb(15 23 42 / .06); }
        .np-dirty { margin-right: auto; color: var(--warning-text); font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
        .np-dirty::before { content: ""; width: 8px; height: 8px; border-radius: 50%; background: currentColor; }
        @media (max-width: 640px) { .np .hr-card { padding: 16px; } .np-code { display: none; } }
    </style>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Settings | Notification Preferences', 'settings'); ?>

<form method="POST" class="np" id="notificationPreferences">
    <?= hr_csrf_field() ?>
    <?php if (!empty($_SESSION['hr_flash'])): ?><div class="grid gap-2"><?php hr_render_flashes(); ?></div><?php endif; ?>

    <div class="np-grid">
        <aside class="np-side">
            <section class="hr-card" aria-labelledby="npChannelsTitle">
                <div class="hr-card-title" id="npChannelsTitle">Channels</div>
                <p class="np-sub">Turn a channel off to stop it for every department.</p>
                <?php foreach ($channels as $channel => $label): $disabled = $channel === 'discord' && !$discordConnected; ?>
                    <label class="np-channel<?= $disabled ? ' is-disabled' : '' ?>">
                        <span class="np-icon" aria-hidden="true"><i data-lucide="<?= $e($channelInfo[$channel]['icon']) ?>"></i></span>
                        <span>
                            <strong><?= $e($label) ?><?php if ($channel === 'discord'): ?><span class="np-status <?= $discordConnected ? 'is-on' : 'is-off' ?>"><?= $discordConnected ? 'Connected' : 'Not connected' ?></span><?php endif; ?></strong>
                            <small><?= $e($channelInfo[$channel]['text']) ?><?php if ($disabled): ?> · <a href="<?= app_url() ?>/user/setting.php">Connect Discord</a><?php endif; ?></small>
                        </span>
                        <span class="toggle-switch">
                            <input type="checkbox" name="all[<?= $e($channel) ?>]" value="1" data-channel="<?= $e($channel) ?>"
                                   aria-label="<?= $e($label) ?> for everything" <?= $prefs[$channel] ? 'checked' : '' ?> <?= $disabled ? 'disabled' : '' ?>>
                            <span class="toggle-slider"></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </section>
            <p class="np-note"><i data-lucide="info" aria-hidden="true"></i><span>Work waiting for you, such as requests to approve and tasks assigned to you, always shows in the bell, even when the bell is off here. Email and Discord follow these switches.</span></p>
        </aside>

        <section class="hr-card" aria-labelledby="npDeptTitle">
            <div class="hr-card-title" id="npDeptTitle">By department</div>
            <p class="np-sub">Choose where each department's notifications reach you. A dimmed column is off under Channels.</p>
            <div class="np-table-wrap">
                <table class="np-table">
                    <thead>
                        <tr>
                            <th scope="col">Department</th>
                            <?php foreach ($channels as $channel => $label): $disabled = $channel === 'discord' && !$discordConnected; ?>
                                <th scope="col">
                                    <span class="np-col-head">
                                        <span class="np-col-name"><i data-lucide="<?= $e($channelInfo[$channel]['icon']) ?>" aria-hidden="true"></i><?= $e($label) ?></span>
                                        <span class="np-col-actions">
                                            <button type="button" data-col-set="<?= $e($channel) ?>" data-value="1" <?= $disabled ? 'disabled' : '' ?> aria-label="Turn <?= $e($label) ?> on for every department">All</button>
                                            <button type="button" data-col-set="<?= $e($channel) ?>" data-value="0" <?= $disabled ? 'disabled' : '' ?> aria-label="Turn <?= $e($label) ?> off for every department">None</button>
                                        </span>
                                    </span>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($departments as $code => $label): [$chip, $name] = $departmentParts((string) $code, (string) $label); ?>
                            <tr>
                                <td><span class="np-dept"><?php if ($chip !== ''): ?><span class="np-code"><?= $e($chip) ?></span><?php endif; ?><span><?= $e($name) ?></span></span></td>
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
            </div>
        </section>
    </div>

    <div class="np-savebar">
        <span class="np-dirty" id="npDirty" hidden>Unsaved changes</span>
        <button type="submit" name="update_preferences" value="1" class="ui-button ui-button-primary">Save preferences</button>
    </div>
</form>
<?php hr_shell_close(); ?>
</div>

<script>
    // A channel turned off under Channels dims its department column (the department switches are kept).
    // All / None set a whole column; any change shows "Unsaved changes" until the form is saved.
    (function () {
        const form = document.getElementById('notificationPreferences');
        if (!form) return;
        const dirty = document.getElementById('npDirty');
        function sync() {
            form.querySelectorAll('input[name^="all["]').forEach(master => {
                form.querySelectorAll(`td[data-channel="${master.dataset.channel}"]`).forEach(cell => {
                    cell.classList.toggle('is-muted', !master.checked);
                    cell.title = master.checked ? '' : 'Off for every department under Channels';
                });
            });
        }
        form.addEventListener('change', () => { sync(); dirty.hidden = false; });
        form.querySelectorAll('[data-col-set]').forEach(button => {
            button.addEventListener('click', () => {
                const on = button.dataset.value === '1';
                form.querySelectorAll(`td[data-channel="${button.dataset.colSet}"] input:not(:disabled)`).forEach(box => { box.checked = on; });
                dirty.hidden = false;
            });
        });
        form.addEventListener('submit', () => { dirty.hidden = true; });
        sync();
        if (window.lucide && lucide.createIcons) lucide.createIcons();
    })();
</script>
</body>
</html>
