<?php
/**
 * LOG1 Assets and maintenance.
 *   asset.view (own / department / all): see assets issued to me, my department's, or all.
 *   asset.manage:        register assets, issue them to employees and take them back. Assets still issued to
 *                        an employee block their HR4 Logistics clearance until returned.
 *   maintenance.request: report a broken asset or room item (work order).
 *   maintenance.manage:  assign, work on and complete work orders; use parts from a storeroom
 *                        (FIN: Dr 5300 Repairs and maintenance, Cr inventory); preventive maintenance.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/workforce.php'; // LOG1 helpers + HR3 leave and shift check for technicians
hr_require_any('asset.view', 'asset.manage', 'maintenance.request', 'maintenance.manage');

const ASSET_STATUSES = ['In use', 'In storage', 'Under repair', 'Disposed'];
const WO_PRIORITIES = ['Low', 'Medium', 'High', 'Urgent'];
$me = hr_me();
$canManage = hr_can('asset.manage');
$canMaintain = hr_can('maintenance.manage');

function asset_load(?string $id): ?array
{
    return $id ? hr_one("SELECT a.*, d.name AS department_name, CONCAT(e.first_name, ' ', e.last_name) AS holder, s.name AS supplier, po.po_no
                           FROM assets a LEFT JOIN departments d ON d.department_id = a.department_id LEFT JOIN employees e ON e.employee_id = a.employee_id
                           LEFT JOIN suppliers s ON s.supplier_id = a.supplier_id LEFT JOIN purchase_orders po ON po.po_id = a.po_id WHERE a.asset_id = ?", [$id]) : null;
}

function wo_load(?string $id): ?array
{
    return $id ? hr_one("SELECT w.*, a.asset_tag, a.name AS asset_name, d.name AS department_name, CONCAT(r.first_name, ' ', r.last_name) AS reporter, r.user_id AS reporter_user_id,
                                CONCAT(t.first_name, ' ', t.last_name) AS technician
                           FROM maintenance_orders w LEFT JOIN assets a ON a.asset_id = w.asset_id LEFT JOIN departments d ON d.department_id = w.department_id
                           LEFT JOIN employees r ON r.employee_id = w.employee_id LEFT JOIN employees t ON t.employee_id = w.assigned_to WHERE w.wo_id = ?", [$id]) : null;
}

/** May the user see this asset? */
function asset_visible(array $asset): bool
{
    return hr_can('asset.manage') || hr_can('asset.view', ['employee_id' => $asset['employee_id'], 'department_id' => $asset['department_id']]) || hr_can('maintenance.manage');
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'register'];
    try {
        if ($action === 'asset_save') {
            hr_require('asset.manage');
            $id = hr_in('asset_id');
            $name = mb_substr(hr_in('name'), 0, 160);
            if ($name === '') {
                throw new RuntimeException('Enter the asset name.');
            }
            $old = $id !== '' ? asset_load($id) : null;
            $category = hr_in('category');
            if (!hr_configurable_type_is_active('asset_category', $category) && (!$old || $category !== $old['category'])) {
                throw new RuntimeException('Choose an active asset category.');
            }
            $every = hr_in('maintenance_every_days') !== '' ? max(1, (int) hr_in('maintenance_every_days')) : null;
            $next = hr_date_in('next_maintenance') ?: ($every ? date('Y-m-d', strtotime("+$every days")) : null);
            $values = [$name, $category, mb_substr(hr_in('serial_no'), 0, 64) ?: null,
                mb_substr(hr_in('location'), 0, 128) ?: null, hr_in('department_id') ?: null, hr_in('supplier_id') ?: null, hr_in('po_id') ?: null,
                hr_date_in('purchase_date'), max(0, hr_num('cost')), hr_in('useful_life_months') !== '' ? max(1, (int) hr_in('useful_life_months')) : null,
                in_array(hr_in('item_condition'), ['Good', 'Fair', 'Poor'], true) ? hr_in('item_condition') : 'Good', $every, $next, mb_substr(hr_in('notes'), 0, 500) ?: null];
            if ($old) {
                $status = in_array(hr_in('status'), ASSET_STATUSES, true) ? hr_in('status') : $old['status'];
                if ($status === 'Disposed' && $old['employee_id']) {
                    throw new RuntimeException('Take the asset back from ' . $old['holder'] . ' before disposing of it.');
                }
                hr_exec('UPDATE assets SET name = ?, category = ?, serial_no = ?, location = ?, department_id = ?, supplier_id = ?, po_id = ?, purchase_date = ?, cost = ?,
                                useful_life_months = ?, item_condition = ?, maintenance_every_days = ?, next_maintenance = ?, notes = ?, status = ? WHERE asset_id = ?', [...$values, $status, $id]);
                hr_audit('log1.asset.update', ['asset_tag' => $old['asset_tag'], 'status' => $status]);
            } else {
                $id = hr_uuid();
                hr_exec('INSERT INTO assets (name, category, serial_no, location, department_id, supplier_id, po_id, purchase_date, cost, useful_life_months, item_condition,
                                             maintenance_every_days, next_maintenance, notes, asset_id, asset_tag) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $id, erp_next_no('AST')]);
                hr_audit('log1.asset.create', ['asset_id' => $id, 'name' => $name]);
            }
            hr_flash('success', 'Asset saved.');
            $back = ['tab' => 'register', 'id' => $id];
        }

        if (in_array($action, ['issue', 'return'], true)) {
            hr_require('asset.manage');
            $asset = asset_load(hr_in('asset_id'));
            $back = ['tab' => 'register', 'id' => hr_in('asset_id')];
            if (!$asset || $asset['status'] === 'Disposed') {
                throw new RuntimeException('Asset not found.');
            }
            if ($action === 'issue') {
                $employee = hr_employee(hr_in('employee_id'));
                if (!$employee || !in_array((int) $employee['status'], [1, 2], true)) {
                    throw new RuntimeException('Choose an active employee.');
                }
                if ($asset['employee_id']) {
                    throw new RuntimeException('It is still issued to ' . $asset['holder'] . '. Take it back first.');
                }
                erp_tx(static function () use ($asset, $employee, $me) {
                    hr_exec("UPDATE assets SET employee_id = ?, department_id = COALESCE(department_id, ?), status = 'In use' WHERE asset_id = ?", [$employee['employee_id'], $employee['department_id'], $asset['asset_id']]);
                    hr_exec(
                        'INSERT INTO asset_assignments (assignment_id, asset_id, employee_id, issued_by, note) VALUES (?, ?, ?, ?, ?)',
                        [hr_uuid(), $asset['asset_id'], $employee['employee_id'], $me['user_id'], mb_substr(hr_in('note'), 0, 255) ?: null]
                    );
                });
                hr_audit('log1.asset.issue', ['asset_tag' => $asset['asset_tag'], 'employee_id' => $employee['employee_id']], $employee['user_id']);
                if ($employee['user_id']) {
                    hr_notify('employee', $employee['user_id'], null, 'assets', $asset['asset_id'], 'Asset issued to you', $asset['asset_tag'] . ' ' . $asset['name'] . ' is now under your name. Return it when you leave.');
                }
                hr_flash('success', $asset['asset_tag'] . ' issued to ' . $employee['full_name'] . '.');
            } else {
                if (!$asset['employee_id']) {
                    throw new RuntimeException('This asset is not issued to anyone.');
                }
                $condition = in_array(hr_in('return_condition'), ['Good', 'Fair', 'Poor', 'Lost'], true) ? hr_in('return_condition') : 'Good';
                erp_tx(static function () use ($asset, $condition, $me) {
                    hr_exec(
                        'UPDATE asset_assignments SET returned_at = NOW(), returned_by = ?, return_condition = ?, note = CONCAT_WS(" · ", note, ?) WHERE asset_id = ? AND returned_at IS NULL',
                        [$me['user_id'], $condition, mb_substr(hr_in('note'), 0, 255) ?: null, $asset['asset_id']]
                    );
                    hr_exec(
                        'UPDATE assets SET employee_id = NULL, status = ?, item_condition = ? WHERE asset_id = ?',
                        [$condition === 'Lost' ? 'Disposed' : 'In storage', $condition === 'Lost' ? $asset['item_condition'] : $condition, $asset['asset_id']]
                    );
                });
                hr_audit('log1.asset.return', ['asset_tag' => $asset['asset_tag'], 'employee_id' => $asset['employee_id'], 'condition' => $condition]);
                hr_flash($condition === 'Lost' ? 'warning' : 'success', $asset['asset_tag'] . ($condition === 'Lost'
                    ? ' recorded as lost. Add the value to the employee\'s final pay deductions in Separation if it applies.' : ' returned by ' . $asset['holder'] . '.'));
            }
        }

        if ($action === 'wo_create') {
            hr_require('maintenance.request');
            $asset = hr_in('asset_id') !== '' ? asset_load(hr_in('asset_id')) : null;
            $issue = mb_substr(hr_in('issue'), 0, 500);
            $location = mb_substr(hr_in('location'), 0, 128) ?: ($asset['location'] ?? null);
            if (!$me['employee_id']) {
                throw new RuntimeException('Your account is not linked to an employee record.');
            }
            if ($issue === '' || (!$asset && !$location)) {
                throw new RuntimeException('Describe the problem and choose the asset or write the location (room number, outlet).');
            }
            $preventive = hr_in('type') === 'Preventive' && $canMaintain;
            $id = hr_uuid();
            $no = erp_tx(static function () use ($id, $asset, $location, $me, $issue, $preventive) {
                $no = erp_next_no('WO');
                hr_exec(
                    'INSERT INTO maintenance_orders (wo_id, wo_no, asset_id, location, department_id, employee_id, type, priority, issue) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $no, $asset['asset_id'] ?? null, $location, $asset['department_id'] ?? ($_SESSION['department_id'] ?? null), $me['employee_id'],
                     $preventive ? 'Preventive' : 'Repair', in_array(hr_in('priority'), WO_PRIORITIES, true) ? hr_in('priority') : 'Medium', $issue]
                );
                if ($asset && !$preventive) {
                    hr_exec("UPDATE assets SET status = 'Under repair' WHERE asset_id = ? AND status <> 'Disposed'", [$asset['asset_id']]);
                }
                return $no;
            });
            hr_notify_permission(
                'maintenance.manage',
                null,
                'maintenance_orders',
                $id,
                ($preventive ? 'Preventive maintenance' : 'Repair request') . ' ' . $no,
                ($asset ? $asset['asset_tag'] . ' ' . $asset['name'] : $location) . ': ' . $issue
            );
            hr_flash('success', "$no sent to maintenance.");
            $back = ['tab' => 'maintenance', 'id' => $id];
        }

        if (in_array($action, ['wo_update', 'wo_parts', 'wo_done', 'wo_cancel'], true)) {
            hr_require('maintenance.manage');
            $wo = wo_load(hr_in('wo_id'));
            $back = ['tab' => 'maintenance', 'id' => hr_in('wo_id')];
            if (!$wo || in_array($wo['status'], ['Done', 'Cancelled'], true)) {
                throw new RuntimeException('This work order is closed.');
            }
            if ($action === 'wo_update') {
                $tech = hr_in('assigned_to') !== '' ? hr_employee(hr_in('assigned_to')) : null;
                $availability = $tech ? wf_check($tech['employee_id'], date('Y-m-d H:i:s'), date('Y-m-d H:i:s', strtotime('+4 hours')), $tech['full_name']) : ['block' => null, 'warn' => null];
                if ($availability['block']) {
                    throw new RuntimeException($availability['block'] . ' Assign another technician.');
                }
                if ($availability['warn']) {
                    hr_flash('warning', $availability['warn']);
                }
                hr_exec(
                    "UPDATE maintenance_orders SET assigned_to = ?, priority = ?, status = 'In progress' WHERE wo_id = ?",
                    [$tech['employee_id'] ?? null, in_array(hr_in('priority'), WO_PRIORITIES, true) ? hr_in('priority') : $wo['priority'], $wo['wo_id']]
                );
                if ($tech && $tech['user_id']) {
                    hr_notify('employee', $tech['user_id'], null, 'maintenance_orders', $wo['wo_id'], 'Work order assigned: ' . $wo['wo_no'], ($wo['asset_name'] ?? $wo['location']) . ': ' . $wo['issue']);
                }
                hr_flash('success', $wo['wo_no'] . ' is in progress.');
            }
            if ($action === 'wo_parts') {
                $item = hr_one('SELECT * FROM inventory_items WHERE item_id = ? AND is_active = 1', [hr_in('item_id')]);
                $room = hr_one('SELECT * FROM storerooms WHERE storeroom_id = ? AND is_active = 1', [hr_in('storeroom_id')]);
                $qty = erp_number(hr_in('qty'));
                if (!$item || !$room || $qty <= 0) {
                    throw new RuntimeException('Choose the part, the storeroom and the quantity used.');
                }
                $departmentId = $wo['department_id'] ?: ($_SESSION['department_id'] ?? null);
                if (!$departmentId) {
                    throw new RuntimeException('Set the asset\'s department first, so the parts are charged to it.');
                }
                $value = erp_tx(static function () use ($item, $room, $qty, $wo, $departmentId) {
                    $value = log_stock_move(
                        $item['item_id'],
                        $room['storeroom_id'],
                        -$qty,
                        null,
                        ['type' => 'Issue', 'ref_type' => 'maintenance_orders', 'ref_id' => $wo['wo_id'], 'ref_no' => $wo['wo_no'], 'department_id' => $departmentId, 'note' => 'Parts for ' . $wo['wo_no']]
                    );
                    log_post_issue('Maintenance parts', hr_uuid(), $departmentId, 'Parts used on ' . $wo['wo_no'], [[$item['category'], $value]], '5300');
                    hr_exec("UPDATE maintenance_orders SET parts_cost = parts_cost + ?, status = IF(status = 'Open', 'In progress', status) WHERE wo_id = ?", [$value, $wo['wo_id']]);
                    return $value;
                });
                hr_flash('success', log_qty($qty) . ' ' . $item['unit'] . ' of ' . $item['name'] . ' used (' . hr_money($value) . ', charged to repairs).');
            }
            if ($action === 'wo_done' || $action === 'wo_cancel') {
                $resolution = mb_substr(hr_in('resolution'), 0, 500);
                if ($resolution === '') {
                    throw new RuntimeException($action === 'wo_done' ? 'Write what was done.' : 'Write why it is cancelled.');
                }
                erp_tx(static function () use ($wo, $action, $resolution) {
                    hr_exec('UPDATE maintenance_orders SET status = ?, resolution = ?, completed_at = NOW() WHERE wo_id = ?', [$action === 'wo_done' ? 'Done' : 'Cancelled', $resolution, $wo['wo_id']]);
                    if ($wo['asset_id']) {
                        hr_exec("UPDATE assets SET status = IF(status = 'Under repair', 'In use', status),
                                        next_maintenance = IF(? AND maintenance_every_days IS NOT NULL, DATE_ADD(CURDATE(), INTERVAL maintenance_every_days DAY), next_maintenance)
                                  WHERE asset_id = ?", [$action === 'wo_done' && $wo['type'] === 'Preventive' ? 1 : 0, $wo['asset_id']]);
                    }
                });
                if ($wo['vehicle_id']) {
                    // LOG2: a repaired vehicle goes back on the dispatch list.
                    hr_exec("UPDATE fleet_vehicles SET status = 'Available' WHERE vehicle_id = ? AND status = 'Under maintenance'", [$wo['vehicle_id']]);
                }
                hr_audit('log1.work_order.' . ($action === 'wo_done' ? 'done' : 'cancel'), ['wo_no' => $wo['wo_no'], 'parts_cost' => $wo['parts_cost']]);
                if ($wo['reporter_user_id']) {
                    hr_notify('employee', $wo['reporter_user_id'], null, 'maintenance_orders', $wo['wo_id'], $wo['wo_no'] . ($action === 'wo_done' ? ' fixed' : ' cancelled'), $resolution);
                }
                hr_flash('success', $wo['wo_no'] . ($action === 'wo_done' ? ' completed.' : ' cancelled.'));
            }
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$tabs = [];
if (hr_can('asset.view') || $canManage) {
    $tabs['register'] = [hr_scope('asset.view') === 'own' && !$canManage ? 'My assets' : 'Assets', null];
}
if (hr_can('maintenance.request') || $canMaintain) {
    $tabs['maintenance'] = ['Work orders', $canMaintain ? (int) hr_val("SELECT COUNT(*) FROM maintenance_orders WHERE status IN ('Open', 'In progress')") : null];
}
if ($canMaintain) {
    $tabs['preventive'] = ['Preventive maintenance', (int) hr_val("SELECT COUNT(*) FROM assets WHERE status <> 'Disposed' AND next_maintenance IS NOT NULL AND next_maintenance <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)")];
}
$tab = erp_current_tab($tabs);
$editing = $canManage && hr_get('edit') !== '' ? (hr_get('edit') === 'new' ? ['po_id' => hr_get('po')] : asset_load(hr_get('edit'))) : null;
if ($editing && !empty($editing['po_id']) && empty($editing['asset_id'])) {
    $po = hr_one('SELECT supplier_id, department_id, order_date FROM purchase_orders WHERE po_id = ?', [$editing['po_id']]);
    $editing += $po ? ['supplier_id' => $po['supplier_id'], 'department_id' => $po['department_id'], 'purchase_date' => $po['order_date']] : [];
}
$employeeOptions = static fn () => hr_employee_options();
$assetPick = static function ($selected = null) {
    $map = [];
    foreach (hr_all("SELECT asset_id, asset_tag, name, location FROM assets WHERE status <> 'Disposed' ORDER BY asset_tag") as $a) {
        $map[$a['asset_id']] = $a['asset_tag'] . ' · ' . $a['name'] . ($a['location'] ? ' · ' . $a['location'] : '');
    }
    return hr_options_map($map, $selected, true, 'No specific asset');
};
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
        <label class="hr-field"><span>Category<?php if (hr_scope('asset.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=asset_category')) ?>">Manage types</a><?php endif; ?></span><select name="category"><?= hr_options(hr_configurable_type_values('asset_category', (string) ($a['category'] ?? '')), $a['category'] ?? 'Room equipment') ?></select></label>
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
