<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('benefits.enroll');

$me = hr_me();

if (hr_is_post()) {
    hr_csrf_check();
    $planId = hr_in('plan_id');
    if (hr_in('action') === 'request' && hr_val('SELECT 1 FROM benefit_plans WHERE plan_id = ? AND is_active = 1', [$planId])) {
        $affected = hr_exec(
            "INSERT INTO benefit_enrollments (enrollment_id, plan_id, employee_id, dependents) VALUES (?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE status = IF(status IN ('Rejected','Cancelled'), 'Pending', status), dependents = VALUES(dependents), requested_at = NOW()",
            [hr_uuid(), $planId, $me['employee_id'], max(0, min(10, (int) hr_in('dependents')))]
        );
        hr_notify_permission('benefits.manage', $me['department_id'], 'benefit_enrollments', $planId, 'Benefit enrollment request', $me['name'] . ' requested a benefit plan.');
        hr_flash($affected ? 'success' : 'info', 'Enrollment requested. HR will review it.');
    }
    if (hr_in('action') === 'cancel') {
        hr_exec("UPDATE benefit_enrollments SET status = 'Cancelled' WHERE plan_id = ? AND employee_id = ? AND status IN ('Pending','Active')", [$planId, $me['employee_id']]);
        hr_flash('info', 'Enrollment cancelled. The deduction stops from the next payroll.');
    }
    hr_redirect(hr_self());
}

$plans = hr_all("SELECT p.*, b.status AS my_status, b.dependents FROM benefit_plans p
                  LEFT JOIN benefit_enrollments b ON b.plan_id = p.plan_id AND b.employee_id = ?
                 WHERE p.is_active = 1 OR b.status = 'Active' ORDER BY p.type, p.name", [$me['employee_id'] ?? '']);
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
