<?php
/**
 * LOG2 Vehicles and drivers.
 *   vehicle.manage: the fleet register (plate, seats, odometer, LTO registration and insurance expiry, the LOG1
 *   asset it belongs to), sending a vehicle to maintenance (a LOG1 work order; finishing it makes the vehicle
 *   available again), and drivers (employees with license number, type and expiry). Expiring documents show
 *   30 days ahead; an expired registration, insurance or license blocks dispatch.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/log2.php';
hr_require('vehicle.manage');

$me = hr_me();
const VEHICLE_STATUSES = ['Available', 'On trip', 'Under maintenance', 'Out of service'];

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'vehicles'];
    try {
        if ($action === 'vehicle_save') {
            $id = hr_in('vehicle_id');
            $plate = strtoupper(preg_replace('/[^A-Za-z0-9 -]/', '', hr_in('plate_no')));
            $name = mb_substr(hr_in('name'), 0, 120);
            if ($plate === '' || $name === '') {
                throw new RuntimeException('Enter the plate number and a name (for example: Toyota Hiace).');
            }
            if (hr_val('SELECT 1 FROM fleet_vehicles WHERE plate_no = ? AND vehicle_id <> ?', [$plate, $id])) {
                throw new RuntimeException("$plate is already registered.");
            }
            $old = $id !== '' ? hr_one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [$id]) : null;
            $vehicleType = hr_in('type');
            $fuelType = hr_in('fuel_type');
            if ((!hr_configurable_type_is_active('vehicle_type', $vehicleType) && (!$old || $old['type'] !== $vehicleType))
                || (!hr_configurable_type_is_active('vehicle_fuel', $fuelType) && (!$old || $old['fuel_type'] !== $fuelType))) {
                throw new RuntimeException('Choose an active vehicle type and fuel type.');
            }
            $values = [$plate, $name, $vehicleType, max(1, min(60, (int) hr_in('seats', '4'))),
                $fuelType, max(0, (int) hr_in('odometer', '0')),
                hr_date_in('or_cr_expiry'), hr_date_in('insurance_expiry'), hr_in('department_id') ?: null, hr_in('asset_id') ?: null, mb_substr(hr_in('notes'), 0, 500) ?: null];
            if ($old) {
                $status = in_array(hr_in('status'), VEHICLE_STATUSES, true) && hr_in('status') !== 'On trip' ? hr_in('status') : $old['status'];
                if ($values[5] < (int) $old['odometer']) {
                    throw new RuntimeException('The odometer cannot go down (last reading ' . number_format((int) $old['odometer']) . ' km).');
                }
                hr_exec(
                    'UPDATE fleet_vehicles SET plate_no = ?, name = ?, type = ?, seats = ?, fuel_type = ?, odometer = ?, or_cr_expiry = ?, insurance_expiry = ?, department_id = ?, asset_id = ?, notes = ?, status = ? WHERE vehicle_id = ?',
                    [...$values, $old['status'] === 'On trip' ? 'On trip' : $status, $id]
                );
            } else {
                $id = hr_uuid();
                hr_exec('INSERT INTO fleet_vehicles (plate_no, name, type, seats, fuel_type, odometer, or_cr_expiry, insurance_expiry, department_id, asset_id, notes, vehicle_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $id]);
            }
            hr_audit('log2.vehicle.save', ['plate' => $plate]);
            hr_flash('success', "$plate saved.");
            $back = ['tab' => 'vehicles', 'id' => $id];
        }
        if ($action === 'maintenance') {
            $vehicle = hr_one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [hr_in('vehicle_id')]);
            $issue = mb_substr(hr_in('issue'), 0, 500);
            if (!$vehicle || $issue === '') {
                throw new RuntimeException('Describe what needs fixing.');
            }
            if ($vehicle['status'] === 'On trip') {
                throw new RuntimeException('The vehicle is on a trip. Finish the trip first.');
            }
            if (!$me['employee_id']) {
                throw new RuntimeException('Your account needs an employee record.');
            }
            $woId = hr_uuid();
            $woNo = erp_tx(static function () use ($woId, $vehicle, $issue, $me) {
                $no = erp_next_no('WO');
                hr_exec(
                    "INSERT INTO maintenance_orders (wo_id, wo_no, asset_id, vehicle_id, location, department_id, employee_id, type, priority, issue) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$woId, $no, $vehicle['asset_id'], $vehicle['vehicle_id'], 'Vehicle ' . $vehicle['plate_no'], $vehicle['department_id'], $me['employee_id'],
                     hr_in('type') === 'Preventive' ? 'Preventive' : 'Repair', in_array(hr_in('priority'), ['Low', 'Medium', 'High', 'Urgent'], true) ? hr_in('priority') : 'Medium', $issue]
                );
                hr_exec("UPDATE fleet_vehicles SET status = 'Under maintenance' WHERE vehicle_id = ?", [$vehicle['vehicle_id']]);
                return $no;
            });
            hr_notify_permission('maintenance.manage', null, 'maintenance_orders', $woId, 'Vehicle ' . $vehicle['plate_no'] . ' ' . $woNo, $issue);
            hr_flash('success', "$woNo sent to LOG1 maintenance. " . $vehicle['plate_no'] . ' is out of the dispatch list until it is done.');
            $back = ['tab' => 'vehicles', 'id' => $vehicle['vehicle_id']];
        }
        if ($action === 'driver_save') {
            $employee = hr_employee(hr_in('employee_id'));
            $expiry = hr_date_in('license_expiry');
            $license = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', hr_in('license_no')));
            if (!$employee || $license === '' || !$expiry) {
                throw new RuntimeException('Choose the employee and enter the license number and expiry.');
            }
            hr_exec(
                'INSERT INTO fleet_drivers (employee_id, license_no, license_type, license_expiry, is_active, notes) VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE license_no = VALUES(license_no), license_type = VALUES(license_type), license_expiry = VALUES(license_expiry), is_active = VALUES(is_active), notes = VALUES(notes)',
                [$employee['employee_id'], $license, in_array(hr_in('license_type'), ['Professional', 'Non-professional'], true) ? hr_in('license_type') : 'Professional', $expiry,
                 hr_in('is_active') === '0' ? 0 : 1, mb_substr(hr_in('notes'), 0, 255) ?: null]
            );
            hr_audit('log2.driver.save', ['employee_id' => $employee['employee_id']], $employee['user_id']);
            hr_flash('success', $employee['full_name'] . ' saved as a driver.' . (!hr_val("SELECT 1 FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = ? AND r.name = 'Driver'", [(string) $employee['user_id']])
                ? ' Give their account the Driver role in Roles & Permissions so they can see their trips.' : ''));
            $back = ['tab' => 'drivers'];
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$tabs = ['vehicles' => ['Vehicles', null], 'drivers' => ['Drivers', null]];
$tab = erp_current_tab($tabs);
$expiring = fleet_expiring(30);
$view = $tab === 'vehicles' && hr_get('id') !== '' && hr_get('id') !== 'new' ? hr_one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [hr_get('id')]) : null;
$vehicleTypes = hr_configurable_type_values('vehicle_type', $view['type'] ?? null);
$fuelTypes = hr_configurable_type_values('vehicle_fuel', $view['fuel_type'] ?? null);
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
          <label class="hr-field"><span>Type<?php if (hr_scope('vehicle.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=vehicle_type')) ?>">Manage types</a><?php endif; ?></span><select name="type"><?= hr_options($vehicleTypes, $v['type'] ?? 'Van') ?></select></label>
          <label class="hr-field"><span>Seats</span><input type="number" name="seats" min="1" max="60" value="<?= hr_e($v['seats'] ?? '12') ?>"></label>
          <label class="hr-field"><span>Fuel<?php if (hr_scope('vehicle.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=vehicle_fuel')) ?>">Manage types</a><?php endif; ?></span><select name="fuel_type"><?= hr_options($fuelTypes, $v['fuel_type'] ?? 'Diesel') ?></select></label>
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
