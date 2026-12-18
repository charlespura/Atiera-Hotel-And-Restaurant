<?php

namespace App\Log1\Logistics;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\JournalPoster;
use App\Support\Db;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/** Inventory movement ledger and weighted average costing shared across LOG1 and CORE2. */
final class StockLedger
{
    public function __construct(private JournalPoster $journals) {}

    /** @return array{0: string, 1: string} */
    public static function accounts(string $category): array
    {
        return match ($category) {
            'Food' => ['1200', '5000'],
            'Beverage' => ['1210', '5010'],
            'Guest amenities', 'Housekeeping supplies' => ['1220', '5200'],
            'Linen' => ['1220', '5210'],
            'Engineering parts' => ['1230', '5310'],
            'Office supplies' => ['1230', '5500'],
            default => ['1230', '5900'],
        };
    }

    public static function quantity(int|float|string $quantity): string
    {
        return rtrim(rtrim(number_format((float) $quantity, 3, '.', ','), '0'), '.');
    }

    /**
     * Increase stock at the supplied cost or issue it at current average cost.
     * Caller may include this in a larger transaction; nested Laravel transactions remain atomic.
     *
     * @param  array{type?: string, ref_type?: ?string, ref_id?: ?string, ref_no?: ?string, department_id?: ?string, note?: ?string}  $reference
     */
    public function move(string $itemId, string $storeroomId, float $quantity, ?float $unitCost, array $reference = [], ?string $quantityField = null): float
    {
        return Db::tx(function () use ($itemId, $storeroomId, $quantity, $unitCost, $reference, $quantityField): float {
            $itemRow = LaravelDB::table('inventory_items')->where('item_id', $itemId)->lockForUpdate()->first();
            if ($itemRow === null) {
                throw new RuleViolation(__('Item not found.'));
            }
            $item = (array) $itemRow;
            $stockRow = LaravelDB::table('inventory_stock')->where('item_id', $itemId)->where('storeroom_id', $storeroomId)->lockForUpdate()->first();
            $onHand = (float) ($stockRow->qty ?? 0);
            $quantity = round($quantity, 3);
            if ($quantity == 0.0) {
                return 0.0;
            }

            if ($quantity > 0) {
                $cost = max(0.0, (float) $unitCost);
                $allRooms = (float) Db::val('SELECT COALESCE(SUM(qty), 0) FROM inventory_stock WHERE item_id = ?', [$itemId]);
                $newAverage = $allRooms + $quantity > 0
                    ? (($allRooms * (float) $item['avg_cost']) + ($quantity * $cost)) / ($allRooms + $quantity)
                    : $cost;
                Db::exec('UPDATE inventory_items SET avg_cost = ? WHERE item_id = ?', [round($newAverage, 4), $itemId]);
            } else {
                if ($onHand + $quantity < -0.0005) {
                    $roomName = Db::val('SELECT name FROM storerooms WHERE storeroom_id = ?', [$storeroomId]);
                    throw new RuleViolation(
                        __(':value1: only :value2 :value3 in :value4.', ['value1' => $item['name'], 'value2' => self::quantity($onHand), 'value3' => $item['unit'], 'value4' => $roomName ?: 'this storeroom']),
                        field: $quantityField,
                    );
                }
                $cost = (float) $item['avg_cost'];
            }

            if ($quantity > 0) {
                $inserted = LaravelDB::table('inventory_stock')->insertOrIgnore([
                    'item_id' => $itemId,
                    'storeroom_id' => $storeroomId,
                    'qty' => $quantity,
                ]);
                if ($inserted === 0) {
                    Db::exec('UPDATE inventory_stock SET qty = qty + ? WHERE item_id = ? AND storeroom_id = ?', [$quantity, $itemId, $storeroomId]);
                }
            } else {
                Db::exec(
                    'UPDATE inventory_stock SET qty = CASE WHEN qty + ? < 0 THEN 0 ELSE qty + ? END WHERE item_id = ? AND storeroom_id = ?',
                    [$quantity, $quantity, $itemId, $storeroomId],
                );
            }

            $value = JournalPoster::round(abs($quantity) * $cost);
            Db::exec(
                'INSERT INTO stock_movements (movement_id, item_id, storeroom_id, type, qty, unit_cost, total_cost, department_id, ref_type, ref_id, ref_no, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    (string) Str::uuid(),
                    $itemId,
                    $storeroomId,
                    $reference['type'] ?? 'Adjustment',
                    $quantity,
                    round($cost, 4),
                    $value,
                    $reference['department_id'] ?? null,
                    $reference['ref_type'] ?? null,
                    $reference['ref_id'] ?? null,
                    $reference['ref_no'] ?? null,
                    isset($reference['note']) ? mb_substr((string) $reference['note'], 0, 255) : null,
                    Auth::id(),
                ],
            );

            return $value;
        });
    }

    /**
     * Post the expense and inventory sides of stock issued to a department.
     *
     * @param  list<array{0: string, 1: int|float}>  $issued
     */
    public function postIssue(string $source, string $sourceId, string $departmentId, string $description, array $issued, ?string $expenseAccount = null): ?string
    {
        $debits = [];
        $credits = [];
        foreach ($issued as [$category, $value]) {
            [$inventory, $expense] = self::accounts($category);
            $expense = $expenseAccount ?? $expense;
            $debits[$expense] = ($debits[$expense] ?? 0.0) + $value;
            $credits[$inventory] = ($credits[$inventory] ?? 0.0) + $value;
        }

        $lines = [];
        foreach ($debits as $account => $value) {
            $lines[] = JournalPoster::debit((string) $account, $value, $departmentId);
        }
        foreach ($credits as $account => $value) {
            $lines[] = JournalPoster::credit((string) $account, $value);
        }

        if (array_sum($debits) <= 0.004) {
            return null;
        }

        return $this->journals->post($source, $sourceId, date('Y-m-d'), $description, $lines, 'Posted', Auth::id());
    }

    /** @return list<array<string, mixed>> */
    public function lowStock(): array
    {
        return Db::all(
            'SELECT i.*, COALESCE(s.on_hand, 0) AS on_hand
               FROM inventory_items i
               LEFT JOIN (SELECT item_id, SUM(qty) AS on_hand FROM inventory_stock GROUP BY item_id) s ON s.item_id = i.item_id
              WHERE i.is_active = 1 AND i.reorder_level > 0 AND COALESCE(s.on_hand, 0) <= i.reorder_level
              ORDER BY i.name',
        );
    }
}
