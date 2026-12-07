<?php
/**
 * HR4 Payroll → Service charge (app/Http/Controllers/Hr4/Payroll/ServiceChargeController.php).
 *
 * @var array       $pools               what every payroll shared, newest first
 * @var array|null  $selected            the payroll whose shares are listed; $shares its employees
 * @var array       $positions           every position, for the managerial checkboxes
 * @var string      $ratePercent         the current rate ("10", "7.5")
 * @var array       $allOrderTypes       bill types that can carry it; $orderTypes those that do; bool $banquets
 * @var float       $collectedThisMonth, $waiting
 * @var bool        $canEdit             only payroll approvers change the settings
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Service charge'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Payroll', 'payroll'); ?>

<div class="hr-alert hr-alert-info">RA 11360 (Service Charge Law): 100% of the service charge collected goes to the covered employees, shared equally by days worked, at least twice a month.
  Managerial employees are not covered. ATIERA adds <?= hr_e($ratePercent) ?>% to <?= hr_e(implode(' and ', array_map('strtolower', $orderTypes)) ?: 'no') ?> bills<?= $banquets ? ' and banquets' : '' ?>; the part without VAT is shared here by every regular payroll.</div>

<div class="hr-grid hr-grid-3">
  <div class="hr-stat"><div class="hr-stat-label">Collected this month</div><div class="hr-stat-value"><?= hr_money($collectedThisMonth) ?></div><div class="hr-stat-note">Without VAT, from closed bills and banquets</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Waiting to be shared</div><div class="hr-stat-value"><?= hr_money($waiting) ?></div><div class="hr-stat-note">The next regular payroll shares it</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Shared by the last payroll</div><div class="hr-stat-value"><?= hr_money($pools[0]['distributed'] ?? 0) ?></div><div class="hr-stat-note"><?= $pools ? hr_e($pools[0]['name']) . ' · ' . (int) $pools[0]['covered_count'] . ' employee(s)' : 'No payroll yet' ?></div></div>
</div>

<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="hr-card-title">By payroll <small>Available = collected up to the period end, minus what other payrolls shared</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Payroll</th><th class="hr-num">Collected</th><th class="hr-num">Available</th><th class="hr-num">Shared</th><th class="hr-num">Staff · days</th><th class="hr-num">Per day</th><th class="hr-num">Carried</th></tr></thead><tbody>
      <?php foreach ($pools as $p): ?>
        <tr<?= $selected && $selected['period_id'] === $p['period_id'] ? ' aria-current="true"' : '' ?>>
          <td data-label="Payroll"><a class="hr-link" href="<?= hr_e(hr_self(['period' => $p['period_id']])) ?>"><?= hr_e($p['name']) ?></a> <?= hr_badge($p['status']) ?></td>
          <td data-label="Collected" class="hr-num"><?= hr_money($p['collected']) ?></td>
          <td data-label="Available" class="hr-num"><?= hr_money($p['available']) ?></td>
          <td data-label="Shared" class="hr-num"><strong><?= hr_money($p['distributed']) ?></strong></td>
          <td data-label="Staff · days" class="hr-num"><?= (int) $p['covered_count'] ?> · <?= hr_e(rtrim(rtrim($p['total_days'], '0'), '.')) ?></td>
          <td data-label="Per day" class="hr-num"><?= hr_money($p['per_day']) ?></td>
          <td data-label="Carried" class="hr-num"><?= hr_money($p['carried']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$pools) {
          echo hr_empty(7, 'No regular payroll has been computed since the service charge started.');
      } ?>
      </tbody></table></div>
    </section>

    <?php if ($selected): ?>
    <section class="hr-card">
      <div class="hr-card-title"><?= hr_e($selected['name']) ?> <small><?= count($shares) ?> employee(s) · <?= hr_money($selected['per_day']) ?> per day worked</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Position</th><th class="hr-num">Days worked</th><th class="hr-num">Share</th></tr></thead><tbody>
      <?php foreach ($shares as $s): ?>
        <tr><td data-label="Employee"><?= hr_e($s['name']) ?><br><small class="hr-muted"><?= hr_e($s['employee_code']) ?> · <?= hr_e($s['department_name'] ?? '') ?></small></td>
          <td data-label="Position"><?= hr_e($s['position_title'] ?? '—') ?></td>
          <td data-label="Days worked" class="hr-num"><?= hr_e(rtrim(rtrim($s['service_charge_days'], '0'), '.')) ?></td>
          <td data-label="Share" class="hr-num"><?= hr_money($s['service_charge']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$shares) {
          echo hr_empty(4, 'Nobody received a share in this payroll (no service charge, or no days worked by covered staff).');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

  <aside>
    <section class="hr-card">
      <div class="hr-card-title">Settings</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="settings">
        <label class="hr-field"><span>Rate (%)</span><input type="number" name="rate_percent" min="0" max="20" step="0.5" value="<?= hr_e($ratePercent) ?>" <?= $canEdit ? '' : 'disabled' ?>></label>
        <fieldset class="hr-field"><legend>Bills that carry it</legend>
          <?php foreach ($allOrderTypes as $type): ?>
            <label><input type="checkbox" name="order_types[]" value="<?= hr_e($type) ?>" <?= in_array($type, $orderTypes, true) ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>> <?= hr_e($type) ?></label><br>
          <?php endforeach; ?>
          <label><input type="checkbox" name="banquets" value="1" <?= $banquets ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>> Banquets and events</label>
        </fieldset>
        <?php if ($canEdit): ?><button class="ui-button ui-button-primary" type="submit">Save settings</button><?php else: ?><p class="hr-muted" style="margin:0">Only the HR head (payroll approver) changes these.</p><?php endif; ?>
      </form>
    </section>

    <section class="hr-card">
      <div class="hr-card-title">Managerial positions <small>Not covered: no share</small></div>
      <form method="post"><?= hr_csrf_field() ?><input type="hidden" name="action" value="positions">
        <div class="ui-table-scroll" style="max-height:420px"><table class="ui-table"><thead><tr><th>Position</th><th class="hr-num">People</th><th>Managerial</th></tr></thead><tbody>
        <?php foreach ($positions as $p): ?>
          <tr><td data-label="Position"><?= hr_e($p['title']) ?><br><small class="hr-muted"><?= hr_e($p['department_name'] ?? 'No department') ?></small></td>
            <td data-label="People" class="hr-num"><?= (int) $p['people'] ?></td>
            <td data-label="Managerial"><input type="checkbox" name="managerial[<?= hr_e($p['position_id']) ?>]" value="1" aria-label="<?= hr_e($p['title']) ?> is managerial" <?= $p['is_managerial'] ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php if ($canEdit): ?><button class="ui-button ui-button-secondary" type="submit" style="margin-top:10px">Save positions</button><?php endif; ?>
      </form>
    </section>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
