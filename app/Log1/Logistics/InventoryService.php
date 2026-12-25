<?php

namespace App\Log1\Logistics;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Fin\Financials\JournalPoster;
use App\Fin\Financials\PayablesService;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;

/**
 * LOG1 Warehouse and inventory (weighted average cost): department requests for items (issue slips), issuing
 * them, the item list, and counts, write-offs, opening stock and transfers. Every stock change goes through
 * StockLedger::move(); every change in value is posted to FIN:
 *   issue        Dr department expense (by item category)   Cr inventory
 *   count/spoil  Dr/Cr 5910 Inventory losses and adjustments  Cr/Dr inventory
 *   opening      Dr inventory                               Cr 3000 Owner's capital
 */
final class InventoryService
{
    public const CATEGORIES = ['Food', 'Beverage', 'Guest amenities', 'Housekeeping supplies', 'Linen', 'Engineering parts', 'Office supplies', 'Other'];

    public function __construct(
        private StockLedger $stock,
        private JournalPoster $journal,
        private BudgetGuard $budgets,
        private AuditTrail $audit,
        private Notifier $notifier,
    ) {}

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return Db::one("SELECT r.*, d.name AS department_name, s.name AS storeroom, CONCAT(e.first_name, ' ', e.last_name) AS requester, e.user_id AS requester_user_id
                          FROM stock_requests r JOIN storerooms s ON s.storeroom_id = r.storeroom_id LEFT JOIN departments d ON d.department_id = r.department_id
                          LEFT JOIN employees e ON e.employee_id = r.employee_id WHERE r.request_id = ?", [$id]);
    }

    /**
     * A department asks a storeroom for items ($rows: item_id, qty; the same item twice is added up) and the
     * storekeepers are told; $ticket is a helpdesk ticket the user may see. Returns [request id, request number].
     *
     * @param list<mixed> $rows
     * @param array<string, string|null> $me
     * @param array<string, mixed>|null $ticket
     * @return array{string, mixed}
     */
    public function request(?string $departmentId, string $storeroomId, string $purpose, array $rows, array $me, ?array $ticket = null): array
    {
        $storeroom = Db::one('SELECT * FROM storerooms WHERE storeroom_id = ? AND is_active = 1', [$storeroomId]);
        $purpose = mb_substr($purpose, 0, 255);
        if (! $me['employee_id'] || ! $departmentId) {
            throw new RuleViolation(__('Your account needs an employee record and department to request items.'));
        }
        if (! $storeroom || $purpose === '') {
            throw new RuleViolation(__('Choose the storeroom and write what the items are for.'));
        }
        if ($ticket && $ticket['department_id'] !== $departmentId) {
            throw new RuleViolation(__('The related helpdesk ticket does not belong to this department.'));
        }
        $lines = [];
        foreach (array_slice($rows, 0, 15) as $row) {
            $row = array_replace(['item_id' => '', 'qty' => ''], is_array($row) ? $row : []);
            $itemId = trim((string) $row['item_id']);
            $qty = PayablesService::number(trim((string) $row['qty']));
            if ($itemId === '' || $qty <= 0) {
                continue;
            }
            if (! Db::val('SELECT 1 FROM inventory_items WHERE item_id = ? AND is_active = 1', [$itemId])) {
                throw new RuleViolation(__('One of the items is no longer active.'));
            }
            $lines[$itemId] = ($lines[$itemId] ?? 0) + $qty;
        }
        if (! $lines) {
            throw new RuleViolation(__('Add at least one item and quantity.'), field: 'lines');
        }
        $id = (string) Str::uuid();
        $no = Db::tx(function () use ($id, $departmentId, $me, $storeroom, $purpose, $lines, $ticket): string {
            $no = $this->budgets->nextNumber('SR');
            Db::exec(
                'INSERT INTO stock_requests (request_id, request_no, department_id, employee_id, storeroom_id, purpose, helpdesk_ticket_id) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$id, $no, $departmentId, $me['employee_id'], $storeroom['storeroom_id'], $purpose, $ticket['ticket_id'] ?? null],
            );
            foreach ($lines as $itemId => $qty) {
                Db::exec('INSERT INTO stock_request_lines (line_id, request_id, item_id, qty_requested) VALUES (?, ?, ?, ?)', [(string) Str::uuid(), $id, $itemId, $qty]);
            }
            if ($ticket) {
                Db::exec("INSERT INTO helpdesk_history (history_id, ticket_id, actor_user_id, event_type, new_value, note) VALUES (?, ?, ?, 'stock_request', ?, ?)",
                    [(string) Str::uuid(), $ticket['ticket_id'], $me['user_id'], $no, 'Related stock request created.']);
                $this->audit->log('helpdesk.ticket.stock_request', ['ticket_no' => $ticket['ticket_no'], 'stock_request' => $no]);
                if ($ticket['requester_user_id'] !== $me['user_id']) {
                    $this->notifier->user('employee', $ticket['requester_user_id'], $departmentId, 'helpdesk', $ticket['ticket_id'], 'Related stock request created', $no.' was sent to the storeroom.');
                }
            }

            return $no;
        });
        $this->notifier->permission('inventory.manage', null, 'stock_requests', $id, 'Items requested', $me['name'].' requested items from '.$storeroom['name']." ($no): $purpose.");

        return [$id, $no];
    }

