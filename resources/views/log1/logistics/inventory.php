<?php
/**
 * log1/logistics/inventory.php, drawn by app/Http/Controllers/Log1/Logistics/InventoryController.php.
 *
 * Values from the controller: $canManage, $category, $formError, $formItemId, $formValues, $help, $itemValues, $low, $me, $q, $rooms, $tab, $tabs, $title.
 */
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
    if ($category !== '') {
        $where[] = 'i.category = ?';
        $params[] = $category;
    }
    if ($q !== '') {
        $where[] = '(i.name LIKE ? OR i.sku LIKE ?)';
        array_push($params, "%$q%", "%$q%");
    }
    $items = hr_all('SELECT * FROM inventory_items i WHERE ' . implode(' AND ', $where) . ' ORDER BY i.category, i.name', $params);
    $lowItems = log_low_stock();
    $totalValue = 0.0; ?>
  <section class="hr-card">
    <div class="hr-card-title"><span>Inventory</span>
      <?php if ($lowItems && hr_can('purchase.request')): ?><small><a class="ui-button ui-button-secondary" href="<?= hr_e(app_url('/log1/logistics/requests.php?prefill=low')) ?>">Request purchase of <?= count($lowItems) ?> low-stock item(s)</a></small><?php endif; ?></div>
    <form method="get" class="hr-filters" style="margin-bottom:12px"><input type="hidden" name="tab" value="stock">
      <select class="hr-input" name="category" onchange="this.form.submit()" aria-label="Category"><?= hr_options(LOG_ITEM_CATEGORIES, $category, true, 'All categories') ?></select>
      <input class="hr-input" type="search" name="q" value="<?= hr_e($q) ?>" placeholder="Search item or SKU" aria-label="Search items">
      <label class="hr-check"><input type="checkbox" name="low" value="1" <?= $low ? 'checked' : '' ?> onchange="this.form.submit()"> Low stock only</label>
    </form>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Item</th>
      <?php foreach ($rooms as $room): ?><th class="hr-num"><?= hr_e($room['name']) ?></th><?php endforeach; ?>
      <th class="hr-num">Total</th><th class="hr-num">Avg. cost</th><th class="hr-num">Value</th></tr></thead><tbody>
    <?php foreach ($items as $item): $total = array_sum($stock[$item['item_id']] ?? []);
        $isLow = (float) $item['reorder_level'] > 0 && $total <= (float) $item['reorder_level'];
        if ($low && !$isLow) {
            continue;
        } $value = $total * (float) $item['avg_cost'];
        $totalValue += $value; ?>
      <tr><td data-label="Item"><strong><?= hr_e($item['name']) ?></strong> <?= $total <= 0 ? hr_badge('Out of stock') : ($isLow ? hr_badge('Low stock') : '') ?><br><small class="hr-muted"><?= hr_e($item['sku']) ?> · <?= hr_e($item['category']) ?> · reorder at <?= log_qty($item['reorder_level']) ?> <?= hr_e($item['unit']) ?></small></td>
        <?php foreach ($rooms as $room): ?><td data-label="<?= hr_e($room['name']) ?>" class="hr-num"><?= isset($stock[$item['item_id']][$room['storeroom_id']]) ? log_qty($stock[$item['item_id']][$room['storeroom_id']]) : '—' ?></td><?php endforeach; ?>
        <td data-label="Total" class="hr-num"><strong><?= log_qty($total) ?></strong> <?= hr_e($item['unit']) ?></td>
        <td data-label="Avg. cost" class="hr-num"><?= hr_money($item['avg_cost']) ?></td><td data-label="Value" class="hr-num"><?= hr_money($value) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$items) {
        echo hr_empty(count($rooms) + 4, 'No items yet.' . ($canManage ? ' Add them on the Items tab.' : ''));
    } ?>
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
        <p><?= hr_e($view['purpose']) ?><?= $view['review_note'] ? '<br><small class="hr-muted">Note: ' . hr_e($view['review_note']) . '</small>' : '' ?></p><?php if ($view['helpdesk_ticket_id'] && $relatedHelpdeskTicketVisible): ?><p><a class="hr-link" href="<?= hr_e(app_url('/shared/helpdesk/ticket.php?id=' . rawurlencode($view['helpdesk_ticket_id']))) ?>">Open related helpdesk ticket</a></p><?php endif; ?>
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
        <?php if (!$requests) {
            echo hr_empty(5, 'No requests yet.');
        } ?>
        </tbody></table></div>
      <?php endif; ?>
    </section>
    <aside class="hr-card">
      <?php if (hr_can('inventory.request')): ?>
      <div class="hr-card-title">Request items</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="request">
        <?php if ($helpdeskTicket): ?><input type="hidden" name="helpdesk_ticket_id" value="<?= hr_e($helpdeskTicket['ticket_id']) ?>"><div class="hr-alert hr-alert-info">Stock request from <?= hr_e($helpdeskTicket['ticket_no']) ?>.</div><?php endif; ?>
        <?php if (hr_scope('inventory.request') === 'all'): ?><label class="hr-field"><span>For department</span><select name="department_id" required><?= hr_department_options($helpdeskTicket['department_id'] ?? $me['department_id']) ?></select></label><?php endif; ?>
        <label class="hr-field"><span>From storeroom</span><select name="storeroom_id" required><?= log_storeroom_options() ?></select></label>
        <label class="hr-field"><span>Purpose</span><input name="purpose" value="<?= hr_e($helpdeskTicket ? 'Helpdesk ' . $helpdeskTicket['ticket_no'] . ': ' . $helpdeskTicket['title'] : '') ?>" required maxlength="255" placeholder="For example: Room amenities for floor 3"></label>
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
      <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Inventory</div><button class="ui-button ui-button-primary" type="button" id="addItemButton"<?= hr_edit_attrs('itemModal', 'Add item', $itemValues([])) ?>>Add item</button></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Item</th><th>Category</th><th>Unit</th><th class="hr-num">Reorder at</th><th>Accounts</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($items as $item): [$inv, $exp] = log_item_accounts($item['category']); ?>
        <tr><td data-label="Item"><strong><?= hr_e($item['name']) ?></strong><br><small class="hr-muted"><?= hr_e($item['sku']) ?></small></td><td data-label="Category"><?= hr_e($item['category']) ?></td>
          <td data-label="Unit"><?= hr_e($item['unit']) ?></td><td data-label="Reorder at" class="hr-num"><?= log_qty($item['reorder_level']) ?></td>
          <td data-label="Accounts"><small><?= hr_e($inv) ?> stock → <?= hr_e($exp) ?> when issued</small></td><td data-label="Status"><?= hr_badge($item['is_active'] ? 'Active' : 'Inactive') ?></td>
          <td data-label=""><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($item['name']) ?>" title="Edit <?= hr_e($item['name']) ?>"<?= hr_edit_attrs('itemModal', 'Edit item: ' . $item['name'], $itemValues($item)) ?>></button></td></tr>
      <?php endforeach; ?>
      <?php if (!$items) {
          echo hr_empty(7, 'No items yet.');
      } ?>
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
<?php hr_edit_modal_open('itemModal', $formItemId !== '' || ($editing && !empty($editing['item_id'])) ? 'Edit item: ' . ($itemForm['name'] ?? '') : 'Add item', $formError !== '' || is_array($editing), $formError); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="item_save"><input type="hidden" name="tab" value="items"><input type="hidden" name="item_id" id="item_id" value="<?= hr_e($formItemId ?: ($editing['item_id'] ?? '')) ?>">
  <label class="hr-field"><span>Name</span><input name="name" id="item_name" required maxlength="160" value="<?= hr_e($itemForm['name'] ?? '') ?>"></label>
  <label class="hr-field"><span>SKU (blank: automatic)</span><input name="sku" id="item_sku" maxlength="32" value="<?= hr_e($itemForm['sku'] ?? '') ?>"></label>
  <label class="hr-field"><span>Category</span><select name="category" id="item_category"><?= hr_options(LOG_ITEM_CATEGORIES, $itemForm['category'] ?? 'Food') ?></select></label>
  <div class="hr-form-row">
    <label class="hr-field"><span>Unit</span><input name="unit" id="item_unit" maxlength="16" value="<?= hr_e($itemForm['unit'] ?? 'pc') ?>" placeholder="kg, pc, box, L"></label>
    <label class="hr-field"><span>Reorder at</span><input type="number" name="reorder_level" id="item_reorder_level" min="0" step="0.001" value="<?= hr_e(array_key_exists('reorder_level', $formValues) ? $formValues['reorder_level'] : (isset($itemForm['reorder_level']) ? log_qty($itemForm['reorder_level']) : '0')) ?>"></label>
  </div>
  <label class="hr-field"><span>Status</span><select name="is_active" id="item_is_active"><?= hr_options_map(['1' => 'Active', '0' => 'Inactive (cannot be requested)'], (string) ($itemForm['is_active'] ?? '1')) ?></select></label>
  <?= hr_edit_modal_footer(hr_self(['tab' => 'items']), 'Save item') ?>
</form>
<?php hr_edit_modal_close(); ?>
<?php endif; ?>
</body>
</html>
