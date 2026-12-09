<?php
/**
 * shared/employee/government-ids.php, drawn by app/Http/Controllers/Shared/Employee/GovernmentIdsController.php.
 *
 * Values from the controller: $bank, $canEdit, $employee, $employeeId, $ids, $isOwnView, $mask, $me, $pendingBankChange.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Government IDs'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open($isOwnView ? 'Self-Service' : 'Employee', $isOwnView ? 'ess' : 'employee'); ?>

<?php if (!$isOwnView): ?>
<section class="hr-card">
  <form method="get" class="hr-filters"><label class="hr-field" style="min-width:320px"><span>Employee</span>
    <select name="employee" onchange="this.form.submit()"><?= hr_employee_options('employee.sensitive.view', $employeeId, false) ?></select></label></form>
</section>
<?php endif; ?>

<section class="hr-card" style="max-width:760px">
  <div class="hr-card-title"><?= hr_e($employee['full_name']) ?> <small>Sensitive data: shown only to the employee, HR admins and payroll</small></div>
  <?php if ($canEdit): ?>
    <form method="post" class="hr-form" data-step-up="change payroll bank details"><?= hr_csrf_field() ?><input type="hidden" name="employee" value="<?= hr_e($employeeId) ?>">
      <div class="hr-form-row">
        <label class="hr-field"><span>SSS number</span><input name="sss_no" maxlength="32" value="<?= hr_e($ids['sss_no'] ?? '') ?>"></label>
        <label class="hr-field"><span>PhilHealth number</span><input name="philhealth_no" maxlength="32" value="<?= hr_e($ids['philhealth_no'] ?? '') ?>"></label>
      </div>
      <div class="hr-form-row">
        <label class="hr-field"><span>Pag-IBIG MID</span><input name="pagibig_no" maxlength="32" value="<?= hr_e($ids['pagibig_no'] ?? '') ?>"></label>
        <label class="hr-field"><span>TIN</span><input name="tin" maxlength="32" value="<?= hr_e($ids['tin'] ?? '') ?>"></label>
      </div>
      <h3 class="hr-section-title">Payroll bank account</h3>
      <div class="hr-form-row">
        <label class="hr-field"><span>Bank</span><input name="bank_name" maxlength="64" value="<?= hr_e($bank['bank_name'] ?? '') ?>"></label>
        <label class="hr-field"><span>Account name</span><input name="account_name" maxlength="128" value="<?= hr_e($bank['account_name'] ?? $employee['full_name']) ?>"></label>
        <label class="hr-field"><span>Account number</span><input name="account_no" maxlength="64" value="<?= hr_e($bank['account_no'] ?? '') ?>"></label>
      </div>
      <button class="ui-button ui-button-primary" type="submit">Save</button>
    </form>
    <?php if ($pendingBankChange): ?>
      <div class="hr-alert hr-alert-warning" style="margin-top:14px">New account ••••<?= hr_e($pendingBankChange['new_account_last4']) ?> at <?= hr_e($pendingBankChange['new_bank_name']) ?> is waiting for confirmation by another HR person (requested by <?= hr_e($pendingBankChange['requester_name']) ?>).</div>
      <?php if ($pendingBankChange['requested_by'] !== $me['user_id']): ?>
      <form method="post" class="hr-inline-form" data-step-up="confirm an employee bank account change"><?= hr_csrf_field() ?><input type="hidden" name="action" value="confirm_bank_change"><input type="hidden" name="employee" value="<?= hr_e($employeeId) ?>"><input type="hidden" name="change_id" value="<?= hr_e($pendingBankChange['change_id']) ?>"><button class="ui-button ui-button-primary" type="submit">Confirm bank account change</button></form>
      <?php endif; ?>
    <?php endif; ?>
  <?php else: ?>
    <dl class="hr-kv">
      <dt>SSS</dt><dd><?= hr_e($mask($ids['sss_no'] ?? null)) ?></dd><dt>PhilHealth</dt><dd><?= hr_e($mask($ids['philhealth_no'] ?? null)) ?></dd>
      <dt>Pag-IBIG</dt><dd><?= hr_e($mask($ids['pagibig_no'] ?? null)) ?></dd><dt>TIN</dt><dd><?= hr_e($mask($ids['tin'] ?? null)) ?></dd>
      <dt>Bank</dt><dd><?= $bank ? hr_e($bank['bank_name']) . ' · ' . hr_e($mask($bank['account_no'])) : '—' ?></dd>
    </dl>
    <p class="hr-muted">To correct these, contact HR or payroll.</p>
  <?php endif; ?>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
