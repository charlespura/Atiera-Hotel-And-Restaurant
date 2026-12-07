<?php
/**
 * CORE2 QR orders: digital room service and QR table ordering (docs/qr-ordering.md).
 *   pos.use:                    Incoming orders from the guests' phones. Accept adds the dishes to the table's
 *                               (or the room's) POS order and sends them to the kitchen display; reject needs a
 *                               reason the guest reads on their phone. The list refreshes every 20 seconds.
 *   table.manage, pos.supervise: QR codes to print for every table and hotel room, and a new code for one that
 *                               was lost or copied (the old printed code stops working).
 *                               Kiosks: the self-service touch screens (docs/kiosk.md). Each has a secret link;
 *                               its food orders arrive under Incoming like QR orders, paid at the counter.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/guest_kiosk.php'; // loads qr_ordering.php
hr_require_any('pos.use', 'table.manage', 'pos.supervise');

$me = hr_me();
$canTake = hr_can('pos.use');
$canCodes = hr_can('table.manage') || hr_can('pos.supervise');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'incoming'];
    try {
        if ($action === 'accept' || $action === 'reject') {
            hr_require('pos.use');
            $q = qr_order(hr_in('qr_order_id'));
            if (!$q) {
                throw new RuntimeException('QR order not found.');
            }
            if ($action === 'accept') {
                $orderId = qr_accept($q['qr_order_id'], $me, (int) hr_in('covers', '1'));
                hr_flash('success', $q['ref_no'] . ' accepted for ' . $q['place'] . ' and sent to the kitchen.');
                if (hr_in('open') === '1') {
                    hr_redirect(app_url('/restaurant/pos.php?outlet=' . rawurlencode($q['outlet_id']) . '&order=' . rawurlencode($orderId)));
                }
            } else {
                qr_reject($q['qr_order_id'], $me, hr_in('reason'));
                hr_flash('info', $q['ref_no'] . ' rejected. The guest sees your reason on their phone.');
            }
        } elseif ($action === 'new_code') {
            if (!$canCodes) {
                hr_require('table.manage');
            }
            $kind = hr_in('kind') === 'room' ? 'room' : 'table';
            [$table, $column] = $kind === 'room' ? ['hotel_rooms', 'room_id'] : ['rest_tables', 'table_id'];
            if (!hr_exec("UPDATE $table SET qr_key = ? WHERE $column = ?", [qr_new_key(), hr_in('id')])) {
                throw new RuntimeException('Not found.');
            }
            hr_audit('core2.qr_code.renew', ['kind' => $kind, 'id' => hr_in('id')]);
            hr_flash('success', 'New QR code made. Print it and replace the old one: the old code no longer works.');
            $back = ['tab' => 'codes', 'outlet' => hr_in('outlet')];
        } elseif (str_starts_with($action, 'kiosk_')) {
            if (!$canCodes) {
                hr_require('pos.supervise');
            }
            $back = ['tab' => 'kiosks'];
            $kioskId = hr_in('kiosk_id');
            $outletId = hr_in('outlet_id');
            if ($outletId !== '' && !hr_val('SELECT 1 FROM rest_outlets WHERE outlet_id = ? AND is_active = 1', [$outletId])) {
                throw new RuntimeException('Choose an active restaurant, or "No food orders".');
            }
            if ($action === 'kiosk_add' || $action === 'kiosk_edit') {
                $name = mb_substr(trim(hr_in('name')), 0, 80);
                $rooms = hr_in('takes_rooms') === '1' ? 1 : 0;
                if ($name === '') {
                    throw new RuntimeException('Give the kiosk a name, such as "Lobby kiosk".');
                }
                if ($outletId === '' && !$rooms) {
                    throw new RuntimeException('A kiosk must take food orders, room requests, or both.');
                }
                if ($action === 'kiosk_add') {
                    hr_exec(
                        'INSERT INTO guest_kiosks (kiosk_id, name, device_key, outlet_id, takes_rooms, created_by) VALUES (?, ?, ?, ?, ?, ?)',
                        [hr_uuid(), $name, qr_new_key(), $outletId ?: null, $rooms, $me['user_id']]
                    );
                    hr_flash('success', $name . ' added. Open its link on the kiosk screen.');
                } else {
                    hr_exec('UPDATE guest_kiosks SET name = ?, outlet_id = ?, takes_rooms = ? WHERE kiosk_id = ?', [$name, $outletId ?: null, $rooms, $kioskId]);
                    hr_flash('success', $name . ' saved.');
                }
                hr_audit('core2.kiosk.' . ($action === 'kiosk_add' ? 'add' : 'edit'), ['name' => $name, 'food' => $outletId !== '', 'rooms' => (bool) $rooms]);
            } elseif ($action === 'kiosk_key') {
                if (!hr_exec('UPDATE guest_kiosks SET device_key = ? WHERE kiosk_id = ?', [qr_new_key(), $kioskId])) {
                    throw new RuntimeException('Kiosk not found.');
                }
                hr_audit('core2.kiosk.new_link', ['kiosk_id' => $kioskId]);
                hr_flash('success', 'New link made. Open it on the kiosk: the old link no longer works.');
            } elseif ($action === 'kiosk_active') {
                $on = hr_in('on') === '1' ? 1 : 0;
                hr_exec('UPDATE guest_kiosks SET is_active = ? WHERE kiosk_id = ?', [$on, $kioskId]);
                hr_audit('core2.kiosk.' . ($on ? 'on' : 'off'), ['kiosk_id' => $kioskId]);
                hr_flash('info', $on ? 'Kiosk turned on.' : 'Kiosk turned off: its screen asks guests to see our staff.');
            } elseif ($action === 'kiosk_setting') {
                $setting = hr_in('setting') === 'kiosk_ai_enabled' ? 'kiosk_ai_enabled' : 'kiosk_enabled';
                $on = hr_in('on') === '1';
                hr_exec(
                    'INSERT INTO erp_settings (setting_key, value, description) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
                    [$setting, $on ? '1' : '0', $setting === 'kiosk_enabled' ? 'Kiosk: 1 lets the kiosks take orders and room requests, 0 pauses every kiosk' : 'Kiosk: 1 shows the AI helper, 0 hides it']
                );
                hr_audit('core2.' . $setting . '.' . ($on ? 'on' : 'off'));
                hr_flash('info', ($setting === 'kiosk_enabled' ? 'Kiosks are ' : 'The AI helper is ') . ($on ? 'on.' : 'off.'));
            }
        } elseif ($action === 'toggle') {
            if (!$canCodes) {
                hr_require('pos.supervise');
            }
            $on = hr_in('on') === '1';
            hr_exec(
                'INSERT INTO erp_settings (setting_key, value, description) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
                ['qr_ordering_enabled', $on ? '1' : '0', 'QR ordering: 1 lets guests order from the table and room QR codes, 0 turns it off']
            );
            hr_audit('core2.qr_ordering.' . ($on ? 'on' : 'off'));
            hr_flash($on ? 'success' : 'info', $on ? 'Guests can order by QR code again.' : 'QR ordering is off. Guests who scan a code are asked to call the staff.');
            $back = ['tab' => 'codes'];
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$pending = (int) hr_val("SELECT COUNT(*) FROM rest_qr_orders WHERE status = 'Pending'");
$tabs = [];
if ($canTake) {
    $tabs['incoming'] = ['Incoming', $pending];
}
if ($canCodes) {
    $tabs['codes'] = ['QR codes', null];
    $tabs['kiosks'] = ['Kiosks', null];
}
$tab = erp_current_tab($tabs);
$enabled = qr_enabled();
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('QR Orders | ' . $tabs[$tab][0]); ?>
<style>
  .qr-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 12px; }
  .qr-card { display: grid; gap: 6px; justify-items: center; padding: 14px; border: 1px solid var(--border); border-radius: 14px; text-align: center; break-inside: avoid; }
  .qr-card canvas, .qr-card img { width: 150px; height: 150px; image-rendering: pixelated; }
  .qr-card small { word-break: break-all; }
  .qr-ticket { display: block; border-left: 4px solid var(--warning, #b54708); }
  .qr-ticket ul { list-style: none; padding: 0; margin: 8px 0; }
  .qr-ticket li { display: flex; justify-content: space-between; gap: 8px; padding: 4px 0; border-bottom: 1px solid var(--border); }
  @media print {
    body * { visibility: hidden; }
    .qr-print, .qr-print * { visibility: visible; }
    .qr-print { position: absolute; left: 0; top: 0; width: 100%; }
    .qr-print .qr-no-print { display: none; }
    .qr-grid { grid-template-columns: repeat(3, 1fr); }
    .qr-card { border: 1px dashed #999; padding: 18px; }
  }
</style></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('QR Orders | ' . $tabs[$tab][0], 'core2_qr'); ?>

<?php if (!$enabled): ?><div class="hr-alert hr-alert-warning">QR ordering is off: guests who scan a code are asked to call the staff.<?= $canCodes ? ' Turn it on under QR codes.' : '' ?></div><?php endif; ?>

<?php if ($tab === 'kiosks'):
    $kiosks = hr_all('SELECT k.*, o.name AS outlet FROM guest_kiosks k LEFT JOIN rest_outlets o ON o.outlet_id = k.outlet_id ORDER BY k.is_active DESC, k.name');
    $kioskOn = guest_kiosk_enabled();
    $aiOn = guest_kiosk_ai_enabled();
    $outletChoices = ['' => 'No food orders'] + array_column(hr_all('SELECT outlet_id, name FROM rest_outlets WHERE is_active = 1 ORDER BY name'), 'name', 'outlet_id');
    $setting = static fn (string $key, bool $on, string $label): string => '<form method="post" class="hr-inline-form">' . hr_csrf_field()
        . '<input type="hidden" name="action" value="kiosk_setting"><input type="hidden" name="setting" value="' . $key . '"><input type="hidden" name="on" value="' . ($on ? '0' : '1') . '">'
        . '<button class="ui-button ui-button-secondary" type="submit">' . $label . '</button></form>'; ?>
  <section class="hr-card">
    <div class="hr-card-title"><span>Self-service kiosks</span>
      <span class="hr-inline-form"><?= $setting('kiosk_enabled', $kioskOn, $kioskOn ? 'Pause all kiosks' : 'Turn kiosks on') ?><?= $setting('kiosk_ai_enabled', $aiOn, $aiOn ? 'Turn AI helper off' : 'Turn AI helper on') ?></span></div>
    <?php if (!$kioskOn): ?><div class="hr-alert hr-alert-warning">All kiosks are paused: they ask guests to order at the counter.</div><?php endif; ?>
    <p class="hr-muted">A kiosk is a touch screen in the lobby or the restaurant. Guests order food (dine-in or take-out) or request a room, by touch or with the AI helper
      (it uses ATIERAbot's Groq key and can only fill the cart and the room form; the guest always taps Send). <strong>Nothing is paid at the kiosk.</strong>
      Food orders arrive under <em>Incoming</em>: accept them, then take the payment in the POS when the guest comes to the counter.
      Room requests arrive in Hotel → Reservations → Online requests. Open a kiosk's link once on its screen (full screen / kiosk mode); the screen remembers it.
      If a link was copied, make a new one: the old link stops working.</p>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Kiosk</th><th>Takes</th><th>Last seen</th><th>Link</th><th></th></tr></thead><tbody>
    <?php foreach ($kiosks as $k): $url = guest_kiosk_url($k['device_key']); ?>
      <tr><td data-label="Kiosk"><strong><?= hr_e($k['name']) ?></strong><br><?= hr_badge($k['is_active'] ? 'Active' : 'Inactive') ?></td>
        <td data-label="Takes"><?= $k['outlet'] ? 'Food · ' . hr_e($k['outlet']) : '' ?><?= $k['outlet'] && $k['takes_rooms'] ? '<br>' : '' ?><?= $k['takes_rooms'] ? 'Room requests' : '' ?></td>
        <td data-label="Last seen"><?= $k['last_seen_at'] ? hr_e(date('M j, g:i A', strtotime($k['last_seen_at']))) : '<span class="hr-muted">Never opened</span>' ?></td>
        <td data-label="Link"><a class="hr-link" href="<?= hr_e($url) ?>" target="_blank" rel="noopener">Open kiosk</a><br><small class="hr-muted" style="word-break:break-all"><?= hr_e($url) ?></small></td>
        <td data-label="">
          <details><summary class="ui-action">Edit</summary>
            <form method="post" class="hr-form" style="margin-top:8px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="kiosk_edit"><input type="hidden" name="kiosk_id" value="<?= hr_e($k['kiosk_id']) ?>">
              <label class="hr-field"><span>Name</span><input class="hr-input" name="name" maxlength="80" required value="<?= hr_e($k['name']) ?>"></label>
              <label class="hr-field"><span>Food orders cooked by</span><select class="hr-input" name="outlet_id"><?= hr_options_map($outletChoices, (string) $k['outlet_id']) ?></select></label>
              <label class="hr-field"><span><input type="checkbox" name="takes_rooms" value="1"<?= $k['takes_rooms'] ? ' checked' : '' ?>> Takes room requests</span></label>
              <button class="ui-button ui-button-primary" type="submit">Save</button></form>
          </details>
          <span class="hr-inline-form">
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="kiosk_active"><input type="hidden" name="kiosk_id" value="<?= hr_e($k['kiosk_id']) ?>"><input type="hidden" name="on" value="<?= $k['is_active'] ? '0' : '1' ?>">
              <button class="ui-action" type="submit"><?= $k['is_active'] ? 'Turn off' : 'Turn on' ?></button></form>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="kiosk_key"><input type="hidden" name="kiosk_id" value="<?= hr_e($k['kiosk_id']) ?>">
              <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Make a new link for <?= hr_e($k['name']) ?>? The kiosk stops working until you open the new link on it." data-ui-confirm-accept="New link">New link</button></form>
          </span></td></tr>
    <?php endforeach; ?>
    <?php if (!$kiosks) {
        echo hr_empty(5, 'No kiosks yet. Add one below.');
    } ?>
    </tbody></table></div>

    <div class="hr-section-title" style="margin-top:16px">Add a kiosk</div>
    <form method="post" class="hr-filters"><?= hr_csrf_field() ?><input type="hidden" name="action" value="kiosk_add">
      <label class="hr-muted">Name <input class="hr-input" name="name" maxlength="80" required placeholder="Lobby kiosk"></label>
      <label class="hr-muted">Food orders cooked by <select class="hr-input" name="outlet_id"><?= hr_options_map($outletChoices, (string) (array_keys($outletChoices)[1] ?? '')) ?></select></label>
      <label class="hr-muted"><input type="checkbox" name="takes_rooms" value="1" checked> Takes room requests</label>
      <button class="ui-button ui-button-primary" type="submit">Add kiosk</button>
    </form>
  </section>

<?php elseif ($tab === 'codes'):
    qr_fill_missing_keys();
    $outlets = hr_all('SELECT * FROM rest_outlets WHERE is_active = 1 ORDER BY name');
    $outletId = hr_in('outlet') ?: ($outlets[0]['outlet_id'] ?? '');
    $outletName = (string) hr_val('SELECT name FROM rest_outlets WHERE outlet_id = ?', [$outletId]);
    $tables = hr_all('SELECT table_id, name, seats, qr_key FROM rest_tables WHERE outlet_id = ? AND is_active = 1 ORDER BY name', [$outletId]);
    $rooms = hr_all('SELECT room_id, room_no, floor, qr_key FROM hotel_rooms WHERE is_active = 1 ORDER BY floor, room_no');
    $roomOutlet = qr_room_outlet();
    $show = hr_in('show') === 'rooms' ? 'rooms' : 'tables'; ?>
  <section class="hr-card qr-print">
    <div class="hr-card-title"><span>QR codes</span>
      <span class="hr-inline-form qr-no-print">
        <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="on" value="<?= $enabled ? '0' : '1' ?>">
          <button class="ui-button ui-button-secondary" type="submit"><?= $enabled ? 'Turn QR ordering off' : 'Turn QR ordering on' ?></button></form>
        <button class="ui-button ui-button-primary" type="button" onclick="window.print()">Print these codes</button>
      </span></div>
    <div class="qr-no-print">
      <form method="get" class="hr-filters"><input type="hidden" name="tab" value="codes">
        <label class="hr-muted">Show <select class="hr-input" name="show" onchange="this.form.submit()"><?= hr_options_map(['tables' => 'Restaurant tables', 'rooms' => 'Hotel rooms (room service)'], $show) ?></select></label>
        <?php if ($show === 'tables'): ?><label class="hr-muted">Outlet <select class="hr-input" name="outlet" onchange="this.form.submit()"><?= rest_outlet_options($outletId) ?></select></label><?php endif; ?>
      </form>
      <p class="hr-muted">Each code opens the menu on the guest's phone. Orders wait under Incoming until a server accepts them.
        <?= $show === 'rooms' ? 'Room orders are cooked by <strong>' . hr_e($roomOutlet['name'] ?? '—') . '</strong> and charged to the room; the guest confirms the last name on the booking first.' : '' ?>
        If a code is lost or copied, make a new one: the old code stops working.</p>
    </div>
    <div class="qr-grid">
    <?php $items = $show === 'rooms'
        ? array_map(static fn ($r) => ['id' => $r['room_id'], 'kind' => 'room', 'title' => 'Room ' . $r['room_no'], 'sub' => 'In-room dining · floor ' . (int) $r['floor'], 'key' => $r['qr_key']], $rooms)
        : array_map(static fn ($t) => ['id' => $t['table_id'], 'kind' => 'table', 'title' => 'Table ' . $t['name'], 'sub' => $outletName . ' · ' . (int) $t['seats'] . ' seats', 'key' => $t['qr_key']], $tables);
foreach ($items as $it): $url = qr_order_url($it['key']); ?>
      <div class="qr-card">
        <strong><?= hr_e($it['title']) ?></strong>
        <div data-qr="<?= hr_e($url) ?>" role="img" aria-label="QR code for <?= hr_e($it['title']) ?>"></div>
        <span>Scan to see the menu and order</span>
        <small class="hr-muted"><?= hr_e($it['sub']) ?></small>
        <span class="hr-inline-form qr-no-print">
          <a class="ui-action" href="<?= hr_e($url) ?>" target="_blank" rel="noopener">Open</a>
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="new_code"><input type="hidden" name="kind" value="<?= hr_e($it['kind']) ?>"><input type="hidden" name="id" value="<?= hr_e($it['id']) ?>"><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>">
            <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Make a new code for <?= hr_e($it['title']) ?>? The printed code stops working." data-ui-confirm-accept="New code">New code</button></form>
        </span>
      </div>
    <?php endforeach; ?>
    </div>
    <?php if (!$items): ?><p class="hr-muted"><?= $show === 'rooms' ? 'No hotel rooms yet.' : 'No tables in this outlet. Add them under Tables.' ?></p><?php endif; ?>
  </section>
  <script src="<?= hr_e(app_url('/assets/vendor/qrcode/qrcode-generator.js')) ?>"></script>
  <script>
  document.querySelectorAll('[data-qr]').forEach(function (box) {
    if (!window.qrcode) { box.textContent = box.dataset.qr; return; }
    var qr = qrcode(0, 'M');
    qr.addData(box.dataset.qr);
    qr.make();
    box.innerHTML = qr.createImgTag(5, 8);
    var img = box.querySelector('img');
    if (img) img.alt = box.getAttribute('aria-label');
  });
  </script>

<?php else:
    $orders = hr_all("SELECT q.*, o.name AS outlet, t.name AS table_name, rm.room_no, " . QR_PLACE_SQL . " AS place,
                             (SELECT ro.order_no FROM rest_orders ro WHERE ro.status = 'Open' AND ((q.table_id IS NOT NULL AND ro.table_id = q.table_id)
                                OR (q.reservation_id IS NOT NULL AND ro.reservation_id = q.reservation_id AND ro.order_type = 'Room service' AND ro.outlet_id = q.outlet_id)) LIMIT 1) AS open_order
                        FROM rest_qr_orders q JOIN rest_outlets o ON o.outlet_id = q.outlet_id
                        LEFT JOIN rest_tables t ON t.table_id = q.table_id LEFT JOIN hotel_rooms rm ON rm.room_id = q.room_id
                       WHERE q.status = 'Pending' ORDER BY q.created_at");
    $done = hr_all("SELECT q.ref_no, q.status, q.order_type, q.subtotal, q.reject_reason, q.created_at, q.handled_at, q.order_id, q.outlet_id, o.name AS outlet,
                           " . QR_PLACE_SQL . " AS place
                      FROM rest_qr_orders q JOIN rest_outlets o ON o.outlet_id = q.outlet_id
                      LEFT JOIN rest_tables t ON t.table_id = q.table_id LEFT JOIN hotel_rooms rm ON rm.room_id = q.room_id
                     WHERE q.status <> 'Pending' AND q.created_at >= CURDATE() ORDER BY q.created_at DESC LIMIT 100"); ?>
  <section class="hr-card">
    <div class="hr-card-title"><span>QR orders <small><?= count($orders) ?> waiting · refreshes every 20 seconds</small></span></div>
    <div class="hr-grid hr-grid-3" data-qr-incoming>
    <?php $photos = $orders ? site_menu_photo_urls(array_column(hr_all("SELECT DISTINCT l.menu_item_id FROM rest_qr_order_lines l JOIN rest_qr_orders q ON q.qr_order_id = l.qr_order_id WHERE q.status = 'Pending'"), 'menu_item_id')) : [];
    foreach ($orders as $q): $lines = qr_order_lines($q['qr_order_id']);
        $age = (int) floor((time() - strtotime($q['created_at'])) / 60);
        $totals = qr_totals($lines, $q['order_type']);
        $place = $q['place'];
        $kiosk = $q['kiosk_id'] !== null; ?>
      <div class="hr-tile qr-ticket" style="<?= $age >= 5 ? 'border-left-color:var(--danger, #b42318)' : '' ?>">
        <strong><?= hr_e($place) ?> · <?= hr_e($q['ref_no']) ?></strong>
        <span class="hr-muted"><?= hr_e($q['outlet'] === $q['order_type'] ? $q['outlet'] : $q['outlet'] . ' · ' . $q['order_type']) ?> · <?= $age ?> min ago<?= $q['guest_name'] ? ' · ' . hr_e($q['guest_name']) : '' ?></span>
        <ul>
        <?php foreach ($lines as $l): ?>
          <li><span class="rest-dish"><?= site_dish_thumb($photos[$l['menu_item_id']] ?? null, $l['name'], 36) ?><span><strong><?= (int) $l['qty'] ?>×</strong> <?= hr_e($l['name']) ?><?= $l['notes'] ? '<br><small style="color:var(--danger, #b42318)">' . hr_e($l['notes']) . '</small>' : '' ?></span></span><span><?= hr_money((float) $l['qty'] * (float) $l['unit_price']) ?></span></li>
        <?php endforeach; ?>
        </ul>
        <?php if ($q['note']): ?><p style="margin:4px 0"><small>Note: <?= hr_e($q['note']) ?></small></p><?php endif; ?>
        <p style="margin:4px 0"><strong><?= hr_money($totals['total']) ?></strong> <small class="hr-muted"><?= $totals['service_charge'] > 0 ? 'with service charge ' . hr_money($totals['service_charge']) : 'VAT included' ?></small></p>
        <p class="hr-muted" style="margin:4px 0"><small><?= $kiosk ? 'Opens a new bill · ' . hr_e($q['order_type']) . ' · the guest pays at the counter' : ($q['open_order'] ? 'Adds to open bill ' . hr_e($q['open_order']) : 'Opens a new bill' . ($q['order_type'] === 'Room service' ? ' (charge to room in the POS)' : '')) ?></small></p>
        <form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="action" value="accept"><input type="hidden" name="qr_order_id" value="<?= hr_e($q['qr_order_id']) ?>">
          <?php if (!$q['open_order'] && $q['order_type'] === 'Dine-in'): // kiosk dine-in too: no table, but the number of guests?><input class="hr-input" type="number" name="covers" min="1" max="60" value="2" style="width:70px" aria-label="Guests at the table"><?php endif; ?>
          <button class="ui-action ui-action-approve" type="submit">Accept and send to kitchen</button>
          <button class="ui-action" type="submit" name="open" value="1">Accept and open bill</button></form>
        <form method="post" class="hr-inline-form" style="flex-wrap:wrap;margin-top:6px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="qr_order_id" value="<?= hr_e($q['qr_order_id']) ?>">
          <input class="hr-input" name="reason" maxlength="255" required placeholder="Reason for the guest, e.g. sold out" aria-label="Reason for the guest">
          <button class="ui-action ui-action-delete" type="submit">Reject</button></form>
      </div>
    <?php endforeach; ?>
    </div>
    <?php if (!$orders): ?><p class="hr-muted">No QR orders waiting.</p><?php endif; ?>

    <div class="hr-section-title" style="margin-top:16px">Handled today</div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Order</th><th>Where</th><th class="hr-num">Dishes</th><th>Status</th><th>Handled</th></tr></thead><tbody>
    <?php foreach ($done as $d): ?>
      <tr><td data-label="Order"><?= hr_e($d['ref_no']) ?><br><small class="hr-muted">Sent <?= date('g:i A', strtotime($d['created_at'])) ?></small></td>
        <td data-label="Where"><?= hr_e($d['place']) ?><br><small class="hr-muted"><?= hr_e($d['outlet']) ?></small></td>
        <td data-label="Dishes" class="hr-num"><?= hr_money($d['subtotal']) ?></td>
        <td data-label="Status"><?= hr_badge($d['status']) ?><?= $d['reject_reason'] ? '<br><small class="hr-muted">' . hr_e($d['reject_reason']) . '</small>' : '' ?></td>
        <td data-label="Handled"><?= $d['handled_at'] ? date('g:i A', strtotime($d['handled_at'])) : '—' ?><?= $d['order_id'] && hr_can('pos.use') ? '<br><a class="hr-link" href="' . hr_e(app_url('/restaurant/pos.php?outlet=' . rawurlencode($d['outlet_id']) . '&order=' . rawurlencode($d['order_id']))) . '">Open bill</a>' : '' ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$done) {
        echo hr_empty(5, 'Nothing handled today.');
    } ?>
    </tbody></table></div>
  </section>
  <script>
  // Refresh for new orders every 20 seconds, but never while someone is typing a reason or covers.
  setInterval(function () {
    var a = document.activeElement;
    var typing = a && (a.tagName === 'INPUT' || a.tagName === 'TEXTAREA' || a.tagName === 'SELECT');
    var filled = Array.prototype.some.call(document.querySelectorAll('[data-qr-incoming] input[name=reason]'), function (i) { return i.value.trim() !== ''; });
    if (!typing && !filled) window.location.reload();
  }, 20000);
  </script>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
