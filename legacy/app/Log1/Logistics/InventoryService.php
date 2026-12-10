<?php

namespace Atiera\Log1\Logistics;

use RuntimeException;

/**
 * LOG1 Warehouse and inventory (weighted average cost): department requests for items (issue slips), issuing
 * them, the item list, and counts, write-offs, opening stock and transfers. Every stock change goes through
 * log_stock_move(); every change in value is posted to FIN.
 */
final class InventoryService
{
    public function find(string $id): ?array
    {
        return hr_one("SELECT r.*, d.name AS department_name, s.name AS storeroom, CONCAT(e.first_name, ' ', e.last_name) AS requester, e.user_id AS requester_user_id
                         FROM stock_requests r JOIN storerooms s ON s.storeroom_id = r.storeroom_id LEFT JOIN departments d ON d.department_id = r.department_id
                         LEFT JOIN employees e ON e.employee_id = r.employee_id WHERE r.request_id = ?", [$id]);
    }

    /**
     * A department asks a storeroom for items ($rows: item_id, qty; the same item twice is added up) and the
     * storekeepers are told; returns [request id, request number].
     */
    public function request(?string $departmentId, string $storeroomId, string $purpose, array $rows, array $me, ?string $helpdeskTicketId = null): array
    {
        $storeroom = hr_one('SELECT * FROM storerooms WHERE storeroom_id = ? AND is_active = 1', [$storeroomId]);
        $purpose = mb_substr($purpose, 0, 255);
        if (!$me['employee_id'] || !$departmentId) {
            throw new RuntimeException('Your account needs an employee record and department to request items.');
        }
        if (!$storeroom || $purpose === '') {
            throw new RuntimeException('Choose the storeroom and write what the items are for.');
        }
        $helpdeskTicket = $helpdeskTicketId
            ? hr_one('SELECT ticket_id, ticket_no, department_id, requester_user_id FROM helpdesk_tickets WHERE ticket_id = ?', [$helpdeskTicketId])
            : null;
        if ($helpdeskTicketId && (!$helpdeskTicket || $helpdeskTicket['department_id'] !== $departmentId)) {
            throw new RuntimeException('The related helpdesk ticket does not belong to this department.');
        }
        $lines = [];
        foreach (array_slice($rows, 0, 15) as $row) {
            $qty = erp_number($row['qty']);
            if ($row['item_id'] === '' || $qty <= 0) {
                continue;
            }
            if (!hr_val('SELECT 1 FROM inventory_items WHERE item_id = ? AND is_active = 1', [$row['item_id']])) {
                throw new RuntimeException('One of the items is no longer active.');
            }
            $lines[$row['item_id']] = ($lines[$row['item_id']] ?? 0) + $qty;
        }
        if (!$lines) {
            throw new RuntimeException('Add at least one item and quantity.');
        }
        $id = hr_uuid();
        $no = erp_tx(static function () use ($id, $departmentId, $me, $storeroom, $purpose, $lines, $helpdeskTicketId, $helpdeskTicket) {
            $no = erp_next_no('SR');
            hr_exec(
                'INSERT INTO stock_requests (request_id, request_no, department_id, employee_id, storeroom_id, purpose, helpdesk_ticket_id) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$id, $no, $departmentId, $me['employee_id'], $storeroom['storeroom_id'], $purpose, $helpdeskTicketId]
            );
            foreach ($lines as $itemId => $qty) {
                hr_exec('INSERT INTO stock_request_lines (line_id, request_id, item_id, qty_requested) VALUES (?, ?, ?, ?)', [hr_uuid(), $id, $itemId, $qty]);
            }
            if ($helpdeskTicket) {
                hr_exec(
                    "INSERT INTO helpdesk_history (history_id, ticket_id, actor_user_id, event_type, new_value, note) VALUES (?, ?, ?, 'stock_request', ?, ?)",
                    [hr_uuid(), $helpdeskTicketId, $me['user_id'], $no, 'Related stock request created.']
                );
                hr_audit('helpdesk.ticket.stock_request', ['ticket_no' => $helpdeskTicket['ticket_no'], 'stock_request' => $no]);
                if ($helpdeskTicket['requester_user_id'] !== $me['user_id']) {
                    hr_notify('employee', $helpdeskTicket['requester_user_id'], $departmentId, 'helpdesk', $helpdeskTicketId, 'Related stock request created', $no . ' was sent to the storeroom.');
                }
            }
            return $no;
        });
        hr_notify_permission('inventory.manage', null, 'stock_requests', $id, 'Items requested', $me['name'] . " requested items from " . $storeroom['name'] . " ($no): $purpose.");
        return [$id, $no];
    }

    /** A request that is still open (pending or partly issued). */
    public function open(string $id): array
    {
        $req = $this->find($id);
        if (!$req || !in_array($req['status'], ['Pending', 'Partially issued'], true)) {
            throw new RuntimeException('This request is closed.');
        }
        return $req;
    }

    /** The requester cancels a request nothing was issued on. */
    public function cancel(array $req, array $me): void
    {
        if ($req['employee_id'] !== $me['employee_id'] || $req['status'] !== 'Pending') {
            throw new RuntimeException('Only the requester can cancel a request that has not been issued.');
        }
        hr_exec("UPDATE stock_requests SET status = 'Cancelled' WHERE request_id = ?", [$req['request_id']]);
    }

    /** The storekeeper rejects a request, with a reason. */
    public function reject(array $req, string $note, array $me): void
    {
        $note = mb_substr($note, 0, 500);
        if ($note === '') {
            throw new RuntimeException('Write why the request is rejected.');
        }
        hr_exec("UPDATE stock_requests SET status = 'Rejected', reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE request_id = ?", [$me['user_id'], $note, $req['request_id']]);
        hr_audit('log1.stock_request.reject', ['request_no' => $req['request_no'], 'note' => $note]);
        if ($req['requester_user_id']) {
            hr_notify('employee', $req['requester_user_id'], null, 'stock_requests', $req['request_id'], $req['request_no'] . ' rejected', "Reason: $note");
        }
    }

    /**
     * Issues items on a request ($quantities keyed by request line), charging the department (FIN); $close ends
     * the request even if some is still requested. Returns the value issued.
     */
    public function issue(array $req, mixed $quantities, bool $close, array $me): float
    {
        $issued = erp_tx(static function () use ($req, $close, $me, $quantities) {
            $lines = hr_all('SELECT l.*, i.name, i.unit, i.category FROM stock_request_lines l JOIN inventory_items i ON i.item_id = l.item_id WHERE l.request_id = ?', [$req['request_id']]);
            $values = [];
            $batch = hr_uuid();
            foreach ($lines as $line) {
                $qty = erp_number((string) ($quantities[$line['line_id']] ?? ''));
                $left = (float) $line['qty_requested'] - (float) $line['qty_issued'];
                if ($qty > $left + 0.0005) {
                    throw new RuntimeException($line['name'] . ': only ' . log_qty($left) . ' ' . $line['unit'] . ' still requested.');
                }
                if ($qty <= 0) {
                    continue;
                }
                $value = log_stock_move(
                    $line['item_id'],
                    $req['storeroom_id'],
                    -$qty,
                    null,
                    ['type' => 'Issue', 'ref_type' => 'stock_requests', 'ref_id' => $req['request_id'], 'ref_no' => $req['request_no'], 'department_id' => $req['department_id'], 'note' => $req['purpose']]
                );
                hr_exec('UPDATE stock_request_lines SET qty_issued = qty_issued + ? WHERE line_id = ?', [$qty, $line['line_id']]);
                $values[] = [$line['category'], $value];
            }
            if (!$values) {
                throw new RuntimeException('Enter a quantity to issue for at least one item.');
            }
            log_post_issue('Stock issue', $batch, $req['department_id'], $req['request_no'] . ' issued to ' . $req['department_name'], $values);
            $open = (int) hr_val('SELECT COUNT(*) FROM stock_request_lines WHERE request_id = ? AND qty_issued + 0.0005 < qty_requested', [$req['request_id']]);
            hr_exec(
                'UPDATE stock_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE request_id = ?',
                [$open && !$close ? 'Partially issued' : 'Issued', $me['user_id'], $req['request_id']]
            );
            return array_sum(array_column($values, 1));
        });
        hr_audit('log1.stock_request.issue', ['request_no' => $req['request_no'], 'value' => $issued]);
        if ($req['requester_user_id']) {
            hr_notify('employee', $req['requester_user_id'], null, 'stock_requests', $req['request_id'], $req['request_no'] . ' issued', 'Your items are ready at ' . $req['storeroom'] . '.');
        }
        return $issued;
    }

    /** Adds ($id '' or unknown) or updates a stock item; a new item without a SKU gets the next ITM number. */
    public function saveItem(string $id, string $name, string $sku, string $category, string $unit, float $reorderLevel, string $isActive): void
    {
        $name = mb_substr($name, 0, 160);
        $sku = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $sku));
        if ($name === '') {
            throw new RuntimeException('Enter the item name.');
        }
        if (hr_val('SELECT 1 FROM inventory_items WHERE name = ? AND item_id <> ?', [$name, $id])) {
            throw new RuntimeException('An item with that name already exists.');
        }
        if ($sku !== '' && hr_val('SELECT 1 FROM inventory_items WHERE sku = ? AND item_id <> ?', [$sku, $id])) {
            throw new RuntimeException('That SKU is already used.');
        }
        $values = [$name, in_array($category, LOG_ITEM_CATEGORIES, true) ? $category : 'Other', mb_substr($unit, 0, 16) ?: 'pc',
            max(0, $reorderLevel), $isActive === '0' ? 0 : 1];
        if ($id !== '' && hr_val('SELECT 1 FROM inventory_items WHERE item_id = ?', [$id])) {
            hr_exec(
                'UPDATE inventory_items SET name = ?, category = ?, unit = ?, reorder_level = ?, is_active = ?' . ($sku !== '' ? ', sku = ?' : '') . ' WHERE item_id = ?',
                $sku !== '' ? [...$values, $sku, $id] : [...$values, $id]
            );
        } else {
            hr_exec('INSERT INTO inventory_items (name, category, unit, reorder_level, is_active, item_id, sku) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$values, hr_uuid(), $sku ?: erp_next_no('ITM')]);
        }
    }

