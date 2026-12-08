<?php
/**
 * Status of a kiosk food order on the guest's own phone (no login). The kiosk shows a QR code with this link
 * (?o=<guest_token>, a random secret) after the order is sent: Received → Preparing → Ready → Served.
 */
require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
require_once dirname(__DIR__, 2) . '/app/Core1/Hotel/booking.php';
require_once dirname(__DIR__, 2) . '/app/Core2/Restaurant/qr-ordering.php';

$token = qr_clean_key(hr_in('o'));
$order = $token !== '' ? hr_one("SELECT q.*, o.name AS outlet FROM rest_qr_orders q JOIN rest_outlets o ON o.outlet_id = q.outlet_id
                                  WHERE q.guest_token = ? AND q.kiosk_id IS NOT NULL", [$token]) : null;
$status = $order ? qr_guest_status($order) : null;
$steps = ['Received', 'Preparing', 'Ready', $order && $order['order_type'] === 'Take-out' ? 'Picked up' : 'Served'];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php booking_head($order ? 'Order ' . $order['ref_no'] : 'Order', 'Follow your kiosk order at ATIERA Hotel & Restaurant.'); ?>
<?php if ($status && $status['step'] >= 0 && $status['step'] < 3): ?><meta http-equiv="refresh" content="20"><?php endif; ?>
<meta name="robots" content="noindex"></head>
<body class="site">
<?php booking_open(); ?>
<?php if (!$order): ?>
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Kiosk order</p>
    <h1>Order not found</h1>
    <p class="site-muted">The link may be incomplete. Please ask our staff, and show them your order number.</p>
  </section>
<?php else: ?>
  <section class="site-wrap site-panel site-narrow site-qr-status">
    <p class="site-eyebrow"><?= hr_e($order['order_type']) ?> · <?= hr_e($order['outlet']) ?></p>
    <h1><?= hr_e($status['label']) ?></h1>
    <div class="site-ticket"><span>Your order</span><strong><?= hr_e($order['ref_no']) ?></strong><small><?= hr_e((string) $order['guest_name']) ?> · sent <?= date('g:i A', strtotime($order['created_at'])) ?></small></div>
    <?php if ($status['step'] >= 0): ?>
      <ol class="site-qr-progress" aria-label="Order progress">
        <?php foreach ($steps as $i => $name): ?><li class="<?= $i < $status['step'] ? 'is-done' : ($i === $status['step'] ? 'is-now' : '') ?>"<?= $i === $status['step'] ? ' aria-current="step"' : '' ?>><?= hr_e($name) ?></li><?php endforeach; ?>
      </ol>
    <?php elseif ($order['reject_reason']): ?>
      <p class="site-qr-reason"><strong>From the restaurant:</strong> <?= hr_e($order['reject_reason']) ?></p>
    <?php endif; ?>
    <ul class="site-qr-lines">
      <?php foreach ($status['lines'] as $l): $void = ($l['kitchen_status'] ?? '') === 'Void'; ?>
        <li class="<?= $void ? 'is-void' : '' ?>"><span><b><?= (int) $l['qty'] ?>×</b> <?= hr_e($l['name']) ?><?= $l['notes'] ? '<br><small class="site-muted">' . hr_e($l['notes']) . '</small>' : '' ?></span>
          <span><?= hr_money((float) $l['qty'] * (float) $l['unit_price']) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <p class="site-muted site-small">Please pay at the counter and show your order number. Prices include VAT.
      <?= $status['step'] >= 0 && $status['step'] < 3 ? 'This page updates by itself.' : '' ?></p>
  </section>
<?php endif; ?>
<?php booking_close(); ?>
</body>
</html>
