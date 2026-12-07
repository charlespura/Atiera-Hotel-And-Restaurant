<?php
/**
 * LOG2 Fuel and transport costs.
 *   fuel.manage:   record fuel purchases (Dr 5600 Transportation and fuel for the department, Cr petty cash or
 *                  bank; counted against the department's FIN budget). Fuel bought on a trip can also be
 *                  entered by the driver when finishing it.
 *   fleet.reports: cost per vehicle (fuel + LOG1 repair parts, cost per km, km per liter), per department and
 *                  per trip type, and guest transfer revenue charged to CORE1 folios.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/log2.php';
hr_require_any('fuel.manage', 'fleet.reports');

$from = hr_date_in('from') ?: date('Y-m-01');
$to = hr_date_in('to') ?: date('Y-m-d');

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('fuel.manage');
    try {
        $vehicle = hr_one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [hr_in('vehicle_id')]);
        $date = hr_date_in('fuel_date') ?: date('Y-m-d');
        if (!$vehicle) {
            throw new RuntimeException('Choose the vehicle.');
        }
        if ($date > date('Y-m-d')) {
            throw new RuntimeException('The fuel date cannot be in the future.');
        }
        $odometer = hr_in('odometer') !== '' ? (int) hr_in('odometer') : null;
        fleet_post_fuel(
            $vehicle,
            null,
            $date,
            erp_number(hr_in('liters')),
            erp_number(hr_in('amount')),
            $odometer,
            hr_in('station'),
            hr_in('receipt_no'),
            hr_in('paid_from') ?: '1020',
            hr_in('department_id') ?: null
        );
        hr_audit('log2.fuel.create', ['plate' => $vehicle['plate_no'], 'amount' => hr_in('amount')]);
        hr_flash('success', 'Fuel for ' . $vehicle['plate_no'] . ' recorded and posted to FIN.');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self(['tab' => 'fuel']));
}

$tabs = [];
if (hr_can('fuel.manage')) {
    $tabs['fuel'] = ['Fuel log', null];
}
if (hr_can('fleet.reports')) {
    $tabs['costs'] = ['Transport costs', null];
}
$tab = erp_current_tab($tabs);
$period = static fn (string $tab) => '<form method="get" class="hr-filters" style="margin-bottom:12px"><input type="hidden" name="tab" value="' . hr_e($tab) . '">'
    . '<label class="hr-muted">From <input class="hr-input" type="date" name="from" value="' . hr_e($from) . '"></label>'
    . '<label class="hr-muted">To <input class="hr-input" type="date" name="to" value="' . hr_e($to) . '"></label><button class="ui-button ui-button-secondary" type="submit">Show</button></form>';
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Fuel & Costs | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Fuel & Costs | ' . $tabs[$tab][0], 'log2_costs'); ?>

<?php if ($tab === 'costs'):
    $vehicles = hr_all("SELECT v.vehicle_id, v.plate_no, v.name,
                               (SELECT COUNT(*) FROM fleet_trips t WHERE t.vehicle_id = v.vehicle_id AND t.status = 'Completed' AND DATE(t.completed_at) BETWEEN ? AND ?) AS trips,
                               (SELECT COALESCE(SUM(t.odometer_end - t.odometer_start), 0) FROM fleet_trips t WHERE t.vehicle_id = v.vehicle_id AND t.status = 'Completed' AND DATE(t.completed_at) BETWEEN ? AND ?) AS km,
                               (SELECT COALESCE(SUM(f.liters), 0) FROM fleet_fuel_logs f WHERE f.vehicle_id = v.vehicle_id AND f.fuel_date BETWEEN ? AND ?) AS liters,
                               (SELECT COALESCE(SUM(f.amount), 0) FROM fleet_fuel_logs f WHERE f.vehicle_id = v.vehicle_id AND f.fuel_date BETWEEN ? AND ?) AS fuel,
                               (SELECT COALESCE(SUM(w.parts_cost), 0) FROM maintenance_orders w WHERE w.vehicle_id = v.vehicle_id AND DATE(w.created_at) BETWEEN ? AND ?) AS repairs
                          FROM fleet_vehicles v ORDER BY v.plate_no", [$from, $to, $from, $to, $from, $to, $from, $to, $from, $to]);
    $byDept = hr_all('SELECT d.name, COUNT(*) n, SUM(f.amount) amount FROM fleet_fuel_logs f LEFT JOIN departments d ON d.department_id = f.department_id WHERE f.fuel_date BETWEEN ? AND ? GROUP BY f.department_id ORDER BY amount DESC', [$from, $to]);
    $byType = hr_all("SELECT trip_type, COUNT(*) n, COALESCE(SUM(odometer_end - odometer_start), 0) km FROM fleet_trips WHERE status = 'Completed' AND DATE(completed_at) BETWEEN ? AND ? GROUP BY trip_type", [$from, $to]);
    $revenue = (float) hr_val("SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items WHERE source = 'fleet_trips' AND posted_date BETWEEN ? AND ?", [$from, $to]);
    $totalCost = array_sum(array_column($vehicles, 'fuel')) + array_sum(array_column($vehicles, 'repairs'));
    $totalKm = array_sum(array_column($vehicles, 'km')); ?>
  <div class="hr-grid hr-grid-4">
    <?= erp_stat('Transport cost', hr_money($totalCost), 'Fuel and repair parts') ?>
    <?= erp_stat('Distance', number_format($totalKm) . ' km') ?>
    <?= erp_stat('Cost per km', $totalKm ? hr_money($totalCost / $totalKm) : '—') ?>
    <?= erp_stat('Guest transfer revenue', hr_money($revenue), 'Charged to room folios') ?>
  </div>
  <section class="hr-card">
    <div class="hr-card-title">Fleet</div>
    <?= $period('costs') ?>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Vehicle</th><th class="hr-num">Trips</th><th class="hr-num">km</th><th class="hr-num">Fuel</th><th class="hr-num">km / L</th><th class="hr-num">Repairs</th><th class="hr-num">Cost / km</th></tr></thead><tbody>
    <?php foreach ($vehicles as $v): $cost = (float) $v['fuel'] + (float) $v['repairs']; ?>
      <tr><td data-label="Vehicle"><strong><?= hr_e($v['plate_no']) ?></strong> <?= hr_e($v['name']) ?></td><td data-label="Trips" class="hr-num"><?= (int) $v['trips'] ?></td><td data-label="km" class="hr-num"><?= number_format((int) $v['km']) ?></td>
        <td data-label="Fuel" class="hr-num"><?= hr_money($v['fuel']) ?><br><small class="hr-muted"><?= log_qty($v['liters']) ?> L</small></td><td data-label="km / L" class="hr-num"><?= (float) $v['liters'] > 0 ? number_format((int) $v['km'] / (float) $v['liters'], 1) : '—' ?></td>
        <td data-label="Repairs" class="hr-num"><?= hr_money($v['repairs']) ?></td><td data-label="Cost / km" class="hr-num"><?= (int) $v['km'] ? hr_money($cost / (int) $v['km']) : '—' ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$vehicles) {
        echo hr_empty(7, 'No vehicles yet.');
    } ?>
    </tbody></table></div>
    <div class="hr-grid hr-grid-2" style="margin-top:16px">
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Department (fuel)</th><th class="hr-num">Fill-ups</th><th class="hr-num">Amount</th></tr></thead><tbody>
      <?php foreach ($byDept as $d): ?><tr><td data-label="Department"><?= hr_e($d['name'] ?? 'No department') ?></td><td data-label="Fill-ups" class="hr-num"><?= (int) $d['n'] ?></td><td data-label="Amount" class="hr-num"><?= hr_money($d['amount']) ?></td></tr><?php endforeach; ?>
      <?php if (!$byDept) {
          echo hr_empty(3, 'No fuel in this period.');
      } ?></tbody></table></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Trip type</th><th class="hr-num">Trips</th><th class="hr-num">km</th></tr></thead><tbody>
      <?php foreach ($byType as $t): ?><tr><td data-label="Trip type"><?= hr_e($t['trip_type']) ?></td><td data-label="Trips" class="hr-num"><?= (int) $t['n'] ?></td><td data-label="km" class="hr-num"><?= number_format((int) $t['km']) ?></td></tr><?php endforeach; ?>
      <?php if (!$byType) {
          echo hr_empty(3, 'No completed trips.');
      } ?></tbody></table></div>
    </div>
  </section>

<?php else:
    $logs = hr_all('SELECT f.*, v.plate_no, d.name AS department_name, t.trip_no FROM fleet_fuel_logs f JOIN fleet_vehicles v ON v.vehicle_id = f.vehicle_id LEFT JOIN departments d ON d.department_id = f.department_id
                     LEFT JOIN fleet_trips t ON t.trip_id = f.trip_id WHERE f.fuel_date BETWEEN ? AND ? ORDER BY f.fuel_date DESC, f.created_at DESC', [$from, $to]); ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title">Fleet</div>
      <?= $period('fuel') ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Date</th><th>Vehicle</th><th class="hr-num">Liters</th><th class="hr-num">Amount</th><th>Charged to</th></tr></thead><tbody>
      <?php foreach ($logs as $f): ?><tr><td data-label="Date"><?= hr_date($f['fuel_date']) ?></td><td data-label="Vehicle"><?= hr_e($f['plate_no']) ?><?= $f['trip_no'] ? '<br><small class="hr-muted">' . hr_e($f['trip_no']) . '</small>' : '' ?></td>
        <td data-label="Liters" class="hr-num"><?= log_qty($f['liters']) ?></td><td data-label="Amount" class="hr-num"><?= hr_money($f['amount']) ?><br><small class="hr-muted"><?= hr_e($f['station'] ?? '') ?> <?= hr_e($f['receipt_no'] ?? '') ?></small></td>
        <td data-label="Charged to"><?= hr_e($f['department_name'] ?? '—') ?></td></tr><?php endforeach; ?>
      <?php if (!$logs) {
          echo hr_empty(5, 'No fuel in this period.');
      } ?>
      </tbody><tfoot><tr><th colspan="2">Total</th><th class="hr-num"><?= log_qty(array_sum(array_column($logs, 'liters'))) ?></th><th class="hr-num"><?= hr_money(array_sum(array_column($logs, 'amount'))) ?></th><th></th></tr></tfoot></table></div>
    </section>
    <aside class="hr-card">
      <div class="hr-card-title">Record fuel</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?>
        <label class="hr-field"><span>Vehicle</span><select name="vehicle_id" required><?= fleet_vehicle_options() ?></select></label>
        <div class="hr-form-row">
          <label class="hr-field"><span>Date</span><input type="date" name="fuel_date" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label>
          <label class="hr-field"><span>Odometer</span><input type="number" name="odometer" min="0"></label>
        </div>
        <div class="hr-form-row">
          <label class="hr-field"><span>Liters</span><input type="number" name="liters" min="0.01" step="0.01" required></label>
          <label class="hr-field"><span>Amount</span><input type="number" name="amount" min="0.01" step="0.01" required></label>
        </div>
        <div class="hr-form-row">
          <label class="hr-field"><span>Station</span><input name="station" maxlength="120"></label>
          <label class="hr-field"><span>Receipt no.</span><input name="receipt_no" maxlength="40"></label>
        </div>
        <label class="hr-field"><span>Paid from</span><select name="paid_from"><?= fin_cash_account_options('1020') ?></select></label>
        <label class="hr-field"><span>Department (blank: the vehicle's)</span><select name="department_id"><?= hr_department_options() ?></select></label>
        <button class="ui-button ui-button-primary" type="submit">Record fuel</button></form>
    </aside>
  </div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
