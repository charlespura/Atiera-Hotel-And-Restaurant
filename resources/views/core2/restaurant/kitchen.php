<?php
/**
 * core2/restaurant/kitchen.php, drawn by app/Http/Controllers/Core2/Restaurant/KitchenController.php.
 *
 * Values from the controller: $lines, $outletId, $photos, $tickets.
 */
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
