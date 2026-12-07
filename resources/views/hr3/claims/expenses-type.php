<?php
/**
 * hr3/claims/expenses-type.php, drawn by app/Http/Controllers/Hr3/Claims/ExpensesTypeController.php.
 *
 * Values from the controller: $canEditExpenseTypes, $editing, $expenses.
 */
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
