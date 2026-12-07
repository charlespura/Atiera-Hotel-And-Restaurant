<?php
/**
 * shared/settings/notification-management.php, drawn by app/Http/Controllers/Shared/Settings/NotificationManagementController.php.
 *
 * Values from the controller: $departmentOn, $departments, $e, $filteredTotal, $filters, $select, $typeOptions.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Settings | Notification Management'); ?>
<link rel="stylesheet" href="<?= app_url() ?>/assets/css/hr-modules.css">
<style>
  .notif-groups { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
  .notif-group { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 16px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface); }
  .notif-group strong { display: block; color: var(--text); }
  .notif-group form { margin: 0; }
  .notif-title { font-weight: 600; color: var(--text); }
  .notif-message { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; max-width: 420px; font-size: 13px; color: var(--muted); }
  #notificationsTable td { vertical-align: top; }
  #notificationsTable .notif-date { white-space: nowrap; }
  .notif-filters .hr-field { min-width: 165px; }
  .notif-flashes { display: grid; gap: 8px; margin-bottom: 16px; }
  #notificationsTable tr:has(.notif-off-mark) td { opacity: .62; }
  @media (max-width: 900px) { .notif-groups { grid-template-columns: 1fr; } }
</style>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Settings | Notification Management', 'settings'); ?>


      <div class="hr-page" style="max-width:none;margin-top:24px">
        <?php if (!empty($_SESSION['hr_flash'])): ?><div class="notif-flashes"><?php hr_render_flashes(); ?></div><?php endif; ?>

        <section class="hr-card">
          <h3 class="hr-card-title">Alerts by department
            <small>Alerts are the email, Discord and browser pop-up messages. The bell inside ATIERA always shows every notification. Each person can also choose per department in Notification Preferences.</small>
          </h3>
          <div class="notif-groups">
            <?php foreach ($departments as $code => $label): $on = $departmentOn[$code] ?? true; ?>
              <div class="notif-group">
                <div>
                  <strong><?= $e($label) ?></strong>
                  <span class="hr-badge hr-badge-<?= $on ? 'success' : 'neutral' ?>">Alerts <?= $on ? 'on' : 'off' ?></span>
                </div>
                <form method="post">
                  <?= hr_csrf_field() ?>
                  <input type="hidden" name="department" value="<?= $e($code) ?>">
                  <input type="hidden" name="alerts" value="<?= $on ? 'off' : 'on' ?>">
                  <button type="submit" class="ui-button ui-button-secondary" aria-label="Turn <?= $on ? 'off' : 'on' ?> alerts for <?= $e($label) ?>"
                          data-ui-confirm="Turn <?= $on ? 'off' : 'on' ?> alerts for <?= $e($label) ?>?"
                          data-ui-confirm-message="<?= $on
                              ? $e('No email, Discord or pop-up alerts for ' . $label . ' notifications, for anyone, including the ones already there. They still show in the bell.')
                              : $e('Every ' . $label . ' notification gets its alerts back, including ones turned off one by one. People who turned a channel off for themselves keep their choice.') ?>"
                          data-ui-confirm-accept="Turn <?= $on ? 'off' : 'on' ?>" data-ui-confirm-tone="<?= $on ? 'danger' : 'primary' ?>">
                    Turn <?= $on ? 'off' : 'on' ?>
                  </button>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
        </section>

        <section class="hr-card">
          <h3 class="hr-card-title">Notifications
            <small><?= number_format($filteredTotal) ?> notification<?= $filteredTotal === 1 ? '' : 's' ?>, newest first.</small>
          </h3>
          <form method="get" class="hr-filters notif-filters" style="margin-bottom:18px">
            <?= $select('type', $typeOptions, 'Type') ?>
            <?= $select('department', ['' => 'All departments'] + $departments, 'Department') ?>
            <?= $select('alerts', ['' => 'On and off', 'on' => 'Alerts on', 'off' => 'Alerts off'], 'Alerts') ?>
            <?= $select('read', ['' => 'Read and unread', 'unread' => 'Unread', 'read' => 'Read'], 'Read') ?>
            <?= $select('days', ['' => 'Any time', '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days'], 'Date') ?>
            <button type="submit" class="ui-button ui-button-primary">Apply</button>
            <?php if (array_filter($filters, 'strlen')): ?><a class="ui-button ui-button-secondary" href="notification-management.php">Clear</a><?php endif; ?>
          </form>

          <div class="ui-table-scroll">
            <table id="notificationsTable" class="ui-table" data-dt-server="<?= $e(hr_self(array_filter($filters, 'strlen') + ['dt' => 1])) ?>" data-page-length="25" data-order='[[4, "desc"]]'>
              <thead>
                <tr><th>Notification</th><th>Type</th><th data-orderable="false">About</th><th>Sent to</th><th>Date</th><th>Read</th><th>Alerts</th><th data-orderable="false"><span class="sr-only">Action</span></th></tr>
              </thead>
              <tbody><tr><td colspan="8">No notifications match these filters.</td></tr></tbody>
            </table>
          </div>
        </section>
      </div>
    <?php hr_shell_close(); ?>
</div>

</body>
</html>
