<?php
/**
 * LOG1 Warehouse and inventory (weighted average cost).
 *   inventory.view:     stock levels per storeroom and the movement log.
 *   inventory.request:  departments request items from a storeroom (issue slip).
 *   inventory.manage:   issue requests, add items, opening stock, counts, write-offs and transfers.
 * Every stock change goes through log_stock_move(); every change in value is posted to FIN:
 *   issue        Dr department expense (by item category)   Cr inventory
 *   count/spoil  Dr/Cr 5910 Inventory losses and adjustments  Cr/Dr inventory
 *   opening      Dr inventory                               Cr 3000 Owner's capital
 * Deliveries are received on purchase orders (orders.php).
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/log1.php';
hr_require_any('inventory.view', 'inventory.request', 'inventory.manage');

$me = hr_me();
$canManage = hr_can('inventory.manage');
$formError = '';
$formValues = [];
$formItemId = '';

function sreq_load(string $id): ?array
{
    return hr_one("SELECT r.*, d.name AS department_name, s.name AS storeroom, CONCAT(e.first_name, ' ', e.last_name) AS requester, e.user_id AS requester_user_id
                     FROM stock_requests r JOIN storerooms s ON s.storeroom_id = r.storeroom_id LEFT JOIN departments d ON d.department_id = r.department_id
                     LEFT JOIN employees e ON e.employee_id = r.employee_id WHERE r.request_id = ?", [$id]);
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'stock'];
    if ($action === 'item_save') {
        $formItemId = hr_in('item_id');
        foreach (['name', 'sku', 'category', 'unit', 'reorder_level', 'is_active'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
    }
    try {
        if ($action === 'request') {
            hr_require('inventory.request');
            [$departmentId] = erp_department_for('inventory.request');
            $storeroom = hr_one('SELECT * FROM storerooms WHERE storeroom_id = ? AND is_active = 1', [hr_in('storeroom_id')]);
            $purpose = mb_substr(hr_in('purpose'), 0, 255);
            if (!$me['employee_id'] || !$departmentId) {
                throw new RuntimeException('Your account needs an employee record and department to request items.');
            }
            if (!$storeroom || $purpose === '') {
                throw new RuntimeException('Choose the storeroom and write what the items are for.');
            }
            $lines = [];
            foreach (array_slice(erp_rows('lines', ['item_id', 'qty']), 0, 15) as $row) {
                $qty = erp_number($row['qty']);
                if ($row['item_id'] === '' || $qty <= 0) {
                    continue;
                }
                if (!hr_val('SELECT 1 FROM inventory_items WHERE item_id = ? AND is_active = 1', [$row['item_id']])) {
                    throw new RuntimeException('One of the items is no longer active.');
                }
                $lines[$row['item_id']] = ($lines[$row['item_id']] ?? 0) + $qty;
            }
            if (!$lines) {
                throw new RuntimeException('Add at least one item and quantity.');
            }
            $id = hr_uuid();
            $no = erp_tx(static function () use ($id, $departmentId, $me, $storeroom, $purpose, $lines) {
                $no = erp_next_no('SR');
                hr_exec('INSERT INTO stock_requests (request_id, request_no, department_id, employee_id, storeroom_id, purpose) VALUES (?, ?, ?, ?, ?, ?)',
                    [$id, $no, $departmentId, $me['employee_id'], $storeroom['storeroom_id'], $purpose]);
                foreach ($lines as $itemId => $qty) {
                    hr_exec('INSERT INTO stock_request_lines (line_id, request_id, item_id, qty_requested) VALUES (?, ?, ?, ?)', [hr_uuid(), $id, $itemId, $qty]);
                }
                return $no;
            });
            hr_notify_permission('inventory.manage', null, 'stock_requests', $id, 'Items requested', $me['name'] . " requested items from " . $storeroom['name'] . " ($no): $purpose.");
            hr_flash('success', "$no sent to the storeroom.");
            $back = ['tab' => 'requests', 'id' => $id];
        }

        if (in_array($action, ['issue', 'reject', 'cancel'], true)) {
            $req = sreq_load(hr_in('request_id'));
            $back = ['tab' => 'requests', 'id' => hr_in('request_id')];
            if (!$req || !in_array($req['status'], ['Pending', 'Partially issued'], true)) {
                throw new RuntimeException('This request is closed.');
            }
            if ($action === 'cancel') {
                if ($req['employee_id'] !== $me['employee_id'] || $req['status'] !== 'Pending') {
                    throw new RuntimeException('Only the requester can cancel a request that has not been issued.');
                }
                hr_exec("UPDATE stock_requests SET status = 'Cancelled' WHERE request_id = ?", [$req['request_id']]);
                hr_flash('info', $req['request_no'] . ' cancelled.');
            } elseif ($action === 'reject') {
                hr_require('inventory.manage');
                $note = mb_substr(hr_in('note'), 0, 500);
                if ($note === '') {
                    throw new RuntimeException('Write why the request is rejected.');
                }
                hr_exec("UPDATE stock_requests SET status = 'Rejected', reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE request_id = ?", [$me['user_id'], $note, $req['request_id']]);
                hr_audit('log1.stock_request.reject', ['request_no' => $req['request_no'], 'note' => $note]);
                if ($req['requester_user_id']) {
                    hr_notify('employee', $req['requester_user_id'], null, 'stock_requests', $req['request_id'], $req['request_no'] . ' rejected', "Reason: $note");
                }
                hr_flash('info', $req['request_no'] . ' rejected.');
            } else {
                hr_require('inventory.manage');
                $close = !empty($_POST['close']);
                $issued = erp_tx(static function () use ($req, $close, $me) {
                    $lines = hr_all('SELECT l.*, i.name, i.unit, i.category FROM stock_request_lines l JOIN inventory_items i ON i.item_id = l.item_id WHERE l.request_id = ?', [$req['request_id']]);
                    $values = [];
                    $batch = hr_uuid();
                    foreach ($lines as $line) {
                        $qty = erp_number((string) ($_POST['issue'][$line['line_id']] ?? ''));
                        $left = (float) $line['qty_requested'] - (float) $line['qty_issued'];
                        if ($qty > $left + 0.0005) {
                            throw new RuntimeException($line['name'] . ': only ' . log_qty($left) . ' ' . $line['unit'] . ' still requested.');
                        }
                        if ($qty <= 0) {
                            continue;
                        }
                        $value = log_stock_move($line['item_id'], $req['storeroom_id'], -$qty, null,
                            ['type' => 'Issue', 'ref_type' => 'stock_requests', 'ref_id' => $req['request_id'], 'ref_no' => $req['request_no'], 'department_id' => $req['department_id'], 'note' => $req['purpose']]);
                        hr_exec('UPDATE stock_request_lines SET qty_issued = qty_issued + ? WHERE line_id = ?', [$qty, $line['line_id']]);
                        $values[] = [$line['category'], $value];
                    }
                    if (!$values) {
                        throw new RuntimeException('Enter a quantity to issue for at least one item.');
                    }
                    log_post_issue('Stock issue', $batch, $req['department_id'], $req['request_no'] . ' issued to ' . $req['department_name'], $values);
                    $open = (int) hr_val('SELECT COUNT(*) FROM stock_request_lines WHERE request_id = ? AND qty_issued + 0.0005 < qty_requested', [$req['request_id']]);
                    hr_exec('UPDATE stock_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE request_id = ?',
                        [$open && !$close ? 'Partially issued' : 'Issued', $me['user_id'], $req['request_id']]);
                    return array_sum(array_column($values, 1));
                });
                hr_audit('log1.stock_request.issue', ['request_no' => $req['request_no'], 'value' => $issued]);
                if ($req['requester_user_id']) {
                    hr_notify('employee', $req['requester_user_id'], null, 'stock_requests', $req['request_id'], $req['request_no'] . ' issued', 'Your items are ready at ' . $req['storeroom'] . '.');
                }
                hr_flash('success', $req['request_no'] . ' issued (' . hr_money($issued) . ' charged to ' . $req['department_name'] . ').');
            }
        }

        if ($action === 'item_save') {
            hr_require('inventory.manage');
            $back = ['tab' => 'items'];
            $id = hr_in('item_id');
            $name = mb_substr(hr_in('name'), 0, 160);
            $sku = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', hr_in('sku')));
            if ($name === '') {
                throw new RuntimeException('Enter the item name.');
            }
            if (hr_val('SELECT 1 FROM inventory_items WHERE name = ? AND item_id <> ?', [$name, $id])) {
                throw new RuntimeException('An item with that name already exists.');
            }
            if ($sku !== '' && hr_val('SELECT 1 FROM inventory_items WHERE sku = ? AND item_id <> ?', [$sku, $id])) {
                throw new RuntimeException('That SKU is already used.');
            }
            $values = [$name, in_array(hr_in('category'), LOG_ITEM_CATEGORIES, true) ? hr_in('category') : 'Other', mb_substr(hr_in('unit'), 0, 16) ?: 'pc',
                max(0, hr_num('reorder_level')), hr_in('is_active') === '0' ? 0 : 1];
            if ($id !== '' && hr_val('SELECT 1 FROM inventory_items WHERE item_id = ?', [$id])) {
                hr_exec('UPDATE inventory_items SET name = ?, category = ?, unit = ?, reorder_level = ?, is_active = ?' . ($sku !== '' ? ', sku = ?' : '') . ' WHERE item_id = ?',
                    $sku !== '' ? [...$values, $sku, $id] : [...$values, $id]);
            } else {
                hr_exec('INSERT INTO inventory_items (name, category, unit, reorder_level, is_active, item_id, sku) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$values, hr_uuid(), $sku ?: erp_next_no('ITM')]);
            }
            hr_flash('success', 'Item saved.');
        }

        if ($action === 'adjust') {
            hr_require('inventory.manage');
            $back = ['tab' => 'adjust'];
            $item = hr_one('SELECT * FROM inventory_items WHERE item_id = ? AND is_active = 1', [hr_in('item_id')]);
            $room = hr_one('SELECT * FROM storerooms WHERE storeroom_id = ? AND is_active = 1', [hr_in('storeroom_id')]);
            $kind = hr_in('kind');
            $reason = mb_substr(hr_in('reason'), 0, 255);
            if (!$item || !$room || !in_array($kind, ['count', 'opening', 'writeoff', 'transfer'], true)) {
                throw new RuntimeException('Choose the item, storeroom and type of change.');
            }
            if ($reason === '') {
                throw new RuntimeException('Write the reason (for example: month-end count, spoiled, opening balance).');
            }
            [$inventoryAccount] = log_item_accounts($item['category']);
            $onHand = (float) (hr_val('SELECT qty FROM inventory_stock WHERE item_id = ? AND storeroom_id = ?', [$item['item_id'], $room['storeroom_id']]) ?? 0);
            $message = erp_tx(static function () use ($kind, $item, $room, $reason, $inventoryAccount, $onHand, $me) {
                $ref = ['type' => 'Adjustment', 'ref_type' => 'count', 'note' => $reason];
                $today = date('Y-m-d');
                $sourceId = hr_uuid();
                if ($kind === 'opening') {
                    $qty = erp_number(hr_in('qty'));
                    $cost = erp_number(hr_in('unit_cost'));
                    if ($qty <= 0 || $cost <= 0) {
                        throw new RuntimeException('Enter the opening quantity and unit cost.');
                    }
                    $value = log_stock_move($item['item_id'], $room['storeroom_id'], $qty, $cost, ['type' => 'Receive', 'ref_type' => 'opening'] + $ref);
                    fin_post('Opening stock', $sourceId, $today, 'Opening stock: ' . $item['name'], [fin_dr($inventoryAccount, $value), fin_cr('3000', $value, null, 'Opening balance')], 'Posted', $me['user_id']);
                    return 'Opening stock of ' . log_qty($qty) . ' ' . $item['unit'] . ' added (' . hr_money($value) . ').';
                }
                if ($kind === 'transfer') {
                    $to = hr_one('SELECT * FROM storerooms WHERE storeroom_id = ? AND is_active = 1', [hr_in('to_storeroom_id')]);
                    $qty = erp_number(hr_in('qty'));
                    if (!$to || $to['storeroom_id'] === $room['storeroom_id'] || $qty <= 0) {
                        throw new RuntimeException('Choose a different storeroom to move to, and the quantity.');
                    }
                    log_stock_move($item['item_id'], $room['storeroom_id'], -$qty, null, ['type' => 'Transfer', 'note' => 'To ' . $to['name'] . ': ' . $reason]);
                    log_stock_move($item['item_id'], $to['storeroom_id'], $qty, (float) $item['avg_cost'], ['type' => 'Transfer', 'note' => 'From ' . $room['name'] . ': ' . $reason]);
                    return log_qty($qty) . ' ' . $item['unit'] . ' moved to ' . $to['name'] . '.';
                }
                $diff = $kind === 'count' ? round(max(0, hr_num('counted')) - $onHand, 3) : -erp_number(hr_in('qty'));
                if (abs($diff) < 0.0005) {
                    return $kind === 'count' ? 'The count matches the system. Nothing to change.' : throw new RuntimeException('Enter the quantity to write off.');
                }
                $value = log_stock_move($item['item_id'], $room['storeroom_id'], $diff, $diff > 0 ? (float) $item['avg_cost'] : null, $ref);
                $lines = $diff > 0
                    ? [fin_dr($inventoryAccount, $value), fin_cr('5910', $value, $room['department_id'], $reason)]
                    : [fin_dr('5910', $value, $room['department_id'], $reason), fin_cr($inventoryAccount, $value)];
                fin_post($kind === 'count' ? 'Stock count' : 'Stock write-off', $sourceId, $today, ($kind === 'count' ? 'Stock count: ' : 'Write-off: ') . $item['name'] . ' (' . $room['name'] . ')', $lines, 'Posted', $me['user_id']);
                return ($diff > 0 ? 'Added ' : 'Removed ') . log_qty(abs($diff)) . ' ' . $item['unit'] . ' (' . hr_money($value) . ').';
            });
            hr_audit('log1.stock.' . $kind, ['item' => $item['name'], 'storeroom' => $room['name'], 'reason' => $reason]);
            hr_flash('success', $message);
        }
    } catch (RuntimeException $error) {
        if ($action === 'item_save') $formError = $error->getMessage();
        else hr_flash('danger', $error->getMessage());
    }
    if ($action !== 'item_save' || $formError === '') hr_redirect(hr_self($back));
}

$tabs = ['stock' => ['Stock levels', null]];
if (hr_can('inventory.request') || $canManage) {
    $tabs['requests'] = ['Requests', $canManage ? (int) hr_val("SELECT COUNT(*) FROM stock_requests WHERE status IN ('Pending', 'Partially issued')") : null];
}
if ($canManage) {
    $tabs['items'] = ['Items', null];
    $tabs['adjust'] = ['Counts and adjustments', null];
}
$tabs['movements'] = ['Movement log', null];
$tab = erp_current_tab($tabs);

/* Movement log rows: server-side DataTables (app/Support/datatables.php), one page at a time, no row cap. */
require_once APP_ROOT . '/app/Support/datatables.php';
if ($tab === 'movements' && hr_dt_requested()) {
    $itemFilter = hr_get('item');
    hr_dt_send(hr_dt_query(
        'm.created_at, m.type, m.qty, m.total_cost, m.ref_no, m.note, i.name, i.unit, s.name AS storeroom, d.name AS department_name, u.username',
        'stock_movements m JOIN inventory_items i ON i.item_id = m.item_id JOIN storerooms s ON s.storeroom_id = m.storeroom_id
           LEFT JOIN departments d ON d.department_id = m.department_id LEFT JOIN users u ON u.user_id = m.created_by',
        $itemFilter !== '' ? 'm.item_id = ?' : '',
        $itemFilter !== '' ? [$itemFilter] : [],
        [
            ['order' => 'm.created_at', 'search' => 'u.username'],
            ['order' => 'i.name', 'search' => "CONCAT_WS(' ', i.name, i.sku)"],
            ['order' => 's.name', 'search' => 's.name'],
            ['order' => 'm.type', 'search' => 'm.type'],
            ['order' => 'm.qty', 'search' => null],
            ['order' => 'm.total_cost', 'search' => null],
            ['order' => 'm.ref_no', 'search' => "CONCAT_WS(' ', m.ref_no, d.name, m.note)"],
        ],
        'm.created_at DESC',
        static fn (array $m): array => [
            hr_datetime($m['created_at']) . '<br><small class="hr-muted">' . hr_e($m['username'] ?? '') . '</small>',
            hr_e($m['name']),
            hr_e($m['storeroom']),
            hr_e($m['type']),
            '<span style="color:' . ((float) $m['qty'] < 0 ? 'var(--danger, #b42318)' : 'inherit') . '">' . ((float) $m['qty'] > 0 ? '+' : '') . log_qty($m['qty']) . ' ' . hr_e($m['unit']) . '</span>',
            hr_money($m['total_cost']),
            hr_e(trim(($m['ref_no'] ?? '') . ' ' . ($m['department_name'] ? '· ' . $m['department_name'] : ''))) . ($m['note'] ? '<br><small class="hr-muted">' . hr_e($m['note']) . '</small>' : ''),
        ],
        'stock_movements m'
    ));
}
$rooms = hr_all('SELECT storeroom_id, name FROM storerooms WHERE is_active = 1 ORDER BY name');
$category = in_array(hr_get('category'), LOG_ITEM_CATEGORIES, true) ? hr_get('category') : '';
$q = mb_substr(hr_get('q'), 0, 80);
$low = hr_get('low') === '1';
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Inventory | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Inventory | ' . $tabs[$tab][0], 'log1_inventory'); ?>

