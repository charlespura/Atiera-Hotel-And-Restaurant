<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr4.php';
hr_require_any('payroll.run', 'payroll.approve');

// Only approvers (HR admin) change the rules, so the person running payroll cannot change rates.
$canEdit = hr_can('payroll.approve');

if (hr_is_post()) {
    hr_csrf_check();
    if (!$canEdit) {
        hr_forbidden();
    }
    hr_tx(function () {
        foreach ((array) ($_POST['setting'] ?? []) as $key => $value) {
            if (is_numeric($value)) {
                hr_exec('UPDATE payroll_settings SET value = ? WHERE setting_key = ?', [(float) $value, (string) $key]);
            }
        }
        foreach ((array) ($_POST['bracket'] ?? []) as $id => $row) {
            if (is_array($row) && is_numeric($row['lower'] ?? null) && is_numeric($row['base'] ?? null) && is_numeric($row['rate'] ?? null)) {
                hr_exec('UPDATE tax_brackets SET lower_bound = ?, base_tax = ?, rate = ? WHERE bracket_id = ?', [(float) $row['lower'], (float) $row['base'], (float) $row['rate'] / 100, (string) $id]);
            }
        }
        foreach ((array) ($_POST['annual'] ?? []) as $id => $row) {
            if (is_array($row) && is_numeric($row['lower'] ?? null) && is_numeric($row['base'] ?? null) && is_numeric($row['rate'] ?? null)) {
                hr_exec('UPDATE annual_tax_brackets SET lower_bound = ?, base_tax = ?, rate = ? WHERE bracket_id = ?', [(float) $row['lower'], (float) $row['base'], (float) $row['rate'] / 100, (string) $id]);
            }
        }
    });
    hr_audit('hr4.payroll.rates_update', ['settings' => array_keys((array) ($_POST['setting'] ?? []))]);
    hr_flash('success', 'Rates saved. Recompute open payroll periods to apply them.');
    hr_redirect(hr_self());
}

$settings = hr_all('SELECT * FROM payroll_settings ORDER BY setting_key');
$brackets = hr_all('SELECT * FROM tax_brackets ORDER BY lower_bound');
$annual = hr_all('SELECT * FROM annual_tax_brackets ORDER BY lower_bound');
$example = 18000;
$gov = hr4_statutory($example);
$employer = hr4_employer_shares($example);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Payroll rates'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Payroll', 'payroll'); ?>

<div class="hr-alert hr-alert-warning">These are 2025 Philippine values for testing. Verify them against the latest SSS, PhilHealth, Pag-IBIG and BIR circulars before paying real employees.</div>
<form method="post" class="hr-split"><?= hr_csrf_field() ?>
  <section class="hr-card">
    <div class="hr-card-title">Pay rules and contribution rates</div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Rule</th><th>Value</th></tr></thead><tbody>
    <?php foreach ($settings as $s): ?>
      <tr><td><?= hr_e($s['label']) ?><br><small class="hr-muted"><?= hr_e($s['setting_key']) ?></small></td>
        <td><?php if ($canEdit): ?><input class="hr-input" type="number" step="0.0001" name="setting[<?= hr_e($s['setting_key']) ?>]" value="<?= hr_e(rtrim(rtrim($s['value'], '0'), '.')) ?>" style="width:140px"><?php else: ?><?= hr_e(rtrim(rtrim($s['value'], '0'), '.')) ?><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>
  <aside>
    <section class="hr-card">
      <div class="hr-card-title">Withholding tax (semi-monthly)</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Taxable from</th><th>Base tax</th><th>Rate on excess %</th></tr></thead><tbody>
      <?php foreach ($brackets as $b): ?>
        <tr><?php if ($canEdit): ?>
          <td><input class="hr-input" type="number" step="0.01" name="bracket[<?= hr_e($b['bracket_id']) ?>][lower]" value="<?= hr_e($b['lower_bound']) ?>" style="width:120px"></td>
          <td><input class="hr-input" type="number" step="0.01" name="bracket[<?= hr_e($b['bracket_id']) ?>][base]" value="<?= hr_e($b['base_tax']) ?>" style="width:110px"></td>
          <td><input class="hr-input" type="number" step="0.01" name="bracket[<?= hr_e($b['bracket_id']) ?>][rate]" value="<?= hr_e($b['rate'] * 100) ?>" style="width:80px"></td>
        <?php else: ?><td><?= hr_money($b['lower_bound']) ?></td><td><?= hr_money($b['base_tax']) ?></td><td><?= hr_e($b['rate'] * 100) ?>%</td><?php endif; ?></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <section class="hr-card">
      <div class="hr-card-title">Income tax for the year <small>Year-end adjustment and alphalist</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Taxable from</th><th>Base tax</th><th>Rate on excess %</th></tr></thead><tbody>
      <?php foreach ($annual as $b): ?>
        <tr><?php if ($canEdit): ?>
          <td><input class="hr-input" type="number" step="0.01" name="annual[<?= hr_e($b['bracket_id']) ?>][lower]" value="<?= hr_e($b['lower_bound']) ?>" style="width:130px" aria-label="Annual bracket from"></td>
          <td><input class="hr-input" type="number" step="0.01" name="annual[<?= hr_e($b['bracket_id']) ?>][base]" value="<?= hr_e($b['base_tax']) ?>" style="width:120px" aria-label="Annual base tax"></td>
          <td><input class="hr-input" type="number" step="0.01" name="annual[<?= hr_e($b['bracket_id']) ?>][rate]" value="<?= hr_e($b['rate'] * 100) ?>" style="width:80px" aria-label="Annual rate"></td>
        <?php else: ?><td><?= hr_money($b['lower_bound']) ?></td><td><?= hr_money($b['base_tax']) ?></td><td><?= hr_e($b['rate'] * 100) ?>%</td><?php endif; ?></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <section class="hr-card">
      <div class="hr-card-title">Example: <?= hr_money($example) ?>/month</div>
      <dl class="hr-kv"><dt>SSS</dt><dd><?= hr_money($gov['sss']) ?> per payslip</dd><dt>PhilHealth</dt><dd><?= hr_money($gov['philhealth']) ?></dd><dt>Pag-IBIG</dt><dd><?= hr_money($gov['pagibig']) ?></dd>
        <dt>Tax</dt><dd><?= hr_money(hr4_withholding_tax($example / 2 - array_sum($gov))) ?></dd></dl>
      <p class="hr-muted" style="margin:10px 0 0">Employer share on top, per payslip: SSS <?= hr_money($employer['sss_er']) ?> + EC <?= hr_money($employer['sss_ec']) ?>, PhilHealth <?= hr_money($employer['philhealth_er']) ?>, Pag-IBIG <?= hr_money($employer['pagibig_er']) ?>.</p>
    </section>
    <?php if ($canEdit): ?><button class="ui-button ui-button-primary" type="submit">Save rates</button><?php endif; ?>
  </aside>
</form>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
