<?php
/**
 * hr4/benefits/my-benefits.php, drawn by app/Http/Controllers/Hr4/Benefits/MyBenefitsController.php.
 *
 * Values from the controller: $plans.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('My benefits'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Self-Service', 'ess'); ?>

<div class="hr-grid hr-grid-2">
<?php foreach ($plans as $p): ?>
  <section class="hr-card">
    <div class="hr-card-title"><?= hr_e($p['name']) ?> <?= $p['my_status'] ? hr_badge($p['my_status']) : '' ?></div>
    <p class="hr-muted" style="margin-top:0"><?= hr_e($p['type']) ?> · <?= hr_e($p['provider']) ?></p>
    <p><?= hr_e($p['coverage']) ?></p>
    <p>Your share: <strong><?= hr_money($p['employee_share']) ?>/month</strong> (deducted from payroll) · company pays <?= hr_money($p['employer_share']) ?></p>
    <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="plan_id" value="<?= hr_e($p['plan_id']) ?>">
      <?php if (in_array($p['my_status'], ['Pending', 'Active'], true)): ?>
        <button class="ui-action" name="action" value="cancel" data-ui-confirm="Cancel this enrollment?" data-ui-confirm-message="The payroll deduction stops from the next payroll." data-ui-confirm-accept="Cancel enrollment">Cancel enrollment</button>
      <?php else: ?>
        <label class="hr-check">Dependents <input class="hr-input" type="number" name="dependents" min="0" max="10" value="0" style="width:70px"></label>
        <button class="ui-action ui-action-edit" name="action" value="request">Request enrollment</button>
      <?php endif; ?>
    </form>
  </section>
<?php endforeach; ?>
</div>
<?php if (!$plans): ?><div class="hr-card hr-muted">No benefit plans are open right now.</div><?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
