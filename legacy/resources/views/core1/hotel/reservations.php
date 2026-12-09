<?php
/**
 * core1/hotel/reservations.php, drawn by app/Http/Controllers/Core1/Hotel/ReservationsController.php.
 *
 * Values from the controller: $customers, $tab, $tabs, $today, $types, $view.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Reservations | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Reservations | ' . $tabs[$tab][0], 'core1_reservations'); ?>

<p class="hr-muted" style="margin:0 0 12px"><a class="hr-link" href="<?= hr_e(app_url('/booking/index.php')) ?>" target="_blank" rel="noopener">Guest website ↗</a></p>

<?php if ($view): $items = hr_all('SELECT * FROM hotel_folio_items WHERE reservation_id = ? ORDER BY posted_date, created_at', [$view['reservation_id']]);
    $nights = hotel_nights($view['arrival'], $view['departure']);
    $held = res_deposits($view['reservation_id']);
    $freeRooms = hr_all("SELECT room_id, room_no, housekeeping_status FROM hotel_rooms WHERE type_id = ? AND is_active = 1 AND housekeeping_status <> 'Out of order' ORDER BY room_no", [$view['type_id']]);
    $freeRooms = array_values(array_filter($freeRooms, static fn ($r) => hotel_room_free($r['room_id'], $view['arrival'], $view['departure'], $view['reservation_id'])));
    $trips = hr_all('SELECT trip_no, depart_at, status FROM fleet_trips WHERE reservation_id = ? ORDER BY depart_at', [$view['reservation_id']]);
    $open = in_array($view['status'], ['Request', 'Confirmed'], true); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Reservations</a></p>
  <div class="hr-split hr-split-form">
    <div>
      <section class="hr-card">
        <div class="hr-card-title"><span><?= hr_e($view['res_no']) ?> <?= hr_badge($view['status']) ?> <?= $view['vip'] ? '<span class="hr-badge hr-badge-purple">VIP</span>' : '' ?></span>
          <small><?= hr_e($view['source']) ?><?= $view['created_by'] ? '' : ' · from the booking page' ?></small></div>
        <dl class="hr-kv">
          <dt>Guest</dt><dd><a class="hr-link" href="<?= hr_e(app_url('/core1/hotel/guests.php?id=' . rawurlencode($view['guest_id']))) ?>"><?= hr_e($view['guest_name']) ?></a> · <?= hr_e(trim(($view['guest_phone'] ?? '') . ' ' . ($view['guest_email'] ?? ''))) ?></dd>
          <dt>Stay</dt><dd><?= hr_date($view['arrival'], 'D, M j') ?> → <?= hr_date($view['departure'], 'D, M j, Y') ?> · <?= $nights ?> night(s) · <?= (int) $view['adults'] ?> adult(s)<?= $view['children'] ? ', ' . (int) $view['children'] . ' child(ren)' : '' ?></dd>
          <dt>Room</dt><dd><?= hr_e($view['type_name']) ?><?= $view['room_no'] ? ' · <strong>Room ' . hr_e($view['room_no']) . '</strong>' : ' · not assigned yet' ?></dd>
          <dt>Rate</dt><dd><?= hr_money($view['rate']) ?> / night · <?= hr_money($view['stay_total']) ?> for the stay (VAT included)</dd>
          <dt>Deposit</dt><dd><?= hr_money($held) ?> received<?= (float) $view['deposit_required'] > 0 ? ' of ' . hr_money($view['deposit_required']) . ' asked' : '' ?></dd>
          <?php if ($view['customer_name']): ?><dt>Bill to</dt><dd><?= hr_e($view['customer_name']) ?> (city ledger)</dd><?php endif; ?>
          <?php if ($view['special_requests']): ?><dt>Requests</dt><dd><?= hr_e($view['special_requests']) ?></dd><?php endif; ?>
          <?php if ($view['cancel_reason']): ?><dt>Reason</dt><dd><?= hr_e($view['cancel_reason']) ?></dd><?php endif; ?>
        </dl>
        <?php if ($view['blacklisted']): ?><div class="hr-alert hr-alert-danger">This guest is on the blacklist. See the guest profile.</div><?php endif; ?>
        <?php if ($trips): ?><div class="hr-section-title" style="margin-top:12px">Transfers (LOG2)</div>
          <?php foreach ($trips as $t): ?><div class="hr-tile"><strong><?= hr_e($t['trip_no']) ?></strong><span><?= hr_datetime($t['depart_at']) ?> · <?= hr_badge($t['status']) ?></span></div><?php endforeach; ?><?php endif; ?>
      </section>
      <section class="hr-card">
        <div class="hr-card-title">Folio <small>Balance <?= hr_money(hotel_folio_balance($view['reservation_id'])) ?></small></div>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Date</th><th>Item</th><th class="hr-num">Amount</th></tr></thead><tbody>
        <?php foreach ($items as $i): ?><tr><td data-label="Date"><?= hr_date($i['posted_date']) ?></td><td data-label="Item"><?= hr_e($i['kind'] . ' · ' . $i['description']) ?></td><td data-label="Amount" class="hr-num"><?= hr_money($i['amount']) ?></td></tr><?php endforeach; ?>
        <?php if (!$items) {
            echo hr_empty(3, 'No charges or payments yet.');
        } ?>
        </tbody></table></div>
        <?php if (in_array($view['status'], ['Confirmed', 'Checked in'], true) && hr_can('frontdesk.manage')): ?><p><a class="ui-button ui-button-secondary" href="<?= hr_e(app_url('/core1/hotel/frontdesk.php?id=' . rawurlencode($view['reservation_id']))) ?>"><?= $view['status'] === 'Confirmed' ? 'Check in at the front desk' : 'Open at the front desk' ?></a></p><?php endif; ?>
      </section>
    </div>
    <aside class="hr-card">
      <?php if ($view['status'] === 'Request'): ?>
        <div class="hr-card-title">Online booking request</div>
        <p class="hr-muted"><?= hotel_available($view['type_id'], $view['arrival'], $view['departure']) ?> <?= hr_e($view['type_name']) ?> room(s) are free for these nights.</p>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="reservation_id" value="<?= hr_e($view['reservation_id']) ?>">
          <label class="hr-field"><span>Reason (needed to decline)</span><input name="note" maxlength="255"></label>
          <div class="hr-actions"><button class="ui-button ui-button-primary" name="action" value="confirm">Confirm</button><button class="ui-button ui-button-secondary" name="action" value="decline">Decline</button></div></form>
      <?php endif; ?>
      <?php if (in_array($view['status'], ['Confirmed', 'Checked in'], true)): ?>
        <div class="hr-card-title" style="margin-top:8px">Room</div>
        <form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="reservation_id" value="<?= hr_e($view['reservation_id']) ?>">
          <select class="hr-input" name="room_id" required aria-label="Room"><?= hr_options_map(array_column(array_map(static fn ($r) => ['id' => $r['room_id'], 'label' => 'Room ' . $r['room_no'] . ' · ' . $r['housekeeping_status']], $freeRooms), 'label', 'id'), $view['room_id'], true, 'Select room…') ?></select>
          <button class="ui-button ui-button-secondary" type="submit">Assign</button></form>
      <?php endif; ?>
      <?php if ($view['status'] === 'Confirmed'): ?>
        <div class="hr-card-title" style="margin-top:16px">Deposit</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="deposit"><input type="hidden" name="reservation_id" value="<?= hr_e($view['reservation_id']) ?>">
          <div class="hr-form-row">
            <label class="hr-field"><span>Amount</span><input type="number" name="amount" min="0.01" step="0.01" value="<?= hr_e(number_format(max(0, (float) $view['deposit_required'] - $held), 2, '.', '')) ?>"></label>
            <label class="hr-field"><span>Method</span><select name="method"><?= hr_options(HOTEL_PAY_METHODS, 'Bank transfer') ?></select></label>
          </div>
          <label class="hr-field"><span>Reference</span><input name="reference" maxlength="64"></label>
          <label class="hr-field"><span>Deposited to</span><select name="cash_account"><?= fin_cash_account_options('1010') ?></select></label>
          <button class="ui-button ui-button-secondary" type="submit">Record deposit</button></form>
      <?php endif; ?>
      <?php if ($open): ?>
        <div class="hr-card-title" style="margin-top:16px">Change the stay</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="modify"><input type="hidden" name="reservation_id" value="<?= hr_e($view['reservation_id']) ?>">
          <div class="hr-form-row">
            <label class="hr-field"><span>Arrival</span><input type="date" name="arrival" min="<?= $today ?>" value="<?= hr_e($view['arrival']) ?>"></label>
            <label class="hr-field"><span>Departure</span><input type="date" name="departure" value="<?= hr_e($view['departure']) ?>"></label>
          </div>
          <div class="hr-form-row">
            <label class="hr-field"><span>Adults</span><input type="number" name="adults" min="1" max="12" value="<?= (int) $view['adults'] ?>"></label>
            <label class="hr-field"><span>Agreed rate (blank: price list)</span><input type="number" name="rate" min="0" step="0.01"></label>
          </div>
          <button class="ui-button ui-button-secondary" type="submit">Save changes</button></form>
        <div class="hr-card-title" style="margin-top:16px">Cancel</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="reservation_id" value="<?= hr_e($view['reservation_id']) ?>">
          <label class="hr-field"><span>Reason</span><input name="note" maxlength="255"></label>
          <?php if ($held > 0): ?><label class="hr-field"><span>Deposit of <?= hr_money($held) ?></span><select name="deposit"><?= hr_options_map(['refund' => 'Refund it', 'keep' => 'Keep it as a cancellation fee'], 'keep') ?></select></label>
            <label class="hr-field"><span>Refund from</span><select name="cash_account"><?= fin_cash_account_options('1010') ?></select></label><?php endif; ?>
          <div class="hr-actions"><button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel <?= hr_e($view['res_no']) ?>?" data-ui-confirm-accept="Cancel reservation">Cancel reservation</button>
            <?php if ($view['status'] === 'Confirmed' && $view['arrival'] <= $today): ?><button class="ui-action" name="action" value="no_show">No-show</button><?php endif; ?></div></form>
      <?php endif; ?>
      <?php if (in_array($view['status'], ['Confirmed', 'Checked in'], true) && hr_can('trip.request')): ?>
        <p style="margin-top:16px"><a class="hr-link" href="<?= hr_e(app_url('/log2/fleet/trips.php?new=1&reservation=' . rawurlencode($view['reservation_id']))) ?>">Request an airport or city transfer (LOG2)</a></p>
      <?php endif; ?>
    </aside>
  </div>

<?php else: ?>
  <div class="<?= $tab === 'new' ? '' : 'hr-split hr-split-form' ?>">
    <section class="hr-card">
      <div class="hr-card-title"><?= $tab === 'new' ? 'New reservation' : 'Reservations' ?></div>
      <?php if ($tab === 'new'): ?>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
          <div class="hr-form-row">
            <label class="hr-field"><span>First name</span><input name="first_name" required maxlength="80"></label>
            <label class="hr-field"><span>Last name</span><input name="last_name" required maxlength="80"></label>
          </div>
          <div class="hr-form-row">
            <label class="hr-field"><span>Phone</span><input name="phone" maxlength="40"></label>
            <label class="hr-field"><span>Email</span><input type="email" name="email" maxlength="128"></label>
          </div>
          <label class="hr-field"><span>Room type</span><select name="type_id" required><?= hotel_type_options() ?></select></label>
          <div class="hr-form-row">
            <label class="hr-field"><span>Arrival</span><input type="date" name="arrival" required min="<?= $today ?>" value="<?= $today ?>"></label>
            <label class="hr-field"><span>Departure</span><input type="date" name="departure" required min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= date('Y-m-d', strtotime('+1 day')) ?>"></label>
          </div>
          <div class="hr-form-row">
            <label class="hr-field"><span>Adults</span><input type="number" name="adults" min="1" max="12" value="2"></label>
            <label class="hr-field"><span>Children</span><input type="number" name="children" min="0" max="10" value="0"></label>
          </div>
          <div class="hr-form-row">
            <label class="hr-field"><span>Source</span><select name="source"><?= hr_options(HOTEL_SOURCES, 'Phone') ?></select></label>
            <label class="hr-field"><span>Agreed rate (blank: price list)</span><input type="number" name="rate" min="0" step="0.01"></label>
          </div>
          <label class="hr-field"><span>Bill to company or agency (optional)</span><select name="customer_id"><?= hr_options_map($customers, null, true, 'The guest pays') ?></select></label>
          <label class="hr-field"><span>Special requests</span><input name="special_requests" maxlength="500" placeholder="Early check-in, extra bed, airport pickup…"></label>
          <p class="hr-muted" style="margin:0">A deposit of <?= (int) erp_setting('hotel_deposit_nights', '1') ?> night(s) is asked to hold the room. The public booking page is at <a class="hr-link" href="<?= hr_e(app_url('/booking/index.php')) ?>" target="_blank" rel="noopener">/booking/</a>.</p>
          <button class="ui-button ui-button-primary" type="submit">Book and confirm</button>
        </form>
      <?php elseif ($tab === 'availability'):
          $from = hr_date_in('from') ?: $today;
          $days = 14; ?>
        <form method="get" class="hr-filters" style="margin-bottom:12px"><input type="hidden" name="tab" value="availability"><label class="hr-muted">From <input class="hr-input" type="date" name="from" value="<?= hr_e($from) ?>" onchange="this.form.submit()"></label></form>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Room type</th><?php for ($i = 0; $i < $days; $i++): ?><th class="hr-num"><?= date('D j', strtotime("$from +$i day")) ?></th><?php endfor; ?></tr></thead><tbody>
        <?php foreach ($types as $t): ?>
          <tr><td data-label="Room type"><strong><?= hr_e($t['code']) ?></strong> <small class="hr-muted"><?= hr_e($t['name']) ?></small></td>
          <?php for ($i = 0; $i < $days; $i++): $d = date('Y-m-d', strtotime("$from +$i day"));
              $free = hotel_available($t['type_id'], $d, date('Y-m-d', strtotime("$d +1 day"))); ?>
            <td data-label="<?= hr_e($d) ?>" class="hr-num" style="<?= $free === 0 ? 'color:var(--danger, #b42318);font-weight:600' : '' ?>"><?= $free ?></td>
          <?php endfor; ?></tr>
        <?php endforeach; ?>
        <?php if (!$types) {
            echo hr_empty($days + 1, 'No room types yet.');
        } ?>
        </tbody></table></div>
        <p class="hr-muted">Rooms still free each night, after confirmed and in-house reservations and rooms that are out of order.</p>
      <?php else:
          $q = mb_substr(hr_get('q'), 0, 80);
          [$where, $params] = match ($tab) {
              'requests' => ["r.status = 'Request'", []],
              'all' => ['1 = 1', []],
              default => ["r.status = 'Confirmed' AND r.arrival BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 14 DAY)", []],
          };
          if ($q !== '') {
              $where .= " AND (r.res_no LIKE ? OR g.first_name LIKE ? OR g.last_name LIKE ? OR g.email LIKE ?)";
              array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
          }
          $list = hr_all("SELECT r.*, CONCAT(g.first_name, ' ', g.last_name) AS guest_name, g.vip, t.code, rm.room_no FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id
                            JOIN hotel_room_types t ON t.type_id = r.type_id LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id WHERE $where ORDER BY " . ($tab === 'all' ? 'r.created_at DESC' : 'r.arrival, r.created_at') . '', $params); ?>
        <form method="get" class="hr-filters" style="margin-bottom:12px"><input type="hidden" name="tab" value="<?= hr_e($tab) ?>"><input class="hr-input" type="search" name="q" value="<?= hr_e($q) ?>" placeholder="Reference, guest name or email" aria-label="Search reservations"></form>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Reservation</th><th>Guest</th><th>Stay</th><th>Room</th><th class="hr-num">Total</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($list as $r): ?>
          <tr><td data-label="Reservation"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $r['reservation_id']])) ?>"><strong><?= hr_e($r['res_no']) ?></strong></a><br><small class="hr-muted"><?= hr_e($r['source']) ?></small></td>
            <td data-label="Guest"><?= hr_e($r['guest_name']) ?> <?= $r['vip'] ? '<span class="hr-badge hr-badge-purple">VIP</span>' : '' ?></td>
            <td data-label="Stay"><?= hr_date($r['arrival'], 'M j') ?> → <?= hr_date($r['departure'], 'M j') ?><br><small class="hr-muted"><?= hotel_nights($r['arrival'], $r['departure']) ?> night(s)</small></td>
            <td data-label="Room"><?= hr_e($r['code']) ?><?= $r['room_no'] ? ' · ' . hr_e($r['room_no']) : '' ?></td>
            <td data-label="Total" class="hr-num"><?= hr_money($r['stay_total']) ?></td><td data-label="Status"><?= hr_badge($r['status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$list) {
            echo hr_empty(6, $tab === 'requests' ? 'No online requests waiting.' : 'No reservations here.');
        } ?>
        </tbody></table></div>
      <?php endif; ?>
    </section>
  </div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
