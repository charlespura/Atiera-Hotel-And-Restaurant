<?php
/**
 * HR4 Payroll → Service charge (RA 11360; rules in app/Support/service_charge.php).
 * Shows what CORE2 collected, what each payroll shared and with whom, and who is covered.
 * The HR head (payroll.approve) sets the rate, which bills carry it, and which positions are managerial.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr4.php';
hr_require_any('payroll.run', 'payroll.approve');
$canEdit = hr_can('payroll.approve');
const REST_ORDER_TYPES_FOR_SC = ['Dine-in', 'Room service', 'Take-out'];

if (hr_is_post()) {
    hr_csrf_check();
    if (!$canEdit) {
        hr_forbidden();
    }
    if (hr_in('action') === 'settings') {
        $rate = round(max(0, min(20, hr_num('rate_percent'))) / 100, 4);
        $types = array_values(array_intersect((array) ($_POST['order_types'] ?? []), REST_ORDER_TYPES_FOR_SC));
        $values = ['service_charge_rate' => (string) $rate, 'service_charge_order_types' => implode(',', $types), 'service_charge_banquets' => !empty($_POST['banquets']) ? '1' : '0'];
        $before = ['rate' => sc_rate(), 'order_types' => sc_order_types(), 'banquets' => sc_applies_to_banquets()];
        foreach ($values as $key => $value) {
            hr_exec('INSERT INTO erp_settings (setting_key, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$key, $value]);
        }
        hr_audit('hr4.service_charge.settings', [], null, ['before' => $before, 'after' => ['rate' => $rate, 'order_types' => $types, 'banquets' => $values['service_charge_banquets'] === '1']]);
        hr_flash('success', 'Service charge settings saved. Open restaurant bills use them the next time they change; closed bills keep theirs.');
    }
    if (hr_in('action') === 'positions') {
        $managerial = array_keys(array_filter((array) ($_POST['managerial'] ?? [])));
        $changed = 0;
        foreach (hr_all('SELECT position_id, is_managerial FROM positions') as $position) {
            $flag = in_array($position['position_id'], $managerial, true) ? 1 : 0;
            if ((int) $position['is_managerial'] !== $flag) {
                $changed += hr_exec('UPDATE positions SET is_managerial = ? WHERE position_id = ?', [$flag, $position['position_id']]);
            }
        }
        hr_audit('hr4.service_charge.positions', ['changed' => $changed, 'managerial' => count($managerial)]);
        hr_flash('success', $changed . ' position(s) changed. Recompute open payrolls to apply it.');
    }
    hr_redirect(hr_self());
}

$pools = hr_all("SELECT pp.period_id, pp.name, pp.start_date, pp.end_date, pp.status, s.collected, s.available, s.distributed, s.carried, s.covered_count, s.total_days, s.per_day
                   FROM payroll_periods pp JOIN service_charge_pools s ON s.period_id = pp.period_id ORDER BY pp.start_date DESC");
$selected = hr_get('period') !== '' ? hr_one("SELECT pp.*, s.distributed, s.per_day FROM payroll_periods pp JOIN service_charge_pools s ON s.period_id = pp.period_id WHERE pp.period_id = ?", [hr_get('period')]) : ($pools ? hr_one("SELECT pp.*, s.distributed, s.per_day FROM payroll_periods pp JOIN service_charge_pools s ON s.period_id = pp.period_id WHERE pp.period_id = ?", [$pools[0]['period_id']]) : null);
$shares = $selected ? hr_all("SELECT ps.service_charge, ps.service_charge_days, CONCAT(e.first_name, ' ', e.last_name) AS name, e.employee_code, d.name AS department_name, p.title AS position_title
                                FROM payslips ps JOIN employees e ON e.employee_id = ps.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
                                LEFT JOIN positions p ON p.position_id = e.position_id
                               WHERE ps.period_id = ? AND ps.service_charge > 0 ORDER BY d.name, name", [$selected['period_id']]) : [];
$positions = hr_all("SELECT p.position_id, p.title, p.is_managerial, d.name AS department_name,
                            (SELECT COUNT(*) FROM employees e WHERE e.position_id = p.position_id AND e.status IN (1, 2)) AS people
                       FROM positions p LEFT JOIN departments d ON d.department_id = p.department_id ORDER BY p.is_managerial DESC, d.name, p.title");
$monthStart = date('Y-m-01');
$ratePercent = rtrim(rtrim(number_format(sc_rate() * 100, 2), '0'), '.');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Service charge'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Payroll', 'payroll'); ?>

<div class="hr-alert hr-alert-info">RA 11360 (Service Charge Law): 100% of the service charge collected goes to the covered employees, shared equally by days worked, at least twice a month.
  Managerial employees are not covered. ATIERA adds <?= hr_e($ratePercent) ?>% to <?= hr_e(implode(' and ', array_map('strtolower', sc_order_types())) ?: 'no') ?> bills<?= sc_applies_to_banquets() ? ' and banquets' : '' ?>; the part without VAT is shared here by every regular payroll.</div>

<div class="hr-grid hr-grid-3">
  <div class="hr-stat"><div class="hr-stat-label">Collected this month</div><div class="hr-stat-value"><?= hr_money(sc_collected($monthStart, date('Y-m-d'))) ?></div><div class="hr-stat-note">Without VAT, from closed bills and banquets</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Waiting to be shared</div><div class="hr-stat-value"><?= hr_money(sc_waiting()) ?></div><div class="hr-stat-note">The next regular payroll shares it</div></div>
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
          <?php foreach (REST_ORDER_TYPES_FOR_SC as $type): ?>
            <label><input type="checkbox" name="order_types[]" value="<?= hr_e($type) ?>" <?= in_array($type, sc_order_types(), true) ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>> <?= hr_e($type) ?></label><br>
          <?php endforeach; ?>
          <label><input type="checkbox" name="banquets" value="1" <?= sc_applies_to_banquets() ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>> Banquets and events</label>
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
