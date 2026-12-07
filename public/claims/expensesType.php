<?php
/**
 * HR3 Claim expense types (claims.approve, department scope to view; all departments to change): the kinds of
 * expense a claim line can be, with the most allowed per line and whether a receipt is required. The claim rules
 * (app/Support/hr3/claims.php) check both when a claim is submitted. Deleting a type used in claims switches it off.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';

// Expense types are set by company-wide claims staff (claims.approve: all).
$canEditExpenseTypes = hr_scope('claims.approve') === 'all';

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('expense_type_id');
    if (!$canEditExpenseTypes) {
        hr_flash('danger', 'Only Finance or Admin can change expense types.');
        hr_redirect(hr_self());
    }
    if ($action === 'save') {
        $row = [
            'expense_name' => mb_substr(hr_in('expense_name'), 0, 100),
            'description' => mb_substr(hr_in('description'), 0, 255),
            'is_active' => hr_in('is_active') !== '' ? 1 : 0,
            'max_amount' => hr_in('max_amount') !== '' ? max(0, (float) hr_in('max_amount')) : null,
            'receipt_required' => hr_in('receipt_required') !== '' ? 1 : 0,
        ];
        $before = $id !== '' ? hr_one('SELECT expense_name, description, is_active, max_amount, receipt_required FROM claim_expense_types WHERE expense_type_id = ?', [$id]) : null;
        if ($row['expense_name'] === '') {
            hr_flash('danger', 'Expense name is required.');
            hr_redirect(hr_self(['edit' => $id !== '' ? $id : 'new']));
        } elseif (hr_val('SELECT 1 FROM claim_expense_types WHERE expense_name = ? AND expense_type_id <> ?', [$row['expense_name'], $id])) {
            hr_flash('danger', 'An expense type with the same name already exists.');
            hr_redirect(hr_self(['edit' => $id !== '' ? $id : 'new']));
        } elseif ($before) {
            hr_exec('UPDATE claim_expense_types SET expense_name = ?, description = ?, is_active = ?, max_amount = ?, receipt_required = ? WHERE expense_type_id = ?', [...array_values($row), $id]);
            app_audit('claims.expense_type.update', ['description' => 'Changed the claim expense type ' . $row['expense_name'], 'details' => ['expense_type_id' => $id], 'before' => $before, 'after' => $row]);
            hr_flash('success', 'Expense type updated.');
        } else {
            hr_exec(
                'INSERT INTO claim_expense_types (expense_type_id, expense_name, description, is_active, max_amount, receipt_required, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())',
                [uniqid(), ...array_values($row)]
            );
            app_audit('claims.expense_type.create', ['description' => 'Added the claim expense type ' . $row['expense_name']]);
            hr_flash('success', 'Expense type ' . $row['expense_name'] . ' added.');
        }
    }
    if ($action === 'delete') {
        $type = hr_one('SELECT * FROM claim_expense_types WHERE expense_type_id = ?', [$id]);
        if ($type) {
            // Used in claims: keep it for the record and switch it off instead.
            $inUse = (int) hr_val('SELECT COUNT(*) FROM claim_expenses WHERE expense_type_id = ?', [$id]);
            hr_exec($inUse ? 'UPDATE claim_expense_types SET is_active = 0 WHERE expense_type_id = ?' : 'DELETE FROM claim_expense_types WHERE expense_type_id = ?', [$id]);
            app_audit($inUse ? 'claims.expense_type.deactivate' : 'claims.expense_type.delete', ['description' => ($inUse ? 'Switched off the claim expense type ' : 'Deleted the claim expense type ') . $type['expense_name'],
                'details' => ['expense_type_id' => $id]]);
            hr_flash('success', $inUse ? 'This expense type is used in claims, so it was switched off instead of deleted.' : 'Expense type deleted.');
        } else {
            hr_flash('danger', 'Expense type not found.');
        }
    }
    hr_redirect(hr_self());
}

$expenses = hr_all('SELECT t.*, (SELECT COUNT(*) FROM claim_expenses x WHERE x.expense_type_id = t.expense_type_id) AS used FROM claim_expense_types t ORDER BY t.created_at DESC');
$edit = $canEditExpenseTypes ? hr_get('edit') : '';
$editing = $edit !== '' ? ($edit === 'new' ? [] : hr_one('SELECT * FROM claim_expense_types WHERE expense_type_id = ?', [$edit])) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Claim expense types'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Claims and reimbursement', 'claims'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Expense types <small><?= $canEditExpenseTypes ? 'Click a name to change it' : 'Finance or Admin change these' ?></small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Expense</th><th>Description</th><th class="hr-num">Most per expense</th><th>Receipt</th><th>Status</th><th class="hr-num">Used</th><?php if ($canEditExpenseTypes): ?><th></th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($expenses as $t): ?>
      <tr>
        <td data-label="Expense"><?php if ($canEditExpenseTypes): ?><a class="hr-link" href="<?= hr_e(hr_self(['edit' => $t['expense_type_id']])) ?>"><strong><?= hr_e($t['expense_name']) ?></strong></a><?php else: ?><strong><?= hr_e($t['expense_name']) ?></strong><?php endif; ?></td>
        <td data-label="Description"><?= hr_e($t['description'] ?: '—') ?></td>
        <td data-label="Most per expense" class="hr-num"><?= $t['max_amount'] !== null ? '₱' . number_format((float) $t['max_amount'], 2) : '—' ?></td>
        <td data-label="Receipt"><?= (int) $t['receipt_required'] ? 'Required' : 'Optional' ?></td>
        <td data-label="Status"><?= hr_badge((int) $t['is_active'] ? 'Active' : 'Inactive') ?></td>
        <td data-label="Used" class="hr-num"><?= (int) $t['used'] ?></td>
        <?php if ($canEditExpenseTypes): ?>
        <td data-label="">
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="expense_type_id" value="<?= hr_e($t['expense_type_id']) ?>">
            <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Delete <?= hr_e($t['expense_name']) ?>?" data-ui-confirm-message="A type used in claims is switched off instead of deleted." data-ui-confirm-accept="Delete">Delete</button></form>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    <?php if (!$expenses) {
        echo hr_empty($canEditExpenseTypes ? 7 : 6, 'No expense types yet.');
    } ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
    <?php if ($editing !== null): $t = $editing ?: ['is_active' => 1, 'receipt_required' => 1]; ?>
      <div class="hr-card-title"><?= $editing ? 'Edit ' . hr_e($editing['expense_name']) : 'New expense type' ?> <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Close</a></small></div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="expense_type_id" value="<?= hr_e($t['expense_type_id'] ?? '') ?>">
        <label class="hr-field"><span>Expense name</span><input name="expense_name" required maxlength="100" value="<?= hr_e($t['expense_name'] ?? '') ?>"></label>
        <label class="hr-field"><span>Description</span><input name="description" maxlength="255" value="<?= hr_e($t['description'] ?? '') ?>"></label>
        <label class="hr-field"><span>Most per expense (₱, empty = no limit)</span><input type="number" step="0.01" min="0" name="max_amount" value="<?= hr_e(isset($t['max_amount']) && $t['max_amount'] !== null ? (string) (float) $t['max_amount'] : '') ?>"></label>
        <label class="hr-check"><input type="checkbox" name="receipt_required" value="1" <?= (int) $t['receipt_required'] ? 'checked' : '' ?>> <span>Receipt required</span></label>
        <label class="hr-check"><input type="checkbox" name="is_active" value="1" <?= (int) $t['is_active'] ? 'checked' : '' ?>> <span>Active (offered on claim lines)</span></label>
        <button class="ui-button ui-button-primary" type="submit">Save expense type</button>
      </form>
    <?php else: ?>
      <div class="hr-card-title">How expense types work</div>
      <ol class="hr-timeline">
        <li>Each claim line has an <strong>active</strong> expense type.</li>
        <li>A line above the type's limit, or without a required receipt, can't be submitted.</li>
        <li>A type used in claims is switched off instead of deleted.</li>
      </ol>
      <?php if ($canEditExpenseTypes): ?><a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['edit' => 'new'])) ?>">+ New expense type</a><?php endif; ?>
    <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
