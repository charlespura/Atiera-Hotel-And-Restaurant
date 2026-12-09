<?php
/**
 * core1/hotel/frontdesk.php, drawn by app/Http/Controllers/Core1/Hotel/FrontdeskController.php.
 *
 * Values from the controller: $customers, $tab, $tabs, $today, $view.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Front Desk | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Front Desk | ' . $tabs[$tab][0], 'core1_frontdesk'); ?>

<?php if ($view): $items = hr_all('SELECT f.*, ru.username AS requester_name, au.username AS approver_name FROM hotel_folio_items f
                                    LEFT JOIN users ru ON ru.user_id = f.requested_by LEFT JOIN users au ON au.user_id = f.approved_by
                                    WHERE f.reservation_id = ? ORDER BY f.posted_date, f.created_at', [$view['reservation_id']]);
    $balance = hotel_folio_balance($view['reservation_id']);
    $rooms = hr_all("SELECT room_id, room_no, housekeeping_status FROM hotel_rooms WHERE type_id = ? AND is_active = 1 AND housekeeping_status IN ('Clean', 'Inspected') ORDER BY room_no", [$view['type_id']]);
    $rooms = array_values(array_filter($rooms, static fn ($r) => hotel_room_free($r['room_id'], $today, $view['departure'], $view['reservation_id'])
        && !hr_val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in'", [$r['room_id']]))); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Front desk</a> · <a class="hr-link" href="<?= hr_e(app_url('/core1/hotel/reservations.php?id=' . rawurlencode($view['reservation_id']))) ?>">Reservation</a></p>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($view['guest_name']) ?> · <?= $view['room_no'] ? 'Room ' . hr_e($view['room_no']) : hr_e($view['type_name']) ?> <?= hr_badge($view['status']) ?></span>
        <small><?= hr_e($view['res_no']) ?> · <?= hr_date($view['arrival'], 'M j') ?> → <?= hr_date($view['departure'], 'M j') ?> · <?= hr_money($view['rate']) ?>/night</small></div>
      <?php if ($view['special_requests']): ?><div class="hr-alert hr-alert-info">Requests: <?= hr_e($view['special_requests']) ?></div><?php endif; ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Date</th><th>Item</th><th>Method</th><th class="hr-num">Charges</th><th class="hr-num">Payments</th></tr></thead><tbody>
      <?php foreach ($items as $i): ?>
        <tr><td data-label="Date"><?= hr_date($i['posted_date'], 'M j') ?></td><td data-label="Item"><?= hr_e($i['description']) ?><br><small class="hr-muted"><?= hr_e($i['kind']) ?><?= $i['requested_by'] ? ' · requested by ' . hr_e($i['requester_name'] ?? '—') . ($i['approved_by'] ? ' · approved by ' . hr_e($i['approver_name'] ?? '—') : ' · within limit') : '' ?></small></td>
          <td data-label="Method"><?= hr_e(trim(($i['method'] ?? '') . ' ' . ($i['reference_no'] ?? ''))) ?></td>
          <td data-label="Charges" class="hr-num"><?= (float) $i['amount'] > 0 ? hr_money($i['amount']) : '' ?></td><td data-label="Payments" class="hr-num"><?= (float) $i['amount'] < 0 ? hr_money(-$i['amount']) : '' ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$items) {
          echo hr_empty(5, 'No charges yet. Room nights are posted by the night audit and at check-out.');
      } ?>
      </tbody><tfoot><tr><th colspan="3">Balance (VAT included)</th><th colspan="2" class="hr-num"><?= hr_money($balance) ?></th></tr></tfoot></table></div>
      <?php if ($view['status'] === 'Checked out' && $view['feedback_token']): ?><p class="hr-muted">Feedback link for the guest: <?= hr_e(hr_absolute_url('/booking/feedback.php?t=' . $view['feedback_token'])) ?></p><?php endif; ?>
    </section>
    <aside class="hr-card">
      <?php if ($view['status'] === 'Confirmed'): ?>
        <div class="hr-card-title">Check in</div>
        <?php if ($view['arrival'] > $today): ?><p class="hr-muted">Arrives on <?= hr_date($view['arrival']) ?>.</p><?php else: ?>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="checkin"><input type="hidden" name="reservation_id" value="<?= hr_e($view['reservation_id']) ?>">
          <label class="hr-field"><span>Room (clean and free)</span><select name="room_id" required><?= hr_options_map(array_column(array_map(static fn ($r) => ['id' => $r['room_id'], 'label' => 'Room ' . $r['room_no'] . ' · ' . $r['housekeeping_status']], $rooms), 'label', 'id'), $view['room_id'], true, 'Select room…') ?></select></label>
          <div class="hr-form-row">
            <label class="hr-field"><span>ID type</span><select name="id_type"><?= hr_options(['Passport', "Driver's license", 'UMID', 'PhilSys ID', 'Other'], null, true, '—') ?></select></label>
            <label class="hr-field"><span>ID number (stored encrypted)</span><input name="id_number" maxlength="60" autocomplete="off"></label>
          </div>
          <div class="hr-form-row">
            <label class="hr-field"><span>Nationality</span><input name="nationality" maxlength="60"></label>
            <label class="hr-field"><span>Address</span><input name="address" maxlength="255"></label>
          </div>
          <?php if (!$rooms): ?><p class="hr-muted">No clean <?= hr_e($view['type_name']) ?> room is free. Ask housekeeping to finish one.</p><?php endif; ?>
          <button class="ui-button ui-button-primary" type="submit">Check in</button></form>
        <?php endif; ?>
      <?php elseif ($view['status'] === 'Checked in'): ?>
        <div class="hr-card-title">Post a charge</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="reservation_id" value="<?= hr_e($view['reservation_id']) ?>">
          <div class="hr-form-row">
            <label class="hr-field"><span>Kind</span><select name="kind"><?= hr_options(array_keys(HOTEL_CHARGE_KINDS), 'Other') ?></select></label>
            <label class="hr-field"><span>Amount (VAT incl.)</span><input type="number" name="amount" min="0.01" step="0.01"></label>
          </div>
          <label class="hr-field"><span>Description / discount reason</span><input name="description" maxlength="200" placeholder="Late check-out, laundry, minibar…"></label>
          <div class="hr-actions"><button class="ui-button ui-button-secondary" name="action" value="charge">Post charge</button><button class="ui-button ui-button-secondary" name="action" value="discount" data-manager-override="frontdesk.supervise" data-manager-override-threshold="hotel-discount" data-manager-override-limit="<?= hr_e((string) erp_amount_setting('hotel_discount_manager_amount', 1000)) ?>" data-manager-override-percent="<?= hr_e((string) erp_amount_setting('hotel_discount_manager_percent', 10)) ?>" data-manager-override-balance="<?= hr_e((string) $balance) ?>">Give discount</button></div></form>
      <?php endif; ?>
      <?php if (in_array($view['status'], ['Checked in', 'Checked out'], true) && $balance > 0): ?>
        <div class="hr-card-title" style="margin-top:16px">Payment</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="payment"><input type="hidden" name="reservation_id" value="<?= hr_e($view['reservation_id']) ?>">
          <div class="hr-form-row">
            <label class="hr-field"><span>Amount</span><input type="number" name="amount" min="0.01" step="0.01" value="<?= hr_e(number_format($balance, 2, '.', '')) ?>"></label>
            <label class="hr-field"><span>Method</span><select name="method"><?= hr_options(HOTEL_PAY_METHODS, 'Card') ?></select></label>
          </div>
          <label class="hr-field"><span>Reference</span><input name="reference" maxlength="64"></label>
          <label class="hr-field"><span>Into</span><select name="cash_account"><?= fin_cash_account_options('1000') ?></select></label>
          <button class="ui-button ui-button-secondary" type="submit">Record payment</button></form>
        <?php if ($view['status'] === 'Checked in'): ?>
        <div class="hr-card-title" style="margin-top:16px">Bill to company (city ledger)</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="city_ledger"><input type="hidden" name="reservation_id" value="<?= hr_e($view['reservation_id']) ?>">
          <label class="hr-field"><span>Company or agency</span><select name="customer_id"><?= hr_options_map($customers, $view['customer_id'], true, 'Select…') ?></select></label>
          <button class="ui-button ui-button-secondary" type="submit" data-ui-confirm="Move <?= hr_e(hr_money($balance)) ?> to the city ledger?" data-ui-confirm-accept="Move balance">Move <?= hr_money($balance) ?> to their account</button></form>
        <?php endif; ?>
      <?php elseif ($balance < 0): ?>
        <form method="post" class="hr-form" style="margin-top:16px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="refund_balance"><input type="hidden" name="reservation_id" value="<?= hr_e($view['reservation_id']) ?>">
          <label class="hr-field"><span>Refund <?= hr_money(-$balance) ?> from</span><select name="cash_account"><?= fin_cash_account_options('1000') ?></select></label>
          <button class="ui-button ui-button-secondary" type="submit" data-manager-override="frontdesk.supervise">Refund overpayment</button></form>
      <?php endif; ?>
      <?php if ($view['status'] === 'Checked in'): ?>
        <form method="post" style="margin-top:16px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="checkout"><input type="hidden" name="reservation_id" value="<?= hr_e($view['reservation_id']) ?>">
          <button class="ui-button ui-button-primary" type="submit" data-ui-confirm="Check out <?= hr_e($view['guest_name']) ?>?" data-ui-confirm-message="Any room nights not charged yet are posted first. The balance must be zero." data-ui-confirm-accept="Check out" data-ui-confirm-tone="primary">Check out</button></form>
        <p style="margin-top:12px"><a class="hr-link" href="<?= hr_e(app_url('/log2/fleet/trips.php?new=1&reservation=' . rawurlencode($view['reservation_id']))) ?>">Request airport transfer (LOG2)</a> · <a class="hr-link" href="<?= hr_e(app_url('/log1/logistics/assets.php?tab=maintenance')) ?>">Report a room problem (LOG1)</a></p>
      <?php endif; ?>
    </aside>
  </div>

<?php else: ?>
  <section class="hr-card">
    <div class="hr-card-title">Front desk <small><?= hr_date($today, 'l, M j, Y') ?> · check-in <?= hr_e(erp_setting('hotel_checkin_time', '14:00')) ?> · check-out <?= hr_e(erp_setting('hotel_checkout_time', '12:00')) ?></small></div>
    <?php if ($tab === 'reports'):
        $reportDay = hr_date_in('day') ?: $today;
        $actions = hotel_manager_action_report($reportDay);
        $byClerk = [];
        foreach ($actions as $event) {
            $clerk = (string) ($event['requested_by'] ?? 'Unknown');
            $byClerk[$clerk] ??= ['count' => 0, 'amount' => 0.0];
            $byClerk[$clerk]['count']++;
            $byClerk[$clerk]['amount'] += (float) $event['amount'];
        }
        ksort($byClerk); ?>
      <div class="hr-card-title"><span>Voids, discounts and refunds</span><form method="get" class="hr-inline-form"><input type="hidden" name="tab" value="reports"><input class="hr-input" type="date" name="day" value="<?= hr_e($reportDay) ?>" onchange="this.form.submit()" aria-label="Day"></form></div>
      <div class="hr-grid hr-grid-3" style="margin-bottom:16px">
      <?php foreach ($byClerk as $clerk => $totals): ?><?= erp_stat($clerk, (string) $totals['count'] . ' actions', hr_money($totals['amount']) . ' total') ?><?php endforeach; ?>
      <?php if (!$byClerk): ?><p class="hr-muted">No discounts or refunds for this date.</p><?php endif; ?>
      </div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Time</th><th>Action</th><th>Reservation</th><th>Reason</th><th>Requested by</th><th>Approved by</th><th class="hr-num">Amount</th></tr></thead><tbody>
      <?php foreach ($actions as $event): ?><tr><td data-label="Time"><?= hr_datetime($event['event_at']) ?></td><td data-label="Action"><?= hr_e($event['action']) ?></td><td data-label="Reservation"><?= hr_e($event['reference']) ?></td><td data-label="Reason"><?= hr_e($event['reason']) ?></td><td data-label="Requested by"><?= hr_e($event['requested_by'] ?? '—') ?></td><td data-label="Approved by"><?= hr_e($event['approved_by'] ?? 'Within limit') ?></td><td data-label="Amount" class="hr-num"><?= hr_money($event['amount']) ?></td></tr><?php endforeach; ?>
      <?php if (!$actions) {
          echo hr_empty(7, 'No discounts or refunds for this date.');
      } ?></tbody></table></div>
    <?php elseif ($tab === 'audit'):
        $inhouse = hr_all("SELECT r.*, rm.room_no, (SELECT COUNT(*) FROM hotel_folio_items f WHERE f.reservation_id = r.reservation_id AND f.source = 'Room night' AND f.source_id = CURDATE()) AS charged
                             FROM hotel_reservations r LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id WHERE r.status = 'Checked in' ORDER BY rm.room_no");
        $noShows = hr_all("SELECT r.reservation_id, r.res_no, CONCAT(g.first_name, ' ', g.last_name) AS guest_name, r.arrival FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id
                             WHERE r.status = 'Confirmed' AND r.arrival < CURDATE() ORDER BY r.arrival"); ?>
      <p class="hr-muted">Run the night audit once each night, before midnight or the next morning. It posts one room charge per in-house guest for that night (never twice) and plans the next day's stay-over cleaning.</p>
      <form method="post" class="hr-inline-form" style="margin-bottom:16px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="night_audit"><input type="hidden" name="tab" value="audit">
        <label class="hr-muted">Night of <input class="hr-input" type="date" name="date" max="<?= $today ?>" value="<?= $today ?>"></label>
        <button class="ui-button ui-button-primary" type="submit">Run night audit</button></form>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Room</th><th>Guest stay</th><th class="hr-num">Rate</th><th>Tonight</th></tr></thead><tbody>
      <?php foreach ($inhouse as $r): ?><tr><td data-label="Room"><?= hr_e($r['room_no']) ?></td><td data-label="Stay"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $r['reservation_id']])) ?>"><?= hr_e($r['res_no']) ?></a> · until <?= hr_date($r['departure'], 'M j') ?></td>
        <td data-label="Rate" class="hr-num"><?= hr_money($r['rate']) ?></td><td data-label="Tonight"><?= $r['charged'] ? hr_badge('Posted') : hr_badge('Pending') ?></td></tr><?php endforeach; ?>
      <?php if (!$inhouse) {
          echo hr_empty(4, 'Nobody in house.');
      } ?>
      </tbody></table></div>
      <?php if ($noShows): ?><div class="hr-section-title" style="margin-top:16px">Did not arrive</div>
        <?php foreach ($noShows as $n): ?><div class="hr-tile"><strong><?= hr_e($n['res_no'] . ' · ' . $n['guest_name']) ?></strong><span>Expected <?= hr_date($n['arrival']) ?> · <a class="hr-link" href="<?= hr_e(app_url('/core1/hotel/reservations.php?id=' . rawurlencode($n['reservation_id']))) ?>">mark no-show or cancel</a></span></div><?php endforeach; ?>
      <?php endif; ?>
    <?php else:
        $sql = match ($tab) {
            'inhouse' => "r.status = 'Checked in'",
            'departures' => "r.status = 'Checked in' AND r.departure <= CURDATE()",
            default => "r.status = 'Confirmed' AND r.arrival <= CURDATE()",
        };
        $list = hr_all("SELECT r.*, CONCAT(g.first_name, ' ', g.last_name) AS guest_name, g.vip, t.code, rm.room_no, rm.housekeeping_status,
                               (SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items f WHERE f.reservation_id = r.reservation_id) AS balance
                          FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id JOIN hotel_room_types t ON t.type_id = r.type_id
                          LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id WHERE $sql ORDER BY rm.room_no, r.arrival"); ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Guest</th><th>Stay</th><th>Room</th><th class="hr-num">Balance</th><th></th></tr></thead><tbody>
      <?php foreach ($list as $r): ?>
        <tr><td data-label="Guest"><strong><?= hr_e($r['guest_name']) ?></strong> <?= $r['vip'] ? '<span class="hr-badge hr-badge-purple">VIP</span>' : '' ?><br><small class="hr-muted"><?= hr_e($r['res_no']) ?></small></td>
          <td data-label="Stay"><?= hr_date($r['arrival'], 'M j') ?> → <?= hr_date($r['departure'], 'M j') ?> <?= $tab === 'arrivals' && $r['arrival'] < $today ? hr_badge('Overdue') : '' ?></td>
          <td data-label="Room"><?= hr_e($r['code']) ?><?= $r['room_no'] ? ' · ' . hr_e($r['room_no']) . ($tab === 'arrivals' ? ' ' . hr_badge($r['housekeeping_status']) : '') : ' · <span class="hr-muted">not assigned</span>' ?></td>
          <td data-label="Balance" class="hr-num"><?= hr_money($r['balance']) ?></td>
          <td data-label=""><a class="ui-action ui-action-edit" href="<?= hr_e(hr_self(['id' => $r['reservation_id']])) ?>"><?= $tab === 'arrivals' ? 'Check in' : ($tab === 'departures' ? 'Check out' : 'Folio') ?></a></td></tr>
      <?php endforeach; ?>
      <?php if (!$list) {
          echo hr_empty(5, 'Nobody here right now.');
      } ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
