<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/loans.php';
hr_require('loan.manage');
if (hr_scope('loan.manage') !== 'all') {
    hr_forbidden('Only company-wide payroll managers can configure loan types.');
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('loan_type_id');
    if ($action === 'save') {
        $before = $id !== '' ? hr_one('SELECT * FROM hr_loan_types WHERE loan_type_id = ?', [$id]) : null;
        $used = $before ? (int) hr_val('SELECT COUNT(*) FROM employee_loans WHERE loan_type = ?', [$before['name']]) : 0;
        if (!$before && $id !== '') {
            hr_flash('danger', 'Loan type not found.');
        } elseif ($before && $used) {
            // Existing loan labels drive payroll, final pay and accounting. Only availability may change.
            $active = isset($_POST['is_active']) ? 1 : 0;
            hr_exec('UPDATE hr_loan_types SET is_active = ? WHERE loan_type_id = ?', [$active, $id]);
            hr_audit('hr4.loan_type.update', ['description' => 'Changed availability of loan type ' . $before['name'], 'details' => ['loan_type_id' => $id], 'before' => $before, 'after' => ['is_active' => $active]]);
            hr_flash('success', 'Loan type availability updated. Its accounting and agency settings are locked because it is already in use.');
        } else {
            $name = trim(mb_substr(hr_in('name'), 0, 100));
            $category = hr_in('category');
            $agency = $category === 'Company' ? 'None' : trim(mb_substr(hr_in('agency'), 0, 100));
            if (strcasecmp($agency, 'SSS') === 0) {
                $agency = 'SSS';
            } elseif (preg_replace('/[\\s-]+/u', '', mb_strtolower($agency)) === 'pagibig') {
                $agency = 'Pag-IBIG';
            }
            $accountCode = hr_in('account_code');
            $account = hr_one('SELECT account_code, name, type, is_cash FROM fin_accounts WHERE account_code = ? AND is_active = 1', [$accountCode]);
            $expectedAccountType = $category === 'Company' ? 'Asset' : 'Liability';
            $validAgency = $category === 'Company' ? $agency === 'None' : ($agency !== '' && $agency !== 'None');
            if ($name === '') {
                hr_flash('danger', 'Loan type name is required.');
            } elseif (!in_array($category, ['Company', 'Government'], true) || !$validAgency) {
                hr_flash('danger', 'Choose a company or government loan type and a matching agency.');
            } elseif (!$account || $account['type'] !== $expectedAccountType || ($category === 'Company' && (int) $account['is_cash'])) {
                hr_flash('danger', $category === 'Company' ? 'Choose an active non-cash Asset receivable account for this loan type.' : 'Choose an active Liability account for this loan type.');
            } elseif (hr_val('SELECT 1 FROM hr_loan_types WHERE name = ? AND loan_type_id <> ?', [$name, $id])) {
                hr_flash('danger', 'A loan type with that name already exists.');
            } elseif ($before) {
                $active = isset($_POST['is_active']) ? 1 : 0;
                $after = ['name' => $name, 'category' => $category, 'agency' => $agency, 'account_code' => $accountCode, 'is_active' => $active];
                hr_exec('UPDATE hr_loan_types SET name = ?, category = ?, agency = ?, account_code = ?, is_active = ? WHERE loan_type_id = ?', [...array_values($after), $id]);
                hr_audit('hr4.loan_type.update', ['description' => 'Changed loan type ' . $name, 'details' => ['loan_type_id' => $id], 'before' => $before, 'after' => $after]);
                hr_flash('success', 'Loan type updated.');
            } else {
                $newId = hr_uuid();
                $active = isset($_POST['is_active']) ? 1 : 0;
                hr_exec(
                    'INSERT INTO hr_loan_types (loan_type_id, name, category, agency, account_code, is_active) VALUES (?, ?, ?, ?, ?, ?)',
                    [$newId, $name, $category, $agency, $accountCode, $active]
                );
                hr_audit('hr4.loan_type.create', ['description' => 'Added loan type ' . $name, 'details' => ['loan_type_id' => $newId, 'category' => $category, 'agency' => $agency, 'account_code' => $accountCode]]);
                hr_flash('success', 'Loan type added.');
            }
        }
    } elseif ($action === 'delete') {
        $type = hr_one('SELECT * FROM hr_loan_types WHERE loan_type_id = ?', [$id]);
        if (!$type) {
            hr_flash('danger', 'Loan type not found.');
        } else {
            $used = (int) hr_val('SELECT COUNT(*) FROM employee_loans WHERE loan_type = ?', [$type['name']]);
            if ($used) {
                hr_exec('UPDATE hr_loan_types SET is_active = 0 WHERE loan_type_id = ?', [$id]);
                hr_audit('hr4.loan_type.deactivate', ['description' => 'Deactivated loan type ' . $type['name'], 'details' => ['loan_type_id' => $id], 'before' => $type, 'after' => ['is_active' => 0]]);
                hr_flash('info', 'This type is used by loan records, so it was deactivated instead of deleted.');
            } else {
                hr_exec('DELETE FROM hr_loan_types WHERE loan_type_id = ?', [$id]);
                hr_audit('hr4.loan_type.delete', ['description' => 'Deleted unused loan type ' . $type['name'], 'details' => ['loan_type_id' => $id], 'before' => $type, 'after' => ['deleted' => true]]);
                hr_flash('success', 'Loan type deleted.');
            }
        }
    }
    hr_redirect(hr_self());
}

$types = hr_all("SELECT t.*, a.name AS account_name,
                        (SELECT COUNT(*) FROM employee_loans l WHERE l.loan_type = t.name) AS used
                   FROM hr_loan_types t JOIN fin_accounts a ON a.account_code = t.account_code
                  ORDER BY t.category, t.agency, t.name");
$accounts = hr_all("SELECT account_code, name, type, is_active FROM fin_accounts WHERE is_active = 1 AND ((type = 'Asset' AND is_cash = 0) OR type = 'Liability') ORDER BY type, account_code");
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : hr_one('SELECT * FROM hr_loan_types WHERE loan_type_id = ?', [$edit])) : null;
$editingUsed = $editing ? (int) hr_val('SELECT COUNT(*) FROM employee_loans WHERE loan_type = ?', [$editing['name']]) : 0;
if ($editing && !in_array($editing['account_code'], array_column($accounts, 'account_code'), true)) {
    $inactiveAccount = hr_one('SELECT account_code, name, type, is_active FROM fin_accounts WHERE account_code = ?', [$editing['account_code']]);
    if ($inactiveAccount) {
        array_unshift($accounts, $inactiveAccount);
    }
}
// Values for the edit modal (hr_edit_attrs): a used type keeps its name, workflow and account.
$loanTypeDefaults = ['category' => 'Company', 'agency' => 'None', 'account_code' => '1120', 'is_active' => 1];
$loanTypeValues = static function (array $t): array {
    $used = (int) ($t['used'] ?? 0) > 0;
    return ['loan_type_id' => $t['loan_type_id'] ?? '', 'name' => $t['name'] ?? '', 'category' => $t['category'],
        'agency' => $t['agency'] === 'None' ? '' : $t['agency'], 'account_code' => $t['account_code'], 'is_active' => (int) $t['is_active'],
        '__lock' => $used ? ['name', 'category', 'agency', 'account_code'] : [], '__show' => $used ? ['used'] : [],
        '__labels' => ['account_code' => $t['account_code'] . (isset($t['account_name']) ? ' · ' . $t['account_name'] : '')]];
};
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
