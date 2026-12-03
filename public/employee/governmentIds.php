<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('employee.sensitive.view');

$me = hr_me();
$employeeId = hr_in('employee') ?: (string) $me['employee_id'];
$employee = hr_employee($employeeId);
if (!$employee) {
    hr_forbidden('Employee not found.');
}
hr_require('employee.sensitive.view', hr_target($employee));
// HR admins and payroll staff maintain these; employees see their own.
$canEdit = hr_can('employee.edit', hr_target($employee)) || hr_can('payroll.run');
$isOwnView = $employeeId === $me['employee_id'] && hr_scope('employee.sensitive.view') === 'own';

if (hr_is_post()) {
    hr_csrf_check();
    if (!$canEdit) {
        hr_forbidden();
    }
    // Numbers are encrypted at rest (app/Support/crypto.php); only this page and payroll decrypt them.
    $clean = static fn ($key) => hr_encrypt(preg_replace('/[^0-9A-Za-z-]/', '', hr_in($key)) ?: null);
    $tasksClosed = 0;
    hr_tx(function () use ($employeeId, $clean, $me, &$tasksClosed) {
        hr_exec('INSERT INTO employee_government_ids (employee_id, sss_no, philhealth_no, pagibig_no, tin) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE sss_no = VALUES(sss_no), philhealth_no = VALUES(philhealth_no), pagibig_no = VALUES(pagibig_no), tin = VALUES(tin)',
            [$employeeId, $clean('sss_no'), $clean('philhealth_no'), $clean('pagibig_no'), $clean('tin')]);
        if (hr_in('bank_name') !== '' && hr_in('account_no') !== '') {
            hr_exec('INSERT INTO employee_bank_accounts (employee_id, bank_name, account_name, account_no) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE bank_name = VALUES(bank_name), account_name = VALUES(account_name), account_no = VALUES(account_no)',
                [$employeeId, hr_in('bank_name'), hr_in('account_name') ?: '', $clean('account_no')]);
        }
        // Integration: close the HR4 onboarding tasks once the data is complete.
        $ids = hr_one('SELECT * FROM employee_government_ids WHERE employee_id = ?', [$employeeId]);
        if ($ids['sss_no'] && $ids['philhealth_no'] && $ids['pagibig_no'] && $ids['tin']) {
            $tasksClosed += hr_exec("UPDATE onboarding_tasks SET completed_at = NOW(), completed_by = ? WHERE employee_id = ? AND completed_at IS NULL AND title LIKE '%government ID%'", [$me['user_id'], $employeeId]);
        }
        if (hr_val('SELECT 1 FROM employee_bank_accounts WHERE employee_id = ?', [$employeeId])) {
            $tasksClosed += hr_exec("UPDATE onboarding_tasks SET completed_at = NOW(), completed_by = ? WHERE employee_id = ? AND completed_at IS NULL AND title LIKE '%bank account%'", [$me['user_id'], $employeeId]);
        }
    });
    hr_audit('hr4.employee.government_ids', ['employee_id' => $employeeId], $employee['user_id']);
    if ($tasksClosed) {
        require_once APP_ROOT . '/app/Support/onboarding_notifications.php';
        hr_notify_onboarding_finished((string) $employeeId); // when the ID or bank task above was the last open one
    }
    hr_flash('success', 'Saved. Payroll uses these details.');
    hr_redirect(hr_self(['employee' => $employeeId]));
}

$ids = hr_decrypt_row(hr_one('SELECT * FROM employee_government_ids WHERE employee_id = ?', [$employeeId]), ['sss_no', 'philhealth_no', 'pagibig_no', 'tin']) ?? [];
$bank = hr_decrypt_row(hr_one('SELECT * FROM employee_bank_accounts WHERE employee_id = ?', [$employeeId]), ['account_no']) ?? [];
$mask = static fn (?string $value) => hr_mask($value);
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
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="employee" value="<?= hr_e($employeeId) ?>">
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
