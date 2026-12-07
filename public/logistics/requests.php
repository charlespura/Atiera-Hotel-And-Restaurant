<?php
/**
 * LOG1 Purchase requests (PR), following the usual hotel process:
 *   1. A department (purchase.request) asks for items or services with estimated costs.
 *   2. The department head (purchase.approve, department scope) approves. Nobody approves their own PR.
 *   3. Finance (budget.check) checks the department's FIN budget per expense account. Within budget the PR
 *      is approved and the amount is committed. Over budget it is blocked; only a Finance Manager
 *      (budget.override) can approve it over budget, with a written reason.
 *   4. Procurement (purchase.order) gets quotations and creates the purchase order (orders.php).
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/log1.php';
hr_require_any('purchase.request', 'purchase.approve', 'budget.check', 'purchase.order');

$me = hr_me();
$year = (int) date('Y');

function pr_load(string $id): ?array
{
    return hr_one("SELECT pr.*, d.name AS department_name, CONCAT(e.first_name, ' ', e.last_name) AS requester, e.user_id AS requester_user_id
                     FROM purchase_requests pr LEFT JOIN departments d ON d.department_id = pr.department_id
                     LEFT JOIN employees e ON e.employee_id = pr.employee_id WHERE pr.pr_id = ?", [$id]);
}

function pr_lines(string $id): array
{
    return hr_all('SELECT l.*, i.sku, i.category FROM purchase_request_lines l LEFT JOIN inventory_items i ON i.item_id = l.item_id WHERE l.pr_id = ? ORDER BY l.line_id', [$id]);
}

/** Estimated cost per budget account. */
function pr_need(array $lines): array
{
    $need = [];
    foreach ($lines as $line) {
        $need[$line['account_code']] = ($need[$line['account_code']] ?? 0) + (float) $line['qty'] * (float) $line['est_unit_cost'];
    }
    return $need;
}

function pr_visible(array $pr): bool
{
    return hr_can('purchase.request', hr_target($pr)) || hr_can('purchase.approve', hr_target($pr)) || hr_can('budget.check') || hr_can('purchase.order');
}

