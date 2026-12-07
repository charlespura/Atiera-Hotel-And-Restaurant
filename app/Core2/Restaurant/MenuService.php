<?php

namespace Atiera\Core2\Restaurant;

use RuntimeException;

/**
 * CORE2 Menu and recipes: menu items and prices, availability, each dish's recipe (the LOG1 stock used per
 * serving, which drives stock deduction and food cost), and the outlets with what the guest website shows of them.
 */
final class MenuService
{
    /** The id of a menu item (for its photos). */
    public function dishId(string $menuItemId): string
    {
        $dish = hr_val('SELECT menu_item_id FROM rest_menu_items WHERE menu_item_id = ?', [$menuItemId]);
        if (!$dish) {
            throw new RuntimeException('Menu item not found.');
        }
        return $dish;
    }

    /** The id of an outlet (for its photos). */
    public function outletId(string $outletId): string
    {
        $outlet = hr_one('SELECT outlet_id FROM rest_outlets WHERE outlet_id = ?', [$outletId]);
        if (!$outlet) {
            throw new RuntimeException('Outlet not found.');
        }
        return $outlet['outlet_id'];
    }

    /** Adds or updates a menu item ($in: menu_item_id, name, price, category, description, is_available); returns [id, name]. */
    public function saveItem(array $in): array
    {
        $id = $in['menu_item_id'];
        $name = mb_substr($in['name'], 0, 120);
        $price = fin_round(erp_number($in['price']));
        if ($name === '' || $price <= 0) {
            throw new RuntimeException('Enter the dish name and its price.');
        }
        if (hr_val('SELECT 1 FROM rest_menu_items WHERE name = ? AND menu_item_id <> ?', [$name, $id])) {
            throw new RuntimeException('A menu item with that name already exists.');
        }
        $old = $id !== '' ? hr_one('SELECT * FROM rest_menu_items WHERE menu_item_id = ?', [$id]) : null;
        $category = $in['category'];
        if (!hr_configurable_type_is_active('restaurant_category', $category) && (!$old || $old['category'] !== $category)) {
            throw new RuntimeException('Choose an active menu category.');
        }
        $kind = hr_configurable_type_behavior('restaurant_category', $category);
        if (!in_array($kind, ['Food', 'Beverage'], true)) {
            throw new RuntimeException('This menu category has no valid food or beverage classification.');
        }
        $values = [$name, $category, $kind, $price, mb_substr($in['description'], 0, 255) ?: null, $in['is_available'] === '0' ? 0 : 1];
        if ($old) {
            hr_exec('UPDATE rest_menu_items SET name = ?, category = ?, kind = ?, price = ?, description = ?, is_available = ? WHERE menu_item_id = ?', [...$values, $id]);
        } else {
            $id = hr_uuid();
            hr_exec('INSERT INTO rest_menu_items (name, category, kind, price, description, is_available, menu_item_id, code) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $id, erp_next_no('MNU')]);
        }
        hr_audit('core2.menu.save', ['name' => $name, 'price' => $price]);
        return [$id, $name];
    }

    /** Adds or updates a recipe line (stock item and quantity per serving); returns the menu item id. */
    public function addRecipeLine(string $menuItemId, string $itemId, string $qty): string
    {
        $menu = hr_val('SELECT menu_item_id FROM rest_menu_items WHERE menu_item_id = ?', [$menuItemId]);
        $item = hr_val('SELECT item_id FROM inventory_items WHERE item_id = ? AND is_active = 1', [$itemId]);
        $qty = round(erp_number($qty), 4);
        if (!$menu || !$item || $qty <= 0) {
            throw new RuntimeException('Choose the stock item and the quantity used per serving.');
        }
        hr_exec('INSERT INTO rest_recipe_lines (menu_item_id, item_id, qty) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE qty = VALUES(qty)', [$menu, $item, $qty]);
        return $menu;
    }

    public function removeRecipeLine(string $menuItemId, string $itemId): void
    {
        hr_exec('DELETE FROM rest_recipe_lines WHERE menu_item_id = ? AND item_id = ?', [$menuItemId, $itemId]);
    }

    public function toggle(string $menuItemId): void
    {
        hr_exec('UPDATE rest_menu_items SET is_available = 1 - is_available WHERE menu_item_id = ?', [$menuItemId]);
    }

    /**
     * Adds or updates an outlet ($in: outlet_id, name, storeroom_id, department_id, is_active, description, opens_at,
     * closes_at, show_online, takes_bookings); online table requests need the opening hours. Returns the name.
     */
    public function saveOutlet(array $in): string
    {
        $id = $in['outlet_id'];
        $name = mb_substr($in['name'], 0, 80);
        if ($name === '') {
            throw new RuntimeException('Enter the outlet name.');
        }
        $opens = preg_match('/^\d{2}:\d{2}$/', $in['opens_at']) ? $in['opens_at'] . ':00' : null;
        $closes = preg_match('/^\d{2}:\d{2}$/', $in['closes_at']) ? $in['closes_at'] . ':00' : null;
        $online = $in['show_online'] === '1' ? 1 : 0;
        $bookings = $online && $in['takes_bookings'] === '1' ? 1 : 0;
        if ($bookings && (!$opens || !$closes || $closes <= $opens)) {
            throw new RuntimeException('Enter the opening and closing time so guests can request a table.');
        }
        $values = [$name, $in['storeroom_id'] ?: null, $in['department_id'] ?: null, $in['is_active'] === '0' ? 0 : 1,
            mb_substr($in['description'], 0, 500) ?: null, $opens, $closes, $online, $bookings];
        if ($id !== '' && hr_val('SELECT 1 FROM rest_outlets WHERE outlet_id = ?', [$id])) {
            hr_exec('UPDATE rest_outlets SET name = ?, storeroom_id = ?, department_id = ?, is_active = ?, description = ?, opens_at = ?, closes_at = ?, show_online = ?, takes_bookings = ? WHERE outlet_id = ?', [...$values, $id]);
        } else {
            hr_exec('INSERT INTO rest_outlets (name, storeroom_id, department_id, is_active, description, opens_at, closes_at, show_online, takes_bookings, outlet_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, hr_uuid()]);
        }
        return $name;
    }

    /** Every menu item with its recipe cost and number of ingredients, by category. */
    public function items(): array
    {
        return hr_all("SELECT m.*, (SELECT COALESCE(SUM(r.qty * i.avg_cost), 0) FROM rest_recipe_lines r JOIN inventory_items i ON i.item_id = r.item_id WHERE r.menu_item_id = m.menu_item_id) AS cost,
                               (SELECT COUNT(*) FROM rest_recipe_lines r WHERE r.menu_item_id = m.menu_item_id) AS ingredients
                          FROM rest_menu_items m LEFT JOIN hr_configurable_types ct ON ct.group_key = 'restaurant_category' AND ct.name = m.category
                         ORDER BY COALESCE(ct.sort_order, 9999), m.category, m.name");
    }

    public function item(string $menuItemId): ?array
    {
        return hr_one('SELECT * FROM rest_menu_items WHERE menu_item_id = ?', [$menuItemId]);
    }
}
