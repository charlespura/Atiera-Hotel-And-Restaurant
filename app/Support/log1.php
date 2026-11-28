<?php
/**
 * LOG1 Logistics 1 helpers: stock movements (the ONE place stock changes, weighted average cost),
 * accounting for stock, supplier ratings, pickers, and the HR4 Logistics clearance check.
 * Money always goes through fin_post() in app/Support/fin.php.
 */
require_once __DIR__ . '/fin.php';

const LOG_ITEM_CATEGORIES = ['Food', 'Beverage', 'Guest amenities', 'Housekeeping supplies', 'Linen', 'Engineering parts', 'Office supplies', 'Other'];
const LOG_SUPPLIER_CATEGORIES = ['Food & beverage', 'Housekeeping & linen', 'Engineering & maintenance', 'Office & IT', 'Services', 'Other'];
const LOG_ASSET_CATEGORIES = ['Furniture & fixtures', 'Kitchen equipment', 'Room equipment', 'IT equipment', 'Vehicle', 'Uniform & tools', 'Other'];

/** [inventory account, expense account when issued] for an item category. */
function log_item_accounts(string $category): array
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

/** Quantity without trailing zeros: 12, 2.5, 0.125. */
function log_qty($qty): string
{
    return rtrim(rtrim(number_format((float) $qty, 3, '.', ','), '0'), '.');
}

/**
 * Change stock. $qty > 0 adds stock at $unitCost and updates the item's weighted average cost;
 * $qty < 0 takes stock out at the current average cost and refuses to go below zero.
 * $ref: type (Receive|Issue|Adjustment), ref_type, ref_id, ref_no, department_id, note.
 * Returns the value moved (always positive). Call inside erp_tx().
 */
function log_stock_move(string $itemId, string $storeroomId, float $qty, ?float $unitCost, array $ref): float
{
    $item = hr_one('SELECT * FROM inventory_items WHERE item_id = ? FOR UPDATE', [$itemId]);
    if (!$item) {
        throw new RuntimeException('Item not found.');
    }
    $onHand = (float) (hr_val('SELECT qty FROM inventory_stock WHERE item_id = ? AND storeroom_id = ? FOR UPDATE', [$itemId, $storeroomId]) ?? 0);
    $qty = round($qty, 3);
    if ($qty == 0.0) {
        return 0.0;
    }
    if ($qty > 0) {
        $cost = max(0.0, (float) $unitCost);
        $allRooms = (float) hr_val('SELECT COALESCE(SUM(qty), 0) FROM inventory_stock WHERE item_id = ?', [$itemId]);
        $newAverage = $allRooms + $qty > 0 ? (($allRooms * (float) $item['avg_cost']) + ($qty * $cost)) / ($allRooms + $qty) : $cost;
        hr_exec('UPDATE inventory_items SET avg_cost = ? WHERE item_id = ?', [round($newAverage, 4), $itemId]);
    } else {
        if ($onHand + $qty < -0.0005) {
            $room = hr_val('SELECT name FROM storerooms WHERE storeroom_id = ?', [$storeroomId]);
            throw new RuntimeException($item['name'] . ': only ' . log_qty($onHand) . ' ' . $item['unit'] . ' in ' . $room . '.');
        }
        $cost = (float) $item['avg_cost'];
    }
    if ($qty > 0) {
        hr_exec('INSERT INTO inventory_stock (item_id, storeroom_id, qty) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)',
            [$itemId, $storeroomId, $qty]);
    } else {
        // Taking stock out: the row exists (on hand >= quantity). An INSERT here would trip the
        // "qty >= 0" check on the negative insert value before the duplicate-key update runs.
        hr_exec('UPDATE inventory_stock SET qty = GREATEST(0, qty + ?) WHERE item_id = ? AND storeroom_id = ?', [$qty, $itemId, $storeroomId]);
    }
    $value = fin_round(abs($qty) * $cost);
    hr_exec('INSERT INTO stock_movements (movement_id, item_id, storeroom_id, type, qty, unit_cost, total_cost, department_id, ref_type, ref_id, ref_no, note, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [hr_uuid(), $itemId, $storeroomId, $ref['type'] ?? 'Adjustment', $qty, round($cost, 4), $value, $ref['department_id'] ?? null,
         $ref['ref_type'] ?? null, $ref['ref_id'] ?? null, $ref['ref_no'] ?? null, isset($ref['note']) ? mb_substr((string) $ref['note'], 0, 255) : null,
         $_SESSION['user_id'] ?? null]);
    return $value;
}

/**
 * Journal entry for stock taken out for a department: Dr the category's expense (or $expenseAccount,
 * e.g. 5300 repairs for parts used on a work order), Cr the category's inventory account.
 * $issued: [[category, value], ...].
 */
function log_post_issue(string $source, string $sourceId, string $departmentId, string $description, array $issued, ?string $expenseAccount = null): void
{
    $debits = [];
    $credits = [];
    foreach ($issued as [$category, $value]) {
        [$inventory, $expense] = log_item_accounts($category);
        $expense = $expenseAccount ?? $expense;
        $debits[$expense] = ($debits[$expense] ?? 0) + $value;
        $credits[$inventory] = ($credits[$inventory] ?? 0) + $value;
    }
    $lines = [];
    foreach ($debits as $account => $value) {
        $lines[] = fin_dr((string) $account, $value, $departmentId);
    }
    foreach ($credits as $account => $value) {
        $lines[] = fin_cr((string) $account, $value);
    }
    if (array_sum($debits) > 0.004) {
        fin_post($source, $sourceId, date('Y-m-d'), $description, $lines, 'Posted', $_SESSION['user_id'] ?? null);
    }
}