<?php if ($tab === 'stock'):
    $stock = [];
    foreach (hr_all('SELECT item_id, storeroom_id, qty FROM inventory_stock') as $s) {
        $stock[$s['item_id']][$s['storeroom_id']] = (float) $s['qty'];
    }
    $where = ['i.is_active = 1'];
    $params = [];
    if ($category !== '') { $where[] = 'i.category = ?'; $params[] = $category; }
    if ($q !== '') { $where[] = '(i.name LIKE ? OR i.sku LIKE ?)'; array_push($params, "%$q%", "%$q%"); }
    $items = hr_all('SELECT * FROM inventory_items i WHERE ' . implode(' AND ', $where) . ' ORDER BY i.category, i.name', $params);
    $lowItems = log_low_stock();
    $totalValue = 0.0; ?>
  <section class="hr-card">
    <div class="hr-card-title"><span>Inventory</span>
      <?php if ($lowItems && hr_can('purchase.request')): ?><small><a class="ui-button ui-button-secondary" href="<?= hr_e(app_url('/logistics/requests.php?prefill=low')) ?>">Request purchase of <?= count($lowItems) ?> low-stock item(s)</a></small><?php endif; ?></div>
    <form method="get" class="hr-filters" style="margin-bottom:12px"><input type="hidden" name="tab" value="stock">
      <select class="hr-input" name="category" onchange="this.form.submit()" aria-label="Category"><?= hr_options(LOG_ITEM_CATEGORIES, $category, true, 'All categories') ?></select>
      <input class="hr-input" type="search" name="q" value="<?= hr_e($q) ?>" placeholder="Search item or SKU" aria-label="Search items">
      <label class="hr-check"><input type="checkbox" name="low" value="1" <?= $low ? 'checked' : '' ?> onchange="this.form.submit()"> Low stock only</label>
    </form>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Item</th>
      <?php foreach ($rooms as $room): ?><th class="hr-num"><?= hr_e($room['name']) ?></th><?php endforeach; ?>
      <th class="hr-num">Total</th><th class="hr-num">Avg. cost</th><th class="hr-num">Value</th></tr></thead><tbody>
    <?php foreach ($items as $item): $total = array_sum($stock[$item['item_id']] ?? []); $isLow = (float) $item['reorder_level'] > 0 && $total <= (float) $item['reorder_level'];
        if ($low && !$isLow) continue; $value = $total * (float) $item['avg_cost']; $totalValue += $value; ?>
      <tr><td data-label="Item"><strong><?= hr_e($item['name']) ?></strong> <?= $total <= 0 ? hr_badge('Out of stock') : ($isLow ? hr_badge('Low stock') : '') ?><br><small class="hr-muted"><?= hr_e($item['sku']) ?> · <?= hr_e($item['category']) ?> · reorder at <?= log_qty($item['reorder_level']) ?> <?= hr_e($item['unit']) ?></small></td>
        <?php foreach ($rooms as $room): ?><td data-label="<?= hr_e($room['name']) ?>" class="hr-num"><?= isset($stock[$item['item_id']][$room['storeroom_id']]) ? log_qty($stock[$item['item_id']][$room['storeroom_id']]) : '—' ?></td><?php endforeach; ?>
        <td data-label="Total" class="hr-num"><strong><?= log_qty($total) ?></strong> <?= hr_e($item['unit']) ?></td>
        <td data-label="Avg. cost" class="hr-num"><?= hr_money($item['avg_cost']) ?></td><td data-label="Value" class="hr-num"><?= hr_money($value) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$items) echo hr_empty(count($rooms) + 4, 'No items yet.' . ($canManage ? ' Add them on the Items tab.' : '')); ?>
    </tbody><tfoot><tr><th colspan="<?= count($rooms) + 3 ?>">Stock value at average cost</th><th class="hr-num"><?= hr_money($totalValue) ?></th></tr></tfoot></table></div>
  </section>

