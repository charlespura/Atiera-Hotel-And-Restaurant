<?php
/**
 * core2/restaurant/pos.php, drawn by app/Http/Controllers/Core2/Restaurant/PosController.php.
 *
 * Values from the controller: $lines, $menuOptions, $order, $outletId, $tab, $tabs.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('POS | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden<?= $order && $order['status'] !== 'Open' ? ' pos-receipt-page' : '' ?>">
<?php if ($order && $order['status'] !== 'Open'): $isVoidOrder = $order['status'] === 'Void'; ?>
  <section class="pos-print-receipt" aria-hidden="true">
    <header class="pos-receipt-head">
      <strong>ATIÉRA</strong>
      <span><?= hr_e($order['outlet']) ?></span>
      <b><?= $isVoidOrder ? 'VOID' : 'SALES RECEIPT' ?></b>
    </header>
    <div class="pos-receipt-meta">
      <p><span>Order</span><strong><?= hr_e($order['order_no']) ?></strong></p>
      <p><span>Date</span><strong><?= $order['closed_at'] ? hr_e(date('M j, Y g:i A', strtotime($order['closed_at']))) : '—' ?></strong></p>
      <p><span>Type</span><strong><?= hr_e($order['order_type']) ?><?= $order['table_name'] ? ' · ' . hr_e($order['table_name']) : '' ?><?= $order['room_no'] ? ' · Room ' . hr_e($order['room_no']) : '' ?></strong></p>
      <?php if ($order['guest_name']): ?><p><span>Guest</span><strong><?= hr_e($order['guest_name']) ?></strong></p><?php endif; ?>
      <?php if ($order['server_name']): ?><p><span>Server</span><strong><?= hr_e($order['server_name']) ?></strong></p><?php endif; ?>
      <?php if ((int) $order['covers'] > 0): ?><p><span>Guests</span><strong><?= (int) $order['covers'] ?></strong></p><?php endif; ?>
    </div>
    <table class="pos-receipt-items" data-no-datatable>
      <thead><tr><th>Item</th><th>Qty</th><th>Amount</th></tr></thead>
      <tbody>
        <?php foreach ($lines as $receiptLine): $lineIsVoid = $receiptLine['kitchen_status'] === 'Void'; ?>
          <tr<?= $lineIsVoid ? ' class="is-void"' : '' ?>>
            <td><?= hr_e($receiptLine['name']) ?><?= $lineIsVoid ? ' <small>VOID</small>' : '' ?><?= $receiptLine['notes'] ? '<small>' . hr_e($receiptLine['notes']) . '</small>' : '' ?>
              <?= $lineIsVoid && $receiptLine['void_reason'] ? '<small>Void: ' . hr_e($receiptLine['void_reason']) . ' · requested by ' . hr_e($receiptLine['void_requester'] ?? '—') . ' · approved by ' . hr_e($receiptLine['void_approver'] ?? '—') . '</small>' : '' ?></td>
            <td><?= (int) $receiptLine['qty'] ?></td>
            <td><?= hr_money((float) $receiptLine['qty'] * (float) $receiptLine['unit_price']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div class="pos-receipt-totals">
      <p><span>Subtotal</span><strong><?= hr_money($order['subtotal']) ?></strong></p>
      <?php if ((float) $order['discount'] > 0): ?><p><span>Discount</span><strong>−<?= hr_money($order['discount']) ?></strong></p><?php endif; ?>
      <?php if ((float) $order['service_charge'] > 0): ?><p><span>Service charge</span><strong><?= hr_money($order['service_charge']) ?></strong></p><?php endif; ?>
      <p class="pos-receipt-grand"><span>Total</span><strong><?= hr_money($order['total']) ?></strong></p>
      <p><span>VAT included</span><strong><?= hr_money(fin_vat_split((float) $order['total'])[1]) ?></strong></p>
    </div>
    <?php if ($order['status'] === 'Paid'): ?>
      <div class="pos-receipt-payment">
        <p><span>Payment</span><strong><?= hr_e($order['payment_method'] ?? '—') ?></strong></p>
        <?php if ($order['payment_method'] === 'Cash'): ?>
          <p><span>Cash received</span><strong><?= hr_money((float) $order['amount_tendered']) ?></strong></p>
          <p><span>Change</span><strong><?= hr_money(max(0, (float) $order['amount_tendered'] - (float) $order['total'])) ?></strong></p>
        <?php elseif ($order['reference_no']): ?>
          <p><span>Reference</span><strong><?= hr_e($order['reference_no']) ?></strong></p>
        <?php endif; ?>
      </div>
    <?php elseif ($order['status'] === 'Charged to room'): ?>
      <div class="pos-receipt-payment"><p><span>Payment</span><strong>Charged to room <?= hr_e($order['room_no'] ?? '') ?></strong></p></div>
    <?php elseif ($isVoidOrder && $order['void_reason']): ?>
      <div class="pos-receipt-payment"><p><span>Void reason</span><strong><?= hr_e($order['void_reason']) ?></strong></p><p><span>Requested by</span><strong><?= hr_e($order['void_requester'] ?? '—') ?></strong></p><p><span>Approved by</span><strong><?= hr_e($order['void_approver'] ?? '—') ?></strong></p></div>
    <?php endif; ?>
    <footer>Thank you for visiting <?= hr_e($order['outlet']) ?>.</footer>
  </section>
<?php endif; ?>
<div class="flex h-full pos-app">
<?php hr_shell_open('POS | ' . $tabs[$tab][0], 'core2_pos'); ?>

<?php $qrWaiting = (int) hr_val("SELECT COUNT(*) FROM rest_qr_orders WHERE status = 'Pending'");
if ($qrWaiting): ?>
  <div class="hr-alert hr-alert-warning"><?= $qrWaiting ?> QR order(s) from guests' phones waiting. <a class="hr-link" href="<?= hr_e(app_url('/core2/restaurant/qr.php')) ?>">Accept or reject them</a></div>
<?php endif; ?>
<form method="get" class="hr-filters"><label class="hr-muted">Outlet <select class="hr-input" name="outlet" onchange="this.form.submit()"><?= rest_outlet_options($outletId) ?></select></label></form>

<?php if ($order): $photos += site_menu_photo_urls(array_column($lines, 'menu_item_id'));
    $open = $order['status'] === 'Open';
    $unsent = count(array_filter($lines, static fn ($l) => !$l['sent_at'] && $l['kitchen_status'] === 'New')); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self(['outlet' => $outletId])) ?>">← Tables and orders</a></p>
  <div class="hr-split hr-split-form">
    <section class="hr-card" id="bill">
      <div class="hr-card-title"><span><?= hr_e($order['order_no']) ?> <?= hr_badge($order['status'] === 'Open' ? 'Open' : ($order['status'] === 'Void' ? 'Void' : 'Paid')) ?><?= ($order['source'] ?? '') === 'QR' ? ' ' . hr_badge('QR order') : (($order['source'] ?? '') === 'Kiosk' ? ' ' . hr_badge('Kiosk order') : '') ?></span>
        <small><?= hr_e($order['outlet']) ?> · <?= hr_e($order['order_type']) ?><?= $order['table_name'] ? ' · table ' . hr_e($order['table_name']) : '' ?><?= $order['room_no'] ? ' · room ' . hr_e($order['room_no']) : '' ?> · <?= (int) $order['covers'] ?> cover(s)</small></div>
      <?php if ($order['guest_name']): ?><p style="margin-top:0">Guest: <?= hr_e($order['guest_name']) ?> · server <?= hr_e($order['server_name'] ?? '—') ?></p><?php endif; ?>
      <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Dish</th><th class="hr-num">Qty</th><th class="hr-num">Amount</th><th>Kitchen</th><th></th></tr></thead><tbody>
      <?php foreach ($lines as $l): $void = $l['kitchen_status'] === 'Void'; ?>
        <tr style="<?= $void ? 'opacity:.55;text-decoration:line-through' : '' ?>"><td data-label="Dish"><div class="rest-dish"><?= site_dish_thumb($photos[$l['menu_item_id']] ?? null, $l['name'], 40) ?><span><?= hr_e($l['name']) ?><?= $l['qr_order_id'] ? ' <small class="hr-muted">· QR</small>' : '' ?><?= $l['notes'] ? '<br><small class="hr-muted">' . hr_e($l['notes']) . '</small>' : '' ?><?= $void && $l['void_reason'] ? '<br><small class="hr-muted">Void: ' . hr_e($l['void_reason']) . '</small>' : '' ?></span></div></td>
          <td data-label="Qty" class="hr-num"><?= (int) $l['qty'] ?></td><td data-label="Amount" class="hr-num"><?= hr_money((float) $l['qty'] * (float) $l['unit_price']) ?></td>
          <td data-label="Kitchen"><?= $l['sent_at'] ? hr_badge($l['kitchen_status'] === 'New' ? 'Sent' : $l['kitchen_status']) : '<span class="hr-muted">Not sent</span>' ?></td>
          <td data-label=""><?php if ($open && !$void): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>"><input type="hidden" name="order_id" value="<?= hr_e($order['order_id']) ?>"><input type="hidden" name="line_id" value="<?= hr_e($l['line_id']) ?>">
            <?php if (!$l['sent_at']): ?><button class="ui-action ui-action-delete" name="action" value="remove">Remove</button>
            <?php else: ?><input class="hr-input" name="reason" maxlength="255" placeholder="Void reason" aria-label="Void reason" style="width:110px"><button class="ui-action ui-action-delete" name="action" value="void_line" data-manager-override="pos.supervise">Void</button><?php endif; ?>
          </form><?php endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$lines) {
          echo hr_empty(5, 'No dishes yet.');
      } ?>
      </tbody><tfoot>
        <tr><th colspan="2">Subtotal</th><th class="hr-num"><?= hr_money($order['subtotal']) ?></th><th colspan="2"></th></tr>
        <?php if ((float) $order['discount'] > 0): ?><tr><th colspan="2">Discount <small class="hr-muted"><?= hr_e($order['discount_reason'] ?? '') ?> · requested by <?= hr_e($order['discount_requester'] ?? '—') ?> · <?= $order['discount_approver'] ? 'approved by ' . hr_e($order['discount_approver']) : 'within limit' ?></small></th><th class="hr-num">−<?= hr_money($order['discount']) ?></th><th colspan="2"></th></tr><?php endif; ?>
        <?php if ((float) $order['service_charge'] > 0): ?><tr><th colspan="2">Service charge <?= hr_e(rtrim(rtrim(number_format(sc_rate() * 100, 2), '0'), '.')) ?>% <small class="hr-muted">goes to the staff (RA 11360)</small></th><th class="hr-num"><?= hr_money($order['service_charge']) ?></th><th colspan="2"></th></tr><?php endif; ?>
        <tr><th colspan="2">Total (VAT included)</th><th class="hr-num"><?= hr_money($order['total']) ?></th><th colspan="2"><small class="hr-muted">VAT <?= hr_money(fin_vat_split((float) $order['total'])[1]) ?></small></th></tr>
      </tfoot></table></div>
      <?php if ($order['status'] !== 'Open'): ?><p class="hr-muted"><?= hr_e($order['payment_method'] ?? '') ?> · <?= hr_datetime($order['closed_at']) ?><?= $order['void_reason'] ? ' · Void: ' . hr_e($order['void_reason']) : '' ?><?= $order['stock_note'] ? '<br>' . hr_e($order['stock_note']) : '' ?></p>
        <button class="ui-button ui-button-secondary hr-no-print" type="button" onclick="window.print()">Print receipt</button><?php endif; ?>
    </section>
    <aside class="hr-card">
      <?php if ($open): ?>
        <div class="hr-card-title">Add a dish</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>"><input type="hidden" name="order_id" value="<?= hr_e($order['order_id']) ?>">
          <label class="hr-field"><span>Dish</span><select name="menu_item_id" required data-dish-select><?= $menuOptions ?></select></label>
          <div class="rest-dish-preview" data-dish-preview hidden><img src="" alt=""><small class="hr-muted">Check the dish with the guest</small></div>
          <div class="hr-form-row">
            <label class="hr-field"><span>Qty</span><input type="number" name="qty" min="1" max="50" value="1"></label>
            <label class="hr-field"><span>Note for the kitchen</span><input name="notes" maxlength="255" placeholder="No onions, well done"></label>
          </div>
          <button class="ui-button ui-button-secondary" type="submit">Add</button></form>
        <form method="post" class="hr-actions" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>"><input type="hidden" name="order_id" value="<?= hr_e($order['order_id']) ?>">
          <button class="ui-button ui-button-primary" name="action" value="send" <?= $unsent ? '' : 'disabled' ?>>Send <?= $unsent ?> to kitchen</button>
          <button class="ui-button ui-button-secondary" name="action" value="served">Mark ready dishes served</button></form>
          <div class="hr-card-title" style="margin-top:16px">Discount</div>
          <form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="action" value="discount"><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>"><input type="hidden" name="order_id" value="<?= hr_e($order['order_id']) ?>">
            <select class="hr-input" name="kind" aria-label="Discount type"><?= hr_options_map(['percent' => '%', 'amount' => '₱'], 'percent') ?></select>
            <input class="hr-input" type="number" name="value" min="0" step="0.01" style="width:90px" aria-label="Discount value">
            <input class="hr-input" name="reason" maxlength="255" placeholder="Reason (senior, PWD, promo…)" aria-label="Reason">
            <button class="ui-action" type="submit" data-manager-override="pos.supervise" data-manager-override-threshold="restaurant-discount" data-manager-override-limit="<?= hr_e((string) erp_amount_setting('pos_discount_manager_percent', 10)) ?>" data-manager-override-subtotal="<?= hr_e((string) $order['subtotal']) ?>">Apply</button></form>
        <div class="hr-card-title" style="margin-top:16px">Bill out · <?= hr_money($order['total']) ?></div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>"><input type="hidden" name="order_id" value="<?= hr_e($order['order_id']) ?>">
          <div class="hr-form-row">
            <label class="hr-field"><span>Method</span><select name="method"><?= hr_options(REST_PAY_METHODS, 'Cash') ?></select></label>
            <label class="hr-field"><span>Cash received</span><input type="number" name="tendered" min="0" step="0.01" value="<?= hr_e(number_format((float) $order['total'], 2, '.', '')) ?>"></label>
          </div>
          <label class="hr-field"><span>Card or e-wallet reference</span><input name="reference" maxlength="64"></label>
          <button class="ui-button ui-button-primary" type="submit" <?= (float) $order['total'] > 0 ? '' : 'disabled' ?>>Take payment</button></form>
        <form method="post" class="hr-form" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="room"><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>"><input type="hidden" name="order_id" value="<?= hr_e($order['order_id']) ?>">
          <label class="hr-field"><span>Or charge to room</span><select name="reservation_id"><?= hotel_inhouse_options($order['reservation_id']) ?></select></label>
          <button class="ui-button ui-button-secondary" type="submit" <?= (float) $order['total'] > 0 ? '' : 'disabled' ?>>Charge to room</button></form>
          <form method="post" class="hr-inline-form" style="margin-top:16px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="void_order"><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>"><input type="hidden" name="order_id" value="<?= hr_e($order['order_id']) ?>">
            <input class="hr-input" name="reason" maxlength="255" placeholder="Why void the order" aria-label="Void reason">
            <button class="ui-action ui-action-delete" type="submit" data-manager-override="pos.supervise" data-ui-confirm="Void <?= hr_e($order['order_no']) ?>?" data-ui-confirm-accept="Void order">Void order</button></form>
      <?php else: ?>
        <div class="hr-card-title">Closed</div><p class="hr-muted">This order is <?= hr_e(strtolower($order['status'])) ?>.</p>
        <?php if ($order['status'] === 'Charged to room' && hr_can('frontdesk.manage')): ?><a class="hr-link" href="<?= hr_e(app_url('/core1/hotel/frontdesk.php?id=' . rawurlencode((string) $order['reservation_id']))) ?>">Open the guest folio</a><?php endif; ?>
      <?php endif; ?>
    </aside>
  </div>

<?php elseif ($tab === 'sales'):
    $day = hr_date_in('day') ?: date('Y-m-d');
    $rows = hr_all("SELECT o.outlet_id, ou.name, COUNT(*) AS orders, SUM(o.covers) AS covers, SUM(o.total - o.service_charge) AS total, SUM(o.discount) AS discounts, SUM(o.service_charge) AS service_charge
                      FROM rest_orders o JOIN rest_outlets ou ON ou.outlet_id = o.outlet_id WHERE o.status IN ('Paid', 'Charged to room') AND DATE(o.closed_at) = ? GROUP BY o.outlet_id", [$day]);
    $methods = hr_all("SELECT payment_method, COUNT(*) n, SUM(total) total FROM rest_orders WHERE status IN ('Paid', 'Charged to room') AND DATE(closed_at) = ? GROUP BY payment_method", [$day]);
    $top = hr_all("SELECT l.name, SUM(l.qty) qty, SUM(l.qty * l.unit_price) amount FROM rest_order_lines l JOIN rest_orders o ON o.order_id = l.order_id
                    WHERE o.status IN ('Paid', 'Charged to room') AND DATE(o.closed_at) = ? AND l.kitchen_status <> 'Void' GROUP BY l.menu_item_id ORDER BY qty DESC LIMIT 10", [$day]);
    $voids = hr_one("SELECT COUNT(*) n, COALESCE(SUM(l.qty * l.unit_price), 0) amount FROM rest_order_lines l JOIN rest_orders o ON o.order_id = l.order_id WHERE l.kitchen_status = 'Void' AND DATE(o.opened_at) = ?", [$day]);
    $actionRows = rest_manager_action_report($day);
    $sum = array_sum(array_column($rows, 'total'));
    $covers = array_sum(array_column($rows, 'covers')); ?>
  <div class="hr-grid hr-grid-4">
    <?= erp_stat('Sales', hr_money($sum), 'VAT included, without service charge') ?>
    <?= erp_stat('Covers', (string) $covers, $covers ? 'Average ' . hr_money($sum / $covers) . ' per guest' : '') ?>
    <?= erp_stat('Discounts', hr_money(array_sum(array_column($rows, 'discounts'))), 'Service charge for staff: ' . hr_money(array_sum(array_column($rows, 'service_charge')))) ?>
    <?= erp_stat('Voided dishes', (string) (int) $voids['n'], hr_money($voids['amount'])) ?>
  </div>
  <section class="hr-card">
    <div class="hr-card-title"><span>Sales</span><form method="get" class="hr-inline-form"><input type="hidden" name="tab" value="sales"><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>"><input class="hr-input" type="date" name="day" value="<?= hr_e($day) ?>" onchange="this.form.submit()" aria-label="Day"></form></div>
    <div class="hr-grid hr-grid-3">
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Outlet</th><th class="hr-num">Orders</th><th class="hr-num">Sales</th></tr></thead><tbody>
      <?php foreach ($rows as $r): ?><tr><td data-label="Outlet"><?= hr_e($r['name']) ?></td><td data-label="Orders" class="hr-num"><?= (int) $r['orders'] ?></td><td data-label="Sales" class="hr-num"><?= hr_money($r['total']) ?></td></tr><?php endforeach; ?>
      <?php if (!$rows) {
          echo hr_empty(3, 'No sales.');
      } ?></tbody></table></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Paid by</th><th class="hr-num">Orders</th><th class="hr-num">Amount</th></tr></thead><tbody>
      <?php foreach ($methods as $m): ?><tr><td data-label="Paid by"><?= hr_e($m['payment_method']) ?></td><td data-label="Orders" class="hr-num"><?= (int) $m['n'] ?></td><td data-label="Amount" class="hr-num"><?= hr_money($m['total']) ?></td></tr><?php endforeach; ?>
      <?php if (!$methods) {
          echo hr_empty(3, '—');
      } ?></tbody></table></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Best sellers</th><th class="hr-num">Qty</th><th class="hr-num">Sales</th></tr></thead><tbody>
      <?php foreach ($top as $t): ?><tr><td data-label="Dish"><?= hr_e($t['name']) ?></td><td data-label="Qty" class="hr-num"><?= (int) $t['qty'] ?></td><td data-label="Sales" class="hr-num"><?= hr_money($t['amount']) ?></td></tr><?php endforeach; ?>
      <?php if (!$top) {
          echo hr_empty(3, '—');
      } ?></tbody></table></div>
    </div>
  </section>
  <section class="hr-card">
    <div class="hr-card-title"><span>Voids and discounts</span></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Time</th><th>Action</th><th>Order / item</th><th>Reason</th><th>Requested by</th><th>Approved by</th><th class="hr-num">Amount</th></tr></thead><tbody>
    <?php foreach ($actionRows as $r): ?><tr><td data-label="Time"><?= hr_datetime($r['event_at']) ?></td><td data-label="Action"><?= hr_e($r['action']) ?></td><td data-label="Order / item"><?= hr_e($r['reference']) ?> · <?= hr_e($r['item']) ?></td><td data-label="Reason"><?= hr_e($r['reason'] ?? '') ?></td><td data-label="Requested by"><?= hr_e($r['requested_by'] ?? '—') ?></td><td data-label="Approved by"><?= hr_e($r['approved_by'] ?? 'Within limit') ?></td><td data-label="Amount" class="hr-num"><?= hr_money($r['amount']) ?></td></tr><?php endforeach; ?>
    <?php if (!$actionRows) {
        echo hr_empty(7, 'No voids or discounts for this date.');
    } ?></tbody></table></div>
  </section>

<?php else:
    $tables = hr_all("SELECT t.*, o.order_id, o.order_no, o.total, o.opened_at, o.covers,
                             (SELECT COUNT(*) FROM rest_order_lines l WHERE l.order_id = o.order_id AND l.kitchen_status = 'Ready') AS ready,
                             (SELECT CONCAT(b.guest_name, ' · ', DATE_FORMAT(b.reserved_at, '%l:%i %p')) FROM rest_table_bookings b WHERE b.table_id = t.table_id AND b.status = 'Booked' AND DATE(b.reserved_at) = CURDATE() ORDER BY b.reserved_at LIMIT 1) AS booked
                        FROM rest_tables t LEFT JOIN rest_orders o ON o.table_id = t.table_id AND o.status = 'Open' WHERE t.outlet_id = ? AND t.is_active = 1 ORDER BY t.name", [$outletId]);
    $others = hr_all("SELECT o.*, rm.room_no FROM rest_orders o LEFT JOIN hotel_reservations r ON r.reservation_id = o.reservation_id LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
                       WHERE o.outlet_id = ? AND o.status = 'Open' AND o.table_id IS NULL ORDER BY o.opened_at", [$outletId]); ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title">Tables and orders</div>
      <div class="hr-grid hr-grid-4">
      <?php foreach ($tables as $t): ?>
        <?php if ($t['order_id']): ?>
          <a class="hr-tile" href="<?= hr_e(hr_self(['outlet' => $outletId, 'order' => $t['order_id']])) ?>" style="border-left:4px solid var(--accent, #2563eb)">
            <strong><?= hr_e($t['name']) ?> · <?= hr_money($t['total']) ?></strong><span><?= hr_e($t['order_no']) ?> · <?= (int) $t['covers'] ?> guest(s) · since <?= date('g:i A', strtotime($t['opened_at'])) ?><?= $t['ready'] ? '<br>' . hr_badge('Ready') . ' ' . (int) $t['ready'] . ' dish(es) to serve' : '' ?></span></a>
        <?php else: ?>
          <form method="post" class="hr-tile" style="border-left:4px solid var(--success, #16a34a)"><?= hr_csrf_field() ?><input type="hidden" name="action" value="open"><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>">
            <input type="hidden" name="order_type" value="Dine-in"><input type="hidden" name="table_id" value="<?= hr_e($t['table_id']) ?>">
            <strong><?= hr_e($t['name']) ?> · <?= (int) $t['seats'] ?> seats</strong><span><?= $t['booked'] ? 'Booked: ' . hr_e($t['booked']) : 'Free' ?></span>
            <span class="hr-inline-form"><input class="hr-input" type="number" name="covers" min="1" max="60" value="2" style="width:70px" aria-label="Guests"><button class="ui-action ui-action-edit" type="submit">Seat</button></span></form>
        <?php endif; ?>
      <?php endforeach; ?>
      </div>
      <?php if (!$tables): ?><p class="hr-muted">No tables for this outlet. Add them under Tables.</p><?php endif; ?>
      <div class="hr-section-title" style="margin-top:16px">Take-out and room service</div>
      <?php foreach ($others as $o): ?><a class="hr-tile" href="<?= hr_e(hr_self(['outlet' => $outletId, 'order' => $o['order_id']])) ?>"><strong><?= hr_e($o['order_no']) ?> · <?= hr_e($o['order_type']) ?><?= $o['room_no'] ? ' · room ' . hr_e($o['room_no']) : '' ?></strong><span><?= hr_e($o['guest_name'] ?? '') ?> · <?= hr_money($o['total']) ?></span></a><?php endforeach; ?>
      <?php if (!$others): ?><p class="hr-muted">None open.</p><?php endif; ?>
    </section>
    <aside class="hr-card">
      <div class="hr-card-title">New take-out or room service</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="open"><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>">
        <label class="hr-field"><span>Type</span><select name="order_type"><?= hr_options(['Take-out', 'Room service']) ?></select></label>
        <label class="hr-field"><span>Guest name (take-out)</span><input name="guest_name" maxlength="120"></label>
        <label class="hr-field"><span>In-house guest (room service)</span><select name="reservation_id"><?= hotel_inhouse_options() ?></select></label>
        <button class="ui-button ui-button-primary" type="submit">Open order</button></form>
    </aside>
  </div>
<?php endif; ?>

<script>
(function () {
  var select = document.querySelector('[data-dish-select]'), box = document.querySelector('[data-dish-preview]');
  if (!select || !box) return;
  function show() {
    var opt = select.options[select.selectedIndex], url = opt ? opt.getAttribute('data-photo') : '';
    box.hidden = !url;
    if (url) { box.querySelector('img').src = url; box.querySelector('img').alt = opt.textContent; }
  }
  select.addEventListener('change', show);
  show();
})();
</script>
<?php hr_shell_close(); ?>
</div>
</body>
</html>
