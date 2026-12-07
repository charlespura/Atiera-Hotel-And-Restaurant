<?php
/**
 * LOG2 Trips: request → approve with a vehicle and driver → dispatch → complete.
 *   trip.request (own / department / all): ask for a vehicle (staff trips, guest airport transfers from the
 *                  front desk, supplier pickups for LOG1 purchase orders, deliveries).
 *   trip.dispatch: approve or reject; the vehicle must have the seats, be free, registered and insured; the
 *                  driver must be registered, licensed and free.
 *   trip.drive (own): the driver starts the trip and finishes it with the odometer (and fuel, if bought).
 * A finished guest transfer adds its fee to the guest's CORE1 folio (Cr 4300 Other operating revenue).
 * HR3: a driver on approved leave cannot be assigned; a driver with no HR3 shift then gets a warning.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/log2.php';
require_once APP_ROOT . '/app/Support/workforce.php'; // HR3 leave and shift check for drivers
hr_require_any('trip.request', 'trip.dispatch', 'trip.drive');

$me = hr_me();
$canDispatch = hr_can('trip.dispatch');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: ''];
    try {
        if ($action === 'request') {
            hr_require('trip.request');
            [$departmentId] = erp_department_for('trip.request');
            $from = hr_in('depart_date') && preg_match('/^\d{2}:\d{2}$/', hr_in('depart_time')) ? hr_in('depart_date') . ' ' . hr_in('depart_time') . ':00' : null;
            $to = hr_in('return_date') && preg_match('/^\d{2}:\d{2}$/', hr_in('return_time')) ? hr_in('return_date') . ' ' . hr_in('return_time') . ':00' : null;
            $type = hr_in('trip_type');
            if (!hr_configurable_type_is_active('fleet_trip_type', $type)) {
                throw new RuntimeException('Choose an active trip type.');
            }
            $isGuestTransfer = hr_configurable_type_behavior('fleet_trip_type', $type) === 'guest_transfer';
            $purpose = mb_substr(hr_in('purpose'), 0, 255);
            $res = hr_in('reservation_id') !== '' ? hotel_reservation(hr_in('reservation_id')) : null;
            $po = hr_in('po_id') !== '' ? hr_one("SELECT po_id, po_no FROM purchase_orders WHERE po_id = ? AND status IN ('Issued', 'Partially received')", [hr_in('po_id')]) : null;
            if (!$me['employee_id']) {
                throw new RuntimeException('Your account needs an employee record to request a vehicle.');
            }
            if (!$from || !$to || $to <= $from || strtotime($from) < time() - 1800) {
                throw new RuntimeException('Enter a departure from now on and a return after it.');
            }
            if ($purpose === '' || hr_in('pickup') === '' || hr_in('destination') === '') {
                throw new RuntimeException('Enter the purpose, the pickup point and the destination.');
            }
            if ($isGuestTransfer && (!$res || !in_array($res['status'], ['Confirmed', 'Checked in'], true))) {
                throw new RuntimeException('Choose the guest reservation for the transfer.');
            }
            $id = hr_uuid();
            $no = erp_tx(static function () use ($id, $purpose, $type, $isGuestTransfer, $me, $departmentId, $res, $po, $from, $to) {
                $no = erp_next_no('TRP');
                hr_exec(
                    'INSERT INTO fleet_trips (trip_id, trip_no, purpose, trip_type, employee_id, department_id, reservation_id, po_id, pickup, destination, depart_at, return_at, passengers, charge_amount, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $no, $purpose, $type, $me['employee_id'], $departmentId ?: ($_SESSION['department_id'] ?? null), $res['reservation_id'] ?? null, $po['po_id'] ?? null,
                     mb_substr(hr_in('pickup'), 0, 160), mb_substr(hr_in('destination'), 0, 160), $from, $to, max(1, min(60, (int) hr_in('passengers', '1'))),
                     $isGuestTransfer ? fin_round(max(0, hr_num('charge_amount', erp_amount_setting('guest_transfer_fee', 1500)))) : 0, $me['user_id']]
                );
                return $no;
            });
            hr_notify_permission('trip.dispatch', null, 'fleet_trips', $id, 'Trip request ' . $no, $me['name'] . ': ' . $purpose . ' on ' . hr_date($from, 'M j') . ' ' . date('g:i A', strtotime($from)) . '.');
            hr_flash('success', "$no sent to the dispatcher.");
            $back = ['id' => $id];
        } else {
            $trip = fleet_trip(hr_in('trip_id'));
            if (!$trip) {
                throw new RuntimeException('Trip not found.');
            }
            $back = ['id' => $trip['trip_id']];
            $mine = $trip['employee_id'] === $me['employee_id'];
            $driving = $trip['driver_id'] && $trip['driver_id'] === $me['employee_id'];
            switch ($action) {
                case 'approve':
                    hr_require('trip.dispatch');
                    if ($trip['status'] !== 'Requested') {
                        throw new RuntimeException('This trip is not waiting for approval.');
                    }
                    $vehicle = hr_one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [hr_in('vehicle_id')]);
                    $driverId = hr_in('driver_id');
                    $day = substr($trip['depart_at'], 0, 10);
                    if (!$vehicle) {
                        throw new RuntimeException('Choose the vehicle.');
                    }
                    if ($problem = fleet_vehicle_problem($vehicle, $day) ?? fleet_driver_problem($driverId, $day)) {
                        throw new RuntimeException($problem);
                    }
                    if ((int) $trip['passengers'] > (int) $vehicle['seats']) {
                        throw new RuntimeException($vehicle['plate_no'] . ' has ' . (int) $vehicle['seats'] . ' seats for ' . (int) $trip['passengers'] . ' passengers.');
                    }
                    if ($clash = fleet_clash('vehicle_id', $vehicle['vehicle_id'], $trip['depart_at'], $trip['return_at'], $trip['trip_id'])) {
                        throw new RuntimeException($vehicle['plate_no'] . ' is on ' . $clash['trip_no'] . ' then.');
                    }
                    if ($clash = fleet_clash('driver_id', $driverId, $trip['depart_at'], $trip['return_at'], $trip['trip_id'])) {
                        throw new RuntimeException('The driver is on ' . $clash['trip_no'] . ' then.');
                    }
                    $availability = wf_check($driverId, $trip['depart_at'], $trip['return_at']);
                    if ($availability['block']) {
                        throw new RuntimeException($availability['block'] . ' Choose another driver.');
                    }
                    hr_exec(
                        "UPDATE fleet_trips SET status = 'Approved', vehicle_id = ?, driver_id = ?, approved_by = ?, approved_at = NOW(), review_note = ? WHERE trip_id = ?",
                        [$vehicle['vehicle_id'], $driverId, $me['user_id'], mb_substr(hr_in('note'), 0, 255) ?: null, $trip['trip_id']]
                    );
                    $driver = hr_employee($driverId);
                    foreach (array_filter([$trip['requester_user_id'], $driver['user_id'] ?? null]) as $userId) {
                        hr_notify(
                            'employee',
                            $userId,
                            null,
                            'fleet_trips',
                            $trip['trip_id'],
                            $trip['trip_no'] . ' approved',
                            $vehicle['plate_no'] . ' with ' . $driver['full_name'] . ', ' . hr_date($trip['depart_at'], 'M j') . ' ' . date('g:i A', strtotime($trip['depart_at'])) . ' from ' . $trip['pickup'] . '.'
                        );
                    }
                    hr_audit('log2.trip.approve', ['trip_no' => $trip['trip_no'], 'vehicle' => $vehicle['plate_no']]);
                    hr_flash('success', $trip['trip_no'] . ' approved: ' . $vehicle['plate_no'] . ' with ' . $driver['full_name'] . '.');
                    if ($availability['warn']) {
                        hr_flash('warning', $availability['warn']);
                    }
                    break;
                case 'reject':
                    hr_require('trip.dispatch');
                    if ($trip['status'] !== 'Requested' || hr_in('note') === '') {
                        throw new RuntimeException('Write why the trip is rejected.');
                    }
                    hr_exec("UPDATE fleet_trips SET status = 'Rejected', review_note = ?, approved_by = ?, approved_at = NOW() WHERE trip_id = ?", [mb_substr(hr_in('note'), 0, 255), $me['user_id'], $trip['trip_id']]);
                    if ($trip['requester_user_id']) {
                        hr_notify('employee', $trip['requester_user_id'], null, 'fleet_trips', $trip['trip_id'], $trip['trip_no'] . ' rejected', hr_in('note'));
                    }
                    hr_flash('info', $trip['trip_no'] . ' rejected.');
                    break;
                case 'start':
                    if (!$driving && !$canDispatch) {
                        hr_forbidden('Only the assigned driver or the dispatcher can start this trip.');
                    }
                    if ($trip['status'] !== 'Approved') {
                        throw new RuntimeException('Only an approved trip can start.');
                    }
                    $vehicle = hr_one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [$trip['vehicle_id']]);
                    $odo = (int) hr_in('odometer_start', (string) $vehicle['odometer']);
                    if ($odo < (int) $vehicle['odometer']) {
                        throw new RuntimeException('The odometer cannot be lower than the last reading (' . number_format((int) $vehicle['odometer']) . ' km).');
                    }
                    erp_tx(static function () use ($trip, $odo) {
                        hr_exec("UPDATE fleet_trips SET status = 'Dispatched', odometer_start = ?, started_at = NOW() WHERE trip_id = ?", [$odo, $trip['trip_id']]);
                        hr_exec("UPDATE fleet_vehicles SET status = 'On trip', odometer = ? WHERE vehicle_id = ?", [$odo, $trip['vehicle_id']]);
                    });
                    hr_flash('success', $trip['trip_no'] . ' started. Drive safely.');
                    break;
                case 'finish':
                    if (!$driving && !$canDispatch) {
                        hr_forbidden('Only the assigned driver or the dispatcher can finish this trip.');
                    }
                    if ($trip['status'] !== 'Dispatched') {
                        throw new RuntimeException('This trip has not started.');
                    }
                    $odoEnd = (int) hr_in('odometer_end');
                    if ($odoEnd < (int) $trip['odometer_start']) {
                        throw new RuntimeException('The final odometer must be at least ' . number_format((int) $trip['odometer_start']) . ' km.');
                    }
                    $charged = erp_tx(static function () use ($trip, $odoEnd) {
                        hr_exec("UPDATE fleet_trips SET status = 'Completed', odometer_end = ?, completed_at = NOW() WHERE trip_id = ?", [$odoEnd, $trip['trip_id']]);
                        hr_exec("UPDATE fleet_vehicles SET status = 'Available', odometer = GREATEST(odometer, ?) WHERE vehicle_id = ?", [$odoEnd, $trip['vehicle_id']]);
                        $vehicle = hr_one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [$trip['vehicle_id']]);
                        if (erp_number(hr_in('liters')) > 0) {
                            fleet_post_fuel(
                                $vehicle,
                                $trip['trip_id'],
                                date('Y-m-d'),
                                erp_number(hr_in('liters')),
                                erp_number(hr_in('fuel_amount')),
                                $odoEnd,
                                hr_in('station'),
                                hr_in('receipt_no'),
                                hr_in('paid_from') ?: '1020',
                                $trip['department_id']
                            );
                        }
                        $charged = false;
                        if (hr_configurable_type_behavior('fleet_trip_type', $trip['trip_type']) === 'guest_transfer' && $trip['reservation_id'] && (float) $trip['charge_amount'] > 0) {
                            $res = hotel_reservation($trip['reservation_id']);
                            if ($res && in_array($res['status'], ['Confirmed', 'Checked in'], true)) {
                                hotel_folio_post(
                                    $res,
                                    'Transport',
                                    'Transfer ' . $trip['trip_no'] . ': ' . $trip['pickup'] . ' → ' . $trip['destination'],
                                    (float) $trip['charge_amount'],
                                    ['source' => 'fleet_trips', 'source_id' => $trip['trip_id']]
                                );
                                $charged = true;
                            }
                        }
                        return $charged;
                    });
                    hr_audit('log2.trip.complete', ['trip_no' => $trip['trip_no'], 'km' => $odoEnd - (int) $trip['odometer_start']]);
                    hr_flash('success', $trip['trip_no'] . ' completed: ' . number_format($odoEnd - (int) $trip['odometer_start']) . ' km.' . ($charged ? ' The transfer fee of ' . hr_money($trip['charge_amount']) . ' is on the guest folio.' : ''));
                    break;
                case 'cancel':
                    if (!$mine && !$canDispatch) {
                        hr_forbidden();
                    }
                    if (!in_array($trip['status'], ['Requested', 'Approved'], true)) {
                        throw new RuntimeException('Only a trip that has not started can be cancelled.');
                    }
                    hr_exec("UPDATE fleet_trips SET status = 'Cancelled', review_note = COALESCE(NULLIF(?, ''), review_note) WHERE trip_id = ?", [mb_substr(hr_in('note'), 0, 255), $trip['trip_id']]);
                    hr_flash('info', $trip['trip_no'] . ' cancelled.');
                    break;
            }
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        if (hr_in('action') === 'request') {
            $back = ['new' => 1] + (hr_in('reservation_id') !== '' ? ['reservation' => hr_in('reservation_id')] : []);
        }
    }
    hr_redirect(hr_self($back));
}

$tabs = [];
if ($canDispatch) {
    $tabs['queue'] = ['To approve', (int) hr_val("SELECT COUNT(*) FROM fleet_trips WHERE status = 'Requested'")];
    $tabs['board'] = ['Dispatch board', (int) hr_val("SELECT COUNT(*) FROM fleet_trips WHERE status IN ('Approved', 'Dispatched')")];
}
if (hr_can('trip.drive')) {
    $tabs['driver'] = ['My driving', (int) hr_val("SELECT COUNT(*) FROM fleet_trips WHERE driver_id = ? AND status IN ('Approved', 'Dispatched')", [$me['employee_id'] ?? ''])];
}
if (hr_can('trip.request')) {
    $tabs['mine'] = [hr_scope('trip.request') === 'own' ? 'My requests' : 'Requests', null];
}
if ($canDispatch) {
    $tabs['all'] = ['All trips', null];
}
$tab = erp_current_tab($tabs);
$view = hr_get('id') !== '' ? fleet_trip(hr_get('id')) : null;
if ($view && !$canDispatch && $view['employee_id'] !== $me['employee_id'] && $view['driver_id'] !== $me['employee_id'] && !hr_can('trip.request', hr_target($view))) {
    hr_forbidden();
}
$prefill = hr_get('reservation') !== '' ? hotel_reservation(hr_get('reservation')) : null;
$showForm = hr_can('trip.request') && (hr_get('new') !== '' || $prefill);
?>
<!DOCTYPE html>
<html lang="en">
<?php $tripsHeading = 'Trips | ' . ($view ? $view['trip_no'] : $tabs[$tab][0]); ?>
<head><?php hr_head($tripsHeading); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open($tripsHeading, 'log2_trips'); ?>

<?php if ($view): $km = $view['odometer_end'] !== null ? (int) $view['odometer_end'] - (int) $view['odometer_start'] : null;
    $fuel = hr_all('SELECT fuel_date, liters, amount, station FROM fleet_fuel_logs WHERE trip_id = ?', [$view['trip_id']]);
    $driving = $view['driver_id'] && $view['driver_id'] === $me['employee_id']; ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Trips</a></p>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($view['trip_no']) ?> <?= hr_badge($view['status']) ?></span><small><?= hr_e($view['trip_type']) ?></small></div>
      <dl class="hr-kv">
        <dt>Purpose</dt><dd><?= hr_e($view['purpose']) ?></dd>
        <dt>Route</dt><dd><?= hr_e($view['pickup']) ?> → <?= hr_e($view['destination']) ?> · <?= (int) $view['passengers'] ?> passenger(s)</dd>
        <dt>When</dt><dd><?= hr_datetime($view['depart_at']) ?> → <?= hr_datetime($view['return_at']) ?></dd>
        <dt>Requested by</dt><dd><?= hr_e($view['requester']) ?><?= $view['department_name'] ? ' · ' . hr_e($view['department_name']) : '' ?></dd>
        <dt>Vehicle</dt><dd><?= $view['plate_no'] ? hr_e($view['plate_no'] . ' · ' . $view['vehicle_name']) : 'Not assigned' ?><?= $view['driver_name'] ? ' · driver ' . hr_e($view['driver_name']) : '' ?></dd>
        <?php if ($view['res_no']): ?><dt>Guest</dt><dd><?= hr_e($view['res_no']) ?> · transfer fee <?= hr_money($view['charge_amount']) ?> (to the folio when completed)</dd><?php endif; ?>
        <?php if ($view['po_no']): ?><dt>Pick up for</dt><dd><a class="hr-link" href="<?= hr_e(erp_doc_url('purchase_orders', (string) $view['po_id'])) ?>"><?= hr_e($view['po_no']) ?></a></dd><?php endif; ?>
        <?php if ($km !== null): ?><dt>Distance</dt><dd><?= number_format($km) ?> km (<?= number_format((int) $view['odometer_start']) ?> → <?= number_format((int) $view['odometer_end']) ?>)</dd><?php endif; ?>
        <?php if ($view['review_note']): ?><dt>Note</dt><dd><?= hr_e($view['review_note']) ?></dd><?php endif; ?>
      </dl>
      <?php foreach ($fuel as $f): ?><div class="hr-tile"><strong>Fuel <?= log_qty($f['liters']) ?> L · <?= hr_money($f['amount']) ?></strong><span><?= hr_date($f['fuel_date']) ?> · <?= hr_e($f['station'] ?? '') ?></span></div><?php endforeach; ?>
    </section>
    <aside class="hr-card">
      <?php if ($view['status'] === 'Requested' && $canDispatch): ?>
        <div class="hr-card-title">Approve and assign</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="trip_id" value="<?= hr_e($view['trip_id']) ?>">
          <label class="hr-field"><span>Vehicle</span><select name="vehicle_id"><?= fleet_vehicle_options() ?></select></label>
          <?php $drivers = array_column(hr_all("SELECT d.employee_id, CONCAT(e.first_name, ' ', e.last_name, IF(d.license_expiry < CURDATE(), ' (license expired)', '')) AS name FROM fleet_drivers d
                                                   JOIN employees e ON e.employee_id = d.employee_id WHERE d.is_active = 1 AND e.status IN (1, 2) ORDER BY name"), 'name', 'employee_id'); ?>
          <label class="hr-field"><span>Driver (HR3 shift and leave checked)</span><select name="driver_id"><?= wf_options($drivers, $view['depart_at'], $view['return_at'], null, 'Select driver…') ?></select></label>
          <label class="hr-field"><span>Note (needed to reject)</span><input name="note" maxlength="255"></label>
          <div class="hr-actions"><button class="ui-button ui-button-primary" name="action" value="approve">Approve</button><button class="ui-button ui-button-secondary" name="action" value="reject">Reject</button></div></form>
      <?php elseif ($view['status'] === 'Approved' && ($driving || $canDispatch)): ?>
        <div class="hr-card-title">Start the trip</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="start"><input type="hidden" name="trip_id" value="<?= hr_e($view['trip_id']) ?>">
          <label class="hr-field"><span>Odometer now (km)</span><input type="number" name="odometer_start" min="0" value="<?= (int) hr_val('SELECT odometer FROM fleet_vehicles WHERE vehicle_id = ?', [$view['vehicle_id']]) ?>"></label>
          <button class="ui-button ui-button-primary" type="submit">Start</button></form>
      <?php elseif ($view['status'] === 'Dispatched' && ($driving || $canDispatch)): ?>
        <div class="hr-card-title">Finish the trip</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="finish"><input type="hidden" name="trip_id" value="<?= hr_e($view['trip_id']) ?>">
          <label class="hr-field"><span>Odometer at the end (km)</span><input type="number" name="odometer_end" min="<?= (int) $view['odometer_start'] ?>" required></label>
          <div class="hr-section-title">Fuel bought on this trip (optional)</div>
          <div class="hr-form-row">
            <label class="hr-field"><span>Liters</span><input type="number" name="liters" min="0" step="0.01"></label>
            <label class="hr-field"><span>Amount</span><input type="number" name="fuel_amount" min="0" step="0.01"></label>
          </div>
          <div class="hr-form-row">
            <label class="hr-field"><span>Station</span><input name="station" maxlength="120"></label>
            <label class="hr-field"><span>Receipt no.</span><input name="receipt_no" maxlength="40"></label>
          </div>
          <label class="hr-field"><span>Paid from</span><select name="paid_from"><?= fin_cash_account_options('1020') ?></select></label>
          <button class="ui-button ui-button-primary" type="submit">Finish trip</button></form>
      <?php else: ?>
        <div class="hr-card-title">Status</div><p class="hr-muted"><?= hr_e($view['status']) ?>.</p>
      <?php endif; ?>
      <?php if (in_array($view['status'], ['Requested', 'Approved'], true) && ($view['employee_id'] === $me['employee_id'] || $canDispatch)): ?>
        <form method="post" class="hr-inline-form" style="margin-top:16px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="trip_id" value="<?= hr_e($view['trip_id']) ?>">
          <input class="hr-input" name="note" maxlength="255" placeholder="Reason" aria-label="Reason"><button class="ui-action ui-action-delete" type="submit">Cancel trip</button></form>
      <?php endif; ?>
    </aside>
  </div>

<?php else: ?>
  <?php if ($showForm): $isTransfer = (bool) $prefill;
      $transferType = hr_configurable_type_system_name('fleet_trip_type', 'guest_transfer') ?: 'Guest transfer';
      $standardType = (string) (hr_val('SELECT name FROM hr_configurable_types WHERE group_key = ? AND behavior_key = ? AND is_active = 1 ORDER BY sort_order, name LIMIT 1', ['fleet_trip_type', 'standard']) ?: '');
      $defaultTripType = $isTransfer ? $transferType : $standardType;
      $pos = hr_all("SELECT po.po_id, CONCAT(po.po_no, ' · ', s.name) AS label FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id WHERE po.status IN ('Issued', 'Partially received') ORDER BY po.po_no"); ?>
  <section class="hr-card">
    <div class="hr-card-title">Request a vehicle <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Close</a></small></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="request">
      <div class="hr-form-row">
        <label class="hr-field"><span>Type<?php if (hr_scope('vehicle.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=fleet_trip_type')) ?>">Manage types</a><?php endif; ?></span><select name="trip_type"><?= hr_options(hr_configurable_type_values('fleet_trip_type'), $defaultTripType) ?></select></label>
        <label class="hr-field"><span>Passengers</span><input type="number" name="passengers" min="1" max="60" value="<?= $prefill ? (int) $prefill['adults'] + (int) $prefill['children'] : 1 ?>"></label>
      </div>
      <label class="hr-field"><span>Purpose</span><input name="purpose" required maxlength="255" value="<?= $prefill ? hr_e('Airport transfer for ' . $prefill['guest_name'] . ' (' . $prefill['res_no'] . ')') : '' ?>"></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Pickup</span><input name="pickup" required maxlength="160" value="<?= $prefill ? 'NAIA Terminal 3' : 'Hotel' ?>"></label>
        <label class="hr-field"><span>Destination</span><input name="destination" required maxlength="160" value="<?= $prefill ? 'Hotel' : '' ?>"></label>
      </div>
      <div class="hr-form-row">
        <label class="hr-field"><span>Departure</span><input type="date" name="depart_date" required min="<?= date('Y-m-d') ?>" value="<?= hr_e($prefill['arrival'] ?? date('Y-m-d')) ?>"></label>
        <label class="hr-field"><span>Time</span><input type="time" name="depart_time" required value="<?= date('H:i', strtotime('+1 hour')) ?>"></label>
        <label class="hr-field"><span>Back by</span><input type="date" name="return_date" required value="<?= hr_e($prefill['arrival'] ?? date('Y-m-d')) ?>"></label>
        <label class="hr-field"><span>Time</span><input type="time" name="return_time" required value="<?= date('H:i', strtotime('+4 hours')) ?>"></label>
      </div>
      <?php if ($prefill): ?><input type="hidden" name="reservation_id" value="<?= hr_e($prefill['reservation_id']) ?>">
        <label class="hr-field"><span>Transfer fee for the guest folio (VAT incl.)</span><input type="number" name="charge_amount" min="0" step="0.01" value="<?= hr_e(erp_setting('guest_transfer_fee', '1500')) ?>"></label>
      <?php else: ?>
        <label class="hr-field"><span>Supplier pickup for PO (optional)</span><select name="po_id"><?= hr_options_map(array_column($pos, 'label', 'po_id'), null, true, 'Not a supplier pickup') ?></select></label>
      <?php endif; ?>
      <?php if (hr_scope('trip.request') === 'all'): ?><label class="hr-field"><span>Department paying for fuel</span><select name="department_id"><?= hr_department_options($me['department_id']) ?></select></label><?php endif; ?>
      <button class="ui-button ui-button-primary" type="submit">Send request</button></form>
  </section>
  <?php endif; ?>
  <?php
        [$where, $params] = match ($tab) {
            'queue' => ["t.status = 'Requested'", []],
            'board' => ["t.status IN ('Approved', 'Dispatched')", []],
            'driver' => ["t.driver_id = ? AND t.status IN ('Approved', 'Dispatched', 'Completed')", [$me['employee_id'] ?? '']],
            'all' => ['1 = 1', []],
            default => erp_scope_where('trip.request', 't'),
        };
$trips = hr_all("SELECT t.*, v.plate_no, CONCAT(d.first_name, ' ', d.last_name) AS driver_name, CONCAT(r.first_name, ' ', r.last_name) AS requester
                       FROM fleet_trips t LEFT JOIN fleet_vehicles v ON v.vehicle_id = t.vehicle_id LEFT JOIN employees d ON d.employee_id = t.driver_id LEFT JOIN employees r ON r.employee_id = t.employee_id
                      WHERE $where ORDER BY " . (in_array($tab, ['queue', 'board', 'driver'], true) ? 't.depart_at' : 't.created_at DESC') . '', $params); ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title">Trips</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Trip</th><th>When</th><th>Route</th><th>Vehicle and driver</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($trips as $t): ?><tr><td data-label="Trip"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $t['trip_id']])) ?>"><strong><?= hr_e($t['trip_no']) ?></strong></a><br><small class="hr-muted"><?= hr_e($t['trip_type']) ?> · <?= hr_e($t['requester']) ?></small></td>
        <td data-label="When"><?= hr_date($t['depart_at'], 'D, M j') ?><br><small class="hr-muted"><?= date('g:i A', strtotime($t['depart_at'])) ?>–<?= date('g:i A', strtotime($t['return_at'])) ?></small></td>
        <td data-label="Route"><?= hr_e($t['pickup']) ?> → <?= hr_e($t['destination']) ?><br><small class="hr-muted"><?= hr_e($t['purpose']) ?></small></td>
        <td data-label="Vehicle"><?= hr_e($t['plate_no'] ?? '—') ?><?= $t['driver_name'] ? '<br><small class="hr-muted">' . hr_e($t['driver_name']) . '</small>' : '' ?></td><td data-label="Status"><?= hr_badge($t['status']) ?></td></tr><?php endforeach; ?>
      <?php if (!$trips) {
          echo hr_empty(5, 'No trips here.');
      } ?>
      </tbody></table></div>
    </section>
    <aside class="hr-card">
      <div class="hr-card-title">Vehicle trips</div>
      <ol class="hr-timeline"><li>Ask for a vehicle with the purpose, route and times.</li><li>The dispatcher assigns a vehicle and a licensed driver; you are notified.</li>
        <li>The driver records the odometer at the start and end, and any fuel bought.</li><li>Guest transfers are added to the guest's room folio.</li></ol>
      <?php if (hr_can('trip.request') && !$showForm): ?><a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['new' => 1])) ?>">+ Request a vehicle</a><?php endif; ?>
    </aside>
  </div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
