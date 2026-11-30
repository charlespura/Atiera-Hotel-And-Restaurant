<?php
/**
 * Settings > Session Timeout. The Super Admin sets how many minutes without activity sign someone out (5–60).
 * Roles with security.2fa.required (admin and money roles) never get more than 15 minutes. Rules: app/Support/session_timeout.php.
 * Every change is in the audit trail (settings.idle_timeout_changed).
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php';
require_once HR3_ROOT . '/app/Support/session_timeout.php';

if (!hr_can('system.settings.manage')) {
    hr_forbidden('Only someone with the system.settings.manage permission (Super Admin) can change the session timeout.');
}

$ready = true;
try {
    $conn->query('SELECT 1 FROM system_settings LIMIT 1');
} catch (Throwable $error) {
    $ready = false;
}

if (hr_is_post()) {
    hr_csrf_check();
    $minutes = (int) hr_in('minutes');
    if ($minutes < HR3_IDLE_MIN_MINUTES || $minutes > HR3_IDLE_MAX_MINUTES) {
        hr_flash('danger', 'Choose between ' . HR3_IDLE_MIN_MINUTES . ' and ' . HR3_IDLE_MAX_MINUTES . ' minutes.');
        hr_redirect(hr_self());
    }
    try {
        $before = hr3_idle_save($conn, $minutes, (string) $_SESSION['user_id']);
        if ($before === $minutes) {
            hr_flash('info', 'Nothing changed.');
        } else {
            hr_audit('settings.idle_timeout_changed', ['from' => $before, 'to' => $minutes], null,
                ['description' => 'Changed the session timeout from ' . $before . ' to ' . $minutes . ' minutes']);
            hr_flash('success', 'Session timeout set to ' . $minutes . ' minutes. It applies from each person\'s next page.');
        }
    } catch (Throwable $error) {
        error_log('Session timeout page: ' . $error->getMessage());
        hr_flash('danger', 'Could not save. Import database/migrations/20261219_session_timeout.sql first.');
    }
    hr_redirect(hr_self());
}

$current = hr3_idle_setting($conn, true);
require_once HR3_ROOT . '/app/Support/login_security.php';
try {
    $strictRoles = hr3_auth_2fa_role_names($conn); // roles with security.2fa.required, for the explanation below
} catch (Throwable $error) {
    $strictRoles = [];
}
$choices = [5, 10, 15, 20, 30, 45, 60];
if (!in_array($current, $choices, true)) {
    $choices[] = $current;
    sort($choices);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Settings | Session Timeout</title>
<link rel="icon" type="image/png" href="../picture/logo2.png" />
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
<link rel="stylesheet" href="<?= hr_e(hr3_url('/assets/css/hr-modules.css')) ?>">
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
  <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>
  <div class="flex-1 flex flex-col overflow-y-auto">
    <main class="p-6 space-y-4 hr-page">
      <div class="flex items-center justify-between border-b">
        <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Settings | Session Timeout</h2>
        <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
      </div>
      <?php include __DIR__ . '/../user/settingNavbar.php'; ?>
      <?php hr_render_flashes(); ?>

      <?php if (!$ready): ?>
        <div class="hr-alert hr-alert-warning">Import <strong>database/migrations/20261219_session_timeout.sql</strong> to change the timeout.
          Until then everyone is signed out after <?= HR3_IDLE_DEFAULT_MINUTES ?> minutes.</div>
      <?php endif; ?>

      <form method="post" class="hr-card">
        <?= hr_csrf_field() ?>
        <div class="hr-card-title">Sign out after inactivity <small>Now <?= (int) $current ?> minutes</small></div>
        <label for="idleMinutes" class="hr-muted" style="display:block;margin-bottom:6px">Minutes without activity before someone is signed out</label>
        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
          <select class="hr-input" id="idleMinutes" name="minutes" style="max-width:200px"<?= $ready ? '' : ' disabled' ?>>
            <?php foreach ($choices as $choice): ?>
              <option value="<?= $choice ?>"<?= $choice === $current ? ' selected' : '' ?>><?= $choice ?> minutes<?= $choice === HR3_IDLE_DEFAULT_MINUTES ? ' (default)' : '' ?></option>
            <?php endforeach; ?>
          </select>
          <button class="ui-button ui-button-primary" type="submit"<?= $ready ? '' : ' disabled' ?>>Save timeout</button>
        </div>
      </form>

      <section class="hr-card">
        <div class="hr-card-title">How it works</div>
        <ul style="margin:0;padding-left:18px;line-height:1.7">
          <li>A warning appears one minute before sign-out, with a <strong>Stay signed in</strong> button.</li>
          <li>Activity in any open ATIERA tab keeps all tabs signed in.</li>
          <li><strong><?= hr_e(implode(', ', $strictRoles) ?: 'Roles with security.2fa.required') ?></strong> are never given more than
            <?= HR3_IDLE_STRICT_MAX_MINUTES ?> minutes: these accounts control users, pay and company money.</li>
          <li>The new time applies from each person's next page. "Remember me" still signs people back in after a timeout.</li>
          <li>Every change is recorded in the audit trail.</li>
        </ul>
      </section>
    </main>
  </div>
</div>
</body>
</html>
