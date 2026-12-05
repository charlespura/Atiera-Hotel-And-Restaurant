<?php
/**
 * CORE2 Menu and recipes.
 *   menu.manage: menu items and prices (VAT included), availability, and each dish's recipe: the LOG1 stock
 *   items and quantities used per serving. The recipe drives stock deduction and cost of sales when a sale is
 *   closed, and the food-cost % shown here. Outlets choose the storeroom they cook from and the department
 *   that earns their revenue, and what the guest website (/booking/) shows about them: description, opening
 *   hours, photos, and whether guests can request a table online.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/site.php'; // CORE2 helpers + website photos
hr_require('menu.manage');

$formError = '';
$formValues = [];
$formOutletId = '';
if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'menu'];
    if ($action === 'outlet_save') {
        $formOutletId = hr_in('outlet_id');
        foreach (['name', 'storeroom_id', 'department_id', 'is_active', 'description', 'opens_at', 'closes_at', 'show_online', 'takes_bookings'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
    }
    try {
        if (str_starts_with($action, 'photo_') && hr_in('menu_item_id') !== '') {
            $dish = hr_val('SELECT menu_item_id FROM rest_menu_items WHERE menu_item_id = ?', [hr_in('menu_item_id')]);
            if (!$dish) {
                throw new RuntimeException('Menu item not found.');
            }
            $back = ['tab' => 'menu', 'item' => $dish];
            site_photo_action('menu_item', $dish);
        } elseif (str_starts_with($action, 'photo_')) {
            $photoOutlet = hr_one('SELECT outlet_id FROM rest_outlets WHERE outlet_id = ?', [hr_in('outlet_id')]);
            if (!$photoOutlet) {
                throw new RuntimeException('Outlet not found.');
            }
            $back = ['tab' => 'outlets', 'outlet' => $photoOutlet['outlet_id']];
            site_photo_action('outlet', $photoOutlet['outlet_id']);
        }
        if ($action === 'item_save') {
            $id = hr_in('menu_item_id');
            $name = mb_substr(hr_in('name'), 0, 120);
            $price = fin_round(erp_number(hr_in('price')));
            if ($name === '' || $price <= 0) {
                throw new RuntimeException('Enter the dish name and its price.');
            }
            if (hr_val('SELECT 1 FROM rest_menu_items WHERE name = ? AND menu_item_id <> ?', [$name, $id])) {
                throw new RuntimeException('A menu item with that name already exists.');
            }
            $old = $id !== '' ? hr_one('SELECT * FROM rest_menu_items WHERE menu_item_id = ?', [$id]) : null;
            $category = hr_in('category');
            if (!hr_configurable_type_is_active('restaurant_category', $category) && (!$old || $old['category'] !== $category)) {
                throw new RuntimeException('Choose an active menu category.');
            }
            $kind = hr_configurable_type_behavior('restaurant_category', $category);
            if (!in_array($kind, ['Food', 'Beverage'], true)) {
                throw new RuntimeException('This menu category has no valid food or beverage classification.');
            }
            $values = [$name, $category, $kind, $price, mb_substr(hr_in('description'), 0, 255) ?: null, hr_in('is_available') === '0' ? 0 : 1];
            if ($old) {
                hr_exec('UPDATE rest_menu_items SET name = ?, category = ?, kind = ?, price = ?, description = ?, is_available = ? WHERE menu_item_id = ?', [...$values, $id]);
            } else {
                $id = hr_uuid();
                hr_exec('INSERT INTO rest_menu_items (name, category, kind, price, description, is_available, menu_item_id, code) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $id, erp_next_no('MNU')]);
            }
            hr_audit('core2.menu.save', ['name' => $name, 'price' => $price]);
            hr_flash('success', "$name saved. Add its recipe so stock and food cost are tracked.");
            $back = ['tab' => 'menu', 'item' => $id];
        }
        if ($action === 'recipe_add') {
            $menu = hr_val('SELECT menu_item_id FROM rest_menu_items WHERE menu_item_id = ?', [hr_in('menu_item_id')]);
            $item = hr_val('SELECT item_id FROM inventory_items WHERE item_id = ? AND is_active = 1', [hr_in('item_id')]);
            $qty = round(erp_number(hr_in('qty')), 4);
            if (!$menu || !$item || $qty <= 0) {
                throw new RuntimeException('Choose the stock item and the quantity used per serving.');
            }
            hr_exec('INSERT INTO rest_recipe_lines (menu_item_id, item_id, qty) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE qty = VALUES(qty)', [$menu, $item, $qty]);
            hr_flash('success', 'Ingredient saved.');
            $back = ['tab' => 'menu', 'item' => $menu];
        }
        if ($action === 'recipe_remove') {
            hr_exec('DELETE FROM rest_recipe_lines WHERE menu_item_id = ? AND item_id = ?', [hr_in('menu_item_id'), hr_in('item_id')]);
            hr_flash('info', 'Ingredient removed.');
            $back = ['tab' => 'menu', 'item' => hr_in('menu_item_id')];
        }
        if ($action === 'toggle') {
            hr_exec('UPDATE rest_menu_items SET is_available = 1 - is_available WHERE menu_item_id = ?', [hr_in('menu_item_id')]);
            hr_flash('info', 'Availability changed.');
        }
        if ($action === 'outlet_save') {
            $id = hr_in('outlet_id');
            $name = mb_substr(hr_in('name'), 0, 80);
            if ($name === '') {
                throw new RuntimeException('Enter the outlet name.');
            }
            $opens = preg_match('/^\d{2}:\d{2}$/', hr_in('opens_at')) ? hr_in('opens_at') . ':00' : null;
            $closes = preg_match('/^\d{2}:\d{2}$/', hr_in('closes_at')) ? hr_in('closes_at') . ':00' : null;
            $online = hr_in('show_online') === '1' ? 1 : 0;
            $bookings = $online && hr_in('takes_bookings') === '1' ? 1 : 0;
            if ($bookings && (!$opens || !$closes || $closes <= $opens)) {
                throw new RuntimeException('Enter the opening and closing time so guests can request a table.');
            }
            $values = [$name, hr_in('storeroom_id') ?: null, hr_in('department_id') ?: null, hr_in('is_active') === '0' ? 0 : 1,
                mb_substr(hr_in('description'), 0, 500) ?: null, $opens, $closes, $online, $bookings];
            if ($id !== '' && hr_val('SELECT 1 FROM rest_outlets WHERE outlet_id = ?', [$id])) {
                hr_exec('UPDATE rest_outlets SET name = ?, storeroom_id = ?, department_id = ?, is_active = ?, description = ?, opens_at = ?, closes_at = ?, show_online = ?, takes_bookings = ? WHERE outlet_id = ?', [...$values, $id]);
            } else {
                hr_exec('INSERT INTO rest_outlets (name, storeroom_id, department_id, is_active, description, opens_at, closes_at, show_online, takes_bookings, outlet_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, hr_uuid()]);
            }
            hr_flash('success', "Outlet $name saved.");
            $back = ['tab' => 'outlets'];
        }
    } catch (RuntimeException $error) {
        if ($action === 'outlet_save') $formError = $error->getMessage();
        else hr_flash('danger', $error->getMessage());
    }
    if ($action !== 'outlet_save' || $formError === '') hr_redirect(hr_self($back));
}

$tabs = ['menu' => ['Menu and recipes', null], 'outlets' => ['Outlets', null]];
$tab = erp_current_tab($tabs);
$items = hr_all("SELECT m.*, (SELECT COALESCE(SUM(r.qty * i.avg_cost), 0) FROM rest_recipe_lines r JOIN inventory_items i ON i.item_id = r.item_id WHERE r.menu_item_id = m.menu_item_id) AS cost,
                        (SELECT COUNT(*) FROM rest_recipe_lines r WHERE r.menu_item_id = m.menu_item_id) AS ingredients
                   FROM rest_menu_items m LEFT JOIN hr_configurable_types ct ON ct.group_key = 'restaurant_category' AND ct.name = m.category
                  ORDER BY COALESCE(ct.sort_order, 9999), m.category, m.name");
$photos = site_menu_photo_urls(array_column($items, 'menu_item_id'));
$editing = hr_get('item') !== '' ? (hr_get('item') === 'new' ? [] : hr_one('SELECT * FROM rest_menu_items WHERE menu_item_id = ?', [hr_get('item')])) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Menu & Recipes | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Menu & Recipes | ' . $tabs[$tab][0], 'core2_menu'); ?>

<?php if ($tab === 'outlets'):
    $outlets = hr_all('SELECT o.*, s.name AS storeroom, d.name AS department_name FROM rest_outlets o LEFT JOIN storerooms s ON s.storeroom_id = o.storeroom_id
                         LEFT JOIN departments d ON d.department_id = o.department_id ORDER BY o.name');
    $edit = hr_get('outlet') !== '' ? (hr_one('SELECT * FROM rest_outlets WHERE outlet_id = ?', [hr_get('outlet')]) ?: []) : []; ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Outlets <small>Where each outlet takes its ingredients and which department earns the sales</small></div><button class="ui-button ui-button-primary" type="button" id="addOutletButton">Add outlet</button></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Outlet</th><th>Storeroom (LOG1)</th><th>Department (FIN)</th><th></th></tr></thead><tbody>
      <?php foreach ($outlets as $o): ?><tr><td data-label="Outlet"><strong><?= hr_e($o['name']) ?></strong> <?= $o['is_active'] ? '' : hr_badge('Inactive') ?><br><small class="hr-muted"><?= $o['show_online'] ? 'On the website' . ($o['takes_bookings'] ? ' · table requests' : '') . (site_hours($o) !== '' ? ' · ' . hr_e(site_hours($o)) : '') : 'Not on the website' ?></small></td><td data-label="Storeroom"><?= hr_e($o['storeroom'] ?? 'None: no stock deduction') ?></td>
        <td data-label="Department"><?= hr_e($o['department_name'] ?? 'Not set') ?></td><td data-label=""><div class="hr-actions"><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($o['name']) ?>" title="Edit <?= hr_e($o['name']) ?>" data-edit-outlet="<?= hr_e(json_encode($o, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) ?>"></button><a class="ui-action" href="<?= hr_e(hr_self(['tab' => 'outlets', 'outlet' => $o['outlet_id']])) ?>">Photos</a></div></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <p class="hr-muted">Without a department, sales still post to FIN but are not counted against a department's budget or report.</p>
    </section>
    <aside class="hr-card">
      <?php if ($edit): ?>
        <div class="hr-card-title" style="margin-top:20px">Photos on the website</div>
        <?= site_photo_manager('outlet', $edit['outlet_id'], ['outlet_id' => $edit['outlet_id'], 'tab' => 'outlets'], 'No photos yet. The website shows a sample photo until you upload one.') ?>
      <?php else: ?>
        <div class="hr-card-title">Outlet photos</div><p class="hr-muted">Choose Photos on an outlet row to manage the images shown on the guest website.</p>
      <?php endif; ?>
    </aside>
  </div>

<?php else: ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title"><span>Menu</span><small><a class="hr-link" href="<?= hr_e(hr_self(['item' => 'new'])) ?>">+ New menu item</a></small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Item</th><th class="hr-num">Price</th><th class="hr-num">Recipe cost</th><th class="hr-num">Food cost</th><th>Status</th><th></th></tr></thead><tbody>
      <?php $category = null; foreach ($items as $m): [$net] = fin_vat_split((float) $m['price']); $pct = $net > 0 ? (float) $m['cost'] / $net * 100 : 0;
          if ($m['category'] !== $category): $category = $m['category']; ?><tr><td colspan="6" class="hr-section-title" style="margin:0;padding-top:14px"><?= hr_e($category) ?></td></tr><?php endif; ?>
        <tr><td data-label="Item"><div class="rest-dish"><?= site_dish_thumb($photos[$m['menu_item_id']] ?? null, $m['name']) ?><span><a class="hr-link" href="<?= hr_e(hr_self(['item' => $m['menu_item_id']])) ?>"><strong><?= hr_e($m['name']) ?></strong></a><br><small class="hr-muted"><?= hr_e($m['code']) ?> · <?= (int) $m['ingredients'] ?> ingredient(s)<?= isset($photos[$m['menu_item_id']]) ? '' : ' · no photo' ?></small></span></div></td>
          <td data-label="Price" class="hr-num"><?= hr_money($m['price']) ?></td><td data-label="Recipe cost" class="hr-num"><?= $m['ingredients'] ? hr_money($m['cost']) : '—' ?></td>
          <td data-label="Food cost" class="hr-num"><?= $m['ingredients'] ? '<span style="' . ($pct > 40 ? 'color:var(--danger, #b42318);font-weight:600' : '') . '">' . round($pct) . '%</span>' : '<span class="hr-muted">No recipe</span>' ?></td>
          <td data-label="Status"><?= hr_badge($m['is_available'] ? 'Active' : 'Inactive') ?></td>
          <td data-label=""><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="menu_item_id" value="<?= hr_e($m['menu_item_id']) ?>">
            <button class="ui-action" type="submit"><?= $m['is_available'] ? '86 it (sold out)' : 'Make available' ?></button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$items) echo hr_empty(6, 'No menu items yet.'); ?>
      </tbody></table></div>
      <p class="hr-muted">Food cost = recipe cost at current average stock cost ÷ price before VAT. Above 40% is shown in red.</p>
    </section>
    <aside class="hr-card">
      <?php if ($editing !== null): $m = $editing; ?>
        <div class="hr-card-title"><?= $m ? 'Edit ' . hr_e($m['name']) : 'New menu item' ?></div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="item_save"><input type="hidden" name="menu_item_id" value="<?= hr_e($m['menu_item_id'] ?? '') ?>">
          <label class="hr-field"><span>Name</span><input name="name" required maxlength="120" value="<?= hr_e($m['name'] ?? '') ?>"></label>
          <div class="hr-form-row">
            <label class="hr-field"><span>Category<?php if (hr_scope('menu.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=restaurant_category')) ?>">Manage types</a><?php endif; ?></span><select name="category"><?= hr_options(hr_configurable_type_values('restaurant_category', $m['category'] ?? null), $m['category'] ?? 'Mains') ?></select></label>
            <label class="hr-field"><span>Price (VAT incl.)</span><input type="number" name="price" min="0.01" step="0.01" required value="<?= hr_e($m['price'] ?? '') ?>"></label>
          </div>
          <label class="hr-field"><span>Description</span><input name="description" maxlength="255" value="<?= hr_e($m['description'] ?? '') ?>"></label>
          <label class="hr-field"><span>Status</span><select name="is_available"><?= hr_options_map(['1' => 'Available', '0' => 'Not available'], (string) ($m['is_available'] ?? '1')) ?></select></label>
          <button class="ui-button ui-button-primary" type="submit">Save item</button></form>
        <?php if ($m): ?>
          <div class="hr-card-title" style="margin-top:20px">Photo <small>The first photo shows on the guest menu, kiosk, POS and kitchen display</small></div>
          <?= site_photo_manager('menu_item', $m['menu_item_id'], ['menu_item_id' => $m['menu_item_id'], 'tab' => 'menu'], 'No photo yet. Guests and the kitchen only see the name until you add one.') ?>
        <?php endif; ?>
        <?php if ($m): $recipe = hr_all('SELECT r.*, i.name, i.unit, i.avg_cost FROM rest_recipe_lines r JOIN inventory_items i ON i.item_id = r.item_id WHERE r.menu_item_id = ? ORDER BY i.name', [$m['menu_item_id']]); ?>
          <div class="hr-card-title" style="margin-top:20px">Recipe (per serving) <small><?= hr_money(rest_recipe_cost($m['menu_item_id'])) ?></small></div>
          <?php foreach ($recipe as $r): ?>
            <div class="hr-tile"><strong><?= hr_e($r['name']) ?></strong><span><?= log_qty($r['qty']) ?> <?= hr_e($r['unit']) ?> · <?= hr_money((float) $r['qty'] * (float) $r['avg_cost']) ?>
              <form method="post" class="hr-inline-form" style="display:inline"><?= hr_csrf_field() ?><input type="hidden" name="action" value="recipe_remove"><input type="hidden" name="menu_item_id" value="<?= hr_e($m['menu_item_id']) ?>"><input type="hidden" name="item_id" value="<?= hr_e($r['item_id']) ?>">
                <button class="ui-action ui-action-delete" type="submit">Remove</button></form></span></div>
          <?php endforeach; ?>
          <form method="post" class="hr-form" style="margin-top:8px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="recipe_add"><input type="hidden" name="menu_item_id" value="<?= hr_e($m['menu_item_id']) ?>">
            <label class="hr-field"><span>Stock item (LOG1)</span><select name="item_id" required><?= log_item_options() ?></select></label>
            <label class="hr-field"><span>Quantity per serving (in the item's unit)</span><input type="number" name="qty" min="0.0001" step="0.0001" required placeholder="0.15"></label>
            <button class="ui-button ui-button-secondary" type="submit">Add ingredient</button></form>
        <?php endif; ?>
      <?php else: ?>
        <div class="hr-card-title">Recipes and stock</div>
        <p class="hr-muted">Every sale takes the recipe's ingredients out of the outlet's storeroom and posts their cost to FIN, so the kitchen's stock and food cost stay right. Choose a dish to edit its recipe.</p>
        <a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['item' => 'new'])) ?>">+ New menu item</a>
      <?php endif; ?>
    </aside>
  </div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
<?php if ($tab === 'outlets'): ?>
<div id="outletModal" class="ui-modal-form fixed inset-0 bg-black/50 <?= $formError !== '' ? '' : 'hidden' ?> items-center justify-center z-50" data-ui-modal aria-labelledby="outletModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div class="ui-modal-panel">
    <h2 class="ui-modal-header" id="outletModalTitle"><?= $formOutletId !== '' ? 'Edit outlet: ' . hr_e($formValues['name'] ?? '') : 'Add outlet' ?></h2>
    <?php if ($formError !== ''): ?><p class="hr-alert hr-alert-danger" role="alert"><?= hr_e($formError) ?></p><?php endif; ?>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="outlet_save"><input type="hidden" name="tab" value="outlets"><input type="hidden" name="outlet_id" id="outlet_id" value="<?= hr_e($formOutletId) ?>">
      <label class="hr-field"><span>Name</span><input name="name" id="outlet_name" required maxlength="80" value="<?= hr_e($formValues['name'] ?? '') ?>"></label>
      <label class="hr-field"><span>Storeroom</span><select name="storeroom_id" id="outlet_storeroom_id"><?= log_storeroom_options($formValues['storeroom_id'] ?? null, true) ?></select></label>
      <label class="hr-field"><span>Department</span><select name="department_id" id="outlet_department_id"><?= hr_department_options($formValues['department_id'] ?? null) ?></select></label>
      <label class="hr-field"><span>Status</span><select name="is_active" id="outlet_is_active"><?= hr_options_map(['1' => 'Active', '0' => 'Inactive'], (string) ($formValues['is_active'] ?? '1')) ?></select></label>
      <div class="hr-section-title">Guest website</div>
      <label class="hr-field"><span>Description</span><textarea name="description" id="outlet_description" rows="2" maxlength="500" placeholder="What guests can expect"><?= hr_e($formValues['description'] ?? '') ?></textarea></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Opens</span><input type="time" name="opens_at" id="outlet_opens_at" value="<?= hr_e(substr((string) ($formValues['opens_at'] ?? ''), 0, 5)) ?>"></label>
        <label class="hr-field"><span>Closes</span><input type="time" name="closes_at" id="outlet_closes_at" value="<?= hr_e(substr((string) ($formValues['closes_at'] ?? ''), 0, 5)) ?>"></label>
      </div>
      <label class="hr-field"><span>Show on the website</span><select name="show_online" id="outlet_show_online"><?= hr_options_map(['1' => 'Yes', '0' => 'No'], (string) ($formValues['show_online'] ?? '0')) ?></select></label>
      <label class="hr-field"><span>Online table requests</span><select name="takes_bookings" id="outlet_takes_bookings"><?= hr_options_map(['1' => 'Yes: guests can request a table (Tables → Online requests)', '0' => 'No'], (string) ($formValues['takes_bookings'] ?? '0')) ?></select></label>
      <div class="ui-modal-footer"><button class="ui-button ui-button-secondary" type="button" data-ui-modal-close onclick="closeOutletModal()">Cancel</button><button class="ui-button ui-button-primary" type="submit">Save outlet</button></div>
    </form>
  </div>
</div>
<script>
function closeOutletModal() { document.getElementById('outletModal').classList.add('hidden'); }
document.getElementById('addOutletButton').addEventListener('click', function () {
  const modal = document.getElementById('outletModal');
  modal.querySelector('form').reset();
  modal.querySelector('[role="alert"]')?.remove();
  document.getElementById('outletModalTitle').textContent = 'Add outlet';
  document.getElementById('outlet_id').value = '';
  document.getElementById('outlet_name').value = '';
  document.getElementById('outlet_storeroom_id').value = '';
  document.getElementById('outlet_department_id').value = '';
  document.getElementById('outlet_is_active').value = '1';
  document.getElementById('outlet_description').value = '';
  document.getElementById('outlet_opens_at').value = '';
  document.getElementById('outlet_closes_at').value = '';
  document.getElementById('outlet_show_online').value = '0';
  document.getElementById('outlet_takes_bookings').value = '0';
  modal.classList.remove('hidden');
});
document.querySelectorAll('[data-edit-outlet]').forEach(function (button) {
  button.addEventListener('click', function () {
    const record = JSON.parse(button.dataset.editOutlet);
    const modal = document.getElementById('outletModal');
    modal.querySelector('[role="alert"]')?.remove();
    document.getElementById('outletModalTitle').textContent = 'Edit outlet: ' + record.name;
    document.getElementById('outlet_id').value = record.outlet_id;
    document.getElementById('outlet_name').value = record.name;
    document.getElementById('outlet_storeroom_id').value = record.storeroom_id || '';
    document.getElementById('outlet_department_id').value = record.department_id || '';
    document.getElementById('outlet_is_active').value = Number(record.is_active) ? '1' : '0';
    document.getElementById('outlet_description').value = record.description || '';
    document.getElementById('outlet_opens_at').value = (record.opens_at || '').slice(0, 5);
    document.getElementById('outlet_closes_at').value = (record.closes_at || '').slice(0, 5);
    document.getElementById('outlet_show_online').value = Number(record.show_online) ? '1' : '0';
    document.getElementById('outlet_takes_bookings').value = Number(record.takes_bookings) ? '1' : '0';
    modal.classList.remove('hidden');
  });
});
</script>
<?php endif; ?>
</body>
</html>
