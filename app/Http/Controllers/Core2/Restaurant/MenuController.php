<?php

/**
 * CORE2 Menu and recipes.
 *   menu.manage: menu items and prices (VAT included), availability, and each dish's recipe: the LOG1 stock
 *   items and quantities used per serving. The recipe drives stock deduction and cost of sales when a sale is
 *   closed, and the food-cost % shown here. Outlets choose the storeroom they cook from and the department
 *   that earns their revenue, and what the guest website (/booking/) shows about them: description, opening
 *   hours, photos, and whether guests can request a table online.
 * (/core2/restaurant/menu.php through public/router.php, which signs the user in first.)
 * The rules are in app/Core2/Restaurant/MenuService.php; the page is resources/views/core2/restaurant/menu.php.
 */

use Atiera\Core2\Restaurant\MenuService;

require_once APP_ROOT . '/app/Support/core1/site.php'; // CORE2 helpers + website photos
hr_require('menu.manage');

$menuService = new MenuService();
$formError = '';
$formValues = [];
$formOutletId = '';
if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'menu'];
    $outletFields = ['name', 'storeroom_id', 'department_id', 'is_active', 'description', 'opens_at', 'closes_at', 'show_online', 'takes_bookings'];
    if ($action === 'outlet_save') {
        $formOutletId = hr_in('outlet_id');
        foreach ($outletFields as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
    }
    try {
        if (str_starts_with($action, 'photo_') && hr_in('menu_item_id') !== '') {
            $dish = $menuService->dishId(hr_in('menu_item_id'));
            $back = ['tab' => 'menu', 'item' => $dish];
            site_photo_action('menu_item', $dish);
        } elseif (str_starts_with($action, 'photo_')) {
            $photoOutlet = $menuService->outletId(hr_in('outlet_id'));
            $back = ['tab' => 'outlets', 'outlet' => $photoOutlet];
            site_photo_action('outlet', $photoOutlet);
        }
        if ($action === 'item_save') {
            [$id, $name] = $menuService->saveItem(['menu_item_id' => hr_in('menu_item_id'), 'name' => hr_in('name'), 'price' => hr_in('price'),
                'category' => hr_in('category'), 'description' => hr_in('description'), 'is_available' => hr_in('is_available')]);
            hr_flash('success', "$name saved. Add its recipe so stock and food cost are tracked.");
            $back = ['tab' => 'menu', 'item' => $id];
        }
        if ($action === 'recipe_add') {
            $menu = $menuService->addRecipeLine(hr_in('menu_item_id'), hr_in('item_id'), hr_in('qty'));
            hr_flash('success', 'Ingredient saved.');
            $back = ['tab' => 'menu', 'item' => $menu];
        }
        if ($action === 'recipe_remove') {
            $menuService->removeRecipeLine(hr_in('menu_item_id'), hr_in('item_id'));
            hr_flash('info', 'Ingredient removed.');
            $back = ['tab' => 'menu', 'item' => hr_in('menu_item_id')];
        }
        if ($action === 'toggle') {
            $menuService->toggle(hr_in('menu_item_id'));
            hr_flash('info', 'Availability changed.');
        }
        if ($action === 'outlet_save') {
            $in = ['outlet_id' => hr_in('outlet_id')];
            foreach ($outletFields as $field) {
                $in[$field] = hr_in($field);
            }
            $name = $menuService->saveOutlet($in);
            hr_flash('success', "Outlet $name saved.");
            $back = ['tab' => 'outlets'];
        }
    } catch (RuntimeException $error) {
        if ($action === 'outlet_save') {
            $formError = $error->getMessage();
        } else {
            hr_flash('danger', $error->getMessage());
        }
    }
    if ($action !== 'outlet_save' || $formError === '') {
        hr_redirect(hr_self($back));
    }
}

$tabs = ['menu' => ['Menu and recipes', null], 'outlets' => ['Outlets', null]];
$tab = erp_current_tab($tabs);
$items = $menuService->items();
$photos = site_menu_photo_urls(array_column($items, 'menu_item_id'));
$editing = hr_get('item') !== '' ? (hr_get('item') === 'new' ? [] : $menuService->item(hr_get('item'))) : null;
// Values for the edit modal (hr_edit_attrs): Add and Edit fill the same form.
$outletValues = static fn (array $o): array => ['outlet_id' => $o['outlet_id'] ?? '', 'name' => $o['name'] ?? '', 'storeroom_id' => $o['storeroom_id'] ?? '',
    'department_id' => $o['department_id'] ?? '', 'is_active' => (string) (int) ($o['is_active'] ?? 1), 'description' => $o['description'] ?? '',
    'opens_at' => substr((string) ($o['opens_at'] ?? ''), 0, 5), 'closes_at' => substr((string) ($o['closes_at'] ?? ''), 0, 5),
    'show_online' => (string) (int) ($o['show_online'] ?? 0), 'takes_bookings' => (string) (int) ($o['takes_bookings'] ?? 0)];

require APP_ROOT . '/resources/views/core2/restaurant/menu.php';
