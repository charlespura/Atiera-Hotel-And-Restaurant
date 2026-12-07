<?php
/**
 * CORE2 Kitchen display. Dishes sent from the POS appear here, oldest first, grouped by order.
 *   kitchen.view: mark dishes Preparing and Ready. Servers see Ready dishes on the POS and mark them served.
 * The page refreshes itself every 20 seconds.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/site.php'; // CORE2 helpers + dish photos
hr_require('kitchen.view');

$outletId = hr_in('outlet');
if (hr_is_post()) {
    hr_csrf_check();
    $to = ['preparing' => ['New', 'Preparing'], 'ready' => ['Preparing', 'Ready'], 'ready_all' => [null, 'Ready']][hr_in('action')] ?? null;
    if ($to) {
        if (hr_in('action') === 'ready_all') {
            hr_exec("UPDATE rest_order_lines SET kitchen_status = 'Ready', ready_at = NOW() WHERE order_id = ? AND sent_at IS NOT NULL AND kitchen_status IN ('New', 'Preparing')", [hr_in('order_id')]);
        } else {
            hr_exec('UPDATE rest_order_lines SET kitchen_status = ?, ready_at = IF(? = \'Ready\', NOW(), ready_at) WHERE line_id = ? AND kitchen_status = ?', [$to[1], $to[1], hr_in('line_id'), $to[0]]);
        }
    }
    hr_redirect(hr_self(['outlet' => $outletId]));
}

$lines = hr_all("SELECT l.*, o.order_no, o.order_type, o.outlet_id, ou.name AS outlet, t.name AS table_name, rm.room_no
                   FROM rest_order_lines l JOIN rest_orders o ON o.order_id = l.order_id AND o.status = 'Open' JOIN rest_outlets ou ON ou.outlet_id = o.outlet_id
                   LEFT JOIN rest_tables t ON t.table_id = o.table_id LEFT JOIN hotel_reservations r ON r.reservation_id = o.reservation_id LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
                  WHERE l.sent_at IS NOT NULL AND l.kitchen_status IN ('New', 'Preparing', 'Ready')" . ($outletId !== '' ? ' AND o.outlet_id = ?' : '') . '
                  ORDER BY l.sent_at, l.created_at', $outletId !== '' ? [$outletId] : []);
$photos = site_menu_photo_urls(array_column($lines, 'menu_item_id'));
$tickets = [];
foreach ($lines as $l) {
    $tickets[$l['order_id']]['head'] = $l;
    $tickets[$l['order_id']]['lines'][] = $l;
}
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Kitchen Display'); ?><meta http-equiv="refresh" content="20"></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Kitchen Display'); ?>

<section class="hr-card">
  <div class="hr-card-title"><span>Kitchen display <small><?= count($lines) ?> dish(es) · refreshes every 20 seconds</small></span>
    <form method="get" class="hr-inline-form"><select class="hr-input" name="outlet" onchange="this.form.submit()" aria-label="Outlet"><option value="">All outlets</option><?= rest_outlet_options($outletId) ?></select></form></div>
  <div class="hr-grid hr-grid-3">
  <?php foreach ($tickets as $orderId => $ticket): $h = $ticket['head'];
      $age = (int) floor((time() - strtotime($h['sent_at'])) / 60); ?>
    <div class="hr-tile" style="display:block;border-left:4px solid <?= $age >= 15 ? 'var(--danger, #b42318)' : 'var(--accent, #2563eb)' ?>">
      <strong><?= hr_e($h['table_name'] ? 'Table ' . $h['table_name'] : ($h['room_no'] ? 'Room ' . $h['room_no'] : $h['order_type'])) ?> · <?= hr_e($h['order_no']) ?></strong>
      <span class="hr-muted"><?= hr_e($h['outlet']) ?> · <?= $age ?> min ago</span>
      <ul style="list-style:none;padding:0;margin:8px 0">
      <?php foreach ($ticket['lines'] as $l): ?>
        <li style="display:flex;justify-content:space-between;gap:8px;align-items:center;padding:4px 0;border-bottom:1px solid var(--border)">
          <span class="rest-dish"><?= site_dish_thumb($photos[$l['menu_item_id']] ?? null, $l['name'], 48) ?><span><strong><?= (int) $l['qty'] ?>×</strong> <?= hr_e($l['name']) ?><?= $l['qr_order_id'] ? ' <small class="hr-muted">QR</small>' : '' ?><?= $l['notes'] ? '<br><small style="color:var(--danger, #b42318)">' . hr_e($l['notes']) . '</small>' : '' ?></span></span>
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>"><input type="hidden" name="line_id" value="<?= hr_e($l['line_id']) ?>">
            <?php if ($l['kitchen_status'] === 'New'): ?><button class="ui-action" name="action" value="preparing">Start</button>
            <?php elseif ($l['kitchen_status'] === 'Preparing'): ?><button class="ui-action ui-action-approve" name="action" value="ready">Ready</button>
            <?php else: ?><?= hr_badge('Ready') ?><?php endif; ?></form></li>
      <?php endforeach; ?>
      </ul>
      <form method="post"><?= hr_csrf_field() ?><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>"><input type="hidden" name="order_id" value="<?= hr_e($orderId) ?>">
        <button class="ui-button ui-button-secondary" name="action" value="ready_all">All ready</button></form>
    </div>
  <?php endforeach; ?>
  </div>
  <?php if (!$tickets): ?><p class="hr-muted">No orders in the kitchen.</p><?php endif; ?>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