    /**
     * A request that is still open (pending or partly issued).
     *
     * @return array<string, mixed>
     */
    public function open(string $id): array
    {
        $req = $this->find($id);
        if (! $req || ! in_array($req['status'], ['Pending', 'Partially issued'], true)) {
            throw new RuleViolation(__('This request is closed.'));
        }

        return $req;
    }

    /**
     * The requester cancels a request nothing was issued on.
     *
     * @param array<string, string|null> $me
     * @param array<string, mixed> $req
     */
    public function cancel(array $req, array $me): void
    {
        if ($req['employee_id'] !== $me['employee_id'] || $req['status'] !== 'Pending') {
            throw new RuleViolation(__('Only the requester can cancel a request that has not been issued.'));
        }
        Db::exec("UPDATE stock_requests SET status = 'Cancelled' WHERE request_id = ?", [$req['request_id']]);
    }

    /**
     * The storekeeper rejects a request, with a reason.
     *
     * @param array<string, string|null> $me
     * @param array<string, mixed> $req
     */
    public function reject(array $req, string $note, array $me): void
    {
        $note = mb_substr($note, 0, 500);
        if ($note === '') {
            throw new RuleViolation(__('Write why the request is rejected.'));
        }
        Db::exec("UPDATE stock_requests SET status = 'Rejected', reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE request_id = ?", [$me['user_id'], $note, $req['request_id']]);
        $this->audit->log('log1.stock_request.reject', ['request_no' => $req['request_no'], 'note' => $note]);
        if ($req['requester_user_id']) {
            $this->notifier->user('employee', $req['requester_user_id'], null, 'stock_requests', $req['request_id'], $req['request_no'].' rejected', "Reason: $note");
        }
    }

    /**
     * Issues items on a request ($quantities keyed by request line), charging the department (FIN); $close ends
     * the request even if some is still requested. Returns the value issued.
     *
     * @param array<string, string|null> $me
     * @param array<string, mixed> $req
     */
    public function issue(array $req, mixed $quantities, bool $close, array $me): float
    {
        $quantities = is_array($quantities) ? $quantities : [];
        $issued = Db::tx(function () use ($req, $close, $me, $quantities): float {
            $lines = Db::all('SELECT l.*, i.name, i.unit, i.category FROM stock_request_lines l JOIN inventory_items i ON i.item_id = l.item_id WHERE l.request_id = ?', [$req['request_id']]);
            $values = [];
            $batch = (string) Str::uuid();
            foreach ($lines as $line) {
                $qty = PayablesService::number(is_scalar($quantities[$line['line_id']] ?? null) ? trim((string) $quantities[$line['line_id']]) : '');
                $left = (float) $line['qty_requested'] - (float) $line['qty_issued'];
                if ($qty > $left + 0.0005) {
                    throw new RuleViolation(__(':value1: only :value2 :value3 still requested.', ['value1' => $line['name'], 'value2' => StockLedger::quantity($left), 'value3' => $line['unit']]), field: 'issue.'.$line['line_id']);
                }
                if ($qty <= 0) {
                    continue;
                }
                $value = $this->stock->move($line['item_id'], $req['storeroom_id'], -$qty, null,
                    ['type' => 'Issue', 'ref_type' => 'stock_requests', 'ref_id' => $req['request_id'], 'ref_no' => $req['request_no'], 'department_id' => $req['department_id'], 'note' => $req['purpose']], quantityField: 'issue.'.$line['line_id']);
                Db::exec('UPDATE stock_request_lines SET qty_issued = qty_issued + ? WHERE line_id = ?', [$qty, $line['line_id']]);
                $values[] = [$line['category'], $value];
            }
            if (! $values) {
                throw new RuleViolation(__('Enter a quantity to issue for at least one item.'), field: 'issue');
            }
            $this->stock->postIssue('Stock issue', $batch, $req['department_id'], $req['request_no'].' issued to '.$req['department_name'], $values);
            $open = (int) Db::val('SELECT COUNT(*) FROM stock_request_lines WHERE request_id = ? AND qty_issued + 0.0005 < qty_requested', [$req['request_id']]);
            Db::exec('UPDATE stock_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE request_id = ?',
                [$open && ! $close ? 'Partially issued' : 'Issued', $me['user_id'], $req['request_id']]);

            return (float) array_sum(array_column($values, 1));
        });
        $this->audit->log('log1.stock_request.issue', ['request_no' => $req['request_no'], 'value' => $issued]);
        if ($req['requester_user_id']) {
            $this->notifier->user('employee', $req['requester_user_id'], null, 'stock_requests', $req['request_id'], $req['request_no'].' issued', 'Your items are ready at '.$req['storeroom'].'.');
        }

        return $issued;
    }

