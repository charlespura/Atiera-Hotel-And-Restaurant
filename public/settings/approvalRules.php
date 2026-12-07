<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/fin.php';
hr_require('system.settings.manage');

$rules = [
    'fin_dual_approval_amount' => ['label' => 'Require two approvers for payments at or above (PHP)', 'default' => 100000.0, 'min' => 0.01, 'max' => 1000000000.0, 'decimals' => 2,
        'group' => 'fin', 'short' => 'Second approver at or above', 'unit' => '₱', 'help' => 'A FIN payment of this amount or more needs a second, different approver.'],
    'pos_discount_manager_percent' => ['label' => 'Restaurant discount manager approval above (% of subtotal)', 'default' => 10.0, 'min' => 0.0, 'max' => 100.0, 'decimals' => 2,
        'group' => 'pos', 'short' => 'Manager PIN above', 'unit' => '%', 'unitNote' => 'of subtotal', 'help' => 'A bigger discount on a restaurant order needs a different manager’s PIN. 0 means every discount does.'],
    'hotel_discount_manager_amount' => ['label' => 'Hotel discount manager approval above (PHP)', 'default' => 1000.0, 'min' => 0.0, 'max' => 10000000.0, 'decimals' => 2,
        'group' => 'hotel', 'short' => 'Manager PIN above amount', 'unit' => '₱', 'help' => 'A discount bigger than this amount needs a manager’s PIN.'],
    'hotel_discount_manager_percent' => ['label' => 'Hotel discount manager approval above (% of balance)', 'default' => 10.0, 'min' => 0.0, 'max' => 100.0, 'decimals' => 2,
        'group' => 'hotel', 'short' => 'Manager PIN above share', 'unit' => '%', 'unitNote' => 'of balance', 'help' => 'Or bigger than this share of the guest’s balance, whichever comes first. 0 means every discount does.'],
];
$groups = [
    'fin' => ['Payments (FIN)', 'wallet', 'Two people for big payments.'],
    'pos' => ['Restaurant discounts (CORE2)', 'utensils', 'Manager check on POS discounts.'],
    'hotel' => ['Hotel discounts (CORE1)', 'bed-double', 'Manager check on folio discounts.'],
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
        hr_audit(
            'system.approval_rules.update',
            ['description' => 'Changed payment and manager approval limits', 'details' => []],
            null,
            ['before' => $before, 'after' => $after]
        );
        hr_flash('success', 'Payment and manager approval limits saved.');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self());
}

