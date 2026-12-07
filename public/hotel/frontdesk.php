<?php
/**
 * CORE1 Front desk: arrivals, in-house guests and departures, the guest folio, and the night audit.
 *   frontdesk.manage
 * Check-in needs a clean (or inspected) room that is free; deposits are applied to the stay. Each folio
 * line posts to FIN (see app/Support/core1.php). Check-out posts any room nights not charged yet, needs a
 * zero balance (paid, or moved to the company's city-ledger account as a FIN invoice), sends the room to
 * housekeeping and gives the guest a feedback link. The night audit posts tonight's room charges for every
 * in-house guest and plans tomorrow's stay-over cleaning.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/core1.php';
require_once APP_ROOT . '/app/Support/manager_approval.php';
hr_require('frontdesk.manage');

$me = hr_me();
$today = date('Y-m-d');

function hotel_manager_action_report(string $day): array
{
    return hr_all("SELECT f.created_at AS event_at, f.kind AS action, r.res_no AS reference, f.description AS reason,
                          ABS(f.amount) AS amount, COALESCE(CONCAT(rp.first_name, ' ', rp.last_name), ru.username) AS requested_by,
                          COALESCE(CONCAT(ap.first_name, ' ', ap.last_name), au.username) AS approved_by
                     FROM hotel_folio_items f JOIN hotel_reservations r ON r.reservation_id = f.reservation_id
                     LEFT JOIN users ru ON ru.user_id = f.requested_by LEFT JOIN users au ON au.user_id = f.approved_by
                     LEFT JOIN employees rp ON rp.user_id = ru.user_id LEFT JOIN employees ap ON ap.user_id = au.user_id
                    WHERE f.kind IN ('Discount','Refund') AND f.requested_by IS NOT NULL AND DATE(f.created_at) = ?
                    ORDER BY f.created_at DESC", [$day]);
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'arrivals'];
    try {
        if ($action === 'night_audit') {
            $date = hr_date_in('date') ?: $today;
            if ($date > $today) {
                throw new RuntimeException('The night audit cannot run for a future date.');
            }
            $result = erp_tx(static function () use ($date) {
                $nights = 0;
                $value = 0.0;
                foreach (hr_all("SELECT reservation_id FROM hotel_reservations WHERE status = 'Checked in' AND arrival <= ?", [$date]) as $row) {
                    $res = hotel_reservation($row['reservation_id']);
                    $before = (int) hr_val("SELECT COUNT(*) FROM hotel_folio_items WHERE reservation_id = ? AND source = 'Room night'", [$res['reservation_id']]);
                    $nights += hotel_post_room_nights($res, date('Y-m-d', strtotime("$date +1 day")));
                    $value += (float) $res['rate'] * ((int) hr_val("SELECT COUNT(*) FROM hotel_folio_items WHERE reservation_id = ? AND source = 'Room night'", [$res['reservation_id']]) - $before);
                    if ($res['room_id'] && $res['departure'] > date('Y-m-d', strtotime("$date +1 day"))) {
                        hotel_hk_task($res['room_id'], date('Y-m-d', strtotime("$date +1 day")), 'Stayover clean');
                    }
                }
                return [$nights, $value];
            });
            hr_audit('core1.night_audit', ['date' => $date, 'nights' => $result[0], 'value' => $result[1]]);
            hr_flash('success', 'Night audit for ' . hr_date($date) . ': ' . $result[0] . ' room night(s) posted (' . hr_money($result[1]) . '). Tomorrow\'s stay-over cleaning is planned.');
            $back = ['tab' => 'audit'];
        } else {
            $res = hotel_reservation(hr_in('reservation_id'));
            if (!$res) {
                throw new RuntimeException('Reservation not found.');
            }
            $back = ['id' => $res['reservation_id']];
            switch ($action) {
                case 'checkin':
                    if ($res['status'] !== 'Confirmed' || $res['arrival'] > $today) {
                        throw new RuntimeException('Only a confirmed reservation arriving today (or late) can check in.');
                    }
                    if ($res['blacklisted']) {
                        throw new RuntimeException('This guest is on the blacklist. A manager must clear the guest profile first.');
                    }
                    $roomId = hr_in('room_id') ?: $res['room_id'];
                    $room = $roomId ? hr_one('SELECT * FROM hotel_rooms WHERE room_id = ? AND type_id = ? AND is_active = 1', [$roomId, $res['type_id']]) : null;
                    if (!$room) {
                        throw new RuntimeException('Assign a ' . $res['type_name'] . ' room first.');
                    }
                    if (!in_array($room['housekeeping_status'], ['Clean', 'Inspected'], true)) {
                        throw new RuntimeException('Room ' . $room['room_no'] . ' is ' . strtolower($room['housekeeping_status']) . '. Choose a clean room or ask housekeeping.');
                    }
                    erp_tx(static function () use ($res, $room, $today) {
                        hotel_lock_room($room['room_id']); // first statement: see the overbooking guard in core1.php
                        $now = hotel_reservation_locked($res['reservation_id']);
                        if ($now['status'] !== 'Confirmed') {
                            throw new RuntimeException('This reservation was just checked in, cancelled or changed. Open it again.');
                        }
                        if (!hotel_room_free($room['room_id'], $today, $now['departure'], $now['reservation_id'])
                            || hr_val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in' AND reservation_id <> ?", [$room['room_id'], $now['reservation_id']])) {
                            throw new RuntimeException('Room ' . $room['room_no'] . ' is occupied or booked for part of this stay.');
                        }
                        hr_exec("UPDATE hotel_reservations SET status = 'Checked in', room_id = ?, checked_in_at = NOW() WHERE reservation_id = ?", [$room['room_id'], $res['reservation_id']]);
                        if (hr_in('id_type') !== '' && hr_in('id_number') !== '') {
                            hr_exec(
                                'UPDATE hotel_guests SET id_type = ?, id_number = ?, nationality = COALESCE(NULLIF(?, \'\'), nationality), address = COALESCE(NULLIF(?, \'\'), address) WHERE guest_id = ?',
                                [mb_substr(hr_in('id_type'), 0, 40), hr_encrypt(mb_substr(hr_in('id_number'), 0, 60)), mb_substr(hr_in('nationality'), 0, 60), mb_substr(hr_in('address'), 0, 255), $res['guest_id']]
                            );
                        }
                        hotel_apply_deposits($res);
                    });
                    hr_audit('core1.checkin', ['res_no' => $res['res_no'], 'room' => $room['room_no']]);
                    hr_flash('success', $res['guest_name'] . ' checked in to room ' . $room['room_no'] . '.');
                    break;

                case 'charge':
                case 'discount':
                    if ($res['status'] !== 'Checked in') {
                        throw new RuntimeException('Charges are posted while the guest is in house.');
                    }
                    $amount = fin_round(erp_number(hr_in('amount')));
                    $description = mb_substr(hr_in('description'), 0, 200);
                    if ($amount <= 0 || $description === '') {
                        throw new RuntimeException('Enter the amount (VAT included) and a description.');
                    }
                    if ($action === 'discount') {
                        if ($amount > hotel_folio_balance($res['reservation_id'])) {
                            throw new RuntimeException('The discount is more than the balance.');
                        }
                        $balance = hotel_folio_balance($res['reservation_id']);
                        $managerAmount = erp_amount_setting('hotel_discount_manager_amount', 1000);
                        $managerPercent = erp_amount_setting('hotel_discount_manager_percent', 10);
                        $manager = ($amount > $managerAmount || ($balance > 0 && $amount > $balance * $managerPercent / 100))
                            ? hr_manager_override_require('frontdesk.supervise') : null;
                        hotel_folio_post(
                            $res,
                            'Discount',
                            'Discount: ' . $description,
                            -$amount,
                            ['requested_by' => $me['user_id'], 'approved_by' => $manager['user_id'] ?? null]
                        );
                        hr_audit('core1.folio.discount', ['res_no' => $res['res_no'], 'amount' => $amount, 'reason' => $description, 'approved_by' => $manager['username'] ?? null]);
                    } else {
                        $kind = isset(HOTEL_CHARGE_KINDS[hr_in('kind')]) ? hr_in('kind') : 'Other';
                        hotel_folio_post($res, $kind, $description, $amount);
                    }
                    hr_flash('success', ($action === 'discount' ? 'Discount of ' : 'Charge of ') . hr_money($amount) . ' posted.');
                    break;

                case 'payment':
                    $amount = fin_round(erp_number(hr_in('amount')));
                    $method = in_array(hr_in('method'), HOTEL_PAY_METHODS, true) ? hr_in('method') : 'Cash';
                    if (!in_array($res['status'], ['Checked in', 'Checked out'], true) || $amount <= 0) {
                        throw new RuntimeException('Enter the amount received.');
                    }
                    if ($method !== 'Cash' && hr_in('reference') === '') {
                        throw new RuntimeException('Enter the card approval or transfer reference.');
                    }
                    hotel_folio_post($res, 'Payment', 'Payment · ' . $method, -$amount, ['method' => $method, 'reference' => hr_in('reference'), 'cash_account' => hr_in('cash_account') ?: ($method === 'Cash' ? '1000' : '1010')]);
                    hr_flash('success', 'Payment of ' . hr_money($amount) . ' recorded. Official receipt: issue from FIN if the guest asks.');
                    break;

                case 'city_ledger':
                    $customer = hr_one('SELECT * FROM fin_customers WHERE customer_id = ? AND is_active = 1', [hr_in('customer_id') ?: (string) $res['customer_id']]);
                    $balance = hotel_folio_balance($res['reservation_id']);
                    if ($res['status'] !== 'Checked in' || !$customer || $balance <= 0) {
                        throw new RuntimeException('Choose the company or agency, and make sure there is a balance to move.');
                    }
                    $invoiceNo = erp_tx(static function () use ($res, $customer, $balance, $me) {
                        $invoiceId = hr_uuid();
                        $invoiceNo = erp_next_no('SI');
                        // Revenue and VAT were posted with each folio charge; the invoice only moves the balance to the company.
                        hr_exec(
                            "INSERT INTO fin_invoices (invoice_id, invoice_no, customer_id, invoice_date, due_date, description, source, source_id, net_amount, vat_amount, total, created_by)
                                 VALUES (?, ?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL ? DAY), ?, 'Core 1 folio', ?, ?, 0, ?, ?)",
                            [$invoiceId, $invoiceNo, $customer['customer_id'], (int) $customer['terms_days'], 'Stay ' . $res['res_no'] . ' · ' . $res['guest_name'], $res['reservation_id'], $balance, $balance, $me['user_id']]
                        );
                        hr_exec(
                            'INSERT INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES (?, ?, ?, ?, ?, ?)',
                            [hr_uuid(), $invoiceId, 'Guest folio ' . $res['res_no'] . ' (room and charges, VAT included)', '1100', hotel_department(), $balance]
                        );
                        hotel_folio_post(
                            $res,
                            'City ledger',
                            'Moved to ' . $customer['name'] . ' (' . $invoiceNo . ')',
                            -$balance,
                            ['source' => 'fin_invoices', 'source_id' => $invoiceId, 'customer_name' => $customer['name']]
                        );
                        return $invoiceNo;
                    });
                    hr_audit('core1.folio.city_ledger', ['res_no' => $res['res_no'], 'invoice_no' => $invoiceNo, 'amount' => $balance]);
                    hr_flash('success', hr_money($balance) . ' moved to ' . $customer['name'] . " as FIN invoice $invoiceNo.");
                    break;

                case 'checkout':
                    if ($res['status'] !== 'Checked in') {
                        throw new RuntimeException('This guest is not in house.');
                    }
                    $until = max(min($today, $res['departure']), date('Y-m-d', strtotime($res['arrival'] . ' +1 day')));
                    $until = $today < $res['departure'] ? $until : $res['departure'];
                    $posted = erp_tx(static fn () => hotel_post_room_nights($res, $until));
                    $balance = hotel_folio_balance($res['reservation_id']);
                    if (abs($balance) >= 0.01) {
                        hr_flash($posted ? 'info' : 'warning', ($posted ? "$posted room night(s) were posted. " : '') . 'Balance ' . hr_money($balance) . ': record the payment'
                            . ($balance < 0 ? ' refund' : '') . ' or move it to the city ledger, then check out.');
                        break;
                    }
                    $token = bin2hex(random_bytes(16));
                    erp_tx(static function () use ($res, $until, $token) {
                        hr_exec(
                            "UPDATE hotel_reservations SET status = 'Checked out', checked_out_at = NOW(), departure = ?, feedback_token = ? WHERE reservation_id = ?",
                            [$until > $res['departure'] ? $res['departure'] : $until, $token, $res['reservation_id']]
                        );
                        hr_exec("UPDATE hotel_rooms SET housekeeping_status = 'Dirty' WHERE room_id = ? AND housekeeping_status <> 'Out of order'", [$res['room_id']]);
                        hotel_hk_task($res['room_id'], date('Y-m-d'), hr_configurable_type_system_name('housekeeping_task', 'checkout') ?? 'Checkout clean');
                    });
                    hr_notify_permission('housekeeping.manage', null, 'hotel_hk_tasks', (string) $res['room_id'], 'Room to clean', 'Room ' . $res['room_no'] . ' checked out and needs a check-out clean.');
                    $link = hr_absolute_url('/booking/feedback.php?t=' . $token);
                    if ($res['guest_email'] && !hr_is_local()) {
                        hr_send_link_email($res['guest_email'], 'Thank you for staying at ATIERA', 'Thank you for your stay. Tell us how it went; it takes a minute.', 'Rate your stay', $link);
                    }
                    hr_audit('core1.checkout', ['res_no' => $res['res_no'], 'room' => $res['room_no']]);
                    hr_flash('success', $res['guest_name'] . ' checked out. Room ' . $res['room_no'] . ' is sent to housekeeping.');
                    hr_flash('info', 'Guest feedback link:', $link);
                    break;

                case 'refund_balance':
                    $balance = hotel_folio_balance($res['reservation_id']);
                    if ($balance >= 0) {
                        throw new RuntimeException('There is nothing to refund.');
                    }
                    $manager = hr_manager_override_require('frontdesk.supervise');
                    hotel_folio_post(
                        $res,
                        'Refund',
                        'Refund of overpayment',
                        -$balance,
                        ['cash_account' => hr_in('cash_account') ?: '1000', 'requested_by' => $me['user_id'], 'approved_by' => $manager['user_id']]
                    );
                    hr_audit('core1.folio.refund', ['res_no' => $res['res_no'], 'amount' => -$balance, 'approved_by' => $manager['username']]);
                    hr_flash('success', hr_money(-$balance) . ' refunded to the guest.');
                    break;
            }
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$view = hr_get('id') !== '' ? hotel_reservation(hr_get('id')) : null;
$tabs = [
    'arrivals' => ['Arrivals', (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Confirmed' AND arrival <= CURDATE()")],
    'inhouse' => ['In house', (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Checked in'")],
    'departures' => ['Departures', (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Checked in' AND departure <= CURDATE()")],
    'audit' => ['Night audit', null],
    'reports' => ['Voids, discounts and refunds', null],
];
$tab = erp_current_tab($tabs);
$customers = array_column(hr_all('SELECT customer_id, name FROM fin_customers WHERE is_active = 1 ORDER BY name'), 'name', 'customer_id');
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
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Front desk</a> · <a class="hr-link" href="<?= hr_e(app_url('/hotel/reservations.php?id=' . rawurlencode($view['reservation_id']))) ?>">Reservation</a></p>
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
        <p style="margin-top:12px"><a class="hr-link" href="<?= hr_e(app_url('/fleet/trips.php?new=1&reservation=' . rawurlencode($view['reservation_id']))) ?>">Request airport transfer (LOG2)</a> · <a class="hr-link" href="<?= hr_e(app_url('/logistics/assets.php?tab=maintenance')) ?>">Report a room problem (LOG1)</a></p>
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
        <?php foreach ($noShows as $n): ?><div class="hr-tile"><strong><?= hr_e($n['res_no'] . ' · ' . $n['guest_name']) ?></strong><span>Expected <?= hr_date($n['arrival']) ?> · <a class="hr-link" href="<?= hr_e(app_url('/hotel/reservations.php?id=' . rawurlencode($n['reservation_id']))) ?>">mark no-show or cancel</a></span></div><?php endforeach; ?>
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
