<?php
/**
 * LOG1 Purchase orders: quotations (canvass), PO creation and approval, and receiving deliveries.
 *   purchase.order:       record quotations for approved PRs, create and cancel POs. At least one quotation;
 *                         three from the "three_quotes_from" amount. Choosing a supplier that is not the
 *                         cheapest needs a written reason. Only accredited suppliers.
 *   purchase.po.approve:  POs at or above "po_approval_from" wait for the Finance Manager.
 *   inventory.manage:     receive deliveries (receiving report). Stock items go into the storeroom at the PO
 *                         price; FIN gets Dr inventory/expense, Cr 2010 Goods received not invoiced.
 * Supplier invoices for received deliveries are recorded in FIN Payables (3-way match: PO, receipt, invoice).
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/log1.php';
hr_require_any('purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage');

$me = hr_me();
// Purchasing, receiving and Finance see every PO; a department head (documents at department scope) only theirs.
$seesAll = hr_can_any('purchase.order', 'purchase.po.approve', 'inventory.manage', 'payables.manage') || hr_scope('logistics.documents.view') === 'all';
$deptOnly = $seesAll ? '' : ' AND po.department_id = ' . "'" . hr_db()->real_escape_string((string) ($me['department_id'] ?? '')) . "'";
$poLimit = erp_amount_setting('po_approval_from', 50000);
$quotesFrom = erp_amount_setting('three_quotes_from', 50000);

function po_load(?string $id): ?array
{
    if (!$id) {
        return null;
    }
    return hr_one('SELECT po.*, s.name AS supplier, s.vat_registered, s.status AS supplier_status, d.name AS department_name, pr.pr_no
                     FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id
                     LEFT JOIN departments d ON d.department_id = po.department_id LEFT JOIN purchase_requests pr ON pr.pr_id = po.pr_id
                    WHERE po.po_id = ?', [$id]);
}

function po_lines(string $id): array
{
    return hr_all('SELECT l.*, i.sku, i.category FROM purchase_order_lines l LEFT JOIN inventory_items i ON i.item_id = l.item_id WHERE l.po_id = ? ORDER BY l.line_id', [$id]);
}

function po_quotes(string $prId): array
{
    return hr_all('SELECT q.*, s.name AS supplier, s.status AS supplier_status FROM supplier_quotes q JOIN suppliers s ON s.supplier_id = q.supplier_id WHERE q.pr_id = ? ORDER BY q.amount', [$prId]);
}

/** Put a PR back to Approved (PO rejected or cancelled) and commit its budget again. */
function po_return_pr(array $po): void
{
    if (!$po['pr_id']) {
        return;
    }
    hr_exec("UPDATE purchase_requests SET status = 'Approved' WHERE pr_id = ? AND status = 'Ordered'", [$po['pr_id']]);
    $need = array_column(hr_all('SELECT account_code, SUM(qty * est_unit_cost) AS amount FROM purchase_request_lines WHERE pr_id = ? GROUP BY account_code', [$po['pr_id']]), 'amount', 'account_code');
    $pr = hr_one('SELECT department_id, budget_at FROM purchase_requests WHERE pr_id = ?', [$po['pr_id']]);
    fin_budget_record('purchase_requests', $po['pr_id'], 'Committed', (int) substr((string) ($pr['budget_at'] ?? date('Y-m-d')), 0, 4), $pr['department_id'], $need);
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = [];
    try {
        // ---------------- Quotations and PO creation from an approved PR ----------------
        if (in_array($action, ['quote_save', 'quote_delete', 'create_po'], true)) {
            hr_require('purchase.order');
            $pr = hr_one('SELECT * FROM purchase_requests WHERE pr_id = ?', [hr_in('pr_id')]);
            $back = ['pr' => hr_in('pr_id')];
            if (!$pr || $pr['status'] !== 'Approved') {
                throw new RuntimeException('Only an approved purchase request can be ordered.');
            }
            if ($action === 'quote_save') {
                $supplier = hr_one("SELECT * FROM suppliers WHERE supplier_id = ? AND status IN ('Accredited', 'Pending')", [hr_in('supplier_id')]);
                $amount = erp_number(hr_in('amount'));
                if (!$supplier || $amount <= 0) {
                    throw new RuntimeException('Choose the supplier and enter the quoted total (before VAT).');
                }
                hr_exec(
                    'INSERT INTO supplier_quotes (quote_id, pr_id, supplier_id, amount, delivery_days, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE amount = VALUES(amount), delivery_days = VALUES(delivery_days), notes = VALUES(notes)',
                    [hr_uuid(), $pr['pr_id'], $supplier['supplier_id'], fin_round($amount), hr_in('delivery_days') !== '' ? max(0, (int) hr_in('delivery_days')) : null,
                     mb_substr(hr_in('notes'), 0, 255) ?: null, $me['user_id']]
                );
                hr_flash('success', 'Quotation from ' . $supplier['name'] . ' saved.');
            }
            if ($action === 'quote_delete') {
                hr_exec('DELETE FROM supplier_quotes WHERE quote_id = ? AND pr_id = ?', [hr_in('quote_id'), $pr['pr_id']]);
                hr_flash('info', 'Quotation removed.');
            }
            if ($action === 'create_po') {
                $quotes = po_quotes($pr['pr_id']);
                $needed = (float) $pr['estimated_total'] >= $quotesFrom ? 3 : 1;
                $supplier = hr_one("SELECT * FROM suppliers WHERE supplier_id = ? AND status = 'Accredited'", [hr_in('supplier_id')]);
                $chosen = $supplier ? array_values(array_filter($quotes, static fn ($q) => $q['supplier_id'] === $supplier['supplier_id']))[0] ?? null : null;
                $notes = mb_substr(hr_in('notes'), 0, 500);
                if (count($quotes) < $needed) {
                    throw new RuntimeException("Record at least $needed supplier quotation(s) first" . ($needed === 3 ? ' (needed from ' . hr_money($quotesFrom) . ').' : '.'));
                }
                if (!$supplier || !$chosen) {
                    throw new RuntimeException('Choose an accredited supplier that sent a quotation.');
                }
                if ((float) $chosen['amount'] > (float) $quotes[0]['amount'] + 0.004 && mb_strlen($notes) < 10) {
                    throw new RuntimeException($quotes[0]['supplier'] . ' quoted lower. Write why you chose ' . $supplier['name'] . ' (quality, delivery time…).');
                }
                $expected = hr_date_in('expected_date');
                if ($expected && $expected < date('Y-m-d')) {
                    throw new RuntimeException('The expected delivery date is in the past.');
                }
                $lines = [];
                foreach (hr_all('SELECT * FROM purchase_request_lines WHERE pr_id = ? ORDER BY line_id', [$pr['pr_id']]) as $line) {
                    $price = erp_number((string) ($_POST['price'][$line['line_id']] ?? ''));
                    $qty = erp_number((string) ($_POST['qty'][$line['line_id']] ?? $line['qty']));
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
                    hr_flash('success', "$poNo created. It is " . hr_money($net) . ' before VAT, so the Finance Manager approves it before it is sent.');
                } else {
                    hr_notify_permission('inventory.manage', null, 'purchase_orders', $poId, 'Delivery expected', "$poNo from " . $supplier['name'] . ($expected ? ' is expected on ' . hr_date($expected) : ' was issued') . '.');
                    hr_flash('success', "$poNo issued to " . $supplier['name'] . '. Send it to the supplier.');
                }
                hr_redirect(hr_self(['id' => $poId]));
            }
            hr_redirect(hr_self($back));
        }

        // ---------------- Actions on a purchase order ----------------
        $po = po_load(hr_in('po_id'));
        if (!$po) {
            throw new RuntimeException('Purchase order not found.');
        }
        $back = ['id' => $po['po_id']];
        $note = mb_substr(hr_in('note'), 0, 500);

        if (in_array($action, ['po_approve', 'po_reject'], true)) {
            hr_require('purchase.po.approve');
            if ($po['status'] !== 'Pending approval') {
                throw new RuntimeException('This PO is not waiting for approval.');
            }
            if ($po['created_by'] === $me['user_id']) {
                throw new RuntimeException('You created this PO, so someone else must approve it.');
            }
            if ($action === 'po_reject' && $note === '') {
                throw new RuntimeException('Write why the PO is rejected.');
            }
            erp_tx(static function () use ($po, $action, $me, $note) {
                if ($action === 'po_approve') {
                    hr_exec("UPDATE purchase_orders SET status = 'Issued', approved_by = ?, approved_at = NOW() WHERE po_id = ?", [$me['user_id'], $po['po_id']]);
                } else {
                    hr_exec("UPDATE purchase_orders SET status = 'Cancelled', notes = CONCAT_WS(' · ', notes, ?) WHERE po_id = ?", ['Rejected: ' . $note, $po['po_id']]);
                    fin_budget_release('purchase_orders', $po['po_id']);
                    po_return_pr($po);
                }
            });
            hr_audit('log1.po.' . ($action === 'po_approve' ? 'approve' : 'reject'), ['po_no' => $po['po_no'], 'note' => $note]);
            hr_notify(
                'employee',
                $po['created_by'],
                null,
                'purchase_orders',
                $po['po_id'],
                $po['po_no'] . ($action === 'po_approve' ? ' approved' : ' rejected'),
                $action === 'po_approve' ? 'Send it to ' . $po['supplier'] . '.' : "Reason: $note. The purchase request is back in Ready to order."
            );
            if ($action === 'po_approve') {
                hr_notify_permission('inventory.manage', null, 'purchase_orders', $po['po_id'], 'Delivery expected', $po['po_no'] . ' from ' . $po['supplier'] . ($po['expected_date'] ? ' is expected on ' . hr_date($po['expected_date']) : ' was issued') . '.');
            }
            hr_flash('success', $po['po_no'] . ($action === 'po_approve' ? ' approved and issued.' : ' rejected. The PR is back in Ready to order.'));
        }

        if ($action === 'po_cancel') {
            hr_require('purchase.order');
            if (!in_array($po['status'], ['Pending approval', 'Issued'], true) || (int) hr_val('SELECT COUNT(*) FROM receiving_reports WHERE po_id = ?', [$po['po_id']]) > 0) {
                throw new RuntimeException('Only a PO with nothing received yet can be cancelled.');
            }
            if ($note === '') {
                throw new RuntimeException('Write why the PO is cancelled.');
            }
            erp_tx(static function () use ($po, $note) {
                hr_exec("UPDATE purchase_orders SET status = 'Cancelled', notes = CONCAT_WS(' · ', notes, ?) WHERE po_id = ?", ['Cancelled: ' . $note, $po['po_id']]);
                fin_budget_release('purchase_orders', $po['po_id']);
                po_return_pr($po);
            });
            hr_audit('log1.po.cancel', ['po_no' => $po['po_no'], 'note' => $note]);
            hr_flash('info', $po['po_no'] . ' cancelled. Its purchase request is back in Ready to order.');
        }

        if ($action === 'receive') {
            hr_require('inventory.manage');
            if (!in_array($po['status'], ['Issued', 'Partially received'], true)) {
                throw new RuntimeException('Only an issued PO can be received.');
            }
            $storeroom = hr_one('SELECT * FROM storerooms WHERE storeroom_id = ? AND is_active = 1', [hr_in('storeroom_id')]);
            $date = hr_date_in('received_date') ?: date('Y-m-d');
            if (!$storeroom) {
                throw new RuntimeException('Choose the storeroom that received the delivery.');
            }
            if ($date > date('Y-m-d')) {
                throw new RuntimeException('The receiving date cannot be in the future.');
            }
            $receive = [];
            foreach (po_lines($po['po_id']) as $line) {
                $qty = erp_number((string) ($_POST['receive'][$line['line_id']] ?? ''));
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
            $rrNo = erp_tx(static function () use ($po, $storeroom, $date, $receive, $rrId, $me, &$assetLines) {
                $rrNo = erp_next_no('RR');
                $onTime = !$po['expected_date'] || $date <= $po['expected_date'] ? 1 : 0;
                hr_exec(
                    'INSERT INTO receiving_reports (rr_id, rr_no, po_id, storeroom_id, received_date, delivery_receipt_no, quality_rating, on_time, notes, received_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$rrId, $rrNo, $po['po_id'], $storeroom['storeroom_id'], $date, mb_substr(hr_in('delivery_receipt_no'), 0, 64) ?: null,
                     max(1, min(5, (int) hr_in('quality_rating', '5'))), $onTime, mb_substr(hr_in('notes'), 0, 255) ?: null, $me['user_id']]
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
            hr_flash('success', "$rrNo saved. Stock is updated and Finance was told to record the supplier's invoice.");
            if ($assetLines) {
                hr_flash('info', 'This delivery has equipment. Register it in LOG1 → Assets (Register asset) so it can be tracked and maintained.');
            }
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

// ---------------- Views ----------------
$fromRr = hr_get('rr') !== '' ? hr_one('SELECT po_id FROM receiving_reports WHERE rr_id = ?', [hr_get('rr')]) : null;
$view = po_load($fromRr['po_id'] ?? (hr_get('id') ?: null));
if ($view && !$seesAll && $view['department_id'] !== ($me['department_id'] ?? null)) {
    hr_forbidden('This purchase order belongs to another department.');
}
$prView = !$view && hr_get('pr') !== '' && hr_can('purchase.order')
    ? hr_one("SELECT pr.*, d.name AS department_name FROM purchase_requests pr LEFT JOIN departments d ON d.department_id = pr.department_id WHERE pr.pr_id = ?", [hr_get('pr')]) : null;

$tabs = ['open' => ['Open orders', (int) hr_val("SELECT COUNT(*) FROM purchase_orders po WHERE po.status IN ('Pending approval', 'Issued', 'Partially received')$deptOnly")]];
if (hr_can('purchase.order')) {
    $tabs['ready'] = ['Ready to order', (int) hr_val("SELECT COUNT(*) FROM purchase_requests WHERE status = 'Approved'")];
}
if (hr_can('purchase.po.approve')) {
    $tabs['approve'] = ['To approve', (int) hr_val("SELECT COUNT(*) FROM purchase_orders WHERE status = 'Pending approval'")];
}
if (hr_can('inventory.manage')) {
    $tabs['receive'] = ['To receive', (int) hr_val("SELECT COUNT(*) FROM purchase_orders WHERE status IN ('Issued', 'Partially received')")];
}
$tabs['all'] = ['All orders', null];
$tab = erp_current_tab($tabs);
$orders = $tab === 'ready' ? [] : hr_all('SELECT po.*, s.name AS supplier, d.name AS department_name FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id
                                           LEFT JOIN departments d ON d.department_id = po.department_id WHERE ' . match ($tab) {
    'approve' => "po.status = 'Pending approval'",
    'receive' => "po.status IN ('Issued', 'Partially received')",
    'all' => '1 = 1',
    default => "po.status IN ('Pending approval', 'Issued', 'Partially received')",
} . $deptOnly . ' ORDER BY po.created_at DESC');
$ready = $tab === 'ready' ? hr_all("SELECT pr.*, d.name AS department_name, (SELECT COUNT(*) FROM supplier_quotes q WHERE q.pr_id = pr.pr_id) AS quotes
                                      FROM purchase_requests pr LEFT JOIN departments d ON d.department_id = pr.department_id WHERE pr.status = 'Approved' ORDER BY pr.needed_by IS NULL, pr.needed_by, pr.created_at") : [];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Purchase Orders | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Purchase Orders | ' . $tabs[$tab][0], 'log1_orders'); ?>

<?php if ($prView): $quotes = po_quotes($prView['pr_id']);
    $prLines = hr_all('SELECT * FROM purchase_request_lines WHERE pr_id = ? ORDER BY line_id', [$prView['pr_id']]);
    $needed = (float) $prView['estimated_total'] >= $quotesFrom ? 3 : 1; ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'ready'])) ?>">← Ready to order</a></p>
  <div class="hr-split hr-split-form">
    <div>
      <section class="hr-card">
        <div class="hr-card-title"><span><a class="hr-link" href="<?= hr_e(erp_doc_url('purchase_requests', $prView['pr_id'])) ?>"><?= hr_e($prView['pr_no']) ?></a> <?= hr_badge($prView['status']) ?></span>
          <small><?= hr_e($prView['department_name']) ?> · estimate <?= hr_money($prView['estimated_total']) ?></small></div>
        <p style="margin-top:0"><?= hr_e($prView['purpose']) ?></p>
        <div class="hr-section-title">Quotations <small class="hr-muted"><?= count($quotes) ?> of <?= $needed ?> needed</small></div>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Supplier</th><th class="hr-num">Quoted (before VAT)</th><th>Delivery</th><th>Notes</th><th></th></tr></thead><tbody>
        <?php foreach ($quotes as $i => $q): ?>
          <tr><td data-label="Supplier"><?= hr_e($q['supplier']) ?> <?= $q['supplier_status'] !== 'Accredited' ? hr_badge('Pending') : '' ?> <?= $i === 0 ? '<span class="hr-badge hr-badge-success">Lowest</span>' : '' ?></td>
            <td data-label="Quoted" class="hr-num"><?= hr_money($q['amount']) ?></td><td data-label="Delivery"><?= $q['delivery_days'] !== null ? (int) $q['delivery_days'] . ' days' : '—' ?></td>
            <td data-label="Notes"><?= hr_e($q['notes'] ?? '') ?></td>
            <td data-label=""><?php if ($prView['status'] === 'Approved'): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="pr_id" value="<?= hr_e($prView['pr_id']) ?>"><input type="hidden" name="quote_id" value="<?= hr_e($q['quote_id']) ?>">
              <button class="ui-action ui-action-delete" name="action" value="quote_delete">Remove</button></form><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$quotes) {
            echo hr_empty(5, 'No quotations yet.');
        } ?>
        </tbody></table></div>
        <?php if ($prView['status'] === 'Approved'): ?>
        <form method="post" class="hr-inline-form" style="margin-top:12px;flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="action" value="quote_save"><input type="hidden" name="pr_id" value="<?= hr_e($prView['pr_id']) ?>">
          <select class="hr-input" name="supplier_id" required aria-label="Supplier"><?= log_supplier_options(null, false) ?></select>
          <input class="hr-input" type="number" name="amount" min="0.01" step="0.01" required placeholder="Total before VAT" aria-label="Quoted total">
          <input class="hr-input" type="number" name="delivery_days" min="0" placeholder="Delivery days" style="width:120px" aria-label="Delivery days">
          <input class="hr-input" name="notes" maxlength="255" placeholder="Notes (validity, terms)" aria-label="Notes">
          <button class="ui-button ui-button-secondary" type="submit">Add quotation</button>
        </form>
        <?php endif; ?>
      </section>
    </div>
    <aside class="hr-card">
      <div class="hr-card-title">Create purchase order</div>
      <?php if ($prView['status'] !== 'Approved'): ?><p class="hr-muted">This request is <?= hr_e(strtolower($prView['status'])) ?>.</p>
      <?php elseif (count($quotes) < $needed): ?><p class="hr-muted">Record <?= $needed ?> quotation(s) first<?= $needed === 3 ? ' (the estimate is ' . hr_money($quotesFrom) . ' or more)' : '' ?>.</p>
      <?php else: ?>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create_po"><input type="hidden" name="pr_id" value="<?= hr_e($prView['pr_id']) ?>">
        <label class="hr-field"><span>Supplier (accredited)</span><select name="supplier_id" required>
          <?php foreach ($quotes as $q): if ($q['supplier_status'] !== 'Accredited') {
              continue;
          } ?><option value="<?= hr_e($q['supplier_id']) ?>"><?= hr_e($q['supplier'] . ' · ' . hr_money($q['amount'])) ?></option><?php endforeach; ?>
        </select></label>
        <?php foreach ($prLines as $l): ?>
          <div class="hr-form-row">
            <label class="hr-field"><span><?= hr_e($l['description']) ?> (<?= hr_e($l['unit']) ?>)</span><input type="number" name="qty[<?= hr_e($l['line_id']) ?>]" min="0" step="0.001" value="<?= hr_e(log_qty($l['qty'])) ?>" aria-label="Quantity"></label>
            <label class="hr-field"><span>Unit price</span><input type="number" name="price[<?= hr_e($l['line_id']) ?>]" min="0" step="0.01" value="<?= hr_e(number_format((float) $l['est_unit_cost'], 2, '.', '')) ?>" required></label>
          </div>
        <?php endforeach; ?>
        <label class="hr-field"><span>Expected delivery</span><input type="date" name="expected_date" min="<?= date('Y-m-d') ?>" value="<?= hr_e($prView['needed_by'] ?? '') ?>"></label>
        <label class="hr-field"><span>Notes / reason for the supplier chosen</span><textarea name="notes" rows="2" maxlength="500" placeholder="Needed when it is not the lowest quotation"></textarea></label>
        <p class="hr-muted" style="margin:0">Prices are before VAT. POs of <?= hr_money($poLimit) ?> or more wait for the Finance Manager.</p>
        <button class="ui-button ui-button-primary" type="submit">Create purchase order</button>
      </form>
      <?php endif; ?>
    </aside>
  </div>

<?php elseif ($view): $lines = po_lines($view['po_id']);
    $rrs = hr_all('SELECT rr.*, s.name AS storeroom, u.username FROM receiving_reports rr JOIN storerooms s ON s.storeroom_id = rr.storeroom_id LEFT JOIN users u ON u.user_id = rr.received_by WHERE rr.po_id = ? ORDER BY rr.created_at', [$view['po_id']]);
    $bills = hr_all('SELECT bill_id, bill_no, supplier_invoice_no, gross_amount, status FROM fin_bills WHERE po_id = ? ORDER BY created_at', [$view['po_id']]); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Purchase orders</a></p>
  <div class="hr-split hr-split-form">
    <div>
      <section class="hr-card">
        <div class="hr-card-title"><span><?= hr_e($view['po_no']) ?> <?= hr_badge($view['status']) ?></span>
          <small><?= hr_e($view['supplier']) ?> · <?= hr_e($view['department_name']) ?><?= $view['pr_no'] ? ' · <a class="hr-link" href="' . hr_e(erp_doc_url('purchase_requests', (string) $view['pr_id'])) . '">' . hr_e($view['pr_no']) . '</a>' : '' ?></small></div>
        <dl class="hr-kv">
          <dt>Ordered</dt><dd><?= hr_date($view['order_date']) ?><?= $view['expected_date'] ? ' · expected ' . hr_date($view['expected_date']) : '' ?></dd>
          <dt>Amount</dt><dd><?= hr_money($view['net_total']) ?> + VAT <?= hr_money($view['vat_total']) ?> = <strong><?= hr_money($view['total']) ?></strong></dd>
          <?php if ($view['notes']): ?><dt>Notes</dt><dd><?= hr_e($view['notes']) ?></dd><?php endif; ?>
        </dl>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Item</th><th class="hr-num">Ordered</th><th class="hr-num">Received</th><th class="hr-num">Unit price</th><th class="hr-num">Amount</th></tr></thead><tbody>
        <?php foreach ($lines as $l): ?>
          <tr><td data-label="Item"><?= hr_e($l['description']) ?><br><small class="hr-muted"><?= $l['sku'] ? hr_e($l['sku']) . ' · stock item' : hr_e($l['account_code'] . ' ' . fin_account_name($l['account_code'])) ?></small></td>
            <td data-label="Ordered" class="hr-num"><?= log_qty($l['qty']) ?> <?= hr_e($l['unit']) ?></td><td data-label="Received" class="hr-num"><?= log_qty($l['qty_received']) ?></td>
            <td data-label="Unit price" class="hr-num"><?= hr_money($l['unit_price']) ?></td><td data-label="Amount" class="hr-num"><?= hr_money((float) $l['qty'] * (float) $l['unit_price']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      </section>
      <section class="hr-card">
        <div class="hr-card-title">Deliveries and invoices</div>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Receiving report</th><th>Storeroom</th><th>Rating</th><th class="hr-num">Value</th><th>Invoice (FIN)</th></tr></thead><tbody>
        <?php foreach ($rrs as $rr): $bill = $rr['bill_id'] ? array_values(array_filter($bills, static fn ($b) => $b['bill_id'] === $rr['bill_id']))[0] ?? null : null; ?>
          <tr<?= $fromRr && hr_get('rr') === $rr['rr_id'] ? ' style="outline:2px solid var(--accent)"' : '' ?>><td data-label="Receiving report"><strong><?= hr_e($rr['rr_no']) ?></strong><br><small class="hr-muted"><?= hr_date($rr['received_date']) ?> · <?= hr_e($rr['username'] ?? '') ?><?= $rr['delivery_receipt_no'] ? ' · DR ' . hr_e($rr['delivery_receipt_no']) : '' ?></small></td>
            <td data-label="Storeroom"><?= hr_e($rr['storeroom']) ?></td>
            <td data-label="Rating"><?= (int) $rr['quality_rating'] ?>/5 · <?= $rr['on_time'] ? 'on time' : '<span class="hr-badge hr-badge-danger">Late</span>' ?></td>
            <td data-label="Value" class="hr-num"><?= hr_money($rr['total_value']) ?></td>
            <td data-label="Invoice"><?= $bill ? hr_e($bill['bill_no'] . ' · ' . $bill['supplier_invoice_no']) . ' ' . hr_badge($bill['status'] === 'Open' ? 'Unpaid' : $bill['status']) : '<span class="hr-muted">Not yet recorded</span>' ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$rrs) {
            echo hr_empty(5, 'Nothing received yet.');
        } ?>
        </tbody></table></div>
      </section>
    </div>
    <aside class="hr-card">
      <?php if ($view['status'] === 'Pending approval' && hr_can('purchase.po.approve') && $view['created_by'] !== $me['user_id']): ?>
        <div class="hr-card-title">Approve purchase order</div>
        <p class="hr-muted">POs of <?= hr_money($poLimit) ?> or more need the Finance Manager.</p>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="po_id" value="<?= hr_e($view['po_id']) ?>">
          <label class="hr-field"><span>Note (needed to reject)</span><input name="note" maxlength="500"></label>
          <div class="hr-actions"><button class="ui-button ui-button-primary" name="action" value="po_approve">Approve</button><button class="ui-button ui-button-secondary" name="action" value="po_reject">Reject</button></div>
        </form>
      <?php elseif (in_array($view['status'], ['Issued', 'Partially received'], true) && hr_can('inventory.manage')): ?>
        <div class="hr-card-title">Receive delivery</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="receive"><input type="hidden" name="po_id" value="<?= hr_e($view['po_id']) ?>">
          <label class="hr-field"><span>Storeroom</span><select name="storeroom_id" required><?= log_storeroom_options() ?></select></label>
          <?php foreach ($lines as $l): $left = (float) $l['qty'] - (float) $l['qty_received'];
              if ($left <= 0.0005) {
                  continue;
              } ?>
            <label class="hr-field"><span><?= hr_e($l['description']) ?> · <?= log_qty($left) ?> <?= hr_e($l['unit']) ?> left</span>
              <input type="number" name="receive[<?= hr_e($l['line_id']) ?>]" min="0" max="<?= hr_e(log_qty($left)) ?>" step="0.001" value="<?= hr_e(log_qty($left)) ?>"></label>
          <?php endforeach; ?>
          <div class="hr-form-row">
            <label class="hr-field"><span>Date received</span><input type="date" name="received_date" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label>
            <label class="hr-field"><span>Delivery receipt no.</span><input name="delivery_receipt_no" maxlength="64"></label>
          </div>
          <label class="hr-field"><span>Quality</span><select name="quality_rating"><?= hr_options_map(['5' => '5 · Excellent', '4' => '4 · Good', '3' => '3 · Acceptable', '2' => '2 · Poor', '1' => '1 · Rejected items'], '5') ?></select></label>
          <label class="hr-field"><span>Notes</span><input name="notes" maxlength="255" placeholder="Damaged boxes, short delivery…"></label>
          <button class="ui-button ui-button-primary" type="submit">Save receiving report</button>
        </form>
      <?php else: ?>
        <div class="hr-card-title">Status</div>
        <p class="hr-muted"><?= hr_e(match ($view['status']) {
            'Pending approval' => 'Waiting for the Finance Manager.', 'Issued' => 'Sent to the supplier; waiting for delivery.', 'Partially received' => 'Part of the order was delivered.',
            'Received' => 'Fully received. Finance records the supplier invoice and pays it.', 'Closed' => 'Received, invoiced and paid.', default => 'Cancelled.'
        }) ?></p>
      <?php endif; ?>
      <?php if (in_array($view['status'], ['Pending approval', 'Issued'], true) && hr_can('purchase.order') && !$rrs): ?>
        <form method="post" class="hr-form" style="margin-top:16px"><?= hr_csrf_field() ?><input type="hidden" name="po_id" value="<?= hr_e($view['po_id']) ?>">
          <label class="hr-field"><span>Cancel reason</span><input name="note" maxlength="500"></label>
          <button class="ui-action ui-action-delete" name="action" value="po_cancel" data-ui-confirm="Cancel <?= hr_e($view['po_no']) ?>?" data-ui-confirm-accept="Cancel PO">Cancel PO</button></form>
      <?php endif; ?>
      <?php if (hr_can('logistics.documents.view')): ?><p style="margin-top:12px"><a class="hr-link" href="<?= hr_e(app_url('/logistics/documents.php?q=' . rawurlencode($view['po_no']))) ?>">Documents and attachments</a></p><?php endif; ?>
    </aside>
  </div>

<?php else: ?>
  <section class="hr-card">
    <div class="hr-card-title">Purchase orders</div>
    <?php if ($tab === 'ready'): ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>PR</th><th>Department</th><th>Purpose</th><th class="hr-num">Estimate</th><th>Quotations</th><th></th></tr></thead><tbody>
      <?php foreach ($ready as $r): $needed = (float) $r['estimated_total'] >= $quotesFrom ? 3 : 1; ?>
        <tr><td data-label="PR"><strong><?= hr_e($r['pr_no']) ?></strong><?= $r['needed_by'] ? '<br><small class="hr-muted">Needed by ' . hr_date($r['needed_by']) . '</small>' : '' ?></td>
          <td data-label="Department"><?= hr_e($r['department_name']) ?></td><td data-label="Purpose"><?= hr_e($r['purpose']) ?></td>
          <td data-label="Estimate" class="hr-num"><?= hr_money($r['estimated_total']) ?></td><td data-label="Quotations"><?= (int) $r['quotes'] ?> of <?= $needed ?></td>
          <td data-label=""><a class="ui-action ui-action-edit" href="<?= hr_e(hr_self(['pr' => $r['pr_id']])) ?>">Order</a></td></tr>
      <?php endforeach; ?>
      <?php if (!$ready) {
          echo hr_empty(6, 'No approved purchase requests waiting.');
      } ?>
      </tbody></table></div>
    <?php else: ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>PO</th><th>Supplier</th><th>Department</th><th>Expected</th><th class="hr-num">Total</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($orders as $o): $late = $o['expected_date'] && $o['expected_date'] < date('Y-m-d') && in_array($o['status'], ['Issued', 'Partially received'], true); ?>
        <tr><td data-label="PO"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $o['po_id']])) ?>"><strong><?= hr_e($o['po_no']) ?></strong></a><br><small class="hr-muted"><?= hr_date($o['order_date']) ?></small></td>
          <td data-label="Supplier"><?= hr_e($o['supplier']) ?></td><td data-label="Department"><?= hr_e($o['department_name']) ?></td>
          <td data-label="Expected"><?= hr_date($o['expected_date']) ?> <?= $late ? hr_badge('Overdue') : '' ?></td>
          <td data-label="Total" class="hr-num"><?= hr_money($o['total']) ?></td><td data-label="Status"><?= hr_badge($o['status']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$orders) {
          echo hr_empty(6, 'No purchase orders here.');
      } ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
