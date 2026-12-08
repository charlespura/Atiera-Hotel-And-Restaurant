<?php
/**
 * Public QR ordering page (no staff login): digital room service and QR table ordering.
 *   ?k=<qr_key>              the table's or room's QR code: menu and cart. A room first asks for the
 *                            checked-in guest's last name (checked against the CORE1 stay), once per visit.
 *   ?k=<qr_key>&o=<token>    status of one order: Received → Preparing → Ready / On the way → Served.
 * The order waits in CORE2 → QR orders until a server accepts it (app/Core2/Restaurant/qr-ordering.php). Nothing is paid
 * here: the bill is settled with the server, or charged to the room at check-out.
 * Spam protection: form token, a hidden honeypot field, per-session rate limits, and at most a few orders
 * waiting per table or room.
 */
require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
require_once dirname(__DIR__, 2) . '/app/Core1/Hotel/booking.php';
require_once dirname(__DIR__, 2) . '/app/Core2/Restaurant/qr-ordering.php';

$key = qr_clean_key(hr_in('k'));
$target = $key !== '' ? qr_target($key) : null;
$stayId = $target && $target['kind'] === 'room' ? ($_SESSION['qr_stay'][$key] ?? null) : null;
if ($target && $target['kind'] === 'room' && $stayId) {
    $stay = qr_room_stay($target['room_id']);
    if (!$stay || $stay['reservation_id'] !== $stayId) {
        unset($_SESSION['qr_stay'][$key]); // checked out, or another guest's stay now
        $stayId = null;
    }
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['k' => $key];
    try {
        if (!$target) {
            throw new RuntimeException('This QR code is not valid any more. Please ask our staff.');
        }
        if ($action === 'verify') {
            if (booking_rate_limited('qr_verify', 5, 600)) {
                throw new RuntimeException('Too many tries. Please wait a few minutes or call the front desk.');
            }
            $stay = $target['kind'] === 'room' ? qr_room_stay($target['room_id']) : null;
            if (!$stay || !qr_same_last_name(hr_in('last_name'), $stay['last_name'])) {
                throw new RuntimeException('That last name does not match the guest checked in to ' . $target['label'] . '.');
            }
            session_regenerate_id(true);
            $_SESSION['qr_stay'][$key] = $stay['reservation_id'];
            hr_flash('success', 'Welcome, ' . $stay['first_name'] . '. What would you like?');
        } elseif ($action === 'order') {
            if (hr_in('website') !== '') {
                throw new RuntimeException('Your order could not be sent.');
            }
            if (booking_rate_limited('qr_order', 6, 600)) {
                throw new RuntimeException('Too many orders in a short time. Please wait a few minutes or ask our staff.');
            }
            if ($target['kind'] === 'room' && !$stayId) {
                throw new RuntimeException('Please confirm your last name first.');
            }
            $qty = is_array($_POST['qty'] ?? null) ? $_POST['qty'] : [];
            $notes = is_array($_POST['notes'] ?? null) ? $_POST['notes'] : [];
            $order = qr_place_order($target, qr_cart_lines($qty, $notes), hr_in('guest_name'), hr_in('note'), $stayId);
            $_SESSION['qr_mine'][$key][] = $order['guest_token'];
            $_SESSION['qr_mine'][$key] = array_slice($_SESSION['qr_mine'][$key], -10);
            $back['o'] = $order['guest_token'];
        } elseif ($action === 'cancel') {
            $token = qr_clean_key(hr_in('o'));
            $back['o'] = $token;
            if (!hr_exec("UPDATE rest_qr_orders SET status = 'Cancelled', handled_at = NOW() WHERE guest_token = ? AND status = 'Pending'", [$token])) {
                throw new RuntimeException('The restaurant already took this order. Please ask our staff to change it.');
            }
            hr_audit('core2.qr_order.cancel', ['token_tail' => substr($token, -6)]);
            hr_flash('info', 'Your order was cancelled.');
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$token = qr_clean_key(hr_in('o'));
$mine = null;
if ($target && $token !== '') {
    $mine = hr_one('SELECT * FROM rest_qr_orders WHERE guest_token = ? AND (table_id = ? OR room_id = ?)', [$token, $target['table_id'] ?? '', $target['room_id'] ?? '']);
}
$type = $target && $target['kind'] === 'room' ? 'Room service' : 'Dine-in';
$open = $target ? qr_outlet_open($target['outlet']) : false;
$scRate = sc_applies_to_order($type) ? sc_rate() : 0.0;
$recent = [];
if ($target && !empty($_SESSION['qr_mine'][$key])) {
    $tokens = array_values(array_filter($_SESSION['qr_mine'][$key], static fn ($t) => is_string($t) && qr_clean_key($t) !== ''));
    if ($tokens) {
        $recent = hr_all('SELECT * FROM rest_qr_orders WHERE guest_token IN (' . implode(', ', array_fill(0, count($tokens), '?')) . ') ORDER BY created_at DESC', $tokens);
    }
}
$steps = $type === 'Room service' ? ['Received', 'Preparing', 'On the way', 'Delivered'] : ['Received', 'Preparing', 'Ready', 'Served'];
$status = $mine ? qr_guest_status($mine) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php booking_head($target ? 'Order · ' . $target['label'] : 'Order', 'Order food and drinks from your table or room at ATIERA Hotel & Restaurant.'); ?>
<?php if ($status && $status['step'] >= 0 && $status['step'] < 3): ?><meta http-equiv="refresh" content="20"><?php endif; ?></head>
<body class="site">
<?php booking_open(); ?>

<?php if (!$target || !qr_enabled()): ?>
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Order</p>
    <h1><?= $target ? 'Ordering is paused' : 'This QR code is not valid' ?></h1>
    <p class="site-muted"><?= $target ? 'Ordering by QR code is turned off right now. Please call our staff or the front desk.' : 'The code may be old or damaged. Please ask our staff for help, or call the front desk.' ?></p>
  </section>

<?php elseif ($mine): $lines = $status['lines'];
    $photos = site_menu_photo_urls(array_column($lines, 'menu_item_id')); ?>
  <section class="site-wrap site-panel site-narrow site-qr-status">
    <p class="site-eyebrow"><?= hr_e($target['label']) ?> · <?= hr_e($target['outlet']['name']) ?></p>
    <h1><?= hr_e($status['label']) ?></h1>
    <div class="site-ticket"><span>Your order</span><strong><?= hr_e($mine['ref_no']) ?></strong><small>Sent <?= date('g:i A', strtotime($mine['created_at'])) ?></small></div>
    <?php if ($status['step'] >= 0): ?>
      <ol class="site-qr-progress" aria-label="Order progress">
        <?php foreach ($steps as $i => $name): ?><li class="<?= $i < $status['step'] ? 'is-done' : ($i === $status['step'] ? 'is-now' : '') ?>"<?= $i === $status['step'] ? ' aria-current="step"' : '' ?>><?= hr_e($name) ?></li><?php endforeach; ?>
      </ol>
    <?php elseif ($mine['reject_reason']): ?>
      <p class="site-qr-reason"><strong>From the restaurant:</strong> <?= hr_e($mine['reject_reason']) ?></p>
    <?php endif; ?>
    <ul class="site-qr-lines">
      <?php foreach ($lines as $l): $void = ($l['kitchen_status'] ?? '') === 'Void'; ?>
        <li class="<?= $void ? 'is-void' : '' ?>"><span class="site-qr-line-dish"><?= isset($photos[$l['menu_item_id']]) ? '<img src="' . hr_e($photos[$l['menu_item_id']]) . '" alt="" loading="lazy">' : '' ?><span><b><?= (int) $l['qty'] ?>×</b> <?= hr_e($l['name']) ?><?= $l['notes'] ? '<br><small class="site-muted">' . hr_e($l['notes']) . '</small>' : '' ?><?= $void ? '<br><small class="site-muted">Not available, removed by the restaurant</small>' : '' ?></span></span>
          <span><?= hr_money((float) $l['qty'] * (float) $l['unit_price']) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <p class="site-muted site-small">
      <?= $type === 'Room service' ? 'Charged to your room bill; you settle it at check-out.' : 'Pay your server when you are done.' ?>
      Prices include VAT<?= $scRate > 0 ? '; a ' . hr_e(rtrim(rtrim(number_format($scRate * 100, 2), '0'), '.')) . '% service charge for our staff is added to the bill' : '' ?>.
      <?= $status['step'] >= 0 && $status['step'] < 3 ? 'This page updates by itself.' : '' ?>
    </p>
    <p class="site-actions">
      <a class="ui-button ui-button-primary site-btn" href="<?= hr_e(hr_self(['k' => $key])) ?>">Order more</a>
      <?php if ($mine['status'] === 'Pending'): ?>
        <form method="post"><?= hr_csrf_field() ?><input type="hidden" name="k" value="<?= hr_e($key) ?>"><input type="hidden" name="o" value="<?= hr_e($token) ?>">
          <button class="ui-button ui-button-secondary site-btn" name="action" value="cancel" type="submit">Cancel this order</button></form>
      <?php endif; ?>
    </p>
  </section>

<?php elseif ($target['kind'] === 'room' && !$stayId): ?>
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">In-room dining · <?= hr_e($target['label']) ?></p>
    <h1>Order to your room</h1>
    <p class="site-muted">To keep your room bill safe, please enter the last name the room is booked under.</p>
    <form method="post" class="site-form"><?= hr_csrf_field() ?><input type="hidden" name="k" value="<?= hr_e($key) ?>"><input type="hidden" name="action" value="verify">
      <label class="site-field"><span>Last name</span><input name="last_name" required maxlength="80" autocomplete="family-name" autofocus></label>
      <button class="ui-button ui-button-primary site-btn site-btn-wide" type="submit">Continue to the menu</button>
    </form>
  </section>

<?php else: $menu = qr_menu();
    $photos = site_menu_photo_urls(array_column(array_merge([], ...array_values($menu)), 'menu_item_id')); ?>
  <section class="site-wrap site-qr">
    <div class="site-qr-head">
      <p class="site-eyebrow"><?= $type === 'Room service' ? 'In-room dining' : 'Order from your table' ?> · <?= hr_e($target['label']) ?></p>
      <h1><?= hr_e($target['outlet']['name']) ?></h1>
      <p class="site-muted"><?= hr_e(site_hours($target['outlet'])) ?><?= $open ? '' : ' · <strong>closed right now</strong>' ?></p>
    </div>

    <?php if ($recent): ?>
      <div class="site-qr-mine"><span class="site-muted site-small">Your orders:</span>
        <?php foreach ($recent as $r): $s = qr_guest_status($r); ?>
          <a class="site-chip site-chip-<?= hr_e($s['tone']) ?>" href="<?= hr_e(hr_self(['k' => $key, 'o' => $r['guest_token']])) ?>"><?= hr_e($r['ref_no']) ?> · <?= hr_e(strtok($s['label'], '·')) ?></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (!$open): ?>
      <p class="site-empty">We are not taking orders here right now. Please come back during opening hours or ask our staff.</p>
    <?php elseif (!$menu): ?>
      <p class="site-empty">The menu is not available right now. Please ask our staff.</p>
    <?php else: ?>
      <form method="post" class="site-qr-form" data-qr-form data-sc-rate="<?= hr_e((string) $scRate) ?>"><?= hr_csrf_field() ?>
        <input type="hidden" name="k" value="<?= hr_e($key) ?>"><input type="hidden" name="action" value="order">
        <label class="site-honey" aria-hidden="true">Leave empty <input name="website" tabindex="-1" autocomplete="off"></label>
        <nav class="site-qr-cats" aria-label="Menu sections">
          <?php foreach (array_keys($menu) as $i => $cat): ?><a href="#cat-<?= $i ?>"><?= hr_e($cat) ?></a><?php endforeach; ?>
        </nav>
        <?php $c = 0;
        foreach ($menu as $cat => $items): ?>
          <h2 class="site-qr-cat" id="cat-<?= $c++ ?>"><?= hr_e($cat) ?></h2>
          <ul class="site-qr-items">
          <?php foreach ($items as $item): $id = $item['menu_item_id'];
              $photo = $photos[$id] ?? null; ?>
            <li class="site-qr-item<?= $photo ? ' has-photo' : '' ?>" data-price="<?= hr_e((string) (float) $item['price']) ?>">
              <?php if ($photo): ?><img class="site-qr-photo" src="<?= hr_e($photo) ?>" alt="<?= hr_e($item['name']) ?>" loading="lazy"><?php endif; ?>
              <div class="site-qr-item-text"><strong><?= hr_e($item['name']) ?></strong>
                <?= $item['description'] ? '<small class="site-muted">' . hr_e($item['description']) . '</small>' : '' ?>
                <span class="site-qr-price"><?= hr_money($item['price']) ?></span>
                <details class="site-qr-note"><summary>Add a note</summary><input name="notes[<?= hr_e($id) ?>]" maxlength="255" placeholder="No onions, less ice…" aria-label="Note for <?= hr_e($item['name']) ?>"></details>
              </div>
              <div class="site-qty">
                <button type="button" data-step="-1" aria-label="One less <?= hr_e($item['name']) ?>">−</button>
                <input type="number" name="qty[<?= hr_e($id) ?>]" value="0" min="0" max="<?= QR_MAX_QTY ?>" inputmode="numeric" aria-label="How many <?= hr_e($item['name']) ?>">
                <button type="button" data-step="1" aria-label="One more <?= hr_e($item['name']) ?>">+</button>
              </div>
            </li>
          <?php endforeach; ?>
          </ul>
        <?php endforeach; ?>

        <div class="site-panel site-qr-details">
          <?php if ($type === 'Dine-in'): ?><label class="site-field"><span>Your name (optional)</span><input name="guest_name" maxlength="120" autocomplete="given-name"></label><?php endif; ?>
          <label class="site-field"><span>Anything else? (optional)</span><input name="note" maxlength="255" placeholder="<?= $type === 'Room service' ? 'Extra cutlery, deliver after 8 PM…' : 'Bring the drinks first…' ?>"></label>
          <p class="site-muted site-small">Prices include VAT<?= $scRate > 0 ? ', and a ' . hr_e(rtrim(rtrim(number_format($scRate * 100, 2), '0'), '.')) . '% service charge for our staff is added' : '' ?>.
            <?= $type === 'Room service' ? 'Your order is charged to your room bill.' : 'You pay your server at the end.' ?> Our staff confirms your order before the kitchen starts.</p>
        </div>

        <div class="site-qr-bar">
          <span><b data-qr-count>0</b> item(s) · <b data-qr-total><?= hr_money(0) ?></b></span>
          <button class="ui-button ui-button-primary site-btn" type="submit" data-qr-send disabled>Send order</button>
        </div>
      </form>
    <?php endif; ?>
  </section>
  <script>
  (function () {
    var form = document.querySelector('[data-qr-form]');
    if (!form) return;
    var rate = parseFloat(form.dataset.scRate) || 0;
    var money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
    function update() {
      var count = 0, sum = 0;
      form.querySelectorAll('.site-qr-item').forEach(function (item) {
        var input = item.querySelector('input[type=number]');
        var n = Math.max(0, Math.min(<?= QR_MAX_QTY ?>, parseInt(input.value, 10) || 0));
        if (String(n) !== input.value) input.value = n;
        item.classList.toggle('is-picked', n > 0);
        count += n;
        sum += n * parseFloat(item.dataset.price);
      });
      sum = Math.round(sum * 100) / 100;
      form.querySelector('[data-qr-count]').textContent = count;
      form.querySelector('[data-qr-total]').textContent = money.format(sum + Math.round(sum * rate * 100) / 100);
      form.querySelector('[data-qr-send]').disabled = count === 0;
    }
    form.addEventListener('click', function (e) {
      var b = e.target.closest('[data-step]');
      if (!b) return;
      var input = b.parentElement.querySelector('input');
      input.value = (parseInt(input.value, 10) || 0) + parseInt(b.dataset.step, 10);
      update();
    });
    form.addEventListener('input', update);
    form.addEventListener('submit', function () { form.querySelector('[data-qr-send]').disabled = true; });
    update();
  })();
  </script>
<?php endif; ?>

<?php booking_close(); ?>
</body>
</html>