    /** Adds ($id '' or unknown) or updates a stock item; a new item without a SKU gets the next ITM number. */
    public function saveItem(string $id, string $name, string $sku, string $category, string $unit, float $reorderLevel, string $isActive): void
    {
        $name = mb_substr($name, 0, 160);
        $sku = strtoupper((string) preg_replace('/[^A-Za-z0-9-]/', '', $sku));
        if ($name === '') {
            throw new RuleViolation(__('Enter the item name.'));
        }
        if (Db::val('SELECT 1 FROM inventory_items WHERE name = ? AND item_id <> ?', [$name, $id])) {
            throw new RuleViolation(__('An item with that name already exists.'), field: 'name');
        }
        if ($sku !== '' && Db::val('SELECT 1 FROM inventory_items WHERE sku = ? AND item_id <> ?', [$sku, $id])) {
            throw new RuleViolation(__('That SKU is already used.'), field: 'sku');
        }
        $values = [$name, in_array($category, self::CATEGORIES, true) ? $category : 'Other', mb_substr($unit, 0, 16) ?: 'pc',
            max(0, $reorderLevel), $isActive === '0' ? 0 : 1];
        if ($id !== '' && Db::val('SELECT 1 FROM inventory_items WHERE item_id = ?', [$id])) {
            Db::exec(
                'UPDATE inventory_items SET name = ?, category = ?, unit = ?, reorder_level = ?, is_active = ?'.($sku !== '' ? ', sku = ?' : '').' WHERE item_id = ?',
                $sku !== '' ? [...$values, $sku, $id] : [...$values, $id],
            );
        } else {
            Db::exec('INSERT INTO inventory_items (name, category, unit, reorder_level, is_active, item_id, sku) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [...$values, (string) Str::uuid(), $sku ?: $this->budgets->nextNumber('ITM')]);
        }
    }

    /**
     * A stock change in one storeroom, posted to FIN: 'count' (sets the quantity to $in counted), 'writeoff' (qty),
     * 'opening' (qty at unit_cost) or 'transfer' (qty to to_storeroom_id). Returns the message for the user.
     *
     * @param array<string, string|null> $me
     * @param array<mixed> $in
     */
    public function adjust(string $itemId, string $storeroomId, string $kind, string $reason, array $in, array $me): string
    {
        $in = array_map(static fn ($v): string => is_scalar($v) ? trim((string) $v) : '', array_replace(['qty' => '', 'unit_cost' => '', 'to_storeroom_id' => '', 'counted' => ''], $in));
        $item = Db::one('SELECT * FROM inventory_items WHERE item_id = ? AND is_active = 1', [$itemId]);
        $room = Db::one('SELECT * FROM storerooms WHERE storeroom_id = ? AND is_active = 1', [$storeroomId]);
        $reason = mb_substr($reason, 0, 255);
        if (! $item || ! $room || ! in_array($kind, ['count', 'opening', 'writeoff', 'transfer'], true)) {
            throw new RuleViolation(__('Choose the item, storeroom and type of change.'));
        }
        if ($reason === '') {
            throw new RuleViolation(__('Write the reason (for example: month-end count, spoiled, opening balance).'));
        }
        [$inventoryAccount] = StockLedger::accounts($item['category']);
        $onHand = (float) (Db::val('SELECT qty FROM inventory_stock WHERE item_id = ? AND storeroom_id = ?', [$item['item_id'], $room['storeroom_id']]) ?? 0);
        $message = Db::tx(function () use ($kind, $item, $room, $reason, $inventoryAccount, $onHand, $me, $in): string {
            $ref = ['type' => 'Adjustment', 'ref_type' => 'count', 'note' => $reason];
            $today = date('Y-m-d');
            $sourceId = (string) Str::uuid();
            if ($kind === 'opening') {
                $qty = PayablesService::number($in['qty']);
                $cost = PayablesService::number($in['unit_cost']);
                if ($qty <= 0 || $cost <= 0) {
                    throw new RuleViolation(__('Enter the opening quantity and unit cost.'));
                }
                $value = $this->stock->move($item['item_id'], $room['storeroom_id'], $qty, $cost, ['type' => 'Receive', 'ref_type' => 'opening'] + $ref);
                $this->journal->post('Opening stock', $sourceId, $today, 'Opening stock: '.$item['name'],
                    [JournalPoster::debit($inventoryAccount, $value), JournalPoster::credit('3000', $value, null, 'Opening balance')], 'Posted', $me['user_id']);

                return 'Opening stock of '.StockLedger::quantity($qty).' '.$item['unit'].' added ('.Format::money($value).').';
            }
            if ($kind === 'transfer') {
                $to = Db::one('SELECT * FROM storerooms WHERE storeroom_id = ? AND is_active = 1', [$in['to_storeroom_id']]);
                $qty = PayablesService::number($in['qty']);
                if (! $to || $to['storeroom_id'] === $room['storeroom_id'] || $qty <= 0) {
                    throw new RuleViolation(__('Choose a different storeroom to move to, and the quantity.'));
                }
                $this->stock->move($item['item_id'], $room['storeroom_id'], -$qty, null, ['type' => 'Transfer', 'note' => 'To '.$to['name'].': '.$reason], quantityField: 'qty');
                $this->stock->move($item['item_id'], $to['storeroom_id'], $qty, (float) $item['avg_cost'], ['type' => 'Transfer', 'note' => 'From '.$room['name'].': '.$reason]);

                return StockLedger::quantity($qty).' '.$item['unit'].' moved to '.$to['name'].'.';
            }
            $counted = is_numeric($in['counted']) ? (float) $in['counted'] : 0.0;
            $diff = $kind === 'count' ? round(max(0, $counted) - $onHand, 3) : -PayablesService::number($in['qty']);
            if (abs($diff) < 0.0005) {
                return $kind === 'count' ? 'The count matches the system. Nothing to change.' : throw new RuleViolation(__('Enter the quantity to write off.'));
            }
            $value = $this->stock->move($item['item_id'], $room['storeroom_id'], $diff, $diff > 0 ? (float) $item['avg_cost'] : null, $ref, quantityField: $kind === 'count' ? 'counted' : 'qty');
            $lines = $diff > 0
                ? [JournalPoster::debit($inventoryAccount, $value), JournalPoster::credit('5910', $value, $room['department_id'], $reason)]
                : [JournalPoster::debit('5910', $value, $room['department_id'], $reason), JournalPoster::credit($inventoryAccount, $value)];
            $this->journal->post($kind === 'count' ? 'Stock count' : 'Stock write-off', $sourceId, $today,
                ($kind === 'count' ? 'Stock count: ' : 'Write-off: ').$item['name'].' ('.$room['name'].')', $lines, 'Posted', $me['user_id']);

            return ($diff > 0 ? 'Added ' : 'Removed ').StockLedger::quantity(abs($diff)).' '.$item['unit'].' ('.Format::money($value).').';
        });
        $this->audit->log('log1.stock.'.$kind, ['item' => $item['name'], 'storeroom' => $room['name'], 'reason' => $reason]);

        return $message;
    }

    /** Requests waiting to be issued (pending or partly issued). */
    public function openRequestCount(): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM stock_requests WHERE status IN ('Pending', 'Partially issued')");
    }

    /**
     * Active storerooms by name.
     *
     * @return list<array<string, mixed>>
     */
    public function storerooms(): array
    {
        return Db::all('SELECT storeroom_id, name FROM storerooms WHERE is_active = 1 ORDER BY name');
    }
}
