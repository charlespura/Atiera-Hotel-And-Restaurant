<?php

namespace App\Core2\Restaurant;

use App\Core1\Hotel\RoomTypePhotos;
use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Fin\Financials\JournalPoster;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Lookups;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/** CORE2 Menu and recipes: dishes, VAT-inclusive prices, availability, LOG1 stock recipes, and outlets. */
final class MenuService
{
    public function __construct(
        private BudgetGuard $budgets,
        private AuditTrail $audit,
    ) {}

    public function dishId(string $menuItemId): string
    {
        $dish = Db::val('SELECT menu_item_id FROM rest_menu_items WHERE menu_item_id = ?', [$menuItemId]);
        if (! $dish) {
            throw new RuleViolation(__('Menu item not found.'));
        }

        return (string) $dish;
    }

    public function outletId(string $outletId): string
    {
        $outlet = Db::one('SELECT outlet_id FROM rest_outlets WHERE outlet_id = ?', [$outletId]);
        if (! $outlet) {
            throw new RuleViolation(__('Outlet not found.'));
        }

        return (string) $outlet['outlet_id'];
    }

    /**
     * @param array<mixed> $in
     * @return array{0: string, 1: string}
     */
    public function saveItem(array $in): array
    {
        $id = (string) ($in['menu_item_id'] ?? '');
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 120);
        $price = JournalPoster::round((float) ($in['price'] ?? 0));
        if ($name === '' || $price <= 0) {
            throw new RuleViolation(__('Enter the dish name and its price.'));
        }
        if (Db::val('SELECT 1 FROM rest_menu_items WHERE name = ? AND menu_item_id <> ?', [$name, $id])) {
            throw new RuleViolation(__('A menu item with that name already exists.'));
        }

        $old = $id !== '' ? Db::one('SELECT * FROM rest_menu_items WHERE menu_item_id = ?', [$id]) : null;
        $category = (string) ($in['category'] ?? '');
        if (! Lookups::typeIsActive('restaurant_category', $category) && (! $old || $old['category'] !== $category)) {
            throw new RuleViolation(__('Choose an active menu category.'));
        }
        $kind = Lookups::typeBehavior('restaurant_category', $category);
        if (! in_array($kind, ['Food', 'Beverage'], true)) {
            throw new RuleViolation(__('This menu category has no valid food or beverage classification.'));
        }

        $available = ($in['is_available'] ?? true) ? 1 : 0;
        $description = mb_substr(trim((string) ($in['description'] ?? '')), 0, 255) ?: null;

        if ($old) {
            Db::exec(
                'UPDATE rest_menu_items SET name = ?, category = ?, kind = ?, price = ?, description = ?, is_available = ? WHERE menu_item_id = ?',
                [$name, $category, $kind, $price, $description, $available, $id],
            );
        } else {
            $id = (string) Str::uuid();
            Db::exec(
                'INSERT INTO rest_menu_items (name, category, kind, price, description, is_available, menu_item_id, code) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$name, $category, $kind, $price, $description, $available, $id, $this->budgets->nextNumber('MNU')],
            );
        }

        $this->audit->log('core2.menu.save', ['name' => $name, 'price' => $price]);

