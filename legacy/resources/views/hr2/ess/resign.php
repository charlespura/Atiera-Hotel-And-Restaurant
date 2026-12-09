<?php
/**
 * hr2/ess/resign.php, drawn by app/Http/Controllers/Hr2/Ess/ResignController.php.
 *
 * Values from the controller: $history, $me, $notice, $open.
 */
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
