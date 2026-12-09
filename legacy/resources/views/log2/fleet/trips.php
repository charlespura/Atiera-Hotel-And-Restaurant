<?php
/**
 * log2/fleet/trips.php, drawn by app/Http/Controllers/Log2/Fleet/TripsController.php.
 *
 * Values from the controller: $canDispatch, $me, $prefill, $showForm, $tab, $tabs, $view.
 */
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
        <label class="hr-field"><span>Type<?php if (hr_scope('vehicle.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=fleet_trip_type')) ?>">Manage types</a><?php endif; ?></span><select name="trip_type"><?= hr_options(hr_configurable_type_values('fleet_trip_type'), $defaultTripType) ?></select></label>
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
