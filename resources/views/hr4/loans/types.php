<?php
/**
 * hr4/loans/types.php, drawn by app/Http/Controllers/Hr4/Loans/TypesController.php.
 *
 * Values from the controller: $accounts, $editing, $editingUsed, $loanTypeDefaults, $loanTypeValues, $types.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Loan types'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Loans and cash advances', 'loans'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Loan types <small>Configure the workflow, agency and payroll account for each type</small></div>
      <a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['edit' => 'new'])) ?>"<?= hr_edit_attrs('loanTypeModal', 'Add loan type', $loanTypeValues($loanTypeDefaults)) ?>>Add loan type</a></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Type</th><th>Workflow</th><th>Agency</th><th>Payroll account</th><th>Status</th><th class="hr-num">Loans</th><th></th></tr></thead><tbody>
    <?php foreach ($types as $type): ?>
      <tr><td data-label="Type"><a class="hr-link" href="<?= hr_e(hr_self(['edit' => $type['loan_type_id']])) ?>"<?= hr_edit_attrs('loanTypeModal', 'Edit loan type: ' . $type['name'], $loanTypeValues($type)) ?>><strong><?= hr_e($type['name']) ?></strong></a></td>
        <td data-label="Workflow"><?= hr_e($type['category']) ?></td><td data-label="Agency"><?= hr_e($type['agency'] === 'None' ? '—' : $type['agency']) ?></td>
        <td data-label="Payroll account"><?= hr_e($type['account_code'] . ' · ' . $type['account_name']) ?></td>
        <td data-label="Status"><?= hr_badge((int) $type['is_active'] ? 'Active' : 'Inactive') ?></td><td data-label="Loans" class="hr-num"><?= (int) $type['used'] ?></td>
        <td data-label=""><div class="hr-actions"><a class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" aria-label="Edit <?= hr_e($type['name']) ?>" title="Edit <?= hr_e($type['name']) ?>" href="<?= hr_e(hr_self(['edit' => $type['loan_type_id']])) ?>"<?= hr_edit_attrs('loanTypeModal', 'Edit loan type: ' . $type['name'], $loanTypeValues($type)) ?>></a>
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="loan_type_id" value="<?= hr_e($type['loan_type_id']) ?>">
          <button class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" aria-label="Delete <?= hr_e($type['name']) ?>" title="Delete" data-ui-confirm="Remove <?= hr_e($type['name']) ?>?" data-ui-confirm-message="A type used by loans is deactivated instead of deleted." data-ui-confirm-accept="Remove">Delete</button></form></div></td></tr>
    <?php endforeach; ?>
    <?php if (!$types) {
        echo hr_empty(7, 'No loan types yet.');
    } ?>
    </tbody></table></div>
  </section>
  <aside class="hr-card">
      <div class="hr-card-title">How loan types work</div>
      <ol class="hr-timeline"><li>Company types are employee requests, HR approvals and FIN payouts.</li><li>Government types are entered by Payroll and deducted from payslips.</li><li>SSS and Pag-IBIG use their agency lists; other agencies appear in Other loans with their agency name.</li><li>Account mapping controls where payroll deductions post; used types keep their mapping.</li><li>Deleting a type in use deactivates it and keeps old loans intact.</li></ol>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
<?php $type = $editing ?: $loanTypeDefaults; ?>
<?php hr_edit_modal_open('loanTypeModal', $editing ? 'Edit loan type: ' . $editing['name'] : 'Add loan type', $editing !== null); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="loan_type_id" value="<?= hr_e($type['loan_type_id'] ?? '') ?>">
    <label class="hr-field"><span>Type name</span><input name="name" required maxlength="100" value="<?= hr_e($type['name'] ?? '') ?>" <?= $editingUsed ? 'readonly' : '' ?>></label>
    <label class="hr-field"><span>Workflow</span><select name="category" <?= $editingUsed ? 'disabled' : '' ?>><?= hr_options(['Company', 'Government'], $type['category']) ?></select></label>
    <label class="hr-field"><span>Agency (government loans)</span><input name="agency" maxlength="100" value="<?= hr_e($type['agency'] === 'None' ? '' : $type['agency']) ?>" placeholder="SSS, Pag-IBIG, or agency name" <?= $editingUsed ? 'readonly' : '' ?>><small>Use the agency’s exact name. SSS and Pag-IBIG go to their own remittance lists; other agencies go to Other loans.</small></label>
    <label class="hr-field"><span>Payroll account</span><select name="account_code" required <?= $editingUsed ? 'disabled' : '' ?>>
      <?php foreach ($accounts as $account): ?><option value="<?= hr_e($account['account_code']) ?>" <?= $type['account_code'] === $account['account_code'] ? 'selected' : '' ?>><?= hr_e($account['account_code'] . ' · ' . $account['name'] . ' (' . $account['type'] . ')' . (!(int) $account['is_active'] ? ' · inactive' : '')) ?></option><?php endforeach; ?>
    </select><small>Company loans require a non-cash Asset receivable account; government deductions require a Liability account.</small></label>
    <p class="hr-muted" style="margin:0" data-edit-show="used"<?= $editingUsed ? '' : ' hidden' ?>>This type is already used. Its name, workflow and account mapping are locked so payroll and posted records keep their meaning.</p>
    <label class="hr-check"><input type="checkbox" name="is_active" value="1" <?= (int) $type['is_active'] ? 'checked' : '' ?>> <span>Active (offered for new loans)</span></label>
    <?= hr_edit_modal_footer(hr_self(), 'Save loan type') ?>
  </form>
<?php hr_edit_modal_close(); ?>

</body>
</html>
