<?php
/**
 * log2/fleet/vehicles.php, drawn by app/Http/Controllers/Log2/Fleet/VehiclesController.php.
 *
 * Values from the controller: $expiring, $fuelTypes, $tab, $tabs, $vehicleTypes, $view.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Vehicles & Drivers | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Vehicles & Drivers | ' . $tabs[$tab][0], 'log2_vehicles'); ?>

<?php if ($expiring): ?><div class="hr-alert hr-alert-warning"><strong>Renew soon:</strong> <?= hr_e(implode(' · ', array_map(static fn ($e) => $e['what'] . ' of ' . $e['name'] . ($e['date'] < date('Y-m-d') ? ' expired ' : ' expires ') . hr_date($e['date']), $expiring))) ?></div><?php endif; ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Fleet</div>
    <?php if ($tab === 'drivers'):
        $drivers = hr_all("SELECT d.*, CONCAT(e.first_name, ' ', e.last_name) AS name, (SELECT COUNT(*) FROM fleet_trips t WHERE t.driver_id = d.employee_id AND t.status = 'Completed') AS trips,
                                  (SELECT COALESCE(SUM(t.odometer_end - t.odometer_start), 0) FROM fleet_trips t WHERE t.driver_id = d.employee_id AND t.status = 'Completed') AS km
                             FROM fleet_drivers d JOIN employees e ON e.employee_id = d.employee_id ORDER BY d.is_active DESC, name"); ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Driver</th><th>License</th><th>Expires</th><th class="hr-num">Trips</th><th class="hr-num">km</th></tr></thead><tbody>
      <?php foreach ($drivers as $d): $expired = $d['license_expiry'] < date('Y-m-d'); ?>
        <tr><td data-label="Driver"><strong><?= hr_e($d['name']) ?></strong> <?= $d['is_active'] ? '' : hr_badge('Inactive') ?></td><td data-label="License"><?= hr_e($d['license_no']) ?><br><small class="hr-muted"><?= hr_e($d['license_type']) ?></small></td>
          <td data-label="Expires"><?= hr_date($d['license_expiry']) ?> <?= $expired ? hr_badge('Expired') : '' ?></td><td data-label="Trips" class="hr-num"><?= (int) $d['trips'] ?></td><td data-label="km" class="hr-num"><?= number_format((int) $d['km']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$drivers) {
          echo hr_empty(5, 'No drivers yet.');
      } ?>
      </tbody></table></div>
    <?php elseif ($view): $orders = hr_all('SELECT wo_id, wo_no, issue, status, parts_cost, created_at FROM maintenance_orders WHERE vehicle_id = ? ORDER BY created_at DESC LIMIT 20', [$view['vehicle_id']]);
        $fuel = hr_one('SELECT COALESCE(SUM(liters), 0) liters, COALESCE(SUM(amount), 0) amount FROM fleet_fuel_logs WHERE vehicle_id = ? AND fuel_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)', [$view['vehicle_id']]); ?>
      <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← All vehicles</a></p>
      <div class="hr-section-title"><?= hr_e($view['plate_no'] . ' · ' . $view['name']) ?> <?= hr_badge($view['status'] === 'Available' ? 'Active' : $view['status']) ?></div>
      <dl class="hr-kv">
        <dt>Type</dt><dd><?= hr_e($view['type']) ?> · <?= (int) $view['seats'] ?> seats · <?= hr_e($view['fuel_type']) ?></dd>
        <dt>Odometer</dt><dd><?= number_format((int) $view['odometer']) ?> km</dd>
        <dt>Registration</dt><dd>LTO until <?= hr_date($view['or_cr_expiry']) ?> · insurance until <?= hr_date($view['insurance_expiry']) ?></dd>
        <dt>Fuel, last 30 days</dt><dd><?= log_qty($fuel['liters']) ?> L · <?= hr_money($fuel['amount']) ?></dd>
        <?php if ($view['notes']): ?><dt>Notes</dt><dd><?= hr_e($view['notes']) ?></dd><?php endif; ?>
      </dl>
      <div class="hr-section-title" style="margin-top:12px">Repairs (LOG1 work orders)</div>
      <?php foreach ($orders as $o): ?><div class="hr-tile"><strong><a class="hr-link" href="<?= hr_e(erp_doc_url('maintenance_orders', $o['wo_id'])) ?>"><?= hr_e($o['wo_no']) ?></a> <?= hr_badge($o['status']) ?></strong><span><?= hr_e($o['issue']) ?> · parts <?= hr_money($o['parts_cost']) ?></span></div><?php endforeach; ?>
      <?php if (!$orders): ?><p class="hr-muted">No repairs yet.</p><?php endif; ?>
      <?php if ($view['status'] !== 'On trip'): ?>
      <form method="post" class="hr-form" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="maintenance"><input type="hidden" name="vehicle_id" value="<?= hr_e($view['vehicle_id']) ?>">
        <div class="hr-form-row">
          <label class="hr-field"><span>Send to maintenance</span><input name="issue" maxlength="500" placeholder="Change oil, check brakes, aircon not cold…"></label>
          <label class="hr-field"><span>Kind</span><select name="type"><?= hr_options(['Repair', 'Preventive']) ?></select></label>
          <label class="hr-field"><span>Priority</span><select name="priority"><?= hr_options(['Low', 'Medium', 'High', 'Urgent'], 'Medium') ?></select></label>
        </div>
        <button class="ui-button ui-button-secondary" type="submit">Create work order</button></form>
      <?php endif; ?>
    <?php else:
        $vehicles = hr_all("SELECT v.*, (SELECT COUNT(*) FROM fleet_trips t WHERE t.vehicle_id = v.vehicle_id AND t.status IN ('Approved', 'Dispatched') AND t.depart_at >= CURDATE()) AS upcoming FROM fleet_vehicles v ORDER BY v.status = 'Out of service', v.plate_no"); ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Vehicle</th><th>Status</th><th class="hr-num">Odometer</th><th>Registration</th><th>Insurance</th></tr></thead><tbody>
      <?php foreach ($vehicles as $v): ?>
        <tr><td data-label="Vehicle"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $v['vehicle_id']])) ?>"><strong><?= hr_e($v['plate_no']) ?></strong> <?= hr_e($v['name']) ?></a><br><small class="hr-muted"><?= hr_e($v['type']) ?> · <?= (int) $v['seats'] ?> seats · <?= (int) $v['upcoming'] ?> upcoming trip(s)</small></td>
          <td data-label="Status"><?= hr_badge($v['status'] === 'Available' ? 'Active' : $v['status']) ?></td><td data-label="Odometer" class="hr-num"><?= number_format((int) $v['odometer']) ?></td>
          <td data-label="Registration"><?= hr_date($v['or_cr_expiry']) ?> <?= $v['or_cr_expiry'] && $v['or_cr_expiry'] < date('Y-m-d') ? hr_badge('Expired') : '' ?></td>
          <td data-label="Insurance"><?= hr_date($v['insurance_expiry']) ?> <?= $v['insurance_expiry'] && $v['insurance_expiry'] < date('Y-m-d') ? hr_badge('Expired') : '' ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$vehicles) {
          echo hr_empty(5, 'No vehicles yet.');
      } ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>
  <aside class="hr-card">
    <?php if ($tab === 'drivers'): ?>
      <div class="hr-card-title">Register a driver</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="driver_save"><input type="hidden" name="tab" value="drivers">
        <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_employee_options() ?></select></label>
        <div class="hr-form-row">
          <label class="hr-field"><span>License no.</span><input name="license_no" required maxlength="30"></label>
          <label class="hr-field"><span>Type</span><select name="license_type"><?= hr_options(['Professional', 'Non-professional']) ?></select></label>
        </div>
        <label class="hr-field"><span>License expiry</span><input type="date" name="license_expiry" required></label>
        <label class="hr-field"><span>Status</span><select name="is_active"><?= hr_options_map(['1' => 'Active', '0' => 'Inactive'], '1') ?></select></label>
        <label class="hr-field"><span>Notes</span><input name="notes" maxlength="255"></label>
        <button class="ui-button ui-button-primary" type="submit">Save driver</button></form>
    <?php else: $v = $view ?? []; ?>
      <div class="hr-card-title"><?= $v ? 'Edit ' . hr_e($v['plate_no']) : 'Register a vehicle' ?></div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="vehicle_save"><input type="hidden" name="vehicle_id" value="<?= hr_e($v['vehicle_id'] ?? '') ?>">
        <div class="hr-form-row">
          <label class="hr-field"><span>Plate no.</span><input name="plate_no" required maxlength="15" value="<?= hr_e($v['plate_no'] ?? '') ?>" placeholder="NAB 1234"></label>
          <label class="hr-field"><span>Name</span><input name="name" required maxlength="120" value="<?= hr_e($v['name'] ?? '') ?>" placeholder="Toyota Hiace"></label>
        </div>
        <div class="hr-form-row">
          <label class="hr-field"><span>Type<?php if (hr_scope('vehicle.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=vehicle_type')) ?>">Manage types</a><?php endif; ?></span><select name="type"><?= hr_options($vehicleTypes, $v['type'] ?? 'Van') ?></select></label>
          <label class="hr-field"><span>Seats</span><input type="number" name="seats" min="1" max="60" value="<?= hr_e($v['seats'] ?? '12') ?>"></label>
          <label class="hr-field"><span>Fuel<?php if (hr_scope('vehicle.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=vehicle_fuel')) ?>">Manage types</a><?php endif; ?></span><select name="fuel_type"><?= hr_options($fuelTypes, $v['fuel_type'] ?? 'Diesel') ?></select></label>
        </div>
        <label class="hr-field"><span>Odometer (km)</span><input type="number" name="odometer" min="0" value="<?= hr_e($v['odometer'] ?? '0') ?>"></label>
        <div class="hr-form-row">
          <label class="hr-field"><span>LTO registration until</span><input type="date" name="or_cr_expiry" value="<?= hr_e($v['or_cr_expiry'] ?? '') ?>"></label>
          <label class="hr-field"><span>Insurance until</span><input type="date" name="insurance_expiry" value="<?= hr_e($v['insurance_expiry'] ?? '') ?>"></label>
        </div>
        <label class="hr-field"><span>Department (pays fuel when none is given)</span><select name="department_id"><?= hr_department_options($v['department_id'] ?? null) ?></select></label>
        <label class="hr-field"><span>LOG1 asset</span><select name="asset_id"><?= hr_options_map(array_column(hr_all("SELECT asset_id, CONCAT(asset_tag, ' · ', name) AS label FROM assets WHERE category = 'Vehicle' AND status <> 'Disposed' ORDER BY asset_tag"), 'label', 'asset_id'), $v['asset_id'] ?? null, true, 'Not linked') ?></select></label>
        <?php if ($v): ?><label class="hr-field"><span>Status</span><select name="status"><?= hr_options(['Available', 'Under maintenance', 'Out of service'], $v['status'] === 'On trip' ? 'Available' : $v['status']) ?></select></label><?php endif; ?>
        <label class="hr-field"><span>Notes</span><input name="notes" maxlength="500" value="<?= hr_e($v['notes'] ?? '') ?>"></label>
        <button class="ui-button ui-button-primary" type="submit">Save vehicle</button>
        <?php if ($v): ?><a class="hr-link" href="<?= hr_e(hr_self()) ?>">New vehicle instead</a><?php endif; ?>
      </form>
    <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
