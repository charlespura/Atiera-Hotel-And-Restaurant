<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/fin.php';
hr_require('system.settings.manage');

$rules = [
    'fin_dual_approval_amount' => ['label' => 'Require two approvers for payments at or above (PHP)', 'default' => 100000.0, 'min' => 0.01, 'max' => 1000000000.0, 'decimals' => 2],
    'pos_discount_manager_percent' => ['label' => 'Restaurant discount manager approval above (% of subtotal)', 'default' => 10.0, 'min' => 0.0, 'max' => 100.0, 'decimals' => 2],
    'hotel_discount_manager_amount' => ['label' => 'Hotel discount manager approval above (PHP)', 'default' => 1000.0, 'min' => 0.0, 'max' => 10000000.0, 'decimals' => 2],
    'hotel_discount_manager_percent' => ['label' => 'Hotel discount manager approval above (% of balance)', 'default' => 10.0, 'min' => 0.0, 'max' => 100.0, 'decimals' => 2],
];

if (hr_is_post()) {
    hr_csrf_check();
    try {
        hr_step_up_require('change payment and manager approval limits');
        $before = [];
        $after = [];
        foreach ($rules as $key => $rule) {
            $raw = hr_in($key);
            if ($raw === '' || !is_numeric($raw)) {
                throw new RuntimeException('Enter a number for every approval limit.');
            }
            $value = (float) $raw;
            if (!is_finite($value) || $value < $rule['min'] || $value > $rule['max']) {
                throw new RuntimeException($rule['label'] . ' must be between ' . number_format($rule['min'], 2) . ' and ' . number_format($rule['max'], 2) . '.');
            }
            $before[$key] = erp_amount_setting($key, $rule['default']);
            $after[$key] = number_format($value, $rule['decimals'], '.', '');
        }
        erp_tx(static function () use ($after): void {
            foreach ($after as $key => $value) {
                hr_exec('INSERT INTO erp_settings (setting_key, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$key, $value]);
            }
        });
        hr_audit('system.approval_rules.update', ['description' => 'Changed payment and manager approval limits', 'details' => []], null,
            ['before' => $before, 'after' => $after]);
        hr_flash('success', 'Payment and manager approval limits saved.');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self());
}

?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Approval limits'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Approval limits', 'settings'); ?>
<section class="hr-card" style="max-width:760px">
  <div class="hr-card-title">Payment and manager approval limits <small>Only people with system settings permission can change these values</small></div>
  <p class="hr-muted">A payment equal to the FIN threshold needs a second approver. Restaurant discounts above their percentage and hotel discounts above either hotel limit need a different manager’s PIN. Set a percentage to 0 to require a manager for every positive discount in that area.</p>
  <form method="post" class="hr-form" data-step-up="change payment and manager approval limits"><?= hr_csrf_field() ?>
    <?php foreach ($rules as $key => $rule): ?>
      <label class="hr-field"><span><?= hr_e($rule['label']) ?></span><input type="number" name="<?= hr_e($key) ?>" min="<?= hr_e((string) $rule['min']) ?>" max="<?= hr_e((string) $rule['max']) ?>" step="0.01" required value="<?= hr_e(number_format(erp_amount_setting($key, $rule['default']), $rule['decimals'], '.', '')) ?>"></label>
    <?php endforeach; ?>
    <button class="ui-button ui-button-primary" type="submit">Save limits</button>
  </form>
</section>
<?php hr_shell_close(); ?>
</div>
</body>
</html>