function pr_is_mine(array $pr, array $me): bool
{
    return ($me['employee_id'] && $pr['employee_id'] === $me['employee_id']) || $pr['created_by'] === $me['user_id'];
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    try {
        if ($action === 'create') {
            hr_require('purchase.request');
            [$departmentId] = erp_department_for('purchase.request');
            $purpose = mb_substr(hr_in('purpose'), 0, 255);
            if (!$me['employee_id']) {
                throw new RuntimeException('Your account is not linked to an employee record. Please contact HR.');
            }
            if (!$departmentId || !hr_can('purchase.request', ['department_id' => $departmentId, 'employee_id' => $me['employee_id']])) {
                throw new RuntimeException('Choose a department you may request for.');
            }
            if ($purpose === '') {
                throw new RuntimeException('Write what the purchase is for.');
            }
            $validAccounts = array_column(fin_accounts(['Expense', 'Asset']), 'account_code');
            $lines = [];
            foreach (array_slice(erp_rows('lines', ['item_id', 'description', 'unit', 'qty', 'cost', 'account']), 0, 20) as $row) {
                $qty = erp_number($row['qty']);
                $cost = erp_number($row['cost']);
                $item = $row['item_id'] !== '' ? hr_one('SELECT * FROM inventory_items WHERE item_id = ? AND is_active = 1', [$row['item_id']]) : null;
                if ($row['item_id'] !== '' && !$item) {
                    throw new RuntimeException('One of the items is no longer active.');
                }
                $description = mb_substr($row['description'] !== '' ? $row['description'] : ($item['name'] ?? ''), 0, 255);
                if ($description === '' || $qty <= 0 || $cost <= 0) {
                    throw new RuntimeException('Every line needs an item or description, a quantity and an estimated unit cost.');
                }
                $account = $item ? log_item_accounts($item['category'])[1] : ($row['account'] !== '' ? $row['account'] : '5900');
                if (!in_array($account, $validAccounts, true)) {
                    throw new RuntimeException('Choose an expense or asset account for "' . $description . '".');
                }
                $lines[] = [$item['item_id'] ?? null, $description, mb_substr($item['unit'] ?? ($row['unit'] ?: 'pc'), 0, 16), $qty, round($cost, 2), $account];
            }
            if (!$lines) {
                throw new RuntimeException('Add at least one line.');
            }
            $id = hr_uuid();
            $total = fin_round(array_sum(array_map(static fn ($l) => $l[3] * $l[4], $lines)));
            $number = erp_tx(static function () use ($id, $departmentId, $me, $purpose, $total, $lines) {
                $number = erp_next_no('PR');
                hr_exec(
                    'INSERT INTO purchase_requests (pr_id, pr_no, department_id, employee_id, purpose, needed_by, estimated_total, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $number, $departmentId, $me['employee_id'], $purpose, hr_date_in('needed_by'), $total, $me['user_id']]
                );
                foreach ($lines as $l) {
                    hr_exec(
                        'INSERT INTO purchase_request_lines (line_id, pr_id, item_id, description, unit, qty, est_unit_cost, account_code) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                        [hr_uuid(), $id, ...$l]
                    );
                }
                return $number;
            });
            hr_audit('log1.pr.create', ['pr_no' => $number, 'total' => $total]);
            hr_notify_permission(
                'purchase.approve',
                $departmentId,
                'purchase_requests',
                $id,
                'Purchase request to approve',
                $me['name'] . " requested $number (" . hr_money($total) . "): $purpose."
            );
            hr_flash('success', "$number sent to your department head for approval.");
            hr_redirect(hr_self(['id' => $id]));
        }

        $pr = pr_load(hr_in('pr_id'));
        if (!$pr || !pr_visible($pr)) {
            throw new RuntimeException('Purchase request not found.');
        }
        $note = mb_substr(hr_in('note'), 0, 500);

        if (in_array($action, ['approve', 'reject'], true)) {
            hr_require('purchase.approve', hr_target($pr));
            if ($pr['status'] !== 'Pending') {
                throw new RuntimeException('This request is no longer waiting for the department head.');
            }
            if (pr_is_mine($pr, $me)) {
                throw new RuntimeException('You cannot approve your own request. Another approver must review it.');
            }
            if ($action === 'reject' && $note === '') {
                throw new RuntimeException('Write why the request is rejected.');
            }
            $status = $action === 'approve' ? 'Budget check' : 'Rejected';
            hr_exec(
                "UPDATE purchase_requests SET status = ?, manager_by = ?, manager_at = NOW(), review_note = ? WHERE pr_id = ? AND status = 'Pending'",
                [$status, $me['user_id'], $note ?: null, $pr['pr_id']]
            );
            hr_audit('log1.pr.' . $action, ['pr_no' => $pr['pr_no'], 'note' => $note]);
            if ($action === 'approve') {
                hr_notify_permission(
                    'budget.check',
                    null,
                    'purchase_requests',
                    $pr['pr_id'],
                    'Budget check needed',
                    $pr['pr_no'] . ' (' . $pr['department_name'] . ', ' . hr_money($pr['estimated_total']) . ') was approved by the department head.'
                );
                hr_flash('success', $pr['pr_no'] . ' approved. Finance will check the budget next.');
            } else {
                hr_flash('info', $pr['pr_no'] . ' rejected.');
            }
            if ($pr['requester_user_id']) {
                hr_notify(
                    'employee',
                    $pr['requester_user_id'],
                    null,
                    'purchase_requests',
                    $pr['pr_id'],
                    $pr['pr_no'] . ($action === 'approve' ? ' approved by your department head' : ' rejected'),
                    $action === 'approve' ? 'It is now with Finance for the budget check.' : "Reason: $note"
                );
            }
        }

        if (in_array($action, ['budget_approve', 'budget_override', 'budget_reject'], true)) {
            hr_require('budget.check');
            if ($pr['status'] !== 'Budget check') {
                throw new RuntimeException('This request is not waiting for a budget check.');
            }
            if (pr_is_mine($pr, $me)) {
                throw new RuntimeException('You requested this purchase, so someone else in Finance must check the budget.');
            }
            $need = pr_need(pr_lines($pr['pr_id']));
            $check = fin_budget_check($year, $pr['department_id'], $need);
            if ($action === 'budget_reject') {
                if ($note === '') {
                    throw new RuntimeException('Write why the request is returned.');
                }
                hr_exec("UPDATE purchase_requests SET status = 'Rejected', budget_by = ?, budget_at = NOW(), review_note = ? WHERE pr_id = ?", [$me['user_id'], $note, $pr['pr_id']]);
                hr_audit('log1.pr.budget_reject', ['pr_no' => $pr['pr_no'], 'note' => $note]);
                if ($pr['requester_user_id']) {
                    hr_notify('employee', $pr['requester_user_id'], null, 'purchase_requests', $pr['pr_id'], $pr['pr_no'] . ' returned by Finance', "Reason: $note");
                }
                hr_flash('info', $pr['pr_no'] . ' returned to the requester.');
            } else {
                $override = $action === 'budget_override';
                if (!$check['ok'] && !$override) {
                    throw new RuntimeException('Over budget: ' . fin_budget_summary($check) . '. Only a Finance Manager can approve it over budget.');
                }
                if ($override) {
                    hr_require('budget.override');
                    if ($check['ok']) {
                        throw new RuntimeException('This request is within budget. Use Approve.');
                    }
                    if (mb_strlen($note) < 10) {
                        throw new RuntimeException('Write the reason for approving over budget (at least 10 characters).');
                    }
                }
                erp_tx(static function () use ($pr, $me, $note, $override, $check, $need, $year) {
                    hr_exec(
                        "UPDATE purchase_requests SET status = 'Approved', budget_by = ?, budget_at = NOW(), over_budget = ?, review_note = COALESCE(?, review_note) WHERE pr_id = ? AND status = 'Budget check'",
                        [$me['user_id'], $override ? 1 : 0, $note ?: null, $pr['pr_id']]
                    );
                    fin_budget_record('purchase_requests', $pr['pr_id'], 'Committed', $year, $pr['department_id'], $need);
                    if ($override) {
                        fin_budget_override('purchase_requests', $pr['pr_id'], $pr['department_id'], $check, $note);
                    }
                });
                hr_audit('log1.pr.budget_approve', ['pr_no' => $pr['pr_no'], 'over_budget' => $override]);
                hr_notify_permission(
                    'purchase.order',
                    null,
                    'purchase_requests',
                    $pr['pr_id'],
                    'Purchase request ready to order',
                    $pr['pr_no'] . ' (' . $pr['department_name'] . ') passed the budget check. Get quotations and create the PO.'
                );
                if ($pr['requester_user_id']) {
                    hr_notify('employee', $pr['requester_user_id'], null, 'purchase_requests', $pr['pr_id'], $pr['pr_no'] . ' approved', 'Procurement will now get quotations and order it.');
                }
                hr_flash('success', $pr['pr_no'] . ($override ? ' approved over budget. The reason is saved in the audit trail.' : ' approved and the budget is committed.'));
            }
        }

        if ($action === 'cancel') {
            if (!pr_is_mine($pr, $me) && !hr_can('purchase.approve', hr_target($pr))) {
                hr_forbidden();
            }
            if (!in_array($pr['status'], ['Pending', 'Budget check', 'Approved'], true)) {
                throw new RuntimeException('Only a request that is not yet ordered can be cancelled.');
            }
            erp_tx(static function () use ($pr) {
                hr_exec("UPDATE purchase_requests SET status = 'Cancelled' WHERE pr_id = ?", [$pr['pr_id']]);
                fin_budget_release('purchase_requests', $pr['pr_id']);
            });
            hr_audit('log1.pr.cancel', ['pr_no' => $pr['pr_no']]);
            hr_flash('info', $pr['pr_no'] . ' cancelled' . ($pr['status'] === 'Approved' ? '; its budget is free again.' : '.'));
        }
        hr_redirect(hr_self(['id' => $pr['pr_id']]));
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        hr_redirect(hr_self(hr_in('pr_id') !== '' ? ['id' => hr_in('pr_id')] : ['new' => 1]));
    }
}

