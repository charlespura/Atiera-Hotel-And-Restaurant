<?php
/**
 * log1/logistics/assets.php, drawn by app/Http/Controllers/Log1/Logistics/AssetsController.php.
 *
 * Values from the controller: $assetPick, $canMaintain, $canManage, $editing, $employeeOptions, $me, $tab, $tabs.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Assets & Maintenance | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Assets & Maintenance | ' . $tabs[$tab][0], 'log1_assets'); ?>

<div class="hr-split hr-split-form">
  <div>
<?php if ($tab === 'register'):
    $view = hr_get('id') !== '' ? asset_load(hr_get('id')) : null;
    if ($view && !asset_visible($view)) {
        $view = null;
    }
    [$w, $p] = $canManage ? ['1 = 1', []] : erp_scope_where('asset.view', 'a');
    $q = mb_substr(hr_get('q'), 0, 80);
    if ($q !== '') {
        $w .= ' AND (a.asset_tag LIKE ? OR a.name LIKE ? OR a.serial_no LIKE ? OR a.location LIKE ?)';
        array_push($p, "%$q%", "%$q%", "%$q%", "%$q%");
    }
    $assets = hr_all("SELECT a.*, d.name AS department_name, CONCAT(e.first_name, ' ', e.last_name) AS holder FROM assets a
                        LEFT JOIN departments d ON d.department_id = a.department_id LEFT JOIN employees e ON e.employee_id = a.employee_id
                       WHERE $w ORDER BY a.status = 'Disposed', a.asset_tag", $p); ?>
    <section class="hr-card">
      <div class="hr-card-title">Assets and maintenance</div>
      <?php if ($view): $history = hr_all("SELECT h.*, CONCAT(e.first_name, ' ', e.last_name) AS name FROM asset_assignments h JOIN employees e ON e.employee_id = h.employee_id WHERE h.asset_id = ? ORDER BY h.issued_at DESC", [$view['asset_id']]);
          $orders = hr_all('SELECT wo_id, wo_no, type, issue, status, parts_cost, created_at FROM maintenance_orders WHERE asset_id = ? ORDER BY created_at DESC LIMIT 20', [$view['asset_id']]);
          $ageMonths = $view['purchase_date'] ? max(0, (int) floor((time() - strtotime($view['purchase_date'])) / 2629746)) : null;
          $bookValue = $view['useful_life_months'] && $ageMonths !== null ? max(0, (float) $view['cost'] * (1 - $ageMonths / (int) $view['useful_life_months'])) : null; ?>
        <p><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'register'])) ?>">← All assets</a></p>
        <div class="hr-section-title"><?= hr_e($view['asset_tag'] . ' · ' . $view['name']) ?> <?= hr_badge($view['status']) ?> <?= hr_badge($view['item_condition']) ?></div>
        <dl class="hr-kv">
          <dt>Category</dt><dd><?= hr_e($view['category']) ?><?= $view['serial_no'] ? ' · S/N ' . hr_e($view['serial_no']) : '' ?></dd>
          <dt>Where</dt><dd><?= hr_e(trim(($view['location'] ?? '') . ' · ' . ($view['department_name'] ?? ''), ' ·') ?: '—') ?></dd>
          <dt>Issued to</dt><dd><?= hr_e($view['holder'] ?? 'Nobody') ?></dd>
          <dt>Bought</dt><dd><?= hr_date($view['purchase_date']) ?> · <?= hr_money($view['cost']) ?><?= $view['supplier'] ? ' · ' . hr_e($view['supplier']) : '' ?><?= $view['po_no'] ? ' · ' . hr_e($view['po_no']) : '' ?></dd>
          <?php if ($bookValue !== null): ?><dt>Book value</dt><dd><?= hr_money($bookValue) ?> <small class="hr-muted">(straight line, <?= (int) $view['useful_life_months'] ?> months)</small></dd><?php endif; ?>
          <dt>Next maintenance</dt><dd><?= hr_date($view['next_maintenance']) ?><?= $view['maintenance_every_days'] ? ' · every ' . (int) $view['maintenance_every_days'] . ' days' : '' ?></dd>
          <?php if ($view['notes']): ?><dt>Notes</dt><dd><?= hr_e($view['notes']) ?></dd><?php endif; ?>
        </dl>
        <div class="hr-section-title" style="margin-top:16px">Issue history</div>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Issued</th><th>Returned</th></tr></thead><tbody>
        <?php foreach ($history as $h): ?><tr><td data-label="Employee"><?= hr_e($h['name']) ?></td><td data-label="Issued"><?= hr_datetime($h['issued_at']) ?></td>
          <td data-label="Returned"><?= $h['returned_at'] ? hr_datetime($h['returned_at']) . ' · ' . hr_e($h['return_condition']) : '<span class="hr-muted">Still with them</span>' ?></td></tr><?php endforeach; ?>
        <?php if (!$history) {
            echo hr_empty(3, 'Never issued.');
        } ?>
        </tbody></table></div>
        <div class="hr-section-title" style="margin-top:16px">Work orders</div>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Work order</th><th>Issue</th><th class="hr-num">Parts</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($orders as $o): ?><tr><td data-label="Work order"><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'maintenance', 'id' => $o['wo_id']])) ?>"><?= hr_e($o['wo_no']) ?></a><br><small class="hr-muted"><?= hr_e($o['type']) ?> · <?= hr_date($o['created_at']) ?></small></td>
          <td data-label="Issue"><?= hr_e($o['issue']) ?></td><td data-label="Parts" class="hr-num"><?= hr_money($o['parts_cost']) ?></td><td data-label="Status"><?= hr_badge($o['status']) ?></td></tr><?php endforeach; ?>
        <?php if (!$orders) {
            echo hr_empty(4, 'No work orders.');
        } ?>
        </tbody></table></div>
      <?php else: ?>
        <form method="get" class="hr-filters" style="margin-bottom:12px"><input type="hidden" name="tab" value="register">
          <input class="hr-input" type="search" name="q" value="<?= hr_e($q) ?>" placeholder="Search tag, name, serial or room" aria-label="Search assets"></form>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Asset</th><th>Where</th><th>Issued to</th><th>Next maintenance</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($assets as $a): $due = $a['next_maintenance'] && $a['next_maintenance'] <= date('Y-m-d') && $a['status'] !== 'Disposed'; ?>
          <tr><td data-label="Asset"><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'register', 'id' => $a['asset_id']])) ?>"><strong><?= hr_e($a['asset_tag']) ?></strong> <?= hr_e($a['name']) ?></a><br><small class="hr-muted"><?= hr_e($a['category']) ?></small></td>
            <td data-label="Where"><?= hr_e($a['location'] ?? '—') ?><br><small class="hr-muted"><?= hr_e($a['department_name'] ?? '') ?></small></td>
            <td data-label="Issued to"><?= hr_e($a['holder'] ?? '—') ?></td><td data-label="Next maintenance"><?= hr_date($a['next_maintenance']) ?> <?= $due ? hr_badge('Due') : '' ?></td>
            <td data-label="Status"><?= hr_badge($a['status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$assets) {
            echo hr_empty(5, $canManage ? 'No assets registered yet.' : 'No assets are issued to you.');
        } ?>
        </tbody></table></div>
      <?php endif; ?>
    </section>

<?php elseif ($tab === 'maintenance'):
    $view = hr_get('id') !== '' ? wo_load(hr_get('id')) : null;
    if ($view && !$canMaintain && $view['employee_id'] !== $me['employee_id'] && !hr_can('maintenance.request', hr_target($view))) {
        $view = null;
    }
    [$w, $p] = $canMaintain ? ['1 = 1', []] : erp_scope_where('maintenance.request', 'w');
    $orders = hr_all("SELECT w.*, a.asset_tag, a.name AS asset_name, CONCAT(t.first_name, ' ', t.last_name) AS technician FROM maintenance_orders w
                        LEFT JOIN assets a ON a.asset_id = w.asset_id LEFT JOIN employees t ON t.employee_id = w.assigned_to
                       WHERE $w ORDER BY FIELD(w.status, 'Open', 'In progress') DESC, FIELD(w.priority, 'Urgent', 'High', 'Medium', 'Low'), w.created_at DESC", $p); ?>
    <section class="hr-card">
      <div class="hr-card-title">Assets and maintenance</div>
      <?php if ($view): $parts = hr_all('SELECT m.*, i.name, i.unit FROM stock_movements m JOIN inventory_items i ON i.item_id = m.item_id WHERE m.ref_type = "maintenance_orders" AND m.ref_id = ? ORDER BY m.created_at', [$view['wo_id']]); ?>
        <p><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'maintenance'])) ?>">← All work orders</a></p>
        <div class="hr-section-title"><?= hr_e($view['wo_no']) ?> <?= hr_badge($view['status']) ?> <?= hr_badge($view['priority']) ?> <?= hr_badge($view['type']) ?></div>
        <dl class="hr-kv">
          <dt>What</dt><dd><?= hr_e($view['asset_tag'] ? $view['asset_tag'] . ' ' . $view['asset_name'] : 'No specific asset') ?><?= $view['location'] ? ' · ' . hr_e($view['location']) : '' ?></dd>
          <dt>Problem</dt><dd><?= hr_e($view['issue']) ?></dd>
          <dt>Reported</dt><dd><?= hr_e($view['reporter']) ?> · <?= hr_datetime($view['created_at']) ?></dd>
          <dt>Technician</dt><dd><?= hr_e($view['technician'] ?? 'Not assigned') ?></dd>
          <dt>Parts cost</dt><dd><?= hr_money($view['parts_cost']) ?></dd>
          <?php if ($view['resolution']): ?><dt>Result</dt><dd><?= hr_e($view['resolution']) ?> · <?= hr_datetime($view['completed_at']) ?></dd><?php endif; ?>
        </dl>
        <?php if ($parts): ?><div class="hr-section-title" style="margin-top:12px">Parts used</div>
          <?php foreach ($parts as $part): ?><div class="hr-tile"><strong><?= hr_e($part['name']) ?></strong><span><?= log_qty(abs((float) $part['qty'])) ?> <?= hr_e($part['unit']) ?> · <?= hr_money($part['total_cost']) ?></span></div><?php endforeach; ?>
        <?php endif; ?>
        <?php if ($canMaintain && in_array($view['status'], ['Open', 'In progress'], true)): ?>
          <div class="hr-grid hr-grid-3" style="margin-top:16px">
            <form method="post" class="hr-form hr-tile" style="display:grid;gap:8px"><?= hr_csrf_field() ?><input type="hidden" name="tab" value="maintenance"><input type="hidden" name="wo_id" value="<?= hr_e($view['wo_id']) ?>">
              <strong>Assign</strong>
              <label class="hr-field"><span>Technician (HR3 shift and leave checked)</span><select name="assigned_to"><?= wf_options(array_column(hr_all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE status IN (1, 2) ORDER BY name"), 'name', 'employee_id'),
                  date('Y-m-d H:i:s'), date('Y-m-d H:i:s', strtotime('+4 hours')), $view['assigned_to'], 'Unassigned') ?></select></label>
              <label class="hr-field"><span>Priority</span><select name="priority"><?= hr_options(WO_PRIORITIES, $view['priority']) ?></select></label>
              <button class="ui-button ui-button-secondary" name="action" value="wo_update">Save and start</button></form>
            <form method="post" class="hr-form hr-tile" style="display:grid;gap:8px"><?= hr_csrf_field() ?><input type="hidden" name="tab" value="maintenance"><input type="hidden" name="wo_id" value="<?= hr_e($view['wo_id']) ?>">
              <strong>Use parts from stock</strong>
              <label class="hr-field"><span>Part</span><select name="item_id" required><?= log_item_options() ?></select></label>
              <label class="hr-field"><span>Storeroom</span><select name="storeroom_id"><?= log_storeroom_options() ?></select></label>
              <label class="hr-field"><span>Quantity</span><input type="number" name="qty" min="0.001" step="0.001" required></label>
              <button class="ui-button ui-button-secondary" name="action" value="wo_parts">Use parts</button></form>
            <form method="post" class="hr-form hr-tile" style="display:grid;gap:8px"><?= hr_csrf_field() ?><input type="hidden" name="tab" value="maintenance"><input type="hidden" name="wo_id" value="<?= hr_e($view['wo_id']) ?>">
              <strong>Finish</strong>
              <label class="hr-field"><span>What was done / why cancelled</span><textarea name="resolution" rows="3" maxlength="500" required></textarea></label>
              <div class="hr-actions"><button class="ui-button ui-button-primary" name="action" value="wo_done">Mark done</button><button class="ui-button ui-button-secondary" name="action" value="wo_cancel">Cancel</button></div></form>
          </div>
        <?php endif; ?>
      <?php else: ?>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Work order</th><th>What</th><th>Problem</th><th>Technician</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($orders as $o): ?>
          <tr><td data-label="Work order"><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'maintenance', 'id' => $o['wo_id']])) ?>"><strong><?= hr_e($o['wo_no']) ?></strong></a><br><small class="hr-muted"><?= hr_date($o['created_at']) ?> · <?= hr_e($o['type']) ?></small></td>
            <td data-label="What"><?= hr_e($o['asset_tag'] ? $o['asset_tag'] . ' ' . $o['asset_name'] : '') ?><br><small class="hr-muted"><?= hr_e($o['location'] ?? '') ?></small></td>
            <td data-label="Problem"><?= hr_e($o['issue']) ?></td><td data-label="Technician"><?= hr_e($o['technician'] ?? '—') ?></td>
            <td data-label="Status"><?= hr_badge($o['status']) ?> <?= in_array($o['status'], ['Open', 'In progress'], true) ? hr_badge($o['priority']) : '' ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$orders) {
            echo hr_empty(5, 'No work orders.');
        } ?>
        </tbody></table></div>
      <?php endif; ?>
    </section>

<?php else:
    $due = hr_all("SELECT a.*, d.name AS department_name, (SELECT COUNT(*) FROM maintenance_orders w WHERE w.asset_id = a.asset_id AND w.type = 'Preventive' AND w.status IN ('Open', 'In progress')) AS open_pm
                     FROM assets a LEFT JOIN departments d ON d.department_id = a.department_id
                    WHERE a.status <> 'Disposed' AND a.next_maintenance IS NOT NULL AND a.next_maintenance <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) ORDER BY a.next_maintenance"); ?>
    <section class="hr-card">
      <div class="hr-card-title">Assets and maintenance</div>
      <p class="hr-muted">Assets with a maintenance schedule that is due within 7 days. When a preventive work order is done, the next date moves forward automatically.</p>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Asset</th><th>Where</th><th>Due</th><th></th></tr></thead><tbody>
      <?php foreach ($due as $a): ?>
        <tr><td data-label="Asset"><strong><?= hr_e($a['asset_tag']) ?></strong> <?= hr_e($a['name']) ?></td><td data-label="Where"><?= hr_e(trim(($a['location'] ?? '') . ' · ' . ($a['department_name'] ?? ''), ' ·')) ?></td>
          <td data-label="Due"><?= hr_date($a['next_maintenance']) ?> <?= $a['next_maintenance'] < date('Y-m-d') ? hr_badge('Overdue') : '' ?></td>
          <td data-label=""><?php if ($a['open_pm']): ?><span class="hr-muted">Work order open</span><?php else: ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="wo_create"><input type="hidden" name="tab" value="maintenance"><input type="hidden" name="type" value="Preventive">
              <input type="hidden" name="asset_id" value="<?= hr_e($a['asset_id']) ?>"><input type="hidden" name="priority" value="Medium"><input type="hidden" name="issue" value="Scheduled preventive maintenance">
              <button class="ui-action ui-action-edit" type="submit">Create work order</button></form><?php endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$due) {
          echo hr_empty(4, 'Nothing due this week.');
      } ?>
      </tbody></table></div>
    </section>
<?php endif; ?>
  </div>

  <aside class="hr-card">
  <?php if ($editing !== null): $a = $editing; ?>
    <div class="hr-card-title"><?= !empty($a['asset_id']) ? 'Edit ' . hr_e($a['asset_tag']) : 'Register asset' ?></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="asset_save"><input type="hidden" name="asset_id" value="<?= hr_e($a['asset_id'] ?? '') ?>"><input type="hidden" name="po_id" value="<?= hr_e($a['po_id'] ?? '') ?>">
      <label class="hr-field"><span>Name</span><input name="name" required maxlength="160" value="<?= hr_e($a['name'] ?? '') ?>" placeholder="For example: Split-type aircon 1.5 HP"></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Category<?php if (hr_scope('asset.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=asset_category')) ?>">Manage types</a><?php endif; ?></span><select name="category"><?= hr_options(hr_configurable_type_values('asset_category', (string) ($a['category'] ?? '')), $a['category'] ?? 'Room equipment') ?></select></label>
        <label class="hr-field"><span>Serial no.</span><input name="serial_no" maxlength="64" value="<?= hr_e($a['serial_no'] ?? '') ?>"></label>
      </div>
      <div class="hr-form-row">
        <label class="hr-field"><span>Location</span><input name="location" maxlength="128" value="<?= hr_e($a['location'] ?? '') ?>" placeholder="Room 305, Kitchen, Lobby"></label>
        <label class="hr-field"><span>Department</span><select name="department_id"><?= hr_department_options($a['department_id'] ?? null) ?></select></label>
      </div>
      <label class="hr-field"><span>Supplier</span><select name="supplier_id"><?= log_supplier_options($a['supplier_id'] ?? null, false) ?></select></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Purchase date</span><input type="date" name="purchase_date" value="<?= hr_e($a['purchase_date'] ?? '') ?>"></label>
        <label class="hr-field"><span>Cost</span><input type="number" name="cost" min="0" step="0.01" value="<?= hr_e($a['cost'] ?? '') ?>"></label>
      </div>
      <div class="hr-form-row">
        <label class="hr-field"><span>Useful life (months)</span><input type="number" name="useful_life_months" min="1" value="<?= hr_e($a['useful_life_months'] ?? '') ?>"></label>
        <label class="hr-field"><span>Condition</span><select name="item_condition"><?= hr_options(['Good', 'Fair', 'Poor'], $a['item_condition'] ?? 'Good') ?></select></label>
      </div>
      <div class="hr-form-row">
        <label class="hr-field"><span>Maintenance every (days)</span><input type="number" name="maintenance_every_days" min="1" value="<?= hr_e($a['maintenance_every_days'] ?? '') ?>"></label>
        <label class="hr-field"><span>Next maintenance</span><input type="date" name="next_maintenance" value="<?= hr_e($a['next_maintenance'] ?? '') ?>"></label>
      </div>
      <?php if (!empty($a['asset_id'])): ?><label class="hr-field"><span>Status</span><select name="status"><?= hr_options(ASSET_STATUSES, $a['status']) ?></select></label><?php endif; ?>
      <label class="hr-field"><span>Notes</span><input name="notes" maxlength="500" value="<?= hr_e($a['notes'] ?? '') ?>"></label>
      <button class="ui-button ui-button-primary" type="submit">Save asset</button>
      <a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'register'])) ?>">Cancel</a>
    </form>
  <?php elseif ($tab === 'register' && !empty($view) && $canManage && $view['status'] !== 'Disposed'): ?>
    <div class="hr-card-title"><?= $view['employee_id'] ? 'Take back' : 'Issue to an employee' ?> <small><a class="hr-link" data-ui-action="edit" href="<?= hr_e(hr_self(['tab' => 'register', 'edit' => $view['asset_id']])) ?>">Edit asset</a></small></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="asset_id" value="<?= hr_e($view['asset_id']) ?>">
      <?php if ($view['employee_id']): ?>
        <p class="hr-muted" style="margin:0">Issued to <?= hr_e($view['holder']) ?>.</p>
        <label class="hr-field"><span>Condition when returned</span><select name="return_condition"><?= hr_options(['Good', 'Fair', 'Poor', 'Lost']) ?></select></label>
        <label class="hr-field"><span>Note</span><input name="note" maxlength="255"></label>
        <button class="ui-button ui-button-primary" name="action" value="return">Record return</button>
      <?php else: ?>
        <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= $employeeOptions() ?></select></label>
        <label class="hr-field"><span>Note</span><input name="note" maxlength="255" placeholder="Uniform size, accessories included…"></label>
        <button class="ui-button ui-button-primary" name="action" value="issue">Issue</button>
        <p class="hr-muted" style="margin:0">The employee must return it before their Logistics clearance can be signed.</p>
      <?php endif; ?>
    </form>
  <?php elseif (hr_can('maintenance.request')): ?>
    <div class="hr-card-title">Report a problem <?php if ($canManage && $tab === 'register'): ?><small><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'register', 'edit' => 'new'])) ?>">+ Register asset</a></small><?php endif; ?></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="wo_create"><input type="hidden" name="tab" value="maintenance">
      <label class="hr-field"><span>Asset (if known)</span><select name="asset_id"><?= $assetPick() ?></select></label>
      <label class="hr-field"><span>Location</span><input name="location" maxlength="128" placeholder="Room 305 bathroom, kitchen hood…"></label>
      <label class="hr-field"><span>What is wrong?</span><textarea name="issue" rows="3" maxlength="500" required></textarea></label>
      <label class="hr-field"><span>Priority</span><select name="priority"><?= hr_options(WO_PRIORITIES, 'Medium') ?></select></label>
      <button class="ui-button ui-button-primary" type="submit">Send to maintenance</button>
    </form>
  <?php elseif ($canManage): ?>
    <a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['tab' => 'register', 'edit' => 'new'])) ?>">+ Register asset</a>
  <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