?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Approval limits'); ?>
<style>
  .al { display: grid; gap: 20px; grid-template-columns: minmax(0, 1fr); align-items: start; max-width: 1120px; }
  @media (min-width: 1100px) { .al { grid-template-columns: minmax(0, 1fr) 320px; } }
  .al-form { display: grid; gap: 16px; }
  .al-group { display: grid; grid-template-columns: 40px minmax(0, 1fr); gap: 14px; padding: 18px 0; border-top: 1px solid var(--border); }
  .al-group:first-of-type { border-top: 0; padding-top: 0; }
  .al-icon { width: 40px; height: 40px; border-radius: 12px; display: grid; place-items: center; background: var(--accent-soft); color: var(--accent); }
  .al-icon svg { width: 18px; height: 18px; }
  .al-group h3 { margin: 0; font-size: 15px; font-weight: 650; color: var(--text); }
  .al-group > div > p { margin: 2px 0 12px; color: var(--muted); font-size: 13px; }
  .al-fields { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
  .al-field { display: grid; gap: 6px; min-width: 0; }
  .al-field > span { font-size: 13px; font-weight: 600; color: var(--text); }
  .al-field small { color: var(--muted); font-size: 12px; font-weight: 400; line-height: 1.45; }
  .al > .hr-card { margin-top: 0; }
  .al-input { display: flex; align-items: stretch; border: 1px solid var(--border); border-radius: 10px; background: var(--surface); overflow: hidden; }
  .al-input:focus-within { border-color: var(--accent); box-shadow: 0 0 0 3px var(--accent-soft); }
  .al-input input { flex: 1; min-width: 0; border: 0 !important; box-shadow: none !important; background: transparent; padding: 9px 12px; font-size: 15px; font-variant-numeric: tabular-nums; color: var(--text); outline: none; }
  .al-unit { display: grid; place-items: center; padding: 0 12px; background: var(--surface-muted); color: var(--muted); font-size: 13px; font-weight: 600; white-space: nowrap; }
  .al-unit:first-child { border-right: 1px solid var(--border); }
  .al-unit:last-child { border-left: 1px solid var(--border); }
  .al-footer { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding-top: 16px; border-top: 1px solid var(--border); }
  .al-footer p { margin: 0; color: var(--muted); font-size: 12px; display: inline-flex; align-items: center; gap: 6px; }
  .al-footer svg { width: 14px; height: 14px; }
  .al-help ol { margin: 0; padding-left: 18px; display: grid; gap: 10px; color: var(--muted); font-size: 13px; line-height: 1.5; }
  .al-help strong { color: var(--text); }
</style>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Approval limits', 'settings'); ?>
<div class="al">
  <section class="hr-card">
    <div class="hr-card-title">Payment and manager approval limits</div>
    <form method="post" class="al-form" data-step-up="change payment and manager approval limits"><?= hr_csrf_field() ?>
      <?php foreach ($groups as $groupKey => [$groupTitle, $groupIcon, $groupText]): ?>
        <div class="al-group">
          <span class="al-icon" aria-hidden="true"><i data-lucide="<?= hr_e($groupIcon) ?>"></i></span>
          <div>
            <h3><?= hr_e($groupTitle) ?></h3>
            <p><?= hr_e($groupText) ?></p>
            <div class="al-fields">
              <?php foreach ($rules as $key => $rule): if ($rule['group'] !== $groupKey) {
                  continue;
              } $isMoney = $rule['unit'] === '₱'; ?>
                <label class="al-field">
                  <span><?= hr_e($rule['short']) ?></span>
                  <span class="al-input">
                    <?php if ($isMoney): ?><span class="al-unit">₱</span><?php endif; ?>
                    <input type="number" name="<?= hr_e($key) ?>" aria-label="<?= hr_e($rule['label']) ?>" inputmode="decimal" min="<?= hr_e((string) $rule['min']) ?>" max="<?= hr_e((string) $rule['max']) ?>" step="0.01" required value="<?= hr_e(number_format(erp_amount_setting($key, $rule['default']), $rule['decimals'], '.', '')) ?>">
                    <?php if (!$isMoney): ?><span class="al-unit">% <?= hr_e($rule['unitNote'] ?? '') ?></span><?php endif; ?>
                  </span>
                  <small><?= hr_e($rule['help']) ?></small>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      <div class="al-footer">
        <p><i data-lucide="shield-check" aria-hidden="true"></i>Saving asks you to confirm it’s you, and is recorded in the audit trail.</p>
        <button class="ui-button ui-button-primary" type="submit">Save limits</button>
      </div>
    </form>
  </section>
  <aside class="hr-card al-help">
    <div class="hr-card-title">How the limits work</div>
    <ol>
      <li><strong>Payments:</strong> a payment equal to or above the FIN amount waits for a second approver who is not the first.</li>
      <li><strong>Restaurant:</strong> a discount above the percentage of the order subtotal needs a different manager’s PIN.</li>
      <li><strong>Hotel:</strong> a discount above either the peso amount or the percentage of the balance needs a manager’s PIN.</li>
      <li>Set a percentage to <strong>0</strong> to ask for a manager on every discount in that area.</li>
      <li>Only people with the system settings permission can change these values.</li>
    </ol>
  </aside>
</div>
<?php hr_shell_close(); ?>
</div>
<script>document.addEventListener('DOMContentLoaded', function () { if (window.lucide) lucide.createIcons(); });</script>
</body>
</html>