$view = hr_get('id') !== '' ? pr_load(hr_get('id')) : null;
if ($view && !pr_visible($view)) {
    hr_forbidden();
}

$tabs = [];
if (hr_can('purchase.request')) {
    $tabs['list'] = ['Requests', null];
    $tabs['new'] = ['New request', null];
}
if (hr_can('purchase.approve')) {
    [$w, $p] = erp_scope_where('purchase.approve', 'pr');
    $tabs['approve'] = ['To approve', (int) hr_val("SELECT COUNT(*) FROM purchase_requests pr WHERE pr.status = 'Pending' AND $w", $p)];
}
if (hr_can('budget.check')) {
    $tabs['budget'] = ['Budget check', (int) hr_val("SELECT COUNT(*) FROM purchase_requests WHERE status = 'Budget check'")];
}
if (hr_can('purchase.order')) {
    $tabs['ready'] = ['Ready to order', (int) hr_val("SELECT COUNT(*) FROM purchase_requests WHERE status = 'Approved'")];
    $tabs['all'] = ['All requests', null];
}
$tab = (hr_get('new') !== '' || hr_get('prefill') === 'low') && hr_can('purchase.request') ? 'new' : erp_current_tab($tabs);
[$where, $params] = match ($tab) {
    'approve' => (static function () {
        [$w, $p] = erp_scope_where('purchase.approve', 'pr');
        return ["pr.status = 'Pending' AND $w", $p];
    })(),
    'budget' => ["pr.status = 'Budget check'", []],
    'ready' => ["pr.status = 'Approved'", []],
    'all' => ['1 = 1', []],
    default => erp_scope_where('purchase.request', 'pr'),
};
$requests = hr_all("SELECT pr.*, d.name AS department_name, CONCAT(e.first_name, ' ', e.last_name) AS requester,
                           (SELECT po_no FROM purchase_orders po WHERE po.pr_id = pr.pr_id AND po.status <> 'Cancelled' ORDER BY po.created_at DESC LIMIT 1) AS po_no
                      FROM purchase_requests pr LEFT JOIN departments d ON d.department_id = pr.department_id LEFT JOIN employees e ON e.employee_id = pr.employee_id
                     WHERE $where ORDER BY pr.created_at DESC", $params);

// Budget check details for the Finance queue and the detail view.
$checks = [];
foreach ($tab === 'budget' ? $requests : ($view && $view['status'] === 'Budget check' ? [$view] : []) as $r) {
    $checks[$r['pr_id']] = fin_budget_check($year, $r['department_id'], pr_need(pr_lines($r['pr_id'])));
}

// New request form, optionally prefilled from the low-stock list.
$showForm = hr_can('purchase.request') && ($tab === 'new' || hr_get('new') !== '' || hr_get('prefill') === 'low');
$prefill = [];
if ($showForm && hr_get('prefill') === 'low') {
    foreach (array_slice(log_low_stock(), 0, 12) as $item) {
        $prefill[] = ['item_id' => $item['item_id'], 'qty' => max((float) $item['reorder_level'] * 2 - (float) $item['on_hand'], (float) $item['reorder_level']),
            'cost' => (float) $item['avg_cost'] ?: ''];
    }
}
$expenseOptions = fin_account_options('5900', ['Expense', 'Asset'], false);
$itemOptions = static fn ($selected = null) => log_item_options($selected, true, 'Not a stock item');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Purchase Requests | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Purchase Requests | ' . $tabs[$tab][0], 'log1_requests'); ?>

<?php if ($view): $lines = pr_lines($view['pr_id']);
    $check = $checks[$view['pr_id']] ?? null;
    $po = hr_one("SELECT po_id, po_no, status FROM purchase_orders WHERE pr_id = ? AND status <> 'Cancelled' ORDER BY created_at DESC LIMIT 1", [$view['pr_id']]);
    $names = array_column(hr_all('SELECT user_id, username FROM users WHERE user_id IN (?, ?)', [(string) $view['manager_by'], (string) $view['budget_by']]), 'username', 'user_id'); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Purchase requests</a></p>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($view['pr_no']) ?> <?= hr_badge($view['status']) ?> <?= $view['over_budget'] ? hr_badge('Over budget') : '' ?></span>
        <small><?= hr_e($view['department_name']) ?> · <?= hr_money($view['estimated_total']) ?></small></div>
      <p style="margin-top:0"><?= hr_e($view['purpose']) ?></p>
      <ol class="hr-timeline" style="display:flex;gap:24px;flex-wrap:wrap">
        <li style="border:0">Requested <time><?= hr_e($view['requester']) ?> · <?= hr_datetime($view['created_at']) ?></time></li>
        <li style="border:0">Department head <time><?= $view['manager_at'] ? hr_e($names[$view['manager_by']] ?? '') . ' · ' . hr_datetime($view['manager_at']) : 'waiting' ?></time></li>
        <li style="border:0">Finance budget check <time><?= $view['budget_at'] ? hr_e($names[$view['budget_by']] ?? '') . ' · ' . hr_datetime($view['budget_at']) : 'waiting' ?></time></li>
        <li style="border:0">Purchase order <time><?= $po ? '<a class="hr-link" href="' . hr_e(erp_doc_url('purchase_orders', $po['po_id'])) . '">' . hr_e($po['po_no']) . '</a> · ' . hr_e($po['status']) : 'not yet' ?></time></li>
      </ol>
      <?php if ($view['review_note']): ?><div class="hr-alert hr-alert-info">Note: <?= hr_e($view['review_note']) ?></div><?php endif; ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Item</th><th class="hr-num">Qty</th><th class="hr-num">Est. unit cost</th><th class="hr-num">Amount</th><th>Charged to</th></tr></thead><tbody>
      <?php foreach ($lines as $l): ?>
        <tr><td data-label="Item"><?= hr_e($l['description']) ?><?= $l['sku'] ? '<br><small class="hr-muted">' . hr_e($l['sku']) . ' · stock item</small>' : '' ?></td>
          <td data-label="Qty" class="hr-num"><?= log_qty($l['qty']) ?> <?= hr_e($l['unit']) ?></td><td data-label="Est. unit cost" class="hr-num"><?= hr_money($l['est_unit_cost']) ?></td>
          <td data-label="Amount" class="hr-num"><?= hr_money((float) $l['qty'] * (float) $l['est_unit_cost']) ?></td><td data-label="Charged to"><?= hr_e($l['account_code'] . ' ' . fin_account_name($l['account_code'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>

    <aside class="hr-card">
      <?php if ($view['status'] === 'Pending' && hr_can('purchase.approve', hr_target($view)) && !pr_is_mine($view, $me)): ?>
        <div class="hr-card-title">Department head approval</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="pr_id" value="<?= hr_e($view['pr_id']) ?>">
          <label class="hr-field"><span>Note (needed to reject)</span><input name="note" maxlength="500"></label>
          <div class="hr-actions"><button class="ui-button ui-button-primary" name="action" value="approve">Approve</button><button class="ui-button ui-button-secondary" name="action" value="reject">Reject</button></div>
        </form>
      <?php elseif ($check && hr_can('budget.check')): ?>
        <div class="hr-card-title">Budget check <?= hr_badge($check['ok'] ? 'Within budget' : 'Over budget') ?></div>
        <?php foreach ($check['lines'] as $line): ?>
          <div class="hr-tile"><strong><?= hr_e($line['account'] . ' ' . $line['name']) ?></strong>
            <span>Needs <?= hr_money($line['need']) ?> · left <?= hr_money($line['available']) ?> of <?= hr_money($line['budget']) ?> (<?= $year ?>)</span></div>
        <?php endforeach; ?>
        <?php if (pr_is_mine($view, $me)): ?><p class="hr-muted">You requested this purchase, so someone else in Finance must check it.</p><?php else: ?>
        <form method="post" class="hr-form" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="pr_id" value="<?= hr_e($view['pr_id']) ?>">
          <label class="hr-field"><span><?= $check['ok'] ? 'Note (needed to return)' : 'Reason (needed to approve over budget or return)' ?></span><textarea name="note" rows="2" maxlength="500"></textarea></label>
          <div class="hr-actions">
            <?php if ($check['ok']): ?><button class="ui-button ui-button-primary" name="action" value="budget_approve">Approve</button>
            <?php elseif (hr_can('budget.override')): ?><button class="ui-button ui-button-primary" name="action" value="budget_override" data-step-up="override this budget" data-ui-confirm="Approve over budget?" data-ui-confirm-message="The reason and your name are saved in the audit trail." data-ui-confirm-accept="Approve over budget" data-ui-confirm-tone="success">Approve over budget</button>
            <?php else: ?><span class="hr-muted">Over budget. Only a Finance Manager can approve it.</span><?php endif; ?>
            <button class="ui-button ui-button-secondary" name="action" value="budget_reject">Return</button>
          </div>
        </form>
        <?php endif; ?>
      <?php elseif ($view['status'] === 'Approved' && hr_can('purchase.order')): ?>
        <div class="hr-card-title">Next: quotations and PO</div>
        <p class="hr-muted">Record the suppliers' quotations and create the purchase order.</p>
        <a class="ui-button ui-button-primary" href="<?= hr_e(app_url('/logistics/orders.php?pr=' . rawurlencode($view['pr_id']))) ?>">Get quotations and order</a>
      <?php else: ?>
        <div class="hr-card-title">Status</div>
        <p class="hr-muted"><?= hr_e(match ($view['status']) {
            'Pending' => 'Waiting for the department head.', 'Budget check' => 'Waiting for the Finance budget check.', 'Approved' => 'Approved. Procurement will order it.',
            'Ordered' => 'Ordered from the supplier.', 'Rejected' => 'Rejected.', default => 'Cancelled.'
        }) ?></p>
      <?php endif; ?>
      <?php if (in_array($view['status'], ['Pending', 'Budget check', 'Approved'], true) && (pr_is_mine($view, $me) || hr_can('purchase.approve', hr_target($view)))): ?>
        <form method="post" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="pr_id" value="<?= hr_e($view['pr_id']) ?>">
          <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel <?= hr_e($view['pr_no']) ?>?" data-ui-confirm-accept="Cancel request">Cancel request</button></form>
      <?php endif; ?>
      <?php if (hr_can('logistics.documents.view')): ?><p style="margin-top:12px"><a class="hr-link" href="<?= hr_e(app_url('/logistics/documents.php?q=' . rawurlencode($view['pr_no']))) ?>">Documents and attachments</a></p><?php endif; ?>
    </aside>
  </div>

<?php else: ?>
  <?php if ($showForm): $rows = $prefill ?: array_fill(0, 5, []);
      while (count($rows) < 5) {
          $rows[] = [];
      } ?>
  <section class="hr-card">
    <div class="hr-card-title">New purchase request <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Close</a></small></div>
    <?php if ($prefill): ?><div class="hr-alert hr-alert-info">Prefilled with the <?= count($prefill) ?> low-stock item(s). Adjust the quantities, then send.</div><?php endif; ?>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
      <div class="hr-form-row">
        <?php if (hr_scope('purchase.request') === 'all'): ?>
          <label class="hr-field"><span>Department</span><select name="department_id" required><?= hr_department_options($me['department_id']) ?></select></label>
        <?php else: ?>
          <label class="hr-field"><span>Department</span><input value="<?= hr_e(hr_val('SELECT name FROM departments WHERE department_id = ?', [(string) $me['department_id']]) ?? 'Your department is not set') ?>" disabled></label>
        <?php endif; ?>
        <label class="hr-field"><span>Needed by</span><input type="date" name="needed_by" min="<?= date('Y-m-d') ?>"></label>
      </div>
      <label class="hr-field"><span>Purpose</span><input name="purpose" required maxlength="255" placeholder="For example: Weekly kitchen supplies for the banquet on Dec 5"></label>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Stock item</th><th>Or describe it</th><th>Qty</th><th>Unit</th><th>Est. unit cost</th><th>Account (non-stock)</th></tr></thead><tbody>
      <?php foreach ($rows as $i => $row): ?>
        <tr>
          <td data-label="Stock item"><select class="hr-input" name="lines[<?= $i ?>][item_id]" aria-label="Stock item, line <?= $i + 1 ?>"><?= $itemOptions($row['item_id'] ?? null) ?></select></td>
          <td data-label="Description"><input class="hr-input" name="lines[<?= $i ?>][description]" maxlength="255" placeholder="Service or equipment" aria-label="Description, line <?= $i + 1 ?>"></td>
          <td data-label="Qty"><input class="hr-input" type="number" name="lines[<?= $i ?>][qty]" min="0" step="0.001" style="width:90px" value="<?= hr_e(isset($row['qty']) ? log_qty($row['qty']) : '') ?>" aria-label="Quantity, line <?= $i + 1 ?>"></td>
          <td data-label="Unit"><input class="hr-input" name="lines[<?= $i ?>][unit]" maxlength="16" style="width:70px" placeholder="pc" aria-label="Unit, line <?= $i + 1 ?>"></td>
          <td data-label="Est. unit cost"><input class="hr-input" type="number" name="lines[<?= $i ?>][cost]" min="0" step="0.01" style="width:110px" value="<?= hr_e(isset($row['cost']) && $row['cost'] !== '' ? number_format((float) $row['cost'], 2, '.', '') : '') ?>" aria-label="Estimated unit cost, line <?= $i + 1 ?>"></td>
          <td data-label="Account"><select class="hr-input" name="lines[<?= $i ?>][account]" aria-label="Account, line <?= $i + 1 ?>"><?= $expenseOptions ?></select></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
      <p class="hr-muted" style="margin:0">Stock items are charged to their category's account (for example food to 5000 Cost of food sold); the account column is for services and equipment. Empty lines are ignored.</p>
      <button class="ui-button ui-button-primary" type="submit">Send to department head</button>
    </form>
  </section>
  <?php endif; ?>

  <?php if (!$showForm): ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title">Purchase requests</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>PR</th><th>Department</th><th>Purpose</th><th class="hr-num">Estimate</th><th>Status</th><?= $tab === 'budget' ? '<th>Budget</th>' : '' ?></tr></thead><tbody>
      <?php foreach ($requests as $r): $c = $checks[$r['pr_id']] ?? null; ?>
        <tr>
          <td data-label="PR"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $r['pr_id']])) ?>"><strong><?= hr_e($r['pr_no']) ?></strong></a><br><small class="hr-muted"><?= hr_date($r['created_at']) ?></small></td>
          <td data-label="Department"><?= hr_e($r['department_name']) ?><br><small class="hr-muted"><?= hr_e($r['requester']) ?></small></td>
          <td data-label="Purpose"><?= hr_e($r['purpose']) ?><?= $r['needed_by'] ? '<br><small class="hr-muted">Needed by ' . hr_date($r['needed_by']) . '</small>' : '' ?></td>
          <td data-label="Estimate" class="hr-num"><?= hr_money($r['estimated_total']) ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?><?= $r['po_no'] ? '<br><small class="hr-muted">' . hr_e($r['po_no']) . '</small>' : '' ?></td>
          <?php if ($tab === 'budget'): ?><td data-label="Budget"><?= hr_badge($c && $c['ok'] ? 'Within budget' : 'Over budget') ?><?= $c && !$c['ok'] ? '<br><small class="hr-muted">' . hr_e(fin_budget_summary($c)) . '</small>' : '' ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      <?php if (!$requests) {
          echo hr_empty($tab === 'budget' ? 6 : 5, $tab === 'list' ? 'No purchase requests yet.' : 'Nothing waiting here.');
      } ?>
      </tbody></table></div>
    </section>
  </div>
  <?php else: ?>
    <section class="hr-card">
      <div class="hr-card-title">How purchasing works</div>
      <ol class="hr-timeline">
        <li>The department sends a purchase request with estimated costs.</li>
        <li>The department head approves it.</li>
        <li>Finance checks the department's budget. Over budget needs a Finance Manager and a reason.</li>
        <li>Procurement gets quotations (3 from <?= hr_money(erp_amount_setting('three_quotes_from', 50000)) ?>) and sends the purchase order.</li>
        <li>The storeroom receives the delivery; Finance records the supplier's invoice and pays it.</li>
      </ol>
    </section>
  <?php endif; ?>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
