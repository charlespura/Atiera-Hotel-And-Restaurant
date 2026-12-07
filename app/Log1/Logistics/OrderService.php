<?php

namespace Atiera\Log1\Logistics;

use RuntimeException;

/**
 * LOG1 Purchase orders: supplier quotations on an approved purchase request (three from the
 * three_quotes_from amount), the PO itself (Finance Manager approval from po_approval_from), cancelling
 * (the PR goes back to Ready to order with its budget committed again), and receiving deliveries into a
 * storeroom (stock and the FIN journal: Dr inventory or expense, Cr accounts payable not yet invoiced).
 */
final class OrderService
{
    public function find(?string $id): ?array
    {
        if (!$id) {
            return null;
        }
        return hr_one('SELECT po.*, s.name AS supplier, s.vat_registered, s.status AS supplier_status, d.name AS department_name, pr.pr_no
                         FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id
                         LEFT JOIN departments d ON d.department_id = po.department_id LEFT JOIN purchase_requests pr ON pr.pr_id = po.pr_id
                        WHERE po.po_id = ?', [$id]);
    }

    public function lines(string $id): array
    {
        return hr_all('SELECT l.*, i.sku, i.category FROM purchase_order_lines l LEFT JOIN inventory_items i ON i.item_id = l.item_id WHERE l.po_id = ? ORDER BY l.line_id', [$id]);
    }

    public function quotes(string $prId): array
    {
        return hr_all('SELECT q.*, s.name AS supplier, s.status AS supplier_status FROM supplier_quotes q JOIN suppliers s ON s.supplier_id = q.supplier_id WHERE q.pr_id = ? ORDER BY q.amount', [$prId]);
    }

    /** The purchase request, which must be approved and not yet ordered. */
    public function approvedRequest(string $prId): array
    {
        $pr = hr_one('SELECT * FROM purchase_requests WHERE pr_id = ?', [$prId]);
        if (!$pr || $pr['status'] !== 'Approved') {
            throw new RuntimeException('Only an approved purchase request can be ordered.');
        }
        return $pr;
    }

    /** Records (or updates) a supplier's quoted total for the request; returns the supplier's name. */
    public function saveQuote(array $pr, string $supplierId, string $amount, string $deliveryDays, string $notes, string $userId): string
    {
        $supplier = hr_one("SELECT * FROM suppliers WHERE supplier_id = ? AND status IN ('Accredited', 'Pending')", [$supplierId]);
        $amount = erp_number($amount);
        if (!$supplier || $amount <= 0) {
            throw new RuntimeException('Choose the supplier and enter the quoted total (before VAT).');
        }
        hr_exec(
            'INSERT INTO supplier_quotes (quote_id, pr_id, supplier_id, amount, delivery_days, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE amount = VALUES(amount), delivery_days = VALUES(delivery_days), notes = VALUES(notes)',
            [hr_uuid(), $pr['pr_id'], $supplier['supplier_id'], fin_round($amount), $deliveryDays !== '' ? max(0, (int) $deliveryDays) : null,
             mb_substr($notes, 0, 255) ?: null, $userId]
        );
        return $supplier['name'];
    }

    public function deleteQuote(array $pr, string $quoteId): void
    {
        hr_exec('DELETE FROM supplier_quotes WHERE quote_id = ? AND pr_id = ?', [$quoteId, $pr['pr_id']]);
    }

    /**
     * Turns the approved request into a purchase order to a quoted, accredited supplier, at the supplier's
     * unit prices ($prices and $quantities keyed by request line; a quantity left out keeps the requested one).
     * Returns [po id, po number, status, total with VAT, supplier name]; tells the approver or the storekeeper.
     */
    public function createOrder(array $pr, string $supplierId, string $notes, ?string $expected, mixed $prices, mixed $quantities, array $me, float $poLimit, float $quotesFrom): array
    {
        $quotes = $this->quotes($pr['pr_id']);
        $needed = (float) $pr['estimated_total'] >= $quotesFrom ? 3 : 1;
        $supplier = hr_one("SELECT * FROM suppliers WHERE supplier_id = ? AND status = 'Accredited'", [$supplierId]);
        $chosen = $supplier ? array_values(array_filter($quotes, static fn ($q) => $q['supplier_id'] === $supplier['supplier_id']))[0] ?? null : null;
        $notes = mb_substr($notes, 0, 500);
        if (count($quotes) < $needed) {
            throw new RuntimeException("Record at least $needed supplier quotation(s) first" . ($needed === 3 ? ' (needed from ' . hr_money($quotesFrom) . ').' : '.'));
        }
        if (!$supplier || !$chosen) {
            throw new RuntimeException('Choose an accredited supplier that sent a quotation.');
        }
        if ((float) $chosen['amount'] > (float) $quotes[0]['amount'] + 0.004 && mb_strlen($notes) < 10) {
            throw new RuntimeException($quotes[0]['supplier'] . ' quoted lower. Write why you chose ' . $supplier['name'] . ' (quality, delivery time…).');
        }
        if ($expected && $expected < date('Y-m-d')) {
            throw new RuntimeException('The expected delivery date is in the past.');
        }
        $lines = [];
        foreach (hr_all('SELECT * FROM purchase_request_lines WHERE pr_id = ? ORDER BY line_id', [$pr['pr_id']]) as $line) {
            $price = erp_number((string) ($prices[$line['line_id']] ?? ''));
            $qty = erp_number((string) ($quantities[$line['line_id']] ?? $line['qty']));
            if ($qty > 0 && $price <= 0) {
                throw new RuntimeException('Enter the supplier\'s unit price for ' . $line['description'] . '.');
            }
            if ($qty > 0) {
                $lines[] = [$line['item_id'], $line['description'], $line['unit'], $qty, round($price, 2), $line['account_code']];
            }
        }
        if (!$lines) {
            throw new RuntimeException('The purchase order needs at least one line.');
        }
        $net = fin_round(array_sum(array_map(static fn ($l) => $l[3] * $l[4], $lines)));
        $vat = fin_vat($net, (bool) $supplier['vat_registered']);
        $need = [];
        foreach ($lines as $l) {
            $need[$l[5]] = ($need[$l[5]] ?? 0) + $l[3] * $l[4];
        }
        $year = (int) date('Y');
        $check = fin_budget_check($year, $pr['department_id'], $need, ['purchase_requests', $pr['pr_id']]);
        $coveredByOverride = $pr['over_budget'] && $net <= (float) $pr['estimated_total'] + 0.004;
        if (!$check['ok'] && !$coveredByOverride) {
            throw new RuntimeException('The PO is more than the budget left: ' . fin_budget_summary($check) . '. Lower the quantities, or ask Finance to raise the budget.');
        }
        $status = $net >= $poLimit ? 'Pending approval' : 'Issued';
        $poId = hr_uuid();
        $poNo = erp_tx(static function () use ($poId, $pr, $supplier, $expected, $net, $vat, $status, $notes, $me, $lines) {
            $poNo = erp_next_no('PO');
            hr_exec(
                'INSERT INTO purchase_orders (po_id, po_no, pr_id, supplier_id, department_id, order_date, expected_date, net_total, vat_total, total, status, notes, created_by, approved_by, approved_at)
                     VALUES (?, ?, ?, ?, ?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$poId, $poNo, $pr['pr_id'], $supplier['supplier_id'], $pr['department_id'], $expected, $net, $vat, fin_round($net + $vat), $status, $notes ?: null, $me['user_id'],
                 $status === 'Issued' ? $me['user_id'] : null, $status === 'Issued' ? date('Y-m-d H:i:s') : null]
            );
            foreach ($lines as $l) {
                hr_exec('INSERT INTO purchase_order_lines (line_id, po_id, item_id, description, unit, qty, unit_price, account_code) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [hr_uuid(), $poId, ...$l]);
            }
            hr_exec("UPDATE purchase_requests SET status = 'Ordered' WHERE pr_id = ?", [$pr['pr_id']]);
            fin_budget_release('purchase_requests', $pr['pr_id']);
            log_po_commit($poId);
            return $poNo;
        });
        hr_audit('log1.po.create', ['po_no' => $poNo, 'pr_id' => $pr['pr_id'], 'supplier' => $supplier['name'], 'net' => $net, 'status' => $status]);
        if ($status === 'Pending approval') {
            hr_notify_permission(
                'purchase.po.approve',
                null,
                'purchase_orders',
                $poId,
                'Purchase order to approve',
                "$poNo to " . $supplier['name'] . ' for ' . hr_money($net + $vat) . ' needs your approval.'
            );
        } else {
            hr_notify_permission('inventory.manage', null, 'purchase_orders', $poId, 'Delivery expected', "$poNo from " . $supplier['name'] . ($expected ? ' is expected on ' . hr_date($expected) : ' was issued') . '.');
        }
        return [$poId, $poNo, $status, $net, $supplier['name']];
    }

    /** The Finance Manager approves (issues) or rejects (with a reason) a PO waiting for approval. */
    public function review(array $po, bool $approve, string $note, array $me): void
    {
        if ($po['status'] !== 'Pending approval') {
            throw new RuntimeException('This PO is not waiting for approval.');
        }
        if ($po['created_by'] === $me['user_id']) {
            throw new RuntimeException('You created this PO, so someone else must approve it.');
        }
        if (!$approve && $note === '') {
            throw new RuntimeException('Write why the PO is rejected.');
        }
        erp_tx(function () use ($po, $approve, $me, $note) {
            if ($approve) {
                hr_exec("UPDATE purchase_orders SET status = 'Issued', approved_by = ?, approved_at = NOW() WHERE po_id = ?", [$me['user_id'], $po['po_id']]);
            } else {
                hr_exec("UPDATE purchase_orders SET status = 'Cancelled', notes = CONCAT_WS(' · ', notes, ?) WHERE po_id = ?", ['Rejected: ' . $note, $po['po_id']]);
                fin_budget_release('purchase_orders', $po['po_id']);
                $this->returnRequest($po);
            }
        });
        hr_audit('log1.po.' . ($approve ? 'approve' : 'reject'), ['po_no' => $po['po_no'], 'note' => $note]);
        hr_notify(
            'employee',
            $po['created_by'],
            null,
            'purchase_orders',
            $po['po_id'],
            $po['po_no'] . ($approve ? ' approved' : ' rejected'),
            $approve ? 'Send it to ' . $po['supplier'] . '.' : "Reason: $note. The purchase request is back in Ready to order."
        );
        if ($approve) {
            hr_notify_permission('inventory.manage', null, 'purchase_orders', $po['po_id'], 'Delivery expected', $po['po_no'] . ' from ' . $po['supplier'] . ($po['expected_date'] ? ' is expected on ' . hr_date($po['expected_date']) : ' was issued') . '.');
        }
    }

    /** Cancels a PO with nothing received yet, with a reason. */
    public function cancel(array $po, string $note): void
    {
        if (!in_array($po['status'], ['Pending approval', 'Issued'], true) || (int) hr_val('SELECT COUNT(*) FROM receiving_reports WHERE po_id = ?', [$po['po_id']]) > 0) {
            throw new RuntimeException('Only a PO with nothing received yet can be cancelled.');
        }
        if ($note === '') {
            throw new RuntimeException('Write why the PO is cancelled.');
        }
        erp_tx(function () use ($po, $note) {
            hr_exec("UPDATE purchase_orders SET status = 'Cancelled', notes = CONCAT_WS(' · ', notes, ?) WHERE po_id = ?", ['Cancelled: ' . $note, $po['po_id']]);
            fin_budget_release('purchase_orders', $po['po_id']);
            $this->returnRequest($po);
        });
        hr_audit('log1.po.cancel', ['po_no' => $po['po_no'], 'note' => $note]);
    }

    /** Put a PR back to Approved (PO rejected or cancelled) and commit its budget again. */
    private function returnRequest(array $po): void
    {
        if (!$po['pr_id']) {
            return;
        }
        hr_exec("UPDATE purchase_requests SET status = 'Approved' WHERE pr_id = ? AND status = 'Ordered'", [$po['pr_id']]);
        $need = array_column(hr_all('SELECT account_code, SUM(qty * est_unit_cost) AS amount FROM purchase_request_lines WHERE pr_id = ? GROUP BY account_code', [$po['pr_id']]), 'amount', 'account_code');
        $pr = hr_one('SELECT department_id, budget_at FROM purchase_requests WHERE pr_id = ?', [$po['pr_id']]);
        fin_budget_record('purchase_requests', $po['pr_id'], 'Committed', (int) substr((string) ($pr['budget_at'] ?? date('Y-m-d')), 0, 4), $pr['department_id'], $need);
    }

    /**
     * Receives a delivery on an issued PO into a storeroom ($quantities keyed by PO line): a receiving report,
     * stock in, and the FIN journal; tells Payables. Returns [receiving report number, number of equipment lines].
     */
    public function receive(array $po, string $storeroomId, ?string $date, mixed $quantities, string $receiptNo, string $quality, string $notes, array $me): array
    {
        if (!in_array($po['status'], ['Issued', 'Partially received'], true)) {
            throw new RuntimeException('Only an issued PO can be received.');
        }
        $storeroom = hr_one('SELECT * FROM storerooms WHERE storeroom_id = ? AND is_active = 1', [$storeroomId]);
        $date = $date ?: date('Y-m-d');
        if (!$storeroom) {
            throw new RuntimeException('Choose the storeroom that received the delivery.');
        }
        if ($date > date('Y-m-d')) {
            throw new RuntimeException('The receiving date cannot be in the future.');
        }
        $receive = [];
        foreach ($this->lines($po['po_id']) as $line) {
            $qty = erp_number((string) ($quantities[$line['line_id']] ?? ''));
            $remaining = (float) $line['qty'] - (float) $line['qty_received'];
            if ($qty > $remaining + 0.0005) {
                throw new RuntimeException($line['description'] . ': only ' . log_qty($remaining) . ' ' . $line['unit'] . ' left to receive on this PO.');
            }
            if ($qty > 0) {
                $receive[] = [$line, $qty];
            }
        }
        if (!$receive) {
            throw new RuntimeException('Enter the quantity received for at least one line.');
        }
        $rrId = hr_uuid();
        $assetLines = 0;
        $rrNo = erp_tx(static function () use ($po, $storeroom, $date, $receive, $rrId, $me, $receiptNo, $quality, $notes, &$assetLines) {
            $rrNo = erp_next_no('RR');
            $onTime = !$po['expected_date'] || $date <= $po['expected_date'] ? 1 : 0;
            hr_exec(
                'INSERT INTO receiving_reports (rr_id, rr_no, po_id, storeroom_id, received_date, delivery_receipt_no, quality_rating, on_time, notes, received_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$rrId, $rrNo, $po['po_id'], $storeroom['storeroom_id'], $date, mb_substr($receiptNo, 0, 64) ?: null,
                 max(1, min(5, (int) $quality)), $onTime, mb_substr($notes, 0, 255) ?: null, $me['user_id']]
            );
            $debits = [];
            $total = 0.0;
            foreach ($receive as [$line, $qty]) {
                $value = fin_round($qty * (float) $line['unit_price']);
                $total += $value;
                hr_exec('INSERT INTO receiving_lines (line_id, rr_id, po_line_id, qty, unit_price) VALUES (?, ?, ?, ?, ?)', [hr_uuid(), $rrId, $line['line_id'], $qty, $line['unit_price']]);
                hr_exec('UPDATE purchase_order_lines SET qty_received = qty_received + ? WHERE line_id = ?', [$qty, $line['line_id']]);
                if ($line['item_id']) {
                    log_stock_move(
                        $line['item_id'],
                        $storeroom['storeroom_id'],
                        $qty,
                        (float) $line['unit_price'],
                        ['type' => 'Receive', 'ref_type' => 'receiving_reports', 'ref_id' => $rrId, 'ref_no' => $rrNo, 'department_id' => $po['department_id'], 'note' => $po['po_no']]
                    );
                    $account = log_item_accounts($line['category'])[0];
                    $department = null;
                } else {
                    $account = $line['account_code'];
                    $department = $po['department_id'];
                    if (in_array($account, ['1500', '1510'], true)) {
                        $assetLines++;
                    }
                }
                $key = $account . '|' . $department;
                $debits[$key] = ($debits[$key] ?? 0) + $value;
            }
            $lines = [];
            foreach ($debits as $key => $value) {
                [$account, $department] = explode('|', $key);
                $lines[] = fin_dr($account, $value, $department ?: null, $po['po_no']);
            }
            $lines[] = fin_cr('2010', $total, null, $po['supplier']);
            fin_post('Receiving', $rrId, $date, "$rrNo: received " . $po['po_no'] . ' from ' . $po['supplier'], $lines, 'Posted', $me['user_id']);
            hr_exec('UPDATE receiving_reports SET total_value = ? WHERE rr_id = ?', [fin_round($total), $rrId]);
            $open = (int) hr_val('SELECT COUNT(*) FROM purchase_order_lines WHERE po_id = ? AND qty_received + 0.0005 < qty', [$po['po_id']]);
            hr_exec('UPDATE purchase_orders SET status = ? WHERE po_id = ?', [$open ? 'Partially received' : 'Received', $po['po_id']]);
            return $rrNo;
        });
        hr_audit('log1.po.receive', ['po_no' => $po['po_no'], 'rr_no' => $rrNo, 'storeroom' => $storeroom['name']]);
        hr_notify_permission(
            'payables.manage',
            null,
            'receiving_reports',
            $rrId,
            'Delivery received: record the invoice',
            $po['po_no'] . ' from ' . $po['supplier'] . " was received ($rrNo). Record the supplier's invoice in FIN Payables."
        );
        return [$rrNo, $assetLines];
    }

    /** The PO a receiving report belongs to. */
    public function poOfReceivingReport(string $rrId): ?string
    {
        return hr_val('SELECT po_id FROM receiving_reports WHERE rr_id = ?', [$rrId]) ?: null;
    }

    /** An approved-or-not purchase request with its department, for the quotation page. */
    public function request(string $prId): ?array
    {
        return hr_one("SELECT pr.*, d.name AS department_name FROM purchase_requests pr LEFT JOIN departments d ON d.department_id = pr.department_id WHERE pr.pr_id = ?", [$prId]);
    }

    /** Number of purchase orders matching a condition on po (plus $deptOnly). */
    public function count(string $where, string $deptOnly = ''): int
    {
        return (int) hr_val("SELECT COUNT(*) FROM purchase_orders po WHERE $where$deptOnly");
    }

    public function readyCount(): int
    {
        return (int) hr_val("SELECT COUNT(*) FROM purchase_requests WHERE status = 'Approved'");
    }

    /** Purchase orders for a tab, newest first. */
    public function list(string $tab, string $deptOnly): array
    {
        return hr_all('SELECT po.*, s.name AS supplier, d.name AS department_name FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id
                         LEFT JOIN departments d ON d.department_id = po.department_id WHERE ' . match ($tab) {
            'approve' => "po.status = 'Pending approval'",
            'receive' => "po.status IN ('Issued', 'Partially received')",
            'all' => '1 = 1',
            default => "po.status IN ('Pending approval', 'Issued', 'Partially received')",
        } . $deptOnly . ' ORDER BY po.created_at DESC');
    }

    /** Approved purchase requests waiting for a PO, with their number of quotations. */
    public function ready(): array
    {
        return hr_all("SELECT pr.*, d.name AS department_name, (SELECT COUNT(*) FROM supplier_quotes q WHERE q.pr_id = pr.pr_id) AS quotes
                         FROM purchase_requests pr LEFT JOIN departments d ON d.department_id = pr.department_id WHERE pr.status = 'Approved' ORDER BY pr.needed_by IS NULL, pr.needed_by, pr.created_at");
    }
}
