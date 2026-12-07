<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('security.alerts.receive');

if (hr_is_post()) {
    hr_csrf_check();
    if (hr_in('action') === 'check') {
        $id = hr_in('alert_id');
        hr_exec('UPDATE security_alerts SET checked_by = ?, checked_at = NOW() WHERE alert_id = ? AND checked_at IS NULL', [$_SESSION['user_id'], $id]);
        hr_flash('success', 'Alert marked as checked.');
    }
    hr_redirect(hr_self());
}

$onlyOpen = hr_get('open') !== '0';
$where = $onlyOpen ? 'WHERE a.checked_at IS NULL' : '';
$alerts = hr_all("SELECT a.*, actor.username AS actor_name, target.username AS target_name, checker.username AS checker_name
                    FROM security_alerts a
                    LEFT JOIN users actor ON actor.user_id = a.actor_user_id
                    LEFT JOIN users target ON target.user_id = a.target_user_id
                    LEFT JOIN users checker ON checker.user_id = a.checked_by
                    $where ORDER BY FIELD(a.severity, 'High', 'Medium'), a.created_at DESC LIMIT 250");
$highOpen = (int) hr_val("SELECT COUNT(*) FROM security_alerts WHERE severity = 'High' AND checked_at IS NULL");
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Security alerts'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Security alerts', 'settings'); ?>
<section class="hr-card">
  <div class="hr-card-title">Security alerts <small><?= $highOpen ?> unchecked High</small></div>
  <div class="hr-actions" style="margin-bottom:14px">
    <a class="ui-button <?= $onlyOpen ? 'ui-button-primary' : 'ui-button-secondary' ?>" href="<?= hr_e(hr_self(['open' => '1'])) ?>">Open alerts</a>
    <a class="ui-button <?= !$onlyOpen ? 'ui-button-primary' : 'ui-button-secondary' ?>" href="<?= hr_e(hr_self(['open' => '0'])) ?>">All alerts</a>
  </div>
  <div class="ui-table-scroll"><table class="ui-table">
    <thead><tr><th>When</th><th>Level</th><th>Alert</th><th>People</th><th>Details</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($alerts as $alert):
        $details = json_decode((string) ($alert['details'] ?? ''), true);
        $details = is_array($details) ? $details : [];
        $activityUrl = $alert['actor_user_id'] && hr_can('audit.view')
            ? app_url('/rbac/auditTrail.php?actor=' . rawurlencode($alert['actor_user_id']))
            : null;
        ?>
      <tr>
        <td data-label="When"><?= hr_e(hr_datetime($alert['created_at'])) ?></td>
        <td data-label="Level"><?= hr_badge($alert['severity']) ?></td>
        <td data-label="Alert"><strong><?= hr_e(str_replace('_', ' ', $alert['rule_key'])) ?></strong><br><?= hr_e($alert['summary']) ?></td>
        <td data-label="People"><?= hr_e($alert['actor_name'] ?? 'System') ?><?= $alert['target_name'] ? ' → ' . hr_e($alert['target_name']) : '' ?><?= $activityUrl ? '<br><a class="hr-link" href="' . hr_e($activityUrl) . '">View activity</a>' : '' ?></td>
        <td data-label="Details"><details><summary>Show</summary><pre style="white-space:pre-wrap;max-width:440px"><?= hr_e(json_encode($details, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '') ?></pre></details></td>
        <td data-label="Status"><?php if ($alert['checked_at']): ?>Checked by <?= hr_e($alert['checker_name'] ?? 'staff') ?><br><small><?= hr_e(hr_datetime($alert['checked_at'])) ?></small>
          <?php else: ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="check"><input type="hidden" name="alert_id" value="<?= hr_e($alert['alert_id']) ?>"><button class="ui-action ui-action-approve" type="submit">Mark as checked</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$alerts) {
        echo hr_empty(6, $onlyOpen ? 'No open security alerts.' : 'No security alerts have been recorded.');
    } ?>
    </tbody>
  </table></div>
</section>
<?php hr_shell_close(); ?>
</div>
</body>
</html>
