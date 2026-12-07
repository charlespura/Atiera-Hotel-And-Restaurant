<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('separation.request');

$me = hr_me();
$open = hr_one("SELECT * FROM separations WHERE employee_id = ? AND status IN ('Pending','Clearance') ORDER BY created_at DESC LIMIT 1", [$me['employee_id'] ?? '']);
$resignationType = (string) hr_val("SELECT name FROM hr_separation_types WHERE system_key = 'resignation' AND is_active = 1");

if (hr_is_post()) {
    hr_csrf_check();
    $lastDay = hr_date_in('last_day');
    if (hr_in('action') === 'withdraw' && $open && $open['status'] === 'Pending' && $open['filed_by'] === $me['user_id']) {
        hr_exec("UPDATE separations SET status = 'Cancelled' WHERE separation_id = ?", [$open['separation_id']]);
        hr_flash('info', 'Resignation withdrawn.');
    } elseif ($open) {
        hr_flash('warning', 'You already have a separation in progress.');
    } elseif ($resignationType === '') {
        hr_flash('danger', 'The resignation type is not configured. Please contact HR.');
    } elseif (!$lastDay || $lastDay < date('Y-m-d')) {
        hr_flash('danger', 'Choose your intended last working day.');
    } elseif (strlen(hr_in('reason')) < 10) {
        hr_flash('danger', 'Please explain your reason briefly (10+ characters).');
    } else {
        $id = hr_uuid();
        hr_exec(
            'INSERT INTO separations (separation_id, employee_id, type, reason, last_day, filed_by) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $me['employee_id'], $resignationType, hr_in('reason'), $lastDay, $me['user_id']]
        );
        // HR approves the resignation; the department head (who signs the department clearance) is told too.
        $text = $me['name'] . ' filed a resignation. Last day ' . hr_date($lastDay) . '.';
        hr_notify_permission('separation.approve', $me['department_id'], 'separations', $id, 'Resignation filed', $text);
        hr_notify_permission('separation.clearance.sign', $me['department_id'], 'separations', $id, 'Resignation filed', $text, ['scope' => 'department']);
        hr_flash('success', 'Resignation filed. HR will start your clearance.');
    }
    hr_redirect(hr_self());
}
$history = hr_all('SELECT * FROM separations WHERE employee_id = ? ORDER BY created_at DESC', [$me['employee_id'] ?? '']);
$notice = date('Y-m-d', strtotime('+30 days'));
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Resignation'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Self-Service', 'ess'); ?>

<div class="hr-split">
  <section class="hr-card">
    <div class="hr-card-title">Resignation</div>
    <?php if ($open): ?>
      <div class="hr-alert hr-alert-warning">Your separation is <strong><?= hr_e($open['status']) ?></strong>. Last day: <?= hr_date($open['last_day']) ?>.</div>
      <?php if ($open['status'] === 'Pending' && $open['filed_by'] === $me['user_id']): ?>
        <form method="post" style="margin-top:12px"><?= hr_csrf_field() ?><button data-ui-confirm="Withdraw your resignation?" data-ui-confirm-message="Your resignation request is cancelled." data-ui-confirm-accept="Withdraw resignation" data-ui-confirm-tone="primary" class="ui-button ui-button-secondary" name="action" value="withdraw">Withdraw resignation</button></form>
      <?php endif; ?>
    <?php else: ?>
      <p class="hr-muted">The Labor Code asks for at least 30 days' written notice. After HR approves, you go through clearance (department, HR3, IT, payroll, finance), then receive your final pay and Certificate of Employment.</p>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?>
        <label class="hr-field"><span>Intended last working day</span><input type="date" name="last_day" required min="<?= date('Y-m-d') ?>" value="<?= $notice ?>"><small>30 days from today is <?= hr_date($notice) ?>.</small></label>
        <label class="hr-field"><span>Reason</span><textarea name="reason" rows="4" required minlength="10" maxlength="2000"></textarea></label>
        <button class="ui-button ui-button-danger" type="submit" data-ui-confirm="File your resignation?" data-ui-confirm-message="HR and your manager are notified and clearance begins after approval." data-ui-confirm-accept="File resignation">File resignation</button>
      </form>
    <?php endif; ?>
  </section>
  <aside class="hr-card">
    <div class="hr-card-title">History</div>
    <?php foreach ($history as $h): ?><div class="hr-tile"><strong><?= hr_e($h['type']) ?></strong><span>Last day <?= hr_date($h['last_day']) ?> · <?= hr_badge($h['status']) ?></span></div><?php endforeach; ?>
    <?php if (!$history): ?><p class="hr-muted">None.</p><?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
