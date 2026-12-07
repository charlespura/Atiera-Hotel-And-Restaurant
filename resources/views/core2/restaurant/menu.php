<?php
/**
 * core2/restaurant/menu.php, drawn by app/Http/Controllers/Core2/Restaurant/MenuController.php.
 *
 * Values from the controller: $editing, $formError, $formOutletId, $formValues, $items, $outletValues, $photos, $tab, $tabs.
 */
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
      <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Outlets <small>Where each outlet takes its ingredients and which department earns the sales</small></div><button class="ui-button ui-button-primary" type="button" id="addOutletButton"<?= hr_edit_attrs('outletModal', 'Add outlet', $outletValues([])) ?>>Add outlet</button></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Outlet</th><th>Storeroom (LOG1)</th><th>Department (FIN)</th><th></th></tr></thead><tbody>
      <?php foreach ($outlets as $o): ?><tr><td data-label="Outlet"><strong><?= hr_e($o['name']) ?></strong> <?= $o['is_active'] ? '' : hr_badge('Inactive') ?><br><small class="hr-muted"><?= $o['show_online'] ? 'On the website' . ($o['takes_bookings'] ? ' · table requests' : '') . (site_hours($o) !== '' ? ' · ' . hr_e(site_hours($o)) : '') : 'Not on the website' ?></small></td><td data-label="Storeroom"><?= hr_e($o['storeroom'] ?? 'None: no stock deduction') ?></td>
        <td data-label="Department"><?= hr_e($o['department_name'] ?? 'Not set') ?></td><td data-label=""><div class="hr-actions"><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($o['name']) ?>" title="Edit <?= hr_e($o['name']) ?>"<?= hr_edit_attrs('outletModal', 'Edit outlet: ' . $o['name'], $outletValues($o)) ?>></button><a class="ui-action" href="<?= hr_e(hr_self(['tab' => 'outlets', 'outlet' => $o['outlet_id']])) ?>">Photos</a></div></td></tr><?php endforeach; ?>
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
      <?php $category = null;
    foreach ($items as $m): [$net] = fin_vat_split((float) $m['price']);
        $pct = $net > 0 ? (float) $m['cost'] / $net * 100 : 0;
        if ($m['category'] !== $category): $category = $m['category']; ?><tr><td colspan="6" class="hr-section-title" style="margin:0;padding-top:14px"><?= hr_e($category) ?></td></tr><?php endif; ?>
        <tr><td data-label="Item"><div class="rest-dish"><?= site_dish_thumb($photos[$m['menu_item_id']] ?? null, $m['name']) ?><span><a class="hr-link" href="<?= hr_e(hr_self(['item' => $m['menu_item_id']])) ?>"><strong><?= hr_e($m['name']) ?></strong></a><br><small class="hr-muted"><?= hr_e($m['code']) ?> · <?= (int) $m['ingredients'] ?> ingredient(s)<?= isset($photos[$m['menu_item_id']]) ? '' : ' · no photo' ?></small></span></div></td>
          <td data-label="Price" class="hr-num"><?= hr_money($m['price']) ?></td><td data-label="Recipe cost" class="hr-num"><?= $m['ingredients'] ? hr_money($m['cost']) : '—' ?></td>
          <td data-label="Food cost" class="hr-num"><?= $m['ingredients'] ? '<span style="' . ($pct > 40 ? 'color:var(--danger, #b42318);font-weight:600' : '') . '">' . round($pct) . '%</span>' : '<span class="hr-muted">No recipe</span>' ?></td>
          <td data-label="Status"><?= hr_badge($m['is_available'] ? 'Active' : 'Inactive') ?></td>
          <td data-label=""><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="menu_item_id" value="<?= hr_e($m['menu_item_id']) ?>">
            <button class="ui-action" type="submit"><?= $m['is_available'] ? '86 it (sold out)' : 'Make available' ?></button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$items) {
          echo hr_empty(6, 'No menu items yet.');
      } ?>
      </tbody></table></div>
      <p class="hr-muted">Food cost = recipe cost at current average stock cost ÷ price before VAT. Above 40% is shown in red.</p>
    </section>
    <aside class="hr-card">
      <?php if ($editing !== null): $m = $editing; ?>
        <div class="hr-card-title"><?= $m ? 'Edit ' . hr_e($m['name']) : 'New menu item' ?></div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="item_save"><input type="hidden" name="menu_item_id" value="<?= hr_e($m['menu_item_id'] ?? '') ?>">
          <label class="hr-field"><span>Name</span><input name="name" required maxlength="120" value="<?= hr_e($m['name'] ?? '') ?>"></label>
          <div class="hr-form-row">
            <label class="hr-field"><span>Category<?php if (hr_scope('menu.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=restaurant_category')) ?>">Manage types</a><?php endif; ?></span><select name="category"><?= hr_options(hr_configurable_type_values('restaurant_category', $m['category'] ?? null), $m['category'] ?? 'Mains') ?></select></label>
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
<?php hr_edit_modal_open('outletModal', $formOutletId !== '' ? 'Edit outlet: ' . ($formValues['name'] ?? '') : 'Add outlet', $formError !== '', $formError); ?>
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
  <?= hr_edit_modal_footer(hr_self(['tab' => 'outlets']), 'Save outlet') ?>
</form>
<?php hr_edit_modal_close(); ?>
<?php endif; ?>
</body>
</html>