        return [$id, $name];
    }

    public function addRecipeLine(string $menuItemId, string $itemId, float $qty): string
    {
        $menu = Db::val('SELECT menu_item_id FROM rest_menu_items WHERE menu_item_id = ?', [$menuItemId]);
        $item = Db::val('SELECT item_id FROM inventory_items WHERE item_id = ? AND is_active = 1', [$itemId]);
        $qty = round($qty, 4);
        if (! $menu || ! $item || $qty <= 0) {
            throw new RuleViolation(__('Choose the stock item and the quantity used per serving.'));
        }

        LaravelDB::table('rest_recipe_lines')->updateOrInsert(
            ['menu_item_id' => $menu, 'item_id' => $item],
            ['qty' => $qty],
        );

        return (string) $menu;
    }

    public function removeRecipeLine(string $menuItemId, string $itemId): void
    {
        Db::exec('DELETE FROM rest_recipe_lines WHERE menu_item_id = ? AND item_id = ?', [$menuItemId, $itemId]);
    }

    public function toggle(string $menuItemId): void
    {
        Db::exec('UPDATE rest_menu_items SET is_available = 1 - is_available WHERE menu_item_id = ?', [$menuItemId]);
    }

    /** @param array<mixed> $in */
    public function saveOutlet(array $in): string
    {
        $id = (string) ($in['outlet_id'] ?? '');
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 80);
        if ($name === '') {
            throw new RuleViolation(__('Enter the outlet name.'));
        }

        $opensRaw = (string) ($in['opens_at'] ?? '');
        $closesRaw = (string) ($in['closes_at'] ?? '');
        $opens = preg_match('/^\d{2}:\d{2}$/', $opensRaw) ? $opensRaw.':00' : null;
        $closes = preg_match('/^\d{2}:\d{2}$/', $closesRaw) ? $closesRaw.':00' : null;
        $online = ! empty($in['show_online']) ? 1 : 0;
        $bookings = $online && ! empty($in['takes_bookings']) ? 1 : 0;
        if ($bookings && (! $opens || ! $closes || $closes <= $opens)) {
            throw new RuleViolation(__('Enter the opening and closing time so guests can request a table.'));
        }

        $values = [
            $name,
            ($in['storeroom_id'] ?? '') ?: null,
            ($in['department_id'] ?? '') ?: null,
            ($in['is_active'] ?? true) ? 1 : 0,
            mb_substr(trim((string) ($in['description'] ?? '')), 0, 500) ?: null,
            $opens,
            $closes,
            $online,
            $bookings,
        ];

        if ($id !== '' && Db::val('SELECT 1 FROM rest_outlets WHERE outlet_id = ?', [$id])) {
            Db::exec(
                'UPDATE rest_outlets SET name = ?, storeroom_id = ?, department_id = ?, is_active = ?, description = ?, opens_at = ?, closes_at = ?, show_online = ?, takes_bookings = ? WHERE outlet_id = ?',
                [...$values, $id],
            );
        } else {
            Db::exec(
                'INSERT INTO rest_outlets (name, storeroom_id, department_id, is_active, description, opens_at, closes_at, show_online, takes_bookings, outlet_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [...$values, (string) Str::uuid()],
            );
        }

        return $name;
    }

    /** @return list<array<string, mixed>> */
    public function items(): array
    {
        return Db::all(
            "SELECT m.*,
                    (SELECT COALESCE(SUM(r.qty * i.avg_cost), 0) FROM rest_recipe_lines r JOIN inventory_items i ON i.item_id = r.item_id WHERE r.menu_item_id = m.menu_item_id) AS cost,
                    (SELECT COUNT(*) FROM rest_recipe_lines r WHERE r.menu_item_id = m.menu_item_id) AS ingredients
               FROM rest_menu_items m
               LEFT JOIN hr_configurable_types ct ON ct.group_key = 'restaurant_category' AND ct.name = m.category
              ORDER BY COALESCE(ct.sort_order, 9999), m.category, m.name",
        );
    }

    /** @return ?array<string, mixed> */
    public function item(string $menuItemId): ?array
    {
        return Db::one('SELECT * FROM rest_menu_items WHERE menu_item_id = ?', [$menuItemId]);
    }

    /** @return list<array<string, mixed>> */
    public function recipeLines(string $menuItemId): array
    {
        return Db::all(
            'SELECT r.item_id, r.qty, i.name, i.unit, i.avg_cost
               FROM rest_recipe_lines r
               JOIN inventory_items i ON i.item_id = r.item_id
              WHERE r.menu_item_id = ?
              ORDER BY i.name',
            [$menuItemId],
        );
    }

    /**
     * @param list<mixed> $menuItemIds
     * @return array<string, string>
     */
    public function menuPhotoUrls(array $menuItemIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $menuItemIds))));
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $rows = Db::all(
            "SELECT owner_id, file FROM site_photos WHERE owner_type = 'menu_item' AND owner_id IN ($placeholders)
              ORDER BY sort_order DESC, created_at DESC",
            $ids,
        );
        $urls = [];
        foreach ($rows as $row) {
            $file = (string) $row['file'];
            $urls[(string) $row['owner_id']] = str_starts_with($file, 'asset:')
                ? '/assets/site/photos/'.rawurlencode(substr($file, 6))
                : '/booking/photo.php?f='.rawurlencode($file);
        }

        return $urls;
    }

    /**
     * @param array<int, array<string, mixed>> $outlets
     * @return array<string, array<int, array{id: string, caption: ?string, sample: bool, url: string}>>
     */
    public function outletPhotos(array $outlets, RoomTypePhotos $photos): array
    {
        $out = [];
        foreach ($outlets as $outlet) {
            $id = (string) $outlet['outlet_id'];
            $out[$id] = $photos->forOwner('outlet', $id);
        }

        return $out;
    }
}