/** Total on hand across storerooms, per item id. */
function log_stock_totals(): array
{
    return array_column(hr_all('SELECT item_id, SUM(qty) AS qty FROM inventory_stock GROUP BY item_id'), 'qty', 'item_id');
}

/** Active items at or below their reorder level. */
function log_low_stock(): array
{
    return hr_all('SELECT i.*, COALESCE(SUM(s.qty), 0) AS on_hand FROM inventory_items i LEFT JOIN inventory_stock s ON s.item_id = i.item_id
                    WHERE i.is_active = 1 AND i.reorder_level > 0 GROUP BY i.item_id HAVING on_hand <= i.reorder_level ORDER BY i.name');
}

function log_item_options($selected = null, bool $blank = true, string $blankLabel = 'Select item…'): string
{
    $map = [];
    foreach (hr_all('SELECT item_id, sku, name, unit FROM inventory_items WHERE is_active = 1 ORDER BY name') as $item) {
        $map[$item['item_id']] = $item['name'] . ' (' . $item['unit'] . ') · ' . $item['sku'];
    }
    return hr_options_map($map, $selected, $blank, $blankLabel);
}

function log_storeroom_options($selected = null, bool $blank = false): string
{
    return hr_options_map(array_column(hr_all('SELECT storeroom_id, name FROM storerooms WHERE is_active = 1 ORDER BY name'), 'name', 'storeroom_id'), $selected, $blank, 'Select storeroom…');
}

/** Suppliers for a picker; purchase orders may only use accredited ones. */
function log_supplier_options($selected = null, bool $accreditedOnly = true, bool $blank = true): string
{
    $rows = hr_all('SELECT supplier_id, name, category FROM suppliers WHERE ' . ($accreditedOnly ? "status = 'Accredited'" : "status <> 'Blacklisted'") . ' ORDER BY name');
    $map = [];
    foreach ($rows as $row) {
        $map[$row['supplier_id']] = $row['name'] . ' · ' . $row['category'];
    }
    return hr_options_map($map, $selected, $blank, 'Select supplier…');
}

/** Supplier performance from receiving reports: deliveries, on-time %, average quality (1–5). */
function log_supplier_ratings(): array
{
    $rows = hr_all('SELECT po.supplier_id, COUNT(*) AS deliveries, AVG(rr.on_time) * 100 AS on_time, AVG(rr.quality_rating) AS quality
                      FROM receiving_reports rr JOIN purchase_orders po ON po.po_id = rr.po_id GROUP BY po.supplier_id');
    return array_column($rows, null, 'supplier_id');
}

/** Assets still issued to an employee (they must be returned before the Logistics clearance). */
function log_employee_open_assets(string $employeeId): array
{
    return hr_all("SELECT asset_tag, name FROM assets WHERE employee_id = ? AND status <> 'Disposed' ORDER BY asset_tag", [$employeeId]);
}

/** Department name lookup for list pages. */
function log_department_names(): array
{
    return array_column(hr_all('SELECT department_id, name FROM departments'), 'name', 'department_id');
}

/** Attachments of one document, for the documents panel. */
function log_attachments(string $refType, string $refId): array
{
    return hr_all('SELECT * FROM log_attachments WHERE ref_type = ? AND ref_id = ? ORDER BY created_at', [$refType, $refId]);
}

/**
 * Keep a PO's budget commitment equal to what is ordered but not yet billed, per account.
 * Billed deliveries become Actual spending in FIN (payables.php). Closed/cancelled POs commit nothing.
 */
function log_po_commit(string $poId): void
{
    $po = hr_one('SELECT po_id, department_id, order_date, status FROM purchase_orders WHERE po_id = ?', [$poId]);
    if (!$po) {
        return;
    }
    if (in_array($po['status'], ['Closed', 'Cancelled'], true)) {
        fin_budget_release('purchase_orders', $poId);
        return;
    }
    $ordered = array_column(hr_all('SELECT account_code, SUM(qty * unit_price) AS amount FROM purchase_order_lines WHERE po_id = ? GROUP BY account_code', [$poId]), 'amount', 'account_code');
    $billed = array_column(hr_all('SELECT pol.account_code, SUM(rl.qty * rl.unit_price) AS amount FROM receiving_lines rl
                                     JOIN receiving_reports rr ON rr.rr_id = rl.rr_id JOIN purchase_order_lines pol ON pol.line_id = rl.po_line_id
                                    WHERE rr.po_id = ? AND rr.bill_id IS NOT NULL GROUP BY pol.account_code', [$poId]), 'amount', 'account_code');
    $open = [];
    foreach ($ordered as $account => $amount) {
        $open[$account] = max(0, (float) $amount - (float) ($billed[$account] ?? 0));
    }
    fin_budget_record('purchase_orders', $poId, 'Committed', (int) substr($po['order_date'], 0, 4), $po['department_id'], $open);
}