<?php elseif ($tab === 'requests'):
    $view = hr_get('id') !== '' ? sreq_load(hr_get('id')) : null;
    if ($view && !$canManage && !hr_can('inventory.request', hr_target($view))) {
        $view = null;
    }
    [$w, $p] = $canManage ? ['1 = 1', []] : erp_scope_where('inventory.request', 'r');
    $requests = hr_all("SELECT r.*, d.name AS department_name, s.name AS storeroom, CONCAT(e.first_name, ' ', e.last_name) AS requester
                          FROM stock_requests r JOIN storerooms s ON s.storeroom_id = r.storeroom_id LEFT JOIN departments d ON d.department_id = r.department_id
                          LEFT JOIN employees e ON e.employee_id = r.employee_id WHERE $w
                         ORDER BY FIELD(r.status, 'Pending', 'Partially issued') DESC, r.created_at DESC", $p); ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title">Inventory</div>
      <?php if ($view): $lines = hr_all('SELECT l.*, i.name, i.unit, COALESCE(st.qty, 0) AS on_hand FROM stock_request_lines l JOIN inventory_items i ON i.item_id = l.item_id
                                             LEFT JOIN inventory_stock st ON st.item_id = l.item_id AND st.storeroom_id = ? WHERE l.request_id = ?', [$view['storeroom_id'], $view['request_id']]); ?>
        <p><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'requests'])) ?>">← All requests</a></p>
        <div class="hr-section-title"><?= hr_e($view['request_no']) ?> <?= hr_badge($view['status']) ?> <small class="hr-muted"><?= hr_e($view['department_name']) ?> · <?= hr_e($view['requester']) ?> · <?= hr_e($view['storeroom']) ?></small></div>
        <p><?= hr_e($view['purpose']) ?><?= $view['review_note'] ? '<br><small class="hr-muted">Note: ' . hr_e($view['review_note']) . '</small>' : '' ?></p>
        <form method="post"><?= hr_csrf_field() ?><input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>">
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Item</th><th class="hr-num">Requested</th><th class="hr-num">Issued</th><th class="hr-num">On hand</th><?= $canManage ? '<th>Issue now</th>' : '' ?></tr></thead><tbody>
        <?php foreach ($lines as $l): $left = (float) $l['qty_requested'] - (float) $l['qty_issued']; ?>
          <tr><td data-label="Item"><?= hr_e($l['name']) ?></td><td data-label="Requested" class="hr-num"><?= log_qty($l['qty_requested']) ?> <?= hr_e($l['unit']) ?></td>
            <td data-label="Issued" class="hr-num"><?= log_qty($l['qty_issued']) ?></td><td data-label="On hand" class="hr-num"><?= log_qty($l['on_hand']) ?></td>
            <?php if ($canManage): ?><td data-label="Issue now"><?php if ($left > 0.0005 && in_array($view['status'], ['Pending', 'Partially issued'], true)): ?><input class="hr-input" type="number" name="issue[<?= hr_e($l['line_id']) ?>]" min="0" step="0.001" max="<?= hr_e(log_qty($left)) ?>" value="<?= hr_e(log_qty(min($left, (float) $l['on_hand']))) ?>" style="width:110px" aria-label="Quantity to issue"><?php endif; ?></td><?php endif; ?></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php if (in_array($view['status'], ['Pending', 'Partially issued'], true)): ?>
          <div class="hr-actions" style="margin-top:12px">
          <?php if ($canManage): ?>
            <label class="hr-check"><input type="checkbox" name="close" value="1"> Close the request after this issue (the rest is not available)</label>
            <button class="ui-button ui-button-primary" name="action" value="issue">Issue items</button>
            <input class="hr-input" name="note" maxlength="500" placeholder="Reason (to reject)" aria-label="Reject reason">
            <button class="ui-button ui-button-secondary" name="action" value="reject">Reject</button>
          <?php elseif ($view['employee_id'] === $me['employee_id'] && $view['status'] === 'Pending'): ?>
            <button class="ui-action ui-action-delete" name="action" value="cancel">Cancel request</button>
          <?php endif; ?>
          </div>
        <?php endif; ?>
        </form>
      <?php else: ?>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Request</th><th>Department</th><th>Storeroom</th><th>Purpose</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($requests as $r): ?>
          <tr><td data-label="Request"><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'requests', 'id' => $r['request_id']])) ?>"><strong><?= hr_e($r['request_no']) ?></strong></a><br><small class="hr-muted"><?= hr_datetime($r['created_at']) ?></small></td>
            <td data-label="Department"><?= hr_e($r['department_name']) ?><br><small class="hr-muted"><?= hr_e($r['requester']) ?></small></td>
            <td data-label="Storeroom"><?= hr_e($r['storeroom']) ?></td><td data-label="Purpose"><?= hr_e($r['purpose']) ?></td><td data-label="Status"><?= hr_badge($r['status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$requests) echo hr_empty(5, 'No requests yet.'); ?>
        </tbody></table></div>
      <?php endif; ?>
    </section>
    <aside class="hr-card">
      <?php if (hr_can('inventory.request')): ?>
      <div class="hr-card-title">Request items</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="request">
        <?php if (hr_scope('inventory.request') === 'all'): ?><label class="hr-field"><span>For department</span><select name="department_id" required><?= hr_department_options($me['department_id']) ?></select></label><?php endif; ?>
        <label class="hr-field"><span>From storeroom</span><select name="storeroom_id" required><?= log_storeroom_options() ?></select></label>
        <label class="hr-field"><span>Purpose</span><input name="purpose" required maxlength="255" placeholder="For example: Room amenities for floor 3"></label>
        <?php for ($i = 0; $i < 5; $i++): ?>
          <div class="hr-form-row">
            <label class="hr-field"><span>Item <?= $i + 1 ?></span><select name="lines[<?= $i ?>][item_id]"><?= log_item_options(null, true, '—') ?></select></label>
            <label class="hr-field"><span>Qty</span><input type="number" name="lines[<?= $i ?>][qty]" min="0" step="0.001"></label>
          </div>
        <?php endfor; ?>
        <p class="hr-muted" style="margin:0">Issued items are charged to your department's budget accounts in FIN.</p>
        <button class="ui-button ui-button-primary" type="submit">Send request</button>
      </form>
      <?php else: ?><div class="hr-card-title">Issuing</div><p class="hr-muted">Issue the requested quantities. The value is charged to the requesting department.</p><?php endif; ?>
    </aside>
  </div>

<?php elseif ($tab === 'items'):
    $items = hr_all('SELECT * FROM inventory_items ORDER BY is_active DESC, category, name');
    $editing = $formItemId !== '' ? hr_one('SELECT * FROM inventory_items WHERE item_id = ?', [$formItemId]) : (!hr_is_post() && hr_get('edit') !== '' ? (hr_get('edit') === 'new' ? [] : hr_one('SELECT * FROM inventory_items WHERE item_id = ?', [hr_get('edit')])) : null);
    $itemForm = $formValues ?: ($editing ?? []); ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Inventory</div><button class="ui-button ui-button-primary" type="button" id="addItemButton">Add item</button></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Item</th><th>Category</th><th>Unit</th><th class="hr-num">Reorder at</th><th>Accounts</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($items as $item): [$inv, $exp] = log_item_accounts($item['category']); ?>
        <tr><td data-label="Item"><strong><?= hr_e($item['name']) ?></strong><br><small class="hr-muted"><?= hr_e($item['sku']) ?></small></td><td data-label="Category"><?= hr_e($item['category']) ?></td>
          <td data-label="Unit"><?= hr_e($item['unit']) ?></td><td data-label="Reorder at" class="hr-num"><?= log_qty($item['reorder_level']) ?></td>
          <td data-label="Accounts"><small><?= hr_e($inv) ?> stock → <?= hr_e($exp) ?> when issued</small></td><td data-label="Status"><?= hr_badge($item['is_active'] ? 'Active' : 'Inactive') ?></td>
          <td data-label=""><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($item['name']) ?>" title="Edit <?= hr_e($item['name']) ?>" data-edit-item="<?= hr_e(json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) ?>"></button></td></tr>
      <?php endforeach; ?>
      <?php if (!$items) echo hr_empty(7, 'No items yet.'); ?>
      </tbody></table></div>
    </section>
  </div>

<?php elseif ($tab === 'adjust'): ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title">Inventory</div>
      <div class="hr-grid hr-grid-2">
        <?php foreach (['count' => ['Physical count', 'Enter what you counted. The difference is posted to 5910 Inventory losses and adjustments.'],
                        'writeoff' => ['Spoilage or damage', 'Remove spoiled, expired or damaged stock (charged to 5910).'],
                        'transfer' => ['Move between storerooms', 'No value change; the stock moves at average cost.'],
                        'opening' => ['Opening stock', 'Start-up balances when the system goes live (Cr 3000 Owner\'s capital).']] as $kind => [$title, $help]): ?>
        <form method="post" class="hr-form hr-tile" style="display:grid;gap:8px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="adjust"><input type="hidden" name="tab" value="adjust"><input type="hidden" name="kind" value="<?= $kind ?>">
          <strong><?= hr_e($title) ?></strong><small class="hr-muted"><?= hr_e($help) ?></small>
          <label class="hr-field"><span>Item</span><select name="item_id" required><?= log_item_options() ?></select></label>
          <label class="hr-field"><span><?= $kind === 'transfer' ? 'From storeroom' : 'Storeroom' ?></span><select name="storeroom_id" required><?= log_storeroom_options() ?></select></label>
          <?php if ($kind === 'transfer'): ?><label class="hr-field"><span>To storeroom</span><select name="to_storeroom_id" required><?= log_storeroom_options() ?></select></label><?php endif; ?>
          <?php if ($kind === 'count'): ?><label class="hr-field"><span>Counted quantity</span><input type="number" name="counted" min="0" step="0.001" required></label>
          <?php else: ?><label class="hr-field"><span>Quantity</span><input type="number" name="qty" min="0.001" step="0.001" required></label><?php endif; ?>
          <?php if ($kind === 'opening'): ?><label class="hr-field"><span>Unit cost</span><input type="number" name="unit_cost" min="0.01" step="0.01" required></label><?php endif; ?>
          <label class="hr-field"><span>Reason</span><input name="reason" required maxlength="255"></label>
          <button class="ui-button ui-button-secondary" type="submit">Save</button>
        </form>
        <?php endforeach; ?>
      </div>
    </section>
    <aside class="hr-card"><div class="hr-card-title">Good practice</div>
      <ol class="hr-timeline"><li>Count the storerooms at month end, with someone from Finance.</li><li>Write a clear reason: it appears in the movement log and the audit trail.</li><li>Use opening stock only once, when you start using the system.</li></ol></aside>
  </div>

<?php else:
    $itemFilter = hr_get('item'); ?>
  <section class="hr-card">
    <div class="hr-card-title">Inventory</div>
    <form method="get" class="hr-filters" style="margin-bottom:12px"><input type="hidden" name="tab" value="movements">
      <select class="hr-input" name="item" onchange="this.form.submit()" aria-label="Item"><?= log_item_options($itemFilter, true, 'All items') ?></select></form>
    <div class="ui-table-scroll"><table id="stockMovementsTable" class="ui-table" data-dt-server="<?= hr_e(hr_self(array_filter(['tab' => 'movements', 'item' => $itemFilter], 'strlen') + ['dt' => 1])) ?>" data-page-length="25" data-order='[[0, "desc"]]'>
      <thead><tr><th>When</th><th>Item</th><th>Storeroom</th><th>Type</th><th class="hr-num">Qty</th><th class="hr-num">Value</th><th>Reference</th></tr></thead><tbody>
      <?= hr_empty(7, 'No stock movements yet.') ?>
    </tbody></table></div>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
<?php if ($tab === 'items' && $canManage): ?>
<div id="itemModal" class="ui-modal-form fixed inset-0 bg-black/50 <?= $formError !== '' || is_array($editing) ? '' : 'hidden' ?> items-center justify-center z-50" data-ui-modal aria-labelledby="itemModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div class="ui-modal-panel">
    <h2 class="ui-modal-header" id="itemModalTitle"><?= $formItemId !== '' || ($editing && !empty($editing['item_id'])) ? 'Edit item: ' . hr_e($itemForm['name'] ?? '') : 'Add item' ?></h2>
    <?php if ($formError !== ''): ?><p class="hr-alert hr-alert-danger" role="alert"><?= hr_e($formError) ?></p><?php endif; ?>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="item_save"><input type="hidden" name="tab" value="items"><input type="hidden" name="item_id" id="item_id" value="<?= hr_e($formItemId ?: ($editing['item_id'] ?? '')) ?>">
      <label class="hr-field"><span>Name</span><input name="name" id="item_name" required maxlength="160" value="<?= hr_e($itemForm['name'] ?? '') ?>"></label>
      <label class="hr-field"><span>SKU (blank: automatic)</span><input name="sku" id="item_sku" maxlength="32" value="<?= hr_e($itemForm['sku'] ?? '') ?>"></label>
      <label class="hr-field"><span>Category</span><select name="category" id="item_category"><?= hr_options(LOG_ITEM_CATEGORIES, $itemForm['category'] ?? 'Food') ?></select></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Unit</span><input name="unit" id="item_unit" maxlength="16" value="<?= hr_e($itemForm['unit'] ?? 'pc') ?>" placeholder="kg, pc, box, L"></label>
        <label class="hr-field"><span>Reorder at</span><input type="number" name="reorder_level" id="item_reorder_level" min="0" step="0.001" value="<?= hr_e(array_key_exists('reorder_level', $formValues) ? $formValues['reorder_level'] : (isset($itemForm['reorder_level']) ? log_qty($itemForm['reorder_level']) : '0')) ?>"></label>
      </div>
      <label class="hr-field"><span>Status</span><select name="is_active" id="item_is_active"><?= hr_options_map(['1' => 'Active', '0' => 'Inactive (cannot be requested)'], (string) ($itemForm['is_active'] ?? '1')) ?></select></label>
      <div class="ui-modal-footer"><button class="ui-button ui-button-secondary" type="button" data-ui-modal-close onclick="closeItemModal()">Cancel</button><button class="ui-button ui-button-primary" type="submit">Save item</button></div>
    </form>
  </div>
</div>
<script>
function closeItemModal() { document.getElementById('itemModal').classList.add('hidden'); }
document.getElementById('addItemButton').addEventListener('click', function () {
  const modal = document.getElementById('itemModal');
  modal.querySelector('form').reset();
  modal.querySelector('[role="alert"]')?.remove();
  document.getElementById('itemModalTitle').textContent = 'Add item';
  document.getElementById('item_id').value = '';
  document.getElementById('item_name').value = '';
  document.getElementById('item_sku').value = '';
  document.getElementById('item_category').value = 'Food';
  document.getElementById('item_unit').value = 'pc';
  document.getElementById('item_reorder_level').value = '0';
  document.getElementById('item_is_active').value = '1';
  modal.classList.remove('hidden');
});
document.querySelectorAll('[data-edit-item]').forEach(function (button) {
  button.addEventListener('click', function () {
    const record = JSON.parse(button.dataset.editItem);
    const modal = document.getElementById('itemModal');
    modal.querySelector('[role="alert"]')?.remove();
    document.getElementById('itemModalTitle').textContent = 'Edit item: ' + record.name;
    document.getElementById('item_id').value = record.item_id;
    document.getElementById('item_name').value = record.name;
    document.getElementById('item_sku').value = record.sku || '';
    document.getElementById('item_category').value = record.category;
    document.getElementById('item_unit').value = record.unit;
    document.getElementById('item_reorder_level').value = record.reorder_level;
    document.getElementById('item_is_active').value = Number(record.is_active) ? '1' : '0';
    modal.classList.remove('hidden');
  });
});
</script>
<?php endif; ?>
</body>
</html>