    /**
     * A stock change in one storeroom, posted to FIN: 'count' (sets the quantity to $counted), 'writeoff' ($qty),
     * 'opening' ($qty at $unitCost) or 'transfer' ($qty to $toStoreroomId). Returns the message for the user.
     * $in: qty, unit_cost, to_storeroom_id (strings) and counted (number).
     */
    public function adjust(string $itemId, string $storeroomId, string $kind, string $reason, array $in, array $me): string
    {
        $item = hr_one('SELECT * FROM inventory_items WHERE item_id = ? AND is_active = 1', [$itemId]);
        $room = hr_one('SELECT * FROM storerooms WHERE storeroom_id = ? AND is_active = 1', [$storeroomId]);
        $reason = mb_substr($reason, 0, 255);
        if (!$item || !$room || !in_array($kind, ['count', 'opening', 'writeoff', 'transfer'], true)) {
            throw new RuntimeException('Choose the item, storeroom and type of change.');
        }
        if ($reason === '') {
            throw new RuntimeException('Write the reason (for example: month-end count, spoiled, opening balance).');
        }
        [$inventoryAccount] = log_item_accounts($item['category']);
        $onHand = (float) (hr_val('SELECT qty FROM inventory_stock WHERE item_id = ? AND storeroom_id = ?', [$item['item_id'], $room['storeroom_id']]) ?? 0);
        $message = erp_tx(static function () use ($kind, $item, $room, $reason, $inventoryAccount, $onHand, $me, $in) {
            $ref = ['type' => 'Adjustment', 'ref_type' => 'count', 'note' => $reason];
            $today = date('Y-m-d');
            $sourceId = hr_uuid();
            if ($kind === 'opening') {
                $qty = erp_number($in['qty']);
                $cost = erp_number($in['unit_cost']);
                if ($qty <= 0 || $cost <= 0) {
                    throw new RuntimeException('Enter the opening quantity and unit cost.');
                }
                $value = log_stock_move($item['item_id'], $room['storeroom_id'], $qty, $cost, ['type' => 'Receive', 'ref_type' => 'opening'] + $ref);
                fin_post('Opening stock', $sourceId, $today, 'Opening stock: ' . $item['name'], [fin_dr($inventoryAccount, $value), fin_cr('3000', $value, null, 'Opening balance')], 'Posted', $me['user_id']);
                return 'Opening stock of ' . log_qty($qty) . ' ' . $item['unit'] . ' added (' . hr_money($value) . ').';
            }
            if ($kind === 'transfer') {
                $to = hr_one('SELECT * FROM storerooms WHERE storeroom_id = ? AND is_active = 1', [$in['to_storeroom_id']]);
                $qty = erp_number($in['qty']);
                if (!$to || $to['storeroom_id'] === $room['storeroom_id'] || $qty <= 0) {
                    throw new RuntimeException('Choose a different storeroom to move to, and the quantity.');
                }
                log_stock_move($item['item_id'], $room['storeroom_id'], -$qty, null, ['type' => 'Transfer', 'note' => 'To ' . $to['name'] . ': ' . $reason]);
                log_stock_move($item['item_id'], $to['storeroom_id'], $qty, (float) $item['avg_cost'], ['type' => 'Transfer', 'note' => 'From ' . $room['name'] . ': ' . $reason]);
                return log_qty($qty) . ' ' . $item['unit'] . ' moved to ' . $to['name'] . '.';
            }
            $diff = $kind === 'count' ? round(max(0, $in['counted']) - $onHand, 3) : -erp_number($in['qty']);
            if (abs($diff) < 0.0005) {
                return $kind === 'count' ? 'The count matches the system. Nothing to change.' : throw new RuntimeException('Enter the quantity to write off.');
            }
            $value = log_stock_move($item['item_id'], $room['storeroom_id'], $diff, $diff > 0 ? (float) $item['avg_cost'] : null, $ref);
            $lines = $diff > 0
                ? [fin_dr($inventoryAccount, $value), fin_cr('5910', $value, $room['department_id'], $reason)]
                : [fin_dr('5910', $value, $room['department_id'], $reason), fin_cr($inventoryAccount, $value)];
            fin_post($kind === 'count' ? 'Stock count' : 'Stock write-off', $sourceId, $today, ($kind === 'count' ? 'Stock count: ' : 'Write-off: ') . $item['name'] . ' (' . $room['name'] . ')', $lines, 'Posted', $me['user_id']);
            return ($diff > 0 ? 'Added ' : 'Removed ') . log_qty(abs($diff)) . ' ' . $item['unit'] . ' (' . hr_money($value) . ').';
        });
        hr_audit('log1.stock.' . $kind, ['item' => $item['name'], 'storeroom' => $room['name'], 'reason' => $reason]);
        return $message;
    }

    /** Requests waiting to be issued (pending or partly issued). */
    public function openRequestCount(): int
    {
        return (int) hr_val("SELECT COUNT(*) FROM stock_requests WHERE status IN ('Pending', 'Partially issued')");
    }

    /** Active storerooms by name. */
    public function storerooms(): array
    {
        return hr_all('SELECT storeroom_id, name FROM storerooms WHERE is_active = 1 ORDER BY name');
    }
}
