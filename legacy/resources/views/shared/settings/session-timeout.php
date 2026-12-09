<?php
/**
 * shared/settings/session-timeout.php, drawn by app/Http/Controllers/Shared/Settings/SessionTimeoutController.php.
 *
 * Values from the controller: $choices, $current, $ready, $strictRoles.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Settings | Session Timeout'); ?>
<link rel="stylesheet" href="<?= hr_e(app_url('/assets/css/hr-modules.css')) ?>">
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Settings | Session Timeout', 'settings'); ?>

      <?php hr_render_flashes(); ?>

      <?php if (!$ready): ?>
        <div class="hr-alert hr-alert-warning">Import <strong>database/migrations/20261219_session_timeout.sql</strong> to change the timeout.
          Until then everyone is signed out after <?= APP_IDLE_DEFAULT_MINUTES ?> minutes.</div>
      <?php endif; ?>

      <form method="post" class="hr-card">
        <?= hr_csrf_field() ?>
        <div class="hr-card-title">Sign out after inactivity <small>Now <?= (int) $current ?> minutes</small></div>
        <label for="idleMinutes" class="hr-muted" style="display:block;margin-bottom:6px">Minutes without activity before someone is signed out</label>
        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
          <select class="hr-input" id="idleMinutes" name="minutes" style="max-width:200px"<?= $ready ? '' : ' disabled' ?>>
            <?php foreach ($choices as $choice): ?>
              <option value="<?= $choice ?>"<?= $choice === $current ? ' selected' : '' ?>><?= $choice ?> minutes<?= $choice === APP_IDLE_DEFAULT_MINUTES ? ' (default)' : '' ?></option>
            <?php endforeach; ?>
          </select>
          <button class="ui-button ui-button-primary" type="submit" data-step-up<?= $ready ? '' : ' disabled' ?>>Save timeout</button>
        </div>
      </form>

      <section class="hr-card">
        <div class="hr-card-title">How it works</div>
        <ul style="margin:0;padding-left:18px;line-height:1.7">
          <li>A warning appears one minute before sign-out, with a <strong>Stay signed in</strong> button.</li>
          <li>Activity in any open ATIERA tab keeps all tabs signed in.</li>
          <li><strong><?= hr_e(implode(', ', $strictRoles) ?: 'Roles with security.2fa.required') ?></strong> are never given more than
            <?= APP_IDLE_STRICT_MAX_MINUTES ?> minutes: these accounts control users, pay and company money.</li>
          <li>The new time applies from each person's next page. "Remember me" still signs people back in after a timeout.</li>
          <li>Every change is recorded in the audit trail.</li>
        </ul>
      </section>
    <?php hr_shell_close(); ?>
</div>
</body>
</html>
